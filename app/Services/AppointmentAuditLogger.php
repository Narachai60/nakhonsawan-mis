<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Tamper-evident, hash-chained audit logger for high-security Appointment module.
 * Writes strictly to local MIS DB (WorkspaceDatabase) with append-only JSONL fallback.
 * Strips forbidden PII keys (hn, cid, password, birth_date, totp, secret) from metadata.
 */
class AppointmentAuditLogger
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /** @var array<int, string> */
    private const FORBIDDEN_META_KEYS = [
        'hn',
        'cid',
        'password',
        'birth_date',
        'totp',
        'secret',
    ];

    /**
     * Mask client IP to network prefix: IPv4 /24, IPv6 /64, or 'unknown'.
     */
    public static function ipPrefix(?string $ip): string
    {
        $raw = trim((string) $ip);
        if ($raw === '') {
            return 'unknown';
        }

        if (filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $parts = explode('.', $raw);
            if (count($parts) === 4) {
                return "{$parts[0]}.{$parts[1]}.{$parts[2]}.0/24";
            }

            return 'unknown';
        }

        if (filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = @inet_pton($raw);
            if (!is_string($packed) || strlen($packed) !== 16) {
                return 'unknown';
            }
            $masked = substr($packed, 0, 8) . str_repeat("\0", 8);
            $prefix = @inet_ntop($masked);

            return is_string($prefix) ? ($prefix . '/64') : 'unknown';
        }

        return 'unknown';
    }

    /**
     * Compute SHA-256 fingerprint of a User-Agent header.
     */
    public static function uaHash(?string $ua): string
    {
        return hash('sha256', (string) $ua);
    }

    /**
     * Deterministically compute HMAC-SHA256 entry hash linking $prevHash and canonical $payload.
     *
     * @param array<string, mixed> $payload
     */
    public static function computeEntryHash(string $prevHash, array $payload): string
    {
        $normalized = self::sortRecursive($payload);
        $canonical = json_encode(
            $normalized,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );

        return hash_hmac('sha256', $prevHash . '|' . ($canonical === false ? '{}' : $canonical), self::hmacKey());
    }

    /**
     * Append a hash-chained audit record into mis_appt_audit_logs (local MIS DB)
     * with fail-soft append-only JSONL fallback to storage/logs/appt-audit.log.
     *
     * @param array<string, mixed> $meta
     */
    public static function log(
        string $action,
        ?int $staffAccountId,
        ?Request $request = null,
        array $meta = [],
        int $httpStatus = 200,
        ?string $sessionTokenTail = null
    ): void {
        $eventUuid = self::generateUuidV4();
        $cleanMeta = self::sanitizeMeta($meta);
        $metaJson = null;
        if ($cleanMeta !== []) {
            $encoded = json_encode($cleanMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $metaJson = is_string($encoded) ? substr($encoded, 0, 2000) : null;
        }

        $routeName = null;
        $httpMethod = null;
        $ipAddress = null;
        $ipPrefix = 'unknown';
        $uaHash = null;

        if ($request !== null) {
            $route = method_exists($request, 'route') ? $request->route() : null;
            if (is_object($route) && method_exists($route, 'getName')) {
                $name = $route->getName();
                $routeName = is_string($name) && $name !== '' ? substr($name, 0, 120) : null;
            }
            if (method_exists($request, 'getMethod')) {
                $httpMethod = substr(strtoupper((string) $request->getMethod()), 0, 10);
            }
            if (method_exists($request, 'ip')) {
                $rawIp = $request->ip();
                $ipAddress = is_string($rawIp) && $rawIp !== '' ? substr($rawIp, 0, 45) : null;
                $ipPrefix = self::ipPrefix($ipAddress);
            }
            if (method_exists($request, 'userAgent')) {
                $uaHash = self::uaHash($request->userAgent());
            }
        }

        $actionClean = substr(trim($action), 0, 64);
        $tailClean = $sessionTokenTail !== null && $sessionTokenTail !== ''
            ? substr($sessionTokenTail, 0, 12)
            : null;
        $createdAt = date('Y-m-d H:i:s');

        $payload = [
            'event_uuid' => $eventUuid,
            'staff_account_id' => $staffAccountId,
            'action' => $actionClean,
            'route_name' => $routeName,
            'http_method' => $httpMethod,
            'http_status' => $httpStatus,
            'ip_address' => $ipAddress,
            'ip_prefix' => $ipPrefix,
            'user_agent_hash' => $uaHash,
            'session_token_tail' => $tailClean,
            'meta_json' => $metaJson,
            'created_at' => $createdAt,
        ];

        try {
            $conn = WorkspaceDatabase::connection();
            $conn->transaction(static function () use ($conn, $payload): void {
                $query = $conn->table('mis_appt_audit_logs')->orderByDesc('id');
                if ($conn->getDriverName() !== 'sqlite') {
                    $query->lockForUpdate();
                }
                $last = $query->value('entry_hash');
                $prevHash = (is_string($last) && strlen($last) === 64) ? $last : self::GENESIS_HASH;
                $entryHash = self::computeEntryHash($prevHash, $payload);

                $conn->table('mis_appt_audit_logs')->insert(array_merge($payload, [
                    'prev_hash' => $prevHash,
                    'entry_hash' => $entryHash,
                ]));
            });
        } catch (\Throwable $e) {
            $fallbackEntryHash = self::computeEntryHash(self::GENESIS_HASH, $payload);
            self::writeFallbackJsonl(array_merge($payload, [
                'prev_hash' => self::GENESIS_HASH,
                'entry_hash' => $fallbackEntryHash,
                'fallback_reason' => get_class($e),
            ]));

            try {
                if (class_exists(Log::class)) {
                    Log::warning('MIS appointment audit DB write failed; written to JSONL fallback', [
                        'action' => $actionClean,
                        'exception' => get_class($e),
                    ]);
                }
            } catch (\Throwable) {
                // Never break caller flow on secondary log failure
            }
        }
    }

    /**
     * Walk the entire mis_appt_audit_logs table in id order and verify the cryptographic hash chain.
     *
     * @return array{ok: bool, checked: int, broken_id: ?int, reason: ?string}
     */
    public static function verifyChain(): array
    {
        try {
            $conn = WorkspaceDatabase::connection();
            $expectedPrev = self::GENESIS_HASH;
            $checked = 0;

            foreach ($conn->table('mis_appt_audit_logs')->orderBy('id', 'asc')->cursor() as $row) {
                $id = (int) $row->id;
                $prevHash = (string) ($row->prev_hash ?? '');
                $entryHash = (string) ($row->entry_hash ?? '');

                if (!hash_equals($expectedPrev, $prevHash)) {
                    return [
                        'ok' => false,
                        'checked' => $checked,
                        'broken_id' => $id,
                        'reason' => 'prev_hash_mismatch',
                    ];
                }

                $payload = [
                    'event_uuid' => (string) ($row->event_uuid ?? ''),
                    'staff_account_id' => $row->staff_account_id !== null ? (int) $row->staff_account_id : null,
                    'action' => (string) ($row->action ?? ''),
                    'route_name' => $row->route_name !== null ? (string) $row->route_name : null,
                    'http_method' => $row->http_method !== null ? (string) $row->http_method : null,
                    'http_status' => (int) ($row->http_status ?? 200),
                    'ip_address' => $row->ip_address !== null ? (string) $row->ip_address : null,
                    'ip_prefix' => $row->ip_prefix !== null ? (string) $row->ip_prefix : null,
                    'user_agent_hash' => $row->user_agent_hash !== null ? (string) $row->user_agent_hash : null,
                    'session_token_tail' => $row->session_token_tail !== null ? (string) $row->session_token_tail : null,
                    'meta_json' => $row->meta_json !== null ? (string) $row->meta_json : null,
                    'created_at' => (string) ($row->created_at ?? ''),
                ];

                $computed = self::computeEntryHash($prevHash, $payload);
                if (!hash_equals($computed, $entryHash)) {
                    return [
                        'ok' => false,
                        'checked' => $checked,
                        'broken_id' => $id,
                        'reason' => 'entry_hash_mismatch',
                    ];
                }

                $expectedPrev = $entryHash;
                $checked++;
            }

            return [
                'ok' => true,
                'checked' => $checked,
                'broken_id' => null,
                'reason' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'checked' => 0,
                'broken_id' => null,
                'reason' => 'verify_error:' . get_class($e),
            ];
        }
    }

    /**
     * Strip forbidden PII / secret keys recursively from metadata arrays.
     *
     * @param array<mixed, mixed> $meta
     * @return array<mixed, mixed>
     */
    public static function sanitizeMeta(array $meta): array
    {
        $clean = [];

        foreach ($meta as $key => $value) {
            if (is_string($key) && self::isForbiddenMetaKey($key)) {
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = self::sanitizeMeta($value);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            } else {
                $clean[$key] = (string) $value;
            }
        }

        return $clean;
    }

    private static function isForbiddenMetaKey(string $key): bool
    {
        $lk = strtolower(trim($key));
        if (in_array($lk, self::FORBIDDEN_META_KEYS, true)) {
            return true;
        }
        if (preg_match('/(^|_)(hn|cid|password|birth_date|totp|secret)($|_)/i', $lk) === 1) {
            return true;
        }
        foreach (['password', 'secret', 'totp', 'birth_date'] as $needle) {
            if (str_contains($lk, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function hmacKey(): string
    {
        if (function_exists('config')) {
            $dedicated = (string) config('appointments.audit_hmac_key', '');
            if ($dedicated !== '') {
                return $dedicated;
            }
            $appKey = (string) config('app.key', '');
            if ($appKey !== '') {
                return hash('sha256', 'mis_appt_audit_hmac_v1|' . $appKey);
            }
        }

        return 'mis_appt_audit_fallback_key_v1';
    }

    /**
     * @param array<mixed, mixed> $data
     * @return array<mixed, mixed>
     */
    private static function sortRecursive(array $data): array
    {
        ksort($data);
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::sortRecursive($v);
            }
        }

        return $data;
    }

    private static function generateUuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function writeFallbackJsonl(array $record): void
    {
        try {
            $path = function_exists('storage_path')
                ? storage_path('logs/appt-audit.log')
                : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'appt-audit.log');

            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }

            $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($line)) {
                @file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
            }
        } catch (\Throwable) {
            // Fail-soft
        }
    }
}
