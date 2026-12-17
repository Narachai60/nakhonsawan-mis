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

    'gemini' => [
        'api_key' => function_exists('env') ? env('GEMINI_API_KEY', '') : '',
        'model' => function_exists('env') ? env('GEMINI_MODEL', 'gemini-2.5-flash') : 'gemini-2.5-flash',
        'fallback_models' => ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-3.8-flash'],
        'timeout_seconds' => function_exists('env') ? (int) env('GEMINI_TIMEOUT', 45) : 45,
    ],
];
