<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\StaffAccount;
use App\Services\AppointmentAuditLogger;
use Closure;
use Illuminate\Http\Request;

/**
 * Isolated high-security authentication gate for the Appointment Availability Dashboard.
 * Relies exclusively on dedicated appt_* session keys and never trusts general MIS sessions.
 */
class EnsureAppointmentAuthenticated
{
    public const SESSION_KEYS = [
        'appt_staff_id',
        'appt_auth_method',
        'appt_auth_at',
        'appt_last_activity_at',
        'appt_session_token',
        'appt_window_token',
        'appt_ip_prefix',
        'appt_ua_hash',
        'appt_password_hash',
    ];

    public static function clearAppointmentSession(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEYS);
    }

    public function handle(Request $request, Closure $next, string $mode = 'page')
    {
        $isAjax = ($mode === 'ajax')
            || $request->expectsJson()
            || $request->ajax()
            || str_contains((string) $request->header('Accept', ''), 'application/json');

        $session = $request->session();
        $staffId = (int) $session->get('appt_staff_id', 0);
        $authAt = (int) $session->get('appt_auth_at', 0);
        $lastActivityAt = (int) $session->get('appt_last_activity_at', 0);
        $sessionToken = (string) $session->get('appt_session_token', '');
        $windowToken = (string) $session->get('appt_window_token', '');
        $ipPrefix = (string) $session->get('appt_ip_prefix', '');
        $uaHash = (string) $session->get('appt_ua_hash', '');
        $pwHash = (string) $session->get('appt_password_hash', '');

        if (
            $staffId <= 0
            || $authAt <= 0
            || $lastActivityAt <= 0
            || $sessionToken === ''
            || $windowToken === ''
            || $ipPrefix === ''
            || $uaHash === ''
            || $pwHash === ''
        ) {
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'กรุณายืนยันตัวตนเจ้าหน้าที่ผ่าน Provider ID เพื่อเข้าดูตารางนัดหมาย');
        }

        $tokenTail = strlen($sessionToken) >= 8 ? substr($sessionToken, -8) : $sessionToken;
        $now = time();
        $absTtl = max(60, (int) config('appointments.absolute_ttl_seconds', 900));
        $idleTtl = max(30, (int) config('appointments.idle_timeout_seconds', 300));

        // Check 2: Non-sliding Absolute TTL (<= 900s)
        $elapsedAbs = $now - $authAt;
        if ($elapsedAbs < 0 || $elapsedAbs > $absTtl) {
            AppointmentAuditLogger::log('appt_session_expired', $staffId, $request, [
                'reason' => 'absolute_ttl',
            ], 401, $tokenTail);
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'หมดเวลาการใช้งานสูงสุด (15 นาที) กรุณาเข้าสู่ระบบใหม่');
        }

        // Check 3: Idle Timeout (<= 300s)
        $elapsedIdle = $now - $lastActivityAt;
        if ($elapsedIdle < 0 || $elapsedIdle > $idleTtl) {
            AppointmentAuditLogger::log('appt_session_expired', $staffId, $request, [
                'reason' => 'idle_timeout',
            ], 401, $tokenTail);
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'ไม่มีการใช้งานเกิน 5 นาที ระบบล็อกหน้าจออัตโนมัติ กรุณาเข้าสู่ระบบใหม่');
        }

        // Check 6: IP prefix (/24 or /64) + User-Agent hash binding
        $currentIpPrefix = AppointmentAuditLogger::ipPrefix($request->ip());
        $currentUaHash = AppointmentAuditLogger::uaHash($request->userAgent());
        if (!hash_equals($ipPrefix, $currentIpPrefix) || !hash_equals($uaHash, $currentUaHash)) {
            $reason = !hash_equals($ipPrefix, $currentIpPrefix) ? 'ip_prefix_mismatch' : 'ua_mismatch';
            AppointmentAuditLogger::log('appt_session_hijack_suspect', $staffId, $request, [
                'reason' => $reason,
            ], 401, $tokenTail);
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'ตรวจพบการเปลี่ยนแปลงอุปกรณ์หรือเครือข่าย กรุณาเข้าสู่ระบบใหม่');
        }

        // Check 7: AJAX / JSON requests require per-tab X-Appt-Window-Token header
        if ($isAjax) {
            $headerToken = (string) $request->header('X-Appt-Window-Token', '');
            if ($headerToken === '' || !hash_equals($windowToken, $headerToken)) {
                AppointmentAuditLogger::log('appt_session_hijack_suspect', $staffId, $request, [
                    'reason' => 'window_token_mismatch',
                ], 401, $tokenTail);
                self::clearAppointmentSession($request);

                return $this->deny($request, true, 'โทเค็นหน้าต่างไม่ถูกต้องหรือถูกปิดไปแล้ว กรุณาเข้าสู่ระบบใหม่');
            }
        }

        // Check 1: Valid active StaffAccount (Provider ID linked OR legacy TOTP + upgraded password policy)
        $account = StaffAccount::query()->find($staffId);
        $authMethod = (string) $session->get('appt_auth_method', 'local');
        $eligible = false;
        if ($account && $account->is_active) {
            if ($authMethod === 'provider_id') {
                $eligible = $account->hasProviderIdLinked();
            } else {
                $eligible = $account->hasTotpEnabled() && $account->hasUpgradedPasswordPolicy();
            }
        }

        if (!$eligible) {
            AppointmentAuditLogger::log('appt_session_expired', $staffId, $request, [
                'reason' => 'account_ineligible',
                'auth_method' => $authMethod,
            ], 401, $tokenTail);
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'บัญชีเจ้าหน้าที่ไม่พร้อมใช้งานหรือยังไม่ได้ยืนยันตัวตนครบถ้วน กรุณาเข้าสู่ระบบใหม่');
        }

        // Check 4: Single Active Session enforcement via SHA-256 hash in DB
        $storedTokenHash = (string) ($account->appt_session_token_hash ?? '');
        $computedTokenHash = hash('sha256', $sessionToken);
        $dbExpired = $account->appt_session_expires_at !== null && $account->appt_session_expires_at->isPast();
        if ($storedTokenHash === '' || !hash_equals($storedTokenHash, $computedTokenHash) || $dbExpired) {
            AppointmentAuditLogger::log('appt_session_revoked_concurrent', $staffId, $request, [
                'reason' => $dbExpired ? 'db_expired' : 'concurrent_login',
            ], 401, $tokenTail);
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'เซสชันถูกยกเลิกเนื่องจากมีการเข้าสู่ระบบจากอุปกรณ์หรือหน้าต่างอื่น กรุณาเข้าสู่ระบบใหม่');
        }

        // Check 5: Password hash binding
        $expectedPwHash = hash('sha256', (string) $account->password);
        if (!hash_equals($expectedPwHash, $pwHash)) {
            AppointmentAuditLogger::log('appt_session_expired', $staffId, $request, [
                'reason' => 'password_changed',
            ], 401, $tokenTail);
            self::clearAppointmentSession($request);

            return $this->deny($request, $isAjax, 'รหัสผ่านมีการเปลี่ยนแปลง กรุณาเข้าสู่ระบบใหม่');
        }

        // All 7 checks passed: refresh idle clock and compute remaining seconds
        $session->put('appt_last_activity_at', $now);
        $remainingAbs = max(0, $absTtl - $elapsedAbs);
        $remainingIdle = min($idleTtl, $remainingAbs);

        $request->attributes->set('appt_staff', $account);
        $request->attributes->set('appt_remaining_idle', $remainingIdle);
        $request->attributes->set('appt_remaining_absolute', $remainingAbs);
        $request->attributes->set('appt_session_token_tail', $tokenTail);

        $response = $next($request);
        $response->headers->set('X-Appt-Remaining-Idle', (string) $remainingIdle, true);
        $response->headers->set('X-Appt-Remaining-Absolute', (string) $remainingAbs, true);

        return $response;
    }

    private function deny(Request $request, bool $isAjax, string $message)
    {
        $loginUrl = route('appointments.login');

        if ($isAjax) {
            return response()->json([
                'ok' => false,
                'auth_required' => true,
                'login_url' => $loginUrl,
                'message' => $message,
            ], 401);
        }

        return redirect()->route('appointments.login')
            ->with('appt_auth_notice', $message);
    }
}
