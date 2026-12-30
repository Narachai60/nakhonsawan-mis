<?php

declare(strict_types=1);

/**
 * Standalone Security & Protocol Verification Suite for MOPH Provider ID OAuth 2.0 Integration.
 * Runs cleanly without vendor/autoload.php or live network access.
 *
 * Usage: php developer/tests/test-provider-id-oauth.php
 */

$root = dirname(__DIR__, 2);

require_once $root . '/app/Services/HosxpStaffVerifier.php';
require_once $root . '/app/Services/ProviderIdOAuthService.php';

use App\Services\ProviderIdOAuthService;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assertSameValue($expected, $actual, string $label): void
{
    $ok = ($expected === $actual);
    $detail = $ok ? '' : sprintf(' (expected=%s, actual=%s)', var_export($expected, true), var_export($actual, true));
    assertTrue($ok, $label . $detail);
}

// =========================================================================
// 1. config/provider_id.php defaults
// =========================================================================
$cfg = require $root . '/config/provider_id.php';
assertSameValue(true, $cfg['enabled'] ?? null, 'config/provider_id.php defaults enabled=true');
assertSameValue(false, $cfg['fallback_local'] ?? null, 'config/provider_id.php defaults fallback_local=false');
assertSameValue('prd', $cfg['env'] ?? null, 'config/provider_id.php defaults env=prd');
assertSameValue('https://provider.id.th', $cfg['base_url'] ?? null, 'config/provider_id.php defaults base_url=https://provider.id.th');
assertSameValue(['11220'], $cfg['allowed_hcodes'] ?? null, 'config/provider_id.php defaults allowed_hcodes=[11220]');
assertSameValue(true, $cfg['require_hosxp_active'] ?? null, 'config/provider_id.php defaults require_hosxp_active=true');
assertTrue(
    str_contains((string) ($cfg['scopes'] ?? ''), 'cid')
    && str_contains((string) ($cfg['scopes'] ?? ''), 'name_th')
    && str_contains((string) ($cfg['scopes'] ?? ''), 'organization')
    && str_contains((string) ($cfg['scopes'] ?? ''), 'ial'),
    'config/provider_id.php requests official cid/name_th/organization/ial scopes'
);

// =========================================================================
// 2. ProviderIdOAuthService URL resolution & HTTPS enforcement
// =========================================================================
$uatSvc = new ProviderIdOAuthService([
    'enabled' => true,
    'env' => 'uat',
    'base_url' => '',
    'client_id' => 'test-client',
    'client_secret' => 'test-secret',
]);
assertSameValue('https://uat-provider.id.th', $uatSvc->getBaseUrl(), 'UAT env resolves to https://uat-provider.id.th');
assertTrue($uatSvc->isConfigured(), 'Configured UAT service reports isConfigured=true');

$unconfiguredSvc = new ProviderIdOAuthService([
    'enabled' => true,
    'env' => 'prd',
    'client_id' => '',
    'client_secret' => '',
]);
assertTrue(!$unconfiguredSvc->isConfigured(), 'Missing credentials reports isConfigured=false');

$httpThrown = false;
try {
    $badSvc = new ProviderIdOAuthService([
        'enabled' => true,
        'base_url' => 'http://provider.id.th',
        'client_id' => 'c',
        'client_secret' => 's',
    ]);
    $badSvc->getBaseUrl();
} catch (InvalidArgumentException $e) {
    $httpThrown = true;
}
assertTrue($httpThrown, 'Non-HTTPS base_url is rejected with InvalidArgumentException');
assertTrue(!ProviderIdOAuthService::isValidHttpsUrl('http://provider.id.th'), 'isValidHttpsUrl rejects http://');
assertTrue(!ProviderIdOAuthService::isValidHttpsUrl('javascript:alert(1)'), 'isValidHttpsUrl rejects javascript:');
assertTrue(ProviderIdOAuthService::isValidHttpsUrl('https://provider.id.th'), 'isValidHttpsUrl accepts https://provider.id.th');

