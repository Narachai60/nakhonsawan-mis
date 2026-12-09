appointment_days AS MATERIALIZED (
 SELECT NULLIF(trim(a.hn::text),'') AS hn, a.nextdate::date AS due_date,
   array_agg(DISTINCT lpad(trim(to_jsonb(a)->>/* APPOINTMENT_COLUMN */),3,'0')) AS departments
 FROM oapp a CROSS JOIN params p
 WHERE /* APPOINTMENTS_AVAILABLE */ AND a.nextdate BETWEEN p.d1 AND p.d2
   AND lpad(trim(to_jsonb(a)->>/* APPOINTMENT_COLUMN */),3,'0') IN (SELECT code FROM departments)
   AND NULLIF(trim(a.hn::text),'') IS NOT NULL
 GROUP BY 1,2
), appointment_attendance AS (
 SELECT a.*, EXISTS(SELECT 1 FROM base b WHERE b.hn=a.hn AND b.v_date=a.due_date AND b.depcode=ANY(a.departments)) AS attended
 FROM appointment_days a
), appointment_summary AS (
 SELECT CASE WHEN /* APPOINTMENTS_AVAILABLE */ THEN count(*) END AS scheduled,
   CASE WHEN /* APPOINTMENTS_AVAILABLE */ THEN count(*) FILTER(WHERE attended) END AS attended,
   CASE WHEN /* APPOINTMENTS_AVAILABLE */ THEN count(*) FILTER(WHERE NOT attended) END AS not_attended,
   CASE WHEN /* APPOINTMENTS_AVAILABLE */ THEN count(DISTINCT hn) END AS patients
 FROM appointment_attendance
), metric_cancellation_source AS MATERIALIZED (/* CANCELLATION_SOURCE */),
metric_cancellation_first_department AS (/* CANCELLATION_FIRST_DEPARTMENT */),
metric_cancellations AS MATERIALIZED (
 SELECT c.vn,c.hn,c.in_report,f.depcode
 FROM metric_cancellation_source c LEFT JOIN metric_cancellation_first_department f ON f.vn=c.vn
), metric_service_source AS MATERIALIZED (/* SERVICE_SOURCE */),
metric_service_unique AS (
 SELECT vn,(jsonb_agg(row)->0) AS row FROM metric_service_source GROUP BY vn HAVING count(*)=1
), metric_service_roles(field,depcode) AS (/* SERVICE_ROLES */),
metric_service_parts AS (
 SELECT s.vn, 'service'||i AS field, trim(s.row->>('service'||i)) AS value,
   NULLIF(lpad(trim(s.row->>('service'||i||'_dep')),3,'0'),'000') AS depcode,
   b.v_date,b.v_date+b.v_time AS opened,p.as_of
 FROM metric_service_unique s JOIN base b ON b.vn=s.vn CROSS JOIN params p CROSS JOIN generate_series(1,20) i
), metric_service_parsed AS (
 SELECT *, CASE
   WHEN value ~ '^([01]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](\.[0-9]+)?$' THEN v_date+value::time
   WHEN left(value,10)=v_date::text AND value ~ '^\d{4}-\d{2}-\d{2}[ T]([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](\.[0-9]+)?$'
     THEN v_date+substring(value,12)::time END AS at
 FROM metric_service_parts
), metric_service_events AS MATERIALIZED (
 SELECT * FROM metric_service_parsed WHERE at>=opened AND at<=as_of
), metric_service_times AS (
 SELECT vn,
   max(at) FILTER(WHERE field='service4' AND valid_role) AS screen_start,
   max(at) FILTER(WHERE field='service11' AND valid_role) AS screen_done,
   max(at) FILTER(WHERE field='service5' AND valid_role) AS doctor_start,
   max(at) FILTER(WHERE field='service12' AND valid_role) AS doctor_done,
   max(at) FILTER(WHERE field='service6' AND valid_role) AS pharmacy_start,
   max(at) FILTER(WHERE field='service16' AND valid_role) AS pharmacy_done,
   max(at) FILTER(WHERE depcode IS NOT NULL OR valid_role) AS latest
 FROM (SELECT e.*, (e.depcode IS NULL OR EXISTS(SELECT 1 FROM metric_service_roles r WHERE r.field=e.field AND r.depcode=e.depcode)) AS valid_role
   FROM metric_service_events e) e GROUP BY vn
), metric_rights AS (/* RIGHTS_SOURCE */),
metric_queue_latest AS (
 SELECT DISTINCT ON(q.vn) q.vn,q.depcode,q.queued,q.accepted,q.finished,q.tx_status,
   greatest(q.queued,q.accepted,q.finished) AS latest
 FROM queue_events q JOIN base b ON b.vn=q.vn CROSS JOIN params p
 WHERE q.queued>=b.v_date+b.v_time AND q.queued<=p.as_of
   AND (q.accepted IS NULL OR q.accepted BETWEEN q.queued AND p.as_of)
   AND (q.finished IS NULL OR q.finished BETWEEN COALESCE(q.accepted,q.queued) AND p.as_of)
 ORDER BY q.vn,greatest(q.queued,q.accepted,q.finished) DESC,q.queued DESC,
   q.finished DESC NULLS LAST,q.accepted DESC NULLS LAST,q.depcode
), metric_visit_flags AS (
 SELECT b.*, s.screen_start,s.screen_done,s.doctor_start,s.doctor_done,s.pharmacy_start,s.pharmacy_done,s.latest AS service_latest,
   q.depcode AS queue_dep,q.queued,q.accepted,q.finished,q.tx_status,q.latest AS queue_latest,
   COALESCE(r.locked,false) AS locked,
   EXISTS(SELECT 1 FROM ovstdiag d WHERE d.vn=b.vn AND replace(upper(trim(d.icd10)),'.','') IN (/* NOT_FOUND_DIAGNOSES */)) AS not_found,
   EXISTS(SELECT 1 FROM metric_cancellation_source c WHERE c.vn=b.vn) AS cancelled,
   NULLIF(lpad(trim(b.visit_fields->>'cur_dep'),3,'0'),'000') AS current_dep,
   CASE WHEN trim(b.visit_fields->>'cur_dep_time') ~ '^([01]?[0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](\.[0-9]+)?$'
     THEN b.v_date+trim(b.visit_fields->>'cur_dep_time')::time END AS current_at
 FROM base b LEFT JOIN metric_service_times s ON s.vn=b.vn
 LEFT JOIN metric_rights r ON r.vn=b.vn LEFT JOIN metric_queue_latest q ON q.vn=b.vn
), metric_visit_status AS (
 SELECT v.*, CASE
   WHEN cancelled THEN 'cancelled'
   WHEN not_found THEN 'not_found'
   WHEN admitted THEN 'admitted'
   WHEN current_dep IN (/* HOME_DEPARTMENTS */) OR locked
     OR (pharmacy_done IS NOT NULL AND pharmacy_done>=COALESCE(greatest(screen_start,screen_done,doctor_start,doctor_done,pharmacy_start),pharmacy_done)) THEN 'home'
   WHEN (queue_dep IN (/* DOCTOR_DEPARTMENTS */) AND upper(trim(tx_status))='W' AND accepted IS NULL AND finished IS NULL
       AND (service_latest IS NULL OR queued>=service_latest)
       AND (current_dep IS NULL OR current_dep IN (/* DOCTOR_DEPARTMENTS */) OR current_at<queued))
     OR (screen_done IS NOT NULL AND screen_done>=COALESCE(screen_start,screen_done)
       AND doctor_start IS NULL AND doctor_done IS NULL AND pharmacy_start IS NULL AND pharmacy_done IS NULL
       AND screen_done>=service_latest AND (queue_latest IS NULL OR screen_done>=queue_latest)
       AND (current_dep IS NULL OR current_dep IN (/* DOCTOR_DEPARTMENTS */) OR current_at<=screen_done
         OR (current_at IS NULL AND current_dep IN(SELECT depcode FROM metric_service_roles WHERE field='service11')))) THEN 'waiting_doctor'
   ELSE 'other' END AS service_status
 FROM metric_visit_flags v
), service_status_summary AS (
 SELECT CASE WHEN /* CANCELLATION_DEPARTMENTS_AVAILABLE */ THEN (SELECT count(*) FROM metric_cancellations WHERE in_report AND depcode IN(SELECT code FROM departments)) END AS cancelled,
   CASE WHEN /* CANCELLATION_DEPARTMENTS_AVAILABLE */ THEN (SELECT count(DISTINCT hn) FROM metric_cancellations WHERE in_report AND depcode IN(SELECT code FROM departments)) END AS cancelled_patients,
   CASE WHEN /* CANCELLATION_DEPARTMENTS_AVAILABLE */ THEN (SELECT count(*) FROM metric_cancellations WHERE in_report AND depcode IS NULL) END AS cancelled_unmapped,
   count(*) FILTER(WHERE not_found) AS not_found,
   count(DISTINCT hn) FILTER(WHERE not_found) AS not_found_patients,
   count(*) FILTER(WHERE service_status='waiting_doctor') AS waiting_doctor,
   count(DISTINCT hn) FILTER(WHERE service_status='waiting_doctor') AS waiting_doctor_patients,
   count(*) FILTER(WHERE service_status='home') AS home,
   count(DISTINCT hn) FILTER(WHERE service_status='home') AS home_patients,
   count(*) FILTER(WHERE service_status='other') AS other,
   CASE WHEN /* CANCELLATION_DEPARTMENTS_AVAILABLE */ THEN count(*) FILTER(WHERE cancelled AND not_found AND EXISTS(
     SELECT 1 FROM metric_cancellations c WHERE c.vn=metric_visit_status.vn AND c.in_report
       AND c.depcode IN(SELECT code FROM departments)
   )) END AS cancellation_not_found_overlap
 FROM metric_visit_status
)
