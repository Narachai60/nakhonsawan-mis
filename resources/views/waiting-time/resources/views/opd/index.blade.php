@extends('layouts.app')

@section('content')

<link href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css" rel="stylesheet">

<style>
    .opd-page,
    .opd-page * {
        box-sizing: border-box;
    }

    .opd-page {
        padding: 26px;
        background: #f4f7fb;
        min-height: calc(100vh - 60px);
        color: #0f172a;
    }

    .opd-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .opd-title {
        margin: 0 0 6px 0;
        font-size: 30px;
        font-weight: 950;
        color: #0f2a5f;
    }

    .opd-subtitle {
        color: #64748b;
        font-size: 15px;
        line-height: 1.6;
    }

    .opd-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .opd-chip {
        border-radius: 999px;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 850;
        color: #1e40af;
        background: #eef4ff;
        border: 1px solid #dbeafe;
        white-space: nowrap;
    }

    .opd-card {
        background: #ffffff;
        border-radius: 22px;
        border: 1px solid #e8eef8;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
        margin-bottom: 18px;
    }

    .opd-card-body {
        padding: 20px;
    }

    .opd-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .opd-form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 850;
        color: #334155;
    }

    .opd-input {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        padding: 0 12px;
        font-size: 14px;
        outline: none;
    }

    .opd-btn {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 0;
        padding: 0 14px;
        font-size: 14px;
        font-weight: 900;
        cursor: pointer;
    }

    .opd-btn-primary {
        color: #ffffff;
        background: #1d4ed8;
    }

    .opd-btn-secondary {
        color: #0f172a;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
    }

    .opd-updated {
        margin-top: 12px;
        font-size: 13px;
        color: #64748b;
    }

    .opd-loading {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fff7ed;
        color: #9a3412;
        font-weight: 900;
        margin-bottom: 18px;
    }

    .opd-error {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fef2f2;
        color: #991b1b;
        font-weight: 800;
        white-space: pre-wrap;
        margin-bottom: 18px;
    }

    .opd-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .opd-kpi {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e8eef8;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        padding: 18px;
        min-height: 118px;
        position: relative;
        overflow: hidden;
    }

    .opd-kpi:after {
        content: "";
        position: absolute;
        right: -28px;
        top: -28px;
        width: 85px;
        height: 85px;
        border-radius: 999px;
        background: #eff6ff;
    }

    .opd-kpi-label {
        position: relative;
        z-index: 1;
        font-size: 13px;
        font-weight: 850;
        color: #64748b;
        margin-bottom: 10px;
    }

    .opd-kpi-value {
        position: relative;
        z-index: 1;
        font-size: 30px;
        line-height: 1;
        font-weight: 950;
        color: #0f172a;
    }

    .opd-kpi-unit {
        position: relative;
        z-index: 1;
        margin-top: 8px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }

    .opd-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-section-title {
        font-size: 18px;
        font-weight: 950;
        color: #0f172a;
        margin-bottom: 4px;
    }

    .opd-section-subtitle {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 14px;
        line-height: 1.5;
    }

    .opd-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .opd-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .opd-page table.dataTable thead th {
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .opd-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .opd-page .dataTables_wrapper .dataTables_filter input,
    .opd-page .dataTables_wrapper .dataTables_length select {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 5px 8px;
        outline: none;
    }

    .opd-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 9px;
        font-size: 12px;
        font-weight: 900;
        background: #e0f2fe;
        color: #075985;
    }

    @media (max-width: 1400px) {
        .opd-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .opd-filter-grid,
        .opd-grid-main,
        .opd-grid-3,
        .opd-grid-2 {
            grid-template-columns: 1fr;
        }

        .opd-header {
            flex-direction: column;
        }

        .opd-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .opd-page {
            padding: 14px;
        }

        .opd-title {
            font-size: 23px;
        }

        .opd-kpi-grid {
            grid-template-columns: 1fr 1fr;
        }

        .opd-kpi-value {
            font-size: 23px;
        }
    }
</style>

