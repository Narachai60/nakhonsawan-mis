<?php
return [
    'reviewed' => false,
    'timezone' => 'Asia/Bangkok',
    'refresh_seconds' => 30,
    // Visual age groups, not an assertion about employment or a clinical assessment.
    'avatar_age_bands' => ['child_max_age'=>14, 'senior_min_age'=>60],
    'zones' => [
        'registration' => ['name'=>'เวชระเบียน','code'=>'006','capacity'=>20,'departments'=>['006']],
        'screening' => ['name'=>'ซักประวัติ','code'=>'031','capacity'=>30,'departments'=>['031','024','026','027','038','041','042','040','043']],
        'lab' => ['name'=>'ห้องแล็บ','code'=>'001','capacity'=>20,'departments'=>['001','017','003']],
        'pharmacy' => ['name'=>'ห้องยา','code'=>'010','capacity'=>40,'departments'=>['010','034']],
        'finance' => ['name'=>'ห้องการเงิน','code'=>'007','capacity'=>40,'departments'=>['007','039']],
        'doctor' => ['name'=>'ห้องตรวจแพทย์','code'=>'009','capacity'=>40,'departments'=>['009']],
        'dental' => ['name'=>'ห้องฟัน','code'=>'011','capacity'=>15,'departments'=>['011']],
        'er' => ['name'=>'ห้องฉุกเฉิน','code'=>'030','capacity'=>12,'departments'=>['030']],
    ],
    'targets' => ['screening'=>45,'doctor'=>30,'pharmacy'=>15,'hospital'=>90],
    // A recorded department that disagrees with a named service must not be labelled as that service.
    // Empty _dep keeps the existing time-field interpretation; it is not evidence of a department visit.
    'service_departments' => [
        'service4'=>['031'],'service11'=>['031'],'service5'=>['010','009'],'service12'=>['009'],
        'service6'=>['007','039','010'],'service16'=>['010'],
    ],
    // Optional schema overrides, never SQL supplied by a browser.
    'lab_columns' => ['vn'=>'vn','id'=>'lab_order_number','order_date'=>'order_date','order_time'=>'order_time','receive_date'=>'receive_date','receive_time'=>'receive_time','report_date'=>'report_date','report_time'=>'report_time','item_count'=>'item_count'],
    'rx_staff_column' => 'pay_staff',
    'rx_staff_fallback_column' => 'login',
    // Ward 01 and HOME WARD 04 are separate cohorts. Bed IDs remain text.
    'inpatient' => [
        'ward_code'=>'01',
        'home_ward_code'=>'04',
        // Hospital-confirmed real-bed denominator, independent of supplemental capacity.
        'occupancy_base_beds'=>30,
        'waiting_bed_numbers'=>['รอรับ'],
        // Accept 1..24 or 01..24, but never coerce 001 to 1. P/C prefixes are regular.
        'regular_bed_pattern'=>'~^(?:0?[1-9]|1[0-9]|2[0-4]|[PC].*)$~iD',
        'supplemental_bed_pattern'=>'~^T.*$~iD',
    ],
];
