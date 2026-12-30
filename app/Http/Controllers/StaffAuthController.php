<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureStaffAuthenticated;
use App\Models\StaffAccount;
use App\Services\HosxpStaffVerifier;
use App\Services\ProviderIdOAuthService;
use App\Services\StaffAuditLogger;
use App\Services\StaffCaptchaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class StaffAuthController extends Controller
{
    /**
     * Precomputed bcrypt hash used for constant-time timing equalization when account is missing.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    private const GENERIC_LOGIN_FAIL_MSG = 'เลขบัตรประชาชนหรือรหัสผ่านไม่ถูกต้อง (หากเข้าใช้งานครั้งแรก กรุณาเลือกแท็บ “ตั้งรหัสผ่านครั้งแรก”)';
    public function showLogin(Request $request, StaffCaptchaService $captcha, ProviderIdOAuthService $oauth)
    {
        $next = EnsureStaffAuthenticated::sanitizeNextPath($request->query('next', '/queue-flow'));
        if ($next === '') {
            $next = '/queue-flow';
        }

        if (Auth::guard('staff')->check() && Auth::guard('staff')->user()?->is_active) {
            return redirect()->to($next);
        }

        $fallbackLocal = $oauth->isFallbackLocalEnabled();
        $activeTab = $request->query('mode') === 'setup' ? 'setup' : 'login';
        $svg = $fallbackLocal ? $captcha->generateSvg($request->session()) : '';

        return response()->view('staff.login', [
            'captchaSvg' => $svg,
            'nextUrl' => $next,
            'activeTab' => $activeTab,
            'providerIdEnabled' => $oauth->isEnabled(),
            'providerIdConfigured' => $oauth->isConfigured(),
            'providerIdEnv' => $oauth->getEnvironment(),
            'providerIdRedirectUrl' => route('provider-id.redirect', ['flow' => 'staff', 'next' => $next]),
            'fallbackLocalEnabled' => $fallbackLocal,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function captcha(Request $request, StaffCaptchaService $captcha)
    {
        $svg = $captcha->generateSvg($request->session());

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function status(Request $request)
    {
        $user = Auth::guard('staff')->user();
        if (!$user || !$user->is_active) {
            return response()->json([
                'authenticated' => false,
                'name' => null,
                'masked_cid' => null,
            ])->header('Cache-Control', 'private, no-store');
        }

        return response()->json([
            'authenticated' => true,
            'name' => $user->display_name,
            'masked_cid' => $user->maskedCid(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function login(Request $request, StaffCaptchaService $captcha, ProviderIdOAuthService $oauth)
    {
        $next = EnsureStaffAuthenticated::sanitizeNextPath($request->input('next', '/queue-flow')) ?: '/queue-flow';
        if (!$oauth->isFallbackLocalEnabled()) {
            StaffAuditLogger::log('local_login_blocked', null, $request, ['reason' => 'provider_id_only']);

            return $this->backWithError('login', $next, 'ระบบเปลี่ยนมาใช้การเข้าสู่ระบบด้วย Provider ID แล้ว กรุณากดปุ่มเข้าสู่ระบบด้วย Provider ID');
        }
        $rawCid = (string) $request->input('cid', '');
        $password = (string) $request->input('password', '');
        $captchaInput = (string) $request->input('captcha', '');

        $cid = HosxpStaffVerifier::normalizeCid($rawCid);
        $ipKey = 'staff-login-ip:' . hash('sha256', (string) $request->ip());
        $acctKey = 'staff-login:' . hash('sha256', ($cid ?? 'invalid') . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($ipKey, 15) || RateLimiter::tooManyAttempts($acctKey, 5)) {
            $wait = max(RateLimiter::availableIn($ipKey), RateLimiter::availableIn($acctKey));
            StaffAuditLogger::log('login_rate_limited', null, $request);

            return $this->backWithError('login', $next, "พยายามเข้าสู่ระบบบ่อยเกินไป กรุณารอ {$wait} วินาที");
        }

        if (!$captcha->verifyAndConsume($request->session(), $captchaInput)) {
            RateLimiter::hit($ipKey, 60);

            return $this->backWithError('login', $next, 'รหัสยืนยัน CAPTCHA ไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่');
        }

        if ($cid === null || !HosxpStaffVerifier::isValidThaiCid($cid) || $password === '') {
            RateLimiter::hit($acctKey, 60);
            RateLimiter::hit($ipKey, 60);
            StaffAuditLogger::log('login_fail', null, $request, ['reason' => 'invalid_format']);

            return $this->backWithError('login', $next, 'เลขบัตรประชาชน 13 หลัก หรือรหัสผ่านไม่ถูกต้อง');
        }

        $cidHash = StaffAccount::hashCid($cid);
        $account = StaffAccount::query()->where('cid_hash', $cidHash)->first();

        if (!$account) {
            Hash::check($password, self::DUMMY_PASSWORD_HASH);
            RateLimiter::hit($acctKey, 60);
            RateLimiter::hit($ipKey, 60);
            StaffAuditLogger::log('login_fail', null, $request, ['reason' => 'not_setup']);

            return $this->backWithError('login', $next, self::GENERIC_LOGIN_FAIL_MSG);
        }

        $passwordMatches = Hash::check($password, (string) $account->password);
        if (!$account->is_active || !$passwordMatches) {
            RateLimiter::hit($acctKey, 60);
            RateLimiter::hit($ipKey, 60);
            StaffAuditLogger::log('login_fail', (int) $account->getKey(), $request, ['reason' => 'bad_password']);

            return $this->backWithError('login', $next, self::GENERIC_LOGIN_FAIL_MSG);
        }

        RateLimiter::clear($acctKey);
        $request->session()->regenerate();
        Auth::guard('staff')->login($account, false);
        $request->session()->put('staff_password_hash', hash('sha256', (string) $account->password));

        $account->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        StaffAuditLogger::log('login_ok', (int) $account->getKey(), $request);

        return redirect()->to($next)->header('Cache-Control', 'private, no-store');
    }

    public function setup(Request $request, StaffCaptchaService $captcha, HosxpStaffVerifier $verifier, ProviderIdOAuthService $oauth)
    {
        $next = EnsureStaffAuthenticated::sanitizeNextPath($request->input('next', '/queue-flow')) ?: '/queue-flow';
        if (!$oauth->isFallbackLocalEnabled()) {
            StaffAuditLogger::log('local_setup_blocked', null, $request, ['reason' => 'provider_id_only']);

            return $this->backWithError('login', $next, 'ระบบเปลี่ยนมาใช้การเข้าสู่ระบบด้วย Provider ID แล้ว ไม่ต้องตั้งรหัสผ่านแยก');
        }
        $rawCid = (string) $request->input('cid', '');
        $rawBirthDate = (string) $request->input('birth_date', '');
        $password = (string) $request->input('password', '');
        $passwordConfirm = (string) $request->input('password_confirmation', '');
        $captchaInput = (string) $request->input('captcha', '');

        $cid = HosxpStaffVerifier::normalizeCid($rawCid);
        $ipKey = 'staff-setup-ip:' . hash('sha256', (string) $request->ip());
        $acctKey = 'staff-setup:' . hash('sha256', ($cid ?? 'invalid') . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($ipKey, 10) || RateLimiter::tooManyAttempts($acctKey, 5)) {
            $wait = max(RateLimiter::availableIn($ipKey), RateLimiter::availableIn($acctKey));
            StaffAuditLogger::log('first_setup_rate_limited', null, $request);

            return $this->backWithError('setup', $next, "ยืนยันตัวตนไม่สำเร็จหลายครั้ง กรุณารอ {$wait} วินาที");
        }

        if (!$captcha->verifyAndConsume($request->session(), $captchaInput)) {
            RateLimiter::hit($ipKey, 60);

            return $this->backWithError('setup', $next, 'รหัสยืนยัน CAPTCHA ไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่');
        }

        if ($cid === null || !HosxpStaffVerifier::isValidThaiCid($cid)) {
            RateLimiter::hit($acctKey, 60);
            RateLimiter::hit($ipKey, 60);

            return $this->backWithError('setup', $next, 'กรุณากรอกเลขบัตรประชาชน 13 หลักให้ถูกต้อง');
        }

        $birthIso = HosxpStaffVerifier::normalizeBirthDate($rawBirthDate);
        if ($birthIso === null) {
            RateLimiter::hit($acctKey, 60);

            return $this->backWithError('setup', $next, 'รูปแบบวันเดือนปีเกิดไม่ถูกต้อง (ตัวอย่าง: 15/03/2530 หรือ 1987-03-15)');
        }

        if (!HosxpStaffVerifier::isStrongPassword($password)) {
            return $this->backWithError('setup', $next, 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร และประกอบด้วยทั้งตัวอักษรภาษาอังกฤษและตัวเลข');
        }

        if (!hash_equals($password, $passwordConfirm)) {
            return $this->backWithError('setup', $next, 'รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน');
        }

        $cidHash = StaffAccount::hashCid($cid);
        $existing = StaffAccount::query()->where('cid_hash', $cidHash)->first();
        if ($existing) {
            RateLimiter::hit($acctKey, 60);
            StaffAuditLogger::log('first_setup_fail', (int) $existing->getKey(), $request, ['reason' => 'already_exists']);

            return $this->backWithError(
                'login',
                $next,
                'บัญชีนี้ตั้งรหัสผ่านไว้แล้ว กรุณาเข้าสู่ระบบด้วยรหัสผ่านส่วนตัว (หากลืมรหัสผ่าน กรุณาติดต่อผู้ดูแลระบบ IT)'
            );
        }

        // Verify against HOSxP XE v4 active officer / doctor / opduser (Read-Only)
        $verified = $verifier->verifyActiveStaff($cid, $birthIso);
        if (!$verified['ok']) {
            RateLimiter::hit($acctKey, 60);
            RateLimiter::hit($ipKey, 60);
            $reason = $verified['reason'] ?? 'mismatch';
            StaffAuditLogger::log('first_setup_fail', null, $request, ['reason' => $reason]);

            $msg = match ($reason) {
                'birth_date_missing' => 'ไม่พบข้อมูลวันเดือนปีเกิดของคุณในฐานข้อมูล HOSxP กรุณาติดต่อฝ่าย IT เพื่อตรวจสอบข้อมูลทะเบียนบุคลากร',
                'db_error' => 'ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP เพื่อตรวจสอบได้ชั่วคราว กรุณาลองใหม่อีกครั้ง',
                default => 'ไม่พบบัญชีเจ้าหน้าที่ที่เปิดใช้งาน หรือเลขบัตรประชาชน/วันเดือนปีเกิดไม่ตรงกับข้อมูลใน HOSxP',
            };

            return $this->backWithError('setup', $next, $msg);
        }

        $account = StaffAccount::query()->create([
            'cid_hash' => $cidHash,
            'cid_last4' => substr($cid, -4),
            'display_name' => (string) $verified['display_name'],
            'hosxp_source' => (string) $verified['source'],
            'doctor_code' => $verified['doctor_code'] ?? null,
            'password' => Hash::make($password),
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        RateLimiter::clear($acctKey);
        $request->session()->regenerate();
        Auth::guard('staff')->login($account, false);
        $request->session()->put('staff_password_hash', hash('sha256', (string) $account->password));

        StaffAuditLogger::log('first_setup_ok', (int) $account->getKey(), $request, [
            'source' => $verified['source'],
        ]);

        return redirect()->to($next)
            ->with('staff_auth_notice', 'ยืนยันตัวตนและตั้งรหัสผ่านส่วนตัวเรียบร้อยแล้ว')
            ->header('Cache-Control', 'private, no-store');
    }

    public function logout(Request $request)
    {
        $user = Auth::guard('staff')->user();
        StaffAuditLogger::log('logout', $user ? (int) $user->getKey() : null, $request);

        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $next = EnsureStaffAuthenticated::sanitizeNextPath($request->input('next', '/queue-flow')) ?: '/queue-flow';

        return redirect()->to($next)->header('Cache-Control', 'private, no-store');
    }

    private function backWithError(string $tab, string $next, string $message)
    {
        return redirect()->route('staff.login', ['mode' => $tab, 'next' => $next])
            ->with('staff_auth_error', $message)
            ->header('Cache-Control', 'private, no-store');
    }
}
