<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * Strictly Read-Only, 100% Pure ASCII, Zero-PII HOSxP XE v4 Appointment Capacity Engine.
 * Returns aggregate appointment counts grouped by date, clinic, and department only.
 */
class AppointmentCapacityService
{
    private const THAI_MONTHS = [
        1 => "\u{0E21}\u{0E01}\u{0E23}\u{0E32}\u{0E04}\u{0E21}",
        2 => "\u{0E01}\u{0E38}\u{0E21}\u{0E20}\u{0E32}\u{0E1E}\u{0E31}\u{0E19}\u{0E18}\u{0E4C}",
        3 => "\u{0E21}\u{0E35}\u{0E19}\u{0E32}\u{0E04}\u{0E21}",
        4 => "\u{0E40}\u{0E21}\u{0E29}\u{0E32}\u{0E22}\u{0E19}",
        5 => "\u{0E1E}\u{0E24}\u{0E29}\u{0E20}\u{0E32}\u{0E04}\u{0E21}",
        6 => "\u{0E21}\u{0E34}\u{0E16}\u{0E38}\u{0E19}\u{0E32}\u{0E22}\u{0E19}",
        7 => "\u{0E01}\u{0E23}\u{0E01}\u{0E0E}\u{0E32}\u{0E04}\u{0E21}",
        8 => "\u{0E2A}\u{0E34}\u{0E07}\u{0E2B}\u{0E32}\u{0E04}\u{0E21}",
        9 => "\u{0E01}\u{0E31}\u{0E19}\u{0E22}\u{0E32}\u{0E22}\u{0E19}",
        10 => "\u{0E15}\u{0E38}\u{0E25}\u{0E32}\u{0E04}\u{0E21}",
        11 => "\u{0E1E}\u{0E24}\u{0E28}\u{0E08}\u{0E34}\u{0E01}\u{0E32}\u{0E22}\u{0E19}",
        12 => "\u{0E18}\u{0E31}\u{0E19}\u{0E27}\u{0E32}\u{0E04}\u{0E21}",
    ];

    private const LABEL_UNSPEC_CLINIC = "\u{0E44}\u{0E21}\u{0E48}\u{0E23}\u{0E30}\u{0E1A}\u{0E38}\u{0E04}\u{0E25}\u{0E34}\u{0E19}\u{0E34}\u{0E01}";
    private const LABEL_UNSPEC_DEP = "\u{0E44}\u{0E21}\u{0E48}\u{0E23}\u{0E30}\u{0E1A}\u{0E38}\u{0E41}\u{0E1C}\u{0E19}\u{0E01}";
    private const LABEL_HOLIDAY_DEFAULT = "\u{0E27}\u{0E31}\u{0E19}\u{0E2B}\u{0E22}\u{0E38}\u{0E14}\u{0E23}\u{0E32}\u{0E0A}\u{0E01}\u{0E32}\u{0E23}";
    private const LABEL_QUOTA_YES = "\u{0E2D}\u{0E49}\u{0E32}\u{0E07}\u{0E2D}\u{0E34}\u{0E07}\u{0E42}\u{0E04}\u{0E27}\u{0E15}\u{0E32}\u{0E08}\u{0E23}\u{0E34}\u{0E07}\u{0E08}\u{0E32}\u{0E01}\u{0E10}\u{0E32}\u{0E19}\u{0E02}\u{0E49}\u{0E2D}\u{0E21}\u{0E39}\u{0E25} HOSxP (\u{0E2D}\u{0E48}\u{0E32}\u{0E19}\u{0E2D}\u{0E22}\u{0E48}\u{0E32}\u{0E07}\u{0E40}\u{0E14}\u{0E35}\u{0E22}\u{0E27})";
    private const LABEL_QUOTA_NO = "\u{0E10}\u{0E32}\u{0E19}\u{0E02}\u{0E49}\u{0E2D}\u{0E21}\u{0E39}\u{0E25} HOSxP \u{0E44}\u{0E21}\u{0E48}\u{0E44}\u{0E14}\u{0E49}\u{0E01}\u{0E33}\u{0E2B}\u{0E19}\u{0E14}\u{0E40}\u{0E1E}\u{0E14}\u{0E32}\u{0E19}\u{0E42}\u{0E04}\u{0E27}\u{0E15}\u{0E32}\u{0E19}\u{0E31}\u{0E14}\u{0E2B}\u{0E21}\u{0E32}\u{0E22}\u{0E43}\u{0E19}\u{0E15}\u{0E32}\u{0E23}\u{0E32}\u{0E07}\u{0E04}\u{0E25}\u{0E34}\u{0E19}\u{0E34}\u{0E01} \u{0E41}\u{0E2A}\u{0E14}\u{0E07}\u{0E08}\u{0E33}\u{0E19}\u{0E27}\u{0E19}\u{0E1C}\u{0E39}\u{0E49}\u{0E1B}\u{0E48}\u{0E27}\u{0E22}\u{0E19}\u{0E31}\u{0E14}\u{0E08}\u{0E23}\u{0E34}\u{0E07} (Zero-PII)";
    private const THAI_CANCEL_TOKEN = "\u{0E22}\u{0E01}\u{0E40}\u{0E25}\u{0E34}\u{0E01}";

    private array $config;

    private string $connection;

    private string $timezone;

    private int $lookbackDays;

    private int $lookaheadDays;

    private int $warnPct;

    private int $fullPct;

    private int $schemaCacheTtl;

    private int $dataCacheTtl;

    /**
     * @var array<string, array<int, string>>
     */
    private array $schemaMemory = [];

