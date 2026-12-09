<?php

return [
    'hospital_code' => '11220',
    'hospital_name' => 'โรงพยาบาลแม่วงก์',
    'region' => '3',
    'province' => '60',
    'first_fiscal_year' => 2561,
    'cache_seconds' => 1800,
    'retry_seconds' => 300,
    'timeout_seconds' => 18,
    // Optional trusted CA bundle. Certificate verification is always enabled.
    'ca_bundle' => env('CMI_CA_BUNDLE'),
];
