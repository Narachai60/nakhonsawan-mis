<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VerifyWorkspacePasswordHash
{
    /**
     * Revoke active workspace browser sessions immediately when a user's password
     * hash changes (e.g., via WorkspaceAccessCommand --reset).
     */
    public function handle(Request $request, Closure $next)
    {
        $guard = Auth::guard('workspace');
        $user = $guard->user();

        if ($user) {
            $currentHash = hash('sha256', (string) $user->getAuthPassword());
            $sessionHash = (string) $request->session()->get('workspace_password_hash', '');

            if ($sessionHash === '') {
                $request->session()->put('workspace_password_hash', $currentHash);
            } elseif (!hash_equals($currentHash, $sessionHash)) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->withErrors(['identity' => 'รหัสผ่านมีการเปลี่ยนแปลง กรุณาเข้าสู่ระบบใหม่']);
            }
        }

        return $next($request);
    }
}
