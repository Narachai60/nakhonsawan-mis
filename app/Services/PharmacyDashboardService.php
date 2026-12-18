<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class PharmacyDashboardService
{
    private string $connection = 'pgsql';

    /**
     * Default filter range matching 2024-01-01 to 2026-12-31 (BE 2567-2569).
     */
    public function defaultFilters(): array
    {
        return [
            'start_date' => '2024-01-01',
            'end_date' => '2026-12-31',
            'year_mode' => 'calendar', // 'calendar' | 'fiscal'
            'refresh' => false,
        ];
    }

    /**
     * Normalize and validate request filters.
     */
    public function normalizeFilters(array $input): array
    {
        $defaults = $this->defaultFilters();

        $startDate = $this->normalizeDate($input['start_date'] ?? null, $defaults['start_date']);
        $endDate = $this->normalizeDate($input['end_date'] ?? null, $defaults['end_date']);

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        // Bound date span to at most 5 years (1,827 days) to prevent unbounded HOSxP scans (OWASP API4)
        $startCarbon = Carbon::parse($startDate);
        $endCarbon = Carbon::parse($endDate);
        if ($startCarbon->diffInDays($endCarbon) > 1827) {
            $startDate = $endCarbon->copy()->subDays(1826)->format('Y-m-d');
        }

        $yearMode = ($input['year_mode'] ?? 'calendar') === 'fiscal' ? 'fiscal' : 'calendar';
        $refresh = filter_var($input['refresh'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // Exclusive upper bound (< end_date + 1 day) to match user SQL: o.vstdate < DATE '2027-01-01'
        $endExclusive = Carbon::parse($endDate)->addDay()->format('Y-m-d');

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'end_exclusive' => $endExclusive,
            'year_mode' => $yearMode,
            'refresh' => $refresh,
        ];
    }

    /**
     * Fetch full pharmacy dashboard payload (cached 10 minutes unless refresh=1).
     */
    public function getDashboardData(array $input): array
    {
        $filters = $this->normalizeFilters($input);
        $cacheKey = 'pharmacy_dashboard:v2:' . md5(json_encode([
            $filters['start_date'],
            $filters['end_date'],
            $filters['year_mode'],
        ]));

        if ($filters['refresh'] && Cache::add($cacheKey . ':refresh_cd', 1, 15)) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($filters) {
            return $this->queryAndAssemble($filters);
        });
    }

    /**
     * Execute PostgreSQL queries on HOSxP XE v4 and assemble response structure.
     */
    private function queryAndAssemble(array $filters): array
    {
        $bindings = [
            'start_date' => $filters['start_date'],
            'end_exclusive' => $filters['end_exclusive'],
        ];

        $isFiscal = $filters['year_mode'] === 'fiscal';
        $opdYearExpr = $isFiscal
            ? '(EXTRACT(YEAR FROM o.vstdate)::int + CASE WHEN EXTRACT(MONTH FROM o.vstdate)::int >= 10 THEN 544 ELSE 543 END)'
            : '(EXTRACT(YEAR FROM o.vstdate) + 543)::int';
        $ipdYearExpr = $isFiscal
            ? '(EXTRACT(YEAR FROM i.regdate)::int + CASE WHEN EXTRACT(MONTH FROM i.regdate)::int >= 10 THEN 544 ELSE 543 END)'
            : '(EXTRACT(YEAR FROM i.regdate) + 543)::int';

        $db = DB::connection($this->connection);

        // 1. OPD yearly summary (exact match to user SQL + repeated drug items per Rx)
        $opdYearlyRows = $db->select("
            SELECT {$opdYearExpr} AS byear,
                   COUNT(DISTINCT o.vn)              AS rx_sheets,
                   COUNT(DISTINCT o.hn)              AS patients,
                   COUNT(*)                          AS drug_lines,
                   COUNT(DISTINCT (o.vn, o.icode))   AS drug_items_dup,
                   COUNT(DISTINCT o.icode)           AS drug_items
            FROM opitemrece o
            JOIN drugitems d ON d.icode = o.icode
            WHERE o.vstdate >= CAST(:start_date AS date)
              AND o.vstdate < CAST(:end_exclusive AS date)
              AND (o.an IS NULL OR o.an = '')
            GROUP BY 1
            ORDER BY 1
        ", $bindings);

        // 1b. OPD overall distinct totals across full date range (for accurate KPI cards)
        $opdTotalRow = $db->selectOne("
            SELECT COUNT(DISTINCT o.vn)              AS rx_sheets,
                   COUNT(DISTINCT o.hn)              AS patients,
                   COUNT(*)                          AS drug_lines,
                   COUNT(DISTINCT (o.vn, o.icode))   AS drug_items_dup,
                   COUNT(DISTINCT o.icode)           AS drug_items
            FROM opitemrece o
            JOIN drugitems d ON d.icode = o.icode
            WHERE o.vstdate >= CAST(:start_date AS date)
              AND o.vstdate < CAST(:end_exclusive AS date)
              AND (o.an IS NULL OR o.an = '')
        ", $bindings);

        // 2. IPD Admit & Bed-Days yearly summary (exact match to user SQL)
        $ipdAdmitRows = $db->select("
            SELECT {$ipdYearExpr} AS byear,
                   COUNT(DISTINCT i.hn) AS patients,
                   COUNT(DISTINCT i.an) AS admits,
                   COALESCE(SUM(GREATEST(COALESCE(NULLIF(i.dchdate, DATE '1899-12-30'), CURRENT_DATE) - i.regdate, 0)), 0) AS bed_days,
                   COUNT(*) FILTER (WHERE i.dchdate IS NULL OR i.dchdate = DATE '1899-12-30') AS still_admit
            FROM ipt i
            WHERE i.regdate >= CAST(:start_date AS date)
              AND i.regdate < CAST(:end_exclusive AS date)
            GROUP BY 1
            ORDER BY 1
        ", $bindings);

        $ipdAdmitTotalRow = $db->selectOne("
            SELECT COUNT(DISTINCT i.hn) AS patients,
                   COUNT(DISTINCT i.an) AS admits,
                   COALESCE(SUM(GREATEST(COALESCE(NULLIF(i.dchdate, DATE '1899-12-30'), CURRENT_DATE) - i.regdate, 0)), 0) AS bed_days,
                   COUNT(*) FILTER (WHERE i.dchdate IS NULL OR i.dchdate = DATE '1899-12-30') AS still_admit
            FROM ipt i
            WHERE i.regdate >= CAST(:start_date AS date)
              AND i.regdate < CAST(:end_exclusive AS date)
        ", $bindings);

        // 3. IPD Rx & Drug Items yearly summary (exact match to user SQL + repeated drug items per Rx)
        $ipdRxRows = $db->select("
            SELECT {$ipdYearExpr} AS byear,
                   COUNT(DISTINCT o.an)                      AS an_with_drugs,
                   COUNT(DISTINCT (o.an, o.rxdate))          AS rx_sheets,
                   COUNT(*)                                  AS drug_lines,
                   COUNT(DISTINCT (o.an, o.rxdate, o.icode)) AS drug_items_dup,
                   COUNT(DISTINCT o.icode)                   AS drug_items
            FROM opitemrece o
            JOIN drugitems d ON d.icode = o.icode
            JOIN ipt i ON i.an = o.an
            WHERE i.regdate >= CAST(:start_date AS date)
              AND i.regdate < CAST(:end_exclusive AS date)
              AND o.an IS NOT NULL AND o.an <> ''
            GROUP BY 1
            ORDER BY 1
        ", $bindings);

        $ipdRxTotalRow = $db->selectOne("
            SELECT COUNT(DISTINCT o.an)                      AS an_with_drugs,
                   COUNT(DISTINCT (o.an, o.rxdate))          AS rx_sheets,
                   COUNT(*)                                  AS drug_lines,
                   COUNT(DISTINCT (o.an, o.rxdate, o.icode)) AS drug_items_dup,
                   COUNT(DISTINCT o.icode)                   AS drug_items
            FROM opitemrece o
            JOIN drugitems d ON d.icode = o.icode
            JOIN ipt i ON i.an = o.an
            WHERE i.regdate >= CAST(:start_date AS date)
              AND i.regdate < CAST(:end_exclusive AS date)
              AND o.an IS NOT NULL AND o.an <> ''
        ", $bindings);

        // 4. Monthly trend (OPD vs IPD)
        $opdMonthlyRows = $db->select("
            SELECT to_char(o.vstdate, 'YYYY-MM') AS ym,
                   COUNT(DISTINCT o.vn)          AS rx_sheets,
                   COUNT(*)                      AS drug_lines
            FROM opitemrece o
            JOIN drugitems d ON d.icode = o.icode
            WHERE o.vstdate >= CAST(:start_date AS date)
              AND o.vstdate < CAST(:end_exclusive AS date)
              AND (o.an IS NULL OR o.an = '')
            GROUP BY 1
            ORDER BY 1
        ", $bindings);

        $ipdMonthlyRows = $db->select("
            SELECT to_char(i.regdate, 'YYYY-MM')    AS ym,
                   COUNT(DISTINCT (o.an, o.rxdate)) AS rx_sheets,
                   COUNT(*)                         AS drug_lines
            FROM opitemrece o
            JOIN drugitems d ON d.icode = o.icode
            JOIN ipt i ON i.an = o.an
            WHERE i.regdate >= CAST(:start_date AS date)
              AND i.regdate < CAST(:end_exclusive AS date)
              AND o.an IS NOT NULL AND o.an <> ''
            GROUP BY 1
            ORDER BY 1
        ", $bindings);

        // 5. Top 20 most prescribed drugs (OPD + IPD)
        $topDrugsRows = [];
        try {
            $topDrugsRows = $db->select("
                WITH opd_d AS (
                    SELECT o.icode,
                           COUNT(*)             AS opd_lines,
                           COUNT(DISTINCT o.vn) AS opd_rx_sheets
                    FROM opitemrece o
                    WHERE o.vstdate >= CAST(:start_date AS date)
                      AND o.vstdate < CAST(:end_exclusive AS date)
                      AND (o.an IS NULL OR o.an = '')
                    GROUP BY o.icode
                ),
                ipd_d AS (
                    SELECT o.icode,
                           COUNT(*)                         AS ipd_lines,
                           COUNT(DISTINCT (o.an, o.rxdate)) AS ipd_rx_sheets
                    FROM opitemrece o
                    JOIN ipt i ON i.an = o.an
                    WHERE i.regdate >= CAST(:start_date AS date)
                      AND i.regdate < CAST(:end_exclusive AS date)
                      AND o.an IS NOT NULL AND o.an <> ''
                    GROUP BY o.icode
                )
                SELECT d.icode,
                       COALESCE(NULLIF(btrim(d.name::text), ''), d.icode::text) AS drug_name,
                       COALESCE(op.opd_lines, 0)     AS opd_lines,
                       COALESCE(op.opd_rx_sheets, 0) AS opd_rx_sheets,
                       COALESCE(ip.ipd_lines, 0)     AS ipd_lines,
                       COALESCE(ip.ipd_rx_sheets, 0) AS ipd_rx_sheets,
                       (COALESCE(op.opd_lines, 0) + COALESCE(ip.ipd_lines, 0)) AS total_lines
                FROM drugitems d
                LEFT JOIN opd_d op ON op.icode = d.icode
                LEFT JOIN ipd_d ip ON ip.icode = d.icode
                WHERE COALESCE(op.opd_lines, 0) + COALESCE(ip.ipd_lines, 0) > 0
                ORDER BY total_lines DESC
                LIMIT 20
            ", $bindings);
        } catch (Throwable $e) {
            $topDrugsRows = [];
        }

        return $this->assemblePayload(
            $filters,
            $opdYearlyRows,
            $opdTotalRow,
            $ipdAdmitRows,
            $ipdAdmitTotalRow,
            $ipdRxRows,
            $ipdRxTotalRow,
            $opdMonthlyRows,
            $ipdMonthlyRows,
            $topDrugsRows
        );
    }

    /**
     * Pure PHP assembly method (unit-testable without DB connection).
     */
    public function assemblePayload(
        array $filters,
        array $opdYearlyRows,
        ?object $opdTotalRow,
        array $ipdAdmitRows,
        ?object $ipdAdmitTotalRow,
        array $ipdRxRows,
        ?object $ipdRxTotalRow,
        array $opdMonthlyRows,
        array $ipdMonthlyRows,
        array $topDrugsRows
    ): array {
        $opdYearly = [];
        foreach ($opdYearlyRows as $r) {
            $rx = (int) ($r->rx_sheets ?? 0);
            $lines = (int) ($r->drug_lines ?? 0);
            $itemsDup = (int) ($r->drug_items_dup ?? $lines);
            $opdYearly[] = [
                'byear' => (int) ($r->byear ?? 0),
                'rx_sheets' => $rx,
                'patients' => (int) ($r->patients ?? 0),
                'drug_lines' => $lines,
                'drug_items_dup' => $itemsDup,
                'drug_items' => (int) ($r->drug_items ?? 0),
                'avg_lines_per_rx' => $rx > 0 ? round($lines / $rx, 2) : 0.0,
            ];
        }

        $ipdAdmitByYear = [];
        $ipdAdmitYearly = [];
        foreach ($ipdAdmitRows as $r) {
            $yr = (int) ($r->byear ?? 0);
            $admits = (int) ($r->admits ?? 0);
            $bedDays = (int) ($r->bed_days ?? 0);
            $item = [
                'byear' => $yr,
                'patients' => (int) ($r->patients ?? 0),
                'admits' => $admits,
                'bed_days' => $bedDays,
                'still_admit' => (int) ($r->still_admit ?? 0),
                'avg_los' => $admits > 0 ? round($bedDays / $admits, 2) : 0.0,
            ];
            $ipdAdmitYearly[] = $item;
            $ipdAdmitByYear[$yr] = $item;
        }

        $ipdRxYearly = [];
        foreach ($ipdRxRows as $r) {
            $yr = (int) ($r->byear ?? 0);
            $anDrugs = (int) ($r->an_with_drugs ?? 0);
            $rx = (int) ($r->rx_sheets ?? 0);
            $lines = (int) ($r->drug_lines ?? 0);
            $itemsDup = (int) ($r->drug_items_dup ?? $lines);
            $admits = (int) ($ipdAdmitByYear[$yr]['admits'] ?? 0);
            $ipdRxYearly[] = [
                'byear' => $yr,
                'an_with_drugs' => $anDrugs,
                'rx_sheets' => $rx,
                'drug_lines' => $lines,
                'drug_items_dup' => $itemsDup,
                'drug_items' => (int) ($r->drug_items ?? 0),
                'avg_lines_per_rx' => $rx > 0 ? round($lines / $rx, 2) : 0.0,
                'avg_rx_per_an' => $anDrugs > 0 ? round($rx / $anDrugs, 2) : 0.0,
                'drug_coverage_pct' => $admits > 0 ? round(($anDrugs * 100.0) / $admits, 1) : 0.0,
            ];
        }

        // Combined yearly comparison array
        $years = [];
        foreach ($opdYearly as $r) {
            $years[$r['byear']] = true;
        }
        foreach ($ipdAdmitYearly as $r) {
            $years[$r['byear']] = true;
        }
        foreach ($ipdRxYearly as $r) {
            $years[$r['byear']] = true;
        }
        ksort($years);

        $opdMap = [];
        foreach ($opdYearly as $r) {
            $opdMap[$r['byear']] = $r;
        }
        $ipdRxMap = [];
        foreach ($ipdRxYearly as $r) {
            $ipdRxMap[$r['byear']] = $r;
        }

        $yearlyComparison = [];
        foreach (array_keys($years) as $yr) {
            $o = $opdMap[$yr] ?? ['rx_sheets' => 0, 'patients' => 0, 'drug_lines' => 0, 'drug_items' => 0, 'avg_lines_per_rx' => 0.0];
            $ir = $ipdRxMap[$yr] ?? ['an_with_drugs' => 0, 'rx_sheets' => 0, 'drug_lines' => 0, 'drug_items' => 0, 'avg_lines_per_rx' => 0.0];
            $ia = $ipdAdmitByYear[$yr] ?? ['patients' => 0, 'admits' => 0, 'bed_days' => 0, 'still_admit' => 0, 'avg_los' => 0.0];
            $yearlyComparison[] = [
                'byear' => $yr,
                'opd_rx_sheets' => $o['rx_sheets'],
                'ipd_rx_sheets' => $ir['rx_sheets'],
                'total_rx_sheets' => $o['rx_sheets'] + $ir['rx_sheets'],
                'opd_drug_lines' => $o['drug_lines'],
                'ipd_drug_lines' => $ir['drug_lines'],
                'total_drug_lines' => $o['drug_lines'] + $ir['drug_lines'],
                'opd_drug_items' => $o['drug_items'],
                'ipd_drug_items' => $ir['drug_items'],
                'ipd_admits' => $ia['admits'],
                'ipd_bed_days' => $ia['bed_days'],
            ];
        }

        // Monthly trend merged
        $monthlyMap = [];
        foreach ($opdMonthlyRows as $r) {
            $ym = (string) ($r->ym ?? '');
            if ($ym === '') {
                continue;
            }
            $monthlyMap[$ym] = [
                'ym' => $ym,
                'label' => $this->formatThaiYearMonth($ym),
                'opd_rx_sheets' => (int) ($r->rx_sheets ?? 0),
                'opd_drug_lines' => (int) ($r->drug_lines ?? 0),
                'ipd_rx_sheets' => 0,
                'ipd_drug_lines' => 0,
            ];
        }
        foreach ($ipdMonthlyRows as $r) {
            $ym = (string) ($r->ym ?? '');
            if ($ym === '') {
                continue;
            }
            if (!isset($monthlyMap[$ym])) {
                $monthlyMap[$ym] = [
                    'ym' => $ym,
                    'label' => $this->formatThaiYearMonth($ym),
                    'opd_rx_sheets' => 0,
                    'opd_drug_lines' => 0,
                    'ipd_rx_sheets' => 0,
                    'ipd_drug_lines' => 0,
                ];
            }
            $monthlyMap[$ym]['ipd_rx_sheets'] = (int) ($r->rx_sheets ?? 0);
            $monthlyMap[$ym]['ipd_drug_lines'] = (int) ($r->drug_lines ?? 0);
        }
        ksort($monthlyMap);
        $monthlyTrend = array_values($monthlyMap);

        // Top drugs
        $topDrugs = [];
        foreach ($topDrugsRows as $r) {
            $topDrugs[] = [
                'icode' => (string) ($r->icode ?? ''),
                'drug_name' => (string) ($r->drug_name ?? ''),
                'opd_lines' => (int) ($r->opd_lines ?? 0),
                'opd_rx_sheets' => (int) ($r->opd_rx_sheets ?? 0),
                'ipd_lines' => (int) ($r->ipd_lines ?? 0),
                'ipd_rx_sheets' => (int) ($r->ipd_rx_sheets ?? 0),
                'total_lines' => (int) ($r->total_lines ?? 0),
            ];
        }

        // Totals / KPIs
        $opdRx = (int) ($opdTotalRow->rx_sheets ?? array_sum(array_column($opdYearly, 'rx_sheets')));
        $opdPatients = (int) ($opdTotalRow->patients ?? array_sum(array_column($opdYearly, 'patients')));
        $opdLines = (int) ($opdTotalRow->drug_lines ?? array_sum(array_column($opdYearly, 'drug_lines')));
        $opdItemsDup = (int) ($opdTotalRow->drug_items_dup ?? array_sum(array_column($opdYearly, 'drug_items_dup')));
        $opdItems = (int) ($opdTotalRow->drug_items ?? (empty($opdYearly) ? 0 : max(array_column($opdYearly, 'drug_items'))));

        $ipdPatients = (int) ($ipdAdmitTotalRow->patients ?? array_sum(array_column($ipdAdmitYearly, 'patients')));
        $ipdAdmits = (int) ($ipdAdmitTotalRow->admits ?? array_sum(array_column($ipdAdmitYearly, 'admits')));
        $ipdBedDays = (int) ($ipdAdmitTotalRow->bed_days ?? array_sum(array_column($ipdAdmitYearly, 'bed_days')));
        $ipdStillAdmit = (int) ($ipdAdmitTotalRow->still_admit ?? array_sum(array_column($ipdAdmitYearly, 'still_admit')));

        $ipdAnWithDrugs = (int) ($ipdRxTotalRow->an_with_drugs ?? array_sum(array_column($ipdRxYearly, 'an_with_drugs')));
        $ipdRx = (int) ($ipdRxTotalRow->rx_sheets ?? array_sum(array_column($ipdRxYearly, 'rx_sheets')));
        $ipdLines = (int) ($ipdRxTotalRow->drug_lines ?? array_sum(array_column($ipdRxYearly, 'drug_lines')));
        $ipdItemsDup = (int) ($ipdRxTotalRow->drug_items_dup ?? array_sum(array_column($ipdRxYearly, 'drug_items_dup')));
        $ipdItems = (int) ($ipdRxTotalRow->drug_items ?? (empty($ipdRxYearly) ? 0 : max(array_column($ipdRxYearly, 'drug_items'))));

        $totalRx = $opdRx + $ipdRx;
        $totalLines = $opdLines + $ipdLines;
        $totalItemsDup = $opdItemsDup + $ipdItemsDup;

        return [
            'filters' => [
                'start_date' => $filters['start_date'],
                'end_date' => $filters['end_date'],
                'year_mode' => $filters['year_mode'],
            ],
            'summary' => [
                'total_rx_sheets' => $totalRx,
                'total_drug_lines' => $totalLines,
                'total_drug_items_dup' => $totalItemsDup,
                'opd_rx_share_pct' => $totalRx > 0 ? round(($opdRx * 100.0) / $totalRx, 1) : 0.0,
                'ipd_rx_share_pct' => $totalRx > 0 ? round(($ipdRx * 100.0) / $totalRx, 1) : 0.0,
                'opd' => [
                    'rx_sheets' => $opdRx,
                    'patients' => $opdPatients,
                    'drug_lines' => $opdLines,
                    'drug_items_dup' => $opdItemsDup,
                    'drug_items' => $opdItems,
                    'avg_lines_per_rx' => $opdRx > 0 ? round($opdLines / $opdRx, 2) : 0.0,
                ],
                'ipd_admit' => [
                    'patients' => $ipdPatients,
                    'admits' => $ipdAdmits,
                    'bed_days' => $ipdBedDays,
                    'still_admit' => $ipdStillAdmit,
                    'avg_los' => $ipdAdmits > 0 ? round($ipdBedDays / $ipdAdmits, 2) : 0.0,
                ],
                'ipd_rx' => [
                    'an_with_drugs' => $ipdAnWithDrugs,
                    'rx_sheets' => $ipdRx,
                    'drug_lines' => $ipdLines,
                    'drug_items_dup' => $ipdItemsDup,
                    'drug_items' => $ipdItems,
                    'avg_lines_per_rx' => $ipdRx > 0 ? round($ipdLines / $ipdRx, 2) : 0.0,
                    'avg_rx_per_an' => $ipdAnWithDrugs > 0 ? round($ipdRx / $ipdAnWithDrugs, 2) : 0.0,
                    'drug_coverage_pct' => $ipdAdmits > 0 ? round(($ipdAnWithDrugs * 100.0) / $ipdAdmits, 1) : 0.0,
                ],
            ],
            'opd_yearly' => $opdYearly,
            'ipd_admit_yearly' => $ipdAdmitYearly,
            'ipd_rx_yearly' => $ipdRxYearly,
            'yearly_comparison' => $yearlyComparison,
            'monthly_trend' => $monthlyTrend,
            'top_drugs' => $topDrugs,
            'generated_at' => now()->format('Y-m-d H:i:s'),
        ];
    }

    private function normalizeDate(?string $value, string $fallback): string
    {
        if (!is_string($value) || trim($value) === '') {
            return $fallback;
        }
        try {
            return Carbon::parse(trim($value))->format('Y-m-d');
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    private function formatThaiYearMonth(string $ym): string
    {
        $parts = explode('-', $ym);
        if (count($parts) !== 2) {
            return $ym;
        }
        $months = [
            1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
            5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
            9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
        ];
        $yr = (int) $parts[0] + 543;
        $m = (int) $parts[1];
        $mLabel = $months[$m] ?? $parts[1];

        return $mLabel . ' ' . substr((string) $yr, -2);
    }
}
