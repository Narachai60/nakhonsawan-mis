<?php

namespace App\Http\Controllers;

use App\Services\ProviderIdOAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkspaceAuthController extends Controller
{
    public function show(ProviderIdOAuthService $oauth)
    {
        if (Auth::guard('workspace')->check()) return redirect()->route('workspace.index');
        return response()->view('workspace.login', [
            'providerIdEnabled' => $oauth->isEnabled(),
            'providerIdConfigured' => $oauth->isConfigured(),
            'providerIdEnv' => $oauth->getEnvironment(),
            'providerIdRedirectUrl' => route('provider-id.redirect', ['flow' => 'workspace']),
            'fallbackLocalEnabled' => $oauth->isFallbackLocalEnabled(),
        ])->header('Cache-Control', 'no-store');
    }

    public function login(Request $request, ProviderIdOAuthService $oauth)
    {
        if (!$oauth->isFallbackLocalEnabled()) {
            throw ValidationException::withMessages([
                'provider_id' => 'ระบบเปลี่ยนมาใช้การเข้าสู่ระบบด้วย Provider ID แล้ว กรุณากดปุ่มเข้าสู่ระบบด้วย Provider ID',
            ]);
        }
        $data = $request->validate(['identity' => 'required|string|max:254', 'password' => 'required|string|max:1024']);
        $key = 'workspace-login:'.hash('sha256', Str::lower($data['identity']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['identity' => 'เข้าสู่ระบบไม่สำเร็จหลายครั้ง กรุณารอ '.RateLimiter::availableIn($key).' วินาที']);
        }
        $field = filter_var($data['identity'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        if (!Auth::guard('workspace')->attempt([$field => $data['identity'], 'password' => $data['password']], false)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['identity' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง']);
        }
        RateLimiter::clear($key); $request->session()->regenerate();
        $user = Auth::guard('workspace')->user();
        if ($user) {
            $request->session()->put('workspace_password_hash', hash('sha256', (string) $user->getAuthPassword()));
        }
        return redirect()->intended(route('workspace.index'));
    }

    public function logout(Request $request)
    {
        Auth::guard('workspace')->logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function index()
    {
        $user = Auth::guard('workspace')->user();
        $modules = array_filter(config('workspace.modules'), fn ($module, $key) => $user->canUseModule($key), ARRAY_FILTER_USE_BOTH);
        return response()->view('workspace.index', compact('modules'))->header('Cache-Control', 'no-store');
    }
}
