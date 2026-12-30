<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only, WIN874-safe (pure ASCII SQL) verifier for active HOSxP XE v4 staff.
 * Verified schema on Maewong Hospital PostgreSQL:
 *   - officer: officer_id, officer_name, officer_login_name, officer_doctor_code, officer_active, officer_cid
 *   - doctor:  code, name, active, cid, birth_date
 *   - opduser: loginname, name, doctorcode, account_disable, cid
 * Birthday lookup priority: doctor.birth_date -> patient.birthday -> person.birthdate
 *
 * Raw CID and birthday are NEVER logged or persisted in MIS tables.
 */
class HosxpStaffVerifier
{
    private string $connection;

    public function __construct(?string $connection = null)
    {
        $this->connection = $connection ?? (string) (function_exists('config') ? config('queue_flow.connection', 'pgsql') : 'pgsql');
    }

    /**
     * Keep digits only from a 13-digit Thai national ID.
     */
    public static function normalizeCid(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', trim((string) $raw));
        if (!is_string($digits) || strlen($digits) !== 13) {
            return null;
        }

        return $digits;
    }

    /**
     * Thai national ID mod-11 checksum validation.
     */
    public static function isValidThaiCid(string $digits): bool
    {
        if (!preg_match('/^\d{13}$/', $digits)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += ((int) $digits[$i]) * (13 - $i);
        }
        $check = (11 - ($sum % 11)) % 10;

        return $check === (int) $digits[12];
    }

