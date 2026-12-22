<?php

return [
    'connection' => function_exists('env') ? env('QUEUE_FLOW_DB_CONNECTION', 'pgsql') : 'pgsql',
    'timezone' => 'Asia/Bangkok',
    'default_range_days' => 7,
    'min_valid_total_minutes' => 1,
    'max_segment_minutes' => 480,
    'cache_ttl_today' => 60,
    'cache_ttl_past' => 300,
    'exclude_one_stop_default' => true,
    'exclude_annual_blood_default' => true,
    'exclude_abnormal_default' => true,
    'exclude_lunch_break_default' => true,
    'exclude_retroactive_default' => true,
    'include_outliers_default' => false,
    // HOSxP XE v4: spclty = '31' is "30 เจาะเลือด" (เจาะเลือดประจำปี รพ.สต.), NOT depcode '030' (ER) and NOT spclty '30' (คลินิกตับอักเสบ)
    'annual_blood_spclty_codes' => ['31', '031'],
    'opd_only' => true,
    'opd_clinic_depcodes' => [
        '031', // แผนกผู้ป่วยนอก
        '024', // คลินิกไตเรื้อรัง
        '026', // คลินิกหอบหืด/ถุงลมโป่งพอง
        '027', // คลินิกความดันโลหิตสูง
        '038', // คลินิกเบาหวาน
        '041', // คลินิกตับอักเสบ(รักษ์ตับ)
        '042', // แพทย์ทางไกล
    ],
    'opd_allowed_depcodes' => [
        '006', // เวชระเบียน
        '031', // แผนกผู้ป่วยนอก / ซักประวัติ
        '024', // คลินิกไตเรื้อรัง
        '026', // คลินิกหอบหืด/ถุงลมโป่งพอง
        '027', // คลินิกความดันโลหิตสูง
        '038', // คลินิกเบาหวาน
        '041', // คลินิกตับอักเสบ(รักษ์ตับ)
        '042', // แพทย์ทางไกล
        '040', // วัดสัญญาณชีพ
        '043', // ผู้ป่วยนอกรายใหม่
        '001', // ห้องแลป
        '017', // รังสี
        '009', // ห้องตรวจแพทย์
        '008', // หลังพบแพทย์
        '007', // ห้องการเงิน
        '039', // งานประกัน
        '010', // ห้องเภสัชกรรม
        '034', // ส่งยากลับบ้าน
        '046', // กลับบ้าน
    ],
    'excluded_one_stop_type_codes' => ['OPD-ER', 'OPD-DENTAL', 'OPD-PCU'],

    'sla' => [
        'wait_between_points' => [
            'ok' => 15,
            'warn' => 30,
        ],
        'lab_turnaround' => [
            'ok' => 45,
            'warn' => 60,
        ],
        'total_visit' => [
            'ok' => 90,
            'target' => 120,
            'warn' => 150,
        ],
    ],

    'type_labels' => [
        'OPD-NEW-VISIT' => 'ทำบัตร / ลงทะเบียนใหม่',
        'OPD-SCREEN' => 'ซักประวัติ / คัดกรอง',
        'OPD-DOCTOR' => 'ห้องตรวจแพทย์',
        'OPD-DENTAL' => 'ห้องทันตกรรม',
        'OPD-ER' => 'ห้องอุบัติเหตุ-ฉุกเฉิน (ER)',
        'OPD-PCU' => 'คลินิกปฐมภูมิ / PCU',
        'OPD-RX-ENTRY' => 'ห้องยา: คีย์/รับใบสั่งยา',
        'OPD-RX-CHECK' => 'ห้องยา: ตรวจสอบ/จัดยา',
        'OPD-RX-DISPENSE' => 'ห้องยา: จ่ายยา',
        'OPD-FINANCE' => 'ห้องการเงิน / ชำระเงิน',
    ],

    'department_groups' => [
        'main_opd' => ['006', '031', '024', '026', '027', '038', '041', '042', '040', '043', '009', '008', '046'],
        'pharmacy' => ['010', '034'],
        'finance' => ['007', '039'],
        'ancillary' => ['001', '017'],
    ],

    'group_labels' => [
        'main_opd' => 'OPD หลัก',
        'pharmacy' => 'ห้องยา',
        'finance' => 'การเงิน',
        'ancillary' => 'หน่วยงานสนับสนุน (Lab/X-Ray)',
    ],

    'default_group' => 'main_opd',

    // Verified MOPH New Year Gift 2570 "ER อุ่นใจ ปีใหม่ 2570" (<= 120 minutes) configuration
    'er' => [
        'triage_target_minutes' => 4,
        'formula_20_70_30' => [
            'door_to_doctor' => 20,
            'treatment' => 70,
            'disposition' => 30,
            'total_los' => 120,
        ],
        'observe_target_minutes' => 240,
        'esi_targets' => [
            1 => [
                'label' => 'ระดับ 1 วิกฤต (สีแดง)',
                'short_label' => 'ESI 1 แดง',
                'wait_min' => 0,
                'legacy_wait_min' => 4,
                'color' => '#dc2626',
            ],
            2 => [
                'label' => 'ระดับ 2 ฉุกเฉินเร่งด่วน (สีชมพู/ส้ม)',
                'short_label' => 'ESI 2 ชมพู',
                'wait_min' => 10,
                'legacy_wait_min' => 10,
                'color' => '#ec4899',
            ],
            3 => [
                'label' => 'ระดับ 3 เร่งด่วน (สีเหลือง)',
                'short_label' => 'ESI 3 เหลือง',
                'wait_min' => 20,
                'legacy_wait_min' => 30,
                'color' => '#eab308',
            ],
            4 => [
                'label' => 'ระดับ 4 ไม่รุนแรง (สีเขียว)',
                'short_label' => 'ESI 4 เขียว',
                'wait_min' => 60,
                'legacy_wait_min' => 60,
                'color' => '#16a34a',
            ],
            5 => [
                'label' => 'ระดับ 5 ไม่ฉุกเฉิน (สีขาว)',
                'short_label' => 'ESI 5 ขาว',
                'wait_min' => 120,
                'legacy_wait_min' => 120,
                'color' => '#64748b',
            ],
        ],
        'fast_track_targets' => [
            'stroke_ct' => 25,
            'stroke_needle' => 60,
            'stemi_ekg' => 10,
            'stemi_needle' => 30,
            'stemi_balloon' => 90,
            'sepsis_abx' => 60,
        ],
        'shifts' => [
            'morning' => [
                'label' => 'เวรเช้า (08:00–16:00)',
                'hours' => '08:00–16:00',
                'start' => 8,
                'end' => 16,
            ],
            'afternoon' => [
                'label' => 'เวรบ่าย (16:00–00:00)',
                'hours' => '16:00–00:00',
                'start' => 16,
                'end' => 24,
            ],
            'night' => [
                'label' => 'เวรดึก (00:00–08:00)',
                'hours' => '00:00–08:00',
                'start' => 0,
                'end' => 8,
            ],
        ],
        'max_segment_minutes' => 720,
        'max_triage_minutes' => 180,
        'cache_ttl_today' => 60,
        'cache_ttl_past' => 300,
        'schema_cache_ttl' => 900,
        'token_ttl_seconds' => 1800,
        'sources' => [
            [
                'id' => 'moph_ny2570',
                'title' => 'นโยบายของขวัญปีใหม่ 2570 กระทรวงสาธารณสุข: ER อุ่นใจ ปีใหม่ 2570 (<= 2 ชั่วโมง / สูตร 20-70-30)',
                'publisher' => 'กระทรวงสาธารณสุข (MOPH)',
                'url' => 'https://www.moph.go.th',
                'note' => 'เกณฑ์หลัก Triage <= 4 น., ESI 1–5 (0/10/20/60/120 น.), และรวมเวลาใน ER <= 120 น.',
            ],
            [
                'id' => 'afnc_er',
                'title' => 'สรุปข้อเท็จจริงมาตรการลดเวลารอคอยห้องฉุกเฉิน ER อุ่นใจ ปีใหม่ 2570',
                'publisher' => 'ศูนย์ต่อต้านข่าวปลอม ประเทศไทย (Anti-Fake News Center)',
                'url' => 'https://www.antifakenewscenter.com',
                'note' => 'ยืนยันกรอบเวลาและแนวทางบริการห้องฉุกเฉินช่วงปีใหม่ 2570',
            ],
            [
                'id' => 'dms_triage',
                'title' => 'คู่มือ MOPH ED Triage และแนวทาง Fast Track (Stroke / STEMI / Sepsis) และ Observe <= 4 ชั่วโมง',
                'publisher' => 'กรมการแพทย์ (DMS)',
                'url' => 'https://www.dms.go.th',
                'note' => 'เทียบเคียงเกณฑ์ MOPH ED Triage เดิม (ระดับ 3 <= 30 น.), Stroke CT <= 25 น. / Needle < 60 น., STEMI EKG <= 10 น. / Balloon < 90 น., Sepsis Abx <= 60 น.',
            ],
            [
                'id' => 'niems_esi',
                'title' => 'เกณฑ์คัดแยกผู้ป่วยฉุกเฉินระดับประเทศ (ESI 5 ระดับ)',
                'publisher' => 'สถาบันการแพทย์ฉุกเฉินแห่งชาติ (สพฉ. / NIEMS)',
                'url' => 'https://www.niems.go.th',
                'note' => 'มาตรฐานการจำแนกความเร่งด่วน 5 ระดับสำหรับห้องอุบัติเหตุ-ฉุกเฉิน',
            ],
            [
                'id' => 'thairath_ny2570',
                'title' => 'รายงานข่าวชุดของขวัญปีใหม่ 2570 สธ. "เช็กก่อน ชิลกว่า สุขภาพดีทุกวัย / ER อุ่นใจ"',
                'publisher' => 'ไทยรัฐ (Thairath)',
                'url' => 'https://www.thairath.co.th',
                'note' => 'เผยแพร่ประชาสัมพันธ์นโยบาย ER อุ่นใจและเป้าหมายลดเวลารอคอยห้องฉุกเฉิน',
            ],
        ],
    ],
];
