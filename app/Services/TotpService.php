<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Pure PHP RFC 6238 / RFC 4226 TOTP authenticator + offline ISO/IEC 18004 QR Code SVG generator.
 * Zero external libraries or network dependencies (hospital LAN offline-safe).
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const PERIOD_SECONDS = 30;
    private const DIGITS = 6;
    private const BCRYPT_COST = 12;

    /**
     * ISO/IEC 18004 EC Level M parameters for Versions 1..10:
     * [totalDataCw, ecCwPerBlock, g1Blocks, g1DataCw, g2Blocks, g2DataCw]
     *
     * @var array<int, array{0:int,1:int,2:int,3:int,4:int,5:int}>
     */
    private const QR_VERSION_M = [
        1  => [16,  10, 1, 16, 0, 0],
        2  => [28,  16, 1, 28, 0, 0],
        3  => [44,  26, 1, 44, 0, 0],
        4  => [64,  18, 2, 32, 0, 0],
        5  => [86,  24, 2, 43, 0, 0],
        6  => [108, 16, 4, 27, 0, 0],
        7  => [124, 18, 4, 31, 0, 0],
        8  => [154, 22, 2, 38, 2, 39],
        9  => [182, 22, 3, 36, 2, 37],
        10 => [216, 26, 4, 43, 1, 44],
    ];

    /**
     * Alignment pattern center coordinates for Versions 1..10 (ISO/IEC 18004 Annex E).
     *
     * @var array<int, array<int, int>>
     */
    private const QR_ALIGNMENT = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Generate a cryptographically random Base32 uppercase secret (A-Z2-7).
     */
    public function generateSecret(int $bytes = 20): string
    {
        $len = max(10, min(64, $bytes));
        return $this->base32Encode(random_bytes($len));
    }

    /**
     * Build a standard otpauth://totp/... provisioning URI for authenticator apps.
     */
    public function buildOtpAuthUri(string $issuer, string $label, string $secret): string
    {
        $cleanSecret = strtoupper(preg_replace('/[\s\-=]+/', '', $secret) ?? '');
        $encIssuer = rawurlencode($issuer);
        $encLabel = rawurlencode($label);

        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $encIssuer,
            $encLabel,
            rawurlencode($cleanSecret),
            $encIssuer,
            self::DIGITS,
            self::PERIOD_SECONDS
        );
    }

    /**
     * Verify a 6-digit RFC 6238 TOTP code with +/- $window step tolerance and replay protection.
     *
     * @return array{valid: bool, step: ?int}
     */
    public function verifyCode(
        string $secret,
        string $code,
        ?int $lastUsedStep = null,
        int $window = 1,
        ?int $timestamp = null
    ): array {
        $cleanCode = preg_replace('/[\s\-]+/', '', trim($code));
        if (!is_string($cleanCode) || !preg_match('/^\d{6}$/', $cleanCode)) {
            return ['valid' => false, 'step' => null];
        }

        $secretBytes = $this->base32Decode($secret);
        if ($secretBytes === null || $secretBytes === '') {
            return ['valid' => false, 'step' => null];
        }

        $ts = $timestamp ?? time();
        if ($ts < 0) {
            return ['valid' => false, 'step' => null];
        }

        $currentStep = intdiv($ts, self::PERIOD_SECONDS);
        $w = max(0, min(5, $window));

        for ($offset = -$w; $offset <= $w; $offset++) {
            $candidateStep = $currentStep + $offset;
            if ($candidateStep < 0) {
                continue;
            }

            $expected = $this->generateCodeAtStep($secretBytes, $candidateStep);
            if (hash_equals($expected, $cleanCode)) {
                if ($lastUsedStep !== null && $candidateStep <= $lastUsedStep) {
                    return ['valid' => false, 'step' => null];
                }

                return ['valid' => true, 'step' => $candidateStep];
            }
        }

        return ['valid' => false, 'step' => null];
    }

    /**
     * Generate one-time recovery codes (XXXX-XXXX) and their bcrypt (cost 12) hashes.
     *
     * @return array{plain: array<int, string>, hashes: array<int, string>}
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $n = max(1, min(20, $count));
        $alphabet = self::RECOVERY_ALPHABET;
        $maxIdx = strlen($alphabet) - 1;

        $plain = [];
        $hashes = [];

        for ($i = 0; $i < $n; $i++) {
            $raw = '';
            for ($c = 0; $c < 8; $c++) {
                $raw .= $alphabet[random_int(0, $maxIdx)];
            }
            $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $plain[] = $formatted;
            $hashes[] = password_hash($formatted, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST]);
        }

        return [
            'plain' => $plain,
            'hashes' => $hashes,
        ];
    }

    /**
     * Verify and consume a single-use recovery code.
     *
     * @param array<int, string> $hashes
     * @return array{valid: bool, remaining: array<int, string>}
     */
    public function consumeRecoveryCode(array $hashes, string $input): array
    {
        $alnum = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($input)) ?? '');
        if (strlen($alnum) !== 8) {
            return ['valid' => false, 'remaining' => array_values($hashes)];
        }

        $normalized = substr($alnum, 0, 4) . '-' . substr($alnum, 4, 4);
        $matched = false;
        $remaining = [];

        foreach ($hashes as $hash) {
            if (!$matched && is_string($hash) && $hash !== '' && password_verify($normalized, $hash)) {
                $matched = true;
                continue;
            }
            if (is_string($hash) && $hash !== '') {
                $remaining[] = $hash;
            }
        }

        return [
            'valid' => $matched,
            'remaining' => $matched ? $remaining : array_values($hashes),
        ];
    }

    /**
     * Render a scannable ISO/IEC 18004 Byte-mode QR Code (Versions 1..10, EC Level M)
     * as a standalone offline SVG with zero external dependencies or URLs.
     */
    public function renderQrSvg(string $data, int $modulePx = 5, int $margin = 4): string
    {
        $px = max(2, min(20, $modulePx));
        $quiet = max(2, min(10, $margin));

        $matrix = $this->encodeQrMatrix($data);
        $size = count($matrix);
        $totalPx = ($size + ($quiet * 2)) * $px;

        $pathParts = [];
        for ($r = 0; $r < $size; $r++) {
            $c = 0;
            while ($c < $size) {
                if (!$matrix[$r][$c]) {
                    $c++;
                    continue;
                }
                $runStart = $c;
                while ($c < $size && $matrix[$r][$c]) {
                    $c++;
                }
                $runLen = $c - $runStart;
                $x = ($runStart + $quiet) * $px;
                $y = ($r + $quiet) * $px;
                $w = $runLen * $px;
                $pathParts[] = "M{$x} {$y}h{$w}v{$px}h-{$w}z";
            }
        }

        $d = implode('', $pathParts);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $totalPx . '" height="' . $totalPx
            . '" viewBox="0 0 ' . $totalPx . ' ' . $totalPx . '" role="img" aria-label="TOTP QR Code">'
            . '<rect width="' . $totalPx . '" height="' . $totalPx . '" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#0f172a"/>'
            . '</svg>';
    }

    /**
     * Generate 6-digit HOTP/TOTP code for a given time step (RFC 4226 / RFC 6238).
     */
    private function generateCodeAtStep(string $secretBytes, int $step): string
    {
        $hi = ($step >> 32) & 0xFFFFFFFF;
        $lo = $step & 0xFFFFFFFF;
        $counter = pack('N2', $hi, $lo);

        $hash = hash_hmac('sha1', $counter, $secretBytes, true);
        $offset = ord($hash[19]) & 0x0F;

        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $mod = 10 ** self::DIGITS;

        return str_pad((string) ($binary % $mod), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $bytes): string
    {
        $alphabet = self::BASE32_ALPHABET;
        $out = '';
        $buffer = 0;
        $bitsLeft = 0;
        $len = strlen($bytes);

        for ($i = 0; $i < $len; $i++) {
            $buffer = ($buffer << 8) | ord($bytes[$i]);
            $bitsLeft += 8;
            while ($bitsLeft >= 5) {
                $bitsLeft -= 5;
                $out .= $alphabet[($buffer >> $bitsLeft) & 0x1F];
            }
        }

        if ($bitsLeft > 0) {
            $out .= $alphabet[($buffer << (5 - $bitsLeft)) & 0x1F];
        }

        return $out;
    }

    private function base32Decode(string $encoded): ?string
    {
        $clean = strtoupper(preg_replace('/[\s\-=]+/', '', trim($encoded)) ?? '');
        if ($clean === '') {
            return null;
        }

        $out = '';
        $buffer = 0;
        $bitsLeft = 0;
        $len = strlen($clean);

        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                return null;
            }
            $buffer = ($buffer << 5) | $pos;
            $bitsLeft += 5;
            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $out .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $out;
    }

    // -------------------------------------------------------------------------
    // ISO/IEC 18004 Pure PHP QR Code Encoder (Versions 1..10, EC Level M, Byte)
    // -------------------------------------------------------------------------

    /**
     * @return array<int, array<int, bool>>
     */
    private function encodeQrMatrix(string $data): array
    {
        $byteLen = strlen($data);
        $version = $this->selectQrVersion($byteLen);
        $spec = self::QR_VERSION_M[$version];
        [$totalDataCw, $ecCwPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw] = $spec;

        // 1. Build data bit stream (Byte mode: 0100)
        $bits = [];
        $this->appendBits($bits, 0b0100, 4);
        $countBits = $version <= 9 ? 8 : 16;
        $this->appendBits($bits, $byteLen, $countBits);
        for ($i = 0; $i < $byteLen; $i++) {
            $this->appendBits($bits, ord($data[$i]), 8);
        }

        $capBits = $totalDataCw * 8;
        $terminator = min(4, $capBits - count($bits));
        $this->appendBits($bits, 0, $terminator);

        $padZero = (8 - (count($bits) % 8)) % 8;
        $this->appendBits($bits, 0, $padZero);

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $capBits) {
            $this->appendBits($bits, $padBytes[$padIdx], 8);
            $padIdx ^= 1;
        }

        // Convert bit stream to data codewords
        $dataCodewords = [];
        for ($i = 0; $i < $totalDataCw; $i++) {
            $b = 0;
            $base = $i * 8;
            for ($k = 0; $k < 8; $k++) {
                $b = ($b << 1) | $bits[$base + $k];
            }
            $dataCodewords[] = $b;
        }

        // 2. Split into blocks and compute Reed-Solomon EC codewords
        $rsGen = $this->rsGeneratorPoly($ecCwPerBlock);
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;

        for ($b = 0; $b < $g1Blocks; $b++) {
            $block = array_slice($dataCodewords, $offset, $g1DataCw);
            $offset += $g1DataCw;
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->rsRemainder($block, $rsGen);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $block = array_slice($dataCodewords, $offset, $g2DataCw);
            $offset += $g2DataCw;
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->rsRemainder($block, $rsGen);
        }

        // 3. Interleave data codewords, then EC codewords
        $finalCodewords = [];
        $maxDataLen = max($g1DataCw, $g2DataCw);
        $numBlocks = count($dataBlocks);
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                if ($i < count($dataBlocks[$b])) {
                    $finalCodewords[] = $dataBlocks[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $ecCwPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalCodewords[] = $ecBlocks[$b][$i];
            }
        }

        // Convert final codewords into bit array
        $allBits = [];
        foreach ($finalCodewords as $cw) {
            for ($k = 7; $k >= 0; $k--) {
                $allBits[] = ($cw >> $k) & 1;
            }
        }

        // 4. Initialize matrix and place function patterns
        $size = 17 + (4 * $version);
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $this->drawFunctionPatterns($modules, $isFunction, $version, $size);

        // 5. Place data bits in zig-zag order
        $this->drawCodewords($modules, $isFunction, $allBits, $size);

        // 6. Evaluate all 8 masks and pick the lowest-penalty mask
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestModules = $modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $modules;
            $this->applyMask($candidate, $isFunction, $mask, $size);
            $this->drawFormatBits($candidate, $isFunction, $mask, $size);
            $penalty = $this->computePenaltyScore($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestModules = $candidate;
            }
        }

        // Ensure format bits match chosen mask (already drawn on $bestModules)
        if ($bestMask < 0) {
            $this->drawFormatBits($bestModules, $isFunction, 0, $size);
        }

        return $bestModules;
    }

    private function selectQrVersion(int $byteLen): int
    {
        for ($v = 1; $v <= 10; $v++) {
            $totalBits = self::QR_VERSION_M[$v][0] * 8;
            $headerBits = 4 + ($v <= 9 ? 8 : 16);
            if ($headerBits + ($byteLen * 8) <= $totalBits) {
                return $v;
            }
        }

        throw new InvalidArgumentException('QR payload exceeds Version 10 EC-M capacity (213 bytes).');
    }

    /**
     * @param array<int, int> $bits
     */
    private function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    /**
     * Multiply two elements in GF(256) modulo primitive polynomial 0x11D.
     */
    private function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hiBit = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($hiBit) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }

        return $res;
    }

    /**
     * Compute Reed-Solomon generator polynomial coefficients (excluding leading 1).
     *
     * @return array<int, int>
     */
    private function rsGeneratorPoly(int $degree): array
    {
        $poly = array_fill(0, $degree, 0);
        $poly[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $poly[$j] = $this->gfMul($poly[$j], $root);
                if ($j + 1 < $degree) {
                    $poly[$j] ^= $poly[$j + 1];
                }
            }
            $root = $this->gfMul($root, 0x02);
        }

        return $poly;
    }

    /**
     * @param array<int, int> $data
     * @param array<int, int> $generator
     * @return array<int, int>
     */
    private function rsRemainder(array $data, array $generator): array
    {
        $deg = count($generator);
        $rem = array_fill(0, $deg, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $deg; $i++) {
                $rem[$i] ^= $this->gfMul($generator[$i], $factor);
            }
        }

        return $rem;
    }

    /**
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function setFunctionModule(array &$modules, array &$isFunction, int $r, int $c, bool $dark): void
    {
        $modules[$r][$c] = $dark;
        $isFunction[$r][$c] = true;
    }

    /**
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function drawFunctionPatterns(array &$modules, array &$isFunction, int $version, int $size): void
    {
        // Timing patterns (row 6 and col 6)
        for ($i = 0; $i < $size; $i++) {
            $this->setFunctionModule($modules, $isFunction, 6, $i, $i % 2 === 0);
            $this->setFunctionModule($modules, $isFunction, $i, 6, $i % 2 === 0);
        }

        // Three 7x7 finder patterns + 1-module white separators
        $this->drawFinderPattern($modules, $isFunction, 3, 3, $size);
        $this->drawFinderPattern($modules, $isFunction, 3, $size - 4, $size);
        $this->drawFinderPattern($modules, $isFunction, $size - 4, 3, $size);

        // Alignment patterns (5x5)
        $centers = self::QR_ALIGNMENT[$version];
        $numCenters = count($centers);
        for ($i = 0; $i < $numCenters; $i++) {
            for ($j = 0; $j < $numCenters; $j++) {
                $isFinderCorner = ($i === 0 && $j === 0)
                    || ($i === 0 && $j === $numCenters - 1)
                    || ($i === $numCenters - 1 && $j === 0);
                if ($isFinderCorner) {
                    continue;
                }
                $this->drawAlignmentPattern($modules, $isFunction, $centers[$i], $centers[$j]);
            }
        }

        // Reserve format info areas (and fixed dark module)
        $this->drawFormatBits($modules, $isFunction, 0, $size);

        // Version info for versions >= 7
        if ($version >= 7) {
            $this->drawVersionBits($modules, $isFunction, $version, $size);
        }
    }

    /**
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function drawFinderPattern(array &$modules, array &$isFunction, int $cr, int $cc, int $size): void
    {
        for ($dr = -4; $dr <= 4; $dr++) {
            for ($dc = -4; $dc <= 4; $dc++) {
                $r = $cr + $dr;
                $c = $cc + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $dist = max(abs($dr), abs($dc));
                $dark = ($dist !== 2 && $dist !== 4);
                $this->setFunctionModule($modules, $isFunction, $r, $c, $dark);
            }
        }
    }

    /**
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function drawAlignmentPattern(array &$modules, array &$isFunction, int $cr, int $cc): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $dist = max(abs($dr), abs($dc));
                $this->setFunctionModule($modules, $isFunction, $cr + $dr, $cc + $dc, $dist !== 1);
            }
        }
    }

    /**
     * Draw 15-bit BCH(15,5) format information for EC Level M (00) + mask (0..7).
     *
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function drawFormatBits(array &$modules, array &$isFunction, int $mask, int $size): void
    {
        // EC Level M = 0b00
        $data = (0b00 << 3) | ($mask & 0x07);
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // First copy (top-left)
        for ($i = 0; $i <= 5; $i++) {
            $this->setFunctionModule($modules, $isFunction, $i, 8, (($bits >> $i) & 1) === 1);
        }
        $this->setFunctionModule($modules, $isFunction, 7, 8, (($bits >> 6) & 1) === 1);
        $this->setFunctionModule($modules, $isFunction, 8, 8, (($bits >> 7) & 1) === 1);
        $this->setFunctionModule($modules, $isFunction, 8, 7, (($bits >> 8) & 1) === 1);
        for ($i = 9; $i < 15; $i++) {
            $this->setFunctionModule($modules, $isFunction, 8, 14 - $i, (($bits >> $i) & 1) === 1);
        }

        // Second copy (top-right and bottom-left)
        for ($i = 0; $i < 8; $i++) {
            $this->setFunctionModule($modules, $isFunction, 8, $size - 1 - $i, (($bits >> $i) & 1) === 1);
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunctionModule($modules, $isFunction, $size - 15 + $i, 8, (($bits >> $i) & 1) === 1);
        }

        // Always-dark module
        $this->setFunctionModule($modules, $isFunction, $size - 8, 8, true);
    }

    /**
     * Draw 18-bit BCH(18,6) version information for versions 7..10.
     *
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function drawVersionBits(array &$modules, array &$isFunction, int $version, int $size): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $this->setFunctionModule($modules, $isFunction, $a, $b, $dark);
            $this->setFunctionModule($modules, $isFunction, $b, $a, $dark);
        }
    }

    /**
     * Place data & EC bits into non-function modules in ISO zig-zag order.
     *
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     * @param array<int, int> $allBits
     */
    private function drawCodewords(array &$modules, array $isFunction, array $allBits, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($allBits);
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $r = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunction[$r][$c]) {
                        $modules[$r][$c] = ($bitIdx < $totalBits) && ($allBits[$bitIdx] === 1);
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }
    }

    /**
     * @param array<int, array<int, bool>> $modules
     * @param array<int, array<int, bool>> $isFunction
     */
    private function applyMask(array &$modules, array $isFunction, int $mask, int $size): void
    {
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($isFunction[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $modules[$r][$c] = !$modules[$r][$c];
                }
            }
        }
    }

    /**
     * ISO/IEC 18004 Section 7.8.3.1 mask evaluation penalty score.
     *
     * @param array<int, array<int, bool>> $modules
     */
    private function computePenaltyScore(array $modules, int $size): int
    {
        $penalty = 0;

        // Rule 1: Adjacent modules in row/column in same color (5+ => 3 + (len - 5))
        for ($r = 0; $r < $size; $r++) {
            $runColor = $modules[$r][0];
            $runLen = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($modules[$r][$c] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $penalty += 3;
                    } elseif ($runLen > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runColor = $modules[$r][$c];
                    $runLen = 1;
                }
            }
        }
        for ($c = 0; $c < $size; $c++) {
            $runColor = $modules[0][$c];
            $runLen = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($modules[$r][$c] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $penalty += 3;
                    } elseif ($runLen > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runColor = $modules[$r][$c];
                    $runLen = 1;
                }
            }
        }

        // Rule 2: 2x2 blocks of same color (+3 each)
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $col = $modules[$r][$c];
                if ($col === $modules[$r][$c + 1] && $col === $modules[$r + 1][$c] && $col === $modules[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        // Rule 3: Finder-like patterns 1:1:3:1:1 with 4 light modules on either side (+40 each)
        $p1 = [true, false, true, true, true, false, true, false, false, false, false];
        $p2 = [false, false, false, false, true, false, true, true, true, false, true];
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c <= $size - 11; $c++) {
                $m1 = true;
                $m2 = true;
                for ($k = 0; $k < 11; $k++) {
                    $v = $modules[$r][$c + $k];
                    if ($v !== $p1[$k]) {
                        $m1 = false;
                    }
                    if ($v !== $p2[$k]) {
                        $m2 = false;
                    }
                    if (!$m1 && !$m2) {
                        break;
                    }
                }
                if ($m1 || $m2) {
                    $penalty += 40;
                }
            }
        }
        for ($c = 0; $c < $size; $c++) {
            for ($r = 0; $r <= $size - 11; $r++) {
                $m1 = true;
                $m2 = true;
                for ($k = 0; $k < 11; $k++) {
                    $v = $modules[$r + $k][$c];
                    if ($v !== $p1[$k]) {
                        $m1 = false;
                    }
                    if ($v !== $p2[$k]) {
                        $m2 = false;
                    }
                    if (!$m1 && !$m2) {
                        break;
                    }
                }
                if ($m1 || $m2) {
                    $penalty += 40;
                }
            }
        }

        // Rule 4: Balance of dark modules relative to 50% (+10 per 5% step)
        $darkCount = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($modules[$r][$c]) {
                    $darkCount++;
                }
            }
        }
        $total = $size * $size;
        $k = intdiv(abs(($darkCount * 20) - ($total * 10)) + $total - 1, $total) - 1;
        if ($k > 0) {
            $penalty += $k * 10;
        }

        return $penalty;
    }
}
