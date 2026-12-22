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
        CAST(:node_id AS text) AS node_id,
        CAST(:include_outliers AS integer) AS include_outliers,
        CAST(:min_valid_total_minutes AS numeric) AS min_valid_total_minutes,
        CAST(:max_segment_minutes AS numeric) AS max_segment_minutes,
        CAST(:search AS text) AS search_term,
        CAST(:min_wait AS numeric) AS min_wait,
        CAST(:sort AS text) AS sort_key,
        CAST(:limit AS integer) AS row_limit,
        CAST(:offset AS integer) AS row_offset
),
base_visits AS MATERIALIZED (
    SELECT
        o.vn,
        NULLIF(btrim(o.oqueue::text), '') AS oqueue,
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
      AND (
          p.search_term = ''
          OR o.vn::text ILIKE '%' || p.search_term || '%'
          OR COALESCE(o.oqueue::text, '') ILIKE '%' || p.search_term || '%'
      )
),
filtered_visits AS MATERIALIZED (
    SELECT v.*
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
          p.exclude_one_stop = 0
          OR NOT v.is_one_stop_visit
      )
      AND (
          p.exclude_annual_blood = 0
          OR NOT v.is_annual_blood_spclty
      )
      AND (
          p.exclude_abnormal = 0
          OR (
              NOT v.is_admit_visit
              AND NOT v.is_er_visit
              AND NOT v.is_cancelled_visit
              AND NOT v.is_left_without_seen
          )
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
        e.type_code,
        e.begin_ts,
        e.effective_end_ts,
        e.raw_service_min,
        COALESCE(NULLIF(btrim(k.department::text), ''), 'แผนก ' || NULLIF(e.depcode, ''), 'ไม่ระบุแผนก') AS department,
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
        LAG(e.effective_end_ts) OVER (PARTITION BY e.vn ORDER BY e.begin_ts, e.event_id) AS prev_end_ts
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
        END AS service_min
    FROM sequenced_events s
    CROSS JOIN params p
),
lab_per_vn AS MATERIALIZED (
    SELECT
        lh.vn,
        min(ts.order_ts) AS first_order_ts,
        max(ts.report_ts) AS last_report_ts,
        CASE
            WHEN min(ts.order_ts) IS NOT NULL AND max(ts.report_ts) IS NOT NULL THEN
                CASE
                    WHEN (SELECT include_outliers FROM params) = 1
                        THEN extract(epoch FROM (max(ts.report_ts) - min(ts.order_ts)))::numeric / 60.0
                    WHEN (extract(epoch FROM (max(ts.report_ts) - min(ts.order_ts)))::numeric / 60.0) BETWEEN 0 AND (SELECT max_segment_minutes FROM params)
                        THEN extract(epoch FROM (max(ts.report_ts) - min(ts.order_ts)))::numeric / 60.0
                END
        END AS lab_total_min
    FROM lab_head lh
    JOIN effective_visits v ON v.vn = lh.vn
    CROSS JOIN LATERAL (
        SELECT
            CASE
                WHEN lh.order_date IS NOT NULL
                     AND substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.order_date::date + substring(lh.order_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END AS order_ts,
            CASE
                WHEN lh.report_date IS NOT NULL
                     AND substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})') IS NOT NULL
                    THEN lh.report_date::date + substring(lh.report_time::text FROM '([0-9]{1,2}:[0-9]{2}:[0-9]{2})')::time
            END AS report_ts
    ) ts
    GROUP BY lh.vn
),
visit_paths AS (
    SELECT
        vn,
        string_agg(label_step, ' -> ' ORDER BY first_ts, first_step) AS path_summary
    FROM (
        SELECT
            vn,
            node_id,
            min(begin_ts) AS first_ts,
            min(step_no) AS first_step,
            CASE node_id
                WHEN 'open_visit' THEN 'เวชระเบียน'
                WHEN 'new_visit' THEN 'เวชระเบียน'
                WHEN 'screen' THEN 'ซักประวัติ'
                WHEN 'lab' THEN 'แลป'
                WHEN 'doctor' THEN 'พบแพทย์'
                WHEN 'post_doctor' THEN 'หลังพบแพทย์'
                WHEN 'finance' THEN 'การเงิน'
                WHEN 'pharmacy' THEN 'ห้องยา'
                ELSE max(department)
            END AS label_step
        FROM cleaned_events
        GROUP BY vn, node_id
        UNION ALL
        SELECT
            lpv.vn,
            'lab'::text AS node_id,
            lpv.first_order_ts AS first_ts,
            0 AS first_step,
            'แลป'::text AS label_step
        FROM lab_per_vn lpv
        WHERE lpv.first_order_ts IS NOT NULL
          AND NOT EXISTS (
              SELECT 1
              FROM cleaned_events cel
              WHERE cel.vn = lpv.vn
                AND cel.node_id = 'lab'
          )
    ) psteps
    GROUP BY vn
),
visit_event_agg AS (
    SELECT
        ce.vn,
        count(*) AS step_count,
        max(ce.effective_end_ts) AS last_event_end_ts,
        min(ce.begin_ts) FILTER (WHERE ce.node_id = 'screen') AS first_screen_begin_ts,
        sum(ce.service_min) FILTER (WHERE ce.node_id = 'screen') AS service_screen_min,
        min(ce.begin_ts) FILTER (WHERE ce.type_code = 'OPD-DOCTOR' OR ce.depcode = '009') AS first_doctor_begin_ts,
        sum(ce.service_min) FILTER (WHERE ce.type_code = 'OPD-DOCTOR' OR ce.depcode = '009') AS service_doctor_min,
        sum(COALESCE(ce.wait_before_min, 0) + COALESCE(ce.service_min, 0)) FILTER (WHERE ce.depcode IN ('008', '046')) AS post_doctor_min,
        min(ce.wait_before_min) FILTER (WHERE ce.type_code = 'OPD-FINANCE' OR ce.depcode IN ('007', '039')) AS wait_finance_min,
        sum(ce.wait_before_min) FILTER (WHERE ce.type_code IN ('OPD-RX-ENTRY', 'OPD-RX-CHECK', 'OPD-RX-DISPENSE') OR ce.depcode IN ('010', '034')) AS wait_rx_min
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
assembled AS (
    SELECT
        v.vn,
        COALESCE(v.oqueue, '-') AS oqueue,
        v.visit_date AS vstdate,
        to_char(v.visit_date, 'DD/MM/') || (extract(year FROM v.visit_date)::int + 543)::text AS vstdate_th,
        v.open_ts,
        to_char(v.open_ts, 'HH24:MI:SS') AS open_time,
        COALESCE(
            to_char(GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)), 'HH24:MI:SS'),
            '-'
        ) AS last_time,
        v.main_dep,
        COALESCE(NULLIF(btrim(km.department::text), ''), 'แผนก ' || NULLIF(v.main_dep, ''), 'ไม่ระบุแผนก') AS main_department,
        CASE WHEN v.is_appointed THEN 'appointed' ELSE 'walk_in' END AS visit_type,
        v.has_lab,
        v.has_xray,
        COALESCE(vea.step_count, 0) AS step_count,
        CASE
            WHEN vea.first_screen_begin_ts IS NOT NULL THEN
                CASE
                    WHEN p.include_outliers = 1
                        THEN round((extract(epoch FROM (vea.first_screen_begin_ts - v.open_ts))::numeric / 60.0), 2)
                    WHEN (extract(epoch FROM (vea.first_screen_begin_ts - v.open_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                        THEN round((extract(epoch FROM (vea.first_screen_begin_ts - v.open_ts))::numeric / 60.0), 2)
                END
        END AS wait_open_to_screen_min,
        round(vea.service_screen_min::numeric, 2) AS service_screen_min,
        CASE
            WHEN vea.first_doctor_begin_ts IS NOT NULL THEN
                CASE
                    WHEN lpv.last_report_ts IS NOT NULL AND vea.first_doctor_begin_ts >= lpv.last_report_ts THEN
                        CASE
                            WHEN p.include_outliers = 1
                                THEN round((extract(epoch FROM (vea.first_doctor_begin_ts - lpv.last_report_ts))::numeric / 60.0), 2)
                            WHEN (extract(epoch FROM (vea.first_doctor_begin_ts - lpv.last_report_ts))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                                THEN round((extract(epoch FROM (vea.first_doctor_begin_ts - lpv.last_report_ts))::numeric / 60.0), 2)
                        END
                    ELSE
                        CASE
                            WHEN p.include_outliers = 1
                                THEN round((extract(epoch FROM (vea.first_doctor_begin_ts - COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts)))::numeric / 60.0), 2)
                            WHEN (extract(epoch FROM (vea.first_doctor_begin_ts - COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts)))::numeric / 60.0) BETWEEN 0 AND p.max_segment_minutes
                                THEN round((extract(epoch FROM (vea.first_doctor_begin_ts - COALESCE(sbd.last_screen_before_doctor_end_ts, v.open_ts)))::numeric / 60.0), 2)
                        END
                END
        END AS wait_to_doctor_min,
        round(lpv.lab_total_min::numeric, 2) AS lab_total_min,
        round(vea.service_doctor_min::numeric, 2) AS service_doctor_min,
        round(vea.post_doctor_min::numeric, 2) AS post_doctor_min,
        round(vea.wait_finance_min::numeric, 2) AS wait_finance_min,
        round(vea.wait_rx_min::numeric, 2) AS wait_rx_min,
        CASE
            WHEN GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) IS NOT NULL THEN
                CASE
                    WHEN p.include_outliers = 1
                        THEN round((extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0), 2)
                    WHEN (extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0) BETWEEN p.min_valid_total_minutes AND p.max_segment_minutes
                        THEN round((extract(epoch FROM (GREATEST(vea.last_event_end_ts, COALESCE(lpv.last_report_ts, vea.last_event_end_ts)) - v.open_ts))::numeric / 60.0), 2)
                END
        END AS total_min,
        COALESCE(vp.path_summary, '-') AS path_summary
    FROM effective_visits v
    CROSS JOIN params p
    LEFT JOIN visit_event_agg vea ON vea.vn = v.vn
    LEFT JOIN screen_before_doctor sbd ON sbd.vn = v.vn
    LEFT JOIN lab_per_vn lpv ON lpv.vn = v.vn
    LEFT JOIN visit_paths vp ON vp.vn = v.vn
    LEFT JOIN kskdepartment km
        ON lpad(btrim(COALESCE(km.depcode::text, '')), 3, '0') = v.main_dep
    WHERE (
        p.node_id = 'all'
        OR p.node_id = 'open_visit'
        OR (p.node_id = 'lab' AND v.has_lab)
        OR EXISTS (
            SELECT 1
            FROM cleaned_events cen
            WHERE cen.vn = v.vn
              AND cen.node_id = p.node_id
        )
    )
),
final_filtered AS (
    SELECT a.*
    FROM assembled a
    CROSS JOIN params p
    WHERE (
        p.min_wait <= 0
        OR COALESCE(a.total_min, 0) >= p.min_wait
    )
)
SELECT
    COUNT(*) OVER () AS total_rows,
    r.vn,
    r.oqueue,
    r.vstdate::text AS vstdate,
    r.vstdate_th,
    r.open_time,
    r.last_time,
    r.main_dep,
    r.main_department,
    r.visit_type,
    r.has_lab,
    r.has_xray,
    r.step_count,
    r.wait_open_to_screen_min,
    r.service_screen_min,
    r.wait_to_doctor_min,
    r.lab_total_min,
    r.service_doctor_min,
    r.post_doctor_min,
    r.wait_finance_min,
    r.wait_rx_min,
    r.total_min,
    r.path_summary
FROM final_filtered r
CROSS JOIN params p
ORDER BY
    CASE WHEN p.sort_key = 'total_desc' THEN COALESCE(r.total_min, -1) END DESC NULLS LAST,
    CASE WHEN p.sort_key = 'total_asc' THEN COALESCE(r.total_min, 999999) END ASC NULLS LAST,
    CASE WHEN p.sort_key = 'open_asc' THEN r.open_ts END ASC NULLS LAST,
    CASE WHEN p.sort_key = 'open_desc' THEN r.open_ts END DESC NULLS LAST,
    r.open_ts DESC NULLS LAST,
    r.vn DESC
LIMIT (SELECT row_limit FROM params)
OFFSET (SELECT row_offset FROM params)
;
