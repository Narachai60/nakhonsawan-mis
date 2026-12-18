<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

class TrustHosts extends Middleware
{
    /**
     * Get the host patterns that should be trusted.
     * Supports explicit TRUSTED_HOSTS env (comma-separated) plus APP_URL host.
     *
     * @return array<int, string|null>
     */
    public function hosts()
    {
        $patterns = [];

        $explicit = trim((string) env('TRUSTED_HOSTS', ''));
        if ($explicit !== '') {
            foreach (explode(',', $explicit) as $host) {
                $clean = trim($host);
                if ($clean !== '') {
                    $patterns[] = '^(.+\.)?' . preg_quote($clean, '/') . '$';
                }
            }
        }

        $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '' && !in_array(strtolower($appHost), ['localhost', '127.0.0.1'], true)) {
            $patterns[] = $this->allSubdomainsOfApplicationUrl();
        }

        return $patterns;
    }

    /**
     * Only enforce host-header filtering when at least one non-localhost host is configured,
     * preventing accidental lockout if APP_URL is still default localhost.
     */
    protected function shouldSpecifyTrustedHosts()
    {
        return !empty(array_filter($this->hosts()));
    }
}