<div class="opd-page mis-page">

    <div class="opd-header">
        <div>
            <h1 class="opd-title">Dashboard ผู้ป่วยนอก OPD</h1>
            <div class="opd-subtitle">
                ภาพรวมจำนวนผู้รับบริการผู้ป่วยนอก แยกตามวัน เวลา แผนก แพทย์ สิทธิ อายุ เพศ และโรคที่พบบ่อย
            </div>
        </div>

        <div class="opd-chip-wrap">
            <span class="opd-chip">OPD Visit</span>
            <span class="opd-chip">รายวัน / รายช่วงวันที่</span>
            <span class="opd-chip">Doctor / Department</span>
            <span class="opd-chip">Top ICD10</span>
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <form id="filterForm">
                <div class="opd-filter-grid">
                    <div class="opd-form-group">
                        <label for="start_date">วันที่เริ่มต้น</label>
                        <input type="date" id="start_date" class="opd-input" value="{{ $startDate }}">
                    </div>

                    <div class="opd-form-group">
                        <label for="end_date">วันที่สิ้นสุด</label>
                        <input type="date" id="end_date" class="opd-input" value="{{ $endDate }}">
                    </div>

                    <div>
                        <button type="submit" class="opd-btn opd-btn-primary">โหลดข้อมูล</button>
                    </div>

                    <div>
                        <button type="button" id="todayBtn" class="opd-btn opd-btn-secondary">วันนี้</button>
                    </div>
                </div>
            </form>

            <div class="opd-updated">
                อัปเดตล่าสุด: <span id="updatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="loadingBox" class="opd-loading">กำลังโหลดข้อมูล OPD...</div>
    <div id="errorBox" class="opd-error"></div>

    <div class="opd-kpi-grid">
        <div class="opd-kpi">
            <div class="opd-kpi-label">จำนวน Visit</div>
            <div id="visitCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">จำนวน VN ในช่วงที่เลือก</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">จำนวนผู้ป่วย</div>
            <div id="patientCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">HN ไม่ซ้ำ</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">ผู้ป่วยใหม่</div>
            <div id="newPatientCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">ตามวันที่ลงทะเบียน</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">Admit จาก OPD</div>
            <div id="admitCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">VN ที่มีข้อมูล IPD</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">อายุเฉลี่ย</div>
            <div id="avgAge" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">ปี</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">เวลารับบริการ</div>
            <div id="serviceTime" class="opd-kpi-value" style="font-size:22px;">-</div>
            <div class="opd-kpi-unit">แรก - ล่าสุด</div>
        </div>
    </div>

    <div class="opd-kpi-grid">
        <div class="opd-kpi">
            <div class="opd-kpi-label">ชาย</div>
            <div id="maleCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">HN ไม่ซ้ำ</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">หญิง</div>
            <div id="femaleCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">HN ไม่ซ้ำ</div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">ไม่ระบุเพศ</div>
            <div id="unknownSexCount" class="opd-kpi-value">0</div>
            <div class="opd-kpi-unit">HN ไม่ซ้ำ</div>
        </div>
    </div>

    <div class="opd-grid-main">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">แนวโน้ม Visit รายวัน</div>
                <div class="opd-section-subtitle">เปรียบเทียบจำนวน Visit, HN ไม่ซ้ำ และผู้ป่วยใหม่รายวัน</div>
                <canvas id="dailyChart" height="105"></canvas>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">ช่วงเวลาที่มารับบริการ</div>
                <div class="opd-section-subtitle">จำนวน Visit แยกตามชั่วโมง</div>
                <canvas id="hourlyChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="opd-grid-3">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">Top แผนก / จุดบริการ</div>
                <canvas id="departmentChart" height="210"></canvas>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">Top แพทย์ผู้ตรวจ</div>
                <canvas id="doctorChart" height="210"></canvas>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">สิทธิการรักษา</div>
                <canvas id="pttypeChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="opd-grid-2">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">กลุ่มอายุ</div>
                <canvas id="ageGroupChart" height="160"></canvas>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">10 อันดับโรค ICD10 ที่พบบ่อย</div>
                <div class="opd-table-wrap">
                    <table id="dxTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>ICD10</th>
                            <th>ชื่อโรค</th>
                            <th>Visit</th>
                            <th>คน</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <div class="opd-section-title">ตารางสรุปรายวัน</div>
            <div class="opd-table-wrap">
                <table id="dailyTable" class="display nowrap" style="width:100%">
                    <thead>
                    <tr>
                        <th>sort</th>
                        <th>วันที่</th>
                        <th>Visit</th>
                        <th>คน</th>
                        <th>ผู้ป่วยใหม่</th>
                        <th>Admit</th>
                        <th>ชาย</th>
                        <th>หญิง</th>
                        <th>อายุเฉลี่ย</th>
                        <th>Visit แรก</th>
                        <th>Visit ล่าสุด</th>
                    </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>