    public function __construct(?array $config = null)
    {
        if ($config !== null) {
            $this->config = $config;
        } elseif (function_exists('config')) {
            $loaded = config('appointments');
            $this->config = is_array($loaded) ? $loaded : $this->loadDefaultConfig();
        } else {
            $this->config = $this->loadDefaultConfig();
        }

        $this->connection = (string) ($this->config['connection'] ?? 'pgsql');
        $this->timezone = (string) ($this->config['timezone'] ?? 'Asia/Bangkok');
        $this->lookbackDays = max(1, (int) ($this->config['lookback_days'] ?? 31));
        $this->lookaheadDays = max(7, (int) ($this->config['lookahead_days'] ?? 180));
        $this->warnPct = max(1, min(99, (int) ($this->config['warn_pct'] ?? 80)));
        $this->fullPct = max($this->warnPct, (int) ($this->config['full_pct'] ?? 100));
        $this->schemaCacheTtl = max(60, (int) ($this->config['schema_cache_ttl'] ?? 900));
        $this->dataCacheTtl = max(15, (int) ($this->config['data_cache_ttl'] ?? 60));
    }

    /**
     * Fetch active clinics and departments appearing in oapp over [-30d, +90d].
     *
     * @return array{clinics: array<int, array{code: string, name: string}>, departments: array<int, array{code: string, name: string}>}
     */
    public function getFilterOptions(): array
    {
        $cacheKey = 'appt_capacity:filters:v1:' . $this->connection;

        return $this->rememberCache($cacheKey, $this->schemaCacheTtl, function (): array {
            try {
                $oappCols = $this->getTableColumns('oapp');
                if ($oappCols === []) {
                    return ['clinics' => [], 'departments' => []];
                }

                $tz = new DateTimeZone($this->timezone);
                $today = new DateTimeImmutable('today', $tz);
                $startDate = $today->modify('-30 days')->format('Y-m-d');
                $endDate = $today->modify('+90 days')->format('Y-m-d');

                $excludedIds = $this->resolveExcludedStatusIds();
                $statusClause = $this->buildExcludedStatusClause($oappCols, $excludedIds);
                $clinicExpr = $this->textExpr('a', $oappCols, 'clinic');
                $depExpr = $this->textExpr('a', $oappCols, 'depcode');
                $dateExpr = $this->dateExpr('a', $oappCols, 'nextdate');

                $db = DB::connection($this->connection);
                $clinics = [];
                $departments = [];

                $clinicCols = $this->getTableColumns('clinic');
                if ($clinicCols !== [] && in_array('clinic', $clinicCols, true) && in_array('name', $clinicCols, true)) {
                    $sql = "
                        SELECT {$clinicExpr} AS code,
                               COALESCE(NULLIF(BTRIM(c.name::text), ''), {$clinicExpr}) AS name
                        FROM oapp a
                        LEFT JOIN clinic c ON BTRIM(c.clinic::text) = {$clinicExpr}
                        WHERE {$dateExpr} >= CAST(:start_date AS date)
                          AND {$dateExpr} <= CAST(:end_date AS date)
                          AND {$clinicExpr} <> ''
                          {$statusClause['sql']}
                        GROUP BY {$clinicExpr}, c.name
                        ORDER BY name ASC, code ASC
                        LIMIT 300
                    ";
                    $rows = $db->select($sql, array_merge([
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ], $statusClause['bindings']));

                    foreach ($rows as $row) {
                        $code = trim((string) ($row->code ?? ''));
                        if ($code === '') {
                            continue;
                        }
                        $clinics[] = [
                            'code' => $code,
                            'name' => trim((string) ($row->name ?? $code)),
                        ];
                    }
                }

                $depCols = $this->getTableColumns('kskdepartment');
                if ($depCols !== [] && in_array('depcode', $depCols, true) && in_array('department', $depCols, true)) {
                    $sql = "
                        SELECT {$depExpr} AS code,
                               COALESCE(NULLIF(BTRIM(d.department::text), ''), {$depExpr}) AS name
                        FROM oapp a
                        LEFT JOIN kskdepartment d ON BTRIM(d.depcode::text) = {$depExpr}
                        WHERE {$dateExpr} >= CAST(:start_date AS date)
                          AND {$dateExpr} <= CAST(:end_date AS date)
                          AND {$depExpr} <> ''
                          {$statusClause['sql']}
                        GROUP BY {$depExpr}, d.department
                        ORDER BY name ASC, code ASC
                        LIMIT 300
                    ";
                    $rows = $db->select($sql, array_merge([
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ], $statusClause['bindings']));

                    foreach ($rows as $row) {
                        $code = trim((string) ($row->code ?? ''));
                        if ($code === '') {
                            continue;
                        }
                        $departments[] = [
                            'code' => $code,
                            'name' => trim((string) ($row->name ?? $code)),
                        ];
                    }
                }

                return [
                    'clinics' => $clinics,
                    'departments' => $departments,
                ];
            } catch (\Throwable $e) {
                Log::warning('AppointmentCapacityService filter query failed', [
                    'exception' => get_class($e),
                    'line' => $e->getLine(),
                ]);

                return ['clinics' => [], 'departments' => []];
            }
        });
    }

