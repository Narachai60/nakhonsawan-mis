<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\StaffAuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Protects individual-level visit, timeline, and Excel export endpoints.
 * Public aggregate KPI dashboards remain accessible without login.
 */
class EnsureStaffAuthenticated
{
    public function handle(Request $request, Closure $next, string $auditAction = 'view_individual_data')
    {
        $guard = Auth::guard('staff');
        $user = $guard->user();

        if (!$user || !$user->is_active) {
            if ($user) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $this->unauthenticatedResponse($request);
        }

        // Immediately revoke session if password hash changed
        $expectedHash = hash('sha256', (string) $user->getAuthPassword());
        $sessionHash = (string) $request->session()->get('staff_password_hash', '');
        if ($sessionHash === '' || !hash_equals($expectedHash, $sessionHash)) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->unauthenticatedResponse($request, 'เซสชันหมดอายุหรือรหัสผ่านมีการเปลี่ยนแปลง กรุณาเข้าสู่ระบบใหม่');
        }

        // Record PDPA audit trail (zero PII)
        $meta = array_filter([
            'start_date' => $request->query('start_date'),
            'end_date' => $request->query('end_date'),
            'missing_only' => $request->query('missing_only'),
            'missing_field' => $request->query('missing_field'),
        ], static fn ($v) => $v !== null && $v !== '');

        $tokenParam = $request->route('visitToken') ?? $request->route('visitId');
        if (is_string($tokenParam) && strlen($tokenParam) >= 8) {
            $meta['token_tail'] = substr($tokenParam, -8);
        }

        StaffAuditLogger::log($auditAction, (int) $user->getKey(), $request, $meta);

        return $next($request);
    }

    private function unauthenticatedResponse(Request $request, string $message = 'กรุณาเข้าสู่ระบบเจ้าหน้าที่เพื่อดูข้อมูลรายคนหรือส่งออกไฟล์')
    {
        $path = $request->path();
        if (str_contains($path, 'visit-map')) {
            $fallbackNext = '/dashboard';
        } elseif (str_contains($path, 'er/')) {
            $fallbackNext = '/queue-flow?tab=er';
        } elseif (str_contains($path, 'queue-flow')) {
            $fallbackNext = '/queue-flow';
        } else {
            $fallbackNext = self::sanitizeNextPath($request->getRequestUri()) ?: '/queue-flow';
        }

        $backPath = $request->headers->get('referer');
        if ($backPath && str_starts_with($backPath, $request->getSchemeAndHttpHost())) {
            $rel = substr($backPath, strlen($request->getSchemeAndHttpHost()));
            $sanitizedRel = self::sanitizeNextPath($rel);
            if ($sanitizedRel !== '' && !str_starts_with($sanitizedRel, '/staff/')) {
                $fallbackNext = $sanitizedRel;
            }
        }

        $loginUrl = route('staff.login', $fallbackNext !== '' ? ['next' => $fallbackNext] : []);

        $wantsJson = $request->expectsJson()
            || $request->ajax()
            || str_contains((string) $request->header('Accept', ''), 'application/json');

        if ($wantsJson) {
            return response()->json([
                'ok' => false,
                'auth_required' => true,
                'login_url' => $loginUrl,
                'message' => $message,
            ], 401)->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('staff.login', $fallbackNext !== '' ? ['next' => $fallbackNext] : [])
            ->with('staff_auth_notice', $message)
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Allow only safe same-origin relative paths (anti open-redirect).
     */
    public static function sanitizeNextPath(?string $raw): string
    {
        $s = trim((string) $raw);
        if ($s === '' || $s[0] !== '/' || str_starts_with($s, '//') || str_contains($s, '\\')) {
            return '';
        }
        if (preg_match('/[\r\n]/', $s)) {
            return '';
        }

        return substr($s, 0, 250);
    }
}
