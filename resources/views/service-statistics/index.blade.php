@extends('layouts.app')
@section('body-class', 'service-statistics-layout')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/service-statistics.css') }}?v=1">
@endpush
@section('content')
<div class="svs-app" id="serviceStatistics" data-endpoint="{{ route('service-statistics.data') }}" data-export="{{ route('service-statistics.export') }}" data-presets='@json($presets)' data-max-years="{{ $maxYears }}">
    <header class="svs-heading">
        <div><div class="svs-eyebrow">MAEWONG HOSPITAL · SERVICE ANALYTICS</div><h1>สถิติผู้มารับบริการ</h1><p>ภาพรวมผู้ป่วยนอกและผู้ป่วยใน · วิเคราะห์แนวโน้มตามปีงบประมาณ</p></div>
        <div class="svs-actions"><button type="button" class="svs-btn svs-excel" id="svsExcel" disabled>Export Excel</button><button type="button" class="svs-btn" id="svsCsv" disabled>↓ CSV</button><button type="button" class="svs-btn svs-primary" id="svsPrint" disabled>พิมพ์ / PDF</button></div>
    </header>

    <section class="svs-filters" aria-label="เลือกช่วงเวลารายงาน">
        <form id="svsFilters" data-ajax-form="true">
            <label>ตั้งแต่วันที่<input type="date" name="start_date" min="1900-01-01" max="{{ $today }}" value="{{ $presets['three']['start'] }}" required></label>
            <label>ถึงวันที่<input type="date" name="end_date" min="1900-01-01" max="{{ $today }}" value="{{ $presets['three']['end'] }}" required></label>
            <button class="svs-btn svs-primary" type="submit">แสดงสถิติ <span aria-hidden="true">↗</span></button>
            <span class="svs-filter-hint">รวมวันแรกและวันสุดท้าย<br>เลือกย้อนหลังได้ครั้งละไม่เกิน {{ $maxYears }} ปี</span>
        </form>
        <div class="svs-presets"><span>ช่วงเวลาด่วน</span><button type="button" data-period="month">เดือนนี้</button><button type="button" data-period="fiscal">ปีงบประมาณนี้</button><button type="button" data-period="previous">ปีงบประมาณก่อน</button><button type="button" data-period="three">3 ปีงบประมาณล่าสุดที่สิ้นสุดแล้ว</button></div>
    </section>
    <div id="svsStatus" class="svs-status" role="status" aria-live="polite">กำลังเตรียมรายงาน…</div>
    <div id="svsSkeleton" class="svs-skeleton" aria-hidden="true"><div></div><div></div><div></div><div></div><div></div><div></div></div>
    <noscript><div class="svs-status svs-error">กรุณาเปิด JavaScript เพื่อเลือกช่วงเวลาและดูกราฟสถิติ</div></noscript>

    <article id="svsReport" hidden aria-label="รายงานสถิติผู้มารับบริการ">
        <div class="svs-report-head"><div><span class="svs-eyebrow">SERVICE OVERVIEW</span><h2 id="svsRange"></h2><p id="svsSnapshot"></p></div><span class="svs-scope">OPD ทุกแผนก · IPD ทุก ward</span></div>
        <div class="svs-kpis" id="svsKpis"></div>
        <div class="svs-insights" id="svsInsights"></div>

        <div class="svs-chart-toolbar"><div><h2>มองแนวโน้มให้ชัดขึ้น</h2><p>เปลี่ยนตัวชี้วัดเพื่อเปรียบเทียบในกราฟทั้ง 3 แบบ</p></div><div class="svs-selects"><label>ตัวชี้วัด<select id="svsMetric"><option value="visits">จำนวนครั้ง / รายรับไว้</option><option value="persons">จำนวนคนไม่ซ้ำ</option></select></label><label>กลุ่มบริการ<select id="svsSource"><option value="both">OPD และ IPD</option><option value="opd">ผู้ป่วยนอก OPD</option><option value="ipd">ผู้ป่วยใน IPD</option></select></label></div></div>
        <p class="svs-print-metric" id="svsPrintMetric"></p>
        <div class="svs-chart-grid">
            <section class="svs-panel svs-wide"><div class="svs-panel-head"><div><span class="svs-chart-number">01</span><h3>เปรียบเทียบรายไตรมาส</h3><p>Q1 ต.ค.–ธ.ค. · Q2 ม.ค.–มี.ค. · Q3 เม.ย.–มิ.ย. · Q4 ก.ค.–ก.ย.</p></div><div class="svs-legend" data-legend></div></div><div class="svs-chart-scroll" tabindex="0" aria-label="กราฟรายไตรมาส เลื่อนแนวนอนเพื่อดูทุกช่วงเวลา"><div id="svsQuarterChart"></div></div></section>
            <section class="svs-panel svs-wide"><div class="svs-panel-head"><div><span class="svs-chart-number">02</span><h3>แนวโน้มรายเดือน</h3><p>ติดตามการเปลี่ยนแปลงและช่วงที่มีการใช้บริการสูง</p></div><div class="svs-legend" data-legend></div></div><div class="svs-chart-scroll" tabindex="0" aria-label="กราฟรายเดือน เลื่อนแนวนอนเพื่อดูทุกเดือน"><div id="svsMonthChart"></div></div></section>
            <section class="svs-panel"><div class="svs-panel-head"><div><span class="svs-chart-number">03</span><h3>ภาพรวมรายปีงบประมาณ</h3><p>นับคนไม่ซ้ำภายในแต่ละปีงบประมาณ</p></div></div><div class="svs-legend" data-legend></div><div class="svs-chart-scroll" tabindex="0" aria-label="กราฟรายปีงบประมาณ"><div id="svsYearChart"></div></div></section>
            <section class="svs-panel"><div class="svs-panel-head"><div><span class="svs-chart-number">04</span><h3>สัดส่วนการใช้บริการ</h3><p>คิดจากจำนวนครั้ง OPD และรายรับไว้ IPD ทั้งช่วง</p></div><span class="svs-tag">จำนวนครั้ง</span></div><div id="svsDonut"></div></section>
        </div>

        <section class="svs-panel svs-table-panel"><div class="svs-panel-head"><div><h2>ตารางสถิติเปรียบเทียบ</h2><p>คนเดียวกันอาจปรากฏในหลายช่วงเวลา ยอดคนรวมจึงคำนวณแยกจากแถวรายละเอียด</p></div><label class="svs-table-select">แสดงข้อมูล<select id="svsGrain"><option value="quarter">รายไตรมาส</option><option value="month">รายเดือน</option><option value="year">รายปีงบประมาณ</option></select></label></div><div id="svsTable" class="svs-table-scroll" tabindex="0" aria-label="ตารางข้อมูล เลื่อนแนวนอนเพื่อดูทุกคอลัมน์"></div><p class="svs-table-note">* ช่วงที่มีเครื่องหมายดอกจันแสดงข้อมูลไม่เต็มเดือน / ไตรมาส / ปี ตามวันที่ที่เลือก · CSV ใช้ช่วงย่อยเดียวกับตารางนี้</p></section>

        <details class="svs-method" open><summary>วิธีนับและขอบเขตข้อมูล</summary><div class="svs-method-grid"><p><strong>ผู้ป่วยนอก (OPD)</strong> นับทุกรายการใน ovst ตาม vstdate รวมทุกแผนก ไม่มีการตัด PCU หรือแผนกใดออก</p><p><strong>ผู้ป่วยใน (IPD)</strong> นับทุกรายการใน ipt ตาม regdate รวมทุก ward เป็นยอดรับไว้ในช่วงวันที่ ไม่ใช่ยอดครองเตียงปัจจุบัน</p><p><strong>จำนวนคน / จำนวนครั้ง</strong> คน = COUNT(DISTINCT hn) ภายในช่วงนั้น แยก OPD/IPD · ครั้ง = จำนวนแถวบริการตาม SQL · คนรวมสองกลุ่มนับ HN ไม่ซ้ำร่วมกัน</p><p><strong>ปีงบประมาณไทย</strong> 1 ต.ค.–30 ก.ย. โดยเลื่อนวันบริการ +3 เดือนเพื่อจัดปีและไตรมาส เช่น ต.ค. 2566 อยู่ Q1 ปีงบฯ 2567</p><p><strong>การอ่านกราฟ</strong> แต่ละจุดนับคนไม่ซ้ำเฉพาะช่วงของจุดนั้น การบวกจำนวนคนข้ามเดือน/ไตรมาส/ปี หรือบวก OPD กับ IPD อาจนับคนเดิมซ้ำ</p><p><strong>ข้อมูลสรุปเท่านั้น</strong> อ่าน PostgreSQL เดิม ไม่มีการแก้ข้อมูล HOSxP และไม่ส่ง HN, VN, AN ชื่อ หรือเลขบัตรประชาชนมาที่หน้านี้ · เก็บผลคำนวณชั่วคราว 5 นาที</p></div><p id="svsQuality" class="svs-quality" hidden></p></details>
        <footer class="svs-footer">โรงพยาบาลแม่วงก์ · รายงานสถิติผู้มารับบริการ · ข้อมูลอาจเปลี่ยนเมื่อมีการบันทึกย้อนหลัง</footer>
    </article>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/service-statistics.js') }}?v=1" defer></script>
@endpush