// =========================================================================
// 3. Authorization Request URL (Spec Step 1)
// =========================================================================
$state = bin2hex(random_bytes(32));
$redirectUri = 'https://misp-mwg.moph.go.th:9999/auth/provider-id/callback';
$authUrl = $uatSvc->buildAuthorizeUrl($state, $redirectUri);
assertTrue(str_starts_with($authUrl, 'https://uat-provider.id.th/v1/oauth2/authorize?'), 'Authorize URL targets /v1/oauth2/authorize');
parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $authParams);
assertSameValue('test-client', $authParams['client_id'] ?? null, 'Authorize URL includes client_id');
assertSameValue('code', $authParams['response_type'] ?? null, 'Authorize URL includes response_type=code');
assertSameValue($redirectUri, $authParams['redirect_uri'] ?? null, 'Authorize URL includes exact redirect_uri');
assertSameValue($state, $authParams['state'] ?? null, 'Authorize URL includes CSPRNG state');
assertTrue(str_contains((string) ($authParams['scope'] ?? ''), 'organization'), 'Authorize URL includes organization scope');

$shortStateThrown = false;
try {
    $uatSvc->buildAuthorizeUrl('short', $redirectUri);
} catch (InvalidArgumentException $e) {
    $shortStateThrown = true;
}
assertTrue($shortStateThrown, 'buildAuthorizeUrl rejects weak state (<16 chars)');

// =========================================================================
// 4. Token Exchange, Profile Fetch, and Introspect (Spec Steps 2, 3, 5)
// =========================================================================
$capturedCalls = [];
$stubTransport = static function (string $method, string $url, array $headers, array $body, string $bodyType) use (&$capturedCalls): array {
    $capturedCalls[] = compact('method', 'url', 'headers', 'body', 'bodyType');

    if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/v1/oauth2/token')) {
        return [
            'ok' => true,
            'status' => 200,
            'json' => [
                'status' => 'Success',
                'data' => [
                    'access_token' => 'tok_sample_123',
                    'refresh_token' => 'ref_sample_456',
                    'expires_in' => 86400,
                    'token_type' => 'Bearer',
                    'scope' => 'cid title_th name_th organization ial',
                    'cid' => '1101700203450',
                    'name_th' => 'ทดสอบ แม่วงก์',
                    'name_eng' => 'Test Maewong',
                ],
                'code' => 200,
            ],
        ];
    }

    if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/api/v1/services/profile')) {
        return [
            'ok' => true,
            'status' => 200,
            'json' => [
                'status' => 200,
                'message' => 'OK',
                'data' => [
                    'ial_level' => 2.3,
                    'account_id' => '5440000123456',
                    'hash_cid' => str_repeat('a', 64),
                    'provider_id' => '0111111111X21',
                    'title_th' => 'นาย',
                    'special_title_th' => 'นายแพทย์',
                    'name_th' => 'ทดสอบ แม่วงก์',
                    'firstname_th' => 'ทดสอบ',
                    'lastname_th' => 'แม่วงก์',
                    'organization' => [
                        [
                            'hcode' => '001122000',
                            'code9' => '11220',
                            'hcode9' => 'EA0011220',
                            'hname_th' => 'โรงพยาบาลแม่วงก์',
                            'position' => 'แพทย์',
                            'position_type' => 'แพทย์',
                            'is_hr_admin' => false,
                            'is_director' => false,
                        ],
                    ],
                ],
            ],
        ];
    }

    if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/v1/oauth2/introspect')) {
        return [
            'ok' => true,
            'status' => 200,
            'json' => [
                'active' => true,
                'scope' => ['id_card', 'Biz'],
                'sub' => '5440000123456',
            ],
        ];
    }

    return ['ok' => false, 'status' => 404, 'error' => 'http_404'];
};

$mockSvc = new ProviderIdOAuthService([
    'enabled' => true,
    'env' => 'prd',
    'client_id' => 'mwg-client',
    'client_secret' => 'mwg-secret',
    'allowed_hcodes' => ['11220'],
], $stubTransport);

