<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * นับเตียง Ward 01 กับ HOME WARD 04 แยกกัน
 *
 * เตียง Ward 01:
 *   เตียงปกติ    01-24, P*, C*
 *   เตียงแทรก   T* (ไม่อยู่ในตัวหารอัตราครองเตียงปกติ)
 *   ไม่นับ       รอรับ / เตียงรอรับ / ว่าง / รหัสนอกเงื่อนไข
 *
 * สำคัญ:
 * - ใช้เลขเตียงจาก bedno และอ้างอิง ward ผ่าน bedno.ward หรือ roomno.ward
 * - ใช้ที่พักปัจจุบันของ AN จาก iptadm ไม่ใช้ยอด an_stat ทั้งโรงพยาบาล
 * - ไม่มีการส่ง HN / AN / CID / ชื่อคนไข้ไป Blade
 * - หากตรวจความสัมพันธ์ Ward ของทะเบียนเตียงไม่ได้ จะไม่แสดงจำนวนเตียงเดา ๆ
 */
final class WardBedDashboardService
{
    private const CONNECTION = 'pgsql';
    private const IPD_WARD = '01';
    private const HOME_WARD = '04';
    private const CACHE_SECONDS = 60;

    public function snapshot(): array
    {
        return Cache::remember(
            'dashboard_ward_bed_01_04_v1',
            now()->addSeconds(self::CACHE_SECONDS),
            fn (): array => $this->build()
        );
    }

    public static function unavailable(string $message): array
    {
        return [
            'available' => false,
            'message' => $message,
            'ipd' => self::emptyWard(self::IPD_WARD, 'หอผู้ป่วยใน'),
            'home' => self::emptyWard(self::HOME_WARD, 'HOME WARD'),
            'excluded_waiting' => 0,
            'unclassified' => 0,
            'source' => 'HOSxP PostgreSQL',
        ];
    }

    private static function emptyWard(string $code, string $title): array
    {
        return [
            'ward_code' => $code,
            'label' => $title,
            'capacity_available' => false,
            'beds' => null,
            'current' => null,
            'standard_current' => null,
            'insert_current' => null,
            'insert_registered' => null,
            'used_regular_beds' => null,
            'free_beds' => null,
            'male' => null,
            'female' => null,
            'admit_today' => null,
            'discharge_today' => null,
            'occupancy' => null,
            'waiting_excluded' => 0,
            'unclassified_excluded' => 0,
        ];
    }

