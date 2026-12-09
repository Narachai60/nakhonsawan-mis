@extends('layouts.app')

@push('styles')
<style>
    .campus-tour-page { min-width: 0; }
    .campus-tour-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; padding: 18px 20px; margin-bottom: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; }
    .campus-tour-heading h1 { font-size: 21px; color: #1e4d8c; line-height: 1.5; margin: 0 0 3px; }
    .campus-tour-heading p { color: #64748b; font-size: 13px; line-height: 1.7; margin: 0; }
    .campus-tour-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .campus-tour-link { display: inline-flex; gap: 8px; align-items: center; justify-content: center; min-height: 42px; padding: 9px 14px; border: 1px solid #dce5ef; border-radius: 9px; background: #fff; color: #1e4d8c; font-weight: 600; }
    .campus-tour-link-primary { background: #1e4d8c; color: #fff; border-color: #1e4d8c; }
    .campus-tour-link:hover { filter: brightness(.96); }
    .campus-tour-link:focus-visible { outline: 3px solid #60a5fa; outline-offset: 3px; }
    .campus-tour-frame { display: block; width: 100%; height: calc(100vh - 186px); height: calc(100dvh - 186px); min-height: 580px; border: 1px solid #d6e1d9; border-radius: 12px; background: #dbe8df; }
    .campus-tour-note { font-size: 12px; color: #64748b; line-height: 1.7; margin: 10px 2px 0; }
    @media (max-width: 768px) {
        .campus-tour-heading { padding: 14px; gap: 11px; }
        .campus-tour-heading h1 { font-size: 18px; }
        .campus-tour-actions { width: 100%; }
        .campus-tour-link { flex: 1 1 auto; font-size: 12px; }
        .campus-tour-frame { min-height: 620px; border-radius: 10px; }
    }
</style>
@endpush

@section('content')
<section class="campus-tour-page" aria-labelledby="campus-tour-title">
    <header class="campus-tour-heading">
        <div>
            <h1 id="campus-tour-title">แผนที่โรงพยาบาล 3D</h1>
            <p>โรงพยาบาลแม่วงก์ · เลือกอาคาร หมุนดูภาพรวม และเดินสำรวจพื้นที่</p>
        </div>
        <nav class="campus-tour-actions" aria-label="การแสดงแผนที่">
            <a class="campus-tour-link" href="{{ route('dashboard') }}"><i class="fas fa-home" aria-hidden="true"></i> กลับ Dashboard</a>
            <a class="campus-tour-link campus-tour-link-primary" href="{{ route('campus-tour.viewer') }}" target="_blank" rel="noopener"><i class="fas fa-expand" aria-hidden="true"></i> เปิดเต็มพื้นที่ ↗</a>
        </nav>
    </header>
    <iframe class="campus-tour-frame" src="{{ route('campus-tour.viewer') }}" title="เดินสำรวจแผนที่ 3 มิติ โรงพยาบาลแม่วงก์" allow="fullscreen" allowfullscreen></iframe>
    <p class="campus-tour-note">เลือก “เดินสำรวจ” แล้วคลิกภายในแผนที่เพื่อใช้ W A S D หรือปุ่มลูกศร · มือถือใช้จอยบนหน้าจอ · รูปทรงและความสูงอาคารเป็นการประมาณจากภาพอ้างอิง</p>
</section>
@endsection