    /**
     * Parse Thai Buddhist (BE) or Gregorian (AD) birth date into ISO YYYY-MM-DD.
     * Supports: 15/03/2530, 15-03-2530, 15032530, 2530-03-15, 1987-03-15, 15/03/1987, 15031987
     */
    public static function normalizeBirthDate(?string $raw): ?string
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }

        $y = null;
        $m = null;
        $d = null;

        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $s, $mm)) {
            $y = (int) $mm[1];
            $m = (int) $mm[2];
            $d = (int) $mm[3];
        } elseif (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $s, $mm)) {
            $d = (int) $mm[1];
            $m = (int) $mm[2];
            $y = (int) $mm[3];
        } elseif (preg_match('/^(\d{2})(\d{2})(\d{4})$/', $s, $mm)) {
            $d = (int) $mm[1];
            $m = (int) $mm[2];
            $y = (int) $mm[3];
        } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $mm)) {
            $y = (int) $mm[1];
            $m = (int) $mm[2];
            $d = (int) $mm[3];
        } else {
            return null;
        }

        // Convert Thai Buddhist Era (BE) to AD
        if ($y >= 2400 && $y <= 2650) {
            $y -= 543;
        }
        if ($y < 1900 || $y > (int) date('Y') || !checkdate($m, $d, $y)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /**
     * Validate personal password policy (min 8 chars, contains letter + digit).
     */
    public static function isStrongPassword(string $password): bool
    {
        if (strlen($password) < 8 || strlen($password) > 128) {
            return false;
        }

        return (bool) (preg_match('/[A-Za-z]/', $password) && preg_match('/\d/', $password));
    }

    /**
     * High-security password policy for Appointment module (v2):
     * - 10..128 chars
     * - Contains uppercase [A-Z], lowercase [a-z], and digit [0-9]
     * - Rejects any 6+ consecutive digits of CID
     * - Rejects birthDate variants YYYYMMDD, DDMMYYYY, DDMMBBBB, BBBBMMDD
     */
    public static function isHighSecurityPassword(string $password, ?string $cid = null, ?string $birthDateIso = null): bool
    {
        $len = strlen($password);
        if ($len < 10 || $len > 128) {
            return false;
        }

        if (
            !preg_match('/[A-Z]/', $password)
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/[0-9]/', $password)
        ) {
            return false;
        }

        $pwDigitsOnly = preg_replace('/\D+/', '', $password) ?? '';

        if ($cid !== null && trim($cid) !== '') {
            $cidDigits = preg_replace('/\D+/', '', $cid) ?? '';
            $cidLen = strlen($cidDigits);
            if ($cidLen >= 6) {
                for ($i = 0; $i <= $cidLen - 6; $i++) {
                    $chunk = substr($cidDigits, $i, 6);
                    if (str_contains($password, $chunk) || str_contains($pwDigitsOnly, $chunk)) {
                        return false;
                    }
                }
            }
        }

        if ($birthDateIso !== null && trim($birthDateIso) !== '') {
            $iso = self::normalizeBirthDate($birthDateIso);
            if ($iso !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) === 1) {
                $yyyy = $m[1];
                $mm = $m[2];
                $dd = $m[3];
                $bbbb = sprintf('%04d', (int) $yyyy + 543);

                $variants = [
                    $yyyy . $mm . $dd, // YYYYMMDD
                    $dd . $mm . $yyyy, // DDMMYYYY
                    $dd . $mm . $bbbb, // DDMMBBBB
                    $bbbb . $mm . $dd, // BBBBMMDD
                ];

                foreach ($variants as $v) {
                    if (str_contains($password, $v) || str_contains($pwDigitsOnly, $v)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * Live read-only check whether a Provider ID staff member is active in HOSxP.
     * Uses 13-digit CID when available, or falls back to officer.officer_cid_hash256 (SHA-256).
     *
     * @return array{active: bool, reason: ?string, display_name: ?string, source: ?string, doctor_code: ?string}
     */
    public function isActiveStaffByProviderIdentity(?string $cid, ?string $sha256Cid = null): array
    {
        if ($cid !== null && trim($cid) !== '') {
            return $this->isActiveStaffByCid($cid);
        }

        $cleanHash = strtolower(trim((string) $sha256Cid));
        if (!preg_match('/^[a-f0-9]{64}$/', $cleanHash)) {
            return [
                'active' => false,
                'reason' => 'missing_identity',
                'display_name' => null,
                'source' => null,
                'doctor_code' => null,
            ];
        }

        try {
            $db = DB::connection($this->connection);
            if ($this->hasCols('officer', ['officer_cid_hash256', 'officer_active', 'officer_name'])) {
                $row = $db->table('officer')
                    ->whereRaw("LOWER(BTRIM(COALESCE(officer_cid_hash256::text, ''))) = ?", [$cleanHash])
                    ->whereRaw("UPPER(BTRIM(COALESCE(officer_active::text, ''))) = 'Y'")
                    ->select(['officer_name', 'officer_doctor_code'])
                    ->first();

                if ($row) {
                    $docCode = trim((string) ($row->officer_doctor_code ?? ''));

                    return [
                        'active' => true,
                        'reason' => null,
                        'display_name' => trim((string) ($row->officer_name ?? 'Staff')),
                        'source' => 'officer_hash256',
                        'doctor_code' => $docCode !== '' ? $docCode : null,
                    ];
                }
            }

            return [
                'active' => false,
                'reason' => 'not_found_or_inactive',
                'display_name' => null,
                'source' => null,
                'doctor_code' => null,
            ];
        } catch (\Throwable $e) {
            Log::error('HOSxP active staff hash256 check failed', [
                'exception' => get_class($e),
                'line' => $e->getLine(),
            ]);

            return [
                'active' => false,
                'reason' => 'db_error',
                'display_name' => null,
                'source' => null,
                'doctor_code' => null,
            ];
        }
    }

    /**
     * Live read-only check whether a staff member with the given CID is active in HOSxP
     * (officer -> doctor -> opduser).
     *
     * @return array{active: bool, reason: ?string, display_name: ?string, source: ?string, doctor_code: ?string}
     */
    public function isActiveStaffByCid(string $cid): array
    {
        $cleanCid = self::normalizeCid($cid);
        if ($cleanCid === null || !self::isValidThaiCid($cleanCid)) {
            return [
                'active' => false,
                'reason' => 'invalid_cid',
                'display_name' => null,
                'source' => null,
                'doctor_code' => null,
            ];
        }

        try {
            $staff = $this->findActiveStaffByCid($cleanCid);
            if ($staff === null) {
                return [
                    'active' => false,
                    'reason' => 'not_found_or_inactive',
                    'display_name' => null,
                    'source' => null,
                    'doctor_code' => null,
                ];
            }

            return [
                'active' => true,
                'reason' => null,
                'display_name' => $staff['display_name'],
                'source' => $staff['source'],
                'doctor_code' => $staff['doctor_code'],
            ];
        } catch (\Throwable $e) {
            Log::error('HOSxP active staff check failed', [
                'exception' => get_class($e),
                'line' => $e->getLine(),
            ]);

            return [
                'active' => false,
                'reason' => 'db_error',
                'display_name' => null,
                'source' => null,
                'doctor_code' => null,
            ];
        }
    }

    /**
     * Verify active HOSxP staff using normalized 13-digit CID and ISO YYYY-MM-DD birth date.
     *
     * @return array{ok: bool, reason?: string, display_name?: string, source?: string, doctor_code?: ?string}
     */
    public function verifyActiveStaff(string $cid, string $birthDateIso): array
    {
        $cleanCid = self::normalizeCid($cid);
        $cleanDob = self::normalizeBirthDate($birthDateIso);
        if ($cleanCid === null || !self::isValidThaiCid($cleanCid) || $cleanDob === null) {
            return ['ok' => false, 'reason' => 'invalid_input'];
        }

        try {
            $staff = $this->findActiveStaffByCid($cleanCid);
            if ($staff === null) {
                return ['ok' => false, 'reason' => 'not_found_or_inactive'];
            }

            $hosxpBirthDates = $this->findBirthDatesForStaff($cleanCid, $staff['doctor_code']);
            if ($hosxpBirthDates === []) {
                return ['ok' => false, 'reason' => 'birth_date_missing'];
            }

            $matched = false;
            foreach ($hosxpBirthDates as $candidateIso) {
                if (hash_equals($candidateIso, $cleanDob)) {
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                return ['ok' => false, 'reason' => 'mismatch'];
            }

            return [
                'ok' => true,
                'display_name' => $staff['display_name'],
                'source' => $staff['source'],
                'doctor_code' => $staff['doctor_code'],
            ];
        } catch (\Throwable $e) {
            Log::error('HOSxP staff verification failed', [
                'exception' => get_class($e),
                'line' => $e->getLine(),
            ]);

            return ['ok' => false, 'reason' => 'db_error'];
        }
    }

    /**
     * @return array{display_name: string, source: string, doctor_code: ?string}|null
     */
    private function findActiveStaffByCid(string $cid): ?array
    {
        $db = DB::connection($this->connection);

        // 1. Check officer (primary HOSxP XE v4 staff table)
        if ($this->hasCols('officer', ['officer_cid', 'officer_active', 'officer_name'])) {
            $row = $db->table('officer')
                ->whereRaw("REGEXP_REPLACE(COALESCE(officer_cid::text, ''), '[^0-9]', '', 'g') = ?", [$cid])
                ->whereRaw("UPPER(BTRIM(COALESCE(officer_active::text, ''))) = 'Y'")
                ->select(['officer_name', 'officer_doctor_code'])
                ->first();
            if ($row) {
                $docCode = trim((string) ($row->officer_doctor_code ?? ''));

                return [
                    'display_name' => trim((string) ($row->officer_name ?? 'Staff')),
                    'source' => 'officer',
                    'doctor_code' => $docCode !== '' ? $docCode : null,
                ];
            }
        }

        // 2. Check doctor (active='Y')
        if ($this->hasCols('doctor', ['cid', 'active', 'name', 'code'])) {
            $row = $db->table('doctor')
                ->whereRaw("REGEXP_REPLACE(COALESCE(cid::text, ''), '[^0-9]', '', 'g') = ?", [$cid])
                ->whereRaw("UPPER(BTRIM(COALESCE(active::text, ''))) = 'Y'")
                ->select(['code', 'name'])
                ->first();
            if ($row) {
                $docCode = trim((string) ($row->code ?? ''));

                return [
                    'display_name' => trim((string) ($row->name ?? 'Staff')),
                    'source' => 'doctor',
                    'doctor_code' => $docCode !== '' ? $docCode : null,
                ];
            }
        }

        // 3. Check opduser (account_disable <> 'Y')
        if ($this->hasCols('opduser', ['cid', 'name', 'account_disable'])) {
            $row = $db->table('opduser')
                ->whereRaw("REGEXP_REPLACE(COALESCE(cid::text, ''), '[^0-9]', '', 'g') = ?", [$cid])
                ->whereRaw("UPPER(BTRIM(COALESCE(account_disable::text, 'N'))) <> 'Y'")
                ->select(['name', 'doctorcode'])
                ->first();
            if ($row) {
                $docCode = trim((string) ($row->doctorcode ?? ''));

                return [
                    'display_name' => trim((string) ($row->name ?? 'Staff')),
                    'source' => 'opduser',
                    'doctor_code' => $docCode !== '' ? $docCode : null,
                ];
            }
        }

        return null;
    }

    /**
     * Collect normalized YYYY-MM-DD birth dates from doctor -> patient -> person.
     *
     * @return array<int, string>
     */
    private function findBirthDatesForStaff(string $cid, ?string $doctorCode): array
    {
        $db = DB::connection($this->connection);
        $dates = [];

        $pushDate = static function ($raw) use (&$dates): void {
            if ($raw === null) {
                return;
            }
            $s = substr(trim((string) $raw), 0, 10);
            if ($s === '' || $s === '0000-00-00' || $s === '1899-12-30') {
                return;
            }
            $iso = self::normalizeBirthDate($s);
            if ($iso !== null && !in_array($iso, $dates, true)) {
                $dates[] = $iso;
            }
        };

        // 1. doctor.birth_date (by cid or doctor_code)
        if ($this->hasCols('doctor', ['birth_date'])) {
            if ($this->hasCols('doctor', ['cid'])) {
                $rows = $db->table('doctor')
                    ->whereRaw("REGEXP_REPLACE(COALESCE(cid::text, ''), '[^0-9]', '', 'g') = ?", [$cid])
                    ->whereNotNull('birth_date')
                    ->select(['birth_date'])
                    ->limit(3)
                    ->get();
                foreach ($rows as $r) {
                    $pushDate($r->birth_date ?? null);
                }
            }
            if ($doctorCode !== null && $this->hasCols('doctor', ['code'])) {
                $rows = $db->table('doctor')
                    ->where('code', $doctorCode)
                    ->whereNotNull('birth_date')
                    ->select(['birth_date'])
                    ->limit(3)
                    ->get();
                foreach ($rows as $r) {
                    $pushDate($r->birth_date ?? null);
                }
            }
        }

        // 2. patient.birthday (by cid)
        if ($dates === [] && $this->hasCols('patient', ['cid', 'birthday'])) {
            $rows = $db->table('patient')
                ->whereRaw("REGEXP_REPLACE(COALESCE(cid::text, ''), '[^0-9]', '', 'g') = ?", [$cid])
                ->whereNotNull('birthday')
                ->select(['birthday'])
                ->limit(3)
                ->get();
            foreach ($rows as $r) {
                $pushDate($r->birthday ?? null);
            }
        }

        // 3. person.birthdate (by cid)
        if ($dates === [] && $this->hasCols('person', ['cid', 'birthdate'])) {
            $rows = $db->table('person')
                ->whereRaw("REGEXP_REPLACE(COALESCE(cid::text, ''), '[^0-9]', '', 'g') = ?", [$cid])
                ->whereNotNull('birthdate')
                ->select(['birthdate'])
                ->limit(3)
                ->get();
            foreach ($rows as $r) {
                $pushDate($r->birthdate ?? null);
            }
        }

        return $dates;
    }

    /**
     * @param array<int, string> $required
     */
    private function hasCols(string $table, array $required): bool
    {
        try {
            $schema = Schema::connection($this->connection);
            if (!$schema->hasTable($table)) {
                return false;
            }
            $cols = array_map('strtolower', $schema->getColumnListing($table));
            foreach ($required as $c) {
                if (!in_array(strtolower($c), $cols, true)) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
