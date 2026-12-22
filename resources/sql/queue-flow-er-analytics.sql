-- Template / reference PostgreSQL query for ER Aun-Jai 2570 analytics.
-- Strictly ASCII-only (WIN874-safe) for HOSxP XE v4 (Read-Only).
-- Zero PII: raw hn, cid, fname, lname, birthday, update_staff are NEVER emitted.
-- Note: QueueFlowErService dynamically builds the live query with schema checks
-- so missing optional columns/tables degrade gracefully to NULL.

WITH params AS (
    SELECT
        CAST(:start_date AS date) AS start_date,
        CAST(:end_date AS date) AS end_date
),
ost_er AS (
    SELECT
        ost.vn,
        MIN(ost.service_begin_datetime::timestamp) AS ost_begin_dt,
        MAX(ost.service_end_datetime::timestamp) AS ost_end_dt
    FROM ovst_service_time ost
    INNER JOIN ovst o_ost ON o_ost.vn = ost.vn
    CROSS JOIN params pa
    WHERE o_ost.vstdate::date BETWEEN pa.start_date AND pa.end_date
      AND UPPER(BTRIM(COALESCE(ost.ovst_service_time_type_code::text, ''))) = 'OPD-ER'
    GROUP BY ost.vn
),
lab_agg AS (
    SELECT
        lh.vn,
        MIN(
            CASE
                WHEN lh.order_date IS NOT NULL
                     AND substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.order_date::date + substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END
        ) AS lab_order_dt,
        MAX(
            CASE
                WHEN lh.report_date IS NOT NULL
                     AND substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.report_date::date + substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END
        ) AS lab_report_dt
    FROM lab_head lh
    INNER JOIN ovst o_lab ON o_lab.vn = lh.vn
    CROSS JOIN params pa
    WHERE o_lab.vstdate::date BETWEEN pa.start_date AND pa.end_date
    GROUP BY lh.vn
),
xray_agg AS (
    SELECT
        xr.vn,
        MIN(
            COALESCE(
                CASE
                    WHEN xr.request_date IS NOT NULL
                         AND substring(xr.request_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                        THEN xr.request_date::date + substring(xr.request_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
                END,
                xr.order_datetime::timestamp
            )
        ) AS xray_order_dt,
        MAX(
            COALESCE(
                CASE
                    WHEN xr.confirm_radiology_date IS NOT NULL
                         AND substring(xr.confirm_radiology_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                        THEN xr.confirm_radiology_date::date + substring(xr.confirm_radiology_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
                END,
                CASE
                    WHEN xr.confirm_read_date IS NOT NULL
                         AND substring(xr.confirm_read_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                        THEN xr.confirm_read_date::date + substring(xr.confirm_read_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
                END,
                CASE
                    WHEN xr.report_date IS NOT NULL
                         AND substring(xr.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                        THEN xr.report_date::date + substring(xr.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
                END,
                CASE
                    WHEN xr.accept_date IS NOT NULL
                         AND substring(xr.accept_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                        THEN xr.accept_date::date + substring(xr.accept_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
                END
            )
        ) AS xray_report_dt
    FROM xray_report xr
    INNER JOIN ovst o_xr ON o_xr.vn = xr.vn
    CROSS JOIN params pa
    WHERE o_xr.vstdate::date BETWEEN pa.start_date AND pa.end_date
    GROUP BY xr.vn
)
SELECT
    er.vn,
    o.oqueue,
    o.vstdate::date AS vstdate,
    o.vsttime::text AS vsttime,
    er.enter_er_time::text AS enter_er_time,
    er.triage_datetime::text AS triage_datetime,
    er.time_to_triage_second,
    er.doctor_tx_time::text AS doctor_tx_time,
    er.disposition_decision_datetime::text AS disposition_decision_datetime,
    er.finish_time::text AS finish_time,
    er.leave_datetime::text AS leave_datetime,
    er.er_emergency_type::text AS er_emergency_type,
    eet.name::text AS er_emergency_type_name,
    er.observe::text AS observe_flag,
    er.er_leave_status_id::text AS er_leave_status_id,
    els.er_leave_status_name::text AS er_leave_status_name,
    er.brain_imaging_start_datetime::text AS brain_imaging_start_datetime,
    er.stroke_needle_datetime::text AS stroke_needle_datetime,
    er.ecg_performed_datetime::text AS ecg_performed_datetime,
    er.stemi_balloon_datetime::text AS stemi_balloon_datetime,
    er.sepsis_recognition_datetime::text AS sepsis_recognition_datetime,
    er.antibiotics_datetime::text AS antibiotics_datetime,
    CASE WHEN EXISTS (SELECT 1 FROM ipt i WHERE i.vn = o.vn) THEN 1 ELSE 0 END AS admit_flag,
    CASE WHEN EXISTS (SELECT 1 FROM referout ro WHERE ro.vn = o.vn) THEN 1 ELSE 0 END AS refer_flag,
    ost_er.ost_begin_dt::text AS ost_er_begin_dt,
    ost_er.ost_end_dt::text AS ost_er_end_dt,
    lab_agg.lab_order_dt::text AS lab_order_dt,
    lab_agg.lab_report_dt::text AS lab_report_dt,
    xray_agg.xray_order_dt::text AS xray_order_dt,
    xray_agg.xray_report_dt::text AS xray_report_dt
FROM er_regist er
INNER JOIN ovst o ON o.vn = er.vn
LEFT JOIN er_emergency_type eet ON er.er_emergency_type = eet.er_emergency_type
LEFT JOIN er_leave_status els ON er.er_leave_status_id = els.er_leave_status_id
LEFT JOIN ost_er ON ost_er.vn = o.vn
LEFT JOIN lab_agg ON lab_agg.vn = o.vn
LEFT JOIN xray_agg ON xray_agg.vn = o.vn
CROSS JOIN params pa
WHERE o.vstdate::date BETWEEN pa.start_date AND pa.end_date
  AND NULLIF(BTRIM(o.vn::text), '') IS NOT NULL
ORDER BY o.vstdate DESC, o.vsttime DESC;
