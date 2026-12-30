<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAppointmentAuthenticated;
use App\Models\StaffAccount;
use App\Services\AppointmentAuditLogger;
use App\Services\HosxpStaffVerifier;
use App\Services\ProviderIdOAuthService;
use App\Services\StaffCaptchaService;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/**
 * Isolated High-Security Authentication Controller for the Appointment Availability Dashboard.
 * Enforces fresh login, Vector SVG CAPTCHA, live HOSxP active verification,
 * progressive per-account lockout, upgraded password policy, mandatory RFC 6238 TOTP 2FA,
 * single-active-session token binding, and zero-input-flashing anti-enumeration.
 */
class AppointmentAuthController extends Controller
{
    private const DUMMY_BCRYPT_HASH = '$2y$12$Z0eXFamKnONLE8Fj75FT/eUes9Z7VP7saQgJ1kaDt5eZGetfkTb22';

    private const GENERIC_LOGIN_ERROR = 'ข้อมูลยืนยันตัวตนไม่ถูกต้อง บัญชีถูกระงับชั่วคราว หรือยังไม่ได้ลงทะเบียนเจ้าหน้าที่ กรุณาตรวจสอบอีกครั้ง';

    private const ENROLL_SESSION_KEYS = [
        'appt_enroll_staff_id',
        'appt_enroll_expires_at',
        'appt_enroll_cid_tail',
        'appt_enroll_ip_prefix',
        'appt_enroll_ua_hash',
        'appt_enroll_totp_secret',
        'appt_enroll_recovery_codes',
    ];

    public function showLogin(Request $request, ProviderIdOAuthService $oauth)
    {
        $this->revokeCurrentAppointmentSession($request);
        EnsureAppointmentAuthenticated::clearAppointmentSession($request);
        $request->session()->forget(self::ENROLL_SESSION_KEYS);

        return response()->view('appointments.login', [
            'cspNonce' => (string) $request->attributes->get('csp_nonce', ''),
            'captchaUrl' => route('appointments.captcha', ['t' => bin2hex(random_bytes(4))]),
            'errorMsg' => $request->session()->get('appt_auth_error'),
            'noticeMsg' => $request->session()->get('appt_auth_notice'),
            'providerIdEnabled' => $oauth->isEnabled(),
            'providerIdConfigured' => $oauth->isConfigured(),
            'providerIdEnv' => $oauth->getEnvironment(),
            'providerIdRedirectUrl' => route('provider-id.redirect', ['flow' => 'appointments']),
            'fallbackLocalEnabled' => $oauth->isFallbackLocalEnabled(),
        ]);
    }

