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
    .outlab-page,
    .outlab-page * {
        box-sizing: border-box;
    }

    .outlab-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .outlab-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .outlab-title {
        margin: 0 0 6px;
        color: #0f2a5f;
        font-size: 30px;
        font-weight: 950;
    }

    .outlab-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.65;
    }

    .outlab-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .outlab-chip {
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 850;
        white-space: nowrap;
    }

    .outlab-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .outlab-card-body {
        padding: 20px;
    }

    .outlab-filter-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .outlab-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .outlab-input {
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

    .outlab-btn {
        width: 100%;
        height: 42px;
        border: 1px solid transparent;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .outlab-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .outlab-btn-secondary {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .outlab-period,
    .outlab-updated {
        margin-top: 12px;
        color: #64748b;
        font-size: 13px;
    }

    .outlab-loading,
    .outlab-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        font-weight: 850;
    }

    .outlab-loading {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .outlab-error {
        background: #fef2f2;
        color: #b91c1c;
        white-space: pre-wrap;
    }

    .outlab-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .outlab-kpi {
        position: relative;
        min-height: 120px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .outlab-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 999px;
        background: #eff6ff;
        content: "";
    }

    .outlab-kpi-label,
    .outlab-kpi-value,
    .outlab-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .outlab-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .outlab-kpi-value {
        color: #0f172a;
        font-size: 29px;
        font-weight: 950;
        line-height: 1;
    }

    .outlab-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .outlab-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .outlab-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .outlab-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .outlab-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    .outlab-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .outlab-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .outlab-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .outlab-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .outlab-page .dataTables_wrapper .dataTables_filter input,
    .outlab-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    .outlab-code-badge {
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
        .outlab-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .outlab-header,
        .outlab-filter-grid,
        .outlab-grid-main,
        .outlab-grid-2 {
            grid-template-columns: 1fr;
        }

        .outlab-header {
            display: flex;
            flex-direction: column;
        }

        .outlab-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .outlab-page {
            padding: 14px;
        }

        .outlab-title {
            font-size: 24px;
        }

        .outlab-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .outlab-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="outlab-page mis-page">
    <div class="outlab-header">
        <div>
            <h1 class="outlab-title">รายงานยอดการสั่ง Lab นอก</h1>

            <div class="outlab-subtitle">
                สรุปเชิงสถิติการสั่งตรวจจากฟอร์ม OUTLAB เพื่อใช้ประกอบการตัดสินใจ
                ไม่มีข้อมูลรายบุคคลหรือชื่อผู้ป่วย
            </div>
        </div>

        <div class="outlab-chip-wrap">
            <span class="outlab-chip">OUTLAB</span>
            <span class="outlab-chip">เชิงสถิติ</span>
            <span class="outlab-chip">มูลค่าบริการ</span>
            <span class="outlab-chip">รายเดือน</span>
            <span class="outlab-chip">ปีงบประมาณ</span>
        </div>
    </div>

    <div class="outlab-card">
        <div class="outlab-card-body">
            <form id="outlabFilterForm">
                <div class="outlab-filter-grid">
                    <div class="outlab-form-group">
                        <label for="outlabFiscalYear">ปีงบประมาณ</label>

                        <select id="outlabFiscalYear" class="outlab-input">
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
                            class="outlab-btn outlab-btn-primary"
                            type="submit"
                        >
                            โหลดรายงาน
                        </button>
                    </div>

                    <div>
                        <button
                            id="outlabCurrentYearBtn"
                            class="outlab-btn outlab-btn-secondary"
                            type="button"
                        >
                            ปีงบประมาณปัจจุบัน
                        </button>
                    </div>
                </div>
            </form>

            <div class="outlab-period">
                ช่วงข้อมูล: <span id="outlabPeriodText">-</span>
            </div>

            <div class="outlab-updated">
                อัปเดตล่าสุด: <span id="outlabUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="outlabLoadingBox" class="outlab-loading">
        กำลังโหลดรายงานยอดการสั่ง Lab นอก...
    </div>

    <div id="outlabErrorBox" class="outlab-error"></div>

    <div class="outlab-kpi-grid">
        <div class="outlab-kpi">
            <div class="outlab-kpi-label">จำนวนสั่ง Lab นอก</div>
            <div id="outlabOrderCount" class="outlab-kpi-value">0</div>
            <div class="outlab-kpi-unit">จำนวนรายการสั่งตรวจทั้งหมด</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">จำนวนชนิด Lab</div>
            <div id="outlabItemCount" class="outlab-kpi-value">0</div>
            <div class="outlab-kpi-unit">จำนวนรายการ Lab ไม่ซ้ำ</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">มูลค่ารวม</div>
            <div id="outlabTotalValue" class="outlab-kpi-value">0</div>
            <div class="outlab-kpi-unit">บาท ตาม service_price</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">มูลค่าสูงสุด</div>
            <div id="outlabTopValueAmount" class="outlab-kpi-value">0</div>
            <div id="outlabTopValueName" class="outlab-kpi-unit">-</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">สั่งมากที่สุด</div>
            <div id="outlabTopItemCount" class="outlab-kpi-value">0</div>
            <div id="outlabTopItemName" class="outlab-kpi-unit">-</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">เดือนสั่งมากสุด</div>
            <div id="outlabMaxMonthCount" class="outlab-kpi-value">0</div>
            <div id="outlabMaxMonthName" class="outlab-kpi-unit">-</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">ผู้ป่วยนอก</div>
            <div id="outlabOpdCount" class="outlab-kpi-value">0</div>
            <div class="outlab-kpi-unit">จำนวนรายการสั่งตรวจ</div>
        </div>

        <div class="outlab-kpi">
            <div class="outlab-kpi-label">ผู้ป่วยใน</div>
            <div id="outlabIpdCount" class="outlab-kpi-value">0</div>
            <div class="outlab-kpi-unit">จำนวนรายการสั่งตรวจ</div>
        </div>
    </div>

    <div class="outlab-grid-main">
        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">แนวโน้มการสั่ง Lab นอกรายเดือน</div>

                <div class="outlab-section-subtitle">
                    แสดงจำนวนรายการสั่งตรวจในรอบปีงบประมาณ ตุลาคม - กันยายน
                </div>

                <canvas id="outlabMonthlyChart" height="105"></canvas>
            </div>
        </div>

        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">มูลค่า Lab นอกรายเดือน</div>

                <div class="outlab-section-subtitle">
                    คำนวณจากผลรวม service_price ของแต่ละรายการที่สั่ง
                </div>

                <canvas id="outlabMonthlyValueChart" height="205"></canvas>
            </div>
        </div>
    </div>

    <div class="outlab-grid-2">
        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">10 อันดับรายการที่สั่งมากที่สุด</div>

                <div class="outlab-section-subtitle">
                    ใช้สำหรับดูรายการ Lab นอกที่มีปริมาณสูง
                </div>

                <canvas id="outlabTopItemsChart" height="235"></canvas>
            </div>
        </div>

        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">10 อันดับมูลค่าสูงสุด</div>

                <div class="outlab-section-subtitle">
                    ใช้ประกอบการวิเคราะห์ต้นทุนและวางแผนงบประมาณ
                </div>

                <canvas id="outlabTopValuesChart" height="235"></canvas>
            </div>
        </div>
    </div>

    <div class="outlab-grid-2">
        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">สัดส่วนผู้ป่วยนอก / ผู้ป่วยใน</div>

                <div class="outlab-section-subtitle">
                    นับจากการมีหรือไม่มี AN ในตาราง ovst
                </div>

                <canvas id="outlabPatientTypeChart" height="205"></canvas>
            </div>
        </div>

        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">10 อันดับสิทธิการรักษาตามมูลค่า</div>

                <div class="outlab-section-subtitle">
                    สรุปจาก pttype ของ visit ที่สั่ง Lab นอก
                </div>

                <canvas id="outlabPttypeChart" height="205"></canvas>
            </div>
        </div>
    </div>

    <div class="outlab-grid-2">
        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">สรุปตามชื่อฟอร์มที่สั่ง</div>

                <div class="outlab-table-wrap">
                    <table
                        id="outlabFormTable"
                        class="display nowrap"
                        style="width:100%"
                    >
                        <thead>
                            <tr>
                                <th>ชื่อฟอร์ม</th>
                                <th>จำนวนสั่ง</th>
                                <th>มูลค่า</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>

        <div class="outlab-card">
            <div class="outlab-card-body">
                <div class="outlab-section-title">สรุปตามสิทธิการรักษา</div>

                <div class="outlab-table-wrap">
                    <table
                        id="outlabPttypeTable"
                        class="display nowrap"
                        style="width:100%"
                    >
                        <thead>
                            <tr>
                                <th>สิทธิการรักษา</th>
                                <th>จำนวนสั่ง</th>
                                <th>มูลค่า</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="outlab-card">
        <div class="outlab-card-body">
            <div class="outlab-section-title">รายละเอียดการสั่ง Lab นอก รายปี</div>

            <div class="outlab-section-subtitle">
                สรุปรายการ Lab นอกและจำนวนสั่งรายเดือน ไม่มีข้อมูลผู้ป่วยรายบุคคล
            </div>

            <div class="outlab-table-wrap">
                <table
                    id="outlabDetailTable"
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
                            <th>ราคาเฉลี่ย/หน่วย</th>
                            <th>มูลค่ารวม</th>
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
    const outlabDataUrl = "{{ route('lab.outlab.data') }}";
    const currentFiscalYear = "{{ $currentFiscalYear }}";

    let outlabMonthlyChart = null;
    let outlabMonthlyValueChart = null;
    let outlabTopItemsChart = null;
    let outlabTopValuesChart = null;
    let outlabPatientTypeChart = null;
    let outlabPttypeChart = null;

    let outlabDetailTable = null;
    let outlabPttypeTable = null;
    let outlabFormTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadOutlabDashboard();

        document.getElementById('outlabFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadOutlabDashboard();
            });

        document.getElementById('outlabCurrentYearBtn')
            .addEventListener('click', function () {
                document.getElementById('outlabFiscalYear').value = currentFiscalYear;
                loadOutlabDashboard();
            });
    });

    async function loadOutlabDashboard() {
        setOutlabLoading(true);
        showOutlabError(null);

        const fiscalYear = document.getElementById('outlabFiscalYear').value;

        const url =
            `${outlabDataUrl}?fiscal_year=${encodeURIComponent(fiscalYear)}`;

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
                    'ไม่สามารถโหลดรายงานยอดการสั่ง Lab นอกได้'
                );
            }

            renderOutlabSummary(json.summary, json.filters);
            renderOutlabCharts(json);
            renderOutlabTables(json);
        } catch (error) {
            console.error(error);

            showOutlabError(
                error.message ||
                'เกิดข้อผิดพลาดในการโหลดข้อมูล'
            );
        } finally {
            setOutlabLoading(false);
        }
    }

    function renderOutlabSummary(summary, filters) {
        setOutlabText('outlabUpdatedAt', filters.updated_at || '-');
        setOutlabText('outlabPeriodText', filters.period_text || '-');

        setOutlabText('outlabOrderCount', numberFormat(summary.order_count));
        setOutlabText('outlabItemCount', numberFormat(summary.item_count));
        setOutlabText('outlabTotalValue', currencyFormat(summary.total_value));

        setOutlabText(
            'outlabTopValueAmount',
            currencyFormat(summary.top_value_amount)
        );
        setOutlabText(
            'outlabTopValueName',
            summary.top_value_name || '-'
        );

        setOutlabText(
            'outlabTopItemCount',
            numberFormat(summary.top_item_count)
        );
        setOutlabText(
            'outlabTopItemName',
            summary.top_item_name || '-'
        );

        setOutlabText(
            'outlabMaxMonthCount',
            numberFormat(summary.max_month_count)
        );
        setOutlabText(
            'outlabMaxMonthName',
            summary.max_month_name || '-'
        );

        setOutlabText(
            'outlabOpdCount',
            numberFormat(summary.outpatient_count)
        );
        setOutlabText(
            'outlabIpdCount',
            numberFormat(summary.inpatient_count)
        );
    }

    function renderOutlabCharts(json) {
        renderOutlabMonthlyChart(json.monthly || []);
        renderOutlabMonthlyValueChart(json.monthly || []);
        renderOutlabTopItemsChart(json.top_items || []);
        renderOutlabTopValuesChart(json.top_values || []);
        renderOutlabPatientTypeChart(json.patient_types || []);
        renderOutlabPttypeChart(json.pttypes || []);
    }

    function renderOutlabMonthlyChart(rows) {
        const canvas = document.getElementById('outlabMonthlyChart');

        if (outlabMonthlyChart) {
            outlabMonthlyChart.destroy();
        }

        outlabMonthlyChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: rows.map(row => row.month_label),
                datasets: [
                    {
                        label: 'จำนวนสั่ง Lab นอก',
                        data: rows.map(row => toNumber(row.order_count)),
                        borderWidth: 3,
                        tension: 0.35
                    }
                ]
            },
            options: lineChartOptions('จำนวนรายการ')
        });
    }

    function renderOutlabMonthlyValueChart(rows) {
        const canvas = document.getElementById('outlabMonthlyValueChart');

        if (outlabMonthlyValueChart) {
            outlabMonthlyValueChart.destroy();
        }

        outlabMonthlyValueChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.month_label),
                datasets: [
                    {
                        label: 'มูลค่ารวม',
                        data: rows.map(row => toNumber(row.total_value))
                    }
                ]
            },
            options: barChartOptions('บาท', true)
        });
    }

    function renderOutlabTopItemsChart(rows) {
        const canvas = document.getElementById('outlabTopItemsChart');

        if (outlabTopItemsChart) {
            outlabTopItemsChart.destroy();
        }

        outlabTopItemsChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => shortText(row.lab_items_name, 40)),
                datasets: [
                    {
                        label: 'จำนวนสั่ง',
                        data: rows.map(row => toNumber(row.total_count))
                    }
                ]
            },
            options: horizontalBarOptions('จำนวนรายการ')
        });
    }

    function renderOutlabTopValuesChart(rows) {
        const canvas = document.getElementById('outlabTopValuesChart');

        if (outlabTopValuesChart) {
            outlabTopValuesChart.destroy();
        }

        outlabTopValuesChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => shortText(row.lab_items_name, 40)),
                datasets: [
                    {
                        label: 'มูลค่ารวม',
                        data: rows.map(row => toNumber(row.total_value))
                    }
                ]
            },
            options: horizontalBarOptions('บาท', true)
        });
    }

    function renderOutlabPatientTypeChart(rows) {
        const canvas = document.getElementById('outlabPatientTypeChart');

        if (outlabPatientTypeChart) {
            outlabPatientTypeChart.destroy();
        }

        outlabPatientTypeChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => row.patient_type),
                datasets: [
                    {
                        data: rows.map(row => toNumber(row.order_count))
                    }
                ]
            },
            options: doughnutOptions('รายการ')
        });
    }

    function renderOutlabPttypeChart(rows) {
        const canvas = document.getElementById('outlabPttypeChart');

        if (outlabPttypeChart) {
            outlabPttypeChart.destroy();
        }

        outlabPttypeChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => shortText(row.pttype_name, 24)),
                datasets: [
                    {
                        data: rows.map(row => toNumber(row.total_value))
                    }
                ]
            },
            options: doughnutOptions('บาท', true)
        });
    }

    function lineChartOptions(unit) {
        return {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return `${context.dataset.label}: ${numberFormat(context.raw)} ${unit}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: unit
                    }
                }
            }
        };
    }

    function barChartOptions(unit, isCurrency = false) {
        return {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return isCurrency
                                ? `${context.dataset.label}: ${currencyFormat(context.raw)} บาท`
                                : `${context.dataset.label}: ${numberFormat(context.raw)} ${unit}`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: unit
                    }
                }
            }
        };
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
                            return isCurrency
                                ? `${context.dataset.label}: ${currencyFormat(context.raw)} บาท`
                                : `${context.dataset.label}: ${numberFormat(context.raw)} ${unit}`;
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

    function doughnutOptions(unit, isCurrency = false) {
        return {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return isCurrency
                                ? `${context.label}: ${currencyFormat(context.raw)} บาท`
                                : `${context.label}: ${numberFormat(context.raw)} ${unit}`;
                        }
                    }
                }
            }
        };
    }

    function renderOutlabTables(json) {
        renderOutlabDetailTable(json.details || []);
        renderOutlabPttypeTable(json.pttypes || []);
        renderOutlabFormTable(json.forms || []);
    }

    function renderOutlabDetailTable(rows) {
        if (outlabDetailTable) {
            outlabDetailTable.clear().rows.add(rows).draw();
            return;
        }

        outlabDetailTable = $('#outlabDetailTable').DataTable({
            data: rows,
            responsive: true,
            scrollX: true,
            pageLength: 25,
            order: [[16, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'lab_items_code',
                    render: function (value) {
                        return `<span class="outlab-code-badge">${escapeHtml(value)}</span>`;
                    }
                },
                { data: 'lab_items_name' },
                { data: 'oct_count', className: 'dt-body-right', render: numberRender },
                { data: 'nov_count', className: 'dt-body-right', render: numberRender },
                { data: 'dec_count', className: 'dt-body-right', render: numberRender },
                { data: 'jan_count', className: 'dt-body-right', render: numberRender },
                { data: 'feb_count', className: 'dt-body-right', render: numberRender },
                { data: 'mar_count', className: 'dt-body-right', render: numberRender },
                { data: 'apr_count', className: 'dt-body-right', render: numberRender },
                { data: 'may_count', className: 'dt-body-right', render: numberRender },
                { data: 'jun_count', className: 'dt-body-right', render: numberRender },
                { data: 'jul_count', className: 'dt-body-right', render: numberRender },
                { data: 'aug_count', className: 'dt-body-right', render: numberRender },
                { data: 'sep_count', className: 'dt-body-right', render: numberRender },
                { data: 'total_count', className: 'dt-body-right', render: numberRender },
                { data: 'avg_unit_price', className: 'dt-body-right', render: currencyRender },
                { data: 'total_value', className: 'dt-body-right', render: currencyRender }
            ]
        });
    }

    function renderOutlabPttypeTable(rows) {
        if (outlabPttypeTable) {
            outlabPttypeTable.clear().rows.add(rows).draw();
            return;
        }

        outlabPttypeTable = $('#outlabPttypeTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                { data: 'pttype_name' },
                { data: 'order_count', className: 'dt-body-right', render: numberRender },
                { data: 'total_value', className: 'dt-body-right', render: currencyRender }
            ]
        });
    }

    function renderOutlabFormTable(rows) {
        if (outlabFormTable) {
            outlabFormTable.clear().rows.add(rows).draw();
            return;
        }

        outlabFormTable = $('#outlabFormTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                { data: 'form_name' },
                { data: 'order_count', className: 'dt-body-right', render: numberRender },
                { data: 'total_value', className: 'dt-body-right', render: currencyRender }
            ]
        });
    }

    function setOutlabLoading(show) {
        document.getElementById('outlabLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showOutlabError(message) {
        const errorBox = document.getElementById('outlabErrorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    function setOutlabText(id, value) {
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
