WITH params AS (
    SELECT
        CAST(:start_date AS date) AS start_date,
        CAST(:end_date AS date) AS end_date,
        CAST(:time_window AS text) AS time_window,
        CAST(:day_type AS text) AS day_type,
        CAST(:visit_group AS text) AS visit_group,
        CAST(:lab_filter AS text) AS lab_filter,
        CAST(:depcode AS text) AS depcode,
        CAST(:exclude_one_stop AS integer) AS exclude_one_stop,
        CAST(:exclude_annual_blood AS integer) AS exclude_annual_blood,
        CAST(:exclude_abnormal AS integer) AS exclude_abnormal,
        CAST(:exclude_lunch_break AS integer) AS exclude_lunch_break,
        CAST(:only_lunch_break AS integer) AS only_lunch_break,
        CAST(:exclude_retroactive AS integer) AS exclude_retroactive,
        CAST(:include_outliers AS integer) AS include_outliers,
        CAST(:min_valid_total_minutes AS numeric) AS min_valid_total_minutes,
        CAST(:max_segment_minutes AS numeric) AS max_segment_minutes,
        CAST(:bucket_minutes AS integer) AS bucket_minutes
),
base_visits AS MATERIALIZED (
    SELECT
        o.vn,
        NULLIF(btrim(o.hn::text), '') AS patient_key,
        o.vstdate::date AS visit_date,
        substring(o.vsttime::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time AS open_time,
        CASE
            WHEN substring(o.vsttime::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                THEN o.vstdate::date + substring(o.vsttime::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
        END AS open_ts,
        CASE
            WHEN NULLIF(btrim(COALESCE(o.main_dep::text, '')), '') IS NOT NULL
                THEN lpad(btrim(o.main_dep::text), 3, '0')
            ELSE ''
        END AS main_dep,
        (
            extract(isodow FROM o.vstdate::date) >= 6
            OR EXISTS (
                SELECT 1
                FROM holiday h
                WHERE h.holiday_date::date = o.vstdate::date
            )
        ) AS is_holiday,
        EXISTS (
            SELECT 1
            FROM oapp a
            WHERE a.hn = o.hn
              AND a.nextdate::date = o.vstdate::date
              AND NULLIF(btrim(a.hn::text), '') IS NOT NULL
        ) AS is_appointed,
        EXISTS (
            SELECT 1
            FROM lab_head lh
            WHERE lh.vn = o.vn
        ) AS has_lab,
        EXISTS (
            SELECT 1
            FROM xray_head xh
            WHERE xh.vn = o.vn
        ) AS has_xray,
        (btrim(COALESCE(o.spclty::text, '')) IN ('31', '031')) AS is_annual_blood_spclty,
        (
            NULLIF(btrim(COALESCE(o.an::text, '')), '') IS NOT NULL
            OR EXISTS (SELECT 1 FROM ipt i WHERE i.vn = o.vn)
        ) AS is_admit_visit,
        EXISTS (SELECT 1 FROM er_regist er WHERE er.vn = o.vn) AS is_er_visit,
        EXISTS (SELECT 1 FROM ovst_cancel oc WHERE oc.vn = o.vn) AS is_cancelled_visit,
        EXISTS (
            SELECT 1
            FROM ovstdiag od
            WHERE od.vn = o.vn
              AND replace(upper(btrim(COALESCE(od.icd10::text, ''))), '.', '') = 'Z532'
        ) AS is_left_without_seen,
        (
            (
                NULLIF(btrim(COALESCE(o.main_dep::text, '')), '') IS NOT NULL
                AND lpad(btrim(o.main_dep::text), 3, '0') NOT IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
            )
            OR EXISTS (
                SELECT 1
                FROM ovst_service_time ost_os
                WHERE ost_os.vn = o.vn
                  AND (
                      UPPER(btrim(COALESCE(ost_os.ovst_service_time_type_code::text, ''))) IN ('OPD-ER', 'OPD-DENTAL', 'OPD-PCU')
                      OR (
                          NULLIF(btrim(COALESCE(ost_os.depcode::text, '')), '') IS NOT NULL
                          AND lpad(btrim(ost_os.depcode::text), 3, '0') NOT IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
                      )
                  )
            )
            OR NOT (
                (
                    NULLIF(btrim(COALESCE(o.main_dep::text, '')), '') IS NOT NULL
                    AND lpad(btrim(o.main_dep::text), 3, '0') IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
                )
                OR EXISTS (
                    SELECT 1
                    FROM ovst_service_time ost_opd
                    WHERE ost_opd.vn = o.vn
                      AND lpad(btrim(COALESCE(ost_opd.depcode::text, '')), 3, '0') IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
                )
            )
        ) AS is_one_stop_visit
    FROM ovst o
    CROSS JOIN params p
    WHERE o.vstdate::date BETWEEN p.start_date AND p.end_date
      AND NULLIF(btrim(o.vn::text), '') IS NOT NULL
),
context_visits AS MATERIALIZED (
    SELECT
        v.*,
        (v.has_lab OR v.has_xray) AS has_lab_or_xray,
        (p.exclude_one_stop = 1 AND v.is_one_stop_visit) AS excl_one_stop,
        (
            NOT (p.exclude_one_stop = 1 AND v.is_one_stop_visit)
            AND p.exclude_annual_blood = 1
            AND v.is_annual_blood_spclty
        ) AS excl_annual_blood,
        (
            NOT (p.exclude_one_stop = 1 AND v.is_one_stop_visit)
            AND NOT (p.exclude_annual_blood = 1 AND v.is_annual_blood_spclty)
            AND p.exclude_abnormal = 1
            AND v.is_admit_visit
        ) AS excl_admit,
        (
            NOT (p.exclude_one_stop = 1 AND v.is_one_stop_visit)
            AND NOT (p.exclude_annual_blood = 1 AND v.is_annual_blood_spclty)
            AND p.exclude_abnormal = 1
            AND NOT v.is_admit_visit
            AND v.is_er_visit
        ) AS excl_er,
        (
            NOT (p.exclude_one_stop = 1 AND v.is_one_stop_visit)
            AND NOT (p.exclude_annual_blood = 1 AND v.is_annual_blood_spclty)
            AND p.exclude_abnormal = 1
            AND NOT v.is_admit_visit
            AND NOT v.is_er_visit
            AND v.is_cancelled_visit
        ) AS excl_cancelled,
        (
            NOT (p.exclude_one_stop = 1 AND v.is_one_stop_visit)
            AND NOT (p.exclude_annual_blood = 1 AND v.is_annual_blood_spclty)
            AND p.exclude_abnormal = 1
            AND NOT v.is_admit_visit
            AND NOT v.is_er_visit
            AND NOT v.is_cancelled_visit
            AND v.is_left_without_seen
        ) AS excl_left_without_seen
    FROM base_visits v
    CROSS JOIN params p
    WHERE v.open_ts IS NOT NULL
      AND (
          p.time_window = 'all'
          OR (p.time_window = '0700_1630' AND v.open_time BETWEEN time '07:00:00' AND time '16:30:00')
          OR (p.time_window = 'office' AND v.open_time BETWEEN time '08:30:00' AND time '16:30:00')
          OR (p.time_window = 'after_hours' AND (v.open_time < time '08:30:00' OR v.open_time > time '16:30:00'))
      )
      AND (
          p.day_type = 'all'
          OR (p.day_type = 'workday' AND NOT v.is_holiday)
          OR (p.day_type = 'holiday' AND v.is_holiday)
      )
      AND (
          p.visit_group = 'all'
          OR (p.visit_group = 'appointed' AND v.is_appointed)
          OR (p.visit_group = 'walk_in' AND NOT v.is_appointed)
      )
      AND (
          p.lab_filter = 'all'
          OR (p.lab_filter = 'with_lab' AND v.has_lab)
          OR (p.lab_filter = 'without_lab' AND NOT v.has_lab)
      )
      AND (
          p.depcode = 'all'
          OR v.main_dep = p.depcode
          OR EXISTS (
              SELECT 1
              FROM ovst_service_time ostf
              WHERE ostf.vn = v.vn
                AND lpad(btrim(COALESCE(ostf.depcode::text, '')), 3, '0') = p.depcode
          )
      )
),
filtered_visits AS MATERIALIZED (
    SELECT v.*
    FROM context_visits v
    WHERE NOT v.excl_one_stop
      AND NOT v.excl_annual_blood
      AND NOT v.excl_admit
      AND NOT v.excl_er
      AND NOT v.excl_cancelled
      AND NOT v.excl_left_without_seen
),
raw_ost AS MATERIALIZED (
    SELECT
        ost.ovst_service_time_id::bigint AS event_id,
        ost.vn,
        v.open_ts,
        CASE
            WHEN NULLIF(btrim(COALESCE(ost.depcode::text, '')), '') IS NOT NULL
                THEN lpad(btrim(ost.depcode::text), 3, '0')
            ELSE ''
        END AS depcode,
        UPPER(btrim(COALESCE(ost.ovst_service_time_type_code::text, ''))) AS type_code,
        'ovst_service_time'::text AS source,
        ost.service_begin_datetime::timestamp AS begin_ts,
        CASE
            WHEN COALESCE(ost.service_time_second, 0) > 0
                THEN LEAST(
                    COALESCE(
                        ost.service_end_datetime::timestamp,
                        ost.service_begin_datetime::timestamp + make_interval(secs => ost.service_time_second::double precision)
                    ),
                    ost.service_begin_datetime::timestamp + make_interval(secs => ost.service_time_second::double precision)
                )
            ELSE COALESCE(
                GREATEST(ost.service_end_datetime::timestamp, ost.service_begin_datetime::timestamp),
                ost.service_begin_datetime::timestamp
            )
        END AS effective_end_ts,
        CASE
            WHEN COALESCE(ost.service_time_second, 0) > 0
                THEN ost.service_time_second::numeric / 60.0
            WHEN ost.service_end_datetime IS NOT NULL
                 AND ost.service_begin_datetime IS NOT NULL
                 AND ost.service_end_datetime >= ost.service_begin_datetime
                THEN extract(epoch FROM (ost.service_end_datetime::timestamp - ost.service_begin_datetime::timestamp))::numeric / 60.0
            ELSE 0::numeric
        END AS raw_service_min
    FROM ovst_service_time ost
    JOIN filtered_visits v ON v.vn = ost.vn
    CROSS JOIN params p
    WHERE ost.service_begin_datetime IS NOT NULL
      AND (
          p.exclude_one_stop = 0
          OR (
              lpad(btrim(COALESCE(ost.depcode::text, '')), 3, '0') IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
              AND UPPER(btrim(COALESCE(ost.ovst_service_time_type_code::text, ''))) NOT IN ('OPD-ER', 'OPD-DENTAL', 'OPD-PCU')
          )
      )
),
service_time_finance_fallback AS (
    SELECT DISTINCT ON (v.vn)
        -2::bigint AS event_id,
        v.vn,
        v.open_ts,
        '007'::text AS depcode,
        'OPD-FINANCE'::text AS type_code,
        'service_time'::text AS source,
        (st.vstdate::date + substring(st.service6::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time) AS begin_ts,
        (st.vstdate::date + substring(st.service6::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time) AS effective_end_ts,
        0::numeric AS raw_service_min
    FROM filtered_visits v
    JOIN service_time st ON st.vn = v.vn
    WHERE st.vstdate IS NOT NULL
      AND st.service6 IS NOT NULL
      AND substring(st.service6::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
      AND lpad(btrim(COALESCE(st.service6_dep::text, '')), 3, '0') = '007'
      AND NOT EXISTS (
          SELECT 1
          FROM raw_ost ro
          WHERE ro.vn = v.vn
            AND (ro.type_code = 'OPD-FINANCE' OR ro.depcode IN ('007', '039'))
      )
    ORDER BY v.vn, st.service6
),
service_time_rx_fallback AS (
    SELECT DISTINCT ON (v.vn)
        -1::bigint AS event_id,
        v.vn,
        v.open_ts,
        '010'::text AS depcode,
        'OPD-RX-DISPENSE'::text AS type_code,
        'service_time'::text AS source,
        (st.vstdate::date + substring(st.service7::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time) AS begin_ts,
        (st.vstdate::date + substring(st.service7::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time) AS effective_end_ts,
        0::numeric AS raw_service_min
    FROM filtered_visits v
    JOIN service_time st ON st.vn = v.vn
    WHERE st.vstdate IS NOT NULL
      AND st.service7 IS NOT NULL
      AND substring(st.service7::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
      AND lpad(btrim(COALESCE(st.service7_dep::text, '')), 3, '0') = '010'
      AND NOT EXISTS (
          SELECT 1
          FROM raw_ost ro
          WHERE ro.vn = v.vn
            AND (ro.type_code IN ('OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE') OR ro.depcode IN ('010', '034'))
      )
    ORDER BY v.vn, st.service7
),
rcpt_fallback AS (
    SELECT DISTINCT ON (v.vn)
        0::bigint AS event_id,
        v.vn,
        v.open_ts,
        '007'::text AS depcode,
        'OPD-FINANCE'::text AS type_code,
        'rcpt_print'::text AS source,
        rp_ts.bill_ts AS begin_ts,
        rp_ts.bill_ts AS effective_end_ts,
        0::numeric AS raw_service_min
    FROM filtered_visits v
    JOIN rcpt_print rp ON rp.vn = v.vn
    CROSS JOIN LATERAL (
        SELECT COALESCE(
            CASE
                WHEN rp.bill_date_time IS NOT NULL
                     AND btrim(rp.bill_date_time::text) ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}[ T][0-9]{1,2}:[0-9]{2}'
                    THEN btrim(rp.bill_date_time::text)::timestamp
            END,
            CASE
                WHEN rp.bill_date IS NOT NULL
                     AND btrim(rp.bill_date::text) ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                     AND substring(rp.bill_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN rp.bill_date::date + substring(rp.bill_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END
        ) AS bill_ts
    ) rp_ts
    WHERE rp_ts.bill_ts IS NOT NULL
      AND NOT EXISTS (
          SELECT 1
          FROM raw_ost ro
          WHERE ro.vn = v.vn
            AND (ro.type_code = 'OPD-FINANCE' OR ro.depcode IN ('007', '039'))
      )
      AND NOT EXISTS (
          SELECT 1
          FROM service_time_finance_fallback stf
          WHERE stf.vn = v.vn
      )
    ORDER BY v.vn, rp_ts.bill_ts
),
all_events_raw AS MATERIALIZED (
    SELECT * FROM raw_ost
    UNION ALL
    SELECT * FROM service_time_finance_fallback
    UNION ALL
    SELECT * FROM service_time_rx_fallback
    UNION ALL
    SELECT * FROM rcpt_fallback
),
visit_anchor_bounds AS (
    SELECT
        vn,
        max(effective_end_ts) FILTER (WHERE type_code = 'OPD-RX-DISPENSE') AS rx_dispense_end_ts,
        min(effective_end_ts) FILTER (WHERE type_code = 'OPD-DOCTOR' OR depcode = '009') AS first_doctor_end_ts,
        min(effective_end_ts) FILTER (WHERE type_code = 'OPD-FINANCE' OR depcode IN ('007', '039')) AS first_finance_end_ts,
        min(effective_end_ts) FILTER (WHERE type_code = 'OPD-RX-ENTRY') AS first_rx_entry_end_ts
    FROM all_events_raw
    GROUP BY vn
),
ordered_raw_events AS (
    SELECT
        e.*,
        LAG(e.effective_end_ts) OVER (PARTITION BY e.vn ORDER BY e.begin_ts, e.event_id) AS raw_prev_end_ts
    FROM all_events_raw e
),
tagged_events AS MATERIALIZED (
    SELECT
        e.*,
        (
            (e.type_code = 'OPD-FINANCE' OR e.depcode IN ('007', '039'))
            AND vab.rx_dispense_end_ts IS NOT NULL
            AND e.begin_ts > (vab.rx_dispense_end_ts + interval '30 minutes')
        ) AS is_batch_billing,
        (
            e.begin_ts < (e.open_ts - interval '5 minutes')
            OR (
                e.begin_ts::date > e.open_ts::date
                AND extract(epoch FROM (e.begin_ts - e.open_ts)) > 14400
            )
            OR (
                e.type_code IN ('OPD-RX-DISPENSE', 'OPD-RX-CHECK')
                AND (
                    (vab.first_finance_end_ts IS NOT NULL AND e.begin_ts > (vab.first_finance_end_ts + interval '60 minutes'))
                    OR (vab.first_rx_entry_end_ts IS NOT NULL AND e.begin_ts > (vab.first_rx_entry_end_ts + interval '150 minutes'))
                )
            )
            OR (
                e.raw_prev_end_ts IS NOT NULL
                AND e.begin_ts > (e.raw_prev_end_ts + interval '120 minutes')
                AND (
                    (vab.first_doctor_end_ts IS NOT NULL AND e.begin_ts > vab.first_doctor_end_ts)
                    OR (vab.first_finance_end_ts IS NOT NULL AND e.begin_ts > vab.first_finance_end_ts)
                    OR (vab.rx_dispense_end_ts IS NOT NULL AND e.begin_ts > vab.rx_dispense_end_ts)
                )
            )
        ) AS is_audit_anomaly
    FROM ordered_raw_events e
    LEFT JOIN visit_anchor_bounds vab ON vab.vn = e.vn
),
visit_lunch_check AS MATERIALIZED (
    SELECT
        v.vn,
        (
            v.open_ts < (v.visit_date + time '13:00:00')
            AND (
                v.open_time >= time '12:00:00'
                OR COALESCE(te_end.real_end_ts, v.open_ts) > (v.visit_date + time '12:00:00')
            )
        ) AS is_lunch_overlap
    FROM filtered_visits v
    LEFT JOIN (
        SELECT te.vn, max(te.effective_end_ts) AS real_end_ts
        FROM tagged_events te
        CROSS JOIN params p
        WHERE (
            p.exclude_retroactive = 0
            OR (NOT te.is_batch_billing AND NOT te.is_audit_anomaly)
        )
        GROUP BY te.vn
    ) te_end ON te_end.vn = v.vn
),
effective_visits AS MATERIALIZED (
    SELECT v.*
    FROM filtered_visits v
    JOIN visit_lunch_check vlc ON vlc.vn = v.vn
    CROSS JOIN params p
    WHERE (p.only_lunch_break = 1 AND vlc.is_lunch_overlap)
       OR (p.only_lunch_break = 0 AND (p.exclude_lunch_break = 0 OR NOT vlc.is_lunch_overlap))
),
sequenced_events AS MATERIALIZED (
    SELECT
        e.event_id,
        e.vn,
        e.open_ts,
        e.depcode,
        COALESCE(NULLIF(btrim(k.department::text), ''), 'แผนก ' || NULLIF(e.depcode, ''), 'ไม่ระบุแผนก') AS department,
        e.type_code,
        e.source,
        e.begin_ts,
        e.effective_end_ts,
        e.raw_service_min,
        CASE
            WHEN e.type_code IN ('OPD-ER', 'OPD-DENTAL', 'OPD-PCU')
                 OR (
                     e.depcode <> ''
                     AND e.depcode NOT IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
                 )
                THEN 'one_stop_' || COALESCE(NULLIF(e.depcode, ''), 'other')
            WHEN e.type_code = 'OPD-NEW-VISIT' OR e.depcode = '006' THEN 'open_visit'
            WHEN e.type_code IN ('OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE') OR e.depcode IN ('010', '034') THEN 'pharmacy'
            WHEN e.type_code = 'OPD-FINANCE' OR e.depcode IN ('007', '039') THEN 'finance'
            WHEN e.depcode IN ('008', '046') THEN 'post_doctor'
            WHEN e.depcode IN ('001', '017') THEN 'lab'
            WHEN e.depcode IN ('031', '024', '026', '027', '038', '041', '042', '040', '043') THEN 'screen'
            WHEN e.depcode = '009' THEN 'doctor'
            WHEN e.type_code = 'OPD-SCREEN' THEN 'screen'
            WHEN e.type_code = 'OPD-DOCTOR' THEN 'doctor'
            ELSE 'screen'
        END AS node_id,
        ROW_NUMBER() OVER (PARTITION BY e.vn ORDER BY e.begin_ts, e.event_id) AS step_no,
        LAG(e.effective_end_ts) OVER (PARTITION BY e.vn ORDER BY e.begin_ts, e.event_id) AS prev_end_ts,
        lpad(extract(hour FROM e.begin_ts)::int::text, 2, '0')
            || ':'
            || CASE
                   WHEN p.bucket_minutes = 30 AND extract(minute FROM e.begin_ts)::int >= 30 THEN '30'
                   ELSE '00'
               END AS slot
    FROM tagged_events e
    JOIN effective_visits ev ON ev.vn = e.vn
    CROSS JOIN params p
    LEFT JOIN kskdepartment k
        ON lpad(btrim(COALESCE(k.depcode::text, '')), 3, '0') = e.depcode
    WHERE (
        p.exclude_retroactive = 0
        OR (NOT e.is_batch_billing AND NOT e.is_audit_anomaly)
    )
),
cleaned_events AS MATERIALIZED (
    SELECT
        s.*,
        CASE
            WHEN s.step_no = 1
                THEN extract(epoch FROM (s.begin_ts - s.open_ts))::numeric / 60.0
            ELSE extract(epoch FROM (s.begin_ts - s.prev_end_ts))::numeric / 60.0
        END AS raw_wait_before_min,
        CASE
            WHEN p.include_outliers = 1
                THEN CASE
                         WHEN s.step_no = 1 THEN extract(epoch FROM (s.begin_ts - s.open_ts))::numeric / 60.0
                         ELSE extract(epoch FROM (s.begin_ts - s.prev_end_ts))::numeric / 60.0
                     END
            WHEN (
                CASE
                    WHEN s.step_no = 1 THEN extract(epoch FROM (s.begin_ts - s.open_ts))::numeric / 60.0
                    ELSE extract(epoch FROM (s.begin_ts - s.prev_end_ts))::numeric / 60.0
                END
            ) BETWEEN 0 AND p.max_segment_minutes
                THEN CASE
                         WHEN s.step_no = 1 THEN extract(epoch FROM (s.begin_ts - s.open_ts))::numeric / 60.0
                         ELSE extract(epoch FROM (s.begin_ts - s.prev_end_ts))::numeric / 60.0
                     END
            ELSE NULL
        END AS wait_before_min,
        CASE
            WHEN p.include_outliers = 1 THEN s.raw_service_min
            WHEN s.raw_service_min BETWEEN 0 AND p.max_segment_minutes THEN s.raw_service_min
            ELSE NULL
        END AS service_min,
        CASE
            WHEN p.include_outliers = 0 AND (
                (
                    CASE
                        WHEN s.step_no = 1 THEN extract(epoch FROM (s.begin_ts - s.open_ts))::numeric / 60.0
                        ELSE extract(epoch FROM (s.begin_ts - s.prev_end_ts))::numeric / 60.0
                    END
                ) < 0
                OR (
                    CASE
                        WHEN s.step_no = 1 THEN extract(epoch FROM (s.begin_ts - s.open_ts))::numeric / 60.0
                        ELSE extract(epoch FROM (s.begin_ts - s.prev_end_ts))::numeric / 60.0
                    END
                ) > p.max_segment_minutes
                OR s.raw_service_min < 0
                OR s.raw_service_min > p.max_segment_minutes
            ) THEN true
            ELSE false
        END AS is_outlier_segment
    FROM sequenced_events s
    CROSS JOIN params p
),
lab_orders AS MATERIALIZED (
    SELECT
        lh.vn,
        lh.lab_order_number,
        ts.order_ts,
        ts.receive_ts,
        ts.report_ts,
        CASE
            WHEN ts.order_ts IS NOT NULL AND ts.receive_ts IS NOT NULL
                THEN CASE
                         WHEN p.include_outliers = 1
                             THEN extract(epoch FROM (ts.receive_ts - ts.order_ts))::numeric / 60.0
                         WHEN (extract(epoch FROM (ts.receive_ts - ts.order_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                             THEN extract(epoch FROM (ts.receive_ts - ts.order_ts))::numeric / 60.0
                     END
        END AS wait_receive_min,
        CASE
            WHEN ts.receive_ts IS NOT NULL AND ts.report_ts IS NOT NULL
                THEN CASE
                         WHEN p.include_outliers = 1
                             THEN extract(epoch FROM (ts.report_ts - ts.receive_ts))::numeric / 60.0
                         WHEN (extract(epoch FROM (ts.report_ts - ts.receive_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                             THEN extract(epoch FROM (ts.report_ts - ts.receive_ts))::numeric / 60.0
                     END
        END AS process_report_min,
        CASE
            WHEN ts.order_ts IS NOT NULL AND ts.report_ts IS NOT NULL
                THEN CASE
                         WHEN p.include_outliers = 1
                             THEN extract(epoch FROM (ts.report_ts - ts.order_ts))::numeric / 60.0
                         WHEN (extract(epoch FROM (ts.report_ts - ts.order_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                             THEN extract(epoch FROM (ts.report_ts - ts.order_ts))::numeric / 60.0
                     END
        END AS total_lab_min
    FROM lab_head lh
    JOIN effective_visits v ON v.vn = lh.vn
    CROSS JOIN params p
    CROSS JOIN LATERAL (
        SELECT
            CASE
                WHEN lh.order_date IS NOT NULL
                     AND substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.order_date::date + substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END AS order_ts,
            CASE
                WHEN lh.receive_date IS NOT NULL
                     AND substring(lh.receive_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.receive_date::date + substring(lh.receive_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END AS receive_ts,
            CASE
                WHEN lh.report_date IS NOT NULL
                     AND substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.report_date::date + substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END AS report_ts
    ) ts
),
lab_per_vn AS MATERIALIZED (
    SELECT
        vn,
        count(*) AS order_count,
        min(order_ts) AS first_order_ts,
        min(receive_ts) AS first_receive_ts,
        max(report_ts) AS last_report_ts,
        avg(wait_receive_min) AS wait_receive_min,
        avg(process_report_min) AS process_report_min,
        CASE
            WHEN min(order_ts) IS NOT NULL AND max(report_ts) IS NOT NULL THEN
                CASE
                    WHEN (SELECT include_outliers FROM params) = 1
                        THEN extract(epoch FROM (max(report_ts) - min(order_ts)))::numeric / 60.0
                    WHEN (extract(epoch FROM (max(report_ts) - min(order_ts)))::numeric / 60.0) BETWEEN 0 AND (SELECT max_segment_minutes FROM params)
                        THEN extract(epoch FROM (max(report_ts) - min(order_ts)))::numeric / 60.0
                    ELSE avg(total_lab_min)
                END
            ELSE avg(total_lab_min)
        END AS total_lab_min
    FROM lab_orders
    GROUP BY vn
),
visit_event_agg AS MATERIALIZED (
    SELECT
        ce.vn,
        count(*) AS event_count,
        max(ce.effective_end_ts) AS last_event_end_ts,
        bool_or(ce.is_outlier_segment) AS has_outlier_segment,
        bool_or(ce.type_code IN ('OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE') OR ce.depcode IN ('010', '034')) AS has_rx,
        bool_or(ce.type_code = 'OPD-FINANCE' OR ce.depcode IN ('007', '039')) AS has_finance,
        bool_or(ce.depcode IN ('008', '046')) AS has_post_doctor,
        sum(ce.service_min) FILTER (WHERE ce.type_code = 'OPD-NEW-VISIT' OR ce.depcode = '006') AS new_visit_min,
        min(ce.begin_ts) FILTER (WHERE ce.node_id = 'screen') AS first_screen_begin_ts,
        max(ce.effective_end_ts) FILTER (WHERE ce.node_id = 'screen') AS last_screen_end_ts,
        sum(ce.service_min) FILTER (WHERE ce.node_id = 'screen') AS service_screen_min,
        min(ce.begin_ts) FILTER (WHERE ce.type_code = 'OPD-DOCTOR' OR ce.depcode = '009') AS first_doctor_begin_ts,
        sum(ce.service_min) FILTER (WHERE ce.type_code = 'OPD-DOCTOR' OR ce.depcode = '009') AS service_doctor_min,
        sum(COALESCE(ce.wait_before_min, 0) + COALESCE(ce.service_min, 0)) FILTER (WHERE ce.depcode IN ('008', '046')) AS post_doctor_min,
        min(ce.wait_before_min) FILTER (WHERE ce.type_code = 'OPD-FINANCE' OR ce.depcode IN ('007', '039')) AS wait_to_finance_min,
        sum(ce.service_min) FILTER (WHERE ce.type_code = 'OPD-FINANCE' OR ce.depcode IN ('007', '039')) AS service_finance_min,
        sum(ce.wait_before_min) FILTER (WHERE ce.type_code IN ('OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE') OR ce.depcode IN ('010', '034')) AS wait_rx_total_min,
        sum(ce.service_min) FILTER (WHERE ce.type_code IN ('OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE') OR ce.depcode IN ('010', '034')) AS service_rx_min
    FROM cleaned_events ce
    GROUP BY ce.vn
),
screen_before_doctor AS (
    SELECT
        ce.vn,
        max(ce.effective_end_ts) AS last_screen_before_doctor_end_ts
    FROM cleaned_events ce
    JOIN visit_event_agg vea ON vea.vn = ce.vn
    WHERE vea.first_doctor_begin_ts IS NOT NULL
      AND ce.node_id = 'screen'
      AND ce.effective_end_ts <= vea.first_doctor_begin_ts
    GROUP BY ce.vn
),
visit_metrics AS MATERIALIZED (
    SELECT
        v.vn,
        v.patient_key,
        v.visit_date,
        v.open_time,
        v.open_ts,
        v.is_appointed,
        v.has_lab,
        v.has_xray,
        v.has_lab_or_xray,
        (vea.first_screen_begin_ts IS NOT NULL) AS has_screen,
        (vea.first_doctor_begin_ts IS NOT NULL) AS has_doctor,
        COALESCE(vea.has_rx OR vea.has_finance OR vea.has_post_doctor, false) AS has_exit,
        lpad(extract(hour FROM v.open_ts)::int::text, 2, '0')
            || ':'
            || CASE
                   WHEN p.bucket_minutes = 30 AND extract(minute FROM v.open_ts)::int >= 30 THEN '30'
                   ELSE '00'
               END AS open_slot,
        vea.new_visit_min,
        CASE
            WHEN vea.first_screen_begin_ts IS NOT NULL THEN
                CASE
                    WHEN p.include_outliers = 1
                        THEN extract(epoch FROM (vea.first_screen_begin_ts - v.open_ts))::numeric / 60.0
                    WHEN (extract(epoch FROM (vea.first_screen_begin_ts - v.open_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                        THEN extract(epoch FROM (vea.first_screen_begin_ts - v.open_ts))::numeric / 60.0
                END
        END AS open_to_screen_min,
        vea.service_screen_min,
        CASE
            WHEN vea.first_doctor_begin_ts IS NOT NULL
                 AND (lpv.last_report_ts IS NULL OR vea.first_doctor_begin_ts < lpv.last_report_ts)
                 AND COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts) IS NOT NULL THEN
                CASE
                    WHEN p.include_outliers = 1
                        THEN extract(epoch FROM (vea.first_doctor_begin_ts - COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts)))::numeric / 60.0
                    WHEN (extract(epoch FROM (vea.first_doctor_begin_ts - COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts)))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                        THEN extract(epoch FROM (vea.first_doctor_begin_ts - COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts)))::numeric / 60.0
                END
        END AS wait_to_doctor_min,
        CASE
            WHEN vea.first_doctor_begin_ts IS NOT NULL
                 AND lpv.last_report_ts IS NOT NULL
                 AND vea.first_doctor_begin_ts >= lpv.last_report_ts THEN
                CASE
                    WHEN p.include_outliers = 1
                        THEN extract(epoch FROM (vea.first_doctor_begin_ts - lpv.last_report_ts))::numeric / 60.0
                    WHEN (extract(epoch FROM (vea.first_doctor_begin_ts - lpv.last_report_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                        THEN extract(epoch FROM (vea.first_doctor_begin_ts - lpv.last_report_ts))::numeric / 60.0
                END
        END AS wait_to_doctor_after_lab_min,
        lpv.wait_receive_min AS lab_wait_receive_min,
        lpv.process_report_min AS lab_process_report_min,
        lpv.total_lab_min AS lab_total_min,
        vea.service_doctor_min,
        vea.post_doctor_min,
        vea.wait_to_finance_min,
        vea.service_finance_min,
        vea.wait_rx_total_min,
        vea.service_rx_min,
        CASE
            WHEN GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) IS NOT NULL THEN
                CASE
                    WHEN p.include_outliers = 1
                        THEN extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0
                    WHEN (extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0) BETWEEN p.min_valid_total_minutes AND p.max_segment_minutes
                        THEN extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0
                END
        END AS total_visit_min,
        CASE
            WHEN p.include_outliers = 0 AND (
                COALESCE(vea.has_outlier_segment, false)
                OR (
                    GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) IS NOT NULL
                    AND (
                        (extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0) < p.min_valid_total_minutes
                        OR (extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0) > p.max_segment_minutes
                    )
                )
            ) THEN true
            ELSE false
        END AS is_outlier_visit
    FROM effective_visits v
    CROSS JOIN params p
    LEFT JOIN visit_event_agg vea ON vea.vn = v.vn
    LEFT JOIN screen_before_doctor sbd ON sbd.vn = v.vn
    LEFT JOIN lab_per_vn lpv ON lpv.vn = v.vn
),
journey_events AS (
    SELECT
        ce.vn,
        ce.open_ts,
        ce.node_id,
        ce.begin_ts,
        ce.effective_end_ts,
        1 AS sort_order,
        ce.event_id AS sort_id
    FROM cleaned_events ce
    UNION ALL
    SELECT
        v.vn,
        v.open_ts,
        'lab'::text AS node_id,
        lpv.first_order_ts AS begin_ts,
        COALESCE(lpv.last_report_ts, lpv.first_receive_ts, lpv.first_order_ts) AS effective_end_ts,
        0 AS sort_order,
        0::bigint AS sort_id
    FROM effective_visits v
    JOIN lab_per_vn lpv ON lpv.vn = v.vn
    WHERE lpv.first_order_ts IS NOT NULL
),
journey_tagged AS (
    SELECT
        je.*,
        LAG(je.node_id) OVER (PARTITION BY je.vn ORDER BY je.begin_ts, je.sort_order, je.sort_id) AS prev_node_id
    FROM journey_events je
),
journey_grouped AS (
    SELECT
        jt.*,
        SUM(CASE WHEN jt.node_id IS DISTINCT FROM jt.prev_node_id THEN 1 ELSE 0 END)
            OVER (PARTITION BY jt.vn ORDER BY jt.begin_ts, jt.sort_order, jt.sort_id) AS grp
    FROM journey_tagged jt
),
node_runs AS (
    SELECT
        vn,
        grp,
        node_id,
        min(open_ts) AS open_ts,
        min(begin_ts) AS run_begin_ts,
        max(effective_end_ts) AS run_end_ts
    FROM journey_grouped
    GROUP BY vn, grp, node_id
),
node_runs_seq AS (
    SELECT
        nr.*,
        ROW_NUMBER() OVER (PARTITION BY nr.vn ORDER BY nr.grp) AS run_seq,
        LAG(nr.node_id) OVER (PARTITION BY nr.vn ORDER BY nr.grp) AS prev_run_node,
        LAG(nr.run_end_ts) OVER (PARTITION BY nr.vn ORDER BY nr.grp) AS prev_run_end_ts
    FROM node_runs nr
),
raw_transitions AS (
    SELECT
        vn,
        CASE WHEN run_seq = 1 THEN 'open_visit' ELSE prev_run_node END AS from_node,
        node_id AS to_node,
        CASE
            WHEN run_seq = 1
                THEN extract(epoch FROM (run_begin_ts - open_ts))::numeric / 60.0
            ELSE extract(epoch FROM (run_begin_ts - prev_run_end_ts))::numeric / 60.0
        END AS raw_wait_min
    FROM node_runs_seq
    WHERE CASE WHEN run_seq = 1 THEN 'open_visit' ELSE prev_run_node END IS DISTINCT FROM node_id
),
cleaned_transitions AS (
    SELECT
        rt.vn,
        rt.from_node,
        rt.to_node,
        CASE
            WHEN p.include_outliers = 1 THEN rt.raw_wait_min
            WHEN rt.raw_wait_min BETWEEN 0 AND p.max_segment_minutes THEN rt.raw_wait_min
            ELSE NULL
        END AS wait_min
    FROM raw_transitions rt
    CROSS JOIN params p
),
reconciliation_counts AS (
    SELECT
        count(*) AS raw_total_visits,
        count(*) FILTER (WHERE excl_one_stop) AS excluded_one_stop,
        count(*) FILTER (WHERE excl_annual_blood) AS excluded_annual_blood,
        count(*) FILTER (WHERE excl_admit) AS excluded_admit,
        count(*) FILTER (WHERE excl_er) AS excluded_er,
        count(*) FILTER (WHERE excl_cancelled) AS excluded_cancelled,
        count(*) FILTER (WHERE excl_left_without_seen) AS excluded_left_without_seen,
        count(*) FILTER (WHERE excl_admit OR excl_er OR excl_cancelled OR excl_left_without_seen) AS excluded_abnormal_total
    FROM context_visits
),
retroactive_counts AS (
    SELECT
        count(*) FILTER (WHERE p.exclude_retroactive = 1 AND te.is_batch_billing) AS excluded_batch_billing_events,
        count(*) FILTER (WHERE p.exclude_retroactive = 1 AND te.is_audit_anomaly) AS excluded_audit_events,
        count(*) FILTER (WHERE p.exclude_retroactive = 1 AND (te.is_batch_billing OR te.is_audit_anomaly)) AS excluded_retroactive_events
    FROM tagged_events te
    JOIN effective_visits ev ON ev.vn = te.vn
    CROSS JOIN params p
),
lunch_counts AS (
    SELECT
        count(DISTINCT vlc.vn) FILTER (WHERE p.exclude_lunch_break = 1 AND vlc.is_lunch_overlap) AS excluded_lunch_break
    FROM visit_lunch_check vlc
    CROSS JOIN params p
),
summary_out AS (
    SELECT
        'summary'::text AS section,
        jsonb_build_object(
            'visit_count', count(DISTINCT vm.vn),
            'patient_count', count(DISTINCT vm.patient_key),
            'department_count', (SELECT count(DISTINCT ce.depcode) FROM cleaned_events ce WHERE ce.depcode <> ''),
            'lab_visit_count', count(DISTINCT vm.vn) FILTER (WHERE vm.has_lab),
            'xray_visit_count', count(DISTINCT vm.vn) FILTER (WHERE vm.has_xray),
            'avg_total_min', COALESCE(round(avg(vm.total_visit_min)::numeric, 2), 0),
            'median_total_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY vm.total_visit_min))::numeric, 2), 0),
            'p90_total_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY vm.total_visit_min))::numeric, 2), 0),
            'min_total_min', COALESCE(round(min(vm.total_visit_min)::numeric, 2), 0),
            'max_total_min', COALESCE(round(max(vm.total_visit_min)::numeric, 2), 0),
            'total_samples', count(vm.total_visit_min),
            'valid_timed_visits', count(vm.total_visit_min),
            'within_60_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min <= 60),
            'band_61_90_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 60 AND vm.total_visit_min <= 90),
            'band_91_120_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 90 AND vm.total_visit_min <= 120),
            'within_90_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min <= 90),
            'over_90_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 90),
            'within_120_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min <= 120),
            'band_121_150_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 120 AND vm.total_visit_min <= 150),
            'over_150_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 150),
            'over_120_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 120),
            'excluded_outlier_segments', (SELECT count(*) FROM cleaned_events ce WHERE ce.is_outlier_segment),
            'excluded_outlier_visits', count(DISTINCT vm.vn) FILTER (WHERE vm.is_outlier_visit),
            'excluded_annual_blood_visits', (SELECT excluded_annual_blood FROM reconciliation_counts),
            'excluded_one_stop_visits', (SELECT excluded_one_stop FROM reconciliation_counts),
            'excluded_abnormal_visits', (SELECT excluded_abnormal_total FROM reconciliation_counts),
            'excluded_batch_billing_events', (SELECT excluded_batch_billing_events FROM retroactive_counts),
            'excluded_audit_events', (SELECT excluded_audit_events FROM retroactive_counts),
            'excluded_lunch_break_visits', (SELECT excluded_lunch_break FROM lunch_counts),
            'reconciliation', jsonb_build_object(
                'raw_total_visits', (SELECT raw_total_visits FROM reconciliation_counts),
                'excluded_one_stop', (SELECT excluded_one_stop FROM reconciliation_counts),
                'excluded_annual_blood', (SELECT excluded_annual_blood FROM reconciliation_counts),
                'excluded_admit', (SELECT excluded_admit FROM reconciliation_counts),
                'excluded_er', (SELECT excluded_er FROM reconciliation_counts),
                'excluded_cancelled', (SELECT excluded_cancelled FROM reconciliation_counts),
                'excluded_left_without_seen', (SELECT excluded_left_without_seen FROM reconciliation_counts),
                'excluded_abnormal_total', (SELECT excluded_abnormal_total FROM reconciliation_counts),
                'excluded_lunch_break', (SELECT excluded_lunch_break FROM lunch_counts),
                'excluded_short_or_outlier_visits', count(DISTINCT vm.vn) - count(vm.total_visit_min),
                'analyzed_visits', count(vm.total_visit_min),
                'excluded_retroactive_events', (SELECT excluded_retroactive_events FROM retroactive_counts)
            )
        ) AS payload
    FROM visit_metrics vm
),
cohort_matrix_out AS (
    SELECT
        'cohort_group'::text AS section,
        jsonb_build_object(
            'group_key', cg.group_key,
            'visit_count', count(DISTINCT cg.vn),
            'valid_visits', count(cg.total_visit_min),
            'within_120_count', count(cg.total_visit_min) FILTER (WHERE cg.total_visit_min <= 120),
            'avg_total_min', COALESCE(round(avg(cg.total_visit_min)::numeric, 2), 0),
            'median_total_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY cg.total_visit_min))::numeric, 2), 0),
            'avg_wait_screen_min', COALESCE(round(avg(cg.open_to_screen_min)::numeric, 2), 0),
            'avg_wait_doctor_min', COALESCE(round(avg(COALESCE(cg.wait_to_doctor_min, cg.wait_to_doctor_after_lab_min))::numeric, 2), 0),
            'avg_lab_min', COALESCE(round(avg(cg.lab_total_min)::numeric, 2), 0),
            'avg_pharmacy_min', COALESCE(round(avg(
                CASE
                    WHEN cg.wait_rx_total_min IS NOT NULL OR cg.service_rx_min IS NOT NULL
                        THEN COALESCE(cg.wait_rx_total_min, 0) + COALESCE(cg.service_rx_min, 0)
                END
            )::numeric, 2), 0)
        ) AS payload
    FROM (
        SELECT
            vm.*,
            CASE
                WHEN NOT vm.is_appointed AND NOT vm.has_lab_or_xray THEN 'walk_in_no_ancillary'
                WHEN NOT vm.is_appointed AND vm.has_lab_or_xray THEN 'walk_in_with_ancillary'
                WHEN vm.is_appointed AND NOT vm.has_lab_or_xray THEN 'appointed_no_ancillary'
                ELSE 'appointed_with_ancillary'
            END AS group_key
        FROM visit_metrics vm
    ) cg
    GROUP BY cg.group_key
),
data_quality_out AS (
    SELECT
        'data_quality'::text AS section,
        jsonb_build_object(
            'total_visits', count(DISTINCT vm.vn),
            'screen_count', count(DISTINCT vm.vn) FILTER (WHERE vm.has_screen),
            'doctor_count', count(DISTINCT vm.vn) FILTER (WHERE vm.has_doctor),
            'exit_count', count(DISTINCT vm.vn) FILTER (WHERE vm.has_exit),
            'full_count', count(DISTINCT vm.vn) FILTER (WHERE vm.has_screen AND vm.has_doctor AND vm.has_exit)
        ) AS payload
    FROM visit_metrics vm
),
time_periods_out AS (
    SELECT
        'time_period'::text AS section,
        jsonb_build_object(
            'key', tp.period_key,
            'visit_count', count(DISTINCT tp.vn),
            'valid_visits', count(tp.total_visit_min),
            'within_120_count', count(tp.total_visit_min) FILTER (WHERE tp.total_visit_min <= 120),
            'avg_total_min', COALESCE(round(avg(tp.total_visit_min)::numeric, 2), 0),
            'median_total_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY tp.total_visit_min))::numeric, 2), 0)
        ) AS payload
    FROM (
        SELECT
            vm.*,
            CASE
                WHEN vm.open_time < time '08:00:00' THEN 'early_morning'
                WHEN vm.open_time < time '11:00:00' THEN 'morning_peak'
                WHEN vm.open_time < time '13:00:00' THEN 'late_morning'
                WHEN vm.open_time < time '16:00:00' THEN 'afternoon'
                ELSE 'after_hours'
            END AS period_key
        FROM visit_metrics vm
    ) tp
    GROUP BY tp.period_key
),
trend_daily_out AS (
    SELECT
        'trend_daily'::text AS section,
        jsonb_build_object(
            'date', vm.visit_date::text,
            'visit_count', count(DISTINCT vm.vn),
            'valid_visits', count(vm.total_visit_min),
            'within_120_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min <= 120),
            'avg_total_min', COALESCE(round(avg(vm.total_visit_min)::numeric, 2), 0)
        ) AS payload
    FROM visit_metrics vm
    GROUP BY vm.visit_date
),
trend_weekly_out AS (
    SELECT
        'trend_weekly'::text AS section,
        jsonb_build_object(
            'year_week', to_char(vm.visit_date, 'IYYY-"W"IW'),
            'week_start', date_trunc('week', vm.visit_date)::date::text,
            'week_end', (date_trunc('week', vm.visit_date)::date + 6)::text,
            'visit_count', count(DISTINCT vm.vn),
            'valid_visits', count(vm.total_visit_min),
            'within_120_count', count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min <= 120),
            'avg_total_min', COALESCE(round(avg(vm.total_visit_min)::numeric, 2), 0)
        ) AS payload
    FROM visit_metrics vm
    GROUP BY to_char(vm.visit_date, 'IYYY-"W"IW'), date_trunc('week', vm.visit_date)::date
),
stage_values AS (
    SELECT 'new_visit'::text AS stage_key, new_visit_min AS val FROM visit_metrics WHERE new_visit_min IS NOT NULL
    UNION ALL SELECT 'open_to_screen', open_to_screen_min FROM visit_metrics WHERE open_to_screen_min IS NOT NULL
    UNION ALL SELECT 'service_screen', service_screen_min FROM visit_metrics WHERE service_screen_min IS NOT NULL
    UNION ALL SELECT 'wait_to_doctor', wait_to_doctor_min FROM visit_metrics WHERE wait_to_doctor_min IS NOT NULL
    UNION ALL SELECT 'wait_to_doctor_after_lab', wait_to_doctor_after_lab_min FROM visit_metrics WHERE wait_to_doctor_after_lab_min IS NOT NULL
    UNION ALL SELECT 'lab_wait_receive', lab_wait_receive_min FROM visit_metrics WHERE lab_wait_receive_min IS NOT NULL
    UNION ALL SELECT 'lab_process_report', lab_process_report_min FROM visit_metrics WHERE lab_process_report_min IS NOT NULL
    UNION ALL SELECT 'lab_total', lab_total_min FROM visit_metrics WHERE lab_total_min IS NOT NULL
    UNION ALL SELECT 'service_doctor', service_doctor_min FROM visit_metrics WHERE service_doctor_min IS NOT NULL
    UNION ALL SELECT 'post_doctor', post_doctor_min FROM visit_metrics WHERE post_doctor_min IS NOT NULL
    UNION ALL SELECT 'wait_to_finance', wait_to_finance_min FROM visit_metrics WHERE wait_to_finance_min IS NOT NULL
    UNION ALL SELECT 'service_finance', service_finance_min FROM visit_metrics WHERE service_finance_min IS NOT NULL
    UNION ALL SELECT 'wait_rx_total', wait_rx_total_min FROM visit_metrics WHERE wait_rx_total_min IS NOT NULL
    UNION ALL SELECT 'service_rx', service_rx_min FROM visit_metrics WHERE service_rx_min IS NOT NULL
    UNION ALL SELECT 'total_visit', total_visit_min FROM visit_metrics WHERE total_visit_min IS NOT NULL
),
stages_out AS (
    SELECT
        'stage'::text AS section,
        jsonb_build_object(
            'key', stage_key,
            'visit_count', count(*),
            'avg_min', COALESCE(round(avg(val)::numeric, 2), 0),
            'median_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY val))::numeric, 2), 0),
            'p90_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY val))::numeric, 2), 0),
            'min_min', COALESCE(round(min(val)::numeric, 2), 0),
            'max_min', COALESCE(round(max(val)::numeric, 2), 0)
        ) AS payload
    FROM stage_values
    GROUP BY stage_key
),
lab_detail_out AS (
    SELECT
        'lab_detail'::text AS section,
        jsonb_build_object(
            'visit_count', (SELECT count(DISTINCT vn) FROM lab_per_vn),
            'order_count', (SELECT COALESCE(sum(order_count), 0) FROM lab_per_vn),
            'wait_receive', jsonb_build_object(
                'avg_min', COALESCE(round(avg(wait_receive_min)::numeric, 2), 0),
                'median_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY wait_receive_min))::numeric, 2), 0),
                'p90_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY wait_receive_min))::numeric, 2), 0),
                'count', count(wait_receive_min)
            ),
            'process_report', jsonb_build_object(
                'avg_min', COALESCE(round(avg(process_report_min)::numeric, 2), 0),
                'median_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY process_report_min))::numeric, 2), 0),
                'p90_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY process_report_min))::numeric, 2), 0),
                'count', count(process_report_min)
            ),
            'total_turnaround', jsonb_build_object(
                'avg_min', COALESCE(round(avg(total_lab_min)::numeric, 2), 0),
                'median_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY total_lab_min))::numeric, 2), 0),
                'p90_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY total_lab_min))::numeric, 2), 0),
                'count', count(total_lab_min)
            )
        ) AS payload
    FROM lab_per_vn
),
dept_slot_counts AS (
    SELECT
        depcode,
        slot,
        count(*) AS cnt
    FROM cleaned_events
    WHERE depcode <> ''
    GROUP BY depcode, slot
),
dept_peaks AS (
    SELECT DISTINCT ON (depcode)
        depcode,
        slot AS peak_slot,
        cnt AS peak_count
    FROM dept_slot_counts
    ORDER BY depcode, cnt DESC, slot ASC
),
dept_visit_breakdown AS (
    SELECT
        dv.depcode,
        COALESCE(round(avg(vm.total_visit_min)::numeric, 2), 0) AS avg_total_visit_min,
        COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY vm.total_visit_min))::numeric, 2), 0) AS median_total_visit_min,
        COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY vm.total_visit_min))::numeric, 2), 0) AS p90_total_visit_min,
        count(vm.total_visit_min) AS total_visit_samples,
        count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min <= 120) AS within_120_count,
        count(vm.total_visit_min) FILTER (WHERE vm.total_visit_min > 120) AS over_120_count,
        COALESCE(round(avg(vm.open_to_screen_min)::numeric, 2), 0) AS wait_open_to_screen,
        COALESCE(round(avg(vm.service_screen_min)::numeric, 2), 0) AS service_screen,
        COALESCE(round(avg(COALESCE(vm.wait_to_doctor_min, vm.wait_to_doctor_after_lab_min))::numeric, 2), 0) AS wait_to_doctor,
        COALESCE(round(avg(vm.lab_total_min)::numeric, 2), 0) AS lab_turnaround,
        COALESCE(round(avg(vm.service_doctor_min)::numeric, 2), 0) AS service_doctor,
        COALESCE(round(avg(vm.post_doctor_min)::numeric, 2), 0) AS post_doctor,
        COALESCE(round(avg(CASE WHEN vm.wait_to_finance_min IS NOT NULL OR vm.service_finance_min IS NOT NULL THEN COALESCE(vm.wait_to_finance_min, 0) + COALESCE(vm.service_finance_min, 0) END)::numeric, 2), 0) AS wait_and_finance,
        COALESCE(round(avg(CASE WHEN vm.wait_rx_total_min IS NOT NULL OR vm.service_rx_min IS NOT NULL THEN COALESCE(vm.wait_rx_total_min, 0) + COALESCE(vm.service_rx_min, 0) END)::numeric, 2), 0) AS wait_and_rx
    FROM (SELECT DISTINCT depcode, vn FROM cleaned_events WHERE depcode <> '') dv
    JOIN visit_metrics vm ON vm.vn = dv.vn
    GROUP BY dv.depcode
),
departments_out AS (
    SELECT
        'department'::text AS section,
        jsonb_build_object(
            'depcode', ce.depcode,
            'department', max(ce.department),
            'type_codes', COALESCE(jsonb_agg(DISTINCT ce.type_code ORDER BY ce.type_code) FILTER (WHERE ce.type_code <> ''), '[]'::jsonb),
            'visit_count', count(DISTINCT ce.vn),
            'event_count', count(*),
            'avg_wait_in_min', COALESCE(round(avg(ce.wait_before_min)::numeric, 2), 0),
            'median_wait_in_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY ce.wait_before_min))::numeric, 2), 0),
            'p90_wait_in_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY ce.wait_before_min))::numeric, 2), 0),
            'avg_service_min', COALESCE(round(avg(ce.service_min)::numeric, 2), 0),
            'median_service_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY ce.service_min))::numeric, 2), 0),
            'p90_service_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY ce.service_min))::numeric, 2), 0),
            'avg_total_visit_min', COALESCE(dvb.avg_total_visit_min, 0),
            'median_total_visit_min', COALESCE(dvb.median_total_visit_min, 0),
            'p90_total_visit_min', COALESCE(dvb.p90_total_visit_min, 0),
            'total_visit_samples', COALESCE(dvb.total_visit_samples, 0),
            'within_120_count', COALESCE(dvb.within_120_count, 0),
            'over_120_count', COALESCE(dvb.over_120_count, 0),
            'peak_slot', COALESCE(dp.peak_slot, '-'),
            'peak_count', COALESCE(dp.peak_count, 0),
            'stage_breakdown', jsonb_build_object(
                'wait_open_to_screen', COALESCE(dvb.wait_open_to_screen, 0),
                'service_screen', COALESCE(dvb.service_screen, 0),
                'wait_to_doctor', COALESCE(dvb.wait_to_doctor, 0),
                'lab_turnaround', COALESCE(dvb.lab_turnaround, 0),
                'service_doctor', COALESCE(dvb.service_doctor, 0),
                'post_doctor', COALESCE(dvb.post_doctor, 0),
                'wait_and_finance', COALESCE(dvb.wait_and_finance, 0),
                'wait_and_rx', COALESCE(dvb.wait_and_rx, 0)
            )
        ) AS payload
    FROM cleaned_events ce
    LEFT JOIN dept_peaks dp ON dp.depcode = ce.depcode
    LEFT JOIN dept_visit_breakdown dvb ON dvb.depcode = ce.depcode
    WHERE ce.depcode <> ''
    GROUP BY
        ce.depcode,
        dp.peak_slot,
        dp.peak_count,
        dvb.avg_total_visit_min,
        dvb.median_total_visit_min,
        dvb.p90_total_visit_min,
        dvb.total_visit_samples,
        dvb.within_120_count,
        dvb.over_120_count,
        dvb.wait_open_to_screen,
        dvb.service_screen,
        dvb.wait_to_doctor,
        dvb.lab_turnaround,
        dvb.service_doctor,
        dvb.post_doctor,
        dvb.wait_and_finance,
        dvb.wait_and_rx
),
node_slot_counts AS (
    SELECT node_id, slot, count(*) AS cnt
    FROM cleaned_events
    GROUP BY node_id, slot
),
node_peaks AS (
    SELECT DISTINCT ON (node_id)
        node_id,
        slot AS peak_slot
    FROM node_slot_counts
    ORDER BY node_id, cnt DESC, slot ASC
),
node_visit_totals AS (
    SELECT
        nv.node_id,
        COALESCE(round(avg(vm.total_visit_min)::numeric, 2), 0) AS avg_total_visit_min
    FROM (SELECT DISTINCT node_id, vn FROM cleaned_events) nv
    JOIN visit_metrics vm ON vm.vn = nv.vn
    GROUP BY nv.node_id
),
nodes_out AS (
    SELECT
        'node'::text AS section,
        jsonb_build_object(
            'node_id', ce.node_id,
            'depcodes', COALESCE(jsonb_agg(DISTINCT ce.depcode ORDER BY ce.depcode) FILTER (WHERE ce.depcode <> ''), '[]'::jsonb),
            'department_name', max(ce.department),
            'visit_count', count(DISTINCT ce.vn),
            'avg_service_min', COALESCE(round(avg(ce.service_min)::numeric, 2), 0),
            'median_service_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY ce.service_min))::numeric, 2), 0),
            'p90_service_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY ce.service_min))::numeric, 2), 0),
            'avg_wait_in_min', COALESCE(round(avg(ce.wait_before_min)::numeric, 2), 0),
            'median_wait_in_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY ce.wait_before_min))::numeric, 2), 0),
            'p90_wait_in_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY ce.wait_before_min))::numeric, 2), 0),
            'avg_total_visit_min', COALESCE(nvt.avg_total_visit_min, 0),
            'peak_slot', COALESCE(np.peak_slot, '-')
        ) AS payload
    FROM cleaned_events ce
    LEFT JOIN node_peaks np ON np.node_id = ce.node_id
    LEFT JOIN node_visit_totals nvt ON nvt.node_id = ce.node_id
    GROUP BY ce.node_id, np.peak_slot, nvt.avg_total_visit_min
),
node_sub_items_out AS (
    SELECT
        'node_sub_item'::text AS section,
        jsonb_build_object(
            'node_id', ce.node_id,
            'depcode', ce.depcode,
            'name', max(ce.department),
            'type_code', ce.type_code,
            'visit_count', count(DISTINCT ce.vn),
            'avg_service_min', COALESCE(round(avg(ce.service_min)::numeric, 2), 0),
            'median_service_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY ce.service_min))::numeric, 2), 0),
            'p90_service_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY ce.service_min))::numeric, 2), 0),
            'avg_wait_in_min', COALESCE(round(avg(ce.wait_before_min)::numeric, 2), 0)
        ) AS payload
    FROM cleaned_events ce
    GROUP BY ce.node_id, ce.depcode, ce.type_code
),
edges_out AS (
    SELECT
        'edge'::text AS section,
        jsonb_build_object(
            'from', ct.from_node,
            'to', ct.to_node,
            'transition_count', count(*),
            'avg_wait_min', COALESCE(round(avg(ct.wait_min)::numeric, 2), 0),
            'median_wait_min', COALESCE(round((percentile_cont(0.5) WITHIN GROUP (ORDER BY ct.wait_min))::numeric, 2), 0),
            'p90_wait_min', COALESCE(round((percentile_cont(0.9) WITHIN GROUP (ORDER BY ct.wait_min))::numeric, 2), 0)
        ) AS payload
    FROM cleaned_transitions ct
    GROUP BY ct.from_node, ct.to_node
),
wave_visits AS (
    SELECT open_slot AS slot, count(DISTINCT vn) AS visit_count
    FROM visit_metrics
    GROUP BY open_slot
),
wave_events AS (
    SELECT
        slot,
        count(*) AS event_count,
        COALESCE(round(avg(wait_before_min)::numeric, 2), 0) AS avg_wait_min
    FROM cleaned_events
    GROUP BY slot
),
density_wave_out AS (
    SELECT
        'density_wave'::text AS section,
        jsonb_build_object(
            'slot', COALESCE(wv.slot, we.slot),
            'visit_count', COALESCE(wv.visit_count, 0),
            'event_count', COALESCE(we.event_count, 0),
            'avg_wait_min', COALESCE(we.avg_wait_min, 0)
        ) AS payload
    FROM wave_visits wv
    FULL OUTER JOIN wave_events we ON we.slot = wv.slot
),
density_cells_out AS (
    SELECT
        'density_cell'::text AS section,
        jsonb_build_object(
            'depcode', ce.depcode,
            'department', max(ce.department),
            'slot', ce.slot,
            'count', count(*),
            'avg_wait_min', COALESCE(round(avg(ce.wait_before_min)::numeric, 2), 0),
            'avg_service_min', COALESCE(round(avg(ce.service_min)::numeric, 2), 0)
        ) AS payload
    FROM cleaned_events ce
    WHERE ce.depcode <> ''
    GROUP BY ce.depcode, ce.slot
),
filter_departments_out AS (
    SELECT
        'filter_department'::text AS section,
        jsonb_build_object(
            'depcode', d.depcode,
            'department', d.department
        ) AS payload
    FROM (
        SELECT DISTINCT
            lpad(btrim(k.depcode::text), 3, '0') AS depcode,
            COALESCE(NULLIF(btrim(k.department::text), ''), 'แผนก ' || lpad(btrim(k.depcode::text), 3, '0')) AS department
        FROM kskdepartment k
        CROSS JOIN params p
        WHERE NULLIF(btrim(COALESCE(k.depcode::text, '')), '') IS NOT NULL
          AND (
              p.exclude_one_stop = 0
              OR lpad(btrim(k.depcode::text), 3, '0') IN ('006','031','024','026','027','038','041','042','040','043','001','017','009','008','007','039','010','034','046')
          )
          AND (
              lpad(btrim(k.depcode::text), 3, '0') IN (
                  SELECT DISTINCT lpad(btrim(COALESCE(ost2.depcode::text, '')), 3, '0')
                  FROM ovst_service_time ost2
                  JOIN base_visits bv ON bv.vn = ost2.vn
                  WHERE (p.exclude_one_stop = 0 OR NOT bv.is_one_stop_visit)
                    AND NULLIF(btrim(COALESCE(ost2.depcode::text, '')), '') IS NOT NULL
              )
              OR lpad(btrim(k.depcode::text), 3, '0') IN (
                  SELECT DISTINCT bv.main_dep
                  FROM base_visits bv
                  WHERE (p.exclude_one_stop = 0 OR NOT bv.is_one_stop_visit)
                    AND bv.main_dep <> ''
              )
          )
    ) d
)
SELECT section, payload FROM summary_out
UNION ALL SELECT section, payload FROM cohort_matrix_out
UNION ALL SELECT section, payload FROM data_quality_out
UNION ALL SELECT section, payload FROM time_periods_out
UNION ALL SELECT section, payload FROM trend_daily_out
UNION ALL SELECT section, payload FROM trend_weekly_out
UNION ALL SELECT section, payload FROM stages_out
UNION ALL SELECT section, payload FROM lab_detail_out
UNION ALL SELECT section, payload FROM departments_out
UNION ALL SELECT section, payload FROM nodes_out
UNION ALL SELECT section, payload FROM node_sub_items_out
UNION ALL SELECT section, payload FROM edges_out
UNION ALL SELECT section, payload FROM density_wave_out
UNION ALL SELECT section, payload FROM density_cells_out
UNION ALL SELECT section, payload FROM filter_departments_out
;
