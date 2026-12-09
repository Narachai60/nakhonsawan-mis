WITH params AS (
 SELECT CAST(:start_date AS date) AS d1, CAST(:end_date AS date) AS d2, CAST(:as_of AS timestamp) AS as_of
), departments(code,sort) AS (VALUES ('031',1),('024',2),('026',3),('027',4),('038',5),('041',6),('042',7)),
visits AS MATERIALIZED (
 SELECT DISTINCT ON(o.vn) o.vn, NULLIF(trim(o.hn::text),'') AS hn, o.vstdate::date AS v_date,
   o.vsttime::time AS v_time,lpad(trim(o.main_dep::text),3,'0') AS depcode,
   NULLIF(trim(o.doctor::text),'') AS doctor, NULLIF(trim(o.pttype::text),'') AS pttype,
   /* VISIT_FIELDS */ AS visit_fields
 FROM ovst o CROSS JOIN params p
 WHERE o.vstdate BETWEEN p.d1 AND p.d2
   AND lpad(trim(o.main_dep::text),3,'0') IN(SELECT code FROM departments)
   AND NULLIF(trim(o.vn::text),'') IS NOT NULL
 ORDER BY o.vn,o.vstdate,o.vsttime NULLS LAST,o.main_dep
), base AS MATERIALIZED (
 SELECT v.*,p.sex::text,p.firstday::date,
   CASE WHEN p.birthday <= v.v_date AND p.birthday >= v.v_date - interval '120 years'
     THEN extract(year FROM age(v.v_date,p.birthday))::int END AS age_y,
   COALESCE(NULLIF(trim(d.name),''),'ไม่ระบุแพทย์') AS doctor_name,
   COALESCE(NULLIF(trim(pt.name),''),'ไม่ระบุสิทธิ') AS pttype_name,
   EXISTS(SELECT 1 FROM ipt i WHERE i.vn=v.vn) AS admitted,
   EXISTS(SELECT 1 FROM oapp a WHERE a.hn=v.hn AND a.nextdate=v.v_date) AS appointment
 FROM visits v
 LEFT JOIN patient p ON p.hn=v.hn
 LEFT JOIN doctor d ON d.code=v.doctor
 LEFT JOIN pttype pt ON pt.pttype=v.pttype
), people AS MATERIALIZED (
 SELECT DISTINCT ON(hn) hn,sex,age_y,firstday FROM base WHERE hn IS NOT NULL ORDER BY hn,v_date DESC,vn DESC
), previous AS (
 SELECT count(DISTINCT o.vn) AS visits FROM ovst o CROSS JOIN params p
 WHERE o.vstdate >= p.d1-(p.d2-p.d1+1) AND o.vstdate < p.d1
   AND lpad(trim(o.main_dep::text),3,'0') IN(SELECT code FROM departments)
   AND NULLIF(trim(o.vn::text),'') IS NOT NULL
), /* QUEUE_CTES */, /* METRIC_CTES */,
queue_valid AS MATERIALIZED (
 SELECT q.*, (accepted<queued OR finished<accepted OR queued<b.v_date OR queued>p.as_of OR accepted>p.as_of OR finished>p.as_of) AS invalid_time,
  CASE WHEN accepted >= queued AND accepted <= p.as_of AND queued >= b.v_date
    THEN extract(epoch FROM accepted-queued)/60.0 END AS wait_min,
  CASE WHEN finished >= accepted AND accepted >= queued AND finished <= p.as_of AND queued >= b.v_date
    THEN extract(epoch FROM finished-accepted)/60.0 END AS service_min,
  CASE WHEN finished >= accepted AND accepted >= queued AND finished <= p.as_of AND queued >= b.v_date
    THEN extract(epoch FROM finished-queued)/60.0 END AS total_min
 FROM queue_events q JOIN base b ON b.vn=q.vn CROSS JOIN params p
 WHERE q.depcode IN (SELECT code FROM departments)
), summary AS (
 SELECT count(*) AS visits,count(DISTINCT hn) AS patients,count(*) FILTER(WHERE hn IS NULL) AS missing_hn,
  count(*) FILTER(WHERE admitted) AS admits,count(*) FILTER(WHERE appointment) AS appointments,
  count(*) FILTER(WHERE doctor IS NULL) AS missing_doctor,count(*) FILTER(WHERE pttype IS NULL) AS missing_pttype,
  count(*) FILTER(WHERE v_time IS NULL) AS missing_time,
  count(DISTINCT v_date) AS active_days,min(v_date+v_time)::text AS first_at,max(v_date+v_time)::text AS last_at,
  (SELECT visits FROM previous) AS previous_visits,
  (SELECT count(*) FROM people WHERE firstday BETWEEN (SELECT d1 FROM params) AND (SELECT d2 FROM params)) AS new_patients,
  (SELECT count(*) FROM people WHERE firstday < (SELECT d1 FROM params)) AS existing_patients,
  (SELECT count(*) FROM people WHERE firstday IS NULL OR firstday > (SELECT d2 FROM params)) AS unknown_patient_type,
  (SELECT round(avg(age_y),1) FROM people) AS avg_age,
  (SELECT count(*) FROM people WHERE age_y IS NULL) AS missing_age,
  (SELECT count(*) FROM people WHERE sex IS NULL OR sex NOT IN('1','2')) AS missing_sex
 FROM base
), queue_summary AS (
 SELECT count(*) AS entries,count(DISTINCT vn) AS visits,count(wait_min) AS samples,count(service_min) AS service_samples,
  round(avg(wait_min),1) AS avg_wait,round((percentile_cont(.5) WITHIN GROUP(ORDER BY wait_min))::numeric,1) AS median_wait,
  round((percentile_cont(.9) WITHIN GROUP(ORDER BY wait_min))::numeric,1) AS p90_wait,round(max(wait_min),1) AS max_wait,
  round(avg(service_min),1) AS avg_service,round(avg(total_min),1) AS avg_total,
  count(*) FILTER(WHERE wait_min <= 15) AS within15,count(*) FILTER(WHERE wait_min >15 AND wait_min<=30) AS within30,
  count(*) FILTER(WHERE wait_min>30 AND wait_min<=60) AS within60,count(*) FILTER(WHERE wait_min>60) AS over60,
  count(*) FILTER(WHERE accepted IS NULL) AS missing_accept,
  count(*) FILTER(WHERE finished IS NULL) AS missing_finish,
  count(*) FILTER(WHERE queued IS NULL) AS missing_queue,
  count(*) FILTER(WHERE invalid_time) AS invalid_order
 FROM queue_valid
), dept_stats AS (
 SELECT d.code,d.sort,count(b.vn) AS visits,count(DISTINCT b.hn) AS patients,count(b.vn) FILTER(WHERE b.admitted) AS admits,
  count(b.vn) FILTER(WHERE b.appointment) AS appointments
 FROM departments d LEFT JOIN base b ON b.depcode=d.code GROUP BY d.code,d.sort
), dept_queue AS (
 SELECT depcode,count(*) AS entries,count(wait_min) AS samples,round(avg(wait_min),1) AS avg_wait,
  round((percentile_cont(.5) WITHIN GROUP(ORDER BY wait_min))::numeric,1) AS median_wait,
  round((percentile_cont(.9) WITHIN GROUP(ORDER BY wait_min))::numeric,1) AS p90_wait,
  round(avg(service_min),1) AS avg_service,count(service_min) AS service_samples FROM queue_valid GROUP BY depcode
), daily AS (
 SELECT g.day::date::text AS day,count(b.vn) AS visits,count(DISTINCT b.hn) AS patients,
  count(b.vn) FILTER(WHERE b.admitted) AS admits,count(b.vn) FILTER(WHERE b.appointment) AS appointments
 FROM params p CROSS JOIN LATERAL generate_series(p.d1,p.d2,interval '1 day') g(day)
 LEFT JOIN base b ON b.v_date=g.day::date GROUP BY g.day
), hourly AS (
 SELECT h.hour,count(b.vn) AS visits FROM generate_series(0,23) h(hour)
 LEFT JOIN base b ON extract(hour FROM b.v_time)=h.hour GROUP BY h.hour
), rights AS (
 SELECT pttype AS code,pttype_name AS name,count(*) AS visits,count(DISTINCT hn) AS patients,
  count(*) FILTER(WHERE admitted) AS admits FROM base GROUP BY pttype,pttype_name
), doctors AS (
 SELECT doctor AS code,doctor_name AS name,count(*) AS visits,count(DISTINCT hn) AS patients,
  count(*) FILTER(WHERE admitted) AS admits FROM base GROUP BY doctor,doctor_name
), diagnoses AS MATERIALIZED (
 SELECT DISTINCT b.vn,b.hn,trim(od.icd10) AS code FROM base b JOIN ovstdiag od ON od.vn=b.vn
 WHERE NULLIF(trim(od.icd10),'') IS NOT NULL
), dx AS (
 SELECT dg.code,COALESCE(ic.name,'ไม่ระบุชื่อโรค') AS name,count(DISTINCT dg.vn) AS visits,count(DISTINCT dg.hn) AS patients
 FROM diagnoses dg LEFT JOIN icd101 ic ON ic.code=dg.code GROUP BY dg.code,ic.name
), ages AS (
 SELECT CASE WHEN age_y IS NULL THEN 7 WHEN age_y<5 THEN 1 WHEN age_y<15 THEN 2 WHEN age_y<25 THEN 3
   WHEN age_y<45 THEN 4 WHEN age_y<60 THEN 5 ELSE 6 END AS sort,count(*) AS count FROM people GROUP BY 1
), sexes AS (
 SELECT CASE WHEN sex='1' THEN 'ชาย' WHEN sex='2' THEN 'หญิง' ELSE 'ไม่ระบุ' END AS name,count(*) AS count FROM people GROUP BY 1
)
SELECT jsonb_build_object(
 'appointments',(SELECT to_jsonb(a) FROM appointment_summary a),
 'service_status',(SELECT to_jsonb(s) FROM service_status_summary s),
 'summary',(SELECT to_jsonb(s) FROM summary s),
 'queue',(SELECT to_jsonb(q) FROM queue_summary q),
 'departments',(SELECT jsonb_agg(to_jsonb(d)||jsonb_build_object('queue_entries',COALESCE(q.entries,0),'wait_samples',COALESCE(q.samples,0),'avg_wait',q.avg_wait,'median_wait',q.median_wait,'p90_wait',q.p90_wait,'avg_service',q.avg_service,'service_samples',COALESCE(q.service_samples,0)) ORDER BY d.sort) FROM dept_stats d LEFT JOIN dept_queue q ON q.depcode=d.code),
 'daily',(SELECT jsonb_agg(to_jsonb(d) ORDER BY day) FROM daily d),
 'hourly',(SELECT jsonb_agg(to_jsonb(h) ORDER BY hour) FROM hourly h),
 'rights',COALESCE((SELECT jsonb_agg(to_jsonb(r) ORDER BY visits DESC,name,code) FROM rights r),'[]'::jsonb),
 'doctors',COALESCE((SELECT jsonb_agg(to_jsonb(d) ORDER BY visits DESC,name,code) FROM doctors d),'[]'::jsonb),
 'diagnoses',COALESCE((SELECT jsonb_agg(to_jsonb(d) ORDER BY visits DESC,code) FROM dx d),'[]'::jsonb),
 'diagnosed_visits',(SELECT count(DISTINCT vn) FROM diagnoses),
 'ages',COALESCE((SELECT jsonb_agg(to_jsonb(a) ORDER BY sort) FROM ages a),'[]'::jsonb),
 'sexes',COALESCE((SELECT jsonb_agg(to_jsonb(s) ORDER BY name) FROM sexes s),'[]'::jsonb)
) AS report;
