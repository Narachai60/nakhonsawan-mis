<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

class TrustHosts extends Middleware
{
    /**
     * Get the host patterns that should be trusted.
     * Enforced ONLY when TRUSTED_HOSTS is explicitly configured in .env
     * (comma-separated, e.g. TRUSTED_HOSTS=misp-mwg.moph.go.th,mwg.nsn-moph.com)
     * so proxy/NAT domain aliases never accidentally cause 404 lockouts.
     *
     * @return array<int, string|null>
     */
    public function hosts()
    {
        $patterns = [];

        $explicit = trim((string) env('TRUSTED_HOSTS', ''));
        if ($explicit === '') {
            return [];
        }

        foreach (explode(',', $explicit) as $host) {
            $clean = trim($host);
            if ($clean !== '') {
                $patterns[] = '^(.+\.)?' . preg_quote($clean, '/') . '$';
            }
        }

        $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '' && !in_array(strtolower($appHost), ['localhost', '127.0.0.1'], true)) {
            $patterns[] = $this->allSubdomainsOfApplicationUrl();
        }

        return array_values(array_unique($patterns));
    }

    protected function shouldSpecifyTrustedHosts()
    {
        return trim((string) env('TRUSTED_HOSTS', '')) !== '';
    }
}
