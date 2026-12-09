<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class LnDashboardController extends Controller
{
    /**
     * หน้า WebView สำหรับแสดง LN Dashboard จาก Server ต้นทาง
     *
     * หมายเหตุ:
     * - หน้า Laravel นี้ไม่ได้ดึงข้อมูลหรือเก็บข้อมูลจาก LN
     * - เป็นการแสดงเว็บไซต์ต้นทางด้วย iframe ภายใน Layout เดิม
     * - หากต้นทางตั้ง X-Frame-Options / CSP frame-ancestors บล็อกไว้
     *   Browser จะไม่อนุญาตให้แสดงใน iframe และต้องเปิดจากปุ่ม "เปิดหน้าต้นทาง"
     */
    public function index(): View
    {
        return view('ln.dashboard', [
            'pageTitle' => 'LN Dashboard',
            'sourceUrl' => 'https://mwg.moph.go.th/ln/dashboard.php',
        ]);
    }
}
