<?php

namespace App\Http\Controllers;

use App\Services\VisitMapSnapshot;
use App\Services\VisitMapPatientDetails;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardVisitController extends Controller
{
    public function data(VisitMapSnapshot $normalizer)
    {
        try {
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'));
            $semantics = (string) config('visit_map.service_time_semantics', 'unknown');
            $secret = (string) config('app.key');
            if ($secret === '') throw new \RuntimeException('Application key is required for pseudonymous Visit identifiers.');
            $cacheKey = 'visit_map_v2_' . hash('sha256', $now->format('Y-m-d') . '|' . $semantics . '|' . $secret);
            $payload = Cache::remember($cacheKey, 15, function () use ($now, $semantics, $secret, $normalizer) {
                // Snapshot time and rows are cached together so elapsed values cannot appear newer than the data.
                $rows = DB::connection('pgsql')->select($this->sql(), [
                    'today' => $now->format('Y-m-d'),
                ]);
                $data = $normalizer->normalize($rows, $now, $secret, $semantics);
                return array_merge($data, [
                    'ok' => true, 'snapshot_at' => $now->format('c'),
                    'updated_at' => $now->format('d/m/Y H:i:s'),
                    'total' => count($data['visits']), 'listed_total' => count($data['visits']),
                    'queue_available' => true,
                    'time_semantics' => $semantics, 'seats_per_room' => 50,
                    'stage_departments' => config('visit_map.stage_departments', []),
                ]);
            });
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $error) {
            report($error);
            return response()->json(['ok' => false, 'message' => 'ยังไม่สามารถโหลดข้อมูลคิวราย Visit ได้'], 503)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    public function details(string $visitId, VisitMapPatientDetails $details)
    {
        try {
            $date = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
            $secret = (string) config('app.key');
            if ($secret === '') throw new \RuntimeException('Application key is required.');
            // Resolve today's pseudonymous ID using a short-lived cache; never expose or accept an HN/VN in the URL.
            $vnListKey = 'visit_map_vns_' . hash('sha256', $date . '|' . $secret);
            $visits = Cache::remember($vnListKey, 15, static function () use ($date) {
                return DB::connection('pgsql')->table('ovst')->where('vstdate', $date)->distinct()->pluck('vn')->all();
            });
            foreach ($visits as $vn) {
                if (!hash_equals(hash_hmac('sha256', $date . '|' . trim((string) $vn), $secret), $visitId)) continue;
                return response()->json(['ok' => true, 'id' => $visitId, 'patient' => $details->fetch((string) $vn, $date)])
                    ->header('Cache-Control', 'private, no-store');
            }
            return response()->json(['ok' => false, 'message' => 'ไม่พบ Visit นี้ในวันนี้'], 404)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $error) {
            report($error);
            return response()->json(['ok' => false, 'message' => 'ยังโหลดข้อมูลคัดกรองไม่ได้'], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    private function sql(): string
    {
        $values = [];
        for ($i = 1; $i <= 20; $i++) $values[] = "($i, st.service{$i}::text, st.service{$i}_dep::text)";
        $services = implode(",\n", $values);
        return <<<SQL
WITH today_visits AS (
    SELECT DISTINCT ON (o.vn) o.vn, o.vstdate::text AS visit_date,
        o.vsttime::text AS visit_time, TRIM(o.cur_dep::text) AS department_code
    FROM ovst o
    WHERE o.vstdate = CAST(:today AS date)
    ORDER BY o.vn, o.vsttime DESC NULLS LAST, o.cur_dep
), history AS (
    SELECT st.vn, jsonb_agg(jsonb_build_object(
        'sequence', x.n, 'time', x.recorded_time,
        'department', TRIM(x.department), 'name', kd.department
    ) ORDER BY x.n) AS events
    FROM service_time st
    INNER JOIN today_visits tv ON tv.vn = st.vn
    CROSS JOIN LATERAL (VALUES $services) x(n, recorded_time, department)
    LEFT JOIN kskdepartment kd ON kd.depcode = LPAD(NULLIF(TRIM(x.department), ''), 3, '0')
    WHERE NULLIF(TRIM(x.recorded_time), '') IS NOT NULL
      AND NULLIF(TRIM(x.department), '') IS NOT NULL
    GROUP BY st.vn
), queues AS (
    SELECT q.vn, jsonb_agg(jsonb_build_object(
        'id', q.opd_dep_queue_id, 'department', q.depcode, 'name', kd.department,
        'queue_no', q.day_queue_no, 'queued_at', q.queue_datetime::text,
        'accepted_at', q.accept_datetime::text, 'finished_at', q.finish_datetime::text,
        'tx_status', q.tx_status, 'wait_second', q.wait_second, 'service_second', q.service_second
    ) ORDER BY q.opd_dep_queue_id) AS queue_entries
    FROM opd_dep_queue q
    INNER JOIN today_visits tv ON tv.vn = q.vn
    LEFT JOIN kskdepartment kd ON kd.depcode = LPAD(TRIM(q.depcode::text), 3, '0')
    GROUP BY q.vn
)
SELECT tv.*, COALESCE(kd.department, NULLIF(tv.department_code, ''), 'ไม่ระบุจุดบริการ') AS department_name,
    COALESCE(h.events, '[]'::jsonb)::text AS events,
    COALESCE(q.queue_entries, '[]'::jsonb)::text AS queue_entries
FROM today_visits tv
LEFT JOIN history h ON h.vn = tv.vn
LEFT JOIN queues q ON q.vn = tv.vn
LEFT JOIN kskdepartment kd ON kd.depcode = LPAD(NULLIF(tv.department_code, ''), 3, '0')
ORDER BY tv.visit_time NULLS LAST, tv.vn
SQL;
    }
}
