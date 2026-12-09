-- Read-only. Set the date/queue below to the day shown in the screenshot.
-- Output contains no VN, HN, name, CID or clinical measurements.
WITH parameters AS (
    SELECT (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Bangkok')::date AS visit_date,
           '232'::text AS queue_no
), matches AS (
    SELECT DISTINCT o.vn, o.vstdate, o.vsttime, o.cur_dep, o.cur_dep_time
    FROM ovst o CROSS JOIN parameters p
    WHERE o.vstdate = p.visit_date AND trim(o.oqueue::text) = p.queue_no
), targets AS (
    SELECT row_number() OVER (ORDER BY vsttime, vn) AS visit_ref, * FROM matches
), records AS (
    SELECT t.visit_ref, t.vstdate, 'ovst'::text AS source,
           'vsttime'::text AS field, NULL::text AS depcode, t.vsttime::text AS recorded_value
    FROM targets t
    UNION ALL
    SELECT t.visit_ref, t.vstdate, 'ovst', 'cur_dep_time', t.cur_dep::text, t.cur_dep_time::text
    FROM targets t
    UNION ALL
    SELECT t.visit_ref, t.vstdate, 'service_time', 'service' || n::text,
           to_jsonb(st)->>('service' || n::text || '_dep'),
           to_jsonb(st)->>('service' || n::text)
    FROM targets t JOIN service_time st ON st.vn=t.vn CROSS JOIN generate_series(1,20) n
    UNION ALL
    SELECT t.visit_ref,t.vstdate,'opd_dep_queue',e.field,q.depcode::text,e.value
    FROM targets t JOIN opd_dep_queue q ON q.vn=t.vn
    CROSS JOIN LATERAL (VALUES
      ('queue_datetime',q.queue_datetime::text),('accept_datetime',q.accept_datetime::text),
      ('finish_datetime',q.finish_datetime::text),('tx_status',q.tx_status::text)
    ) e(field,value)
    UNION ALL
    SELECT t.visit_ref,t.vstdate,'opdscreen',e.field,os.screen_dep::text,to_jsonb(os)->>e.field
    FROM targets t JOIN opdscreen os ON os.vn=t.vn
    CROSS JOIN (VALUES ('begintime'),('outtime'),('endtime'),('update_datetime')) e(field)
)
SELECT visit_ref,vstdate,source,field,depcode,recorded_value
FROM records ORDER BY visit_ref,source,field,recorded_value;
