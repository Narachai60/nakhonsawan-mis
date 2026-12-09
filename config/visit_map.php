<?php

return [
    // unknown | arrival. Arrival means a recorded department-entry timestamp,
    // NOT a confirmed separation of queue waiting time from treatment time.
    'service_time_semantics' => env('VISIT_MAP_SERVICE_TIME_SEMANTICS', 'unknown'),
    'seats_per_room' => 50,
    'refresh_seconds' => 30,
    // Only existing columns are selected; absent measurements remain null.
    // Confirmed against the opdscreen columns supplied by the hospital.
    'vital_columns' => [
        'weight' => 'bw', 'height' => 'height', 'bmi' => 'bmi',
        'systolic' => 'bps', 'diastolic' => 'bpd', 'pulse' => 'pulse',
        'temperature' => 'temperature', 'respiratory_rate' => 'rr',
    ],
    'stage_departments' => [
        'registration' => ['006'], 'lab' => ['003'], 'screening' => ['031'],
        'doctor' => ['009'], 'pharmacy' => ['010'], 'home' => ['046'],
    ],
];