$tokRes = $mockSvc->exchangeAuthorizationCode('auth_code_xyz', $redirectUri);
assertTrue($tokRes['ok'] === true, 'exchangeAuthorizationCode succeeds with valid token payload');
assertSameValue('tok_sample_123', $tokRes['access_token'] ?? null, 'exchangeAuthorizationCode parses data.access_token');
assertSameValue('1101700203450', $tokRes['cid'] ?? null, 'exchangeAuthorizationCode normalizes data.cid');
assertSameValue('POST', $capturedCalls[0]['method'] ?? null, 'Token request uses HTTP POST');
assertSameValue('form', $capturedCalls[0]['bodyType'] ?? null, 'Token request uses application/x-www-form-urlencoded');
assertSameValue(
    'Basic ' . base64_encode('mwg-client:mwg-secret'),
    $capturedCalls[0]['headers']['Authorization'] ?? null,
    'Token request uses Basic base64(client_id:client_secret) header'
);
assertSameValue('authorization_code', $capturedCalls[0]['body']['grant_type'] ?? null, 'Token request sends grant_type=authorization_code');

$profRes = $mockSvc->fetchProfile('tok_sample_123');
assertTrue($profRes['ok'] === true, 'fetchProfile succeeds with valid profile payload');
assertSameValue('GET', $capturedCalls[1]['method'] ?? null, 'Profile request uses HTTP GET');
assertSameValue('Bearer tok_sample_123', $capturedCalls[1]['headers']['Authorization'] ?? null, 'Profile request sends Bearer token');
assertSameValue('mwg-client', $capturedCalls[1]['headers']['client-id'] ?? null, 'Profile request sends client-id header');
assertSameValue('mwg-secret', $capturedCalls[1]['headers']['secret-key'] ?? null, 'Profile request sends secret-key header');
assertSameValue('5440000123456', $profRes['profile']['account_id'] ?? null, 'fetchProfile parses account_id');
assertSameValue(2.3, $profRes['profile']['ial_level'] ?? null, 'fetchProfile parses ial_level');

$introRes = $mockSvc->introspectToken('tok_sample_123');
assertTrue(($introRes['ok'] ?? false) && ($introRes['active'] ?? false), 'introspectToken verifies active=true');
assertSameValue('POST', $capturedCalls[2]['method'] ?? null, 'Introspect request uses HTTP POST');
assertSameValue('tok_sample_123', $capturedCalls[2]['body']['token'] ?? null, 'Introspect request sends token form param');

// =========================================================================
// 5. Organization Hospital Code (hcode 11220) Isolation
// =========================================================================
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '11220']], ['11220']) !== null, 'Matches exact 5-digit hcode 11220');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['code9' => '11220']], ['11220']) !== null, 'Matches code9 11220');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '001122000']], ['11220']) !== null, 'Matches MOPH 9-digit padded hcode 001122000');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '000011220']], ['11220']) !== null, 'Matches zero-prefixed 000011220');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode9' => 'EA0011220']], ['11220']) !== null, 'Matches MOPH hcode9 EA0011220');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '11221']], ['11220']) === null, 'Rejects different hospital 11221');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '001122100']], ['11220']) === null, 'Rejects different padded hospital 001122100');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '211220']], ['11220']) === null, 'Rejects substring collision 211220');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([['hcode' => '112201']], ['11220']) === null, 'Rejects suffix collision 112201');
assertTrue(ProviderIdOAuthService::matchAllowedOrganization([], ['11220']) === null, 'Rejects empty organization list');

// =========================================================================
// 6. Keyed CID SHA-256 HMAC & Display Name
// =========================================================================
$rawSha = hash('sha256', '1101700203450');
$keyed = ProviderIdOAuthService::hashProviderCidSha256($rawSha, 'test-app-key');
assertTrue(is_string($keyed) && (bool) preg_match('/^[a-f0-9]{64}$/', $keyed), 'hashProviderCidSha256 outputs 64-hex HMAC');
assertTrue($keyed !== $rawSha, 'hashProviderCidSha256 never stores raw unsalted SHA-256');
assertSameValue(null, ProviderIdOAuthService::hashProviderCidSha256('not-hex', 'test-app-key'), 'hashProviderCidSha256 rejects invalid hash');

$dispName = ProviderIdOAuthService::extractDisplayName($profRes['profile'], $tokRes);
assertSameValue('นายแพทย์ทดสอบ แม่วงก์', $dispName, 'extractDisplayName combines Thai medical title and name cleanly');

// =========================================================================
// 7. Static Security Audits Across Provider ID Files
// =========================================================================
$svcSrc = file_get_contents($root . '/app/Services/ProviderIdOAuthService.php') ?: '';
assertTrue(!preg_match('/verify[\'"]?\s*=>\s*false/i', $svcSrc), 'ProviderIdOAuthService never disables TLS certificate verification');
assertTrue(!preg_match('/Log::\w+\([^;]*(client_secret|access_token|refresh_token|full_cid)/i', $svcSrc), 'ProviderIdOAuthService never logs secrets, tokens, or raw CID');

