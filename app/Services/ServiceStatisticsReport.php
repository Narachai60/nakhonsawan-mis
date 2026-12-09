<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class ServiceStatisticsReport
{
    private const COUNTS = ['ipd_persons', 'ipd_visits', 'opd_persons', 'opd_visits', 'combined_persons', 'missing_hn'];

    public function sql(): string
    {
        // Date predicates remain on the original columns so their indexes can be used.
        // Only aggregate rows leave PostgreSQL; no HN, VN or AN is returned.
        return <<<'SQL'
WITH bounds AS (
    SELECT CAST(:start_date AS date) AS start_date, CAST(:end_exclusive AS date) AS end_date
), u AS (
    SELECT 'ipd'::text AS src, i.hn, i.regdate::date AS service_date
    FROM ipt i CROSS JOIN bounds b
    WHERE i.regdate >= b.start_date AND i.regdate < b.end_date
    UNION ALL
    SELECT 'opd', o.hn, o.vstdate::date
    FROM ovst o CROSS JOIN bounds b
    WHERE o.vstdate >= b.start_date AND o.vstdate < b.end_date
), dated AS (
    SELECT src, hn, date_trunc('month', service_date)::date AS month_start,
           EXTRACT(YEAR FROM service_date + INTERVAL '3 months')::int + 543 AS fy_be,
           EXTRACT(QUARTER FROM service_date + INTERVAL '3 months')::int AS q
    FROM u
)
SELECT CASE WHEN GROUPING(month_start) = 0 THEN 'month'
            WHEN GROUPING(q) = 0 THEN 'quarter'
            WHEN GROUPING(fy_be) = 0 THEN 'year' ELSE 'total' END AS grain,
       fy_be, q, month_start,
       COUNT(DISTINCT CASE WHEN src = 'ipd' THEN hn END) AS ipd_persons,
       COUNT(CASE WHEN src = 'ipd' THEN 1 END) AS ipd_visits,
       COUNT(DISTINCT CASE WHEN src = 'opd' THEN hn END) AS opd_persons,
       COUNT(CASE WHEN src = 'opd' THEN 1 END) AS opd_visits,
       COUNT(DISTINCT hn) AS combined_persons,
       COUNT(*) FILTER (WHERE hn IS NULL OR btrim(hn::text) = '') AS missing_hn
FROM dated
GROUP BY GROUPING SETS ((month_start), (fy_be, q), (fy_be), ())
SQL;
    }

    public function read(string $start, string $end): array
    {
        $db = DB::connection(config('service_statistics.connection', 'pgsql'));
        $timeout = max(1000, min(120000, (int) config('service_statistics.statement_timeout_ms', 45000)));
        $rows = $db->transaction(function () use ($db, $start, $end, $timeout) {
            $db->statement('SET TRANSACTION READ ONLY');
            $db->statement("SET LOCAL statement_timeout = '{$timeout}ms'");
            return $db->select($this->sql(), [
                'start_date' => $start,
                'end_exclusive' => CarbonImmutable::parse($end)->addDay()->toDateString(),
            ]);
        });
        return $this->present($rows, $start, $end);
    }

    public function present(array $rows, string $start, string $end): array
    {
        $maps = ['month' => [], 'quarter' => [], 'year' => []];
        $total = null;
        foreach ($rows as $row) {
            $row = (array) $row;
            $counts = [];
            foreach (self::COUNTS as $field) {
                if (!isset($row[$field]) || !preg_match('/^\d+$/', (string) $row[$field])) {
                    throw new UnexpectedValueException('Invalid service statistics aggregate.');
                }
                $counts[$field] = (int) $row[$field];
            }
            $counts['combined_visits'] = $counts['opd_visits'] + $counts['ipd_visits'];
            $counts['overlap_persons'] = $counts['opd_persons'] + $counts['ipd_persons'] - $counts['combined_persons'];
            if ($row['grain'] === 'total') {
                if ($total !== null) {
                    throw new UnexpectedValueException('Duplicate service statistics total.');
                }
                $total = $counts;
                continue;
            }
            $grain = $row['grain'];
            if (!isset($maps[$grain])) {
                throw new UnexpectedValueException('Unknown service statistics grain.');
            }
            $key = $grain === 'month' ? $row['month_start'] : (string) $row['fy_be'].($grain === 'quarter' ? '-'.$row['q'] : '');
            $maps[$grain][$key] = $counts;
        }
        if ($total === null) {
            throw new UnexpectedValueException('Missing service statistics total.');
        }

        $from = CarbonImmutable::parse($start, 'Asia/Bangkok')->startOfDay();
        $to = CarbonImmutable::parse($end, 'Asia/Bangkok')->startOfDay();
        $zero = array_fill_keys(array_merge(self::COUNTS, ['combined_visits', 'overlap_persons']), 0);
        $series = [];
        // Zero-fill only after a successful aggregate query, never after a connection error.
        foreach (['month', 'quarter', 'year'] as $grain) {
            $cursor = $grain === 'month' ? $from->startOfMonth() : $this->fiscalStart($from);
            $step = $grain === 'year' ? 12 : ($grain === 'quarter' ? 3 : 1);
            if ($grain === 'quarter') {
                $cursor = $cursor->addMonths(intdiv($cursor->diffInMonths($from), 3) * 3);
            }
            $series[$grain] = [];
            while ($cursor->lte($to)) {
                $periodEnd = $cursor->addMonths($step)->subDay();
                $fy = $cursor->year + ($cursor->month >= 10 ? 1 : 0) + 543;
                $q = intdiv(($cursor->month + 2) % 12, 3) + 1;
                $key = $grain === 'month' ? $cursor->toDateString() : (string) $fy.($grain === 'quarter' ? '-'.$q : '');
                $series[$grain][] = [
                    'key' => $key, 'fy_be' => $fy, 'q' => $q,
                    'period_start' => $cursor->toDateString(), 'period_end' => $periodEnd->toDateString(),
                    'covered_start' => ($cursor->lt($from) ? $from : $cursor)->toDateString(),
                    'covered_end' => ($periodEnd->gt($to) ? $to : $periodEnd)->toDateString(),
                    'partial' => $cursor->lt($from) || $periodEnd->gt($to),
                ] + ($maps[$grain][$key] ?? $zero);
                $cursor = $cursor->addMonths($step);
            }
        }
        return ['totals' => $total, 'series' => $series, 'days' => $from->diffInDays($to) + 1];
    }

    private function fiscalStart(CarbonImmutable $date): CarbonImmutable
    {
        return $date->setDate($date->year - ($date->month < 10 ? 1 : 0), 10, 1)->startOfDay();
    }
}
