<?php

declare(strict_types=1);

$envHelper = static function (string $key, $default = null) {
    return function_exists('env') ? env($key, $default) : $default;
};

$rawExcluded = (string) $envHelper('APPT_EXCLUDED_STATUS_IDS', '3,4');
$excludedStatusIds = [];
foreach (explode(',', $rawExcluded) as $part) {
    $trimmed = trim($part);
    if ($trimmed !== '' && ctype_digit($trimmed)) {
        $excludedStatusIds[] = (int) $trimmed;
    }
}
if ($excludedStatusIds === []) {
    $excludedStatusIds = [3, 4];
}

return [
    'connection' => (string) $envHelper('QUEUE_FLOW_DB_CONNECTION', 'pgsql'),
    'timezone' => 'Asia/Bangkok',
    'max_range_days' => 92,
    'lookback_days' => 31,
    'lookahead_days' => 365,
    'warn_pct' => 80,
    'full_pct' => 100,

    // HOSxP XE v4 queue schedule template type (2 = clinic/appointment schedule; null = all)
    'schedule_tmpl_type_id' => $envHelper('APPT_SCHEDULE_TMPL_TYPE_ID', 2),
    'idle_timeout_seconds' => 300,
    'absolute_ttl_seconds' => 900,
    'captcha_ttl_seconds' => 120,
    'enroll_ttl_seconds' => 300,
    'schema_cache_ttl' => 900,
    'data_cache_ttl' => 60,
    'audit_hmac_key' => (string) $envHelper('APPT_AUDIT_HMAC_KEY', ''),
    'excluded_status_ids' => array_values(array_unique($excludedStatusIds)),
    'bcrypt_rounds' => max(10, min(14, (int) $envHelper('BCRYPT_ROUNDS', 12))),
    'issuer' => 'Maewong Hospital MIS',
];
