@extends('layouts.app')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/opd-report.css') }}?v=2">
@endpush
@section('content')
<div id="opdReportApp" class="opr-app" data-endpoint="{{ route('opd.report.data') }}" data-today="{{ $today }}">
    <div class="opr-controls">
        <div><div class="opr-eyebrow">MAEWONG HOSPITAL · OPD</div><h1>สรุปแผนกผู้ป่วยนอก</h1><p>ภาพรวม 7 แผนก · รายงาน A4 แนวตั้ง 1 แผ่น</p></div>
        <form id="oprFilters" class="opr-filters" data-ajax-form="true">
            <label>วันที่เริ่มต้น<input type="date" name="start_date" value="{{ $today }}" max="{{ $today }}" required></label>
            <label>ถึงวันที่<input type="date" name="end_date" value="{{ $today }}" max="{{ $today }}" required></label>
            <button class="opr-btn opr-primary" type="submit">แสดงรายงาน</button>
            <button class="opr-btn" id="oprPrint" type="button" disabled>พิมพ์ / บันทึก PDF</button>
        </form>
        <div class="opr-quick"><span>ช่วงเวลา</span><button type="button" data-period="today">วันนี้</button><button type="button" data-period="yesterday">เมื่อวาน</button><button type="button" data-period="month">เดือนนี้</button><button type="button" data-period="fiscal">ปีงบประมาณนี้</button><button type="button" id="oprDetails" disabled>ดูตารางข้อมูลเต็ม ↗</button></div>
    </div>
    <div id="oprStatus" class="opr-status" role="status" aria-live="polite">กำลังจัดเตรียมรายงาน…</div>
    <div class="opr-paper-wrap"><article id="oprPaper" class="opr-paper" aria-label="รายงานสรุปแผนกผู้ป่วยนอก A4"></article></div>
    <dialog id="oprDialog" class="opr-dialog">
        <div class="opr-dialog-head"><h2>รายละเอียดสถิติทั้งหมด</h2><button class="opr-btn" id="oprClose" type="button">ปิด ×</button></div>
        <p>รายการเพิ่มเติมสำหรับตรวจสอบบนหน้าจอ · หน้าพิมพ์ใช้รายงานสรุป A4 1 แผ่น</p>
        <label>หมวดข้อมูล <select id="oprDetailType"><option value="status">นัดหมายและสถานะบริการ</option><option value="rights">สิทธิการรักษาทั้งหมด</option><option value="diagnoses">การวินิจฉัยทั้งหมด</option><option value="doctors">แพทย์ทั้งหมด</option><option value="daily">ข้อมูลรายวัน</option><option value="departments">ข้อมูลแยกแผนก</option></select></label>
        <div class="opr-detail-table" id="oprDetailTable"></div>
    </dialog>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/opd-report.js') }}?v=3" defer></script>
@endpush
