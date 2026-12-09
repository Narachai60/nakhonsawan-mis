<?php

namespace App\Http\Controllers;

use App\Services\CmiDashboard;
use App\Services\CmiSource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CmiDashboardController extends Controller
{
    public function index()
    {
        $current = $this->currentYear();
        return view('cmi.index', ['currentYear' => $current,
            'years' => range($current, (int) config('cmi.first_fiscal_year', 2561)),
            'hospitalName' => config('cmi.hospital_name', 'โรงพยาบาลแม่วงก์'), 'hospitalCode' => config('cmi.hospital_code', '11220')]);
    }

    public function data(Request $request, CmiDashboard $dashboard, CmiSource $source)
    {
        $validated = $request->validate(['year' => ['required', 'integer', 'between:'.(int) config('cmi.first_fiscal_year', 2561).','.$this->currentYear()]]);
        try {
            return response()->json($dashboard->get((int) $validated['year'], $source))->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            Log::warning('CMI dashboard unavailable.', ['exception' => get_class($e)]);
            return response()->json(['ok' => false, 'message' => 'ยังอ่านรายงาน CMI ไม่ได้ และยังไม่มีสำเนาสำหรับปีนี้ กรุณาลองใหม่ภายหลังหรือตรวจการเชื่อมต่อ HTTPS ของเซิร์ฟเวอร์'], 503)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    private function currentYear(): int
    {
        $today = CarbonImmutable::now('Asia/Bangkok');
        return $today->year + 543 + ($today->month >= 10 ? 1 : 0);
    }
}
