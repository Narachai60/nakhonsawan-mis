<?php

namespace App\Http\Middleware;

use Closure;

class EnsureWorkspaceModule
{
    public function handle($request, Closure $next, string $module)
    {
        abort_unless($request->user('workspace') && $request->user('workspace')->canUseModule($module), 403, 'บัญชีนี้ยังไม่มีสิทธิ์ในหมวดงานนี้');
        $response = $next($request); $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
