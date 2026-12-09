@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/refer-disease-rank.css') }}?v=1">
<section class="rdr-page" id="referDiseaseReport" data-url="{{ route('refer.disease-rank.data') }}" data-today="{{ $today }}">
    <header class="rdr-heading"><div><span class="rdr-eyebrow">MAEWONG HOSPITAL · REFER OUT</span><h1>อันดับโรคส่งต่อผู้ป่วย</h1><p>ภาพรวมการส่งต่อออกจากโรงพยาบาล และวินิจฉัยหลักจาก HOSxP</p></div><a class="rdr-button" href="{{ route('refer.index') }}">ภาพรวม Refer ↗</a></header>
    <form class="rdr-filter rdr-panel" id="rdrForm">
        <label>วันที่ส่งต่อเริ่มต้น<input type="date" name="start_date" value="{{ $today }}" required></label>
        <label>ถึงวันที่<input type="date" name="end_date" value="{{ $today }}" required></label>
        <button class="rdr-button rdr-primary" type="submit" id="rdrLoad">แสดงสถิติ</button>
        <button class="rdr-button" type="button" id="rdrPrint" disabled>พิมพ์สรุป</button>
        <div class="rdr-quick"><span>ช่วงเวลา</span><button type="button" data-period="today">วันนี้</button><button type="button" data-period="month">เดือนนี้</button><button type="button" data-period="last-month">เดือนก่อน</button><button type="button" data-period="fiscal">ปีงบประมาณนี้</button></div>
    </form>
    <p id="rdrStatus" class="rdr-status" role="status" aria-live="polite">กำลังเตรียมข้อมูลสรุป…</p>
    <p class="rdr-privacy">แสดงเฉพาะข้อมูลเชิงสถิติ · ไม่มีข้อมูลผู้ป่วยรายบุคคลบนหน้านี้หรือไฟล์ส่งออก</p>
    <div id="rdrResults" hidden>
        <div class="rdr-report-title"><h2>สรุป Refer out</h2><p id="rdrPeriod"></p></div>
        <div class="rdr-kpis" id="rdrKpis"></div>
        <section class="rdr-panel rdr-quality"><div><span class="rdr-eyebrow">ความครบถ้วนของข้อมูล</span><h2>จากการส่งต่อ สู่ข้อมูลวินิจฉัย</h2><p id="rdrQualityText"></p></div><div class="rdr-quality-stats" id="rdrQuality"></div><p class="rdr-warnings" id="rdrWarnings" hidden></p></section>
        <div class="rdr-chart-grid">
            <section class="rdr-panel"><header class="rdr-section-title"><div><span class="rdr-eyebrow">DIAGNOSIS</span><h2>20 อันดับโรคแรก</h2></div><small>Visit ไม่ซ้ำต่อกลุ่มโรค</small></header><div id="rdrTopChart" class="rdr-bars"></div><p class="rdr-note">กราฟแสดง 20 อันดับแรก ตารางด้านล่างแสดงครบทั้ง 299 กลุ่มโรค</p></section>
            <section class="rdr-panel"><header class="rdr-section-title"><div><span class="rdr-eyebrow">TREND</span><h2>แนวโน้มการส่งต่อ</h2></div></header><div class="rdr-legend"><span><i></i>จับคู่ HOSxP ได้</span><span><i class="rdr-amber"></i>ยังจับคู่ไม่ได้</span></div><div id="rdrTrend" class="rdr-trend" role="img" aria-label="แนวโน้มจำนวนส่งต่อในช่วงที่เลือก"></div><p class="rdr-note" id="rdrTrendNote"></p><div id="rdrVisitTypes" class="rdr-type-stats"></div></section>
        </div>
        <section class="rdr-panel rdr-ranking"><header class="rdr-section-title"><div><span class="rdr-eyebrow">299 DISEASE GROUPS · PDX</span><h2>อันดับโรคทั้งหมด</h2><p class="rdr-note">ใช้ PDX จาก vn_stat.pdx และเกณฑ์กลุ่มโรค 1–299 ตามที่หน่วยบริการกำหนด</p></div><button class="rdr-button" id="rdrCsv" type="button" disabled>ส่งออกสถิติ CSV</button></header>
            <div class="rdr-table-controls"><label>ค้นหากลุ่มโรค ชื่อกลุ่ม หรือ ICD-10<input id="rdrSearch" type="search" placeholder="เช่น 104, I10 หรือชื่อกลุ่มโรค"></label><label>จัดอันดับตาม<select id="rdrSort"><option value="visits">จำนวนครั้ง (Visit ไม่ซ้ำ)</option><option value="group">ลำดับกลุ่ม 1–299</option><option value="referrals">ครั้งส่งต่อ</option><option value="patients">ผู้ป่วยไม่ซ้ำต่อโรค</option></select></label><p id="rdrRankCount"></p></div>
            <div class="rdr-scroll" tabindex="0" aria-label="ตารางอันดับโรค เลื่อนด้านข้างได้"><table class="rdr-table"><thead><tr><th>อันดับ</th><th>กลุ่มโรค</th><th>ชื่อกลุ่มโรค / ICD-10 ที่พบ</th><th>Visit</th><th>ส่งต่อ (ครั้ง)</th><th>ผู้ป่วยไม่ซ้ำ</th><th>OPD</th><th>มี Admit</th><th>ประเภทไม่ครบ</th><th>% Visit ที่จัดกลุ่มได้</th></tr></thead><tbody id="rdrRankRows"></tbody></table></div>
            <div class="rdr-pagination"><button type="button" class="rdr-button" id="rdrPrev">← ก่อนหน้า</button><span id="rdrPage"></span><button type="button" class="rdr-button" id="rdrNext">ถัดไป →</button></div>
            <p class="rdr-note">นับ VN และ HN ไม่ซ้ำภายในแต่ละกลุ่ม หาก Visit มี PDX หลายแถวและอยู่ต่างกลุ่ม ผลรวมรายกลุ่มอาจเกิน Visit ทั้งหมด ผู้ป่วยที่ไม่มี HN ไม่ถูกนับเป็นผู้ป่วยไม่ซ้ำ</p>
        </section>
        <div class="rdr-demographics" id="rdrDemographics"></div>
        <div class="rdr-breakdowns" id="rdrBreakdowns"></div>
        <section class="rdr-panel rdr-method"><h2>นิยามและขอบเขต</h2><ul><li>เฉพาะตาราง Refer out กรองด้วยวันที่ส่งต่อ รวมวันเริ่มต้นและวันสิ้นสุด แยกรายการที่ระบุยกเลิกออกจากยอดส่งต่อ</li><li>ค้น VN ตรงตัว หรือค้น AN ผ่าน ipt เพื่อหา VN ไม่ตัดเลขศูนย์นำหน้า และไม่กรองวันรับบริการซ้ำกับวันส่งต่อ</li><li>ใช้ vn_stat.pdx จัดกลุ่ม 1–299 โดยคง CASE, LIKE, BETWEEN และชื่อกลุ่มตาม SQL ที่หน่วยบริการส่งมา สำหรับ AN จะใช้ PDX ของ VN ที่เชื่อมได้ ไม่ใช้วินิจฉัยจำหน่ายจาก iptdiag แทน</li><li>จำนวนครั้งส่งต่อ นับเลข Refer ไม่ซ้ำ · จำนวน Visit นับ VN ไม่ซ้ำ · จำนวนผู้ป่วยนับ HN ไม่ซ้ำเฉพาะที่เชื่อมได้</li><li>ร้อยละรายกลุ่มเทียบกับ Visit ที่จัดกลุ่ม 1–299 ได้ อายุคำนวณ ณ วันส่งต่อครั้งแรกของ Visit ในช่วงที่เลือก เพศและสิทธิ์สรุปตาม Visit ไม่ซ้ำ</li><li>ประเภท OPD / มี Admit อ้างอิงข้อมูล HOSxP ส่วนประเภทส่งต่อและรหัสระดับความเร่งด่วนอ้างอิงฐาน Refer โดยตรง</li><li>ข้อมูลนี้ใช้ติดตามการส่งต่อของหน่วยบริการ อ่านอย่างเดียว และแสดงสถิติรวมเท่านั้น</li></ul><p id="rdrGenerated"></p></section>
    </div>
</section>
<script src="{{ asset('js/refer-disease-rank.js') }}?v=1" defer></script>
@endsection