$ctrlSrc = file_get_contents($root . '/app/Http/Controllers/ProviderIdAuthController.php') ?: '';
assertTrue(str_contains($ctrlSrc, 'random_bytes(32)'), 'ProviderIdAuthController generates 256-bit CSPRNG OAuth state');
assertTrue(str_contains($ctrlSrc, "pull(self::STATE_SESSION_KEY)"), 'ProviderIdAuthController consumes OAuth state single-use via pull()');
assertTrue(str_contains($ctrlSrc, 'hash_equals($expectedState, $incomingState)'), 'ProviderIdAuthController compares state with hash_equals');
assertTrue(str_contains($ctrlSrc, 'matchAllowedOrganization'), 'ProviderIdAuthController enforces hospital hcode policy');
assertTrue(str_contains($ctrlSrc, 'isActiveStaffByProviderIdentity'), 'ProviderIdAuthController enforces live HOSxP active check');
assertTrue(str_contains($ctrlSrc, "\$accessToken = ''"), 'ProviderIdAuthController immediately drops access_token after profile fetch');
assertTrue(!str_contains($ctrlSrc, 'withInput'), 'ProviderIdAuthController never flashes input via withInput()');
assertTrue(!str_contains($ctrlSrc, 'WorkspaceUser::query()->create'), 'ProviderIdAuthController never auto-provisions Workspace write accounts');

$verSrc = file_get_contents($root . '/app/Services/HosxpStaffVerifier.php') ?: '';
assertTrue(!preg_match('/[^\x00-\x7F]/', $verSrc), 'HosxpStaffVerifier.php remains 100% pure ASCII (WIN874-safe)');
assertTrue(!preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE)\b/i', $verSrc), 'HosxpStaffVerifier.php remains strictly Read-Only');
assertTrue(str_contains($verSrc, 'officer_cid_hash256'), 'HosxpStaffVerifier.php supports officer_cid_hash256 lookup');

$apptMwSrc = file_get_contents($root . '/app/Http/Middleware/EnsureAppointmentAuthenticated.php') ?: '';
assertTrue(
    str_contains($apptMwSrc, "'appt_auth_method'")
    && str_contains($apptMwSrc, "hasProviderIdLinked()")
    && str_contains($apptMwSrc, "hasTotpEnabled() && \$account->hasUpgradedPasswordPolicy()"),
    'EnsureAppointmentAuthenticated supports Provider ID sessions while keeping strict 2FA for legacy fallback'
);

$routesPid = file_get_contents($root . '/routes/provider_id.php') ?: '';
$routesWeb = file_get_contents($root . '/routes/web.php') ?: '';
assertTrue(str_contains($routesPid, "throttle:provider-oauth") && str_contains($routesPid, '/redirect') && str_contains($routesPid, '/callback'), 'routes/provider_id.php registers throttled /redirect and /callback');
assertTrue(str_contains($routesWeb, "routes/provider_id.php") || str_contains($routesWeb, "'/provider_id.php'"), 'routes/web.php includes routes/provider_id.php');

$migSrc = file_get_contents($root . '/database/migrations/2026_12_30_000002_add_provider_id_columns.php') ?: '';
assertTrue(str_contains($migSrc, 'WorkspaceDatabase::name()'), 'Provider ID migration targets local MIS WorkspaceDatabase only');

foreach ([
    'resources/views/appointments/login.blade.php',
    'resources/views/staff/login.blade.php',
    'resources/views/workspace/login.blade.php',
] as $viewRel) {
    $vSrc = file_get_contents($root . '/' . $viewRel) ?: '';
    assertTrue(str_contains($vSrc, 'provider-id.redirect'), "{$viewRel} links to provider-id.redirect");
    assertTrue(str_contains($vSrc, '$resolvedFallbackLocal'), "{$viewRel} gates legacy password form behind fallbackLocalEnabled");
    assertTrue(!preg_match('#https?://#i', $vSrc), "{$viewRel} contains ZERO hardcoded external http/https URLs");
}

echo "\nSUMMARY: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
