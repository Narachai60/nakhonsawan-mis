<?php

namespace App\Http\Controllers;

use App\Services\DentalStatistics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class DentalDashboardController extends Controller
{
    public function index(Request $request, DentalStatistics $statistics): Response
    {
        $today = CarbonImmutable::today('Asia/Bangkok');
        $fiscalStart = $today->setDate($today->year - ($today->month < 10 ? 1 : 0), 10, 1);
        $presets = [
            '12 เดือนล่าสุด' => [$today->subYearNoOverflow()->addDay()->toDateString(), $today->toDateString()],
            'เดือนนี้' => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            'เดือนก่อน' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->startOfMonth()->subDay()->toDateString()],
            'ปีงบประมาณนี้' => [$fiscalStart->toDateString(), $today->toDateString()],
        ];

        $query = $request->query();
        $hasRange = array_key_exists('start_date', $query) || array_key_exists('end_date', $query);
        $dates = [
            'start_date' => $hasRange ? ($query['start_date'] ?? null) : $presets['12 เดือนล่าสุด'][0],
            'end_date' => $hasRange ? ($query['end_date'] ?? null) : $presets['12 เดือนล่าสุด'][1],
        ];
        $times = [
            'start_time' => $query['start_time'] ?? null,
            'end_time' => $query['end_time'] ?? null,
        ];
        $validator = Validator::make($dates + $times, [
            'start_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today->toDateString()],
            'end_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today->toDateString()],
            'start_time' => ['bail', 'required_with:end_time', 'nullable', 'string', 'date_format:H:i'],
            'end_time' => ['bail', 'required_with:start_time', 'nullable', 'string', 'date_format:H:i'],
        ]);
        $validator->after(function ($validator) use ($dates, $times) {
            if (!$validator->errors()->hasAny(['start_date', 'end_date'])) {
                if ($dates['start_date'] > $dates['end_date']) {
                    $validator->errors()->add('end_date', 'วันที่สิ้นสุดต้องตรงกับหรืออยู่หลังวันที่เริ่มต้น');
                } elseif (CarbonImmutable::parse($dates['start_date'])->diffInDays(CarbonImmutable::parse($dates['end_date'])) > 1827) {
                    $validator->errors()->add('end_date', 'ช่วงวันที่ต้องไม่เกิน 5 ปี');
                }
            }
            if (!$validator->errors()->hasAny(['start_time', 'end_time']) && $times['start_time'] > $times['end_time']) {
                $validator->errors()->add('end_time', 'เวลาสิ้นสุดต้องอยู่หลังหรือเท่ากับเวลาเริ่มต้น');
            }
        });

        $form = array_map(static fn ($date) => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) ? $date : '', $dates);
        $form += array_map(static fn ($time) => is_string($time) && preg_match('/^\d{2}:\d{2}$/D', $time) ? $time : '', $times);
        $data = [
            'form' => $form,
            'today' => $today->toDateString(),
            'presets' => $presets,
            'stats' => null,
            'message' => null,
        ];
        $status = 200;

        if ($validator->fails()) {
            $data['message'] = $validator->errors()->hasAny(['start_date', 'end_date'])
                ? 'กรุณาระบุช่วงวันที่ให้ครบ โดยวันที่เริ่มต้นต้องอยู่ก่อนหรือเท่ากับวันที่สิ้นสุด และเลือกได้ถึงวันนี้'
                : 'กรุณากรอกเวลาเริ่มต้นและสิ้นสุดให้ครบในวันเดียวกัน หรือเว้นทั้งสองช่องเพื่อดูทุกช่วงเวลา';
            $status = 422;
        } else {
            $start = CarbonImmutable::parse($dates['start_date'], 'Asia/Bangkok');
            $end = CarbonImmutable::parse($dates['end_date'], 'Asia/Bangkok');

            try {
                $data['stats'] = $statistics->read($start, $end, $times['start_time'], $times['end_time']);
            } catch (Throwable $exception) {
                Log::warning('Dental dashboard statistics unavailable.', ['exception_type' => get_class($exception)]);
                $data['message'] = 'ขณะนี้โหลดสถิติทันตกรรมไม่ได้ กรุณาลองใหม่อีกครั้ง';
                $status = 503;
            }
        }

        return response()->view('dental.index', $data, $status)->header('Cache-Control', 'private, no-store');
    }
}