<script>
    const dataUrl = "{{ route('opd.data') }}";

    let dailyChart = null;
    let hourlyChart = null;
    let departmentChart = null;
    let doctorChart = null;
    let pttypeChart = null;
    let ageGroupChart = null;

    let dailyTable = null;
    let dxTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadDashboard();

        document.getElementById('filterForm').addEventListener('submit', function (e) {
            e.preventDefault();
            loadDashboard();
        });

        document.getElementById('todayBtn').addEventListener('click', function () {
            const today = localDateString(new Date());
            document.getElementById('start_date').value = today;
            document.getElementById('end_date').value = today;
            loadDashboard();
        });
    });

    function localDateString(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function showLoading(show) {
        document.getElementById('loadingBox').style.display = show ? 'block' : 'none';
    }

    function showError(message) {
        const errorBox = document.getElementById('errorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    async function loadDashboard() {
        showLoading(true);
        showError(null);

        const startDate = document.getElementById('start_date').value;
        const endDate = document.getElementById('end_date').value;
        const url = `${dataUrl}?start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}`;

        try {
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                }
            });

            const json = await response.json();

            if (!response.ok || !json.ok) {
                throw new Error(json.error || json.message || 'โหลดข้อมูล OPD ไม่สำเร็จ');
            }

            renderSummary(json.summary, json.filters);
            renderCharts(json);
            renderTables(json);
        } catch (error) {
            console.error(error);
            showError(error.message || 'เกิดข้อผิดพลาดในการโหลดข้อมูล OPD');
        } finally {
            showLoading(false);
        }
    }

    function renderSummary(summary, filters) {
        setText('updatedAt', filters.updated_at || '-');

        setText('visitCount', numberFormat(summary.visit_count));
        setText('patientCount', numberFormat(summary.patient_count));
        setText('newPatientCount', numberFormat(summary.new_patient_count));
        setText('admitCount', numberFormat(summary.admit_count));
        setText('avgAge', numberFormat(summary.avg_age));

        setText('maleCount', numberFormat(summary.male_count));
        setText('femaleCount', numberFormat(summary.female_count));
        setText('unknownSexCount', numberFormat(summary.unknown_sex_count));

        setText('serviceTime', `${summary.first_visit_time || '-'} - ${summary.last_visit_time || '-'}`);
    }

    function renderCharts(json) {
        renderDailyChart(json.daily);
        renderHourlyChart(json.hourly);
        renderDepartmentChart(json.departments);
        renderDoctorChart(json.doctors);
        renderPttypeChart(json.pttypes);
        renderAgeGroupChart(json.age_groups);
    }

    function renderDailyChart(rows) {
        const ctx = document.getElementById('dailyChart');

        if (dailyChart) {
            dailyChart.destroy();
        }

        dailyChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: rows.map(row => row.period_text),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toFloat(row.visit_count)),
                        tension: 0.35,
                        borderWidth: 4
                    },
                    {
                        label: 'HN ไม่ซ้ำ',
                        data: rows.map(row => toFloat(row.patient_count)),
                        tension: 0.35
                    },
                    {
                        label: 'ผู้ป่วยใหม่',
                        data: rows.map(row => toFloat(row.new_patient_count)),
                        tension: 0.35
                    }
                ]
            },
            options: chartLineOptions('จำนวน')
        });
    }

    function renderHourlyChart(rows) {
        const ctx = document.getElementById('hourlyChart');

        if (hourlyChart) {
            hourlyChart.destroy();
        }

        hourlyChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.hour_text),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toFloat(row.visit_count))
                    }
                ]
            },
            options: chartBarOptions('Visit')
        });
    }

    function renderDepartmentChart(rows) {
        const ctx = document.getElementById('departmentChart');

        if (departmentChart) {
            departmentChart.destroy();
        }

        departmentChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.department_name),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toFloat(row.visit_count))
                    }
                ]
            },
            options: chartBarOptions('Visit')
        });
    }

    function renderDoctorChart(rows) {
        const ctx = document.getElementById('doctorChart');

        if (doctorChart) {
            doctorChart.destroy();
        }

        doctorChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.doctor_name),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toFloat(row.visit_count))
                    }
                ]
            },
            options: chartBarOptions('Visit')
        });
    }

    function renderPttypeChart(rows) {
        const ctx = document.getElementById('pttypeChart');

        if (pttypeChart) {
            pttypeChart.destroy();
        }

        pttypeChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => row.pttype_name),
                datasets: [
                    {
                        data: rows.map(row => toFloat(row.visit_count))
                    }
                ]
            },
            options: doughnutOptions()
        });
    }

    function renderAgeGroupChart(rows) {
        const ctx = document.getElementById('ageGroupChart');

        if (ageGroupChart) {
            ageGroupChart.destroy();
        }

        ageGroupChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.age_group),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toFloat(row.visit_count))
                    }
                ]
            },
            options: chartBarOptions('Visit')
        });
    }

    function renderTables(json) {
        renderDailyTable(json.daily);
        renderDxTable(json.top_dx);
    }

    function renderDailyTable(rows) {
        if (dailyTable) {
            dailyTable.clear().rows.add(rows).draw();
            return;
        }

        dailyTable = $('#dailyTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[0, 'asc']],
            language: thaiDataTableLanguage(),
            columns: [
                { data: 'period_sort', visible: false },
                { data: 'period_text' },
                { data: 'visit_count', className: 'dt-body-right', render: numberRender },
                { data: 'patient_count', className: 'dt-body-right', render: numberRender },
                { data: 'new_patient_count', className: 'dt-body-right', render: numberRender },
                { data: 'admit_count', className: 'dt-body-right', render: numberRender },
                { data: 'male_count', className: 'dt-body-right', render: numberRender },
                { data: 'female_count', className: 'dt-body-right', render: numberRender },
                { data: 'avg_age', className: 'dt-body-right', render: numberRender },
                { data: 'first_visit_time' },
                { data: 'last_visit_time' }
            ]
        });
    }

    function renderDxTable(rows) {
        if (dxTable) {
            dxTable.clear().rows.add(rows).draw();
            return;
        }

        dxTable = $('#dxTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'icd10',
                    render: function (data) {
                        return `<span class="opd-badge">${data}</span>`;
                    }
                },
                { data: 'dx_name' },
                { data: 'visit_count', className: 'dt-body-right', render: numberRender },
                { data: 'patient_count', className: 'dt-body-right', render: numberRender }
            ]
        });
    }

    function chartLineOptions(yTitle) {
        return {
            responsive: true,
            interaction: {
                mode: 'index',
                intersect: false
            },
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return `${context.dataset.label}: ${numberFormat(context.raw)} ${yTitle}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: yTitle
                    }
                }
            }
        };
    }

    function chartBarOptions(yTitle) {
        return {
            responsive: true,
            indexAxis: 'x',
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return `${context.dataset.label}: ${numberFormat(context.raw)} ${yTitle}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: yTitle
                    }
                }
            }
        };
    }

    function doughnutOptions() {
        return {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return `${context.label}: ${numberFormat(context.raw)} visit`;
                        }
                    }
                }
            }
        };
    }

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) {
            el.textContent = value;
        }
    }

    function toFloat(value) {
        const number = parseFloat(value);
        return isNaN(number) ? 0 : number;
    }

    function numberFormat(value) {
        const number = toFloat(value);

        return number.toLocaleString('th-TH', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    }

    function numberRender(data) {
        return numberFormat(data);
    }

    function thaiDataTableLanguage() {
        return {
            search: 'ค้นหา:',
            lengthMenu: 'แสดง _MENU_ รายการ',
            info: 'แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ',
            infoEmpty: 'ไม่มีข้อมูล',
            infoFiltered: '(กรองจากทั้งหมด _MAX_ รายการ)',
            zeroRecords: 'ไม่พบข้อมูล',
            emptyTable: 'ไม่มีข้อมูลในตาราง',
            paginate: {
                first: 'หน้าแรก',
                previous: 'ก่อนหน้า',
                next: 'ถัดไป',
                last: 'หน้าสุดท้าย'
            }
        };
    }
</script>

@endsection