<?php

declare(strict_types=1);

$envHelper = static function (string $key, $default = null) {
    return function_exists('env') ? env($key, $default) : $default;
};

$envMode = strtolower(trim((string) $envHelper('PROVIDER_ID_ENV', 'prd')));
if (!in_array($envMode, ['uat', 'prd'], true)) {
    $envMode = 'prd';
}

$defaultBaseUrl = $envMode === 'uat'
    ? 'https://uat-provider.id.th'
    : 'https://provider.id.th';

$rawBaseUrl = trim((string) $envHelper('PROVIDER_ID_BASE_URL', ''));
$resolvedBaseUrl = $rawBaseUrl !== '' ? rtrim($rawBaseUrl, '/') : $defaultBaseUrl;

$rawHcodes = (string) $envHelper('PROVIDER_ID_ALLOWED_HCODES', '11220');
$allowedHcodes = [];
foreach (explode(',', $rawHcodes) as $part) {
    $code = strtoupper(trim($part));
    if ($code !== '' && preg_match('/^[A-Z0-9]{4,16}$/', $code)) {
        $allowedHcodes[] = $code;
    }
}

$rawBool = static function ($val, bool $default): bool {
    if (is_bool($val)) {
        return $val;
    }
    if ($val === null || $val === '') {
        return $default;
    }
    $parsed = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    return $parsed ?? $default;
};

return [
    // Master toggle for MOPH Provider ID OAuth 2.0
    'enabled' => $rawBool($envHelper('PROVIDER_ID_ENABLED', true), true),

    // Emergency fallback to legacy local password/2FA login when Provider ID is unavailable
    'fallback_local' => $rawBool($envHelper('PROVIDER_ID_FALLBACK_LOCAL', false), false),

    // Environment: 'uat' (https://uat-provider.id.th) or 'prd' (https://provider.id.th)
    'env' => $envMode,
    'base_url' => $resolvedBaseUrl,

    // Credentials issued by MOPH Provider ID (set in .env on server, never commit secrets)
    'client_id' => trim((string) $envHelper('PROVIDER_ID_CLIENT_ID', '')),
    'client_secret' => trim((string) $envHelper('PROVIDER_ID_CLIENT_SECRET', '')),

    // Registered single callback URI across the entire MIS
    'redirect_uri' => trim((string) $envHelper('PROVIDER_ID_REDIRECT_URI', '')),

    // Official Provider ID OAuth 2.0 scopes (26 May 2025 specification)
    'scopes' => trim((string) $envHelper('PROVIDER_ID_SCOPES', 'cid title_th name_th organization ial')),

    // Restrict logins to Maewong Hospital (11220) or configured hospital codes (empty = allow any)
    'allowed_hcodes' => array_values(array_unique($allowedHcodes)),

    // Require active staff record in HOSxP XE v4 (officer/doctor/opduser) in addition to Provider ID
    'require_hosxp_active' => $rawBool($envHelper('PROVIDER_ID_REQUIRE_HOSXP_ACTIVE', true), true),

    // Optional minimum Provider ID Identity Assurance Level (e.g. 2.3; 0 = accept all verified levels)
    'min_ial' => max(0.0, (float) $envHelper('PROVIDER_ID_MIN_IAL', 0.0)),

    // Optional extra server-side call to POST /v1/oauth2/introspect
    'verify_introspect' => $rawBool($envHelper('PROVIDER_ID_VERIFY_INTROSPECT', false), false),

    // Request profile optional query flags (official Provider ID spec)
    'profile_position_type' => true,
    'profile_idp_permission' => true,

    // OAuth security timeouts
    'timeout_seconds' => max(5, min(30, (int) $envHelper('PROVIDER_ID_TIMEOUT_SECONDS', 15))),
    'state_ttl_seconds' => max(60, min(600, (int) $envHelper('PROVIDER_ID_STATE_TTL_SECONDS', 300))),

    // Optional custom CA bundle path (TLS verification is ALWAYS enabled)
    'ca_bundle' => $envHelper('PROVIDER_ID_CA_BUNDLE', null),
];
