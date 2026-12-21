<?php

namespace App\Http\Controllers;

use App\Services\HospitalFlowProjector;
use App\Services\HospitalFlowSource;
use App\Services\HospitalWardInventory;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HospitalFlowController extends Controller
{
    public function data(
        Request $request,
        HospitalFlowSource $source,
        HospitalFlowProjector $projector,
        HospitalWardInventory $wards
    ) {
        $mode = $request->query('mode', 'live');
        if (!in_array($mode, ['live', 'replay'], true)) {
            return response()
                ->json(['ok' => false, 'message' => 'โหมดไม่ถูกต้อง'], 422, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        }

        try {
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'));
            $date = $now->format('Y-m-d');
            $config = config('hospital_flow');
            $key = (string) config('app.key');
            if ($key === '') {
                throw new \RuntimeException('Missing application key');
            }

            $cacheKey = 'hospital_flow_v7_realtime_' . hash('sha256', $date . '|' . $mode . '|' . json_encode($config) . '|' . $key);
            $data = Cache::remember($cacheKey, 15, function () use ($source, $projector, $wards, $date, $now, $key, $mode, $config) {
                $result = $projector->project(
                    $source->read($date, $mode === 'replay'),
                    $date,
                    $now,
                    $key,
                    $mode === 'replay',
                    $config
                );
                $result['inpatient'] = $mode === 'live'
                    ? $wards->readCached($date, $now, $key, $config)
                    : [
                        'available' => false,
                        'message' => 'ข้อมูลเตียงปัจจุบันไม่ใช้แทนประวัติ Replay',
                        'wards' => [],
                        'patients' => [],
                    ];

                return $result;
            });

            return response()
                ->json(['ok' => true] + $data, 200, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            report($e);

            return response()
                ->json(['ok' => false, 'message' => 'ยังอ่านข้อมูลผังจาก HOSxP ไม่สำเร็จ กรุณาลองใหม่'], 503, [], JSON_INVALID_UTF8_SUBSTITUTE)
                ->header('Cache-Control', 'private, no-store');
        }
    }
}
