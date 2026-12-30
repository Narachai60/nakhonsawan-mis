<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAppointmentAuthenticated;
use App\Http\Middleware\EnsureStaffAuthenticated;
use App\Models\StaffAccount;
use App\Models\WorkspaceUser;
use App\Services\AppointmentAuditLogger;
use App\Services\HosxpStaffVerifier;
use App\Services\ProviderIdOAuthService;
use App\Services\StaffAuditLogger;
use App\Services\WorkspaceDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Unified MOPH Provider ID OAuth 2.0 Authentication Controller.
 *
 * Handles one registered Redirect URI (/auth/provider-id/callback) for all 3 protected surfaces:
 *   - flow=staff        -> Staff guard (/queue-flow individual data, 3D visit map)
 *   - flow=appointments -> Isolated high-security appt_* session (/appointments)
 *   - flow=workspace    -> Workspace guard (/workspace data entry, least-privilege mapped users only)
 */
class ProviderIdAuthController extends Controller
{
    private const ALLOWED_FLOWS = ['staff', 'appointments', 'workspace'];

    private const STATE_SESSION_KEY = 'provider_id_oauth_state';

    public function redirect(Request $request, ProviderIdOAuthService $oauth)
    {
        $flow = $this->normalizeFlow((string) $request->query('flow', 'staff'));
        $next = EnsureStaffAuthenticated::sanitizeNextPath((string) $request->query('next', ''));

        if (!$oauth->isConfigured()) {
            return $this->redirectFlowError(
                $flow,
                $next,
                'ระบบยังไม่ได้ตั้งค่า PROVIDER_ID_CLIENT_ID / PROVIDER_ID_CLIENT_SECRET ในไฟล์ .env กรุณาแจ้งผู้ดูแลระบบ IT'
            );
        }

        if ($flow === 'appointments') {
            EnsureAppointmentAuthenticated::clearAppointmentSession($request);
        }

        $state = bin2hex(random_bytes(32));
        $redirectUri = $oauth->resolveRedirectUri(route('provider-id.callback'));

        $request->session()->put(self::STATE_SESSION_KEY, [
            'state' => $state,
            'flow' => $flow,
            'next' => $next,
            'redirect_uri' => $redirectUri,
            'created_at' => time(),
            'ip_prefix' => AppointmentAuditLogger::ipPrefix($request->ip()),
            'ua_hash' => AppointmentAuditLogger::uaHash($request->userAgent()),
        ]);

        if ($flow === 'appointments') {
            AppointmentAuditLogger::log('appt_provider_oauth_start', null, $request, [
                'env' => $oauth->getEnvironment(),
            ], 302);
        } else {
            StaffAuditLogger::log('provider_oauth_start', null, $request, [
                'flow' => $flow,
                'env' => $oauth->getEnvironment(),
            ]);
        }

        $authorizeUrl = $oauth->buildAuthorizeUrl($state, $redirectUri);

        return redirect()->away($authorizeUrl)
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function callback(
        Request $request,
        ProviderIdOAuthService $oauth,
        HosxpStaffVerifier $hosxpVerifier
    ) {
        $pending = $request->session()->pull(self::STATE_SESSION_KEY);
        $flow = is_array($pending)
            ? $this->normalizeFlow((string) ($pending['flow'] ?? 'staff'))
            : 'staff';
        $next = is_array($pending)
            ? EnsureStaffAuthenticated::sanitizeNextPath((string) ($pending['next'] ?? ''))
            : '';

        if (!$oauth->isConfigured()) {
            return $this->redirectFlowError(
                $flow,
                $next,
                'ระบบ Provider ID ยังไม่พร้อมใช้งาน กรุณาแจ้งผู้ดูแลระบบ IT'
            );
        }

        // 1. Validate single-use CSPRNG state + TTL + IP prefix & UA binding (anti OAuth CSRF / Login CSRF)
        $incomingState = trim((string) $request->query('state', ''));
        if (!$this->isValidStatePayload($pending, $incomingState, $request, $oauth->getStateTtlSeconds())) {
            $this->auditFailure($flow, null, $request, 'provider_id_state_invalid', ['reason' => 'state_mismatch_or_expired'], 401);

            return $this->redirectFlowError(
                $flow,
                $next,
                'คำขอยืนยันตัวตน Provider ID หมดอายุหรือไม่ถูกต้อง กรุณากดเข้าสู่ระบบใหม่อีกครั้ง'
            );
        }

        // 2. Handle Provider ID cancellation / error parameter
        $providerError = trim((string) $request->query('error', ''));
        if ($providerError !== '') {
            $this->auditFailure($flow, null, $request, 'provider_id_denied', ['reason' => substr($providerError, 0, 64)], 401);

            return $this->redirectFlowError(
                $flow,
                $next,
                'ยกเลิกหรือยืนยันตัวตนผ่าน Provider ID ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'
            );
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '' || strlen($code) > 2048) {
            $this->auditFailure($flow, null, $request, 'provider_id_missing_code', ['reason' => 'missing_code'], 400);

            return $this->redirectFlowError(
                $flow,
                $next,
                'ไม่ได้รับรหัสยืนยัน (Authorization Code) จาก Provider ID กรุณาลองใหม่'
            );
        }

        $redirectUri = (string) ($pending['redirect_uri'] ?? $oauth->resolveRedirectUri(route('provider-id.callback')));

        // 3. Backend-to-Backend Token Exchange (POST /v1/oauth2/token)
        $tokenRes = $oauth->exchangeAuthorizationCode($code, $redirectUri);
        if (!($tokenRes['ok'] ?? false) || empty($tokenRes['access_token'])) {
            $this->auditFailure($flow, null, $request, 'provider_id_token_fail', [
                'reason' => (string) ($tokenRes['error'] ?? 'token_error'),
                'upstream_status' => (int) ($tokenRes['http_status'] ?? 0),
            ], 502);

            return $this->redirectFlowError(
                $flow,
                $next,
                'ไม่สามารถยืนยันโทเค็นกับระบบ Provider ID ได้ กรุณาลองใหม่อีกครั้ง'
            );
        }

        $accessToken = (string) $tokenRes['access_token'];

        // 4. Optional Token Introspect check (POST /v1/oauth2/introspect)
        if ($oauth->shouldVerifyIntrospect()) {
            $intro = $oauth->introspectToken($accessToken);
            if (!($intro['ok'] ?? false) || !($intro['active'] ?? false)) {
                $accessToken = '';
                $this->auditFailure($flow, null, $request, 'provider_id_introspect_fail', [
                    'reason' => (string) ($intro['error'] ?? 'inactive_token'),
                ], 401);

                return $this->redirectFlowError(
                    $flow,
                    $next,
                    'โทเค็นของ Provider ID ไม่สามารถใช้งานได้ กรุณาเข้าสู่ระบบใหม่อีกครั้ง'
                );
            }
        }

        // 5. Fetch Verified Profile (GET /api/v1/services/profile)
        $profileRes = $oauth->fetchProfile($accessToken);
        // Immediately drop access_token from memory; never persist Provider ID tokens in MIS DB or session
        $accessToken = '';

        if (!($profileRes['ok'] ?? false) || !is_array($profileRes['profile'] ?? null)) {
            $this->auditFailure($flow, null, $request, 'provider_id_profile_fail', [
                'reason' => (string) ($profileRes['error'] ?? 'profile_error'),
                'upstream_status' => (int) ($profileRes['http_status'] ?? 0),
            ], 502);

            return $this->redirectFlowError(
                $flow,
                $next,
                'ไม่สามารถดึงข้อมูลบุคลากรจาก Provider ID ได้ กรุณาตรวจสอบว่าบัญชีเปิดใช้งาน Provider ID แล้ว'
            );
        }

        $profile = $profileRes['profile'];
        $ialLevel = (float) ($profile['ial_level'] ?? 0.0);
        $minIal = $oauth->getMinIal();
        if ($minIal > 0.0 && $ialLevel < $minIal) {
            $this->auditFailure($flow, null, $request, 'provider_id_ial_too_low', [
                'ial_level' => $ialLevel,
                'min_ial' => $minIal,
            ], 403);

            return $this->redirectFlowError(
                $flow,
                $next,
                sprintf('ระดับการพิสูจน์ตัวตน (IAL %.1f) ต่ำกว่าเกณฑ์ที่โรงพยาบาลกำหนด (%.1f)', $ialLevel, $minIal)
            );
        }

        // 6. Enforce Hospital Organization Policy (Maewong Hospital hcode = 11220)
        $allowedHcodes = $oauth->getAllowedHcodes();
        $matchedOrg = ProviderIdOAuthService::matchAllowedOrganization(
            is_array($profile['organizations'] ?? null) ? $profile['organizations'] : [],
            $allowedHcodes
        );
        if ($matchedOrg === null) {
            $this->auditFailure($flow, null, $request, 'provider_id_org_denied', [
                'ial_level' => $ialLevel,
                'org_count' => count(is_array($profile['organizations'] ?? null) ? $profile['organizations'] : []),
            ], 403);

            return $this->redirectFlowError(
                $flow,
                $next,
                'บัญชี Provider ID นี้ไม่ได้สังกัดโรงพยาบาลแม่วงก์ (รหัสหน่วยบริการ 11220) จึงไม่สามารถเข้าใช้งานระบบได้'
            );
        }

        // 7. Live Read-Only HOSxP Active Staff Verification
        $cid = $profile['full_cid'] ?? ($tokenRes['cid'] ?? null);
        $hashCid = $profile['hash_cid'] ?? null;
        $hosxpInfo = [
            'active' => true,
            'display_name' => null,
            'source' => 'provider_id',
            'doctor_code' => null,
        ];

        if ($oauth->requiresHosxpActive()) {
            $hosxpInfo = $hosxpVerifier->isActiveStaffByProviderIdentity(
                is_string($cid) ? $cid : null,
                is_string($hashCid) ? $hashCid : null
            );

            if (!($hosxpInfo['active'] ?? false)) {
                $this->auditFailure($flow, null, $request, 'provider_id_hosxp_inactive_blocked', [
                    'reason' => (string) ($hosxpInfo['reason'] ?? 'not_found_or_inactive'),
                    'ial_level' => $ialLevel,
                ], 403);

                return $this->redirectFlowError(
                    $flow,
                    $next,
                    'ยืนยัน Provider ID สำเร็จ แต่ไม่พบชื่อเจ้าหน้าที่ที่เปิดใช้งาน (Active) ในฐานข้อมูล HOSxP ของโรงพยาบาลแม่วงก์ กรุณาติดต่อฝ่าย IT'
                );
            }
        }

        $displayName = ProviderIdOAuthService::extractDisplayName($profile, $tokenRes);
        if ($displayName === 'Provider ID Staff' && !empty($hosxpInfo['display_name'])) {
            $displayName = (string) $hosxpInfo['display_name'];
        }

        $matchedHcode = trim((string) ($matchedOrg['code9'] ?? ''))
            ?: trim((string) ($matchedOrg['hcode'] ?? ''))
            ?: ($allowedHcodes[0] ?? '11220');
        $position = trim((string) ($matchedOrg['position'] ?? ($matchedOrg['position_type'] ?? '')));

        $identity = [
            'account_id' => (string) ($profile['account_id'] ?? ''),
            'provider_id' => (string) ($profile['provider_id'] ?? ''),
            'cid' => is_string($cid) ? $cid : null,
            'hash_cid' => is_string($hashCid) ? $hashCid : null,
            'ial_level' => $ialLevel,
            'display_name' => $displayName,
            'hcode' => substr($matchedHcode, 0, 20),
            'position' => substr($position, 0, 120),
            'hosxp_source' => (string) ($hosxpInfo['source'] ?? 'provider_id'),
            'doctor_code' => $hosxpInfo['doctor_code'] ?? null,
        ];

        // 8. Complete Flow-Specific Session Establishment
        if ($flow === 'appointments') {
            return $this->completeAppointmentsFlow($request, $identity);
        }

        if ($flow === 'workspace') {
            return $this->completeWorkspaceFlow($request, $identity);
        }

        return $this->completeStaffFlow($request, $identity, $next);
    }

    /**
     * @param array<string, mixed> $identity
     */
    private function completeAppointmentsFlow(Request $request, array $identity)
    {
        $account = $this->upsertStaffAccount($identity, $request);
        if (!$account->is_active || $account->isLockedOut()) {
            AppointmentAuditLogger::log('appt_login_locked', (int) $account->getKey(), $request, [
                'auth_method' => 'provider_id',
                'reason' => !$account->is_active ? 'account_disabled' : 'account_locked',
            ], 423);

            return $this->redirectFlowError(
                'appointments',
                '',
                'บัญชีเจ้าหน้าที่นี้ถูกปิดใช้งานหรือระงับชั่วคราว กรุณาติดต่อผู้ดูแลระบบ IT'
            );
        }

        $sessionToken = bin2hex(random_bytes(32));
        $windowToken = bin2hex(random_bytes(32));
        $absTtl = max(60, (int) config('appointments.absolute_ttl_seconds', 900));
        $now = time();

        $account->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'appt_session_token_hash' => hash('sha256', $sessionToken),
            'appt_session_expires_at' => now()->addSeconds($absTtl),
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $request->session()->regenerate();
        $request->session()->put([
            'appt_staff_id' => (int) $account->getKey(),
            'appt_auth_method' => 'provider_id',
            'appt_auth_at' => $now,
            'appt_last_activity_at' => $now,
            'appt_session_token' => $sessionToken,
            'appt_window_token' => $windowToken,
            'appt_ip_prefix' => AppointmentAuditLogger::ipPrefix($request->ip()),
            'appt_ua_hash' => AppointmentAuditLogger::uaHash($request->userAgent()),
            'appt_password_hash' => hash('sha256', (string) $account->password),
        ]);

        AppointmentAuditLogger::log('appt_login_ok', (int) $account->getKey(), $request, [
            'auth_method' => 'provider_id',
            'hcode' => $identity['hcode'],
            'ial_level' => $identity['ial_level'],
        ], 200, substr($sessionToken, -8));

        return redirect()->route('appointments.index')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /**
     * @param array<string, mixed> $identity
     */
    private function completeStaffFlow(Request $request, array $identity, string $next)
    {
        $account = $this->upsertStaffAccount($identity, $request);
        if (!$account->is_active) {
            StaffAuditLogger::log('provider_id_login_blocked', (int) $account->getKey(), $request, [
                'reason' => 'account_disabled',
            ]);

            return $this->redirectFlowError(
                'staff',
                $next,
                'บัญชีเจ้าหน้าที่นี้ถูกปิดใช้งานในระบบ MIS กรุณาติดต่อฝ่าย IT'
            );
        }

        $request->session()->regenerate();
        Auth::guard('staff')->login($account, false);
        $request->session()->put('staff_password_hash', hash('sha256', (string) $account->password));
        $request->session()->put('staff_auth_method', 'provider_id');

        StaffAuditLogger::log('provider_id_login_ok', (int) $account->getKey(), $request, [
            'hcode' => $identity['hcode'],
            'ial_level' => $identity['ial_level'],
        ]);

        $target = $next !== '' ? $next : '/queue-flow';

        return redirect()->to($target)
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /**
     * Least-privilege Workspace authentication: only maps to pre-authorized WorkspaceUser rows.
     *
     * @param array<string, mixed> $identity
     */
    private function completeWorkspaceFlow(Request $request, array $identity)
    {
        $wsUser = $this->findWorkspaceUser($identity);
        if (!$wsUser) {
            StaffAuditLogger::log('provider_id_workspace_unmapped', null, $request, [
                'hcode' => $identity['hcode'],
                'ial_level' => $identity['ial_level'],
            ]);

            return $this->redirectFlowError(
                'workspace',
                '',
                'ยืนยันตัวตน Provider ID สำเร็จ แต่บัญชีนี้ยังไม่ได้รับสิทธิ์เข้าใช้งานพื้นที่ทำงาน (Workspace) กรุณาติดต่อผู้ดูแลระบบ IT เพื่อผูกเลขบัตรกับบัญชีผู้ใช้งาน'
            );
        }

        $this->linkWorkspaceProviderColumns($wsUser, $identity);

        $request->session()->regenerate();
        Auth::guard('workspace')->login($wsUser, false);
        $request->session()->put('workspace_password_hash', hash('sha256', (string) $wsUser->getAuthPassword()));
        $request->session()->put('workspace_auth_method', 'provider_id');

        StaffAuditLogger::log('provider_id_workspace_login_ok', null, $request, [
            'workspace_user_id' => (int) $wsUser->getKey(),
            'hcode' => $identity['hcode'],
            'ial_level' => $identity['ial_level'],
        ]);

        return redirect()->route('workspace.index')
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /**
     * Find or auto-provision StaffAccount linked to verified Provider ID + Maewong HOSxP staff.
     *
     * @param array<string, mixed> $identity
     */
    private function upsertStaffAccount(array $identity, Request $request): StaffAccount
    {
        $providerAccountId = trim((string) ($identity['account_id'] ?? ''));
        $cid = is_string($identity['cid'] ?? null) ? $identity['cid'] : null;
        $hashCid = is_string($identity['hash_cid'] ?? null) ? $identity['hash_cid'] : null;

        $cidHash = $cid !== null ? StaffAccount::hashCid($cid) : null;
        $providerCidHash = $hashCid !== null ? ProviderIdOAuthService::hashProviderCidSha256($hashCid) : null;

        $hasProviderCols = $this->hasStaffProviderColumns();
        $account = null;

        if ($hasProviderCols && $providerAccountId !== '') {
            $account = StaffAccount::query()->where('provider_account_id', $providerAccountId)->first();
        }
        if (!$account && $cidHash !== null) {
            $account = StaffAccount::query()->where('cid_hash', $cidHash)->first();
        }
        if (!$account && $hasProviderCols && $providerCidHash !== null) {
            $account = StaffAccount::query()->where('provider_cid_hash', $providerCidHash)->first();
        }

        if (!$account) {
            $effectiveCidHash = $cidHash
                ?? hash_hmac('sha256', 'mis_provider_synthetic_cid_v1|' . $providerAccountId, (string) config('app.key', ''));
            $effectiveLast4 = $cid !== null ? substr($cid, -4) : '0000';
            $rounds = max(10, min(14, (int) config('appointments.bcrypt_rounds', 12)));

            $account = new StaffAccount();
            $account->forceFill([
                'cid_hash' => $effectiveCidHash,
                'cid_last4' => $effectiveLast4,
                'display_name' => (string) $identity['display_name'],
                'hosxp_source' => (string) ($identity['hosxp_source'] ?? 'provider_id'),
                'doctor_code' => $identity['doctor_code'] ?? null,
                // Unguessable random bcrypt-12 placeholder (never usable for local password login)
                'password' => Hash::make(bin2hex(random_bytes(32)), ['rounds' => $rounds]),
                'is_active' => true,
            ]);
        } else {
            $updates = [
                'display_name' => (string) $identity['display_name'],
                'hosxp_source' => (string) ($identity['hosxp_source'] ?? $account->hosxp_source),
            ];
            if (!empty($identity['doctor_code'])) {
                $updates['doctor_code'] = (string) $identity['doctor_code'];
            }
            if ($cid !== null) {
                $updates['cid_last4'] = substr($cid, -4);
            }
            $account->forceFill($updates);
        }

        $account->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        if ($hasProviderCols) {
            $account->forceFill([
                'provider_account_id' => $providerAccountId !== '' ? $providerAccountId : $account->provider_account_id,
                'provider_id' => ($identity['provider_id'] ?? '') !== '' ? (string) $identity['provider_id'] : $account->provider_id,
                'provider_cid_hash' => $providerCidHash ?? $account->provider_cid_hash,
                'provider_hcode' => (string) ($identity['hcode'] ?? ''),
                'provider_position' => (string) ($identity['position'] ?? ''),
                'provider_ial' => (float) ($identity['ial_level'] ?? 0.0),
                'auth_source' => 'provider_id',
                'provider_linked_at' => $account->provider_linked_at ?? now(),
            ]);
        }

        $account->save();

        return $account;
    }

    /**
     * @param array<string, mixed> $identity
     */
    private function findWorkspaceUser(array $identity): ?WorkspaceUser
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        if (!$schema->hasTable('users')) {
            return null;
        }

        $providerAccountId = trim((string) ($identity['account_id'] ?? ''));
        $cid = is_string($identity['cid'] ?? null) ? $identity['cid'] : null;
        $hashCid = is_string($identity['hash_cid'] ?? null) ? $identity['hash_cid'] : null;
        $providerCidHash = $hashCid !== null ? ProviderIdOAuthService::hashProviderCidSha256($hashCid) : null;

        if ($providerAccountId !== '' && $schema->hasColumn('users', 'provider_account_id')) {
            $user = WorkspaceUser::query()->where('provider_account_id', $providerAccountId)->first();
            if ($user) {
                return $user;
            }
        }

        if ($providerCidHash !== null && $schema->hasColumn('users', 'provider_cid_hash')) {
            $user = WorkspaceUser::query()->where('provider_cid_hash', $providerCidHash)->first();
            if ($user) {
                return $user;
            }
        }

        if ($cid !== null && $schema->hasColumn('users', 'cid')) {
            $candidates = WorkspaceUser::query()->whereNotNull('cid')->get();
            foreach ($candidates as $cand) {
                $candCid = HosxpStaffVerifier::normalizeCid((string) ($cand->cid ?? ''));
                if ($candCid !== null && hash_equals($cid, $candCid)) {
                    return $cand;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $identity
     */
    private function linkWorkspaceProviderColumns(WorkspaceUser $user, array $identity): void
    {
        $schema = Schema::connection(WorkspaceDatabase::name());
        $updates = [];

        $providerAccountId = trim((string) ($identity['account_id'] ?? ''));
        if ($providerAccountId !== '' && $schema->hasColumn('users', 'provider_account_id')) {
            $updates['provider_account_id'] = $providerAccountId;
        }

        $hashCid = is_string($identity['hash_cid'] ?? null) ? $identity['hash_cid'] : null;
        $providerCidHash = $hashCid !== null ? ProviderIdOAuthService::hashProviderCidSha256($hashCid) : null;
        if ($providerCidHash !== null && $schema->hasColumn('users', 'provider_cid_hash')) {
            $updates['provider_cid_hash'] = $providerCidHash;
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
        }
    }

    private function hasStaffProviderColumns(): bool
    {
        try {
            $schema = Schema::connection(WorkspaceDatabase::name());

            return $schema->hasColumn('mis_staff_accounts', 'provider_account_id')
                && $schema->hasColumn('mis_staff_accounts', 'provider_cid_hash');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param mixed $pending
     */
    private function isValidStatePayload($pending, string $incomingState, Request $request, int $ttlSeconds): bool
    {
        if (!is_array($pending) || $incomingState === '') {
            return false;
        }

        $expectedState = (string) ($pending['state'] ?? '');
        $createdAt = (int) ($pending['created_at'] ?? 0);
        $ipPrefix = (string) ($pending['ip_prefix'] ?? '');
        $uaHash = (string) ($pending['ua_hash'] ?? '');

        if ($expectedState === '' || !hash_equals($expectedState, $incomingState)) {
            return false;
        }

        $age = time() - $createdAt;
        if ($createdAt <= 0 || $age < 0 || $age > $ttlSeconds) {
            return false;
        }

        if (
            $ipPrefix === ''
            || $uaHash === ''
            || !hash_equals($ipPrefix, AppointmentAuditLogger::ipPrefix($request->ip()))
            || !hash_equals($uaHash, AppointmentAuditLogger::uaHash($request->userAgent()))
        ) {
            return false;
        }

        return true;
    }

    private function normalizeFlow(string $raw): string
    {
        $clean = strtolower(trim($raw));

        return in_array($clean, self::ALLOWED_FLOWS, true) ? $clean : 'staff';
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function auditFailure(
        string $flow,
        ?int $staffId,
        Request $request,
        string $action,
        array $meta,
        int $httpStatus
    ): void {
        if ($flow === 'appointments') {
            AppointmentAuditLogger::log('appt_' . $action, $staffId, $request, $meta, $httpStatus);
        } else {
            StaffAuditLogger::log($action, $staffId, $request, array_merge(['flow' => $flow], $meta));
        }
    }

    private function redirectFlowError(string $flow, string $next, string $message)
    {
        if ($flow === 'appointments') {
            return redirect()->route('appointments.login')
                ->with('appt_auth_error', $message)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        if ($flow === 'workspace') {
            return redirect()->route('login')
                ->withErrors(['provider_id' => $message])
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }

        $params = $next !== '' ? ['next' => $next] : [];

        return redirect()->route('staff.login', $params)
            ->with('staff_auth_error', $message)
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