    private function build(): array
    {
        $today = Carbon::now('Asia/Bangkok')->toDateString();
        $inventory = $this->loadBedInventory();
        $patientGroups = $this->loadPatientGroups($today);
        $wardCapacity = $this->loadWardCapacity();

        $standardInventory = [];
        $insertInventory = [];

        foreach ($inventory as $code) {
            $kind = $this->bedKind($code);

            if ($kind === 'standard') {
                $standardInventory[$code] = true;
            } elseif ($kind === 'insert') {
                $insertInventory[$code] = true;
            }
        }

        $ipd = self::emptyWard(self::IPD_WARD, 'หอผู้ป่วยใน');
        $home = self::emptyWard(self::HOME_WARD, 'HOME WARD');

        $ipd['capacity_available'] = true;
        $ipd['beds'] = count($standardInventory);
        $ipd['insert_registered'] = count($insertInventory);

        $home['capacity_available'] = array_key_exists(self::HOME_WARD, $wardCapacity);
        $home['beds'] = $wardCapacity[self::HOME_WARD] ?? null;
        $home['insert_registered'] = 0;

        foreach ([&$ipd, &$home] as &$item) {
            foreach (['current','standard_current','insert_current','used_regular_beds','male','female','admit_today','discharge_today'] as $field) {
                $item[$field] = 0;
            }
        }
        unset($item);

        $occupiedBeds = [];
        $excludedWaiting = 0;
        $unclassified = 0;
        $unregisteredAssigned = 0;

        foreach ($patientGroups as $record) {
            $ward = trim((string) ($record->ward_code ?? ''));
            $code = $this->normalizeBed((string) ($record->bed_code ?? ''));
            $sex = trim((string) ($record->sex_code ?? ''));
            $current = (int) ($record->current_count ?? 0);
            $admitToday = (int) ($record->admit_today ?? 0);
            $dischargeToday = (int) ($record->discharge_today ?? 0);
            $kind = $this->bedKind($code);

            if ($kind === 'waiting') {
                $excludedWaiting += $current;
                if ($ward === self::IPD_WARD) {
                    $ipd['waiting_excluded'] += $current;
                } elseif ($ward === self::HOME_WARD) {
                    $home['waiting_excluded'] += $current;
                }
                continue;
            }

            if ($ward === self::IPD_WARD) {
                if (!in_array($kind, ['standard', 'insert'], true)) {
                    $ipd['unclassified_excluded'] += $current;
                    $unclassified += $current;
                    continue;
                }

                $ipd['current'] += $current;
                $ipd['admit_today'] += $admitToday;
                $ipd['discharge_today'] += $dischargeToday;
                $ipd[$kind === 'standard' ? 'standard_current' : 'insert_current'] += $current;

                if ($kind === 'standard' && $current > 0) {
                    if (isset($standardInventory[$code])) {
                        $occupiedBeds[$code] = true;
                    } else {
                        $unregisteredAssigned++;
                    }
                }
                if ($sex === '1') {
                    $ipd['male'] += $current;
                } elseif ($sex === '2') {
                    $ipd['female'] += $current;
                }
            } elseif ($ward === self::HOME_WARD) {
                // HOME WARD ไม่ใช้เงื่อนไขรหัสเตียงของ Ward 01 แต่ไม่รวมเตียงรอรับ
                $home['current'] += $current;
                $home['admit_today'] += $admitToday;
                $home['discharge_today'] += $dischargeToday;
                if ($sex === '1') {
                    $home['male'] += $current;
                } elseif ($sex === '2') {
                    $home['female'] += $current;
                }
            }
        }

        $ipd['used_regular_beds'] = count($occupiedBeds);
        $ipd['free_beds'] = max(0, (int) $ipd['beds'] - $ipd['used_regular_beds']);
        $ipd['occupancy'] = $ipd['beds'] > 0
            ? round($ipd['used_regular_beds'] * 100 / $ipd['beds'], 1)
            : null;

        $home['standard_current'] = $home['current'];
        $home['free_beds'] = $home['beds'] !== null
            ? max(0, (int) $home['beds'] - (int) $home['current'])
            : null;
        $home['used_regular_beds'] = $home['current'];
        $home['occupancy'] = $home['beds'] !== null && $home['beds'] > 0
            ? round($home['current'] * 100 / $home['beds'], 1)
            : null;

        return [
            'available' => true,
            'message' => null,
            'ipd' => $ipd,
            'home' => $home,
            'excluded_waiting' => $excludedWaiting,
            'unclassified' => $unclassified,
            'unregistered_assigned' => $unregisteredAssigned,
            'source' => 'HOSxP: an_stat + iptadm + bedno + roomno + ward',
            'updated_at' => Carbon::now('Asia/Bangkok')->format('d/m/Y H:i'),
        ];
    }

    /**
     * รายการเตียงตามทะเบียนจริงของ ward 01 เท่านั้น
     */
    private function loadBedInventory(): array
    {
        $bedColumns = $this->columns('bedno');

        if (!in_array('bedno', $bedColumns, true)) {
            throw new RuntimeException('ไม่พบคอลัมน์ bedno.bedno ในฐาน HOSxP');
        }

        $db = DB::connection(self::CONNECTION);

        if (in_array('ward', $bedColumns, true)) {
            $sql = <<<'SQL'
SELECT DISTINCT UPPER(BTRIM(b.bedno::text)) AS bed_code
FROM bedno b
WHERE BTRIM(b.ward::text) = ?
SQL;
        } elseif (in_array('roomno', $bedColumns, true)
            && in_array('roomno', $this->columns('roomno'), true)
            && in_array('ward', $this->columns('roomno'), true)) {
            $sql = <<<'SQL'
SELECT DISTINCT UPPER(BTRIM(b.bedno::text)) AS bed_code
FROM bedno b
INNER JOIN roomno r
    ON BTRIM(r.roomno::text) = BTRIM(b.roomno::text)
WHERE BTRIM(r.ward::text) = ?
SQL;
        } else {
            throw new RuntimeException(
                'ยังไม่พบความสัมพันธ์ Ward ของ bedno: ต้องมี bedno.ward หรือ bedno.roomno -> roomno.ward'
            );
        }

        $rows = $db->select($sql, [self::IPD_WARD]);
        return array_values(array_unique(array_filter(array_map(
            fn ($row): string => $this->normalizeBed((string) ($row->bed_code ?? '')),
            $rows
        ))));
    }

