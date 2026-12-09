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
    .lab-year-page,
    .lab-year-page * {
        box-sizing: border-box;
    }

    .lab-year-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .lab-year-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .lab-year-title {
        margin: 0 0 6px;
        color: #0f2a5f;
        font-size: 30px;
        font-weight: 950;
    }

    .lab-year-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.65;
    }

    .lab-year-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .lab-year-chip {
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 850;
        white-space: nowrap;
    }

    .lab-year-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .lab-year-card-body {
        padding: 20px;
    }

    .lab-year-filter-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .lab-year-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .lab-year-input {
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

    .lab-year-btn {
        width: 100%;
        height: 42px;
        border: 1px solid transparent;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .lab-year-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .lab-year-btn-secondary {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .lab-year-period,
    .lab-year-updated {
        margin-top: 12px;
        color: #64748b;
        font-size: 13px;
    }

    .lab-year-loading,
    .lab-year-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        font-weight: 850;
    }

    .lab-year-loading {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .lab-year-error {
        background: #fef2f2;
        color: #b91c1c;
        white-space: pre-wrap;
    }

    .lab-year-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .lab-year-kpi {
        position: relative;
        min-height: 120px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .lab-year-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 999px;
        background: #eff6ff;
        content: "";
    }

    .lab-year-kpi-label,
    .lab-year-kpi-value,
    .lab-year-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .lab-year-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .lab-year-kpi-value {
        color: #0f172a;
        font-size: 29px;
        font-weight: 950;
        line-height: 1;
    }

    .lab-year-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .lab-year-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .lab-year-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .lab-year-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .lab-year-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    .lab-year-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .lab-year-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .lab-year-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .lab-year-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .lab-year-page .dataTables_wrapper .dataTables_filter input,
    .lab-year-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    .lab-year-code-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 8px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 850;
    }

    @media (max-width: 1400px) {
        .lab-year-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .lab-year-header,
        .lab-year-filter-grid,
        .lab-year-grid-main,
        .lab-year-grid-2 {
            grid-template-columns: 1fr;
        }

        .lab-year-header {
            display: flex;
            flex-direction: column;
        }

        .lab-year-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .lab-year-page {
            padding: 14px;
        }

        .lab-year-title {
            font-size: 24px;
        }

        .lab-year-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .lab-year-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="lab-year-page mis-page">
    <div class="lab-year-header">
        <div>
            <h1 class="lab-year-title">รายงานการสั่ง Lab รายปี</h1>

            <div class="lab-year-subtitle">
                สรุปจำนวนการสั่งตรวจ Lab และต้นทุนแยกตามรายการ
                สำหรับปีงบประมาณ ตุลาคม - กันยายน
            </div>
        </div>

        <div class="lab-year-chip-wrap">
            <span class="lab-year-chip">ปีงบประมาณ</span>
            <span class="lab-year-chip">Lab Order</span>
            <span class="lab-year-chip">ต้นทุนบริการ</span>
            <span class="lab-year-chip">รายเดือน</span>
        </div>
    </div>

    <div class="lab-year-card">
        <div class="lab-year-card-body">
            <form id="labYearFilterForm">
                <div class="lab-year-filter-grid">
                    <div class="lab-year-form-group">
                        <label for="labFiscalYear">ปีงบประมาณ</label>

                        <select id="labFiscalYear" class="lab-year-input">
                            @foreach($fiscalYears as $year)
                                <option
                                    value="{{ $year }}"
                                    {{ (int) $fiscalYear === (int) $year ? 'selected' : '' }}
                                >
                                    ปีงบประมาณ {{ $year }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <button
                            class="lab-year-btn lab-year-btn-primary"
                            type="submit"
                        >
                            โหลดรายงาน
                        </button>
                    </div>

                    <div>
                        <button
                            id="labCurrentYearBtn"
                            class="lab-year-btn lab-year-btn-secondary"
                            type="button"
                        >
                            ปีงบประมาณปัจจุบัน
                        </button>
                    </div>
                </div>
            </form>

            <div class="lab-year-period">
                ช่วงข้อมูล: <span id="labPeriodText">-</span>
            </div>

            <div class="lab-year-updated">
                อัปเดตล่าสุด: <span id="labUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="labLoadingBox" class="lab-year-loading">
        กำลังโหลดรายงานการสั่ง Lab...
    </div>

    <div id="labErrorBox" class="lab-year-error"></div>

    <div class="lab-year-kpi-grid">
        <div class="lab-year-kpi">
            <div class="lab-year-kpi-label">จำนวนสั่ง Lab</div>
            <div id="labOrderCount" class="lab-year-kpi-value">0</div>
            <div class="lab-year-kpi-unit">จำนวนรายการสั่งตรวจทั้งหมด</div>
        </div>

        <div class="lab-year-kpi">
            <div class="lab-year-kpi-label">จำนวนรายการ Lab</div>
            <div id="labItemCount" class="lab-year-kpi-value">0</div>
            <div class="lab-year-kpi-unit">Lab item ไม่ซ้ำ</div>
        </div>

        <div class="lab-year-kpi">
            <div class="lab-year-kpi-label">ต้นทุนรวม</div>
            <div id="labTotalCost" class="lab-year-kpi-value">0</div>
            <div class="lab-year-kpi-unit">บาท</div>
        </div>

        <div class="lab-year-kpi">
            <div class="lab-year-kpi-label">รายการสั่งมากสุด</div>
            <div id="labTopItemCount" class="lab-year-kpi-value">0</div>
            <div id="labTopItemName" class="lab-year-kpi-unit">-</div>
        </div>

        <div class="lab-year-kpi">
            <div class="lab-year-kpi-label">เดือนสั่งมากสุด</div>
            <div id="labMaxMonthCount" class="lab-year-kpi-value">0</div>
            <div id="labMaxMonthName" class="lab-year-kpi-unit">-</div>
        </div>

        <div class="lab-year-kpi">
            <div class="lab-year-kpi-label">ปีงบประมาณ</div>
            <div id="labFiscalYearLabel" class="lab-year-kpi-value">-</div>
            <div class="lab-year-kpi-unit">ต.ค. - ก.ย.</div>
        </div>
    </div>

    <div class="lab-year-grid-main">
        <div class="lab-year-card">
            <div class="lab-year-card-body">
                <div class="lab-year-section-title">แนวโน้มการสั่ง Lab รายเดือน</div>

                <div class="lab-year-section-subtitle">
                    จำนวนรายการสั่งตรวจในรอบปีงบประมาณ
                </div>

                <canvas id="labMonthlyChart" height="105"></canvas>
            </div>
        </div>

        <div class="lab-year-card">
            <div class="lab-year-card-body">
                <div class="lab-year-section-title">ต้นทุน Lab รายเดือน</div>

                <div class="lab-year-section-subtitle">
                    คำนวณตามจำนวนสั่งและต้นทุนต่อหน่วย
                </div>

                <canvas id="labMonthlyCostChart" height="205"></canvas>
            </div>
        </div>
    </div>

    <div class="lab-year-grid-2">
        <div class="lab-year-card">
            <div class="lab-year-card-body">
                <div class="lab-year-section-title">10 อันดับรายการ Lab ที่สั่งมากที่สุด</div>

                <div class="lab-year-section-subtitle">
                    เรียงตามจำนวนการสั่งตรวจ
                </div>

                <canvas id="labTopItemsChart" height="235"></canvas>
            </div>
        </div>

        <div class="lab-year-card">
            <div class="lab-year-card-body">
                <div class="lab-year-section-title">10 อันดับต้นทุน Lab สูงสุด</div>

                <div class="lab-year-section-subtitle">
                    เรียงตามต้นทุนรวมในรอบปีงบประมาณ
                </div>

                <canvas id="labTopCostsChart" height="235"></canvas>
            </div>
        </div>
    </div>

    <div class="lab-year-card">
        <div class="lab-year-card-body">
            <div class="lab-year-section-title">ตารางรายงานการสั่ง Lab รายปี</div>

            <div class="lab-year-section-subtitle">
                แสดงจำนวนสั่งแยกเดือน ตุลาคม - กันยายน ต้นทุนต่อหน่วย และต้นทุนรวม
            </div>

            <div class="lab-year-table-wrap">
                <table
                    id="labDetailTable"
                    class="display nowrap"
                    style="width:100%"
                >
                    <thead>
                        <tr>
                            <th>รหัส</th>
                            <th>รายการ Lab</th>
                            <th>ต.ค.</th>
                            <th>พ.ย.</th>
                            <th>ธ.ค.</th>
                            <th>ม.ค.</th>
                            <th>ก.พ.</th>
                            <th>มี.ค.</th>
                            <th>เม.ย.</th>
                            <th>พ.ค.</th>
                            <th>มิ.ย.</th>
                            <th>ก.ค.</th>
                            <th>ส.ค.</th>
                            <th>ก.ย.</th>
                            <th>รวม</th>
                            <th>ต้นทุน/หน่วย</th>
                            <th>ต้นทุนรวม</th>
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
    const labDataUrl = "{{ route('lab.annual-order.data') }}";

    const currentFiscalYear = "{{ $fiscalYears[1] ?? $fiscalYear }}";

    let labMonthlyChart = null;
    let labMonthlyCostChart = null;
    let labTopItemsChart = null;
    let labTopCostsChart = null;
    let labDetailTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadLabYearDashboard();

        document.getElementById('labYearFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadLabYearDashboard();
            });

        document.getElementById('labCurrentYearBtn')
            .addEventListener('click', function () {
                document.getElementById('labFiscalYear').value = currentFiscalYear;
                loadLabYearDashboard();
            });
    });

    async function loadLabYearDashboard() {
        setLabLoading(true);
        showLabError(null);

        const fiscalYear = document.getElementById('labFiscalYear').value;

        const url =
            `${labDataUrl}?fiscal_year=${encodeURIComponent(fiscalYear)}`;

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
                    'ไม่สามารถโหลดรายงานการสั่ง Lab ได้'
                );
            }

            renderLabSummary(json.summary, json.filters);
            renderLabCharts(json);
            renderLabTable(json.details || []);
        } catch (error) {
            console.error(error);

            showLabError(
                error.message ||
                'เกิดข้อผิดพลาดในการโหลดข้อมูล'
            );
        } finally {
            setLabLoading(false);
        }
    }

    function renderLabSummary(summary, filters) {
        setLabText('labUpdatedAt', filters.updated_at || '-');
        setLabText('labPeriodText', filters.period_text || '-');
        setLabText('labFiscalYearLabel', filters.fiscal_year || '-');

        setLabText('labOrderCount', numberFormat(summary.order_count));
        setLabText('labItemCount', numberFormat(summary.item_count));
        setLabText('labTotalCost', currencyFormat(summary.total_cost));

        setLabText('labTopItemCount', numberFormat(summary.top_item_count));
        setLabText('labTopItemName', summary.top_item_name || '-');

        setLabText('labMaxMonthCount', numberFormat(summary.max_month_count));
        setLabText('labMaxMonthName', summary.max_month_name || '-');
    }

    function renderLabCharts(json) {
        renderMonthlyChart(json.monthly || []);
        renderMonthlyCostChart(json.monthly || []);
        renderTopItemsChart(json.top_items || []);
        renderTopCostsChart(json.top_costs || []);
    }

    function renderMonthlyChart(rows) {
        const canvas = document.getElementById('labMonthlyChart');

        if (labMonthlyChart) {
            labMonthlyChart.destroy();
        }

        labMonthlyChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: rows.map(row => row.month_label),
                datasets: [
                    {
                        label: 'จำนวนสั่ง Lab',
                        data: rows.map(row => toNumber(row.order_count)),
                        borderWidth: 3,
                        tension: 0.35
                    }
                ]
            },
            options: {
                responsive: true,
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
                            text: 'จำนวนรายการ'
                        }
                    }
                }
            }
        });
    }

    function renderMonthlyCostChart(rows) {
        const canvas = document.getElementById('labMonthlyCostChart');

        if (labMonthlyCostChart) {
            labMonthlyCostChart.destroy();
        }

        labMonthlyCostChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.month_label),
                datasets: [
                    {
                        label: 'ต้นทุนรวม',
                        data: rows.map(row => toNumber(row.total_cost))
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return `ต้นทุน: ${currencyFormat(context.raw)} บาท`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'บาท'
                        }
                    }
                }
            }
        });
    }

    function renderTopItemsChart(rows) {
        const canvas = document.getElementById('labTopItemsChart');

        if (labTopItemsChart) {
            labTopItemsChart.destroy();
        }

        labTopItemsChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => shortText(row.lab_items_name, 38)),
                datasets: [
                    {
                        label: 'จำนวนสั่ง',
                        data: rows.map(row => toNumber(row.total_count))
                    }
                ]
            },
            options: horizontalBarOptions('จำนวนสั่ง')
        });
    }

    function renderTopCostsChart(rows) {
        const canvas = document.getElementById('labTopCostsChart');

        if (labTopCostsChart) {
            labTopCostsChart.destroy();
        }

        labTopCostsChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => shortText(row.lab_items_name, 38)),
                datasets: [
                    {
                        label: 'ต้นทุนรวม',
                        data: rows.map(row => toNumber(row.total_cost))
                    }
                ]
            },
            options: horizontalBarOptions('บาท', true)
        });
    }

    function horizontalBarOptions(unit, isCurrency = false) {
        return {
            responsive: true,
            indexAxis: 'y',
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            const value = context.raw;

                            return isCurrency
                                ? `${context.dataset.label}: ${currencyFormat(value)} บาท`
                                : `${context.dataset.label}: ${numberFormat(value)} ${unit}`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true
                }
            }
        };
    }

    function renderLabTable(rows) {
        if (labDetailTable) {
            labDetailTable.clear().rows.add(rows).draw();
            return;
        }

        labDetailTable = $('#labDetailTable').DataTable({
            data: rows,
            responsive: true,
            scrollX: true,
            pageLength: 25,
            order: [[14, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'lab_items_code',
                    render: function (value) {
                        return `<span class="lab-year-code-badge">${escapeHtml(value)}</span>`;
                    }
                },
                {
                    data: 'lab_items_name'
                },
                {
                    data: 'oct_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'nov_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'dec_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'jan_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'feb_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'mar_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'apr_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'may_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'jun_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'jul_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'aug_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'sep_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'total_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'unit_cost',
                    className: 'dt-body-right',
                    render: currencyRender
                },
                {
                    data: 'total_cost',
                    className: 'dt-body-right',
                    render: currencyRender
                }
            ]
        });
    }

    function setLabLoading(show) {
        document.getElementById('labLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showLabError(message) {
        const errorBox = document.getElementById('labErrorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    function setLabText(id, value) {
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
            maximumFractionDigits: 0
        });
    }

    function currencyFormat(value) {
        return toNumber(value).toLocaleString('th-TH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function numberRender(value) {
        return numberFormat(value);
    }

    function currencyRender(value) {
        return currencyFormat(value);
    }

    function shortText(value, maxLength) {
        const text = String(value ?? '');

        return text.length > maxLength
            ? `${text.slice(0, maxLength)}…`
            : text;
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
