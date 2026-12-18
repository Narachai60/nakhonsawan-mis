<?php

namespace App\Http\Controllers;

use App\Services\ReferDiseaseReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ReferDiseaseRankController extends Controller
{
    public function index()
    {
        return view('refer.disease-rank', ['today'=>Carbon::now('Asia/Bangkok')->toDateString()]);
    }

    public function data(Request $request, ReferDiseaseReport $report)
    {
        $dates=$request->validate([
            'start_date'=>'required|date_format:Y-m-d',
            'end_date'=>'required|date_format:Y-m-d|after_or_equal:start_date',
        ]);
        if (Carbon::parse($dates['start_date'])->diffInDays(Carbon::parse($dates['end_date'])) > 1827) {
            return response()->json(['ok' => false, 'message' => 'ช่วงวันที่ต้องไม่เกิน 5 ปี'], 422)
                ->header('Cache-Control', 'private, no-store');
        }
        try {
            $config=config('refer_disease');
            $key='refer_disease_v1_'.hash('sha256',json_encode([$dates,$config]));
            $result=Cache::remember($key,(int)$config['cache_seconds'],fn()=>[
                'ok'=>true,'start_date'=>$dates['start_date'],'end_date'=>$dates['end_date'],
                'generated_at'=>Carbon::now('Asia/Bangkok')->toIso8601String(),
                'data'=>$report->read($dates['start_date'],$dates['end_date'],$config),
            ]);
            return response()->json($result)->header('Cache-Control','private, no-store');
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok'=>false,'message'=>'ยังอ่านข้อมูลอันดับโรค Refer out ไม่สำเร็จ กรุณาตรวจการเชื่อมต่อฐานรีเฟอร์และ HOSxP รวมถึงคอลัมน์ VN ใน referout'],503)
                ->header('Cache-Control','private, no-store');
        }
    }
}