    public function captcha(Request $request, StaffCaptchaService $captcha)
    {
        $ttl = max(30, (int) config('appointments.captcha_ttl_seconds', 120));
        $svg = $captcha->generateVectorSvg($request->session(), 'appt_captcha', $ttl);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function login(
        Request $request,
        StaffCaptchaService $captcha,
        HosxpStaffVerifier $verifier,
        TotpService $totp,
        ProviderIdOAuthService $oauth
    ) {
        if (!$oauth->isFallbackLocalEnabled()) {
            AppointmentAuditLogger::log('appt_local_login_blocked', null, $request, [
                'reason' => 'provider_id_only',
            ], 403);

            return $this->redirectLoginError('ระบบเปิดใช้งานเฉพาะการยืนยันตัวตนผ่าน Provider ID เท่านั้น กรุณากดปุ่มเข้าสู่ระบบด้วย Provider ID');
        }

        $captchaInput = (string) $request->input('captcha', '');
        if (!$captcha->verifyAndConsumeFor($request->session(), $captchaInput, 'appt_captcha')) {
            AppointmentAuditLogger::log('appt_login_fail', null, $request, [
                'reason' => 'bad_captcha',
            ], 401);

            return $this->redirectLoginError('รหัสยืนยัน CAPTCHA ไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่');
        }

        $cid = HosxpStaffVerifier::normalizeCid((string) $request->input('cid', ''));
        $password = (string) $request->input('password', '');
        $totpCode = trim((string) $request->input('totp_code', ''));

        if ($cid === null || !HosxpStaffVerifier::isValidThaiCid($cid) || $password === '') {
            Hash::check($password, self::DUMMY_BCRYPT_HASH);
            AppointmentAuditLogger::log('appt_login_fail', null, $request, [
                'reason' => 'invalid_input',
            ], 401);

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        $cidHash = StaffAccount::hashCid($cid);
        $account = StaffAccount::query()->where('cid_hash', $cidHash)->first();

        if (!$account) {
            Hash::check($password, self::DUMMY_BCRYPT_HASH);
            AppointmentAuditLogger::log('appt_login_fail', null, $request, [
                'reason' => 'not_found',
            ], 401);

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        if ($account->isLockedOut()) {
            Hash::check($password, self::DUMMY_BCRYPT_HASH);
            AppointmentAuditLogger::log('appt_login_locked', (int) $account->getKey(), $request, [
                'reason' => 'account_locked',
            ], 423);

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        $passwordValid = $account->is_active && Hash::check($password, (string) $account->password);
        if (!$passwordValid) {
            $this->recordFailedAttempt($account, $request, 'bad_password');

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        // Re-verify active status live against HOSxP XE v4 (Read-Only)
        $liveStatus = $verifier->isActiveStaffByCid($cid);
        if (!($liveStatus['active'] ?? false)) {
            AppointmentAuditLogger::log('appt_hosxp_inactive_blocked', (int) $account->getKey(), $request, [
                'reason' => (string) ($liveStatus['reason'] ?? 'inactive'),
            ], 403);

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        // Require one-time security enrollment if password policy < 2 or TOTP not yet enabled
        if (!$account->hasUpgradedPasswordPolicy() || !$account->hasTotpEnabled()) {
            $account->forceFill([
                'failed_login_count' => 0,
                'locked_until' => null,
            ])->save();

            $request->session()->regenerate();
            EnsureAppointmentAuthenticated::clearAppointmentSession($request);

            $enrollTtl = max(60, (int) config('appointments.enroll_ttl_seconds', 300));
            $request->session()->put([
                'appt_enroll_staff_id' => (int) $account->getKey(),
                'appt_enroll_expires_at' => time() + $enrollTtl,
                'appt_enroll_cid_tail' => (string) $account->cid_last4,
                'appt_enroll_ip_prefix' => AppointmentAuditLogger::ipPrefix($request->ip()),
                'appt_enroll_ua_hash' => AppointmentAuditLogger::uaHash($request->userAgent()),
            ]);

            AppointmentAuditLogger::log('appt_enroll_started', (int) $account->getKey(), $request, [
                'needs_password_upgrade' => !$account->hasUpgradedPasswordPolicy(),
                'needs_totp_setup' => !$account->hasTotpEnabled(),
            ], 200);

            return redirect()->route('appointments.enroll');
        }

        // Verify 6-digit TOTP or single-use recovery code
        if ($totpCode === '') {
            $this->recordFailedAttempt($account, $request, 'missing_totp');

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        $totpValid = false;
        $usedRecovery = false;
        $extraUpdates = [];

        $compactCode = preg_replace('/\s+/', '', $totpCode);
        if (is_string($compactCode) && preg_match('/^\d{6}$/', $compactCode)) {
            try {
                $secret = Crypt::decryptString((string) $account->totp_secret_encrypted);
            } catch (\Throwable $e) {
                AppointmentAuditLogger::log('appt_login_fail', (int) $account->getKey(), $request, [
                    'reason' => 'totp_decrypt_error',
                ], 500);

                return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
            }

            $lastStep = $account->totp_last_step !== null ? (int) $account->totp_last_step : null;
            $verified = $totp->verifyCode($secret, $compactCode, $lastStep, 1);
            if ($verified['valid'] && $verified['step'] !== null) {
                $totpValid = true;
                $extraUpdates['totp_last_step'] = (int) $verified['step'];
            }
        } else {
            $storedHashes = json_decode((string) ($account->totp_recovery_codes ?? '[]'), true);
            if (is_array($storedHashes) && $storedHashes !== []) {
                $consumed = $totp->consumeRecoveryCode($storedHashes, $totpCode);
                if ($consumed['valid']) {
                    $totpValid = true;
                    $usedRecovery = true;
                    $extraUpdates['totp_recovery_codes'] = json_encode(array_values($consumed['remaining']));
                }
            }
        }

        if (!$totpValid) {
            $this->recordFailedAttempt($account, $request, 'bad_totp');

            return $this->redirectLoginError(self::GENERIC_LOGIN_ERROR);
        }

        $this->establishAppointmentSession($request, $account, $extraUpdates, $usedRecovery);

        return redirect()->route('appointments.index');
    }

    public function showEnroll(Request $request, TotpService $totp, ProviderIdOAuthService $oauth)
    {
        if (!$oauth->isFallbackLocalEnabled()) {
            return redirect()->route('appointments.login')
                ->with('appt_auth_notice', 'ระบบเปลี่ยนมาใช้การยืนยันตัวตนผ่าน Provider ID แล้ว ไม่ต้องตั้งรหัสผ่านหรือ 2FA แยก');
        }

        $session = $request->session();

        // One-time display of recovery codes immediately after successful enrollment
        if ($session->has('appt_enroll_recovery_codes') && (int) $session->get('appt_staff_id', 0) > 0) {
            $recoveryCodes = $session->pull('appt_enroll_recovery_codes', []);
            $account = StaffAccount::query()->find((int) $session->get('appt_staff_id', 0));
            if ($account && is_array($recoveryCodes) && $recoveryCodes !== []) {
                return response()->view('appointments.enroll', [
                    'cspNonce' => (string) $request->attributes->get('csp_nonce', ''),
                    'displayName' => (string) $account->display_name,
                    'maskedCid' => $account->maskedCid(),
                    'needsPasswordUpgrade' => false,
                    'needsTotpSetup' => false,
                    'qrDataUri' => null,
                    'manualSecret' => null,
                    'recoveryCodes' => $recoveryCodes,
                    'errorMsg' => null,
                    'noticeMsg' => 'ตั้งค่าความปลอดภัยเรียบร้อยแล้ว กรุณาบันทึกรหัสกู้คืน 8 ชุดด้านล่างไว้ในที่ปลอดภัย (แสดงเพียงครั้งเดียว)',
                ]);
            }
        }

        $account = $this->resolvePendingEnrollmentAccount($request);
        if (!$account) {
            $session->forget(self::ENROLL_SESSION_KEYS);

            return redirect()->route('appointments.login')
                ->with('appt_auth_notice', 'หมดเวลาตั้งค่าความปลอดภัย (5 นาที) กรุณาเข้าสู่ระบบใหม่อีกครั้ง');
        }

        $needsPasswordUpgrade = !$account->hasUpgradedPasswordPolicy();
        $needsTotpSetup = !$account->hasTotpEnabled();

        if (!$needsPasswordUpgrade && !$needsTotpSetup) {
            $session->forget(self::ENROLL_SESSION_KEYS);

            return redirect()->route('appointments.login');
        }

        $qrDataUri = null;
        $manualSecret = null;

        if ($needsTotpSetup) {
            $pendingSecret = (string) $session->get('appt_enroll_totp_secret', '');
            if ($pendingSecret === '') {
                $pendingSecret = $totp->generateSecret(20);
                $session->put('appt_enroll_totp_secret', $pendingSecret);
            }

            $issuer = (string) config('appointments.issuer', 'Maewong Hospital MIS');
            $label = 'Staff-' . (string) $account->cid_last4;
            $otpAuthUri = $totp->buildOtpAuthUri($issuer, $label, $pendingSecret);
            $qrSvg = $totp->renderQrSvg($otpAuthUri, 5, 4);

            $qrDataUri = 'data:image/svg+xml;base64,' . base64_encode($qrSvg);
            $manualSecret = $pendingSecret;
        }

        return response()->view('appointments.enroll', [
            'cspNonce' => (string) $request->attributes->get('csp_nonce', ''),
            'displayName' => (string) $account->display_name,
            'maskedCid' => $account->maskedCid(),
            'needsPasswordUpgrade' => $needsPasswordUpgrade,
            'needsTotpSetup' => $needsTotpSetup,
            'qrDataUri' => $qrDataUri,
            'manualSecret' => $manualSecret,
            'recoveryCodes' => [],
            'errorMsg' => $session->get('appt_auth_error'),
            'noticeMsg' => $session->get('appt_auth_notice'),
        ]);
    }

    public function completeEnroll(Request $request, TotpService $totp, ProviderIdOAuthService $oauth)
    {
        if (!$oauth->isFallbackLocalEnabled()) {
            return redirect()->route('appointments.login')
                ->with('appt_auth_notice', 'ระบบเปลี่ยนมาใช้การยืนยันตัวตนผ่าน Provider ID แล้ว');
        }

        $session = $request->session();
        $account = $this->resolvePendingEnrollmentAccount($request);
        if (!$account) {
            $session->forget(self::ENROLL_SESSION_KEYS);

            return redirect()->route('appointments.login')
                ->with('appt_auth_notice', 'หมดเวลาตั้งค่าความปลอดภัย (5 นาที) กรุณาเข้าสู่ระบบใหม่อีกครั้ง');
        }

        $needsPasswordUpgrade = !$account->hasUpgradedPasswordPolicy();
        $needsTotpSetup = !$account->hasTotpEnabled();
        $updates = [];

        if ($needsPasswordUpgrade) {
            $newPassword = (string) $request->input('new_password', '');
            $confirmPassword = (string) $request->input('new_password_confirmation', '');

            if (!HosxpStaffVerifier::isHighSecurityPassword($newPassword)) {
                return $this->redirectEnrollError('รหัสผ่านใหม่ต้องมีอย่างน้อย 10 ตัวอักษร ประกอบด้วยตัวพิมพ์ใหญ่ (A-Z) ตัวพิมพ์เล็ก (a-z) และตัวเลข (0-9)');
            }

            if (!hash_equals($newPassword, $confirmPassword)) {
                return $this->redirectEnrollError('รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน');
            }

            if (Hash::check($newPassword, (string) $account->password)) {
                return $this->redirectEnrollError('กรุณาตั้งรหัสผ่านใหม่ที่ไม่ซ้ำกับรหัสผ่านเดิม');
            }

            $rounds = max(10, min(14, (int) config('appointments.bcrypt_rounds', 12)));
            $updates['password'] = Hash::make($newPassword, ['rounds' => $rounds]);
            $updates['password_policy_version'] = 2;
        }

        $plainRecoveryCodes = [];
        if ($needsTotpSetup) {
            $pendingSecret = (string) $session->get('appt_enroll_totp_secret', '');
            $totpCode = trim((string) $request->input('totp_code', ''));
            if ($pendingSecret === '' || $totpCode === '') {
                return $this->redirectEnrollError('กรุณากรอกรหัสยืนยัน 6 หลักจากแอป Authenticator');
            }

            $verified = $totp->verifyCode($pendingSecret, $totpCode, null, 1);
            if (!$verified['valid'] || $verified['step'] === null) {
                AppointmentAuditLogger::log('appt_enroll_fail', (int) $account->getKey(), $request, [
                    'reason' => 'bad_totp_confirm',
                ], 422);

                return $this->redirectEnrollError('รหัสยืนยัน 6 หลักจากแอป Authenticator ไม่ถูกต้อง กรุณาตรวจสอบเวลาเครื่องและลองใหม่');
            }

            $generated = $totp->generateRecoveryCodes(8);
            $plainRecoveryCodes = $generated['plain'];
            $updates['totp_secret_encrypted'] = Crypt::encryptString($pendingSecret);
            $updates['totp_enabled_at'] = now();
            $updates['totp_last_step'] = (int) $verified['step'];
            $updates['totp_recovery_codes'] = json_encode($generated['hashes']);
        }

        $session->forget(self::ENROLL_SESSION_KEYS);
        $this->establishAppointmentSession($request, $account, $updates, false);

        AppointmentAuditLogger::log('appt_enroll_ok', (int) $account->getKey(), $request, [
            'upgraded_password' => $needsPasswordUpgrade,
            'enabled_totp' => $needsTotpSetup,
        ], 200, substr((string) $request->session()->get('appt_session_token', ''), -8));

        if ($plainRecoveryCodes !== []) {
            $request->session()->put('appt_enroll_recovery_codes', $plainRecoveryCodes);

            return redirect()->route('appointments.enroll');
        }

        return redirect()->route('appointments.index');
    }

    public function lock(Request $request)
    {
        $session = $request->session();
        $staffId = (int) $session->get('appt_staff_id', 0);
        $sessionToken = (string) $session->get('appt_session_token', '');
        $sessionWinTok = (string) $session->get('appt_window_token', '');
        $reqWinTok = (string) ($request->input('window_token', '') ?: $request->header('X-Appt-Window-Token', ''));

        $tokenMatches = ($reqWinTok === '' || $sessionWinTok === '' || hash_equals($sessionWinTok, $reqWinTok));

        if ($staffId > 0 && $sessionToken !== '' && $tokenMatches) {
            $this->revokeCurrentAppointmentSession($request);
            AppointmentAuditLogger::log('appt_lock', $staffId, $request, [
                'via' => $reqWinTok !== '' ? 'beacon_or_js' : 'form',
            ], 204, substr($sessionToken, -8));
        }

        EnsureAppointmentAuthenticated::clearAppointmentSession($request);
        $session->forget(self::ENROLL_SESSION_KEYS);

        if ($request->expectsJson() || $request->ajax() || $reqWinTok !== '' || $request->boolean('beacon')) {
            return response()->noContent(204);
        }

        return redirect()->route('appointments.login')
            ->with('appt_auth_notice', 'ล็อกหน้าจอตารางนัดหมายเรียบร้อยแล้ว');
    }

    private function recordFailedAttempt(StaffAccount $account, Request $request, string $reason): void
    {
        $fails = ((int) $account->failed_login_count) + 1;
        $lockMinutes = 0;
        if ($fails >= 12) {
            $lockMinutes = 60;
        } elseif ($fails >= 8) {
            $lockMinutes = 15;
        } elseif ($fails >= 5) {
            $lockMinutes = 2;
        }

        $account->forceFill([
            'failed_login_count' => $fails,
            'locked_until' => $lockMinutes > 0 ? now()->addMinutes($lockMinutes) : null,
        ])->save();

        $action = $lockMinutes > 0 ? 'appt_login_locked' : 'appt_login_fail';
        AppointmentAuditLogger::log($action, (int) $account->getKey(), $request, [
            'reason' => $reason,
            'fail_count' => $fails,
            'lock_minutes' => $lockMinutes,
        ], $lockMinutes > 0 ? 423 : 401);
    }

    /**
     * @param array<string, mixed> $extraAccountUpdates
     */
    private function establishAppointmentSession(
        Request $request,
        StaffAccount $account,
        array $extraAccountUpdates,
        bool $usedRecovery
    ): void {
        $sessionToken = bin2hex(random_bytes(32));
        $windowToken = bin2hex(random_bytes(32));
        $absTtl = max(60, (int) config('appointments.absolute_ttl_seconds', 900));
        $now = time();

        $account->forceFill(array_merge($extraAccountUpdates, [
            'failed_login_count' => 0,
            'locked_until' => null,
            'appt_session_token_hash' => hash('sha256', $sessionToken),
            'appt_session_expires_at' => now()->addSeconds($absTtl),
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]))->save();

        $request->session()->regenerate();
        $request->session()->put([
            'appt_staff_id' => (int) $account->getKey(),
            'appt_auth_method' => 'local',
            'appt_auth_at' => $now,
            'appt_last_activity_at' => $now,
            'appt_session_token' => $sessionToken,
            'appt_window_token' => $windowToken,
            'appt_ip_prefix' => AppointmentAuditLogger::ipPrefix($request->ip()),
            'appt_ua_hash' => AppointmentAuditLogger::uaHash($request->userAgent()),
            'appt_password_hash' => hash('sha256', (string) $account->password),
        ]);

        AppointmentAuditLogger::log('appt_login_ok', (int) $account->getKey(), $request, [
            'used_recovery_code' => $usedRecovery,
        ], 200, substr($sessionToken, -8));
    }

    private function resolvePendingEnrollmentAccount(Request $request): ?StaffAccount
    {
        $session = $request->session();
        $staffId = (int) $session->get('appt_enroll_staff_id', 0);
        $expiresAt = (int) $session->get('appt_enroll_expires_at', 0);
        $ipPrefix = (string) $session->get('appt_enroll_ip_prefix', '');
        $uaHash = (string) $session->get('appt_enroll_ua_hash', '');

        if ($staffId <= 0 || $expiresAt < time() || $ipPrefix === '' || $uaHash === '') {
            return null;
        }

        if (
            !hash_equals($ipPrefix, AppointmentAuditLogger::ipPrefix($request->ip()))
            || !hash_equals($uaHash, AppointmentAuditLogger::uaHash($request->userAgent()))
        ) {
            return null;
        }

        $account = StaffAccount::query()->find($staffId);
        if (!$account || !$account->is_active) {
            return null;
        }

        return $account;
    }

    private function revokeCurrentAppointmentSession(Request $request): void
    {
        $session = $request->session();
        $staffId = (int) $session->get('appt_staff_id', 0);
        $sessionToken = (string) $session->get('appt_session_token', '');
        if ($staffId <= 0 || $sessionToken === '') {
            return;
        }

        $account = StaffAccount::query()->find($staffId);
        if (!$account || !is_string($account->appt_session_token_hash) || $account->appt_session_token_hash === '') {
            return;
        }

        if (hash_equals($account->appt_session_token_hash, hash('sha256', $sessionToken))) {
            $account->forceFill([
                'appt_session_token_hash' => null,
                'appt_session_expires_at' => null,
            ])->save();
        }
    }

    private function redirectLoginError(string $message)
    {
        return redirect()->route('appointments.login')
            ->with('appt_auth_error', $message);
    }

    private function redirectEnrollError(string $message)
    {
        return redirect()->route('appointments.enroll')
            ->with('appt_auth_error', $message);
    }
}
