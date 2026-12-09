<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CmiSource
{
    public const INDEX_URL = 'https://cmi.moph.go.th/util/default/index';
    public const REPORT_URL = 'https://cmi.moph.go.th/util/default/senddata_show';

    public function fetch(int $fiscalYear): array
    {
        $verify = true;
        $ca = config('cmi.ca_bundle');
        if (is_string($ca) && trim($ca) !== '') {
            if (!is_readable($ca)) throw new RuntimeException('CMI trusted CA bundle unavailable.');
            $verify = $ca;
        }
        $request = Http::withOptions(['cookies' => new CookieJar, 'verify' => $verify, 'allow_redirects' => false])
            ->connectTimeout(8)->timeout(max(5, min(30, (int) config('cmi.timeout_seconds', 18))))
            ->withUserAgent('Maewong-MIS/1.0 (CMI aggregate report reader)');
        $index = $request->get(self::INDEX_URL);
        if ($index->status() !== 200 || strlen($index->body()) > 2 * 1024 * 1024) throw new RuntimeException('CMI source index unavailable.');
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try { $loaded = $doc->loadHTML($index->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $node = $loaded ? (new DOMXPath($doc))->query('//meta[@name="csrf-token"]')->item(0) : null;
        if (!$node || $node->getAttribute('content') === '') throw new RuntimeException('CMI public form unavailable.');
        // A new anonymous public session, following the source site's normal CSRF flow.
        // Neither its cookies nor token are persisted or returned to dashboard visitors.
        $response = $request->asForm()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Referer' => self::INDEX_URL])->post(self::REPORT_URL, [
            '_csrf' => $node->getAttribute('content'), 'year' => $fiscalYear - 543,
            'region' => (string) config('cmi.region', '3'), 'chwcode' => (string) config('cmi.province', '60'),
            'hcode' => (string) config('cmi.hospital_code', '11220'),
        ]);
        if ($response->status() !== 200) throw new RuntimeException('CMI source report unavailable.');
        return app(CmiReportParser::class)->parse($response->body(), $fiscalYear, (string) config('cmi.hospital_code', '11220'));
    }
}
