<?php

return [
    'refer_connection' => 'mysql2',
    'hosxp_connection' => 'pgsql',
    'vn_column' => 'vn',
    // Match AN exactly through ipt when the Refer system stores an admission number here.
    // Never strip leading zeroes or match by HN/date as a substitute for VN.
    'allow_an_lookup' => true,
    'batch_size' => 400,
    'cache_seconds' => 60,
];
