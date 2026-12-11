<?php

return [
    'connection' => function_exists('env') ? env('QUEUE_FLOW_DB_CONNECTION', 'pgsql') : 'pgsql',
    'timezone' => 'Asia/Bangkok',
    'default_range_days' => 7,
    'max_segment_minutes' => 720,
    'cache_ttl_today' => 60,
    'cache_ttl_past' => 300,
    'exclude_annual_blood_default' => true,
    // HOSxP XE v4: spclty = '31' is "30 เจาะเลือด" (เจาะเลือดประจำปี รพ.สต.), NOT depcode '030' (ER) and NOT spclty '30' (คลินิกตับอักเสบ)
    'annual_blood_spclty_codes' => ['31', '031'],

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
            'warn' => 120,
            'target' => 120,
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
        'main_opd' => ['006', '031', '009', '008'],
        'pharmacy' => ['010'],
        'finance' => ['007', '039'],
        'one_stop' => [
            '030', '011', '016', '005', '038', '029', '012', '021', '053',
            '014', '019', '022', '024', '025', '026', '027', '028', '036',
            '037', '041', '042', '044', '047', '050', '051',
        ],
        'ancillary' => ['001', '017', '040'],
    ],

    'group_labels' => [
        'main_opd' => 'OPD หลัก',
        'pharmacy' => 'ห้องยา',
        'finance' => 'การเงิน',
        'one_stop' => 'One-Stop / จุดบริการอื่นๆ',
        'ancillary' => 'หน่วยงานสนับสนุน (Lab/X-Ray)',
    ],

    'default_group' => 'one_stop',

    'canonical_one_stop_nodes' => [
        '030' => [
            'id' => 'er_030',
            'label' => 'ห้องอุบัติเหตุ-ฉุกเฉิน (ER)',
            'sublabel' => 'OPD-ER (030)',
        ],
        '011' => [
            'id' => 'dental_011',
            'label' => 'ทันตกรรม',
            'sublabel' => 'OPD-DENTAL (011)',
        ],
        '016' => [
            'id' => 'physio_016',
            'label' => 'กายภาพบำบัด',
            'sublabel' => 'คลินิกกายภาพ (016)',
        ],
        '005' => [
            'id' => 'thai_med_005',
            'label' => 'แพทย์แผนไทย',
            'sublabel' => 'คลินิกแพทย์แผนไทย (005)',
        ],
    ],
];