    /**
     * สรุปเฉพาะระดับ aggregate ไม่มี HN หรือ AN กลับไปยังหน้าเว็บ
     */
    private function loadPatientGroups(string $today): array
    {
        $admissionColumns = $this->columns('iptadm');
        $statColumns = $this->columns('an_stat');
        $iptColumns = $this->columns('ipt');

        foreach (['an', 'dchdate', 'regdate', 'sex'] as $required) {
            if (!in_array($required, $statColumns, true)) {
                throw new RuntimeException('ไม่พบคอลัมน์ an_stat.' . $required);
            }
        }

        if (!in_array('an', $admissionColumns, true)
            || !in_array('bedno', $admissionColumns, true)) {
            throw new RuntimeException('ไม่พบ iptadm.an หรือ iptadm.bedno');
        }

        $hasIpt = in_array('an', $iptColumns, true);
        $wardParts = [];

        if (in_array('ward', $admissionColumns, true)) {
            $wardParts[] = "NULLIF(BTRIM(ia.ward::text), '')";
        }
        if ($hasIpt && in_array('ward', $iptColumns, true)) {
            $wardParts[] = "NULLIF(BTRIM(i.ward::text), '')";
        }
        if (in_array('ward', $statColumns, true)) {
            $wardParts[] = "NULLIF(BTRIM(a.ward::text), '')";
        }

        if (count($wardParts) === 0) {
            throw new RuntimeException('ไม่พบคอลัมน์ Ward ใน iptadm / ipt / an_stat');
        }

        $wardExpr = count($wardParts) === 1
            ? $wardParts[0]
            : 'COALESCE(' . implode(', ', $wardParts) . ')';

        $iptJoin = $hasIpt ? 'LEFT JOIN ipt i ON i.an = a.an' : '';

        $sql = <<<SQL
WITH grouped_source AS (
    SELECT
        a.an,
        {$wardExpr} AS ward_code,
        UPPER(BTRIM(COALESCE(ia.bedno::text, ''))) AS bed_code,
        a.sex::text AS sex_code,
        a.regdate::date AS admission_date,
        a.dchdate::date AS discharge_date
    FROM an_stat a
    INNER JOIN iptadm ia ON ia.an = a.an
    {$iptJoin}
    WHERE a.dchdate IS NULL
       OR a.regdate::date = CAST(? AS date)
       OR a.dchdate::date = CAST(? AS date)
),
per_an AS (
    /* ป้องกันกรณีมีแถวซ้ำโดยใช้ค่าเดียวต่อ AN */
    SELECT DISTINCT ON (an)
        an, ward_code, bed_code, sex_code, admission_date, discharge_date
    FROM grouped_source
    ORDER BY an, ward_code, bed_code
)
SELECT
    ward_code,
    bed_code,
    sex_code,
    COUNT(*) FILTER (WHERE discharge_date IS NULL) AS current_count,
    COUNT(*) FILTER (WHERE admission_date = CAST(? AS date)) AS admit_today,
    COUNT(*) FILTER (WHERE discharge_date = CAST(? AS date)) AS discharge_today
FROM per_an
WHERE ward_code IN (?, ?)
GROUP BY ward_code, bed_code, sex_code
SQL;

        return DB::connection(self::CONNECTION)->select(
            $sql,
            [$today, $today, $today, $today, self::IPD_WARD, self::HOME_WARD]
        );
    }

    private function loadWardCapacity(): array
    {
        $wardColumns = $this->columns('ward');
        if (!in_array('ward', $wardColumns, true) || !in_array('bedcount', $wardColumns, true)) {
            return [];
        }

        $rows = DB::connection(self::CONNECTION)->select(
            'SELECT BTRIM(ward::text) AS code, bedcount FROM ward WHERE BTRIM(ward::text) IN (?, ?)',
            [self::IPD_WARD, self::HOME_WARD]
        );

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->code] = max(0, (int) ($row->bedcount ?? 0));
        }

        return $result;
    }

    private function columns(string $table): array
    {
        $rows = DB::connection(self::CONNECTION)->select(
            <<<'SQL'
SELECT LOWER(column_name) AS column_name
FROM information_schema.columns
WHERE table_schema = current_schema()
  AND table_name = ?
SQL,
            [$table]
        );

        return array_map(
            static fn ($row): string => (string) $row->column_name,
            $rows
        );
    }

    private function normalizeBed(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function bedKind(string $bedCode): string
    {
        $code = $this->normalizeBed($bedCode);

        if ($code === '') {
            return 'unknown';
        }

        // ไม่เอาเตียงรอรับโดยเด็ดขาด ไม่ว่าจะมีคำนำหน้าหรือเว้นวรรค
        if (str_contains($code, 'รอรับ') || str_contains($code, 'รอเตียง')) {
            return 'waiting';
        }

        if (preg_match('/^(0?[1-9]|1[0-9]|2[0-4])$/D', $code) === 1) {
            return 'standard';
        }

        if (preg_match('/^[PC]/D', $code) === 1) {
            return 'standard';
        }

        if (preg_match('/^T/D', $code) === 1) {
            return 'insert';
        }

        return 'unknown';
    }
}
