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
    private const LABEL_QUOTA_SCHEDULE = "\u{0E2D}\u{0E49}\u{0E32}\u{0E07}\u{0E2D}\u{0E34}\u{0E07}\u{0E15}\u{0E32}\u{0E23}\u{0E32}\u{0E07}\u{0E42}\u{0E04}\u{0E27}\u{0E15}\u{0E32}\u{0E08}\u{0E23}\u{0E34}\u{0E07}\u{0E08}\u{0E32}\u{0E01} HOSxP (opd_queue_schedule \u{2022} \u{0E2D}\u{0E48}\u{0E32}\u{0E19}\u{0E2D}\u{0E22}\u{0E48}\u{0E32}\u{0E07}\u{0E40}\u{0E14}\u{0E35}\u{0E22}\u{0E27} Zero-PII)";
    private const LABEL_QUOTA_SLOT = "\u{0E2D}\u{0E49}\u{0E32}\u{0E07}\u{0E2D}\u{0E34}\u{0E07}\u{0E15}\u{0E32}\u{0E23}\u{0E32}\u{0E07}\u{0E2A}\u{0E25}\u{0E47}\u{0E2D}\u{0E15}\u{0E08}\u{0E23}\u{0E34}\u{0E07}\u{0E08}\u{0E32}\u{0E01} HOSxP (opd_qs_slot \u{2022} \u{0E2D}\u{0E48}\u{0E32}\u{0E19}\u{0E2D}\u{0E22}\u{0E48}\u{0E32}\u{0E07}\u{0E40}\u{0E14}\u{0E35}\u{0E22}\u{0E27} Zero-PII)";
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

    private ?int $scheduleTmplTypeId;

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
        $this->lookaheadDays = max(7, (int) ($this->config['lookahead_days'] ?? 365));
        $this->warnPct = max(1, min(99, (int) ($this->config['warn_pct'] ?? 80)));
        $this->fullPct = max($this->warnPct, (int) ($this->config['full_pct'] ?? 100));
        $this->schemaCacheTtl = max(60, (int) ($this->config['schema_cache_ttl'] ?? 900));
        $this->dataCacheTtl = max(15, (int) ($this->config['data_cache_ttl'] ?? 60));
        $rawTypeId = $this->config['schedule_tmpl_type_id'] ?? 2;
        $this->scheduleTmplTypeId = ($rawTypeId !== null && $rawTypeId !== '' && is_numeric($rawTypeId))
            ? (int) $rawTypeId
            : null;
    }

    /**
     * Fetch active clinics and departments from opd_queue_schedule (primary) and oapp (fallback).
     *
     * @return array{clinics: array<int, array{code: string, name: string}>, departments: array<int, array{code: string, name: string}>}
     */
    public function getFilterOptions(): array
    {
        $cacheKey = 'appt_capacity:filters:v2:' . $this->connection;

        return $this->rememberCache($cacheKey, $this->schemaCacheTtl, function (): array {
            try {
                $tz = new DateTimeZone($this->timezone);
                $today = new DateTimeImmutable('today', $tz);
                $startDate = $today->modify('-30 days')->format('Y-m-d');
                $endDate = $today->modify('+180 days')->format('Y-m-d');

                $db = DB::connection($this->connection);
                $clinicMap = [];
                $departments = [];

                $clinicCols = $this->getTableColumns('clinic');
                $hasClinicMaster = in_array('clinic', $clinicCols, true) && in_array('name', $clinicCols, true);

                // Primary: opd_queue_schedule clinic/slot master list
                $schedCols = $this->getTableColumns('opd_queue_schedule');
                if ($this->hasQueueScheduleColumns($schedCols)) {
                    $codeExpr = "BTRIM(COALESCE(s.doctor_code::text, ''))";
                    $descExpr = in_array('description_name', $schedCols, true)
                        ? "NULLIF(BTRIM(COALESCE(s.description_name::text, '')), '')"
                        : 'NULL';
                    $joinSql = $hasClinicMaster ? "LEFT JOIN clinic c ON BTRIM(c.clinic::text) = {$codeExpr}" : '';
                    $nameExpr = $hasClinicMaster
                        ? "COALESCE(NULLIF(BTRIM(c.name::text), ''), {$descExpr}, {$codeExpr})"
                        : "COALESCE({$descExpr}, {$codeExpr})";

                    $schedBindings = [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ];
                    $tmplWhere = '';
                    if ($this->scheduleTmplTypeId !== null && in_array('opd_qs_schedule_tmpl_type_id', $schedCols, true)) {
                        $tmplWhere = ' AND s.opd_qs_schedule_tmpl_type_id = :tmpl_type_id';
                        $schedBindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
                    }

                    $sql = "
                        SELECT {$codeExpr} AS code,
                               {$nameExpr} AS name
                        FROM opd_queue_schedule s
                        {$joinSql}
                        WHERE s.schedule_date::date >= CAST(:start_date AS date)
                          AND s.schedule_date::date <= CAST(:end_date AS date)
                          AND {$codeExpr} <> ''
                          {$tmplWhere}
                        GROUP BY 1, 2
                        ORDER BY name ASC, code ASC
                        LIMIT 300
                    ";
                    $rows = $db->select($sql, $schedBindings);
                    foreach ($rows as $row) {
                        $code = trim((string) ($row->code ?? ''));
                        if ($code === '' || isset($clinicMap[$code])) {
                            continue;
                        }
                        $clinicMap[$code] = [
                            'code' => $code,
                            'name' => trim((string) ($row->name ?? $code)),
                        ];
                    }
                }

                // Secondary / merge: oapp clinics & departments
                $oappCols = $this->getTableColumns('oapp');
                if ($oappCols !== []) {
                    $excludedIds = $this->resolveExcludedStatusIds();
                    $statusClause = $this->buildExcludedStatusClause($oappCols, $excludedIds);
                    $clinicExpr = $this->textExpr('a', $oappCols, 'clinic');
                    $depExpr = $this->textExpr('a', $oappCols, 'depcode');
                    $dateExpr = $this->dateExpr('a', $oappCols, 'nextdate');

                    if ($hasClinicMaster) {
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
                            if ($code === '' || isset($clinicMap[$code])) {
                                continue;
                            }
                            $clinicMap[$code] = [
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
                }

                $clinics = array_values($clinicMap);
                usort($clinics, static function (array $a, array $b): int {
                    return strcmp($a['name'], $b['name']) ?: strcmp($a['code'], $b['code']);
                });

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

        $cacheKey = 'appt_capacity:month:v4:' . md5(json_encode([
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

            // Primary source: opd_queue_schedule (exact HOSxP slot_count / confirm_count / available_count)
            $scheduleResult = $this->tryMonthlyFromQueueSchedule(
                $yearMonth,
                $year,
                $month,
                $daysInMonth,
                $startIso,
                $endIso,
                $clinicFilter,
                $depFilter,
                $tz
            );
            if ($scheduleResult !== null) {
                return $scheduleResult;
            }

            // Secondary source: opd_qs_slot (granular slot_total / slot_busy / slot_register)
            $slotResult = $this->tryMonthlyFromQsSlot(
                $yearMonth,
                $year,
                $month,
                $daysInMonth,
                $startIso,
                $endIso,
                $clinicFilter,
                $depFilter,
                $tz
            );
            if ($slotResult !== null) {
                return $slotResult;
            }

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

        $cacheKey = 'appt_capacity:day:v5:' . md5(json_encode([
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
            // Primary source: opd_queue_schedule + optional opd_qs_slot morning/afternoon breakdown
            $scheduleDay = $this->tryDayBreakdownFromQueueSchedule(
                $dateIso,
                $year,
                $month,
                $day,
                $clinicFilter,
                $depFilter
            );
            if ($scheduleDay !== null) {
                return $scheduleDay;
            }

            // Secondary source: opd_qs_slot day breakdown
            $slotDay = $this->tryDayBreakdownFromQsSlot(
                $dateIso,
                $year,
                $month,
                $day,
                $clinicFilter,
                $depFilter
            );
            if ($slotDay !== null) {
                return $slotDay;
            }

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

    private function classifyStatus(
        bool $isHoliday,
        int $booked,
        ?int $quotaLimit,
        ?float $utilizationPct,
        ?int $availableSlots = null
    ): string {
        if ($isHoliday) {
            return 'holiday';
        }

        if ($quotaLimit !== null && $quotaLimit > 0) {
            if ($availableSlots !== null && $availableSlots <= 0) {
                return 'full';
            }
            if ($utilizationPct !== null) {
                if ($utilizationPct >= $this->fullPct) {
                    return 'full';
                }
                if ($utilizationPct >= $this->warnPct) {
                    return 'near_full';
                }
            }

            return 'available';
        }

        return $booked > 0 ? 'no_quota' : 'empty';
    }

    /**
     * @param array<int, string> $cols
     */
    private function hasQueueScheduleColumns(array $cols): bool
    {
        if ($cols === []) {
            return false;
        }

        foreach (['schedule_date', 'doctor_code', 'slot_count', 'confirm_count', 'available_count'] as $req) {
            if (!in_array($req, $cols, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build optional Appointment template-type filter on opd_queue_schedule (alias s),
     * falling back to EXISTS against opd_qs_slot.opd_queue_schedule_id when opd_queue_schedule
     * does not carry opd_qs_schedule_tmpl_type_id directly.
     *
     * @param array<int, string> $schedCols
     * @return array{clause: string, has_binding: bool}
     */
    private function buildQueueScheduleTmplFilter(array $schedCols): array
    {
        if ($this->scheduleTmplTypeId === null) {
            return ['clause' => '', 'has_binding' => false];
        }

        if (in_array('opd_qs_schedule_tmpl_type_id', $schedCols, true)) {
            return [
                'clause' => ' AND s.opd_qs_schedule_tmpl_type_id = :tmpl_type_id',
                'has_binding' => true,
            ];
        }

        if (in_array('opd_queue_schedule_id', $schedCols, true)) {
            $slotCols = $this->getTableColumns('opd_qs_slot');
            if (in_array('opd_queue_schedule_id', $slotCols, true)
                && in_array('opd_qs_schedule_tmpl_type_id', $slotCols, true)
            ) {
                return [
                    'clause' => ' AND (EXISTS (SELECT 1 FROM opd_qs_slot qf WHERE qf.opd_queue_schedule_id = s.opd_queue_schedule_id AND qf.opd_qs_schedule_tmpl_type_id = :tmpl_type_id) OR NOT EXISTS (SELECT 1 FROM opd_qs_slot qf2 WHERE qf2.opd_queue_schedule_id = s.opd_queue_schedule_id))',
                    'has_binding' => true,
                ];
            }
        }

        return ['clause' => '', 'has_binding' => false];
    }

    /**
     * Primary monthly calendar query using HOSxP opd_queue_schedule (Zero-PII, Read-Only).
     *
     * @return array<string, mixed>|null
     */
    private function tryMonthlyFromQueueSchedule(
        string $yearMonth,
        int $year,
        int $month,
        int $daysInMonth,
        string $startIso,
        string $endIso,
        string $clinicFilter,
        string $depFilter,
        DateTimeZone $tz
    ): ?array {
        $schedCols = $this->getTableColumns('opd_queue_schedule');
        if (!$this->hasQueueScheduleColumns($schedCols)) {
            return null;
        }

        $hasDepCol = in_array('depcode', $schedCols, true);
        if ($depFilter !== '' && !$hasDepCol) {
            return null;
        }

        $tmplFilter = $this->buildQueueScheduleTmplFilter($schedCols);

        $bindings = [
            'start_date' => $startIso,
            'end_date' => $endIso,
        ];
        $extraWhere = '';
        if ($tmplFilter['has_binding']) {
            $extraWhere .= $tmplFilter['clause'];
            $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
        }
        if ($clinicFilter !== '') {
            $extraWhere .= " AND BTRIM(COALESCE(s.doctor_code::text, '')) = :filter_clinic";
            $bindings['filter_clinic'] = $clinicFilter;
        }
        if ($depFilter !== '' && $hasDepCol) {
            $extraWhere .= " AND BTRIM(COALESCE(s.depcode::text, '')) = :filter_depcode";
            $bindings['filter_depcode'] = $depFilter;
        }

        try {
            $buildMonthlySql = static function (string $whereClause): string {
                return "
                    WITH clinic_daily AS (
                        SELECT TO_CHAR(s.schedule_date::date, 'YYYY-MM-DD') AS appt_date,
                               BTRIM(COALESCE(s.doctor_code::text, '')) AS clinic_code,
                               COALESCE(SUM(COALESCE(s.slot_count, 0)), 0) AS c_slot_total,
                               COALESCE(SUM(COALESCE(s.confirm_count, 0)), 0) AS c_booked,
                               COALESCE(SUM(COALESCE(s.available_count, 0)), 0) AS c_remaining
                        FROM opd_queue_schedule s
                        WHERE s.schedule_date::date >= CAST(:start_date AS date)
                          AND s.schedule_date::date <= CAST(:end_date AS date)
                          {$whereClause}
                        GROUP BY 1, 2
                    )
                    SELECT appt_date,
                           COUNT(*) AS clinic_count,
                           SUM(CASE WHEN c_slot_total > 0 AND c_remaining <= 0 THEN 1 ELSE 0 END) AS full_clinics_count,
                           COALESCE(SUM(c_slot_total), 0) AS slot_total,
                           COALESCE(SUM(c_booked), 0) AS booked_count,
                           COALESCE(SUM(c_remaining), 0) AS remaining_count
                    FROM clinic_daily
                    GROUP BY 1
                    ORDER BY 1 ASC
                ";
            };
            $rows = DB::connection($this->connection)->select($buildMonthlySql($extraWhere), $bindings);

            // If template type filter returned 0 rows, retry once without template type restriction
            if ($rows === [] && $tmplFilter['has_binding']) {
                $fallbackBindings = $bindings;
                unset($fallbackBindings['tmpl_type_id']);
                $fallbackWhere = str_replace($tmplFilter['clause'], '', $extraWhere);
                $rows = DB::connection($this->connection)->select($buildMonthlySql($fallbackWhere), $fallbackBindings);
            }
        } catch (\Throwable $e) {
            Log::warning('AppointmentCapacityService opd_queue_schedule monthly query failed', [
                'exception' => get_class($e),
                'line' => $e->getLine(),
            ]);

            return null;
        }

        if ($rows === []) {
            return null;
        }

        $holidays = $this->fetchHolidays($startIso, $endIso);
        $byDate = [];
        foreach ($rows as $row) {
            $d = trim((string) ($row->appt_date ?? ''));
            if ($d === '') {
                continue;
            }
            $byDate[$d] = [
                'clinic_count' => max(0, (int) ($row->clinic_count ?? 0)),
                'full_clinics_count' => max(0, (int) ($row->full_clinics_count ?? 0)),
                'slot_total' => max(0, (int) ($row->slot_total ?? 0)),
                'booked' => max(0, (int) ($row->booked_count ?? 0)),
                'remaining' => max(0, (int) ($row->remaining_count ?? 0)),
            ];
        }

        $days = [];
        $totalBooked = 0;
        $totalQuotaSum = 0;
        $totalAvailSum = 0;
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

            $rec = $byDate[$dateIso] ?? null;
            $booked = $rec !== null ? $rec['booked'] : 0;
            $slotTotal = $rec !== null ? $rec['slot_total'] : 0;
            $remaining = $rec !== null ? $rec['remaining'] : 0;
            $clinicsCount = $rec !== null ? $rec['clinic_count'] : 0;
            $fullClinicsCount = $rec !== null ? $rec['full_clinics_count'] : 0;
            $totalBooked += $booked;

            $quotaLimit = null;
            $availableSlots = null;
            $utilizationPct = null;

            if ($slotTotal > 0) {
                $hasAnyQuota = true;
                $quotaLimit = $slotTotal;
                $availableSlots = max(0, $remaining);
                $totalQuotaSum += $quotaLimit;
                $totalAvailSum += $availableSlots;
                $usedForPct = max($booked, $quotaLimit - $availableSlots);
                $utilizationPct = round(($usedForPct / $quotaLimit) * 100, 1);
            }

            $status = $this->classifyStatus($isHoliday, $booked, $quotaLimit, $utilizationPct, $availableSlots);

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
                'clinics_count' => $clinicsCount,
                'full_clinics_count' => $fullClinicsCount,
                'status' => $status,
            ];
        }

        return [
            'ok' => true,
            'month' => $yearMonth,
            'month_label_th' => $this->formatThaiMonthLabel($year, $month),
            'quota_available_in_hosxp' => $hasAnyQuota,
            'quota_source_note' => $hasAnyQuota ? self::LABEL_QUOTA_SCHEDULE : self::LABEL_QUOTA_NO,
            'summary' => [
                'total_booked' => $totalBooked,
                'total_quota' => $hasAnyQuota ? $totalQuotaSum : null,
                'available_slots' => $hasAnyQuota ? $totalAvailSum : null,
                'days_full' => $daysFull,
                'days_near_full' => $daysNearFull,
                'days_available' => $daysAvailable,
                'days_holiday' => $daysHoliday,
            ],
            'days' => $days,
        ];
    }

    /**
     * Primary day breakdown query using HOSxP opd_queue_schedule + optional opd_qs_slot time split (Zero-PII).
     *
     * @return array<string, mixed>|null
     */
    private function tryDayBreakdownFromQueueSchedule(
        string $dateIso,
        int $year,
        int $month,
        int $day,
        string $clinicFilter,
        string $depFilter
    ): ?array {
        $schedCols = $this->getTableColumns('opd_queue_schedule');
        if (!$this->hasQueueScheduleColumns($schedCols)) {
            return null;
        }

        $hasDepCol = in_array('depcode', $schedCols, true);
        if ($depFilter !== '' && !$hasDepCol) {
            return null;
        }

        $tmplFilter = $this->buildQueueScheduleTmplFilter($schedCols);

        $clinicCols = $this->getTableColumns('clinic');
        $hasClinicMaster = in_array('clinic', $clinicCols, true) && in_array('name', $clinicCols, true);
        $codeExpr = "BTRIM(COALESCE(s.doctor_code::text, ''))";
        $descExpr = in_array('description_name', $schedCols, true)
            ? "NULLIF(BTRIM(COALESCE(s.description_name::text, '')), '')"
            : 'NULL';
        $clinicJoinSql = $hasClinicMaster ? "LEFT JOIN clinic c ON BTRIM(c.clinic::text) = {$codeExpr}" : '';
        $clinicNameExpr = $hasClinicMaster
            ? "COALESCE(NULLIF(BTRIM(c.name::text), ''), {$descExpr}, {$codeExpr})"
            : "COALESCE({$descExpr}, {$codeExpr})";

        $depCols = $this->getTableColumns('kskdepartment');
        $hasDepMaster = $hasDepCol && in_array('depcode', $depCols, true) && in_array('department', $depCols, true);
        $depExpr = $hasDepCol ? "BTRIM(COALESCE(s.depcode::text, ''))" : "''";
        $depJoinSql = $hasDepMaster ? "LEFT JOIN kskdepartment d ON BTRIM(d.depcode::text) = {$depExpr}" : '';
        $depNameExpr = $hasDepMaster ? "COALESCE(NULLIF(BTRIM(d.department::text), ''), {$depExpr})" : "''";

        $bindings = ['target_date' => $dateIso];
        $extraWhere = '';
        if ($tmplFilter['has_binding']) {
            $extraWhere .= $tmplFilter['clause'];
            $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
        }
        if ($clinicFilter !== '') {
            $extraWhere .= " AND {$codeExpr} = :filter_clinic";
            $bindings['filter_clinic'] = $clinicFilter;
        }
        if ($depFilter !== '' && $hasDepCol) {
            $extraWhere .= " AND {$depExpr} = :filter_depcode";
            $bindings['filter_depcode'] = $depFilter;
        }

        try {
            $sql = "
                SELECT {$codeExpr} AS clinic_code,
                       {$clinicNameExpr} AS clinic_name,
                       {$depExpr} AS depcode,
                       {$depNameExpr} AS dep_name,
                       COALESCE(SUM(COALESCE(s.slot_count, 0)), 0) AS slot_total,
                       COALESCE(SUM(COALESCE(s.confirm_count, 0)), 0) AS booked_count,
                       COALESCE(SUM(COALESCE(s.available_count, 0)), 0) AS remaining_count
                FROM opd_queue_schedule s
                {$clinicJoinSql}
                {$depJoinSql}
                WHERE s.schedule_date::date = CAST(:target_date AS date)
                  {$extraWhere}
                GROUP BY 1, 2, 3, 4
                ORDER BY booked_count DESC, slot_total DESC, clinic_code ASC
                LIMIT 300
            ";
            $rows = DB::connection($this->connection)->select($sql, $bindings);

            if ($rows === [] && $tmplFilter['has_binding']) {
                $fallbackBindings = $bindings;
                unset($fallbackBindings['tmpl_type_id']);
                $fallbackWhere = str_replace($tmplFilter['clause'], '', $extraWhere);
                $fallbackSql = "
                    SELECT {$codeExpr} AS clinic_code,
                           {$clinicNameExpr} AS clinic_name,
                           {$depExpr} AS depcode,
                           {$depNameExpr} AS dep_name,
                           COALESCE(SUM(COALESCE(s.slot_count, 0)), 0) AS slot_total,
                           COALESCE(SUM(COALESCE(s.confirm_count, 0)), 0) AS booked_count,
                           COALESCE(SUM(COALESCE(s.available_count, 0)), 0) AS remaining_count
                    FROM opd_queue_schedule s
                    {$clinicJoinSql}
                    {$depJoinSql}
                    WHERE s.schedule_date::date = CAST(:target_date AS date)
                      {$fallbackWhere}
                    GROUP BY 1, 2, 3, 4
                    ORDER BY booked_count DESC, slot_total DESC, clinic_code ASC
                    LIMIT 300
                ";
                $rows = DB::connection($this->connection)->select($fallbackSql, $fallbackBindings);
            }
        } catch (\Throwable $e) {
            Log::warning('AppointmentCapacityService opd_queue_schedule day query failed', [
                'exception' => get_class($e),
                'line' => $e->getLine(),
            ]);

            return null;
        }

        if ($rows === []) {
            return null;
        }

        $holidays = $this->fetchHolidays($dateIso, $dateIso);
        $isHoliday = array_key_exists($dateIso, $holidays);
        $holidayName = $isHoliday ? $holidays[$dateIso] : null;
        $summaryMap = $this->fetchSlotSummaryMap($dateIso, $clinicFilter);
        $scheduleWindowsMap = $this->fetchScheduleWindows($dateIso, $clinicFilter, $depFilter, $isHoliday, $summaryMap);
        $slotDetails = $this->fetchClinicSlotDetails($dateIso, $clinicFilter, $isHoliday);

        $items = [];
        $totalBooked = 0;
        $totalQuotaSum = 0;
        $totalAvailSum = 0;
        $hasAnyQuota = false;

        foreach ($rows as $row) {
            $cCode = trim((string) ($row->clinic_code ?? ''));
            $cName = trim((string) ($row->clinic_name ?? ''));
            if ($cName === '') {
                $cName = $cCode !== '' ? $cCode : self::LABEL_UNSPEC_CLINIC;
            }
            $dCode = trim((string) ($row->depcode ?? ''));
            $dName = trim((string) ($row->dep_name ?? ''));

            $booked = max(0, (int) ($row->booked_count ?? 0));
            $slotTotal = max(0, (int) ($row->slot_total ?? 0));
            $remaining = max(0, (int) ($row->remaining_count ?? 0));
            $totalBooked += $booked;

            $quotaLimit = null;
            $availableSlots = null;
            $utilizationPct = null;

            if ($slotTotal > 0) {
                $hasAnyQuota = true;
                $quotaLimit = $slotTotal;
                $availableSlots = max(0, $remaining);
                $totalQuotaSum += $quotaLimit;
                $totalAvailSum += $availableSlots;
                $usedForPct = max($booked, $quotaLimit - $availableSlots);
                $utilizationPct = round(($usedForPct / $quotaLimit) * 100, 1);
            }

            $detail = $slotDetails[$cCode] ?? [
                'morning' => 0,
                'afternoon' => 0,
                'grouped_hourly' => false,
                'time_slots' => [],
            ];
            $sumInfo = $summaryMap[$cCode] ?? ['interval_summary' => '', 'summary_limit' => null];
            $windows = $scheduleWindowsMap[$cCode] ?? [];
            $status = $this->classifyStatus($isHoliday, $booked, $quotaLimit, $utilizationPct, $availableSlots);

            $items[] = [
                'clinic_code' => $cCode,
                'clinic_name' => $cName,
                'depcode' => $dCode,
                'dep_name' => $dName,
                'interval_summary' => $sumInfo['interval_summary'],
                'booked_count' => $booked,
                'morning_count' => $detail['morning'],
                'afternoon_count' => $detail['afternoon'],
                'quota_limit' => $quotaLimit,
                'available_slots' => $availableSlots,
                'utilization_pct' => $utilizationPct,
                'status' => $status,
                'schedule_windows' => $windows,
                'slots_grouped_hourly' => $detail['grouped_hourly'],
                'time_slots' => $detail['time_slots'],
            ];
        }

        return [
            'ok' => true,
            'date' => $dateIso,
            'date_th' => $this->formatThaiDateLabel($year, $month, $day),
            'is_holiday' => $isHoliday,
            'holiday_name' => $holidayName,
            'quota_available_in_hosxp' => $hasAnyQuota,
            'summary' => [
                'total_booked' => $totalBooked,
                'total_quota' => $hasAnyQuota ? $totalQuotaSum : null,
                'available_slots' => $hasAnyQuota ? $totalAvailSum : null,
            ],
            'items' => $items,
        ];
    }

    /**
     * Fetch interval_summary_text and total_limit from HOSxP opd_qs_slot_summary (Zero-PII, Read-Only).
     *
     * @return array<string, array{interval_summary: string, summary_limit: ?int}>
     */
    private function fetchSlotSummaryMap(string $dateIso, string $clinicFilter): array
    {
        $cols = $this->getTableColumns('opd_qs_slot_summary');
        if ($cols === []
            || !in_array('schedule_date', $cols, true)
            || !in_array('doctor_code', $cols, true)
            || !in_array('interval_summary_text', $cols, true)
        ) {
            return [];
        }

        $hasLimit = in_array('total_limit', $cols, true);
        $hasTmplType = in_array('opd_qs_schedule_tmpl_type_id', $cols, true);
        $limitSql = $hasLimit ? 'COALESCE(MAX(COALESCE(ss.total_limit, 0)), 0) AS summary_limit' : 'NULL AS summary_limit';

        $bindings = ['target_date' => $dateIso];
        $extraWhere = '';
        if ($this->scheduleTmplTypeId !== null && $hasTmplType) {
            $extraWhere .= ' AND ss.opd_qs_schedule_tmpl_type_id = :tmpl_type_id';
            $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
        }
        if ($clinicFilter !== '') {
            $extraWhere .= " AND BTRIM(COALESCE(ss.doctor_code::text, '')) = :filter_clinic";
            $bindings['filter_clinic'] = $clinicFilter;
        }

        try {
            $sql = "
                SELECT BTRIM(COALESCE(ss.doctor_code::text, '')) AS clinic_code,
                       STRING_AGG(DISTINCT NULLIF(BTRIM(COALESCE(ss.interval_summary_text::text, '')), ''), ', ') AS interval_summary,
                       {$limitSql}
                FROM opd_qs_slot_summary ss
                WHERE ss.schedule_date::date = CAST(:target_date AS date)
                  {$extraWhere}
                GROUP BY 1
                LIMIT 300
            ";
            $rows = DB::connection($this->connection)->select($sql, $bindings);
            $map = [];
            foreach ($rows as $row) {
                $code = trim((string) ($row->clinic_code ?? ''));
                if ($code === '') {
                    continue;
                }
                $lim = is_numeric($row->summary_limit ?? null) && (int) $row->summary_limit > 0
                    ? (int) $row->summary_limit
                    : null;
                $map[$code] = [
                    'interval_summary' => trim((string) ($row->interval_summary ?? '')),
                    'summary_limit' => $lim,
                ];
            }

            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Build HOSxP-style schedule window rows (e.g. 08:00 - 15:00: booked 4/20, avail 16; 08:30 - 15:00: booked 40/40, avail 0).
     *
     * @param array<string, array{interval_summary: string, summary_limit: ?int}> $summaryMap
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function fetchScheduleWindows(
        string $dateIso,
        string $clinicFilter,
        string $depFilter,
        bool $isHoliday,
        array $summaryMap
    ): array {
        $result = [];
        $schedHasDirectTime = false;

        // Strategy A: Read exact schedule rows from opd_queue_schedule (with direct time columns or interval_summary pairing)
        $schedCols = $this->getTableColumns('opd_queue_schedule');
        if ($this->hasQueueScheduleColumns($schedCols)) {
            $startCol = $this->firstMatchingColumn($schedCols, ['start_time', 'begin_time', 'from_time', 'open_time', 'slot_start_time', 'time_start']);
            $finishCol = $this->firstMatchingColumn($schedCols, ['finish_time', 'end_time', 'to_time', 'close_time', 'slot_finish_time', 'time_end']);
            $schedHasDirectTime = ($startCol !== null);
            $idCol = $this->firstMatchingColumn($schedCols, ['opd_queue_schedule_id', 'schedule_id', 'id']);
            $hasDesc = in_array('description_name', $schedCols, true);
            $hasDepCol = in_array('depcode', $schedCols, true);
            $tmplFilter = $this->buildQueueScheduleTmplFilter($schedCols);

            $startSql = $startCol !== null
                ? "SUBSTRING(BTRIM(COALESCE(s.{$startCol}::text, '')), 1, 5)"
                : "''";
            $finishSql = $finishCol !== null
                ? "SUBSTRING(BTRIM(COALESCE(s.{$finishCol}::text, '')), 1, 5)"
                : "''";
            $descSql = $hasDesc ? "BTRIM(COALESCE(s.description_name::text, ''))" : "''";
            $orderSql = $startCol !== null
                ? "clinic_code ASC, start_hm ASC, finish_hm ASC"
                : ($idCol !== null ? "clinic_code ASC, s.{$idCol} ASC" : "clinic_code ASC");

            $bindings = ['target_date' => $dateIso];
            $extraWhere = '';
            if ($tmplFilter['has_binding']) {
                $extraWhere .= $tmplFilter['clause'];
                $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
            }
            if ($clinicFilter !== '') {
                $extraWhere .= " AND BTRIM(COALESCE(s.doctor_code::text, '')) = :filter_clinic";
                $bindings['filter_clinic'] = $clinicFilter;
            }
            if ($depFilter !== '' && $hasDepCol) {
                $extraWhere .= " AND BTRIM(COALESCE(s.depcode::text, '')) = :filter_depcode";
                $bindings['filter_depcode'] = $depFilter;
            }

            $buildWinSql = static function (string $whereClause) use ($startSql, $finishSql, $descSql, $orderSql): string {
                return "
                    SELECT BTRIM(COALESCE(s.doctor_code::text, '')) AS clinic_code,
                           {$startSql} AS start_hm,
                           {$finishSql} AS finish_hm,
                           {$descSql} AS desc_label,
                           COALESCE(s.slot_count, 0) AS slot_total,
                           COALESCE(s.confirm_count, 0) AS booked_count,
                           COALESCE(s.available_count, 0) AS remaining_count
                    FROM opd_queue_schedule s
                    WHERE s.schedule_date::date = CAST(:target_date AS date)
                      {$whereClause}
                    ORDER BY {$orderSql}
                    LIMIT 1000
                ";
            };

            try {
                $rows = DB::connection($this->connection)->select($buildWinSql($extraWhere), $bindings);
                if ($rows === [] && $tmplFilter['has_binding']) {
                    $fbBindings = $bindings;
                    unset($fbBindings['tmpl_type_id']);
                    $fbWhere = str_replace($tmplFilter['clause'], '', $extraWhere);
                    $rows = DB::connection($this->connection)->select($buildWinSql($fbWhere), $fbBindings);
                }

                $rowsByClinic = [];
                foreach ($rows as $row) {
                    $cCode = trim((string) ($row->clinic_code ?? ''));
                    if ($cCode === '') {
                        continue;
                    }
                    $rowsByClinic[$cCode][] = $row;
                }

                foreach ($rowsByClinic as $cCode => $cRows) {
                    $summaryText = (string) ($summaryMap[$cCode]['interval_summary'] ?? '');
                    $summaryIntervals = array_values(array_filter(array_map('trim', explode(',', $summaryText)), static fn ($v) => $v !== ''));
                    $hasRealTimes = ($startCol !== null);

                    foreach ($cRows as $idx => $r) {
                        $sHm = trim((string) ($r->start_hm ?? ''));
                        $fHm = trim((string) ($r->finish_hm ?? ''));
                        $desc = trim((string) ($r->desc_label ?? ''));
                        $slotTotal = max(0, (int) ($r->slot_total ?? 0));
                        $booked = max(0, (int) ($r->booked_count ?? 0));
                        $avail = max(0, (int) ($r->remaining_count ?? 0));
                        if ($slotTotal <= 0 && $booked <= 0) {
                            continue;
                        }

                        if ($hasRealTimes && $sHm !== '') {
                            $timeLabel = ($fHm !== '' && $fHm !== $sHm) ? ($sHm . ' - ' . $fHm) : $sHm;
                        } elseif (isset($summaryIntervals[$idx])) {
                            $timeLabel = $summaryIntervals[$idx];
                        } elseif (count($cRows) === 1 && $summaryText !== '') {
                            $timeLabel = $summaryText;
                        } elseif ($desc !== '') {
                            $timeLabel = $desc;
                        } else {
                            $timeLabel = '#' . ($idx + 1);
                        }

                        $used = $slotTotal > 0 ? max($booked, $slotTotal - $avail) : $booked;
                        $pct = $slotTotal > 0 ? round(($used / $slotTotal) * 100, 1) : 0.0;
                        $st = $this->classifyStatus($isHoliday, $booked, $slotTotal > 0 ? $slotTotal : null, $pct, $slotTotal > 0 ? $avail : null);

                        $result[$cCode][] = [
                            'seq' => $idx + 1,
                            'time_label' => $timeLabel,
                            'queue_range' => '',
                            'slot_minutes' => null,
                            'description' => $desc,
                            'slot_total' => $slotTotal,
                            'booked_count' => $booked,
                            'available_count' => $avail,
                            'utilization_pct' => $pct,
                            'status' => $st,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Fall through to Strategy B
            }
        }

        // Strategy B: If opd_queue_schedule lacked direct time columns, derive exact parent windows from opd_qs_slot FK
        $slotCols = $this->getTableColumns('opd_qs_slot');
        $fkCol = $this->firstMatchingColumn($slotCols, [
            'opd_queue_schedule_id',
            'opd_queue_slot_schedule_id',
            'opd_qs_schedule_id',
            'opd_qs_slot_summary_detail_id',
            'opd_qs_schedule_tmpl_detail_id',
            'opd_qs_slot_detail_id',
            'opd_qs_slot_group_id',
        ]);

        if ($fkCol !== null
            && in_array('schedule_date', $slotCols, true)
            && in_array('doctor_code', $slotCols, true)
            && in_array('start_time', $slotCols, true)
        ) {
            $busyParts = [];
            if (in_array('slot_busy', $slotCols, true)) {
                $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_busy::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
            }
            if (in_array('slot_register', $slotCols, true)) {
                $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_register::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
            }
            if ($busyParts !== []) {
                $occupiedCond = '(' . implode(' OR ', $busyParts) . ')';
                $hasFinish = in_array('finish_time', $slotCols, true);
                $finishSql = $hasFinish
                    ? "SUBSTRING(BTRIM(COALESCE(MAX(q.finish_time)::text, '')), 1, 5)"
                    : "SUBSTRING(BTRIM(COALESCE(MAX(q.start_time)::text, '')), 1, 5)";
                $hasQueueNo = in_array('queue_slot_number', $slotCols, true);
                $hasQueueInt = in_array('queue_slot_number_int', $slotCols, true);
                $qOrderAsc = $hasQueueInt ? 'COALESCE(q.queue_slot_number_int, 0) ASC, q.start_time ASC' : 'q.start_time ASC';
                $qOrderDesc = $hasQueueInt ? 'COALESCE(q.queue_slot_number_int, 0) DESC, q.start_time DESC' : 'q.start_time DESC';
                $firstQueueSql = $hasQueueNo
                    ? "(ARRAY_AGG(NULLIF(BTRIM(q.queue_slot_number::text), '') ORDER BY {$qOrderAsc}) FILTER (WHERE NULLIF(BTRIM(q.queue_slot_number::text), '') IS NOT NULL))[1] AS first_queue_no"
                    : "'' AS first_queue_no";
                $lastQueueSql = $hasQueueNo
                    ? "(ARRAY_AGG(NULLIF(BTRIM(q.queue_slot_number::text), '') ORDER BY {$qOrderDesc}) FILTER (WHERE NULLIF(BTRIM(q.queue_slot_number::text), '') IS NOT NULL))[1] AS last_queue_no"
                    : "'' AS last_queue_no";
                $avgSecSql = in_array('time_second', $slotCols, true)
                    ? 'COALESCE(ROUND(AVG(NULLIF(q.time_second, 0))), 0) AS avg_time_sec'
                    : '0 AS avg_time_sec';
                $hasTmplType = in_array('opd_qs_schedule_tmpl_type_id', $slotCols, true);

                $bindings = ['target_date' => $dateIso];
                $extraWhere = '';
                if ($this->scheduleTmplTypeId !== null && $hasTmplType) {
                    $extraWhere .= ' AND q.opd_qs_schedule_tmpl_type_id = :tmpl_type_id';
                    $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
                }
                if ($clinicFilter !== '') {
                    $extraWhere .= " AND BTRIM(COALESCE(q.doctor_code::text, '')) = :filter_clinic";
                    $bindings['filter_clinic'] = $clinicFilter;
                }

                try {
                    $sql = "
                        SELECT BTRIM(COALESCE(q.doctor_code::text, '')) AS clinic_code,
                               q.{$fkCol} AS group_id,
                               SUBSTRING(BTRIM(COALESCE(MIN(q.start_time)::text, '')), 1, 5) AS start_hm,
                               {$finishSql} AS finish_hm,
                               {$firstQueueSql},
                               {$lastQueueSql},
                               {$avgSecSql},
                               COUNT(*) AS slot_total,
                               SUM(CASE WHEN {$occupiedCond} THEN 1 ELSE 0 END) AS booked_count
                        FROM opd_qs_slot q
                        WHERE q.schedule_date::date = CAST(:target_date AS date)
                          AND q.{$fkCol} IS NOT NULL
                          {$extraWhere}
                        GROUP BY 1, 2
                        ORDER BY 1 ASC, start_hm ASC, finish_hm ASC, group_id ASC
                        LIMIT 1000
                    ";
                    $rows = DB::connection($this->connection)->select($sql, $bindings);
                    $fkResult = [];
                    foreach ($rows as $row) {
                        $cCode = trim((string) ($row->clinic_code ?? ''));
                        if ($cCode === '') {
                            continue;
                        }
                        $sHm = trim((string) ($row->start_hm ?? ''));
                        $fHm = trim((string) ($row->finish_hm ?? ''));
                        $firstQ = trim((string) ($row->first_queue_no ?? ''));
                        $lastQ = trim((string) ($row->last_queue_no ?? ''));
                        $queueRange = '';
                        if ($firstQ !== '' && $lastQ !== '' && $firstQ !== $lastQ) {
                            $queueRange = $firstQ . '-' . $lastQ;
                        } elseif ($firstQ !== '') {
                            $queueRange = $firstQ;
                        }
                        $avgSec = max(0, (int) ($row->avg_time_sec ?? 0));
                        $slotMinutes = $avgSec > 0 ? max(1, (int) round($avgSec / 60)) : null;

                        $slotTotal = max(0, (int) ($row->slot_total ?? 0));
                        $booked = max(0, (int) ($row->booked_count ?? 0));
                        $avail = max(0, $slotTotal - $booked);
                        $pct = $slotTotal > 0 ? round(($booked / $slotTotal) * 100, 1) : 0.0;
                        $st = $this->classifyStatus($isHoliday, $booked, $slotTotal > 0 ? $slotTotal : null, $pct, $avail);
                        $label = ($sHm !== '' && $fHm !== '' && $fHm !== $sHm) ? ($sHm . ' - ' . $fHm) : ($sHm !== '' ? $sHm : '-');

                        $fkResult[$cCode][] = [
                            'seq' => count($fkResult[$cCode] ?? []) + 1,
                            'time_label' => $label,
                            'queue_range' => $queueRange,
                            'slot_minutes' => $slotMinutes,
                            'description' => '',
                            'slot_total' => $slotTotal,
                            'booked_count' => $booked,
                            'available_count' => $avail,
                            'utilization_pct' => $pct,
                            'status' => $st,
                        ];
                    }

                    // Prefer Strategy B per clinic when opd_qs_slot provides exact FK windows & queue_range
                    foreach ($fkResult as $cCode => $fkWins) {
                        $aHasTime = isset($result[$cCode][0]['time_label'])
                            && preg_match('/^\d{2}:\d{2}/', (string) $result[$cCode][0]['time_label']);
                        if (!isset($result[$cCode]) || !$schedHasDirectTime || !$aHasTime || count($fkWins) >= count($result[$cCode])) {
                            $result[$cCode] = $fkWins;
                        }
                    }
                } catch (\Throwable $e) {
                    // Ignore optional Strategy B failure
                }
            }
        }

        return $result;
    }

    /**
     * Zero-PII per-clinic time-slot breakdown + morning/afternoon split from opd_qs_slot.
     * Auto-buckets into 1-hour windows if a clinic has more than 16 micro time intervals.
     *
     * @return array<string, array{morning: int, afternoon: int, grouped_hourly: bool, time_slots: array<int, array<string, mixed>>}>
     */
    private function fetchClinicSlotDetails(string $dateIso, string $clinicFilter, bool $isHoliday): array
    {
        $cols = $this->getTableColumns('opd_qs_slot');
        if ($cols === []
            || !in_array('schedule_date', $cols, true)
            || !in_array('doctor_code', $cols, true)
            || !in_array('start_time', $cols, true)
        ) {
            return [];
        }

        $busyParts = [];
        if (in_array('slot_busy', $cols, true)) {
            $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_busy::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
        }
        if (in_array('slot_register', $cols, true)) {
            $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_register::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
        }
        if ($busyParts === []) {
            return [];
        }

        $occupiedCond = '(' . implode(' OR ', $busyParts) . ')';
        $hasFinishTime = in_array('finish_time', $cols, true);
        $startHmExpr = "SUBSTRING(BTRIM(COALESCE(q.start_time::text, '')), 1, 5)";
        $finishHmExpr = $hasFinishTime
            ? "SUBSTRING(BTRIM(COALESCE(q.finish_time::text, '')), 1, 5)"
            : "''";

        $slotTypeCols = $this->getTableColumns('opd_queue_slot_type');
        $hasSlotType = in_array('opd_queue_slot_type_id', $cols, true)
            && in_array('opd_queue_slot_type_id', $slotTypeCols, true)
            && in_array('opd_queue_slot_type_name', $slotTypeCols, true);
        $slotTypeJoinSql = $hasSlotType
            ? 'LEFT JOIN opd_queue_slot_type t ON t.opd_queue_slot_type_id = q.opd_queue_slot_type_id'
            : '';
        $slotTypeExpr = $hasSlotType
            ? "COALESCE(NULLIF(BTRIM(t.opd_queue_slot_type_name::text), ''), '')"
            : "''";

        $hasTmplTypeCol = in_array('opd_qs_schedule_tmpl_type_id', $cols, true);
        $bindings = ['target_date' => $dateIso];
        $extraWhere = '';
        if ($this->scheduleTmplTypeId !== null && $hasTmplTypeCol) {
            $extraWhere .= ' AND q.opd_qs_schedule_tmpl_type_id = :tmpl_type_id';
            $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
        }
        if ($clinicFilter !== '') {
            $extraWhere .= " AND BTRIM(COALESCE(q.doctor_code::text, '')) = :filter_clinic";
            $bindings['filter_clinic'] = $clinicFilter;
        }

        $buildSlotSql = static function (string $whereClause) use (
            $startHmExpr,
            $finishHmExpr,
            $slotTypeExpr,
            $occupiedCond,
            $slotTypeJoinSql
        ): string {
            return "
                SELECT BTRIM(COALESCE(q.doctor_code::text, '')) AS clinic_code,
                       {$startHmExpr} AS start_hm,
                       {$finishHmExpr} AS finish_hm,
                       {$slotTypeExpr} AS slot_type_name,
                       COUNT(*) AS slot_total,
                       SUM(CASE WHEN {$occupiedCond} THEN 1 ELSE 0 END) AS booked_count
                FROM opd_qs_slot q
                {$slotTypeJoinSql}
                WHERE q.schedule_date::date = CAST(:target_date AS date)
                  {$whereClause}
                GROUP BY 1, 2, 3, 4
                ORDER BY 1 ASC, 2 ASC, 3 ASC, 4 ASC
                LIMIT 3000
            ";
        };

        try {
            $rows = DB::connection($this->connection)->select($buildSlotSql($extraWhere), $bindings);
            if ($rows === [] && $this->scheduleTmplTypeId !== null && $hasTmplTypeCol) {
                $fbBindings = $bindings;
                unset($fbBindings['tmpl_type_id']);
                $fbWhere = str_replace(' AND q.opd_qs_schedule_tmpl_type_id = :tmpl_type_id', '', $extraWhere);
                $rows = DB::connection($this->connection)->select($buildSlotSql($fbWhere), $fbBindings);
            }
        } catch (\Throwable $e) {
            return [];
        }

        $rawByClinic = [];
        foreach ($rows as $row) {
            $cCode = trim((string) ($row->clinic_code ?? ''));
            if ($cCode === '') {
                continue;
            }
            $startHm = trim((string) ($row->start_hm ?? ''));
            $finishHm = trim((string) ($row->finish_hm ?? ''));
            $typeName = trim((string) ($row->slot_type_name ?? ''));
            $slotTotal = max(0, (int) ($row->slot_total ?? 0));
            $booked = max(0, (int) ($row->booked_count ?? 0));
            if ($slotTotal <= 0) {
                continue;
            }
            $rawByClinic[$cCode][] = [
                'start_hm' => $startHm,
                'finish_hm' => $finishHm,
                'slot_type_name' => $typeName,
                'slot_total' => $slotTotal,
                'booked_count' => $booked,
            ];
        }

        $result = [];
        foreach ($rawByClinic as $cCode => $entries) {
            $morning = 0;
            $afternoon = 0;
            foreach ($entries as $e) {
                $hour = $this->parseHourFromHm($e['start_hm']);
                if ($hour >= 12) {
                    $afternoon += $e['booked_count'];
                } else {
                    $morning += $e['booked_count'];
                }
            }

            $groupedHourly = count($entries) > 16;
            $finalEntries = [];

            if ($groupedHourly) {
                $buckets = [];
                foreach ($entries as $e) {
                    $hour = $this->parseHourFromHm($e['start_hm']);
                    $nextHour = min(23, $hour + 1);
                    $label = sprintf('%02d:00-%02d:00', $hour, $nextHour);
                    $key = sprintf('%02d|%s', $hour, $e['slot_type_name']);
                    if (!isset($buckets[$key])) {
                        $buckets[$key] = [
                            'sort_key' => $key,
                            'time_label' => $label,
                            'period' => $hour >= 12 ? 'afternoon' : 'morning',
                            'slot_type_name' => $e['slot_type_name'],
                            'slot_total' => 0,
                            'booked_count' => 0,
                        ];
                    }
                    $buckets[$key]['slot_total'] += $e['slot_total'];
                    $buckets[$key]['booked_count'] += $e['booked_count'];
                }
                ksort($buckets);
                $finalEntries = array_values($buckets);
            } else {
                foreach ($entries as $e) {
                    $hour = $this->parseHourFromHm($e['start_hm']);
                    $s = $e['start_hm'] !== '' ? $e['start_hm'] : '08:00';
                    $f = $e['finish_hm'];
                    $label = ($f !== '' && $f !== $s) ? ($s . '-' . $f) : $s;
                    $finalEntries[] = [
                        'time_label' => $label,
                        'period' => $hour >= 12 ? 'afternoon' : 'morning',
                        'slot_type_name' => $e['slot_type_name'],
                        'slot_total' => $e['slot_total'],
                        'booked_count' => $e['booked_count'],
                    ];
                }
            }

            $timeSlots = [];
            foreach ($finalEntries as $fe) {
                $stTotal = max(0, (int) $fe['slot_total']);
                $stBooked = max(0, (int) $fe['booked_count']);
                $stAvail = max(0, $stTotal - $stBooked);
                $stPct = $stTotal > 0 ? round(($stBooked / $stTotal) * 100, 1) : 0.0;
                $stStatus = $this->classifyStatus($isHoliday, $stBooked, $stTotal, $stPct, $stAvail);

                $timeSlots[] = [
                    'time_label' => (string) $fe['time_label'],
                    'period' => (string) $fe['period'],
                    'slot_type_name' => (string) $fe['slot_type_name'],
                    'slot_total' => $stTotal,
                    'booked_count' => $stBooked,
                    'available_count' => $stAvail,
                    'utilization_pct' => $stPct,
                    'status' => $stStatus,
                ];
            }

            $result[$cCode] = [
                'morning' => $morning,
                'afternoon' => $afternoon,
                'grouped_hourly' => $groupedHourly,
                'time_slots' => $timeSlots,
            ];
        }

        return $result;
    }

    private function parseHourFromHm(string $hm): int
    {
        if (preg_match('/^(\d{2})/', $hm, $m)) {
            $h = (int) $m[1];
            if ($h >= 0 && $h <= 23) {
                return $h;
            }
        }

        return 8;
    }

    /**
     * Secondary monthly calendar query from opd_qs_slot when opd_queue_schedule has no rows for the month.
     *
     * @return array<string, mixed>|null
     */
    private function tryMonthlyFromQsSlot(
        string $yearMonth,
        int $year,
        int $month,
        int $daysInMonth,
        string $startIso,
        string $endIso,
        string $clinicFilter,
        string $depFilter,
        DateTimeZone $tz
    ): ?array {
        if ($depFilter !== '') {
            return null;
        }

        $cols = $this->getTableColumns('opd_qs_slot');
        if ($cols === []
            || !in_array('schedule_date', $cols, true)
            || !in_array('doctor_code', $cols, true)
        ) {
            return null;
        }

        $busyParts = [];
        if (in_array('slot_busy', $cols, true)) {
            $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_busy::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
        }
        if (in_array('slot_register', $cols, true)) {
            $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_register::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
        }
        if ($busyParts === []) {
            return null;
        }

        $takenCond = '(' . implode(' OR ', $busyParts) . ')';
        $hasTmplTypeCol = in_array('opd_qs_schedule_tmpl_type_id', $cols, true);
        $bindings = [
            'start_date' => $startIso,
            'end_date' => $endIso,
        ];
        $extraWhere = '';
        if ($this->scheduleTmplTypeId !== null && $hasTmplTypeCol) {
            $extraWhere .= ' AND q.opd_qs_schedule_tmpl_type_id = :tmpl_type_id';
            $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
        }
        if ($clinicFilter !== '') {
            $extraWhere .= " AND BTRIM(COALESCE(q.doctor_code::text, '')) = :filter_clinic";
            $bindings['filter_clinic'] = $clinicFilter;
        }

        try {
            $sql = "
                WITH clinic_daily AS (
                    SELECT TO_CHAR(q.schedule_date::date, 'YYYY-MM-DD') AS appt_date,
                           BTRIM(COALESCE(q.doctor_code::text, '')) AS clinic_code,
                           COUNT(*) AS c_slot_total,
                           SUM(CASE WHEN {$takenCond} THEN 1 ELSE 0 END) AS c_booked
                    FROM opd_qs_slot q
                    WHERE q.schedule_date::date >= CAST(:start_date AS date)
                      AND q.schedule_date::date <= CAST(:end_date AS date)
                      {$extraWhere}
                    GROUP BY 1, 2
                )
                SELECT appt_date,
                       COUNT(*) AS clinic_count,
                       SUM(CASE WHEN c_slot_total > 0 AND c_booked >= c_slot_total THEN 1 ELSE 0 END) AS full_clinics_count,
                       COALESCE(SUM(c_slot_total), 0) AS slot_total,
                       COALESCE(SUM(c_booked), 0) AS booked_count
                FROM clinic_daily
                GROUP BY 1
                ORDER BY 1 ASC
            ";
            $rows = DB::connection($this->connection)->select($sql, $bindings);
        } catch (\Throwable $e) {
            return null;
        }

        if ($rows === []) {
            return null;
        }

        $holidays = $this->fetchHolidays($startIso, $endIso);
        $byDate = [];
        foreach ($rows as $row) {
            $d = trim((string) ($row->appt_date ?? ''));
            if ($d === '') {
                continue;
            }
            $slotTotal = max(0, (int) ($row->slot_total ?? 0));
            $booked = max(0, (int) ($row->booked_count ?? 0));
            $byDate[$d] = [
                'clinic_count' => max(0, (int) ($row->clinic_count ?? 0)),
                'full_clinics_count' => max(0, (int) ($row->full_clinics_count ?? 0)),
                'slot_total' => $slotTotal,
                'booked' => $booked,
                'remaining' => max(0, $slotTotal - $booked),
            ];
        }

        $days = [];
        $totalBooked = 0;
        $totalQuotaSum = 0;
        $totalAvailSum = 0;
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

            $rec = $byDate[$dateIso] ?? null;
            $booked = $rec !== null ? $rec['booked'] : 0;
            $slotTotal = $rec !== null ? $rec['slot_total'] : 0;
            $remaining = $rec !== null ? $rec['remaining'] : 0;
            $clinicsCount = $rec !== null ? $rec['clinic_count'] : 0;
            $fullClinicsCount = $rec !== null ? $rec['full_clinics_count'] : 0;
            $totalBooked += $booked;

            $quotaLimit = null;
            $availableSlots = null;
            $utilizationPct = null;

            if ($slotTotal > 0) {
                $hasAnyQuota = true;
                $quotaLimit = $slotTotal;
                $availableSlots = $remaining;
                $totalQuotaSum += $quotaLimit;
                $totalAvailSum += $availableSlots;
                $utilizationPct = round(($booked / $quotaLimit) * 100, 1);
            }

            $status = $this->classifyStatus($isHoliday, $booked, $quotaLimit, $utilizationPct, $availableSlots);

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
                'clinics_count' => $clinicsCount,
                'full_clinics_count' => $fullClinicsCount,
                'status' => $status,
            ];
        }

        return [
            'ok' => true,
            'month' => $yearMonth,
            'month_label_th' => $this->formatThaiMonthLabel($year, $month),
            'quota_available_in_hosxp' => $hasAnyQuota,
            'quota_source_note' => $hasAnyQuota ? self::LABEL_QUOTA_SLOT : self::LABEL_QUOTA_NO,
            'summary' => [
                'total_booked' => $totalBooked,
                'total_quota' => $hasAnyQuota ? $totalQuotaSum : null,
                'available_slots' => $hasAnyQuota ? $totalAvailSum : null,
                'days_full' => $daysFull,
                'days_near_full' => $daysNearFull,
                'days_available' => $daysAvailable,
                'days_holiday' => $daysHoliday,
            ],
            'days' => $days,
        ];
    }

    /**
     * Secondary day breakdown query from opd_qs_slot when opd_queue_schedule has no rows for the day.
     *
     * @return array<string, mixed>|null
     */
    private function tryDayBreakdownFromQsSlot(
        string $dateIso,
        int $year,
        int $month,
        int $day,
        string $clinicFilter,
        string $depFilter
    ): ?array {
        if ($depFilter !== '') {
            return null;
        }

        $cols = $this->getTableColumns('opd_qs_slot');
        if ($cols === []
            || !in_array('schedule_date', $cols, true)
            || !in_array('doctor_code', $cols, true)
        ) {
            return null;
        }

        $busyParts = [];
        if (in_array('slot_busy', $cols, true)) {
            $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_busy::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
        }
        if (in_array('slot_register', $cols, true)) {
            $busyParts[] = "UPPER(BTRIM(COALESCE(q.slot_register::text, ''))) IN ('Y', '1', 'T', 'TRUE')";
        }
        if ($busyParts === []) {
            return null;
        }

        $takenCond = '(' . implode(' OR ', $busyParts) . ')';
        $hasTime = in_array('start_time', $cols, true);
        $timeExpr = $hasTime ? "BTRIM(COALESCE(q.start_time::text, ''))" : "'08:00:00'";
        $afternoonCond = "SUBSTRING(COALESCE(NULLIF({$timeExpr}, ''), '08:00:00'), 1, 2) ~ '^[0-9]{2}$' "
            . "AND CAST(SUBSTRING(COALESCE(NULLIF({$timeExpr}, ''), '08:00:00'), 1, 2) AS INTEGER) >= 12";

        $clinicCols = $this->getTableColumns('clinic');
        $hasClinicMaster = in_array('clinic', $clinicCols, true) && in_array('name', $clinicCols, true);
        $codeExpr = "BTRIM(COALESCE(q.doctor_code::text, ''))";
        $clinicJoinSql = $hasClinicMaster ? "LEFT JOIN clinic c ON BTRIM(c.clinic::text) = {$codeExpr}" : '';
        $clinicNameExpr = $hasClinicMaster ? "COALESCE(NULLIF(BTRIM(c.name::text), ''), {$codeExpr})" : $codeExpr;

        $bindings = ['target_date' => $dateIso];
        $extraWhere = '';
        if ($this->scheduleTmplTypeId !== null && in_array('opd_qs_schedule_tmpl_type_id', $cols, true)) {
            $extraWhere .= ' AND q.opd_qs_schedule_tmpl_type_id = :tmpl_type_id';
            $bindings['tmpl_type_id'] = $this->scheduleTmplTypeId;
        }
        if ($clinicFilter !== '') {
            $extraWhere .= " AND {$codeExpr} = :filter_clinic";
            $bindings['filter_clinic'] = $clinicFilter;
        }

        try {
            $sql = "
                SELECT {$codeExpr} AS clinic_code,
                       {$clinicNameExpr} AS clinic_name,
                       COUNT(*) AS slot_total,
                       SUM(CASE WHEN {$takenCond} THEN 1 ELSE 0 END) AS booked_count,
                       SUM(CASE WHEN {$takenCond} AND NOT ({$afternoonCond}) THEN 1 ELSE 0 END) AS morning_count,
                       SUM(CASE WHEN {$takenCond} AND ({$afternoonCond}) THEN 1 ELSE 0 END) AS afternoon_count
                FROM opd_qs_slot q
                {$clinicJoinSql}
                WHERE q.schedule_date::date = CAST(:target_date AS date)
                  {$extraWhere}
                GROUP BY 1, 2
                ORDER BY booked_count DESC, slot_total DESC, clinic_code ASC
                LIMIT 300
            ";
            $rows = DB::connection($this->connection)->select($sql, $bindings);
        } catch (\Throwable $e) {
            return null;
        }

        if ($rows === []) {
            return null;
        }

        $holidays = $this->fetchHolidays($dateIso, $dateIso);
        $isHoliday = array_key_exists($dateIso, $holidays);
        $holidayName = $isHoliday ? $holidays[$dateIso] : null;
        $summaryMap = $this->fetchSlotSummaryMap($dateIso, $clinicFilter);
        $scheduleWindowsMap = $this->fetchScheduleWindows($dateIso, $clinicFilter, $depFilter, $isHoliday, $summaryMap);
        $slotDetails = $this->fetchClinicSlotDetails($dateIso, $clinicFilter, $isHoliday);

        $items = [];
        $totalBooked = 0;
        $totalQuotaSum = 0;
        $totalAvailSum = 0;
        $hasAnyQuota = false;

        foreach ($rows as $row) {
            $cCode = trim((string) ($row->clinic_code ?? ''));
            $cName = trim((string) ($row->clinic_name ?? ''));
            if ($cName === '') {
                $cName = $cCode !== '' ? $cCode : self::LABEL_UNSPEC_CLINIC;
            }
            $slotTotal = max(0, (int) ($row->slot_total ?? 0));
            $booked = max(0, (int) ($row->booked_count ?? 0));
            $morning = $hasTime ? max(0, (int) ($row->morning_count ?? 0)) : 0;
            $afternoon = $hasTime ? max(0, (int) ($row->afternoon_count ?? 0)) : 0;
            $totalBooked += $booked;

            $quotaLimit = $slotTotal > 0 ? $slotTotal : null;
            $availableSlots = $quotaLimit !== null ? max(0, $quotaLimit - $booked) : null;
            $utilizationPct = $quotaLimit !== null ? round(($booked / $quotaLimit) * 100, 1) : null;
            if ($quotaLimit !== null) {
                $hasAnyQuota = true;
                $totalQuotaSum += $quotaLimit;
                $totalAvailSum += $availableSlots;
            }

            $detail = $slotDetails[$cCode] ?? [
                'grouped_hourly' => false,
                'time_slots' => [],
            ];
            $sumInfo = $summaryMap[$cCode] ?? ['interval_summary' => '', 'summary_limit' => null];
            $windows = $scheduleWindowsMap[$cCode] ?? [];
            $status = $this->classifyStatus($isHoliday, $booked, $quotaLimit, $utilizationPct, $availableSlots);

            $items[] = [
                'clinic_code' => $cCode,
                'clinic_name' => $cName,
                'depcode' => '',
                'dep_name' => '',
                'interval_summary' => $sumInfo['interval_summary'],
                'booked_count' => $booked,
                'morning_count' => $morning,
                'afternoon_count' => $afternoon,
                'quota_limit' => $quotaLimit,
                'available_slots' => $availableSlots,
                'utilization_pct' => $utilizationPct,
                'status' => $status,
                'schedule_windows' => $windows,
                'slots_grouped_hourly' => $detail['grouped_hourly'],
                'time_slots' => $detail['time_slots'],
            ];
        }

        return [
            'ok' => true,
            'date' => $dateIso,
            'date_th' => $this->formatThaiDateLabel($year, $month, $day),
            'is_holiday' => $isHoliday,
            'holiday_name' => $holidayName,
            'quota_available_in_hosxp' => $hasAnyQuota,
            'summary' => [
                'total_booked' => $totalBooked,
                'total_quota' => $hasAnyQuota ? $totalQuotaSum : null,
                'available_slots' => $hasAnyQuota ? $totalAvailSum : null,
            ],
            'items' => $items,
        ];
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
