<?php

return [
    'reviewed' => true,
    'timezone' => 'Asia/Bangkok',
    'refresh_seconds' => 30,

    // Visual age groups, not an assertion about employment or a clinical assessment.
    'avatar_age_bands' => ['child_max_age' => 14, 'senior_min_age' => 60],

    // Explicit non-OPD-waiting cohorts & exit / back-office department codes (Maewong HOSxP XE v4).
    'exit_departments' => ['046', '999'],
    'admit_departments' => ['045', '052'],
    'satellite_departments' => ['053'],
    'satellite_spclty' => ['31', '031'],
    'backoffice_departments' => ['039'],
    'home_delivery_rx_departments' => ['034'],

    // 13 truthful Maewong Hospital clinical zones in flow order.
    'zones' => [
        'registration' => [
            'name' => 'เวชระเบียน',
            'code' => '006',
            'capacity' => 20,
            'departments' => ['006'],
            'wing' => 'top',
            'group' => 'opd',
            'order' => 1,
        ],
        'screening' => [
            'name' => 'ซักประวัติ',
            'code' => '031',
            'capacity' => 30,
            'departments' => ['031', '024', '026', '027', '038', '041', '042', '040', '043'],
            'wing' => 'top',
            'group' => 'opd',
            'order' => 2,
        ],
        'doctor' => [
            'name' => 'ห้องตรวจแพทย์',
            'code' => '009',
            'capacity' => 40,
            'departments' => ['009'],
            'wing' => 'top',
            'group' => 'opd',
            'order' => 3,
        ],
        'lab' => [
            'name' => 'ห้องแล็บ',
            'code' => '001',
            'capacity' => 20,
            'departments' => ['001'],
            'wing' => 'top',
            'group' => 'support',
            'order' => 4,
        ],
        'xray' => [
            'name' => 'ห้องรังสี (X-Ray)',
            'code' => '017',
            'capacity' => 15,
            'departments' => ['017'],
            'wing' => 'top',
            'group' => 'support',
            'order' => 5,
        ],
        'finance' => [
            'name' => 'ห้องการเงิน',
            'code' => '007',
            'capacity' => 40,
            'departments' => ['007'],
            'wing' => 'top',
            'group' => 'opd',
            'order' => 6,
        ],
        'pharmacy' => [
            'name' => 'ห้องยา',
            'code' => '010',
            'capacity' => 40,
            'departments' => ['010'],
            'wing' => 'top',
            'group' => 'opd',
            'order' => 7,
        ],
        'er' => [
            'name' => 'ห้องฉุกเฉิน',
            'code' => '030',
            'capacity' => 12,
            'departments' => ['030'],
            'wing' => 'bottom',
            'group' => 'er',
            'order' => 8,
        ],
        'dental' => [
            'name' => 'ห้องทันตกรรม',
            'code' => '011',
            'capacity' => 15,
            'departments' => ['011'],
            'wing' => 'bottom',
            'group' => 'onestop',
            'order' => 9,
        ],
        'thai_med' => [
            'name' => 'แพทย์แผนไทย',
            'code' => '005',
            'capacity' => 12,
            'departments' => ['005'],
            'wing' => 'bottom',
            'group' => 'onestop',
            'order' => 10,
        ],
        'rehab' => [
            'name' => 'กายภาพบำบัด',
            'code' => '016',
            'capacity' => 12,
            'departments' => ['016', '025'],
            'wing' => 'bottom',
            'group' => 'onestop',
            'order' => 11,
        ],
        'anc_pp' => [
            'name' => 'ส่งเสริมฯ / ANC',
            'code' => '012',
            'capacity' => 15,
            'departments' => ['012', '029', '002', '004', '019'],
            'wing' => 'bottom',
            'group' => 'onestop',
            'order' => 12,
        ],
        'psych' => [
            'name' => 'คลินิกจิตเวช',
            'code' => '047',
            'capacity' => 12,
            'departments' => ['047'],
            'wing' => 'bottom',
            'group' => 'onestop',
            'order' => 13,
        ],
    ],

    'targets' => [
        'screening' => 45,
        'doctor' => 30,
        'pharmacy' => 15,
        'lab' => 60,
        'xray' => 45,
        'finance' => 15,
        'hospital' => 90,
    ],

    // Real populated Maewong HOSxP XE v4 service_time slots (dead service4/11/12/16 removed).
    // Empty _dep keeps the slot's default clinical meaning; recorded _dep must match allowed list.
    'service_departments' => [
        'service1' => ['006', '031', '024', '026', '027', '038', '041', '042', '040', '043', '002', '004', '005', '011', '012', '016', '019', '025', '029', '030', '047'],
        'service2' => ['009', '002', '004', '005', '011', '012', '016', '019', '025', '029', '030', '047'],
        'service3' => ['031', '009', '008', '002', '004', '005', '011', '012', '016', '019', '025', '029', '030', '047'],
        'service5' => ['010', '034'],
        'service6' => ['007', '005', '030'],
        'service7' => ['010', '034'],
        'service9' => ['016'],
        'service10' => ['011'],
    ],

    // Optional schema overrides, never SQL supplied by a browser.
    'lab_columns' => [
        'vn' => 'vn',
        'id' => 'lab_order_number',
        'order_date' => 'order_date',
        'order_time' => 'order_time',
        'receive_date' => 'receive_date',
        'receive_time' => 'receive_time',
        'report_date' => 'report_date',
        'report_time' => 'report_time',
        'item_count' => 'item_count',
    ],

    // Ward 01 and HOME WARD 04 are separate cohorts. Bed IDs remain text.
    'inpatient' => [
        'ward_code' => '01',
        'home_ward_code' => '04',
        // Hospital-confirmed real-bed denominator, independent of supplemental capacity.
        'occupancy_base_beds' => 30,
        'waiting_bed_numbers' => ['รอรับ', 'รอเตียง'],
        // Accept 1..24 or 01..24, but never coerce 001 to 1. P/C prefixes are regular.
        'regular_bed_pattern' => '~^(?:0?[1-9]|1[0-9]|2[0-4]|[PC].*)$~iD',
        'supplemental_bed_pattern' => '~^T.*$~iD',
    ],
];
