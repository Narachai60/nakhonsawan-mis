<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Contracts\Session\Session;

/**
 * 100% offline, zero-dependency server-side SVG math CAPTCHA.
 * Works inside isolated hospital LAN without external API keys or GD extension.
 */
class StaffCaptchaService
{
    public const SESSION_HASH_KEY = 'staff_captcha_hash';
    public const SESSION_EXPIRES_KEY = 'staff_captcha_expires';
    public const TTL_SECONDS = 300; // 5 minutes

    /**
     * Generate a new math challenge, store HMAC hash in session, and return SVG markup.
     */
    public function generateSvg(Session $session): string
    {
        $a = random_int(2, 18);
        $b = random_int(1, 9);
        $isAdd = random_int(0, 1) === 1;
        if (!$isAdd && $a <= $b) {
            $a = $b + random_int(2, 9);
        }
        $answer = $isAdd ? ($a + $b) : ($a - $b);
        $op = $isAdd ? '+' : '-';

        $this->storeAnswer($session, (string) $answer);

        return $this->renderSvg("{$a} {$op} {$b} = ?");
    }

    /**
     * Store a known answer (hashed with HMAC) into session.
     */
    public function storeAnswer(Session $session, string $answer): void
    {
        $nonce = bin2hex(random_bytes(8));
        $hash = $nonce . ':' . $this->hashAnswer($answer, $nonce);
        $session->put(self::SESSION_HASH_KEY, $hash);
        $session->put(self::SESSION_EXPIRES_KEY, time() + self::TTL_SECONDS);
    }

    /**
     * Single-use verification (always clears the stored challenge to prevent replay).
     */
    public function verifyAndConsume(Session $session, ?string $input): bool
    {
        $stored = (string) $session->pull(self::SESSION_HASH_KEY, '');
        $expires = (int) $session->pull(self::SESSION_EXPIRES_KEY, 0);

        if ($stored === '' || $expires < time()) {
            return false;
        }
        $parts = explode(':', $stored, 2);
        if (count($parts) !== 2) {
            return false;
        }

        $clean = preg_replace('/\s+/', '', trim((string) $input));
        if ($clean === '' || !preg_match('/^\-?\d{1,3}$/', $clean)) {
            return false;
        }

        $expected = $this->hashAnswer($clean, $parts[0]);

        return hash_equals($parts[1], $expected);
    }

    private function hashAnswer(string $answer, string $nonce): string
    {
        $secret = function_exists('config') ? (string) config('app.key', 'fallback-key') : 'fallback-key';

        return hash_hmac('sha256', "staff_captcha_v1|{$nonce}|{$answer}", $secret);
    }

    /**
     * Generate a hardened pure-vector SVG math CAPTCHA (zero <text> elements)
     * using randomized jittered <path> strokes, storing a scoped HMAC answer in session.
     */
    public function generateVectorSvg(Session $session, string $keyPrefix = 'appt_captcha', int $ttlSeconds = 120): string
    {
        $a = random_int(2, 18);
        $b = random_int(1, 9);
        $isAdd = random_int(0, 1) === 1;
        if (!$isAdd && $a <= $b) {
            $a = $b + random_int(2, 9);
        }
        $answer = $isAdd ? ($a + $b) : ($a - $b);
        $op = $isAdd ? '+' : '-';

        $this->storeAnswerFor($session, (string) $answer, $keyPrefix, $ttlSeconds);

        return $this->renderVectorSvg("{$a} {$op} {$b} = ?");
    }

    /**
     * Store a scoped HMAC-hashed answer in session with custom key prefix and TTL.
     */
    public function storeAnswerFor(
        Session $session,
        string $answer,
        string $keyPrefix = 'appt_captcha',
        int $ttlSeconds = 120
    ): void {
        $prefix = $this->sanitizeKeyPrefix($keyPrefix);
        $ttl = max(30, min(900, $ttlSeconds));
        $nonce = bin2hex(random_bytes(8));
        $hash = $nonce . ':' . $this->hashAnswerFor($answer, $nonce, $prefix);
        $session->put("{$prefix}_hash", $hash);
        $session->put("{$prefix}_expires", time() + $ttl);
    }

    /**
     * Single-use verification for a scoped CAPTCHA challenge (always clears stored challenge).
     */
    public function verifyAndConsumeFor(Session $session, ?string $input, string $keyPrefix = 'appt_captcha'): bool
    {
        $prefix = $this->sanitizeKeyPrefix($keyPrefix);
        $stored = (string) $session->pull("{$prefix}_hash", '');
        $expires = (int) $session->pull("{$prefix}_expires", 0);

        if ($stored === '' || $expires < time()) {
            return false;
        }
        $parts = explode(':', $stored, 2);
        if (count($parts) !== 2) {
            return false;
        }

        $clean = preg_replace('/\s+/', '', trim((string) $input));
        if (!is_string($clean) || $clean === '' || !preg_match('/^\-?\d{1,3}$/', $clean)) {
            return false;
        }

        $expected = $this->hashAnswerFor($clean, $parts[0], $prefix);

        return hash_equals($parts[1], $expected);
    }

