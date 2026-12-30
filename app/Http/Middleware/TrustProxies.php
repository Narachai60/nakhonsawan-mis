<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;

    /**
     * Resolve trusted proxy IPs from TRUSTED_PROXIES env (comma-separated, ignores '*' for safety).
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        if ($this->proxies !== null) {
            return $this->proxies;
        }

        $raw = function_exists('env') ? env('TRUSTED_PROXIES') : getenv('TRUSTED_PROXIES');
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        return self::parseTrustedProxies($raw);
    }

    /**
     * Parse comma-separated proxy IPs/CIDRs from config/env, rejecting wildcard '*'.
     *
     * @return array<int, string>|null
     */
    public static function parseTrustedProxies(?string $raw): ?array
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $ips = [];
        foreach (explode(',', $raw) as $entry) {
            $ip = trim($entry);
            if ($ip === '' || $ip === '*' || $ip === '**') {
                continue;
            }
            $base = explode('/', $ip, 2)[0];
            if (filter_var($base, FILTER_VALIDATE_IP) !== false) {
                $ips[] = $ip;
            }
        }

        return $ips !== [] ? array_values(array_unique($ips)) : null;
    }
}
