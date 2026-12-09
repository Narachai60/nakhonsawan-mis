@extends('layouts.app')
@section('body-class', 'cmi-layout')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/cmi-dashboard.css') }}?v=1">
@endpush
@section('content')
<div class="cmi-app" id="cmiApp" data-endpoint="{{ route('cmi.data') }}" data-current-year="{{ $currentYear }}">
    <header class="cmi-heading">
        <div><div class="cmi-eyebrow">MAEWONG HOSPITAL · CMI@MoPH</div><h1>แดชบอร์ด CMI</h1><p>{{ $hospitalName }} <span class="cmi-code">{{ $hospitalCode }}</span> · สรุปผลการส่งข้อมูลผู้ป่วยใน</p></div>
        <div class="cmi-actions"><a class="cmi-btn" href="https://cmi.moph.go.th/util/default/index" target="_blank" rel="noopener noreferrer">ดูเว็บต้นทาง ↗</a><button type="button" class="cmi-btn" id="cmiCsv" disabled>↓ CSV</button><button type="button" class="cmi-btn cmi-primary" id="cmiPrint" disabled>พิมพ์ / PDF</button></div>
    </header>
    <section class="cmi-filter-panel" aria-label="เลือกปีงบประมาณ">
        <form id="cmiFilter" data-ajax-form="true"><label>ปีงบประมาณ พ.ศ.<select name="year" id="cmiYear">@foreach($years as $year)<option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}{{ $year === $currentYear ? ' · ปีปัจจุบัน' : '' }}</option>@endforeach</select></label><button class="cmi-btn cmi-primary" type="submit">แสดงข้อมูล</button><p>อ่านจาก CMI@MoPH ผ่านเซิร์ฟเวอร์<br>เก็บผล {{ (int) config('cmi.cache_seconds', 1800) / 60 }} นาที · แสดงเฉพาะข้อมูลสรุป</p></form>
        <div class="cmi-source-note"><span class="cmi-live-dot"></span> ข้อมูลหลังส่งและประมวลผล CMI ไม่ใช่ยอดผู้ป่วยสดจาก HOSxP</div>
    </section>
    <div id="cmiStatus" class="cmi-status" role="status" aria-live="polite">กำลังเตรียมรายงาน…</div>
    <div id="cmiSkeleton" class="cmi-skeleton" aria-hidden="true"><div></div><div></div><div></div><div></div><div></div><div></div></div>
    <noscript><p class="cmi-alert">กรุณาเปิด JavaScript เพื่อเลือกปีงบประมาณและแสดงกราฟ</p></noscript>

    <article id="cmiReport" hidden aria-label="รายงาน CMI โรงพยาบาลแม่วงก์">
        <div id="cmiStale" class="cmi-alert" role="status" hidden></div>
        <section class="cmi-hero"><div><span class="cmi-eyebrow">CASE MIX INDEX</span><h2 id="cmiPeriod"></h2><p id="cmiHospital"></p><div class="cmi-hero-tags"><span id="cmiGrouper"></span><span id="cmiCoverage"></span></div></div><div class="cmi-hero-update"><span>วันที่ส่งข้อมูลล่าสุดจากต้นทาง</span><strong id="cmiSourceDate"></strong><small id="cmiFetched"></small></div></section>
        <div id="cmiEmpty" class="cmi-empty" hidden><div class="cmi-empty-symbol">—</div><h3>ยังไม่มีข้อมูลรายงานสำหรับปีนี้</h3><p>ต้นทางยังไม่มีรายการสำหรับโรงพยาบาลและปีที่เลือก จึงไม่แสดงยอดเป็นศูนย์</p></div>
        <div id="cmiDataArea">
            <div class="cmi-kpis" id="cmiKpis"></div>
            <div class="cmi-insights" id="cmiInsights"></div>
            <div class="cmi-section-head"><div><h2>ภาพรวมตามเดือน</h2><p>เดือนที่ยังไม่มีรายงานจะแสดงเป็น “—” และไม่เชื่อมเส้นกราฟข้ามเดือนนั้น</p></div><span class="cmi-tag">ปีงบประมาณ ต.ค.–ก.ย.</span></div>
            <div class="cmi-chart-grid">
                <section class="cmi-panel cmi-wide"><div class="cmi-panel-head"><div><span class="cmi-chart-no">01</span><h3>CMI เทียบเกณฑ์</h3><p>ค่า CMI และเกณฑ์ของแต่ละเดือนจากต้นทาง</p></div><div class="cmi-legend"><span><i class="cmi-dot"></i> CMI</span><span><i class="cmi-dashed"></i> เกณฑ์</span></div></div><div class="cmi-chart-scroll" tabindex="0" aria-label="กราฟ CMI รายเดือน เลื่อนในแนวนอนเพื่อดูทุกเดือน"><div id="cmiTrend"></div></div></section>
                <section class="cmi-panel cmi-wide"><div class="cmi-panel-head"><div><span class="cmi-chart-no">02</span><h3>ปริมาณและผลการให้บริการ</h3><p id="cmiVolumeDescription"></p></div><label class="cmi-chart-select">ตัวชี้วัด<select id="cmiVolumeMetric"><option value="adjrw">Total AdjRW</option><option value="submitted">จำนวนส่ง</option><option value="calculated">จำนวนคำนวณ</option><option value="bed_days">วันนอนรวม</option><option value="occupancy">อัตราครองเตียง</option></select></label></div><div class="cmi-chart-scroll" tabindex="0" aria-label="กราฟปริมาณบริการรายเดือน"><div id="cmiVolume"></div></div></section>
                <section class="cmi-panel"><div class="cmi-panel-head"><div><span class="cmi-chart-no">03</span><h3>กลุ่มหัตถการ</h3><p>จำนวนราย OR และ Non-OR ตามรายงานต้นทาง</p></div></div><div id="cmiProcedures"></div></section>
                <section class="cmi-panel"><div class="cmi-panel-head"><div><span class="cmi-chart-no">04</span><h3>สถานะข้อมูลที่ส่ง</h3><p>รายละเอียดการจัดกลุ่มและรายการเฉพาะ</p></div></div><div id="cmiQuality"></div></section>
            </div>
            <section class="cmi-panel cmi-table-panel"><div class="cmi-panel-head"><div><h2>รายละเอียดรายเดือน</h2><p>ยอดรวมใช้ค่าที่ CMI@MoPH รายงาน โดยไม่เฉลี่ยค่า CMI หรืออัตราครองเตียงรายเดือนเอง</p></div><label>ตาราง<select id="cmiTableMode"><option value="main">ข้อมูลหลัก</option><option value="quality">หัตถการและคุณภาพข้อมูล</option></select></label></div><div id="cmiTable" class="cmi-table-scroll" tabindex="0" aria-label="ตารางสรุป CMI รายเดือน เลื่อนในแนวนอนเพื่อดูทุกคอลัมน์"></div><p class="cmi-table-hint">CSV ส่งออกข้อมูลครบทุกคอลัมน์ รวมวันที่ส่งข้อมูลของแต่ละเดือน</p></section>
        </div>
        <details class="cmi-method" open><summary>ขอบเขตและวิธีอ่านรายงาน</summary><div class="cmi-method-grid"><p><strong>แหล่งข้อมูล</strong> รายงาน “สรุปการส่งข้อมูล” ของ CMI@MoPH เฉพาะ {{ $hospitalName }} รหัส {{ $hospitalCode }} ไม่ได้นำยอด HOSxP มาคำนวณแทน</p><p><strong>ข้อมูลสองช่วงเวลา</strong> เดือนในกราฟคือเดือนที่รายงาน ส่วนวันที่ส่งข้อมูลคือวันที่ต้นทางรับข้อมูลเดือนนั้น และเวลาอ่านล่าสุดคือเวลาที่ MIS อ่านสำเนามา</p><p><strong>CMI และเกณฑ์</strong> ใช้ค่าที่ต้นทางแสดง รวมถึงยอดสะสมทั้งปี ตัวเลขรายเดือนที่ปัดเศษแล้วอาจคำนวณย้อนกลับได้คลาดเคลื่อนเล็กน้อย</p><p><strong>อัตราครองเตียง</strong> ใช้จำนวนเตียงและค่าจาก CMI ซึ่งอาจเกิน 100% ได้ ไม่ใช่จำนวนเตียงว่าง ณ ขณะนี้ของแดชบอร์ด IPD</p><p><strong>Isolate + HRC</strong> Isolate คือ Community / Home Isolation (PDx Z290) และ HRC คือ High Risk Contact (PDx Z208) ตามหมายเหตุในรายงานต้นทาง</p><p><strong>เมื่อเว็บต้นทางขัดข้อง</strong> แสดงสำเนาที่เคยอ่านสำเร็จพร้อมคำเตือน หากยังไม่มีสำเนาของปีนั้น จะแจ้งว่าโหลดไม่ได้ ไม่แทนด้วยตัวเลขจำลองหรือศูนย์</p></div></details>
        <footer class="cmi-footer">{{ $hospitalName }} · CMI@MoPH · อ่านเฉพาะข้อมูลสรุป ไม่มีข้อมูลผู้ป่วยรายบุคคล และไม่มีการแก้ไข HOSxP</footer>
    </article>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/cmi-dashboard.js') }}?v=1" defer></script>
@endpush