    private function sanitizeKeyPrefix(string $keyPrefix): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_]/', '', $keyPrefix);

        return (is_string($clean) && $clean !== '') ? $clean : 'appt_captcha';
    }

    private function hashAnswerFor(string $answer, string $nonce, string $prefix): string
    {
        $secret = function_exists('config') ? (string) config('app.key', 'fallback-key') : 'fallback-key';

        return hash_hmac('sha256', "staff_captcha_v2|{$prefix}|{$nonce}|{$answer}", $secret);
    }

    /**
     * Render digits 0-9 and operators +, -, =, ? strictly as jittered SVG <path> strokes
     * with background noise lines/dots and ZERO <text> elements.
     */
    private function renderVectorSvg(string $expression): string
    {
        $w = 216;
        $h = 62;
        $bgHue = random_int(202, 224);

        $noise = '';
        for ($i = 0; $i < 8; $i++) {
            $x1 = random_int(0, $w);
            $y1 = random_int(0, $h);
            $cx = random_int(20, $w - 20);
            $cy = random_int(6, $h - 6);
            $x2 = random_int(0, $w);
            $y2 = random_int(0, $h);
            $stroke = $i % 2 === 0 ? '#94a3b8' : '#cbd5e1';
            $noise .= "<path d=\"M{$x1} {$y1} Q{$cx} {$cy} {$x2} {$y2}\" fill=\"none\" stroke=\"{$stroke}\" stroke-width=\"1.2\" opacity=\"0.62\"/>";
        }
        for ($d = 0; $d < 26; $d++) {
            $cx = random_int(5, $w - 5);
            $cy = random_int(5, $h - 5);
            $r = random_int(1, 2);
            $noise .= "<circle cx=\"{$cx}\" cy=\"{$cy}\" r=\"{$r}\" fill=\"#64748b\" opacity=\"0.28\"/>";
        }

        // Vector stroke definitions in normalized 16x24 glyph box (array of polylines)
        $glyphs = [
            '0' => [
                [[3, 4], [8, 1], [13, 4], [14, 12], [13, 20], [8, 23], [3, 20], [2, 12], [3, 4]],
                [[4, 18], [12, 6]],
            ],
            '1' => [
                [[4, 6], [9, 1], [9, 23]],
                [[4, 23], [14, 23]],
            ],
            '2' => [
                [[2, 6], [6, 1], [12, 2], [14, 7], [11, 13], [2, 23], [14, 23]],
            ],
            '3' => [
                [[3, 4], [8, 1], [13, 4], [12, 9], [7, 11], [13, 14], [13, 20], [8, 23], [2, 20]],
            ],
            '4' => [
                [[12, 23], [12, 1], [2, 16], [15, 16]],
            ],
            '5' => [
                [[13, 1], [3, 1], [2, 11], [8, 10], [13, 13], [13, 20], [8, 23], [2, 20]],
            ],
            '6' => [
                [[13, 3], [8, 1], [3, 6], [2, 16], [5, 22], [11, 23], [14, 18], [12, 12], [6, 11], [2, 15]],
            ],
            '7' => [
                [[2, 2], [14, 2], [9, 12], [6, 23]],
            ],
            '8' => [
                [[8, 11], [3, 8], [3, 3], [8, 1], [13, 3], [13, 8], [8, 11], [2, 15], [3, 21], [8, 23], [13, 21], [14, 15], [8, 11]],
            ],
            '9' => [
                [[14, 9], [10, 13], [4, 12], [2, 7], [5, 2], [11, 2], [14, 7], [13, 17], [9, 23], [3, 22]],
            ],
            '+' => [
                [[8, 5], [8, 19]],
                [[1, 12], [15, 12]],
            ],
            '-' => [
                [[2, 12], [14, 12]],
            ],
            '=' => [
                [[2, 9], [14, 9]],
                [[2, 16], [14, 16]],
            ],
            '?' => [
                [[3, 6], [6, 2], [11, 2], [14, 6], [12, 11], [8, 14], [8, 17]],
                [[8, 22], [8.5, 22.5]],
            ],
        ];

        $chars = array_values(array_filter(str_split($expression), static fn (string $c): bool => $c !== ' '));
        $count = max(1, count($chars));
        $usableW = $w - 24;
        $slot = $usableW / $count;
        $colors = ['#0f2a5f', '#1e3a8a', '#0f766e', '#1e293b', '#334155'];
        $glyphPaths = '';

        foreach ($chars as $idx => $ch) {
            if (!isset($glyphs[$ch])) {
                continue;
            }
            $originX = 12 + ($idx * $slot) + (($slot - 16) / 2) + (random_int(-20, 20) / 10);
            $originY = 19 + (random_int(-40, 40) / 10);
            $angleRad = deg2rad(random_int(-13, 13));
            $cos = cos($angleRad);
            $sin = sin($angleRad);
            $scaleX = random_int(92, 108) / 100;
            $scaleY = random_int(92, 108) / 100;
            $col = $colors[random_int(0, count($colors) - 1)];
            $sw = number_format(random_int(23, 29) / 10, 1, '.', '');

            foreach ($glyphs[$ch] as $stroke) {
                $segments = [];
                foreach ($stroke as $ptIdx => $pt) {
                    $lx = ($pt[0] - 8.0) * $scaleX;
                    $ly = ($pt[1] - 12.0) * $scaleY;
                    $rx = ($lx * $cos) - ($ly * $sin) + 8.0;
                    $ry = ($lx * $sin) + ($ly * $cos) + 12.0;
                    $px = $originX + $rx + (random_int(-7, 7) / 10);
                    $py = $originY + $ry + (random_int(-7, 7) / 10);
                    $fx = number_format($px, 1, '.', '');
                    $fy = number_format($py, 1, '.', '');
                    $segments[] = ($ptIdx === 0 ? 'M' : 'L') . "{$fx} {$fy}";
                }
                $d = implode(' ', $segments);
                $glyphPaths .= "<path d=\"{$d}\" fill=\"none\" stroke=\"{$col}\" stroke-width=\"{$sw}\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/>";
            }
        }

        // Foreground decoy stroke across glyphs
        $fx1 = random_int(8, 35);
        $fy1 = random_int(14, $h - 14);
        $fcx = random_int(75, $w - 75);
        $fcy = random_int(10, $h - 10);
        $fx2 = random_int($w - 35, $w - 8);
        $fy2 = random_int(14, $h - 14);
        $decoy = "<path d=\"M{$fx1} {$fy1} Q{$fcx} {$fcy} {$fx2} {$fy2}\" fill=\"none\" stroke=\"#64748b\" stroke-width=\"1.1\" opacity=\"0.38\"/>";

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$w}\" height=\"{$h}\" viewBox=\"0 0 {$w} {$h}\" role=\"img\" aria-label=\"CAPTCHA math challenge\">"
            . "<rect width=\"{$w}\" height=\"{$h}\" rx=\"8\" fill=\"hsl({$bgHue}, 36%, 95%)\" stroke=\"#cbd5e1\" stroke-width=\"1\"/>"
            . $noise
            . $glyphPaths
            . $decoy
            . "</svg>";
    }

    private function renderSvg(string $text): string
    {
        $w = 186;
        $h = 54;
        $bgHue = random_int(200, 225);
        $lines = '';
        for ($i = 0; $i < 6; $i++) {
            $x1 = random_int(0, $w);
            $y1 = random_int(0, $h);
            $x2 = random_int(0, $w);
            $y2 = random_int(0, $h);
            $stroke = $i % 2 === 0 ? '#94a3b8' : '#cbd5e1';
            $lines .= "<line x1=\"{$x1}\" y1=\"{$y1}\" x2=\"{$x2}\" y2=\"{$y2}\" stroke=\"{$stroke}\" stroke-width=\"1.2\" opacity=\"0.7\"/>";
        }
        for ($d = 0; $d < 18; $d++) {
            $cx = random_int(6, $w - 6);
            $cy = random_int(6, $h - 6);
            $r = random_int(1, 2);
            $lines .= "<circle cx=\"{$cx}\" cy=\"{$cy}\" r=\"{$r}\" fill=\"#64748b\" opacity=\"0.28\"/>";
        }

        $chars = str_split($text);
        $total = count($chars);
        $step = ($w - 28) / max(1, $total);
        $textEls = '';
        $colors = ['#0f2a5f', '#1e3a8a', '#0f766e', '#1e293b', '#334155'];
        foreach ($chars as $idx => $ch) {
            if ($ch === ' ') {
                continue;
            }
            $x = (int) round(16 + ($idx * $step) + random_int(-2, 2));
            $y = random_int(32, 39);
            $rot = random_int(-14, 14);
            $col = $colors[random_int(0, count($colors) - 1)];
            $safe = htmlspecialchars($ch, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $textEls .= "<text x=\"{$x}\" y=\"{$y}\" font-family=\"Consolas, Arial, sans-serif\" font-size=\"24\" font-weight=\"800\" fill=\"{$col}\" transform=\"rotate({$rot} {$x} {$y})\">{$safe}</text>";
        }

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$w}\" height=\"{$h}\" viewBox=\"0 0 {$w} {$h}\" role=\"img\" aria-label=\"CAPTCHA math challenge\">"
            . "<rect width=\"{$w}\" height=\"{$h}\" rx=\"8\" fill=\"hsl({$bgHue}, 35%, 95%)\" stroke=\"#cbd5e1\" stroke-width=\"1\"/>"
            . $lines
            . $textEls
            . "</svg>";
    }
}
