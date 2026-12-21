@extends('layouts.app')

@push('styles')
<style>
 .dashboard-preload{color:#1e4d8c;max-width:100%;min-width:0}
 .dashboard-preload-header,.dashboard-skeleton-card{padding:20px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:14px}
 .dashboard-preload h1{font-size:20px;margin:0 0 8px}
 .dashboard-preload p{margin:6px 0;line-height:1.6}
 .dashboard-skeleton-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
 .dashboard-skeleton-line{height:18px;width:65%;margin:15px 0;border-radius:6px;background:#e9eff6;animation:dashboard-pulse 1.4s ease-in-out infinite alternate}
 .dashboard-skeleton-line.tall{height:36px;width:40%}
 .dashboard-skeleton-map{height:260px;border-radius:8px;background:#eef4f7;animation:dashboard-pulse 1.4s ease-in-out infinite alternate}
 .dashboard-preload button,.dashboard-load-notice a{display:inline-block;min-height:44px;padding:10px 18px;border:1px solid #1e4d8c;border-radius:8px;background:#fff;color:#1e4d8c;font:inherit;cursor:pointer}
 .dashboard-load-notice{padding:16px;margin-bottom:14px;border:1px solid #e7c981;border-radius:10px;background:#fff8e6;color:#624b10}
 @keyframes dashboard-pulse{to{opacity:.45}}
 @media(max-width:768px){.dashboard-skeleton-grid{grid-template-columns:minmax(0,1fr)}.dashboard-preload-header,.dashboard-skeleton-card{padding:14px}.dashboard-preload h1{font-size:18px}}
 @media(prefers-reduced-motion:reduce){.dashboard-skeleton-line,.dashboard-skeleton-map{animation:none}}
</style>
@endpush

@section('content')
<div id="dashboardHost" data-dashboard-url="{{ route('dashboard') }}" aria-busy="true">
 <section class="dashboard-preload" id="dashboardPreload" aria-label="กำลังโหลดแดชบอร์ด">
  <div class="dashboard-preload-header">
   <h1>MIS Dashboard โรงพยาบาลแม่วงก์</h1>
   <p id="dashboardLoadStatus" role="status" aria-live="polite">กำลังเตรียมข้อมูลล่าสุด กรุณารอสักครู่…</p>
   <button id="dashboardLoadRetry" type="button" hidden>ลองโหลดอีกครั้ง</button>
   <noscript><p>กรุณาเปิด JavaScript เพื่อแสดงข้อมูลแดชบอร์ด</p></noscript>
  </div>
  <div id="dashboardSkeleton" aria-hidden="true">
   <div class="dashboard-skeleton-grid">
    <div class="dashboard-skeleton-card">ผู้ป่วยนอก<div class="dashboard-skeleton-line tall"></div><div class="dashboard-skeleton-line"></div></div>
    <div class="dashboard-skeleton-card">คลินิกโรคเรื้อรัง<div class="dashboard-skeleton-line tall"></div><div class="dashboard-skeleton-line"></div></div>
    <div class="dashboard-skeleton-card">อุบัติเหตุฉุกเฉิน<div class="dashboard-skeleton-line tall"></div><div class="dashboard-skeleton-line"></div></div>
   </div>
   <div class="dashboard-skeleton-card">ภาพรวมจุดบริการและระยะเวลารอคอย<div class="dashboard-skeleton-line"></div><div class="dashboard-skeleton-map"></div></div>
  </div>
 </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/mis-dashboard-loader.js') }}?v={{ @filemtime(public_path('js/mis-dashboard-loader.js')) ?: 1 }}" defer></script>
@endpush
