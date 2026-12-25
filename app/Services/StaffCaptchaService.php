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
