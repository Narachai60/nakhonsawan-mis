<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Fail-soft PDPA access audit logger (writes to local MIS DB, never HOSxP).
 * Never stores raw CID, password, HN, or raw VN.
 */
class StaffAuditLogger
{
    public static function log(string $action, ?int $staffAccountId, ?Request $request = null, array $meta = []): void
    {
        try {
            $routeName = $request?->route()?->getName();
            $ua = $request ? substr((string) $request->userAgent(), 0, 250) : null;
            $metaJson = $meta !== []
                ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            WorkspaceDatabase::connection()->table('mis_access_audit_logs')->insert([
                'staff_account_id' => $staffAccountId,
                'action' => substr($action, 0, 64),
                'route_name' => $routeName ? substr((string) $routeName, 0, 100) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $ua,
                'meta_json' => $metaJson ? substr($metaJson, 0, 2000) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('MIS staff audit log write failed', [
                'action' => $action,
                'exception' => get_class($e),
            ]);
        }
    }
}
