<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Official MOPH Provider ID OAuth 2.0 Service (Specification dated 26 May 2025).
 *
 * Endpoints:
 *   1. GET  {base_url}/v1/oauth2/authorize
 *   2. POST {base_url}/v1/oauth2/token        (Basic base64(client_id:client_secret), form-urlencoded)
 *   3. GET  {base_url}/api/v1/services/profile (Bearer + client-id + secret-key headers)
 *   4. POST {base_url}/v1/oauth2/introspect   (Basic base64(client_id:client_secret), form-urlencoded)
 *
 * Security invariants:
 *   - HTTPS-only Provider ID endpoints (no http:// downgrade, no SSRF)
 *   - Strict TLS certificate verification always enabled
 *   - Never logs client_secret, access_token, refresh_token, authorization code, or raw CID
 */
class ProviderIdOAuthService
{
    /** @var array<string, mixed> */
    private array $cfg;

    /** @var callable|null Optional HTTP transport stub for unit tests */
    private $httpTransport;

    /**
     * @param array<string, mixed>|null $config
     */
    public function __construct(?array $config = null, ?callable $httpTransport = null)
    {
        $this->cfg = $config ?? $this->loadDefaultConfig();
        $this->httpTransport = $httpTransport;
    }

    public function isEnabled(): bool
    {
        return (bool) ($this->cfg['enabled'] ?? true);
    }

    public function isFallbackLocalEnabled(): bool
    {
        return (bool) ($this->cfg['fallback_local'] ?? false);
    }

    public function getEnvironment(): string
    {
        $env = strtolower(trim((string) ($this->cfg['env'] ?? 'prd')));

        return in_array($env, ['uat', 'prd'], true) ? $env : 'prd';
    }

    public function getBaseUrl(): string
    {
        $raw = trim((string) ($this->cfg['base_url'] ?? ''));
        if ($raw === '') {
            $raw = $this->getEnvironment() === 'uat'
                ? 'https://uat-provider.id.th'
                : 'https://provider.id.th';
        }
        $clean = rtrim($raw, '/');

        if (!self::isValidHttpsUrl($clean)) {
            throw new InvalidArgumentException('Provider ID base_url must be a valid HTTPS URL.');
        }

        return $clean;
    }

    public function getClientId(): string
    {
        return trim((string) ($this->cfg['client_id'] ?? ''));
    }

    public function getClientSecret(): string
    {
        return trim((string) ($this->cfg['client_secret'] ?? ''));
    }

    public function getScopes(): string
    {
        $scopes = trim((string) ($this->cfg['scopes'] ?? 'cid title_th name_th organization ial'));

        return $scopes !== '' ? $scopes : 'cid title_th name_th organization ial';
    }

    /**
     * @return array<int, string>
     */
    public function getAllowedHcodes(): array
    {
        $raw = $this->cfg['allowed_hcodes'] ?? ['11220'];
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            $code = strtoupper(trim((string) $item));
            if ($code !== '' && preg_match('/^[A-Z0-9]{4,16}$/', $code)) {
                $out[] = $code;
            }
        }

        return array_values(array_unique($out));
    }

    public function requiresHosxpActive(): bool
    {
        return (bool) ($this->cfg['require_hosxp_active'] ?? true);
    }

    public function getMinIal(): float
    {
        return max(0.0, (float) ($this->cfg['min_ial'] ?? 0.0));
    }

    public function shouldVerifyIntrospect(): bool
    {
        return (bool) ($this->cfg['verify_introspect'] ?? false);
    }

    public function getStateTtlSeconds(): int
    {
        return max(60, min(600, (int) ($this->cfg['state_ttl_seconds'] ?? 300)));
    }

    public function resolveRedirectUri(?string $fallbackUrl = null): string
    {
        $configured = trim((string) ($this->cfg['redirect_uri'] ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        if ($fallbackUrl !== null && trim($fallbackUrl) !== '') {
            return trim($fallbackUrl);
        }

        if (function_exists('route')) {
            try {
                return route('provider-id.callback');
            } catch (\Throwable $e) {
                // Fall through to app.url
            }
        }

        $appUrl = function_exists('config') ? rtrim((string) config('app.url', ''), '/') : '';

        return $appUrl !== '' ? ($appUrl . '/auth/provider-id/callback') : '/auth/provider-id/callback';
    }

    public function isConfigured(): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        if ($this->getClientId() === '' || $this->getClientSecret() === '') {
            return false;
        }

        try {
            $this->getBaseUrl();
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * Step 1: Build Provider ID OAuth 2.0 Authorization Request URL.
     */
    public function buildAuthorizeUrl(string $state, string $redirectUri): string
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Provider ID OAuth credentials are not configured.');
        }

        $cleanState = trim($state);
        if (strlen($cleanState) < 16) {
            throw new InvalidArgumentException('OAuth state parameter must be at least 16 characters.');
        }

        $cleanRedirect = trim($redirectUri);
        if ($cleanRedirect === '') {
            throw new InvalidArgumentException('OAuth redirect_uri is required.');
        }

        $query = http_build_query([
            'client_id' => $this->getClientId(),
            'response_type' => 'code',
            'redirect_uri' => $cleanRedirect,
            'scope' => $this->getScopes(),
            'state' => $cleanState,
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->getBaseUrl() . '/v1/oauth2/authorize?' . $query;
    }

    /**
     * Step 2.1: Exchange authorization_code for Provider ID access_token.
     *
     * @return array{ok: bool, access_token?: string, token_type?: string, expires_in?: int, scope?: string, cid?: ?string, name_th?: string, name_eng?: string, error?: string, http_status?: int}
     */
    public function exchangeAuthorizationCode(string $code, string $redirectUri): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'error' => 'not_configured'];
        }

        $cleanCode = trim($code);
        if ($cleanCode === '' || strlen($cleanCode) > 2048) {
            return ['ok' => false, 'error' => 'invalid_code'];
        }

        $url = $this->getBaseUrl() . '/v1/oauth2/token';
        $headers = [
            'Authorization' => 'Basic ' . base64_encode($this->getClientId() . ':' . $this->getClientSecret()),
            'Accept' => 'application/json',
        ];
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $cleanCode,
            'redirect_uri' => trim($redirectUri),
        ];

        $resp = $this->sendRequest('POST', $url, $headers, $body, 'form');
        if (!$resp['ok']) {
            return [
                'ok' => false,
                'error' => $resp['error'] ?? 'token_request_failed',
                'http_status' => $resp['status'] ?? 0,
            ];
        }

        $json = $resp['json'] ?? [];
        $data = (isset($json['data']) && is_array($json['data'])) ? $json['data'] : $json;
        $accessToken = trim((string) ($data['access_token'] ?? ''));

        if ($accessToken === '') {
            return [
                'ok' => false,
                'error' => 'missing_access_token',
                'http_status' => $resp['status'] ?? 200,
            ];
        }

        $rawCid = isset($data['cid']) ? HosxpStaffVerifier::normalizeCid((string) $data['cid']) : null;

        return [
            'ok' => true,
            'access_token' => $accessToken,
            'token_type' => trim((string) ($data['token_type'] ?? 'Bearer')),
            'expires_in' => max(0, (int) ($data['expires_in'] ?? 0)),
            'scope' => trim((string) ($data['scope'] ?? '')),
            'cid' => $rawCid,
            'name_th' => trim((string) ($data['name_th'] ?? '')),
            'name_eng' => trim((string) ($data['name_eng'] ?? '')),
            'http_status' => $resp['status'] ?? 200,
        ];
    }

    /**
     * Step 3: Fetch verified personal and hospital organization profile from Provider ID.
     *
     * @return array{ok: bool, profile?: array<string, mixed>, error?: string, http_status?: int}
     */
    public function fetchProfile(string $accessToken): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'error' => 'not_configured'];
        }

        $token = trim($accessToken);
        if ($token === '') {
            return ['ok' => false, 'error' => 'missing_access_token'];
        }

        $query = [];
        if ((bool) ($this->cfg['profile_idp_permission'] ?? true)) {
            $query['moph_idp_permission'] = '1';
        }
        if ((bool) ($this->cfg['profile_position_type'] ?? true)) {
            $query['position_type'] = '1';
        }

        $url = $this->getBaseUrl() . '/api/v1/services/profile';
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $token,
            'client-id' => $this->getClientId(),
            'secret-key' => $this->getClientSecret(),
        ];

        $resp = $this->sendRequest('GET', $url, $headers, [], 'json');
        if (!$resp['ok']) {
            return [
                'ok' => false,
                'error' => $resp['error'] ?? 'profile_request_failed',
                'http_status' => $resp['status'] ?? 0,
            ];
        }

        $json = $resp['json'] ?? [];
        $data = (isset($json['data']) && is_array($json['data'])) ? $json['data'] : $json;

        $accountId = trim((string) ($data['account_id'] ?? ''));
        $providerId = trim((string) ($data['provider_id'] ?? ''));
        if ($accountId === '' && $providerId === '') {
            return [
                'ok' => false,
                'error' => 'missing_provider_identity',
                'http_status' => $resp['status'] ?? 200,
            ];
        }

        $fullCid = isset($data['full_cid']) ? HosxpStaffVerifier::normalizeCid((string) $data['full_cid']) : null;
        $hashCidRaw = strtolower(trim((string) ($data['hash_cid'] ?? '')));
        $hashCid = preg_match('/^[a-f0-9]{64}$/', $hashCidRaw) ? $hashCidRaw : null;

        $orgs = [];
        if (isset($data['organization']) && is_array($data['organization'])) {
            foreach ($data['organization'] as $org) {
                if (is_array($org)) {
                    $orgs[] = [
                        'hcode' => trim((string) ($org['hcode'] ?? '')),
                        'code9' => trim((string) ($org['code9'] ?? '')),
                        'hcode9' => trim((string) ($org['hcode9'] ?? '')),
                        'hname_th' => trim((string) ($org['hname_th'] ?? '')),
                        'position' => trim((string) ($org['position'] ?? '')),
                        'position_type' => trim((string) ($org['position_type'] ?? '')),
                        'is_hr_admin' => (bool) ($org['is_hr_admin'] ?? false),
                        'is_director' => (bool) ($org['is_director'] ?? false),
                    ];
                }
            }
        }

        return [
            'ok' => true,
            'http_status' => $resp['status'] ?? 200,
            'profile' => [
                'account_id' => $accountId !== '' ? $accountId : $providerId,
                'provider_id' => $providerId,
                'ial_level' => is_numeric($data['ial_level'] ?? null) ? (float) $data['ial_level'] : 0.0,
                'full_cid' => $fullCid,
                'hash_cid' => $hashCid,
                'title_th' => trim((string) ($data['title_th'] ?? '')),
                'special_title_th' => trim((string) ($data['special_title_th'] ?? '')),
                'name_th' => trim((string) ($data['name_th'] ?? '')),
                'firstname_th' => trim((string) ($data['firstname_th'] ?? '')),
                'lastname_th' => trim((string) ($data['lastname_th'] ?? '')),
                'name_eng' => trim((string) ($data['name_eng'] ?? '')),
                'organizations' => $orgs,
            ],
        ];
    }

    /**
     * Step 5 (Optional): Verify access_token active state via Provider ID Introspect endpoint.
     *
     * @return array{ok: bool, active: bool, sub?: string, error?: string, http_status?: int}
     */
    public function introspectToken(string $accessToken): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'active' => false, 'error' => 'not_configured'];
        }

        $token = trim($accessToken);
        if ($token === '') {
            return ['ok' => false, 'active' => false, 'error' => 'missing_access_token'];
        }

        $url = $this->getBaseUrl() . '/v1/oauth2/introspect';
        $headers = [
            'Authorization' => 'Basic ' . base64_encode($this->getClientId() . ':' . $this->getClientSecret()),
            'Accept' => 'application/json',
        ];

        $resp = $this->sendRequest('POST', $url, $headers, ['token' => $token], 'form');
        if (!$resp['ok']) {
            return [
                'ok' => false,
                'active' => false,
                'error' => $resp['error'] ?? 'introspect_failed',
                'http_status' => $resp['status'] ?? 0,
            ];
        }

        $json = $resp['json'] ?? [];
        $active = (bool) ($json['active'] ?? false);

        return [
            'ok' => true,
            'active' => $active,
            'sub' => trim((string) ($json['sub'] ?? '')),
            'http_status' => $resp['status'] ?? 200,
        ];
    }

    /**
     * Match user's Provider ID organization list against allowed hospital codes (e.g. 11220).
     * Supports MOPH Provider ID canonical formats:
     *   - Exact 5-digit or 9-digit match on hcode, code9, or hcode9
     *   - For 5-digit allowed codes (e.g. 11220): exact 001122000, 000011220, or [A-Z]{2}0011220
     *
     * @param array<int, array<string, mixed>> $organizations
     * @param array<int, string> $allowedHcodes
     * @return array<string, mixed>|null
     */
    public static function matchAllowedOrganization(array $organizations, array $allowedHcodes): ?array
    {
        if ($allowedHcodes === []) {
            return $organizations[0] ?? ['hcode' => '', 'hname_th' => '', 'position' => ''];
        }

        $normalizedAllowed = [];
        foreach ($allowedHcodes as $code) {
            $clean = strtoupper(trim((string) $code));
            if ($clean !== '' && preg_match('/^[A-Z0-9]{4,16}$/', $clean)) {
                $normalizedAllowed[] = $clean;
            }
        }
        if ($normalizedAllowed === []) {
            return null;
        }

        foreach ($organizations as $org) {
            if (!is_array($org)) {
                continue;
            }
            $candidates = [
                strtoupper(trim((string) ($org['hcode'] ?? ''))),
                strtoupper(trim((string) ($org['code9'] ?? ''))),
                strtoupper(trim((string) ($org['hcode9'] ?? ''))),
            ];

            foreach ($candidates as $cand) {
                if ($cand === '') {
                    continue;
                }
                foreach ($normalizedAllowed as $allowed) {
                    if ($cand === $allowed) {
                        return $org;
                    }
                    if (preg_match('/^\d{5}$/', $allowed)) {
                        $quoted = preg_quote($allowed, '/');
                        if (
                            preg_match('/^00' . $quoted . '00$/', $cand)
                            || preg_match('/^0000' . $quoted . '$/', $cand)
                            || preg_match('/^[A-Z]{2}00' . $quoted . '$/', $cand)
                        ) {
                            return $org;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Keyed HMAC-SHA256 over Provider ID's SHA-256 CID digest so unsalted SHA-256 is never persisted directly.
     */
    public static function hashProviderCidSha256(string $sha256Hex, ?string $secretKey = null): ?string
    {
        $clean = strtolower(trim($sha256Hex));
        if (!preg_match('/^[a-f0-9]{64}$/', $clean)) {
            return null;
        }

        $secret = $secretKey ?? (function_exists('config') ? (string) config('app.key', '') : '');

        return hash_hmac('sha256', 'mis_provider_cid_sha256_v1|' . $clean, $secret);
    }

    /**
     * Build clean Thai display name from Provider ID profile and token fallback.
     *
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $tokenData
     */
    public static function extractDisplayName(array $profile, array $tokenData = []): string
    {
        $title = trim((string) ($profile['special_title_th'] ?? ''));
        if ($title === '') {
            $title = trim((string) ($profile['title_th'] ?? ''));
        }

        $nameTh = trim((string) ($profile['name_th'] ?? ''));
        if ($nameTh === '') {
            $fn = trim((string) ($profile['firstname_th'] ?? ''));
            $ln = trim((string) ($profile['lastname_th'] ?? ''));
            $nameTh = trim($fn . ' ' . $ln);
        }
        if ($nameTh === '') {
            $nameTh = trim((string) ($tokenData['name_th'] ?? ''));
        }

        if ($nameTh !== '') {
            if ($title !== '' && !str_starts_with($nameTh, $title)) {
                return mb_substr($title . $nameTh, 0, 120);
            }

            return mb_substr($nameTh, 0, 120);
        }

        $nameEng = trim((string) ($profile['name_eng'] ?? ($tokenData['name_eng'] ?? '')));

        return $nameEng !== '' ? mb_substr($nameEng, 0, 120) : 'Provider ID Staff';
    }

    public static function isValidHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''));

        return $scheme === 'https' && $host !== '';
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $body
     * @return array{ok: bool, status: int, json?: array<string, mixed>, error?: string}
     */
    private function sendRequest(
        string $method,
        string $url,
        array $headers,
        array $body,
        string $bodyType
    ): array {
        if (!self::isValidHttpsUrl($url)) {
            return ['ok' => false, 'status' => 0, 'error' => 'insecure_url'];
        }

        if ($this->httpTransport !== null) {
            $res = ($this->httpTransport)($method, $url, $headers, $body, $bodyType);
            if (!is_array($res)) {
                return ['ok' => false, 'status' => 0, 'error' => 'transport_error'];
            }

            return $res;
        }

        $timeout = max(5, min(30, (int) ($this->cfg['timeout_seconds'] ?? 15)));
        $caBundle = $this->cfg['ca_bundle'] ?? null;
        $verifyOption = (is_string($caBundle) && trim($caBundle) !== '' && is_file($caBundle))
            ? $caBundle
            : true;

        try {
            $req = Http::timeout($timeout)
                ->withOptions([
                    'verify' => $verifyOption,
                    'allow_redirects' => false,
                ])
                ->withHeaders($headers);

            if ($method === 'POST') {
                $response = $bodyType === 'form'
                    ? $req->asForm()->post($url, $body)
                    : $req->post($url, $body);
            } else {
                $response = $req->get($url);
            }

            $status = $response->status();
            $decoded = $response->json();

            if ($status < 200 || $status >= 300 || !is_array($decoded)) {
                if (class_exists(Log::class)) {
                    Log::warning('Provider ID API returned non-2xx response', [
                        'endpoint' => parse_url($url, PHP_URL_PATH),
                        'status' => $status,
                    ]);
                }

                return [
                    'ok' => false,
                    'status' => $status,
                    'error' => 'http_' . $status,
                ];
            }

            return [
                'ok' => true,
                'status' => $status,
                'json' => $decoded,
            ];
        } catch (\Throwable $e) {
            if (class_exists(Log::class)) {
                Log::error('Provider ID API network error', [
                    'endpoint' => parse_url($url, PHP_URL_PATH),
                    'exception' => get_class($e),
                ]);
            }

            return [
                'ok' => false,
                'status' => 0,
                'error' => 'network_error',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadDefaultConfig(): array
    {
        if (function_exists('config')) {
            $loaded = config('provider_id');
            if (is_array($loaded)) {
                return $loaded;
            }
        }

        $path = dirname(__DIR__, 2) . '/config/provider_id.php';
        if (is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                return $loaded;
            }
        }

        return [
            'enabled' => true,
            'fallback_local' => false,
            'env' => 'prd',
            'base_url' => 'https://provider.id.th',
            'client_id' => '',
            'client_secret' => '',
            'redirect_uri' => '',
            'scopes' => 'cid title_th name_th organization ial',
            'allowed_hcodes' => ['11220'],
            'require_hosxp_active' => true,
            'min_ial' => 0.0,
            'verify_introspect' => false,
            'timeout_seconds' => 15,
            'state_ttl_seconds' => 300,
            'ca_bundle' => null,
        ];
    }
}
