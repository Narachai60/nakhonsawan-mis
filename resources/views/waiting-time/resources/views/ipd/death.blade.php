@extends('layouts.app')

@section('content')

<link
    rel="stylesheet"
    href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"
>

<link
    rel="stylesheet"
    href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css"
>

<style>
    .death-page,
    .death-page * {
        box-sizing: border-box;
    }

    .death-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .death-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .death-title {
        margin: 0 0 6px;
        color: #7f1d1d;
        font-size: 30px;
        font-weight: 950;
    }

    .death-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.6;
    }

    .death-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .death-chip {
        padding: 7px 12px;
        border: 1px solid #fecaca;
        border-radius: 999px;
        background: #fff1f2;
        color: #991b1b;
        font-size: 13px;
        font-weight: 850;
    }

    .death-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .death-card-body {
        padding: 20px;
    }

    .death-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .death-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .death-input {
        width: 100%;
        height: 42px;
        padding: 0 12px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        outline: none;
        background: #ffffff;
        color: #0f172a;
        font-size: 14px;
    }

    .death-btn {
        width: 100%;
        height: 42px;
        border: 0;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .death-btn-primary {
        background: #b91c1c;
        color: #ffffff;
    }

    .death-btn-secondary {
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .death-updated {
        margin-top: 12px;
        color: #64748b;
        font-size: 13px;
    }

    .death-loading,
    .death-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        font-weight: 850;
    }

    .death-loading {
        background: #fff7ed;
        color: #9a3412;
    }

    .death-error {
        background: #fef2f2;
        color: #b91c1c;
        white-space: pre-wrap;
    }

    .death-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .death-kpi {
        position: relative;
        min-height: 116px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .death-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 999px;
        background: #fff1f2;
        content: "";
    }

    .death-kpi-label,
    .death-kpi-value,
    .death-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .death-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .death-kpi-value {
        color: #0f172a;
        font-size: 29px;
        font-weight: 950;
        line-height: 1;
    }

    .death-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
    }

    .death-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .death-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .death-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .death-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .death-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    .death-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .death-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .death-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .death-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .death-page .dataTables_wrapper .dataTables_filter input,
    .death-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    .death-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 8px;
        background: #fff1f2;
        color: #991b1b;
        font-size: 12px;
        font-weight: 850;
    }

    @media (max-width: 1400px) {
        .death-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .death-header,
        .death-filter-grid,
        .death-grid-main,
        .death-grid-3,
        .death-grid-2 {
            grid-template-columns: 1fr;
        }

        .death-header {
            display: flex;
            flex-direction: column;
        }

        .death-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .death-page {
            padding: 14px;
        }

        .death-title {
            font-size: 24px;
        }

        .death-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .death-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="death-page mis-page">
    <div class="death-header">
        <div>
            <h1 class="death-title">รายงานการเสียชีวิต IPD</h1>

            <div class="death-subtitle">
                รายงานเชิงสถิติผู้ป่วยในที่จำหน่ายสถานะเสียชีวิต
                อ้างอิงสถานะจำหน่าย 08 และ 09 โดยไม่แสดงข้อมูลรายบุคคล
            </div>
        </div>

        <div class="death-chip-wrap">
            <span class="death-chip">IPD</span>
            <span class="death-chip">สถิติรวม</span>
            <span class="death-chip">สถานะจำหน่าย 08 / 09</span>
            <span class="death-chip">สาเหตุการตาย</span>
            <span class="death-chip">สถานที่เสียชีวิต</span>
        </div>
    </div>

    <div class="death-card">
        <div class="death-card-body">
            <form id="deathFilterForm">
                <div class="death-filter-grid">
                    <div class="death-form-group">
                        <label for="death_start_date">วันที่จำหน่ายเริ่มต้น</label>
                        <input
                            id="death_start_date"
                            class="death-input"
                            type="date"
                            value="{{ $startDate }}"
                        >
                    </div>

                    <div class="death-form-group">
                        <label for="death_end_date">วันที่จำหน่ายสิ้นสุด</label>
                        <input
                            id="death_end_date"
                            class="death-input"
                            type="date"
                            value="{{ $endDate }}"
                        >
                    </div>

                    <div>
                        <button
                            class="death-btn death-btn-primary"
                            type="submit"
                        >
                            โหลดรายงาน
                        </button>
                    </div>

                    <div>
                        <button
                            id="deathMonthBtn"
                            class="death-btn death-btn-secondary"
                            type="button"
                        >
                            เดือนนี้
                        </button>
                    </div>
                </div>
            </form>

            <div class="death-updated">
                อัปเดตล่าสุด:
                <span id="deathUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="deathLoadingBox" class="death-loading">
        กำลังโหลดรายงานการเสียชีวิต IPD...
    </div>

    <div id="deathErrorBox" class="death-error"></div>

    <div class="death-kpi-grid">
        <div class="death-kpi">
            <div class="death-kpi-label">จำนวนผู้เสียชีวิต</div>
            <div id="deathCount" class="death-kpi-value">0</div>
            <div class="death-kpi-unit">จำนวน AN</div>
        </div>

        <div class="death-kpi">
            <div class="death-kpi-label">จำนวนผู้ป่วย</div>
            <div id="deathPatientCount" class="death-kpi-value">0</div>
            <div class="death-kpi-unit">HN ไม่ซ้ำ (เฉพาะยอดรวม)</div>
        </div>

        <div class="death-kpi">
            <div class="death-kpi-label">สถานที่เสียชีวิต</div>
            <div id="deathPlaceCount" class="death-kpi-value">0</div>
            <div class="death-kpi-unit">จำนวนสถานที่ที่พบ</div>
        </div>

        <div class="death-kpi">
            <div class="death-kpi-label">สาเหตุการตาย</div>
            <div id="deathCauseCount" class="death-kpi-value">0</div>
            <div class="death-kpi-unit">จำนวน ICD-10 ไม่ซ้ำ</div>
        </div>

        <div class="death-kpi">
            <div class="death-kpi-label">เสียชีวิตครั้งแรก</div>
            <div id="deathFirstDate" class="death-kpi-value" style="font-size:20px;">-</div>
            <div class="death-kpi-unit">ภายในช่วงวันที่เลือก</div>
        </div>

        <div class="death-kpi">
            <div class="death-kpi-label">เสียชีวิตล่าสุด</div>
            <div id="deathLastDate" class="death-kpi-value" style="font-size:20px;">-</div>
            <div class="death-kpi-unit">ภายในช่วงวันที่เลือก</div>
        </div>
    </div>

    <div class="death-grid-main">
        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">แนวโน้มการเสียชีวิตรายวัน</div>
                <div class="death-section-subtitle">
                    นับตามวันที่เสียชีวิต หากไม่มีวันที่เสียชีวิตจะอ้างอิงวันที่จำหน่าย
                </div>
                <canvas id="deathDailyChart" height="105"></canvas>
            </div>
        </div>

        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">สถานะจำหน่าย</div>
                <div class="death-section-subtitle">
                    สรุปจำนวนตามชื่อสถานะจำหน่ายจากตาราง dchstts
                </div>
                <canvas id="deathStatusChart" height="205"></canvas>
            </div>
        </div>
    </div>

    <div class="death-grid-3">
        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">สถานที่เสียชีวิต</div>
                <div class="death-section-subtitle">
                    แสดงเฉพาะสถิติรวมตามสถานที่และรหัสสถานที่ตาย
                </div>
                <canvas id="deathPlaceChart" height="220"></canvas>
            </div>
        </div>

        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">10 อันดับสาเหตุการตาย</div>
                <div class="death-section-subtitle">
                    สรุปจาก death_diag_icd10 และ icd10_nhso
                </div>
                <canvas id="deathCauseChart" height="220"></canvas>
            </div>
        </div>

        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">ตารางสรุปรายวัน</div>
                <div class="death-table-wrap">
                    <table
                        id="deathDailyTable"
                        class="display nowrap"
                        style="width:100%"
                    >
                        <thead>
                            <tr>
                                <th>sort</th>
                                <th>วันที่</th>
                                <th>เสียชีวิต</th>
                                <th>ผู้ป่วย</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="death-grid-2">
        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">ตารางสาเหตุการตาย</div>
                <div class="death-section-subtitle">
                    ข้อมูลรวมตาม ICD-10 โดยไม่แสดงรายบุคคล
                </div>

                <div class="death-table-wrap">
                    <table
                        id="deathCauseTable"
                        class="display nowrap"
                        style="width:100%"
                    >
                        <thead>
                            <tr>
                                <th>ICD-10</th>
                                <th>สาเหตุการตาย</th>
                                <th>จำนวน</th>
                                <th>ผู้ป่วย</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>

        <div class="death-card">
            <div class="death-card-body">
                <div class="death-section-title">ภาวะอื่นที่เป็นเหตุการตาย</div>
                <div class="death-section-subtitle">
                    สรุปข้อความจาก death_diag_other เฉพาะรายการที่ระบุไว้
                </div>

                <div class="death-table-wrap">
                    <table
                        id="deathOtherCauseTable"
                        class="display nowrap"
                        style="width:100%"
                    >
                        <thead>
                            <tr>
                                <th>ภาวะอื่นที่เป็นเหตุ</th>
                                <th>จำนวน</th>
                                <th>ผู้ป่วย</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="death-card">
        <div class="death-card-body">
            <div class="death-section-title">สรุปตามสถานที่เสียชีวิต</div>
            <div class="death-section-subtitle">
                ไม่มีข้อมูลผู้ป่วยรายบุคคล
            </div>

            <div class="death-table-wrap">
                <table
                    id="deathPlaceTable"
                    class="display nowrap"
                    style="width:100%"
                >
                    <thead>
                        <tr>
                            <th>รหัสสถานที่ตาย</th>
                            <th>สถานที่เสียชีวิต</th>
                            <th>จำนวน</th>
                            <th>ผู้ป่วย</th>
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
    const deathDataUrl = "{{ route('ipd.death.data') }}";

    let deathDailyChart = null;
    let deathStatusChart = null;
    let deathPlaceChart = null;
    let deathCauseChart = null;

    let deathDailyTable = null;
    let deathCauseTable = null;
    let deathOtherCauseTable = null;
    let deathPlaceTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadDeathDashboard();

        document.getElementById('deathFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadDeathDashboard();
            });

        document.getElementById('deathMonthBtn')
            .addEventListener('click', function () {
                const now = new Date();
                const firstDay = new Date(
                    now.getFullYear(),
                    now.getMonth(),
                    1
                );

                document.getElementById('death_start_date').value =
                    localDateString(firstDay);

                document.getElementById('death_end_date').value =
                    localDateString(now);

                loadDeathDashboard();
            });
    });

    function localDateString(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');

        return `${year}-${month}-${day}`;
    }

    async function loadDeathDashboard() {
        setDeathLoading(true);
        showDeathError(null);

        const startDate = document.getElementById('death_start_date').value;
        const endDate = document.getElementById('death_end_date').value;

        const url =
            `${deathDataUrl}?start_date=${encodeURIComponent(startDate)}` +
            `&end_date=${encodeURIComponent(endDate)}`;

        try {
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    Accept: 'application/json'
                }
            });

            const json = await response.json();

            if (!response.ok || !json.ok) {
                throw new Error(
                    json.error ||
                    json.message ||
                    'ไม่สามารถโหลดรายงานการเสียชีวิต IPD ได้'
                );
            }

            renderDeathSummary(json.summary, json.filters);
            renderDeathCharts(json);
            renderDeathTables(json);
        } catch (error) {
            console.error(error);

            showDeathError(
                error.message ||
                'เกิดข้อผิดพลาดในการโหลดข้อมูล'
            );
        } finally {
            setDeathLoading(false);
        }
    }

    function renderDeathSummary(summary, filters) {
        setDeathText('deathUpdatedAt', filters.updated_at || '-');
        setDeathText('deathCount', numberFormat(summary.death_count));
        setDeathText('deathPatientCount', numberFormat(summary.patient_count));
        setDeathText('deathPlaceCount', numberFormat(summary.place_count));
        setDeathText('deathCauseCount', numberFormat(summary.cause_count));
        setDeathText('deathFirstDate', summary.first_death_date || '-');
        setDeathText('deathLastDate', summary.last_death_date || '-');
    }

    function renderDeathCharts(json) {
        renderDailyChart(json.daily || []);
        renderStatusChart(json.statuses || []);
        renderPlaceChart(json.places || []);
        renderCauseChart(json.causes || []);
    }

    function renderDailyChart(rows) {
        const canvas = document.getElementById('deathDailyChart');

        if (deathDailyChart) {
            deathDailyChart.destroy();
        }

        deathDailyChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: rows.map(row => row.period_text),
                datasets: [
                    {
                        label: 'ผู้เสียชีวิต',
                        data: rows.map(row => toNumber(row.death_count)),
                        borderWidth: 3,
                        tension: 0.35
                    },
                    {
                        label: 'ผู้ป่วย',
                        data: rows.map(row => toNumber(row.patient_count)),
                        borderWidth: 2,
                        tension: 0.35
                    }
                ]
            },
            options: {
                responsive: true,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'จำนวน'
                        }
                    }
                }
            }
        });
    }

    function renderStatusChart(rows) {
        const canvas = document.getElementById('deathStatusChart');

        if (deathStatusChart) {
            deathStatusChart.destroy();
        }

        deathStatusChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => row.discharge_status),
                datasets: [
                    {
                        data: rows.map(row => toNumber(row.death_count))
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }

    function renderPlaceChart(rows) {
        const canvas = document.getElementById('deathPlaceChart');

        if (deathPlaceChart) {
            deathPlaceChart.destroy();
        }

        deathPlaceChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.death_place),
                datasets: [
                    {
                        label: 'ผู้เสียชีวิต',
                        data: rows.map(row => toNumber(row.death_count))
                    }
                ]
            },
            options: {
                responsive: true,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true
                    }
                }
            }
        });
    }

    function renderCauseChart(rows) {
        const canvas = document.getElementById('deathCauseChart');

        if (deathCauseChart) {
            deathCauseChart.destroy();
        }

        deathCauseChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.death_cause_display),
                datasets: [
                    {
                        label: 'ผู้เสียชีวิต',
                        data: rows.map(row => toNumber(row.death_count))
                    }
                ]
            },
            options: {
                responsive: true,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true
                    }
                }
            }
        });
    }

    function renderDeathTables(json) {
        renderDailyTable(json.daily || []);
        renderCauseTable(json.causes || []);
        renderOtherCauseTable(json.other_causes || []);
        renderPlaceTable(json.places || []);
    }

    function renderDailyTable(rows) {
        if (deathDailyTable) {
            deathDailyTable.clear().rows.add(rows).draw();
            return;
        }

        deathDailyTable = $('#deathDailyTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[0, 'asc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'period_sort',
                    visible: false
                },
                {
                    data: 'period_text'
                },
                {
                    data: 'death_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function renderCauseTable(rows) {
        if (deathCauseTable) {
            deathCauseTable.clear().rows.add(rows).draw();
            return;
        }

        deathCauseTable = $('#deathCauseTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'death_icd10',
                    render: function (value) {
                        return `<span class="death-badge">${escapeHtml(value)}</span>`;
                    }
                },
                {
                    data: 'death_cause_display'
                },
                {
                    data: 'death_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function renderOtherCauseTable(rows) {
        if (deathOtherCauseTable) {
            deathOtherCauseTable.clear().rows.add(rows).draw();
            return;
        }

        deathOtherCauseTable = $('#deathOtherCauseTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[1, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'death_diag_other'
                },
                {
                    data: 'death_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function renderPlaceTable(rows) {
        if (deathPlaceTable) {
            deathPlaceTable.clear().rows.add(rows).draw();
            return;
        }

        deathPlaceTable = $('#deathPlaceTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'death_hospcode'
                },
                {
                    data: 'death_place'
                },
                {
                    data: 'death_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function setDeathLoading(show) {
        document.getElementById('deathLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showDeathError(message) {
        const errorBox = document.getElementById('deathErrorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    function setDeathText(id, value) {
        const element = document.getElementById(id);

        if (element) {
            element.textContent = value;
        }
    }

    function toNumber(value) {
        const number = Number(value);

        return Number.isFinite(number) ? number : 0;
    }

    function numberFormat(value) {
        return toNumber(value).toLocaleString('th-TH', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    }

    function numberRender(value) {
        return numberFormat(value);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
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
