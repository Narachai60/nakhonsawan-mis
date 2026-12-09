@extends('layouts.app')

@section('content')

<style>
    .er-page, .er-page * { box-sizing: border-box; }
    .er-page { min-height: calc(100vh - 60px); padding: 26px; background:#f4f7fb; color:#0f172a; }
    .er-header { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:18px; }
    .er-title { margin:0 0 6px; font-size:30px; line-height:1.2; font-weight:950; color:#0f2a5f; }
    .er-subtitle { color:#64748b; font-size:14px; line-height:1.6; }
    .er-chip-wrap { display:flex; flex-wrap:wrap; gap:8px; justify-content:flex-end; }
    .er-chip { border:1px solid #dbeafe; border-radius:999px; padding:7px 11px; background:#eef4ff; color:#1d4ed8; font-size:12px; font-weight:850; white-space:nowrap; }
    .er-card { margin-bottom:18px; border:1px solid #e8eef8; border-radius:22px; background:#fff; box-shadow:0 14px 35px rgba(15,23,42,.06); overflow:hidden; }
    .er-card-body { padding:20px; }
    .er-filter-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr) repeat(4, auto); align-items:end; gap:12px; }
    .er-form-group label { display:block; margin-bottom:6px; color:#334155; font-size:13px; font-weight:850; }
    .er-input { width:100%; height:42px; padding:0 12px; border:1px solid #cbd5e1; border-radius:12px; background:#fff; color:#0f172a; outline:none; font-size:14px; }
    .er-input:focus { border-color:#2563eb; box-shadow:0 0 0 3px rgba(37,99,235,.12); }
    .er-btn { display:inline-flex; align-items:center; justify-content:center; gap:7px; height:42px; padding:0 14px; border:1px solid #cbd5e1; border-radius:12px; background:#fff; color:#334155; font-size:13px; font-weight:900; cursor:pointer; text-decoration:none; white-space:nowrap; transition:.15s ease; }
    .er-btn:hover { background:#f1f5f9; color:#0f172a; text-decoration:none; }
    .er-btn-primary { border-color:#1d4ed8; background:#1d4ed8; color:#fff; }
    .er-btn-primary:hover { border-color:#1e40af; background:#1e40af; color:#fff; }
    .er-filter-meta { margin-top:12px; color:#64748b; font-size:12px; line-height:1.55; }
    .er-alert { display:none; margin-bottom:18px; border:1px solid #fecaca; border-radius:16px; padding:14px 16px; background:#fef2f2; color:#991b1b; font-size:13px; font-weight:800; white-space:pre-wrap; }
    .er-alert.is-show { display:block; }
    .er-info { margin-bottom:18px; border:1px solid #bfdbfe; border-radius:16px; padding:13px 15px; background:#eff6ff; color:#1e40af; font-size:13px; line-height:1.55; }
    .er-kpi-grid { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:14px; margin-bottom:18px; }
    .er-kpi { position:relative; min-height:125px; overflow:hidden; padding:18px; border:1px solid #e8eef8; border-radius:20px; background:#fff; box-shadow:0 12px 30px rgba(15,23,42,.06); }
    .er-kpi:after { content:""; position:absolute; right:-24px; top:-24px; width:80px; height:80px; border-radius:999px; background:#eff6ff; }
    .er-kpi-label,.er-kpi-value,.er-kpi-note { position:relative; z-index:1; }
    .er-kpi-label { color:#64748b; font-size:12px; font-weight:850; line-height:1.4; }
    .er-kpi-value { margin-top:11px; color:#0f172a; font-size:29px; line-height:1; font-weight:950; }
    .er-kpi-note { margin-top:8px; color:#64748b; font-size:12px; line-height:1.45; }
    .er-kpi-danger:after { background:#fff1f2; }
    .er-kpi-danger .er-kpi-value { color:#be123c; }
    .er-kpi-warning:after { background:#fff7ed; }
    .er-kpi-warning .er-kpi-value { color:#c2410c; }
    .er-grid-2 { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; margin-bottom:18px; }
    .er-grid-3 { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:18px; margin-bottom:18px; }
    .er-section-title { margin-bottom:4px; color:#0f172a; font-size:18px; font-weight:950; }
    .er-section-subtitle { margin-bottom:14px; color:#64748b; font-size:13px; line-height:1.5; }
    .er-chart-box { position:relative; height:310px; min-height:310px; max-height:310px; overflow:hidden; }
    .er-chart-box.er-chart-sm { height:235px; min-height:235px; max-height:235px; }
    .er-chart-box.er-chart-lg { height:365px; min-height:365px; max-height:365px; }
    .er-chart-box > canvas { display:block !important; width:100% !important; height:100% !important; max-height:100% !important; }
    .er-table-wrap { overflow-x:auto; }
    .er-table { width:100%; border-collapse:collapse; font-size:13px; }
    .er-table th { padding:11px 12px; background:#f8fafc; color:#475569; border-bottom:1px solid #e2e8f0; text-align:left; font-weight:900; white-space:nowrap; }
    .er-table td { padding:11px 12px; border-bottom:1px solid #edf2f7; color:#334155; vertical-align:middle; }
    .er-table tbody tr:hover td { background:#f8fbff; }
    .er-table td.er-number,.er-table th.er-number { text-align:right; }
    .er-badge { display:inline-flex; align-items:center; justify-content:center; min-width:48px; border-radius:999px; padding:5px 8px; background:#eff6ff; color:#1d4ed8; font-size:12px; font-weight:900; }
    .er-list { margin:0; padding:0; list-style:none; }
    .er-list li { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:10px 0; border-bottom:1px dashed #e2e8f0; }
    .er-list li:last-child { border-bottom:0; padding-bottom:0; }
    .er-list-name { color:#334155; font-size:13px; font-weight:850; line-height:1.45; }
    .er-list-count { flex:0 0 auto; color:#1d4ed8; font-size:13px; font-weight:950; }
    .er-empty { padding:32px 15px; text-align:center; color:#64748b; font-size:13px; line-height:1.55; }
    .er-loading { display:none; position:fixed; inset:0; z-index:1050; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.25); backdrop-filter:blur(2px); }
    .er-loading.is-show { display:flex; }
    .er-loading-card { min-width:250px; padding:24px; border-radius:18px; background:#fff; box-shadow:0 18px 50px rgba(15,23,42,.22); text-align:center; color:#334155; font-weight:850; }
    .er-spinner { width:38px; height:38px; margin:0 auto 12px; border:4px solid #dbeafe; border-top-color:#1d4ed8; border-radius:50%; animation:erSpin .75s linear infinite; }
    @keyframes erSpin { to { transform:rotate(360deg); } }
    .er-hidden { display:none !important; }

    /*
     * สีมาตรฐาน Triage
     * Resuscitate = แดง
     * Emergency = ชมพู
     * Urgency = เหลือง
     * Semi Urgency = เขียว
     * Non Urgency = ขาว (เพิ่มเส้นขอบเทาเพื่อให้มองเห็นบนพื้นขาว)
     */
    .er-triage-guide {
        display:flex;
        flex-wrap:wrap;
        gap:7px;
        margin:0 0 10px;
    }
    .er-triage-guide-item {
        display:inline-flex;
        align-items:center;
        gap:6px;
        color:#475569;
        font-size:11px;
        font-weight:800;
        white-space:nowrap;
    }
    .er-triage-guide-dot {
        width:11px;
        height:11px;
        flex:0 0 auto;
        border-radius:3px;
        border:1px solid transparent;
    }
    .er-triage-resuscitate { background:#dc2626; }
    .er-triage-emergency { background:#ec4899; }
    .er-triage-urgency { background:#facc15; }
    .er-triage-semi-urgency { background:#16a34a; }
    .er-triage-non-urgency { background:#ffffff; border-color:#94a3b8; }
    .er-triage-unknown { background:#64748b; }

    @media (max-width:1400px){ .er-kpi-grid { grid-template-columns:repeat(3,minmax(0,1fr)); } }
    @media (max-width:1050px){ .er-header{flex-direction:column}.er-chip-wrap{justify-content:flex-start}.er-filter-grid,.er-grid-2,.er-grid-3{grid-template-columns:1fr;} }
    @media (max-width:700px){ .er-page{padding:14px}.er-title{font-size:23px}.er-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr));}.er-kpi-value{font-size:24px}.er-filter-grid{grid-template-columns:1fr;}.er-chart-box,.er-chart-box.er-chart-lg{height:255px;min-height:255px;max-height:255px}.er-chart-box.er-chart-sm{height:220px;min-height:220px;max-height:220px} }
</style>

<div class="er-page mis-page">
    <div class="er-header">
        <div>
            <h1 class="er-title">Dashboard ห้องฉุกเฉิน ER</h1>
            <div class="er-subtitle">สรุปปริมาณผู้รับบริการ ภาระงาน เวลามาถึง โรคสำคัญ การ Admit การส่งต่อ และการกลับมาซ้ำภายใน 72 ชั่วโมง</div>
        </div>
        <div class="er-chip-wrap">
            <span class="er-chip">Emergency Department</span>
            <span class="er-chip">er_regist + ovst</span>
            <span class="er-chip">Aggregate Statistics</span>
        </div>
    </div>

    <div class="er-card">
        <div class="er-card-body">
            <form id="erFilterForm">
                <div class="er-filter-grid">
                    <div class="er-form-group">
                        <label for="erStartDate">วันที่เริ่มต้น</label>
                        <input id="erStartDate" type="date" class="er-input" value="{{ $startDate }}">
                    </div>
                    <div class="er-form-group">
                        <label for="erEndDate">วันที่สิ้นสุด</label>
                        <input id="erEndDate" type="date" class="er-input" value="{{ $endDate }}">
                    </div>
                    <button type="submit" class="er-btn er-btn-primary"><i class="fas fa-search"></i> โหลดข้อมูล</button>
                    <button type="button" class="er-btn" data-range="today">วันนี้</button>
                    <button type="button" class="er-btn" data-range="7days">7 วันล่าสุด</button>
                    <button type="button" class="er-btn" data-range="month">เดือนนี้</button>
                </div>
            </form>
            <div class="er-filter-meta" id="erFilterMeta">กำลังเตรียมข้อมูล...</div>
        </div>
    </div>

    <div id="erError" class="er-alert"></div>


    <div class="er-kpi-grid">
        <div class="er-kpi"><div class="er-kpi-label">ผู้รับบริการ ER</div><div id="kpiVisits" class="er-kpi-value">-</div><div id="kpiVisitsNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi"><div class="er-kpi-label">รับ Admit จาก ER</div><div id="kpiAdmit" class="er-kpi-value">-</div><div id="kpiAdmitNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi er-kpi-warning"><div class="er-kpi-label">Refer Out จาก ER</div><div id="kpiReferOut" class="er-kpi-value">-</div><div id="kpiReferOutNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi er-kpi-warning"><div class="er-kpi-label">Refer In เข้า ER</div><div id="kpiReferIn" class="er-kpi-value">-</div><div id="kpiReferInNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi er-kpi-danger"><div class="er-kpi-label">กลับ ER ซ้ำ ≤ 72 ชั่วโมง</div><div id="kpiRevisit" class="er-kpi-value">-</div><div id="kpiRevisitNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi"><div class="er-kpi-label">อุบัติเหตุ / บาดเจ็บ</div><div id="kpiTrauma" class="er-kpi-value">-</div><div id="kpiTraumaNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi er-kpi-warning"><div class="er-kpi-label">กลุ่มจิตเวช ICD-10 F</div><div id="kpiPsych" class="er-kpi-value">-</div><div id="kpiPsychNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi"><div class="er-kpi-label">เด็กอายุไม่เกิน 14 ปี</div><div id="kpiChild" class="er-kpi-value">-</div><div id="kpiChildNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi"><div class="er-kpi-label">ผู้สูงอายุ 60 ปีขึ้นไป</div><div id="kpiElderly" class="er-kpi-value">-</div><div id="kpiElderlyNote" class="er-kpi-note">-</div></div>
        <div class="er-kpi"><div class="er-kpi-label">อายุเฉลี่ย / เวลาให้บริการ</div><div id="kpiAge" class="er-kpi-value">-</div><div id="kpiAgeNote" class="er-kpi-note">-</div></div>
    </div>

    <div class="er-grid-2">
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">แนวโน้มผู้รับบริการ ER รายวัน</div><div class="er-section-subtitle">เปรียบเทียบจำนวน ER, Admit, อุบัติเหตุ และจิตเวช</div><div class="er-chart-box er-chart-lg"><canvas id="erDailyChart"></canvas></div></div></div>
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">จำนวนผู้มารับบริการรายชั่วโมง</div><div class="er-section-subtitle">ใช้วางแผนอัตรากำลังตามช่วงเวลาที่มีผู้ป่วยหนาแน่น</div><div class="er-chart-box er-chart-lg"><canvas id="erHourlyChart"></canvas></div></div></div>
    </div>

    <div class="er-grid-3">
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">ภาระงานตามเวร</div><div class="er-section-subtitle">เช้า 07:00-14:59 • บ่าย 15:00-22:59 • ดึก 23:00-06:59</div><div class="er-chart-box er-chart-sm"><canvas id="erShiftChart"></canvas></div></div></div>
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">กลุ่มปัญหาทางคลินิก</div><div class="er-section-subtitle">จัดกลุ่มจาก PDX ICD-10 เพื่อดูภาพรวมการให้บริการ</div><div class="er-chart-box er-chart-sm"><canvas id="erClinicalChart"></canvas></div></div></div>
        <div class="er-card"><div class="er-card-body">
            <div class="er-section-title">ระดับความเร่งด่วน Triage</div>
            <div id="erTriageSubtitle" class="er-section-subtitle">กำลังตรวจสอบข้อมูล...</div>
            <div class="er-triage-guide" aria-label="คำอธิบายสีระดับความเร่งด่วน">
                <span class="er-triage-guide-item"><i class="er-triage-guide-dot er-triage-resuscitate"></i>Resuscitate (แดง)</span>
                <span class="er-triage-guide-item"><i class="er-triage-guide-dot er-triage-emergency"></i>Emergency (ชมพู)</span>
                <span class="er-triage-guide-item"><i class="er-triage-guide-dot er-triage-urgency"></i>Urgency (เหลือง)</span>
                <span class="er-triage-guide-item"><i class="er-triage-guide-dot er-triage-semi-urgency"></i>Semi Urgency (เขียว)</span>
                <span class="er-triage-guide-item"><i class="er-triage-guide-dot er-triage-non-urgency"></i>Non Urgency (ขาว)</span>
            </div>
            <div class="er-chart-box er-chart-sm"><canvas id="erTriageChart"></canvas></div>
            <div id="erTriageEmpty" class="er-empty er-hidden"></div>
        </div></div>
    </div>

    <div class="er-grid-3">
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">เพศ</div><div class="er-section-subtitle">จำนวน Visit ER แยกตามเพศ</div><div class="er-chart-box er-chart-sm"><canvas id="erGenderChart"></canvas></div></div></div>
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">กลุ่มอายุ</div><div class="er-section-subtitle">ใช้ประเมินความต้องการบริการเด็กและผู้สูงอายุ</div><div class="er-chart-box er-chart-sm"><canvas id="erAgeChart"></canvas></div></div></div>
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">สิทธิการรักษา</div><div class="er-section-subtitle">10 อันดับสิทธิที่พบใน ER</div><div class="er-chart-box er-chart-sm"><canvas id="erPttypeChart"></canvas></div></div></div>
    </div>

    <div class="er-grid-2">
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">10 อันดับโรค/อาการ ER จาก PDX</div><div class="er-section-subtitle">จำนวน Visit และจำนวนที่ Admit</div><div class="er-table-wrap"><table class="er-table"><thead><tr><th>ICD-10</th><th>โรค/อาการ</th><th class="er-number">ER</th><th class="er-number">Admit</th></tr></thead><tbody id="erTopDxRows"><tr><td colspan="4"><div class="er-empty">กำลังโหลดข้อมูล...</div></td></tr></tbody></table></div></div></div>
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">แพทย์ผู้ให้บริการ ER</div><div class="er-section-subtitle">10 อันดับตามจำนวน Visit ในช่วงวันที่เลือก</div><div class="er-table-wrap"><table class="er-table"><thead><tr><th>แพทย์</th><th class="er-number">ER</th><th class="er-number">Admit</th></tr></thead><tbody id="erDoctorRows"><tr><td colspan="3"><div class="er-empty">กำลังโหลดข้อมูล...</div></td></tr></tbody></table></div></div></div>
    </div>

    <div class="er-grid-2">
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">Refer Out จาก ER</div><div id="erReferOutSubtitle" class="er-section-subtitle">10 โรงพยาบาลปลายทางที่ส่งต่อมากที่สุด</div><ul id="erReferOutList" class="er-list"><li><span class="er-empty">กำลังโหลดข้อมูล...</span></li></ul></div></div>
        <div class="er-card"><div class="er-card-body"><div class="er-section-title">Refer In เข้า ER</div><div id="erReferInSubtitle" class="er-section-subtitle">10 โรงพยาบาลต้นทางที่ส่งต่อเข้ามากที่สุด</div><ul id="erReferInList" class="er-list"><li><span class="er-empty">กำลังโหลดข้อมูล...</span></li></ul></div></div>
    </div>
</div>

<div id="erLoading" class="er-loading"><div class="er-loading-card"><div class="er-spinner"></div>กำลังโหลดข้อมูล ER<br><small style="font-weight:500;color:#64748b">กรุณารอสักครู่...</small></div></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    const erDataUrl = @json(route('er.data'));
    const erCharts = {};
    const erPalette = ['#1d4ed8','#16a34a','#f59e0b','#dc2626','#7c3aed','#0891b2','#ea580c','#475569','#db2777','#65a30d'];

    Chart.defaults.font.family = 'Arial, "Sarabun", sans-serif';
    Chart.defaults.color = '#475569';
    Chart.defaults.responsive = true;
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.resizeDelay = 150;

    function el(id) { return document.getElementById(id); }
    function n(value) { const x = Number(value); return Number.isFinite(x) ? x : 0; }
    function f(value, digits = 0) { return n(value).toLocaleString('th-TH', { maximumFractionDigits: digits, minimumFractionDigits: digits }); }
    function pct(value) { return f(value, 2) + '%'; }
    function escapeHtml(value) { const d = document.createElement('div'); d.textContent = value ?? ''; return d.innerHTML; }
    function rows(value) { return Array.isArray(value) ? value : []; }

    function showErLoading() {
        el('erLoading').classList.add('is-show');
        if (typeof window.showPageLoading === 'function') window.showPageLoading();
    }

    function hideErLoading() {
        el('erLoading').classList.remove('is-show');
        if (typeof window.hidePageLoading === 'function') window.hidePageLoading();
    }

    function destroyChart(id) {
        if (erCharts[id]) { erCharts[id].destroy(); delete erCharts[id]; }
    }

    const noDataPlugin = {
        id: 'erNoData',
        afterDraw(chart) {
            const data = (chart.data.datasets || []).flatMap(x => Array.isArray(x.data) ? x.data : []);
            if (data.some(v => Number(v) !== 0)) return;
            const area = chart.chartArea;
            if (!area) return;
            chart.ctx.save();
            chart.ctx.fillStyle = '#94a3b8'; chart.ctx.textAlign = 'center'; chart.ctx.font = '13px Arial';
            chart.ctx.fillText('ยังไม่มีข้อมูล', (area.left + area.right) / 2, (area.top + area.bottom) / 2);
            chart.ctx.restore();
        }
    };
    Chart.register(noDataPlugin);

    function baseOptions() {
        return { responsive:true, maintainAspectRatio:false, resizeDelay:150, plugins:{ legend:{ position:'bottom', labels:{ boxWidth:12, padding:14 } } } };
    }

    function barChart(id, labels, data, color, horizontal = false, label = 'จำนวน') {
        destroyChart(id);
        const canvas = el(id); if (!canvas) return;
        const options = baseOptions(); options.indexAxis = horizontal ? 'y' : 'x'; options.plugins.legend.display = false;
        options.scales = horizontal ? { x:{beginAtZero:true,grid:{color:'rgba(148,163,184,.22)'}}, y:{grid:{display:false}} } : { y:{beginAtZero:true,grid:{color:'rgba(148,163,184,.22)'}}, x:{grid:{display:false}} };
        erCharts[id] = new Chart(canvas, { type:'bar', data:{labels, datasets:[{label, data, backgroundColor:Array.isArray(color) ? color : data.map(() => color), borderRadius:7, borderSkipped:false}]}, options });
    }

    function doughnutChart(id, labels, data, colors) {
        destroyChart(id);
        const canvas = el(id); if (!canvas) return;
        erCharts[id] = new Chart(canvas, { type:'doughnut', data:{labels, datasets:[{data, backgroundColor:data.map((_,i) => colors[i % colors.length]), borderColor:'#fff', borderWidth:2}]}, options:{...baseOptions(), cutout:'58%'} });
    }

    /*
     * จับคู่สีจากชื่อระดับ Triage โดยไม่อิงลำดับข้อมูลที่ SQL ส่งกลับ
     * จึงยังถูกต้องแม้ข้อมูลใน er_emergency_type เรียงลำดับต่างกัน
     */
    function triageColorMeta(value) {
        const name = String(value || '')
            .toLowerCase()
            .replace(/\s+/g, ' ')
            .trim();

        /*
         * ต้องตรวจ Non / Semi ก่อน Urgency เพื่อไม่ให้คำว่า
         * "Non Urgency" หรือ "Semi Urgency" ถูกจับเป็น Urgency
         */
        if (/resuscitate|resus|วิกฤต|แดง/.test(name)) {
            return { background:'#dc2626', border:'#ffffff', hover:'#b91c1c' };
        }

        if (/emergency|ฉุกเฉิน|ชมพู/.test(name)) {
            return { background:'#ec4899', border:'#ffffff', hover:'#db2777' };
        }

        if (/semi\s*urgency|semi.?urgent|กึ่งเร่งด่วน|เขียว/.test(name)) {
            return { background:'#16a34a', border:'#ffffff', hover:'#15803d' };
        }

        if (/non\s*urgency|non.?urgent|ไม่เร่งด่วน|ขาว/.test(name)) {
            /*
             * Non Urgency ต้องขาวตามมาตรฐาน แต่เพิ่มเส้นขอบเทา
             * เพื่อเห็นทั้งชิ้น donut และสัญลักษณ์ใน legend
             */
            return { background:'#ffffff', border:'#64748b', hover:'#f1f5f9' };
        }

        if (/urgency|urgent|เร่งด่วน|เหลือง/.test(name)) {
            return { background:'#facc15', border:'#ffffff', hover:'#eab308' };
        }

        return { background:'#64748b', border:'#ffffff', hover:'#475569' };
    }

    function triageDoughnutChart(triageRows) {
        const canvas = el('erTriageChart');

        if (!canvas) return;

        destroyChart('erTriageChart');

        const labels = rows(triageRows).map(item => item.triage_name || 'ไม่ระบุ');
        const data = rows(triageRows).map(item => n(item.visit_count));
        const styles = labels.map(triageColorMeta);

        erCharts.erTriageChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: styles.map(style => style.background),
                    borderColor: styles.map(style => style.border),
                    hoverBackgroundColor: styles.map(style => style.hover),
                    borderWidth: styles.map(style => style.background === '#ffffff' ? 2 : 2)
                }]
            },
            options: {
                ...baseOptions(),
                cutout: '58%',
                plugins: {
                    ...baseOptions().plugins,
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                const total = context.dataset.data.reduce(
                                    (sum, value) => sum + n(value),
                                    0
                                );
                                const value = n(context.raw);
                                const percentage = total > 0
                                    ? ((value / total) * 100).toFixed(1)
                                    : '0.0';

                                return `${context.label}: ${f(value)} ราย (${percentage}%)`;
                            }
                        }
                    }
                }
            }
        });
    }

    function renderKpis(data) {
        const s = data.summary || {}; const r = (data.referral || {}).summary || {}; const visits = n(s.visit_count);
        el('kpiVisits').textContent = f(visits); el('kpiVisitsNote').textContent = `ผู้ป่วยไม่ซ้ำ ${f(s.patient_count)} ราย • ใหม่ ${f(s.new_patient_count)} ราย`;
        el('kpiAdmit').textContent = f(s.admit_count); el('kpiAdmitNote').textContent = `คิดเป็น ${pct(s.admit_rate)} ของ ER ทั้งหมด`;
        el('kpiReferOut').textContent = f(r.refer_out_count); el('kpiReferOutNote').textContent = data.referral?.available ? 'จากระบบ Refer Out (ER)' : 'ไม่สามารถอ่านข้อมูล Refer ได้';
        el('kpiReferIn').textContent = f(r.refer_in_count); el('kpiReferInNote').textContent = data.referral?.available ? 'จากระบบ Refer In (ER)' : 'ไม่สามารถอ่านข้อมูล Refer ได้';
        el('kpiRevisit').textContent = f(s.revisit_72h_count); el('kpiRevisitNote').textContent = `คิดเป็น ${pct(s.revisit_72h_rate)} ของ ER ทั้งหมด`;
        el('kpiTrauma').textContent = f(s.trauma_count); el('kpiTraumaNote').textContent = `${pct(s.trauma_rate)} ของ ER • ICD S-T,V-Y`;
        el('kpiPsych').textContent = f(s.psych_count); el('kpiPsychNote').textContent = `${pct(s.psych_rate)} ของ ER • ICD F00-F99`;
        el('kpiChild').textContent = f(s.child_count); el('kpiChildNote').textContent = visits ? `${pct(n(s.child_count)/visits*100)} ของ ER` : '-';
        el('kpiElderly').textContent = f(s.elderly_count); el('kpiElderlyNote').textContent = visits ? `${pct(n(s.elderly_count)/visits*100)} ของ ER` : '-';
        el('kpiAge').textContent = f(s.avg_age, 1) + ' ปี'; el('kpiAgeNote').textContent = `รายแรก ${s.first_visit_time || '-'} • รายสุดท้าย ${s.last_visit_time || '-'}`;
    }

    function renderCharts(data) {
        const daily = rows(data.daily), hourly = rows(data.hourly), shifts = rows(data.shifts), groups = rows(data.clinical_groups), triage = data.triage || {};
        destroyChart('erDailyChart');
        erCharts.erDailyChart = new Chart(el('erDailyChart'), { type:'line', data:{ labels:daily.map(x=>x.period_text), datasets:[
            {label:'ER ทั้งหมด',data:daily.map(x=>n(x.visit_count)),borderColor:'#1d4ed8',backgroundColor:'rgba(29,78,216,.10)',tension:.35,fill:true,pointRadius:3},
            {label:'Admit',data:daily.map(x=>n(x.admit_count)),borderColor:'#16a34a',backgroundColor:'rgba(22,163,74,.10)',tension:.35,fill:false,pointRadius:3},
            {label:'อุบัติเหตุ',data:daily.map(x=>n(x.trauma_count)),borderColor:'#f59e0b',backgroundColor:'rgba(245,158,11,.10)',tension:.35,fill:false,pointRadius:3},
            {label:'จิตเวช',data:daily.map(x=>n(x.psych_count)),borderColor:'#dc2626',backgroundColor:'rgba(220,38,38,.10)',tension:.35,fill:false,pointRadius:3}
        ]}, options:{...baseOptions(),interaction:{mode:'index',intersect:false},scales:{y:{beginAtZero:true,grid:{color:'rgba(148,163,184,.22)'},ticks:{precision:0}},x:{grid:{display:false}}} } });

        barChart('erHourlyChart', hourly.map(x=>x.hour_text), hourly.map(x=>n(x.visit_count)), '#1d4ed8');
        doughnutChart('erShiftChart', shifts.map(x=>x.shift_name), shifts.map(x=>n(x.visit_count)), ['#1d4ed8','#f59e0b','#7c3aed','#94a3b8']);
        barChart('erClinicalChart', groups.map(x=>x.clinical_group), groups.map(x=>n(x.visit_count)), erPalette, true);
        doughnutChart('erGenderChart', rows(data.gender).map(x=>x.sex_name), rows(data.gender).map(x=>n(x.visit_count)), ['#0ea5e9','#ec4899','#94a3b8']);
        barChart('erAgeChart', rows(data.age_groups).map(x=>x.age_group), rows(data.age_groups).map(x=>n(x.visit_count)), '#7c3aed');
        barChart('erPttypeChart', rows(data.pttypes).map(x=>x.pttype_name), rows(data.pttypes).map(x=>n(x.visit_count)), erPalette, true);

        const triageCanvas = el('erTriageChart'), triageEmpty = el('erTriageEmpty');
        if (triage.available) {
            triageCanvas.parentElement.classList.remove('er-hidden');
            triageEmpty.classList.add('er-hidden');

            el('erTriageSubtitle').textContent = triage.source_column
                ? `ใช้ข้อมูลจาก ${triage.source_column}`
                : 'ใช้ข้อมูลระดับความเร่งด่วนจากระบบ ER';

            /*
             * สีใช้ชื่อระดับ Triage จริง ไม่ยึดลำดับผล Query
             * Resuscitate=แดง, Emergency=ชมพู, Urgency=เหลือง,
             * Semi Urgency=เขียว, Non Urgency=ขาว
             */
            triageDoughnutChart(rows(triage.rows));
        } else {
            destroyChart('erTriageChart');
            triageCanvas.parentElement.classList.add('er-hidden');
            triageEmpty.classList.remove('er-hidden');
            triageEmpty.textContent = 'ไม่พบข้อมูลระดับความเร่งด่วน จึงยังไม่แสดงสถิติ Triage';
            el('erTriageSubtitle').textContent = 'ไม่พบข้อมูล Triage ในช่วงวันที่ที่เลือก';
        }
    }

    function fillTable(id, html, colspan) {
        el(id).innerHTML = html || `<tr><td colspan="${colspan}"><div class="er-empty">ยังไม่มีข้อมูลในช่วงที่เลือก</div></td></tr>`;
    }

    function renderTables(data) {
        fillTable('erTopDxRows', rows(data.top_dx).map(x => `<tr><td><strong>${escapeHtml(x.icd10)}</strong></td><td>${escapeHtml(x.dx_name)}</td><td class="er-number">${f(x.visit_count)}</td><td class="er-number">${f(x.admit_count)}</td></tr>`).join(''), 4);
        fillTable('erDoctorRows', rows(data.doctors).map(x => `<tr><td>${escapeHtml(x.doctor_name)}</td><td class="er-number">${f(x.visit_count)}</td><td class="er-number">${f(x.admit_count)}</td></tr>`).join(''), 3);

        const referral = data.referral || {};
        const listHtml = (items) => rows(items).map(x => `<li><span class="er-list-name">${escapeHtml(x.hospital_name)}</span><span class="er-list-count">${f(x.refer_count)} ราย</span></li>`).join('');
        el('erReferOutList').innerHTML = referral.available ? (listHtml(referral.destinations) || '<li><span class="er-empty">ไม่พบ Refer Out ER ในช่วงที่เลือก</span></li>') : `<li><span class="er-empty">${escapeHtml(referral.message || 'ไม่สามารถโหลดข้อมูล Refer')}</span></li>`;
        el('erReferInList').innerHTML = referral.available ? (listHtml(referral.sources) || '<li><span class="er-empty">ไม่พบ Refer In ER ในช่วงที่เลือก</span></li>') : `<li><span class="er-empty">${escapeHtml(referral.message || 'ไม่สามารถโหลดข้อมูล Refer')}</span></li>`;
        el('erReferOutSubtitle').textContent = referral.available ? '10 โรงพยาบาลปลายทางที่ส่งต่อมากที่สุด' : 'ระบบ Refer ยังไม่พร้อมใช้งาน';
        el('erReferInSubtitle').textContent = referral.available ? '10 โรงพยาบาลต้นทางที่ส่งต่อเข้ามากที่สุด' : 'ระบบ Refer ยังไม่พร้อมใช้งาน';
    }

    function render(data) {
        renderKpis(data); renderCharts(data); renderTables(data);
        const filter = data.filters || {};
        el('erFilterMeta').textContent = `ช่วงข้อมูล ${filter.start_date || '-'} ถึง ${filter.end_date || '-'} • ${f(filter.days)} วัน • อัปเดต ${filter.updated_at || '-'}`;
    }

    async function loadErDashboard() {
        const errorBox = el('erError'); errorBox.classList.remove('is-show'); errorBox.textContent = '';
        showErLoading();
        const startedAt = Date.now();
        try {
            const qs = new URLSearchParams({ start_date: el('erStartDate').value, end_date: el('erEndDate').value });
            const response = await fetch(`${erDataUrl}?${qs.toString()}`, { headers:{Accept:'application/json'}, credentials:'same-origin' });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.message || 'ไม่สามารถโหลดข้อมูล ER ได้');
            const remain = Math.max(0, 2000 - (Date.now() - startedAt));
            await new Promise(resolve => setTimeout(resolve, remain));
            render(data);
            const url = new URL(window.location.href); url.searchParams.set('start_date', data.filters.start_date); url.searchParams.set('end_date', data.filters.end_date); window.history.replaceState({}, '', url);
        } catch (error) {
            errorBox.textContent = error.message || 'เกิดข้อผิดพลาดในการโหลดข้อมูล ER'; errorBox.classList.add('is-show');
        } finally { hideErLoading(); }
    }

    function iso(value) { return value.toISOString().slice(0,10); }
    function setRange(mode) {
        const today = new Date(); let start = new Date(today); let end = new Date(today);
        if (mode === '7days') start.setDate(today.getDate() - 6);
        if (mode === 'month') start = new Date(today.getFullYear(), today.getMonth(), 1);
        el('erStartDate').value = iso(start); el('erEndDate').value = iso(end); loadErDashboard();
    }

    document.addEventListener('DOMContentLoaded', () => {
        el('erFilterForm').addEventListener('submit', event => { event.preventDefault(); loadErDashboard(); });
        document.querySelectorAll('[data-range]').forEach(button => button.addEventListener('click', () => setRange(button.dataset.range)));
        loadErDashboard();
    });
</script>
@endsection