    /**
     * Build monthly calendar aggregate summary (Zero-PII, Read-Only).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getMonthlyCalendar(string $yearMonth, array $filters = []): array
    {
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $yearMonth, $m)) {
            throw new InvalidArgumentException('Invalid month format. Expected YYYY-MM.');
        }

        $year = (int) $m[1];
        $month = (int) $m[2];
        $tz = new DateTimeZone($this->timezone);
        $monthStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);
        $daysInMonth = (int) $monthStart->format('t');
        $monthEnd = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth), $tz);

        $this->assertMonthWithinBounds($monthStart, $monthEnd);

        $clinicFilter = $this->sanitizeCode($filters['clinic'] ?? '');
        $depFilter = $this->sanitizeCode($filters['depcode'] ?? '');

        $cacheKey = 'appt_capacity:month:v1:' . md5(json_encode([
            $this->connection,
            $yearMonth,
            $clinicFilter,
            $depFilter,
        ]));

        return $this->rememberCache($cacheKey, $this->dataCacheTtl, function () use (
            $yearMonth,
            $year,
            $month,
            $daysInMonth,
            $monthStart,
            $monthEnd,
            $clinicFilter,
            $depFilter,
            $tz
        ): array {
            $startIso = $monthStart->format('Y-m-d');
            $endIso = $monthEnd->format('Y-m-d');

            try {
                $oappCols = $this->getTableColumns('oapp');
                if ($oappCols === []) {
                    throw new RuntimeException('HOSxP oapp table is unavailable.');
                }

                $excludedIds = $this->resolveExcludedStatusIds();
                $statusClause = $this->buildExcludedStatusClause($oappCols, $excludedIds);
                $dateExpr = $this->dateExpr('a', $oappCols, 'nextdate');
                $clinicExpr = $this->textExpr('a', $oappCols, 'clinic');
                $depExpr = $this->textExpr('a', $oappCols, 'depcode');

                $bindings = array_merge([
                    'start_date' => $startIso,
                    'end_date' => $endIso,
                ], $statusClause['bindings']);

                $extraWhere = '';
                if ($clinicFilter !== '') {
                    $extraWhere .= " AND {$clinicExpr} = :filter_clinic";
                    $bindings['filter_clinic'] = $clinicFilter;
                }
                if ($depFilter !== '') {
                    $extraWhere .= " AND {$depExpr} = :filter_depcode";
                    $bindings['filter_depcode'] = $depFilter;
                }

                $sql = "
                    SELECT TO_CHAR({$dateExpr}, 'YYYY-MM-DD') AS appt_date,
                           {$clinicExpr} AS clinic_code,
                           {$depExpr} AS depcode,
                           COUNT(*) AS booked_count
                    FROM oapp a
                    WHERE {$dateExpr} >= CAST(:start_date AS date)
                      AND {$dateExpr} <= CAST(:end_date AS date)
                      {$statusClause['sql']}
                      {$extraWhere}
                    GROUP BY 1, 2, 3
                    ORDER BY 1 ASC
                ";

                $rows = DB::connection($this->connection)->select($sql, $bindings);
                $holidays = $this->fetchHolidays($startIso, $endIso);
                $quotaData = $this->loadQuotaIndex($startIso, $endIso);
            } catch (RuntimeException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::error('AppointmentCapacityService monthly query failed', [
                    'exception' => get_class($e),
                    'line' => $e->getLine(),
                ]);

                throw new RuntimeException('Failed to read monthly capacity from HOSxP.');
            }

            $bookedByDate = [];
            $clinicsByDate = [];
            foreach ($rows as $row) {
                $d = trim((string) ($row->appt_date ?? ''));
                if ($d === '') {
                    continue;
                }
                $cnt = (int) ($row->booked_count ?? 0);
                $bookedByDate[$d] = ($bookedByDate[$d] ?? 0) + $cnt;
                $cCode = trim((string) ($row->clinic_code ?? ''));
                $dCode = trim((string) ($row->depcode ?? ''));
                $clinicsByDate[$d][$cCode . '|' . $dCode] = [$cCode, $dCode];
            }

            $quotaAvailable = $quotaData['available'];
            $days = [];
            $totalBooked = 0;
            $totalQuotaSum = 0;
            $hasAnyQuota = false;
            $daysFull = 0;
            $daysNearFull = 0;
            $daysAvailable = 0;
            $daysHoliday = 0;

            for ($dayNum = 1; $dayNum <= $daysInMonth; $dayNum++) {
                $dt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $dayNum), $tz);
                $dateIso = $dt->format('Y-m-d');
                $weekday = (int) $dt->format('w');
                $isWeekend = ($weekday === 0 || $weekday === 6);
                $isHoliday = array_key_exists($dateIso, $holidays);
                $holidayName = $isHoliday ? $holidays[$dateIso] : null;
                $booked = $bookedByDate[$dateIso] ?? 0;
                $totalBooked += $booked;

                $quotaLimit = $this->resolveDayQuotaLimit(
                    $quotaData,
                    $dateIso,
                    $weekday,
                    $clinicFilter,
                    $depFilter,
                    $clinicsByDate[$dateIso] ?? []
                );

                $availableSlots = null;
                $utilizationPct = null;

                if ($quotaLimit !== null && $quotaLimit > 0) {
                    $hasAnyQuota = true;
                    $totalQuotaSum += $quotaLimit;
                    $availableSlots = max(0, $quotaLimit - $booked);
                    $utilizationPct = round(($booked / $quotaLimit) * 100, 1);
                } else {
                    $quotaLimit = null;
                }

                $status = $this->classifyStatus($isHoliday, $booked, $quotaLimit, $utilizationPct);

                if ($status === 'holiday') {
                    $daysHoliday++;
                } elseif ($status === 'full') {
                    $daysFull++;
                } elseif ($status === 'near_full') {
                    $daysNearFull++;
                } elseif ($status === 'available') {
                    $daysAvailable++;
                }

                $days[] = [
                    'date' => $dateIso,
                    'day' => $dayNum,
                    'weekday' => $weekday,
                    'is_weekend' => $isWeekend,
                    'is_holiday' => $isHoliday,
                    'holiday_name' => $holidayName,
                    'booked_count' => $booked,
                    'quota_limit' => $quotaLimit,
                    'available_slots' => $availableSlots,
                    'utilization_pct' => $utilizationPct,
                    'status' => $status,
                ];
            }

            $effectiveQuotaAvailable = $quotaAvailable && $hasAnyQuota;

            return [
                'ok' => true,
                'month' => $yearMonth,
                'month_label_th' => $this->formatThaiMonthLabel($year, $month),
                'quota_available_in_hosxp' => $effectiveQuotaAvailable,
                'quota_source_note' => $effectiveQuotaAvailable ? self::LABEL_QUOTA_YES : self::LABEL_QUOTA_NO,
                'summary' => [
                    'total_booked' => $totalBooked,
                    'total_quota' => $effectiveQuotaAvailable ? $totalQuotaSum : null,
                    'available_slots' => $effectiveQuotaAvailable ? max(0, $totalQuotaSum - $totalBooked) : null,
                    'days_full' => $daysFull,
                    'days_near_full' => $daysNearFull,
                    'days_available' => $daysAvailable,
                    'days_holiday' => $daysHoliday,
                ],
                'days' => $days,
            ];
        });
    }

    /**
     * Build single-day clinic/department breakdown (Zero-PII, Read-Only).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getDayBreakdown(string $dateIso, array $filters = []): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateIso, $m)) {
            throw new InvalidArgumentException('Invalid date format. Expected YYYY-MM-DD.');
        }

        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }

        $tz = new DateTimeZone($this->timezone);
        $targetDate = new DateTimeImmutable($dateIso, $tz);
        $this->assertDateWithinBounds($targetDate);

        $clinicFilter = $this->sanitizeCode($filters['clinic'] ?? '');
        $depFilter = $this->sanitizeCode($filters['depcode'] ?? '');

        $cacheKey = 'appt_capacity:day:v1:' . md5(json_encode([
            $this->connection,
            $dateIso,
            $clinicFilter,
            $depFilter,
        ]));

        return $this->rememberCache($cacheKey, $this->dataCacheTtl, function () use (
            $dateIso,
            $year,
            $month,
            $day,
            $targetDate,
            $clinicFilter,
            $depFilter
        ): array {
            $weekday = (int) $targetDate->format('w');

            try {
                $oappCols = $this->getTableColumns('oapp');
                if ($oappCols === []) {
                    throw new RuntimeException('HOSxP oapp table is unavailable.');
                }

                $excludedIds = $this->resolveExcludedStatusIds();
                $statusClause = $this->buildExcludedStatusClause($oappCols, $excludedIds);
                $dateExpr = $this->dateExpr('a', $oappCols, 'nextdate');
                $clinicExpr = $this->textExpr('a', $oappCols, 'clinic');
                $depExpr = $this->textExpr('a', $oappCols, 'depcode');
                $timeExpr = $this->textExpr('a', $oappCols, 'nexttime');

                $clinicCols = $this->getTableColumns('clinic');
                $hasClinicJoin = in_array('clinic', $clinicCols, true) && in_array('name', $clinicCols, true);
                $clinicJoinSql = $hasClinicJoin ? "LEFT JOIN clinic c ON BTRIM(c.clinic::text) = {$clinicExpr}" : '';
                $clinicNameExpr = $hasClinicJoin ? "COALESCE(NULLIF(BTRIM(c.name::text), ''), {$clinicExpr})" : $clinicExpr;

                $depCols = $this->getTableColumns('kskdepartment');
                $hasDepJoin = in_array('depcode', $depCols, true) && in_array('department', $depCols, true);
                $depJoinSql = $hasDepJoin ? "LEFT JOIN kskdepartment d ON BTRIM(d.depcode::text) = {$depExpr}" : '';
                $depNameExpr = $hasDepJoin ? "COALESCE(NULLIF(BTRIM(d.department::text), ''), {$depExpr})" : $depExpr;

                $afternoonCond = "SUBSTRING(COALESCE(NULLIF({$timeExpr}, ''), '08:00:00'), 1, 2) ~ '^[0-9]{2}$' "
                    . "AND CAST(SUBSTRING(COALESCE(NULLIF({$timeExpr}, ''), '08:00:00'), 1, 2) AS INTEGER) >= 12";

                $bindings = array_merge([
                    'target_date' => $dateIso,
                ], $statusClause['bindings']);

                $extraWhere = '';
                if ($clinicFilter !== '') {
                    $extraWhere .= " AND {$clinicExpr} = :filter_clinic";
                    $bindings['filter_clinic'] = $clinicFilter;
                }
                if ($depFilter !== '') {
                    $extraWhere .= " AND {$depExpr} = :filter_depcode";
                    $bindings['filter_depcode'] = $depFilter;
                }

                $sql = "
                    SELECT {$clinicExpr} AS clinic_code,
                           {$clinicNameExpr} AS clinic_name,
                           {$depExpr} AS depcode,
                           {$depNameExpr} AS dep_name,
                           COUNT(*) AS booked_count,
                           SUM(CASE WHEN {$afternoonCond} THEN 0 ELSE 1 END) AS morning_count,
                           SUM(CASE WHEN {$afternoonCond} THEN 1 ELSE 0 END) AS afternoon_count
                    FROM oapp a
                    {$clinicJoinSql}
                    {$depJoinSql}
                    WHERE {$dateExpr} = CAST(:target_date AS date)
                      {$statusClause['sql']}
                      {$extraWhere}
                    GROUP BY 1, 2, 3, 4
                    ORDER BY booked_count DESC, clinic_code ASC, depcode ASC
                    LIMIT 300
                ";

                $rows = DB::connection($this->connection)->select($sql, $bindings);
                $holidays = $this->fetchHolidays($dateIso, $dateIso);
                $quotaData = $this->loadQuotaIndex($dateIso, $dateIso);
            } catch (RuntimeException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::error('AppointmentCapacityService day breakdown query failed', [
                    'exception' => get_class($e),
                    'line' => $e->getLine(),
                ]);

                throw new RuntimeException('Failed to read day breakdown from HOSxP.');
            }

            $isHoliday = array_key_exists($dateIso, $holidays);
            $holidayName = $isHoliday ? $holidays[$dateIso] : null;

            $items = [];
            $totalBooked = 0;
            $totalQuotaSum = 0;
            $hasAnyQuota = false;

            foreach ($rows as $row) {
                $cCode = trim((string) ($row->clinic_code ?? ''));
                $cName = trim((string) ($row->clinic_name ?? ''));
                if ($cName === '') {
                    $cName = $cCode !== '' ? $cCode : self::LABEL_UNSPEC_CLINIC;
                }

                $dCode = trim((string) ($row->depcode ?? ''));
                $dName = trim((string) ($row->dep_name ?? ''));
                if ($dName === '') {
                    $dName = $dCode !== '' ? $dCode : self::LABEL_UNSPEC_DEP;
                }

                $booked = (int) ($row->booked_count ?? 0);
                $morning = (int) ($row->morning_count ?? 0);
                $afternoon = (int) ($row->afternoon_count ?? 0);
                $totalBooked += $booked;

                $quotaLimit = $this->resolveSingleQuota($quotaData, $dateIso, $weekday, $cCode, $dCode);
                $availableSlots = null;
                $utilizationPct = null;

                if ($quotaLimit !== null && $quotaLimit > 0) {
                    $hasAnyQuota = true;
                    $totalQuotaSum += $quotaLimit;
                    $availableSlots = max(0, $quotaLimit - $booked);
                    $utilizationPct = round(($booked / $quotaLimit) * 100, 1);
                } else {
                    $quotaLimit = null;
                }

                $status = $this->classifyStatus($isHoliday, $booked, $quotaLimit, $utilizationPct);

                $items[] = [
                    'clinic_code' => $cCode,
                    'clinic_name' => $cName,
                    'depcode' => $dCode,
                    'dep_name' => $dName,
                    'booked_count' => $booked,
                    'morning_count' => $morning,
                    'afternoon_count' => $afternoon,
                    'quota_limit' => $quotaLimit,
                    'available_slots' => $availableSlots,
                    'utilization_pct' => $utilizationPct,
                    'status' => $status,
                ];
            }

            $effectiveQuotaAvailable = $quotaData['available'] && $hasAnyQuota;

            return [
                'ok' => true,
                'date' => $dateIso,
                'date_th' => $this->formatThaiDateLabel($year, $month, $day),
                'is_holiday' => $isHoliday,
                'holiday_name' => $holidayName,
                'quota_available_in_hosxp' => $effectiveQuotaAvailable,
                'summary' => [
                    'total_booked' => $totalBooked,
                    'total_quota' => $effectiveQuotaAvailable ? $totalQuotaSum : null,
                    'available_slots' => $effectiveQuotaAvailable ? max(0, $totalQuotaSum - $totalBooked) : null,
                ],
                'items' => $items,
            ];
        });
    }

    /**
     * Detect HOSxP quota tables and clinic quota columns defensively (read-only).
     * Never fabricates artificial limits.
     *
     * @return array{available: bool, by_date_clinic: array<string, int>, by_dow_clinic: array<string, int>, by_clinic: array<string, int>, by_date_dep: array<string, int>, by_dep: array<string, int>}
     */
    private function loadQuotaIndex(string $startIso, string $endIso): array
    {
        $index = [
            'available' => false,
            'by_date_clinic' => [],
            'by_dow_clinic' => [],
            'by_clinic' => [],
            'by_date_dep' => [],
            'by_dep' => [],
        ];

        $candidateTables = ['oapp_limit', 'clinic_limit', 'oapp_slot', 'clinic_oapp'];
        $limitCandidates = ['limit_count', 'max_oapp', 'oapp_limit', 'day_limit', 'max_slot', 'slot_limit', 'limit_qty'];
        $clinicCandidates = ['clinic', 'clinic_code'];
        $depCandidates = ['depcode'];
        $dateCandidates = ['limit_date', 'oapp_date', 'nextdate', 'slot_date'];
        $dowCandidates = ['day_of_week', 'weekday', 'dow'];

        $db = DB::connection($this->connection);

        foreach ($candidateTables as $table) {
            $cols = $this->getTableColumns($table);
            if ($cols === []) {
                continue;
            }

            $limitCol = $this->firstMatchingColumn($cols, $limitCandidates);
            if ($limitCol === null) {
                continue;
            }

            $clinicCol = $this->firstMatchingColumn($cols, $clinicCandidates);
            $depCol = $this->firstMatchingColumn($cols, $depCandidates);
            $dateCol = $this->firstMatchingColumn($cols, $dateCandidates);
            $dowCol = $this->firstMatchingColumn($cols, $dowCandidates);

            if ($clinicCol === null && $depCol === null) {
                continue;
            }

            $selectParts = ["CAST({$limitCol} AS INTEGER) AS quota_val"];
            $selectParts[] = $clinicCol !== null ? "BTRIM(COALESCE({$clinicCol}::text, '')) AS clinic_code" : "'' AS clinic_code";
            $selectParts[] = $depCol !== null ? "BTRIM(COALESCE({$depCol}::text, '')) AS depcode" : "'' AS depcode";
            $selectParts[] = $dateCol !== null ? "TO_CHAR({$dateCol}::date, 'YYYY-MM-DD') AS limit_date" : "'' AS limit_date";
            $selectParts[] = $dowCol !== null ? "CAST({$dowCol} AS INTEGER) AS limit_dow" : "NULL AS limit_dow";

            $whereParts = ["{$limitCol} IS NOT NULL", "CAST({$limitCol} AS INTEGER) > 0"];
            $bindings = [];
            if ($dateCol !== null) {
                $whereParts[] = "({$dateCol} IS NULL OR ({$dateCol}::date >= CAST(:start_date AS date) AND {$dateCol}::date <= CAST(:end_date AS date)))";
                $bindings['start_date'] = $startIso;
                $bindings['end_date'] = $endIso;
            }

            try {
                $sql = 'SELECT ' . implode(', ', $selectParts)
                    . " FROM {$table} WHERE " . implode(' AND ', $whereParts)
                    . ' LIMIT 5000';
                $rows = $db->select($sql, $bindings);

                foreach ($rows as $row) {
                    $val = (int) ($row->quota_val ?? 0);
                    if ($val <= 0) {
                        continue;
                    }
                    $cCode = trim((string) ($row->clinic_code ?? ''));
                    $dCode = trim((string) ($row->depcode ?? ''));
                    $lDate = trim((string) ($row->limit_date ?? ''));
                    $lDow = $row->limit_dow !== null ? (int) $row->limit_dow : null;

                    $index['available'] = true;
                    if ($cCode !== '' && $lDate !== '') {
                        $index['by_date_clinic'][$lDate . '|' . $cCode] = $val;
                    } elseif ($cCode !== '' && $lDow !== null) {
                        $index['by_dow_clinic'][$lDow . '|' . $cCode] = $val;
                    } elseif ($cCode !== '') {
                        $index['by_clinic'][$cCode] = $val;
                    } elseif ($dCode !== '' && $lDate !== '') {
                        $index['by_date_dep'][$lDate . '|' . $dCode] = $val;
                    } elseif ($dCode !== '') {
                        $index['by_dep'][$dCode] = $val;
                    }
                }
            } catch (\Throwable $e) {
                // Skip incompatible optional quota table silently
                continue;
            }
        }

        // Also inspect clinic table for numeric limit columns
        $clinicCols = $this->getTableColumns('clinic');
        if ($clinicCols !== [] && in_array('clinic', $clinicCols, true)) {
            $clinicLimitCol = $this->firstMatchingColumn($clinicCols, ['max_oapp', 'oapp_limit', 'limit_count', 'day_limit']);
            if ($clinicLimitCol !== null) {
                try {
                    $sql = "
                        SELECT BTRIM(COALESCE(clinic::text, '')) AS clinic_code,
                               CAST({$clinicLimitCol} AS INTEGER) AS quota_val
                        FROM clinic
                        WHERE {$clinicLimitCol} IS NOT NULL
                          AND CAST({$clinicLimitCol} AS INTEGER) > 0
                        LIMIT 2000
                    ";
                    $rows = $db->select($sql);
                    foreach ($rows as $row) {
                        $cCode = trim((string) ($row->clinic_code ?? ''));
                        $val = (int) ($row->quota_val ?? 0);
                        if ($cCode !== '' && $val > 0) {
                            $index['available'] = true;
                            if (!isset($index['by_clinic'][$cCode])) {
                                $index['by_clinic'][$cCode] = $val;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore if column type cannot cast to integer
                }
            }
        }

        return $index;
    }

    /**
     * @param array<string, mixed> $quotaData
     * @param array<string, array{0: string, 1: string}> $activePairs
     */
    private function resolveDayQuotaLimit(
        array $quotaData,
        string $dateIso,
        int $weekday,
        string $clinicFilter,
        string $depFilter,
        array $activePairs
    ): ?int {
        if (!($quotaData['available'] ?? false)) {
            return null;
        }

        if ($clinicFilter !== '') {
            return $this->resolveSingleQuota($quotaData, $dateIso, $weekday, $clinicFilter, $depFilter);
        }

        if ($depFilter !== '') {
            $depQuota = $this->resolveSingleQuota($quotaData, $dateIso, $weekday, '', $depFilter);
            if ($depQuota !== null) {
                return $depQuota;
            }
        }

        $seenClinics = [];
        $sum = 0;
        $found = false;

        foreach ($activePairs as $pair) {
            [$cCode, $dCode] = $pair;
            $key = $cCode !== '' ? ('c:' . $cCode) : ('d:' . $dCode);
            if (isset($seenClinics[$key])) {
                continue;
            }
            $seenClinics[$key] = true;
            $q = $this->resolveSingleQuota($quotaData, $dateIso, $weekday, $cCode, $dCode);
            if ($q !== null && $q > 0) {
                $sum += $q;
                $found = true;
            }
        }

        if (!$found && $clinicFilter === '' && $depFilter === '') {
            foreach ($quotaData['by_clinic'] as $cCode => $val) {
                $q = $this->resolveSingleQuota($quotaData, $dateIso, $weekday, (string) $cCode, '');
                if ($q !== null && $q > 0) {
                    $sum += $q;
                    $found = true;
                }
            }
        }

        return $found ? $sum : null;
    }

    /**
     * @param array<string, mixed> $quotaData
     */
    private function resolveSingleQuota(
        array $quotaData,
        string $dateIso,
        int $weekday,
        string $clinicCode,
        string $depcode
    ): ?int {
        if (!($quotaData['available'] ?? false)) {
            return null;
        }

        if ($clinicCode !== '') {
            $dateKey = $dateIso . '|' . $clinicCode;
            if (isset($quotaData['by_date_clinic'][$dateKey])) {
                return (int) $quotaData['by_date_clinic'][$dateKey];
            }
            $dowKey = $weekday . '|' . $clinicCode;
            if (isset($quotaData['by_dow_clinic'][$dowKey])) {
                return (int) $quotaData['by_dow_clinic'][$dowKey];
            }
            if (isset($quotaData['by_clinic'][$clinicCode])) {
                return (int) $quotaData['by_clinic'][$clinicCode];
            }
        }

        if ($depcode !== '') {
            $dateDepKey = $dateIso . '|' . $depcode;
            if (isset($quotaData['by_date_dep'][$dateDepKey])) {
                return (int) $quotaData['by_date_dep'][$dateDepKey];
            }
            if (isset($quotaData['by_dep'][$depcode])) {
                return (int) $quotaData['by_dep'][$depcode];
            }
        }

        return null;
    }

    /**
     * Fetch official holidays from HOSxP holiday table (read-only).
     *
     * @return array<string, string>
     */
    private function fetchHolidays(string $startIso, string $endIso): array
    {
        $cols = $this->getTableColumns('holiday');
        if ($cols === [] || !in_array('holiday_date', $cols, true)) {
            return [];
        }

        $nameCol = $this->firstMatchingColumn($cols, ['day_name', 'holiday_name', 'name']);
        $nameSql = $nameCol !== null ? "BTRIM(COALESCE({$nameCol}::text, ''))" : "''";

        try {
            $sql = "
                SELECT TO_CHAR(holiday_date::date, 'YYYY-MM-DD') AS h_date,
                       {$nameSql} AS h_name
                FROM holiday
                WHERE holiday_date::date >= CAST(:start_date AS date)
                  AND holiday_date::date <= CAST(:end_date AS date)
                LIMIT 200
            ";
            $rows = DB::connection($this->connection)->select($sql, [
                'start_date' => $startIso,
                'end_date' => $endIso,
            ]);

            $holidays = [];
            foreach ($rows as $row) {
                $d = trim((string) ($row->h_date ?? ''));
                if ($d === '') {
                    continue;
                }
                $label = trim((string) ($row->h_name ?? ''));
                $holidays[$d] = $label !== '' ? $label : self::LABEL_HOLIDAY_DEFAULT;
            }

            return $holidays;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Merge configured excluded_status_ids with schema-safe detection from oapp_status.
     *
     * @return array<int, int>
     */
    private function resolveExcludedStatusIds(): array
    {
        $configured = $this->config['excluded_status_ids'] ?? [3, 4];
        $ids = [];
        if (is_array($configured)) {
            foreach ($configured as $v) {
                if (is_numeric($v)) {
                    $ids[] = (int) $v;
                }
            }
        }

        $cacheKey = 'appt_capacity:excluded_statuses:v1:' . $this->connection;
        $detected = $this->rememberCache($cacheKey, $this->schemaCacheTtl, function (): array {
            $cols = $this->getTableColumns('oapp_status');
            if ($cols === [] || !in_array('oapp_status_id', $cols, true)) {
                return [];
            }

            $nameCol = $this->firstMatchingColumn($cols, ['status_name', 'oapp_status_name', 'name']);
            if ($nameCol === null) {
                return [];
            }

            try {
                $rows = DB::connection($this->connection)->select(
                    "SELECT oapp_status_id, {$nameCol} AS label FROM oapp_status LIMIT 100"
                );
                $found = [];
                foreach ($rows as $row) {
                    $id = is_numeric($row->oapp_status_id ?? null) ? (int) $row->oapp_status_id : null;
                    $label = trim((string) ($row->label ?? ''));
                    if ($id === null || $label === '') {
                        continue;
                    }
                    if (stripos($label, 'cancel') !== false || str_contains($label, self::THAI_CANCEL_TOKEN)) {
                        $found[] = $id;
                    }
                }

                return $found;
            } catch (\Throwable $e) {
                return [];
            }
        });

        return array_values(array_unique(array_merge($ids, $detected)));
    }

    /**
     * @param array<int, string> $oappCols
     * @param array<int, int> $excludedIds
     * @return array{sql: string, bindings: array<string, int>}
     */
    private function buildExcludedStatusClause(array $oappCols, array $excludedIds): array
    {
        if ($excludedIds === []) {
            return ['sql' => '', 'bindings' => []];
        }

        $hasCol = in_array('oapp_status_id', $oappCols, true);
        $expr = $hasCol
            ? 'a.oapp_status_id'
            : "NULLIF(BTRIM(COALESCE(to_jsonb(a)->>'oapp_status_id', '')), '')::integer";

        $placeholders = [];
        $bindings = [];
        foreach (array_values($excludedIds) as $idx => $id) {
            $param = 'ex_st_' . $idx;
            $placeholders[] = ':' . $param;
            $bindings[$param] = (int) $id;
        }

        $inList = implode(', ', $placeholders);

        return [
            'sql' => "AND ({$expr} IS NULL OR {$expr} NOT IN ({$inList}))",
            'bindings' => $bindings,
        ];
    }

    /**
     * @param array<int, string> $tableCols
     */
    private function textExpr(string $alias, array $tableCols, string $col): string
    {
        if (!preg_match('/^[a-z0-9_]+$/', $col)) {
            throw new InvalidArgumentException('Invalid column identifier.');
        }

        if (in_array($col, $tableCols, true)) {
            return "BTRIM(COALESCE({$alias}.{$col}::text, ''))";
        }

        return "BTRIM(COALESCE(to_jsonb({$alias})->>'{$col}', ''))";
    }

    /**
     * @param array<int, string> $tableCols
     */
    private function dateExpr(string $alias, array $tableCols, string $col): string
    {
        if (!preg_match('/^[a-z0-9_]+$/', $col)) {
            throw new InvalidArgumentException('Invalid column identifier.');
        }

        if (in_array($col, $tableCols, true)) {
            return "{$alias}.{$col}::date";
        }

        return "NULLIF(BTRIM(COALESCE(to_jsonb({$alias})->>'{$col}', '')), '')::date";
    }

    /**
     * Discover table columns via Schema::connection($this->connection), cached for 15 minutes.
     *
     * @return array<int, string>
     */
    private function getTableColumns(string $table): array
    {
        if (!preg_match('/^[a-z0-9_]+$/', $table)) {
            return [];
        }

        $memKey = $this->connection . ':' . $table;
        if (array_key_exists($memKey, $this->schemaMemory)) {
            return $this->schemaMemory[$memKey];
        }

        $cacheKey = 'appt_capacity:schema:v1:' . $memKey;
        $cols = $this->rememberCache($cacheKey, $this->schemaCacheTtl, function () use ($table): array {
            try {
                $schema = Schema::connection($this->connection);
                if (!$schema->hasTable($table)) {
                    return [];
                }

                return array_values(array_map('strtolower', $schema->getColumnListing($table)));
            } catch (\Throwable $e) {
                return [];
            }
        });

        $this->schemaMemory[$memKey] = is_array($cols) ? $cols : [];

        return $this->schemaMemory[$memKey];
    }

    /**
     * @param array<int, string> $tableCols
     * @param array<int, string> $candidates
     */
    private function firstMatchingColumn(array $tableCols, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $tableCols, true) && preg_match('/^[a-z0-9_]+$/', $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function classifyStatus(bool $isHoliday, int $booked, ?int $quotaLimit, ?float $utilizationPct): string
    {
        if ($isHoliday) {
            return 'holiday';
        }

        if ($quotaLimit !== null && $quotaLimit > 0 && $utilizationPct !== null) {
            if ($utilizationPct >= $this->fullPct) {
                return 'full';
            }
            if ($utilizationPct >= $this->warnPct) {
                return 'near_full';
            }

            return 'available';
        }

        return $booked > 0 ? 'no_quota' : 'empty';
    }

    private function assertMonthWithinBounds(DateTimeImmutable $monthStart, DateTimeImmutable $monthEnd): void
    {
        $tz = new DateTimeZone($this->timezone);
        $today = new DateTimeImmutable('today', $tz);
        $minDate = $today->modify('-' . $this->lookbackDays . ' days');
        $maxDate = $today->modify('+' . $this->lookaheadDays . ' days');

        if ($monthEnd < $minDate || $monthStart > $maxDate) {
            throw new InvalidArgumentException('Requested month is outside allowed window.');
        }
    }

    private function assertDateWithinBounds(DateTimeImmutable $date): void
    {
        $tz = new DateTimeZone($this->timezone);
        $today = new DateTimeImmutable('today', $tz);
        $minDate = $today->modify('-' . $this->lookbackDays . ' days');
        $maxDate = $today->modify('+' . $this->lookaheadDays . ' days');

        if ($date < $minDate || $date > $maxDate) {
            throw new InvalidArgumentException('Requested date is outside allowed window.');
        }
    }

    private function sanitizeCode($raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return '';
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,16}$/', $trimmed)) {
            throw new InvalidArgumentException('Invalid filter code.');
        }

        return $trimmed;
    }

    private function formatThaiMonthLabel(int $yearAd, int $month): string
    {
        $monthName = self::THAI_MONTHS[$month] ?? sprintf('%02d', $month);

        return $monthName . ' ' . ($yearAd + 543);
    }

    private function formatThaiDateLabel(int $yearAd, int $month, int $day): string
    {
        $monthName = self::THAI_MONTHS[$month] ?? sprintf('%02d', $month);

        return $day . ' ' . $monthName . ' ' . ($yearAd + 543);
    }

    private function rememberCache(string $key, int $ttlSeconds, callable $callback)
    {
        if (class_exists(Cache::class)) {
            try {
                return Cache::remember($key, $ttlSeconds, $callback);
            } catch (\Throwable $e) {
                return $callback();
            }
        }

        return $callback();
    }

    private function loadDefaultConfig(): array
    {
        $path = dirname(__DIR__, 2) . '/config/appointments.php';
        if (is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                return $loaded;
            }
        }

        return [
            'connection' => 'pgsql',
            'timezone' => 'Asia/Bangkok',
            'lookback_days' => 31,
            'lookahead_days' => 180,
            'warn_pct' => 80,
            'full_pct' => 100,
            'schema_cache_ttl' => 900,
            'data_cache_ttl' => 60,
            'excluded_status_ids' => [3, 4],
        ];
    }
}
