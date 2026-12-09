@extends('layouts.app')

@section('content')

<link href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css" rel="stylesheet">

<style>
    .wt-page,
    .wt-page * {
        box-sizing: border-box;
    }

    .wt-page a {
        text-decoration: none;
    }

    .wt-page {
        padding: 26px;
        background: #f4f7fb;
        min-height: calc(100vh - 60px);
        color: #0f172a;
    }

    .wt-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .wt-title {
        margin: 0 0 6px 0;
        font-size: 30px;
        font-weight: 900;
        color: #0f2a5f;
        letter-spacing: -0.5px;
    }

    .wt-subtitle {
        color: #64748b;
        font-size: 15px;
        line-height: 1.6;
    }

    .wt-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .wt-chip {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 800;
        color: #1e40af;
        background: #eef4ff;
        border: 1px solid #dbeafe;
        white-space: nowrap;
    }

    .wt-card {
        background: #ffffff;
        border-radius: 22px;
        border: 1px solid #e8eef8;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
        margin-bottom: 18px;
    }

    .wt-card-body {
        padding: 20px;
    }

    .wt-filter-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .wt-form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 800;
        color: #334155;
    }

    .wt-lab-toggle {
        display: flex;
        align-items: center;
        gap: 9px;
        width: fit-content;
        min-height: 44px;
        margin: 8px 0 0;
        font-weight: 700;
        color: #334155;
        cursor: pointer;
    }

    .wt-lab-toggle input {
        flex: 0 0 auto;
        width: 18px;
        height: 18px;
        margin: 0;
        accent-color: #1d4ed8;
    }

    .wt-input {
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

    .wt-input:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.10);
    }

    .wt-btn {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 0;
        padding: 0 14px;
        font-size: 14px;
        font-weight: 900;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .wt-btn-primary {
        color: #ffffff;
        background: #1d4ed8;
    }

    .wt-btn-primary:hover {
        background: #1e40af;
    }

    .wt-btn-secondary {
        color: #0f172a;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
    }

    .wt-btn-secondary:hover {
        background: #e2e8f0;
    }

    .wt-updated {
        margin-top: 12px;
        font-size: 13px;
        color: #64748b;
    }

    .wt-loading {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fff7ed;
        color: #9a3412;
        font-weight: 900;
        margin-bottom: 18px;
    }

    .wt-error {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fef2f2;
        color: #991b1b;
        font-weight: 800;
        white-space: pre-wrap;
        margin-bottom: 18px;
    }

    .wt-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .wt-kpi {
        position: relative;
        overflow: hidden;
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e8eef8;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        padding: 18px;
        min-height: 118px;
    }

    .wt-kpi:after {
        content: "";
        position: absolute;
        right: -28px;
        top: -28px;
        width: 85px;
        height: 85px;
        border-radius: 999px;
        background: #eff6ff;
    }

    .wt-kpi-label {
        position: relative;
        z-index: 1;
        font-size: 13px;
        font-weight: 800;
        color: #64748b;
        margin-bottom: 10px;
    }

    .wt-kpi-value {
        position: relative;
        z-index: 1;
        font-size: 30px;
        line-height: 1;
        font-weight: 950;
        color: #0f172a;
    }

    .wt-kpi-unit {
        position: relative;
        z-index: 1;
        margin-top: 8px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }

    .wt-chart-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .wt-chart-grid-sub {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .wt-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .wt-section-title {
        font-size: 18px;
        font-weight: 950;
        color: #0f172a;
        margin-bottom: 4px;
    }

    .wt-table-heading {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 10px;
    }

    .wt-page .wt-export {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: auto;
        min-height: 44px;
        color: #fff;
        background: #166534;
    }

    .wt-page .wt-export:hover {
        background: #14532d;
    }

    .wt-section-subtitle {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 14px;
        line-height: 1.5;
    }

    .wt-table-simple {
        width: 100%;
        border-collapse: collapse;
    }

    .wt-table-simple th,
    .wt-table-simple td {
        padding: 12px;
        border: 1px solid #e2e8f0;
        font-size: 14px;
        text-align: left;
    }

    .wt-table-simple th {
        width: 190px;
        color: #334155;
        background: #f8fafc;
        font-weight: 900;
    }

    .wt-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 16px;
        border-bottom: 1px solid #e2e8f0;
        padding-bottom: 10px;
    }

    .wt-tab-btn {
        border: 0;
        border-radius: 999px;
        padding: 9px 16px;
        background: #f1f5f9;
        color: #475569;
        font-weight: 900;
        cursor: pointer;
    }

    .wt-tab-btn.active {
        color: #ffffff;
        background: #1d4ed8;
    }

    .wt-tab-pane {
        display: none;
    }

    .wt-tab-pane.active {
        display: block;
    }

    .wt-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .wt-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .wt-page table.dataTable thead th {
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .wt-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .wt-page .dataTables_wrapper .dataTables_filter input,
    .wt-page .dataTables_wrapper .dataTables_length select {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 5px 8px;
        outline: none;
    }

    .wt-page .dataTables_wrapper .dataTables_paginate .paginate_button {
        border-radius: 8px !important;
        border: 1px solid #e2e8f0 !important;
        background: #ffffff !important;
        color: #334155 !important;
        margin: 0 2px;
    }

    .wt-page .dataTables_wrapper .dataTables_paginate .paginate_button.current {
        background: #1d4ed8 !important;
        color: #ffffff !important;
        border-color: #1d4ed8 !important;
    }

    .wt-good {
        color: #15803d;
        font-weight: 950;
    }

    .wt-mid {
        color: #ca8a04;
        font-weight: 950;
    }

    .wt-bad {
        color: #dc2626;
        font-weight: 950;
    }

    .wt-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 9px;
        font-size: 12px;
        font-weight: 900;
    }

    .wt-badge-good {
        background: #dcfce7;
        color: #166534;
    }

    .wt-badge-mid {
        background: #fef9c3;
        color: #854d0e;
    }

    .wt-badge-bad {
        background: #fee2e2;
        color: #991b1b;
    }

    @media (max-width: 1400px) {
        .wt-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .wt-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .wt-chart-grid-main,
        .wt-chart-grid-sub,
        .wt-info-grid {
            grid-template-columns: 1fr;
        }

        .wt-header {
            flex-direction: column;
        }

        .wt-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .wt-page {
            padding: 14px;
        }

        .wt-title {
            font-size: 23px;
        }

        .wt-filter-grid {
            grid-template-columns: 1fr;
        }

        .wt-kpi-grid {
            grid-template-columns: 1fr 1fr;
        }

        .wt-kpi {
            padding: 14px;
            min-height: 105px;
        }

        .wt-kpi-value {
            font-size: 23px;
        }
    }
</style>

<div class="wt-page mis-page">

    <div class="wt-header">
        <div>
            <h1 class="wt-title">Dashboard ระยะเวลารอคอย</h1>
            <div class="wt-subtitle">
                รายงานภาพรวมรายวัน / รายเดือน / รายปี เฉพาะ OPD ที่ผ่าน ซักประวัติ → ตรวจ → บันทึกจ่ายยา
            </div>
        </div>

        <div class="wt-chip-wrap">
            <span class="wt-chip">ช่วงเวลา 08:30 - 16:30</span>
            <span class="wt-chip">ไม่รวมวันเสาร์-อาทิตย์</span>
            <span class="wt-chip">ไม่รวมวันหยุดราชการ</span>
            <span class="wt-chip">เฉพาะผู้ป่วยนอก</span>
        </div>
    </div>

    <div class="wt-card">
        <div class="wt-card-body">
            <form id="filterForm" data-ajax-form="true">
                <div class="wt-filter-grid">
                    <div class="wt-form-group">
                        <label for="start_date">วันที่เริ่มต้น</label>
                        <input
                            type="date"
                            id="start_date"
                            class="wt-input thai-datepicker"
                            value="{{ $startDate }}"
                            autocomplete="off"
                        >
                    </div>

                    <div class="wt-form-group">
                        <label for="end_date">วันที่สิ้นสุด</label>
                        <input
                            type="date"
                            id="end_date"
                            class="wt-input thai-datepicker"
                            value="{{ $endDate }}"
                            autocomplete="off"
                        >
                    </div>

                    <div class="wt-form-group">
                        <label for="visit_group">กลุ่มผู้ป่วย</label>
                        <select id="visit_group" name="visit_group" class="wt-input">
                            <option value="all" @selected($visitGroup === 'all')>ผู้ป่วยทั้งหมด</option>
                            <option value="walk_in" @selected($visitGroup === 'walk_in')>ผู้ป่วยไม่มีนัด</option>
                            <option value="appointed" @selected($visitGroup === 'appointed')>ผู้ป่วยมีนัด</option>
                        </select>
                    </div>

                    <div>
                        <button type="submit" class="wt-btn wt-btn-primary">โหลดข้อมูล</button>
                    </div>

                    <div>
                        <button type="button" id="todayBtn" class="wt-btn wt-btn-secondary">วันนี้</button>
                    </div>

                    <div>
                        <button type="button" id="fiscalYearBtn" class="wt-btn wt-btn-secondary">ปีงบนี้</button>
                    </div>
                </div>
                <label class="wt-lab-toggle">
                    <input type="checkbox" id="exclude_lab" name="exclude_lab" value="1" @checked($excludeLab)>
                    เฉพาะ Visit ที่ไม่มีรายการสั่งแล็บ
                </label>
            </form>

            <div class="wt-updated">
                ผู้ป่วยมีนัด คือผู้ที่มีรายการนัดใน HOSxP ตรงกับวันที่มารับบริการ
                รายงานตัด Visit ที่มีนัดคลินิก 047 เรื้อรัง รพ.สต. ตรงกับวันรับบริการ
                เวลารอรวมนับจากเวลาเปิดบัตรถึงเวลาบันทึกจ่ายยา
            </div>
            <div class="wt-updated">
                อัปเดตล่าสุด: <span id="updatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="loadingBox" class="wt-loading" role="status">กำลังโหลดข้อมูล...</div>
    <div id="errorBox" class="wt-error" role="alert"></div>
    <div id="emptyBox" class="wt-card wt-card-body" role="status" hidden></div>

    <div id="queueResults" hidden>
    <div class="wt-kpi-grid">
        <div class="wt-kpi">
            <div class="wt-kpi-label">จำนวน Visit</div>
            <div id="visitCount" class="wt-kpi-value">0</div>
            <div class="wt-kpi-unit">visit ที่เข้าเกณฑ์</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">จำนวนคน</div>
            <div id="patientCount" class="wt-kpi-value">0</div>
            <div class="wt-kpi-unit">HN ไม่ซ้ำ</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">รอรวมเฉลี่ย</div>
            <div id="avgTotalWait" class="wt-kpi-value">0</div>
            <div id="avgTotalWaitText" class="wt-kpi-unit">0 ชม. 0 นาที</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">ค่ากลาง Median</div>
            <div id="medianTotalWait" class="wt-kpi-value">0</div>
            <div id="medianTotalWaitText" class="wt-kpi-unit">0 ชม. 0 นาที</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">P90</div>
            <div id="p90TotalWait" class="wt-kpi-value">0</div>
            <div id="p90TotalWaitText" class="wt-kpi-unit">0 ชม. 0 นาที</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">รอนานสุด</div>
            <div id="maxTotalWait" class="wt-kpi-value">0</div>
            <div id="maxTotalWaitText" class="wt-kpi-unit">0 ชม. 0 นาที</div>
        </div>
    </div>

    <div class="wt-kpi-grid">
        <div class="wt-kpi">
            <div class="wt-kpi-label">รอซักประวัติเฉลี่ย</div>
            <div id="avgScreen" class="wt-kpi-value">0</div>
            <div class="wt-kpi-unit">นาที</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">รอตรวจเฉลี่ย</div>
            <div id="avgDoctor" class="wt-kpi-value">0</div>
            <div class="wt-kpi-unit">นาที</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">รอรับยาเฉลี่ย</div>
            <div id="avgRx" class="wt-kpi-value">0</div>
            <div class="wt-kpi-unit">นาที</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">ภายใน 60 นาที</div>
            <div id="within60" class="wt-kpi-value">0%</div>
            <div id="within60Count" class="wt-kpi-unit">0 visit</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">ภายใน 120 นาที</div>
            <div id="within120" class="wt-kpi-value">0%</div>
            <div class="wt-kpi-unit">ตัวชี้วัดภาพรวม</div>
        </div>

        <div class="wt-kpi">
            <div class="wt-kpi-label">เกิน 120 นาที</div>
            <div id="over120" class="wt-kpi-value">0%</div>
            <div id="over120Count" class="wt-kpi-unit">0 visit</div>
        </div>
    </div>

    <div class="wt-chart-grid-main">
        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">แนวโน้มระยะเวลารอคอยเฉลี่ยรายวัน</div>
                <div class="wt-section-subtitle">แสดงค่าเฉลี่ยรวม, P90 และแยกตามจุดบริการ</div>
                <canvas id="dailyTrendChart" height="105"></canvas>
            </div>
        </div>

        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">สัดส่วนคุณภาพระยะเวลารอคอย</div>
                <div class="wt-section-subtitle">แบ่งกลุ่มตามเวลารอรวม</div>
                <canvas id="qualityChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="wt-chart-grid-sub">
        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">ค่าเฉลี่ยแยกตามจุดบริการ</div>
                <canvas id="pointChart" height="180"></canvas>
            </div>
        </div>

        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">จำนวน Visit รายวัน</div>
                <canvas id="volumeChart" height="180"></canvas>
            </div>
        </div>

        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">แนวโน้มรายเดือน</div>
                <canvas id="monthlyTrendChart" height="180"></canvas>
            </div>
        </div>
    </div>

    <div class="wt-info-grid">
        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">สรุปวันที่ดีที่สุด / แย่ที่สุด</div>
                <table class="wt-table-simple">
                    <tbody>
                    <tr>
                        <th>วันที่รอเฉลี่ยน้อยสุด</th>
                        <td id="bestDay">-</td>
                    </tr>
                    <tr>
                        <th>วันที่รอเฉลี่ยมากสุด</th>
                        <td id="worstDay">-</td>
                    </tr>
                    <tr>
                        <th>เปิด Visit แรก</th>
                        <td id="firstVisitTime">-</td>
                    </tr>
                    <tr>
                        <th>จ่ายยาสุดท้าย</th>
                        <td id="lastRxTime">-</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="wt-card">
            <div class="wt-card-body">
                <div class="wt-section-title">แนวโน้มรายปี</div>
                <canvas id="yearlyTrendChart" height="130"></canvas>
            </div>
        </div>
    </div>

    <div class="wt-card">
        <div class="wt-card-body">
            <div class="wt-table-heading">
                <div class="wt-section-title">ตารางสรุป</div>
                <a id="queueExport" class="wt-btn wt-export" download>
                    <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                    ดาวน์โหลด Excel
                </a>
            </div>

            <div class="wt-tabs">
                <button type="button" class="wt-tab-btn active" data-tab="dailyPane">รายวัน</button>
                <button type="button" class="wt-tab-btn" data-tab="monthlyPane">รายเดือน</button>
                <button type="button" class="wt-tab-btn" data-tab="yearlyPane">รายปี</button>
            </div>

            <div id="dailyPane" class="wt-tab-pane active">
                <div class="wt-section-subtitle">นับแพทย์จาก Visit ที่เข้าเกณฑ์ของกลุ่มที่เลือก คนละหนึ่งครั้งต่อวัน</div>
                <div class="wt-table-wrap">
                    <table id="dailyTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>sort</th>
                            <th>วันที่</th>
                            <th>Visit</th>
                            <th>คน</th>
                            <th>แพทย์ (คน)</th>
                            <th>รอซักประวัติ</th>
                            <th>รอตรวจ</th>
                            <th>รอรับยา</th>
                            <th>รอรวมเฉลี่ย</th>
                            <th>Median</th>
                            <th>P90</th>
                            <th>P95</th>
                            <th>นานสุด</th>
                            <th>ใน 60 นาที</th>
                            <th>ใน 120 นาที</th>
                            <th>เกิน 120 นาที</th>
                            <th>เปิด Visit แรก</th>
                            <th>จ่ายยาสุดท้าย</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div id="monthlyPane" class="wt-tab-pane">
                <div class="wt-table-wrap">
                    <table id="monthlyTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>sort</th>
                            <th>เดือน</th>
                            <th>Visit</th>
                            <th>คน</th>
                            <th>รอซักประวัติ</th>
                            <th>รอตรวจ</th>
                            <th>รอรับยา</th>
                            <th>รอรวมเฉลี่ย</th>
                            <th>Median</th>
                            <th>P90</th>
                            <th>P95</th>
                            <th>นานสุด</th>
                            <th>ใน 60 นาที</th>
                            <th>ใน 120 นาที</th>
                            <th>เกิน 120 นาที</th>
                            <th>เริ่มแรก</th>
                            <th>สุดท้าย</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div id="yearlyPane" class="wt-tab-pane">
                <div class="wt-table-wrap">
                    <table id="yearlyTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>sort</th>
                            <th>ปี</th>
                            <th>Visit</th>
                            <th>คน</th>
                            <th>รอซักประวัติ</th>
                            <th>รอตรวจ</th>
                            <th>รอรับยา</th>
                            <th>รอรวมเฉลี่ย</th>
                            <th>Median</th>
                            <th>P90</th>
                            <th>P95</th>
                            <th>นานสุด</th>
                            <th>ใน 60 นาที</th>
                            <th>ใน 120 นาที</th>
                            <th>เกิน 120 นาที</th>
                            <th>เริ่มแรก</th>
                            <th>สุดท้าย</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div class="wt-updated">
                หน่วยเวลาเป็นนาที | P90 หมายถึง 90% ของ visit ใช้เวลาน้อยกว่าหรือเท่าค่านี้
            </div>
        </div>
    </div>
    </div>

</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>

<script>
    const dataUrl = "{{ route('queue.data') }}";
    const exportUrl = "{{ route('queue.export') }}";
    let currentRequest = null;

    let dailyTable = null;
    let monthlyTable = null;
    let yearlyTable = null;

    let dailyTrendChart = null;
    let qualityChart = null;
    let pointChart = null;
    let volumeChart = null;
    let monthlyTrendChart = null;
    let yearlyTrendChart = null;

    document.addEventListener('DOMContentLoaded', function () {
        initTabs();

        /*
         * สำคัญมาก:
         * หลัง Browser Refresh ให้เอาวันที่จาก URL มาใส่ input ก่อนเสมอ
         *
         * แก้กรณี Controller / View สร้างค่าเริ่มต้นกลับมา แล้ว JavaScript
         * เขียนค่า default ทับ URL ที่ผู้ใช้เพิ่งเลือกไว้
         */
        hydrateQueueDatesFromUrl();

        /*
         * Thai Date Picker กลางจะแปลงเฉพาะหน้าตาให้เป็น พ.ศ.
         * แต่ input จริง (#start_date / #end_date) ยังเก็บค่า ISO:
         * YYYY-MM-DD เช่น 2026-06-30
         */
        syncQueueUrlFromInputs();
        loadDashboard();

        document.getElementById('filterForm').addEventListener('submit', function (e) {
            e.preventDefault();
            loadDashboard();
        });
        document.getElementById('visit_group').addEventListener('change', loadDashboard);
        document.getElementById('exclude_lab').addEventListener('change', loadDashboard);

        /*
         * เมื่อเลือกวันที่ ให้สะท้อนวันที่จริงแบบ ค.ศ. ลง URL หน้า /queue
         * โดยไม่รีโหลดหน้า และยังไม่ Query จนกว่าจะกด "โหลดข้อมูล"
         */
        document.getElementById('start_date').addEventListener('change', function () {
            syncQueueUrlFromInputs();
        });

        document.getElementById('end_date').addEventListener('change', function () {
            syncQueueUrlFromInputs();
        });

        document.getElementById('todayBtn').addEventListener('click', function () {
            const today = localDateString(new Date());

            setQueueSearchDate('start_date', today);
            setQueueSearchDate('end_date', today);

            loadDashboard();
        });

        document.getElementById('fiscalYearBtn').addEventListener('click', function () {
            const now = new Date();
            const fiscalStartYear = now.getMonth() + 1 >= 10
                ? now.getFullYear()
                : now.getFullYear() - 1;

            setQueueSearchDate(
                'start_date',
                `${fiscalStartYear}-10-01`
            );

            setQueueSearchDate(
                'end_date',
                localDateString(now)
            );

            loadDashboard();
        });
    });

    function initTabs() {
        document.querySelectorAll('.wt-tab-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                const tabId = this.dataset.tab;

                document.querySelectorAll('.wt-tab-btn').forEach(btn => btn.classList.remove('active'));
                document.querySelectorAll('.wt-tab-pane').forEach(pane => pane.classList.remove('active'));

                this.classList.add('active');
                document.getElementById(tabId).classList.add('active');

                setTimeout(function () {
                    if (dailyTable) dailyTable.columns.adjust().responsive.recalc();
                    if (monthlyTable) monthlyTable.columns.adjust().responsive.recalc();
                    if (yearlyTable) yearlyTable.columns.adjust().responsive.recalc();
                }, 150);
            });
        });
    }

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

    /*
     * อ่าน Query String จาก Address Bar แล้วคืนค่า ISO ที่ตรวจสอบแล้ว
     * รองรับ:
     * - ?start_date=2026-05-01&end_date=2026-06-30
     * - ?start_date=01/05/2569&end_date=30/06/2569
     */
    function getQueueDateFromUrl(parameterName) {
        const pageUrl = new URL(window.location.href);
        const rawValue = String(
            pageUrl.searchParams.get(parameterName) || ''
        ).trim();

        if (!rawValue) {
            return null;
        }

        if (/^\d{4}-\d{2}-\d{2}$/.test(rawValue)) {
            const [year, month, day] = rawValue.split('-').map(Number);
            const date = new Date(year, month - 1, day);

            return (
                date.getFullYear() === year &&
                date.getMonth() === month - 1 &&
                date.getDate() === day
            )
                ? rawValue
                : null;
        }

        const thaiMatch = rawValue.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);

        if (!thaiMatch) {
            return null;
        }

        const day = Number(thaiMatch[1]);
        const month = Number(thaiMatch[2]);
        let year = Number(thaiMatch[3]);

        if (year >= 2400) {
            year -= 543;
        }

        const date = new Date(year, month - 1, day);

        if (
            date.getFullYear() !== year ||
            date.getMonth() !== month - 1 ||
            date.getDate() !== day
        ) {
            return null;
        }

        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    }

    /*
     * คืนค่าวันที่ที่เลือกไว้จาก URL หลัง Reload หน้าเว็บ
     *
     * จุดนี้ทำงานก่อน loadDashboard() จึงทำให้ API ใช้วันเดิม
     * และ Date Picker แสดงวันเดิม แม้ View ฝั่ง PHP ส่งค่า default มา
     */
    function hydrateQueueDatesFromUrl() {
        const urlStartDate = getQueueDateFromUrl('start_date');
        const urlEndDate = getQueueDateFromUrl('end_date');

        if (urlStartDate) {
            setQueueSearchDate('start_date', urlStartDate);
        }

        if (urlEndDate) {
            setQueueSearchDate('end_date', urlEndDate);
        }
    }

    /*
     * อ่านวันที่สำหรับ Query โดยอ่านค่า ISO จาก native input ตัวจริง
     * แม้ผู้ใช้จะมองเห็นวันที่ไทย เช่น 30/06/2569
     *
     * ผลลัพธ์ต้องเป็น YYYY-MM-DD เช่น 2026-06-30
     */
    function getQueueSearchDate(inputId) {
        const input = document.getElementById(inputId);

        if (!input) {
            return null;
        }

        let rawValue = '';

        /*
         * ใช้ API ของ Thai Date Picker กลางก่อน
         * เพื่อยืนยันว่าอ่าน native input จริง ไม่ใช่ช่องแสดงผล พ.ศ.
         */
        if (
            window.ThaiDatePicker &&
            typeof window.ThaiDatePicker.getDate === 'function'
        ) {
            rawValue = window.ThaiDatePicker.getDate(input) || '';
        }

        if (!rawValue) {
            rawValue = input.value || '';
        }

        rawValue = String(rawValue).trim();

        if (/^\d{4}-\d{2}-\d{2}$/.test(rawValue)) {
            return rawValue;
        }

        /*
         * เผื่อมีหน้าใดส่งค่าที่มองเห็นแบบ 30/06/2569 มา
         * ให้แปลงเป็น ISO เพื่อป้องกัน Controller fallback เป็นวันปัจจุบัน
         */
        const thaiMatch = rawValue.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);

        if (!thaiMatch) {
            return null;
        }

        const day = Number(thaiMatch[1]);
        const month = Number(thaiMatch[2]);
        let year = Number(thaiMatch[3]);

        if (year >= 2400) {
            year -= 543;
        }

        const date = new Date(year, month - 1, day);

        if (
            date.getFullYear() !== year ||
            date.getMonth() !== month - 1 ||
            date.getDate() !== day
        ) {
            return null;
        }

        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    }

    /*
     * ตั้งวันที่จาก JavaScript ให้ Thai Date Picker และ native input ซิงก์กัน
     */
    function setQueueSearchDate(inputId, isoDate) {
        const input = document.getElementById(inputId);

        if (!input) {
            return;
        }

        if (
            window.ThaiDatePicker &&
            typeof window.ThaiDatePicker.setDate === 'function'
        ) {
            window.ThaiDatePicker.setDate(input, isoDate, true);
            return;
        }

        input.value = isoDate;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /*
     * ทำให้ Address Bar ของหน้า Dashboard มีวันค้นหาจริง
     * เช่น /queue?start_date=2026-05-01&end_date=2026-06-30
     *
     * ไม่รีโหลดหน้า และไม่เปลี่ยน endpoint API (/queue/data)
     */
    function queueQuery(startDate, endDate, group, excludeLab) {
        const params = new URLSearchParams({start_date: startDate, end_date: endDate, visit_group: group});
        if (excludeLab) params.set('exclude_lab', '1');
        return params;
    }

    function syncQueueUrl(startDate, endDate) {
        if (!startDate || !endDate) {
            return;
        }

        const pageUrl = new URL(window.location.href);

        const params = queueQuery(startDate, endDate, document.getElementById('visit_group').value,
            document.getElementById('exclude_lab').checked);
        if (!params.has('exclude_lab')) pageUrl.searchParams.delete('exclude_lab');
        params.forEach((value, key) => pageUrl.searchParams.set(key, value));

        window.history.replaceState(
            {},
            '',
            `${pageUrl.pathname}?${pageUrl.searchParams.toString()}`
        );
    }

    function syncQueueUrlFromInputs() {
        const startDate = getQueueSearchDate('start_date');
        const endDate = getQueueSearchDate('end_date');

        if (startDate && endDate) {
            syncQueueUrl(startDate, endDate);
        }
    }

    async function loadDashboard() {
        if (currentRequest) currentRequest.abort();
        const request = new AbortController();
        currentRequest = request;
        const group = document.getElementById('visit_group');
        const excludeLab = document.getElementById('exclude_lab').checked;
        const results = document.getElementById('queueResults');
        const empty = document.getElementById('emptyBox');
        results.hidden = true;
        empty.hidden = true;
        setText('updatedAt', '—');
        showLoading(true);
        showError(null);

        const startDate = getQueueSearchDate('start_date');
        const endDate = getQueueSearchDate('end_date');

        if (!startDate || !endDate) {
            showLoading(false);
            showError('กรุณาเลือกวันที่เริ่มต้นและวันที่สิ้นสุดให้ถูกต้อง');
            return;
        }

        /*
         * หากเลือกวันกลับด้าน ให้สลับวันใน input และ URL ให้ตรงกัน
         */
        let queryStartDate = startDate;
        let queryEndDate = endDate;

        if (queryStartDate > queryEndDate) {
            [queryStartDate, queryEndDate] = [queryEndDate, queryStartDate];

            setQueueSearchDate('start_date', queryStartDate);
            setQueueSearchDate('end_date', queryEndDate);
        }

        syncQueueUrl(queryStartDate, queryEndDate);

        const url = `${dataUrl}?${queueQuery(queryStartDate, queryEndDate, group.value, excludeLab)}`;

        try {
            const response = await fetch(url, {
                method: 'GET',
                signal: request.signal,
                headers: {
                    'Accept': 'application/json'
                },
                cache: 'no-store'
            });

            const json = await response.json();
            if (request !== currentRequest) return;

            if (!response.ok || !json.ok) {
                throw new Error(
                    json.message ||
                    'โหลดข้อมูลไม่สำเร็จ'
                );
            }

            if (Number(json.summary.visit_count) === 0) {
                setText('updatedAt', json.filters.updated_at);
                empty.textContent = excludeLab
                    ? 'ไม่พบ Visit ที่ไม่มีรายการสั่งแล็บและเข้าเกณฑ์ในช่วงวันที่เลือก'
                    : 'ไม่พบ' + group.selectedOptions[0].textContent + 'ที่ผ่านจุดบริการครบตามเกณฑ์ในช่วงวันที่เลือก';
                empty.hidden = false;
                return;
            }

            results.hidden = false;
            renderSummary(json.summary, json.daily, json.filters);
            renderCharts(json.summary, json.daily, json.monthly, json.yearly);
            renderTables(json.daily, json.monthly, json.yearly);
            const {start_date, end_date, visit_group, exclude_lab} = json.filters;
            const exportParams = queueQuery(start_date, end_date, visit_group, exclude_lab);
            document.getElementById('queueExport').href = `${exportUrl}?${exportParams}`;
        } catch (error) {
            if (request !== currentRequest || request.signal.aborted) return;
            results.hidden = true;
            console.error('Waiting-time dashboard error:', error);
            showError(error.message || 'เกิดข้อผิดพลาดในการโหลดข้อมูล');
        } finally {
            if (request === currentRequest) showLoading(false);
        }
    }

    function renderSummary(summary, dailyRows, filters) {
        setText('updatedAt', filters.updated_at || '-');

        setText('visitCount', numberFormat(summary.visit_count));
        setText('patientCount', numberFormat(summary.patient_count));

        setText('avgTotalWait', numberFormat(summary.avg_total_wait_min));
        setText('avgTotalWaitText', summary.avg_total_wait_text || '-');

        setText('medianTotalWait', numberFormat(summary.median_total_wait_min));
        setText('medianTotalWaitText', summary.median_total_wait_text || '-');

        setText('p90TotalWait', numberFormat(summary.p90_total_wait_min));
        setText('p90TotalWaitText', summary.p90_total_wait_text || '-');

        setText('maxTotalWait', numberFormat(summary.max_total_wait_min));
        setText('maxTotalWaitText', summary.max_total_wait_text || '-');

        setText('avgScreen', numberFormat(summary.avg_wait_visit_to_screen_min));
        setText('avgDoctor', numberFormat(summary.avg_wait_screen_to_doctor_min));
        setText('avgRx', numberFormat(summary.avg_wait_doctor_to_rx_min));

        setText('within60', percentFormat(summary.within_60_percent));
        setText('within60Count', `${numberFormat(summary.wait_0_60_count)} visit`);

        setText('within120', percentFormat(summary.within_120_percent));

        setText('over120', percentFormat(summary.over_120_percent));
        setText('over120Count', `${numberFormat(summary.wait_over_120_count)} visit`);

        setText('firstVisitTime', summary.first_visit_time || '-');
        setText('lastRxTime', summary.last_rx_time || '-');

        renderBestWorstDay(dailyRows);
    }

    function renderBestWorstDay(rows) {
        if (!rows || rows.length === 0) {
            setText('bestDay', '-');
            setText('worstDay', '-');
            return;
        }

        const sorted = [...rows].sort(function (a, b) {
            return toFloat(a.avg_total_wait_min) - toFloat(b.avg_total_wait_min);
        });

        const best = sorted[0];
        const worst = sorted[sorted.length - 1];

        setText('bestDay', `${best.period_text} เฉลี่ย ${numberFormat(best.avg_total_wait_min)} นาที (${best.avg_total_wait_text})`);
        setText('worstDay', `${worst.period_text} เฉลี่ย ${numberFormat(worst.avg_total_wait_min)} นาที (${worst.avg_total_wait_text})`);
    }

    function renderCharts(summary, daily, monthly, yearly) {
        renderDailyTrendChart(daily);
        renderQualityChart(summary);
        renderPointChart(summary);
        renderVolumeChart(daily);
        renderMonthlyTrendChart(monthly);
        renderYearlyTrendChart(yearly);
    }

    function renderDailyTrendChart(rows) {
        const ctx = document.getElementById('dailyTrendChart');

        if (dailyTrendChart) {
            dailyTrendChart.destroy();
        }

        dailyTrendChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: rows.map(row => row.period_text),
                datasets: [
                    {
                        label: 'รอรวมเฉลี่ย',
                        data: rows.map(row => toFloat(row.avg_total_wait_min)),
                        tension: 0.35,
                        borderWidth: 4
                    },
                    {
                        label: 'P90',
                        data: rows.map(row => toFloat(row.p90_total_wait_min)),
                        tension: 0.35
                    },
                    {
                        label: 'รอซักประวัติ',
                        data: rows.map(row => toFloat(row.avg_wait_visit_to_screen_min)),
                        tension: 0.35
                    },
                    {
                        label: 'รอตรวจ',
                        data: rows.map(row => toFloat(row.avg_wait_screen_to_doctor_min)),
                        tension: 0.35
                    },
                    {
                        label: 'รอรับยา',
                        data: rows.map(row => toFloat(row.avg_wait_doctor_to_rx_min)),
                        tension: 0.35
                    }
                ]
            },
            options: chartLineOptions('นาที')
        });
    }

    function renderQualityChart(summary) {
        const ctx = document.getElementById('qualityChart');

        if (qualityChart) {
            qualityChart.destroy();
        }

        qualityChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['0-60 นาที', '61-90 นาที', '91-120 นาที', 'เกิน 120 นาที'],
                datasets: [
                    {
                        data: [
                            toFloat(summary.wait_0_60_count),
                            toFloat(summary.wait_61_90_count),
                            toFloat(summary.wait_91_120_count),
                            toFloat(summary.wait_over_120_count)
                        ]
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
                                return `${context.label}: ${numberFormat(context.raw)} visit`;
                            }
                        }
                    }
                }
            }
        });
    }

    function renderPointChart(summary) {
        const ctx = document.getElementById('pointChart');

        if (pointChart) {
            pointChart.destroy();
        }

        pointChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['รอซักประวัติ', 'รอตรวจ', 'รอรับยา'],
                datasets: [
                    {
                        label: 'นาทีเฉลี่ย',
                        data: [
                            toFloat(summary.avg_wait_visit_to_screen_min),
                            toFloat(summary.avg_wait_screen_to_doctor_min),
                            toFloat(summary.avg_wait_doctor_to_rx_min)
                        ]
                    }
                ]
            },
            options: chartBarOptions('นาที')
        });
    }

    function renderVolumeChart(rows) {
        const ctx = document.getElementById('volumeChart');

        if (volumeChart) {
            volumeChart.destroy();
        }

        volumeChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.period_text),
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

    function renderMonthlyTrendChart(rows) {
        const ctx = document.getElementById('monthlyTrendChart');

        if (monthlyTrendChart) {
            monthlyTrendChart.destroy();
        }

        monthlyTrendChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: rows.map(row => row.period_text),
                datasets: [
                    {
                        label: 'รอรวมเฉลี่ย',
                        data: rows.map(row => toFloat(row.avg_total_wait_min)),
                        tension: 0.35,
                        borderWidth: 4
                    },
                    {
                        label: 'P90',
                        data: rows.map(row => toFloat(row.p90_total_wait_min)),
                        tension: 0.35
                    }
                ]
            },
            options: chartLineOptions('นาที')
        });
    }

    function renderYearlyTrendChart(rows) {
        const ctx = document.getElementById('yearlyTrendChart');

        if (yearlyTrendChart) {
            yearlyTrendChart.destroy();
        }

        yearlyTrendChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.period_text),
                datasets: [
                    {
                        label: 'รอรวมเฉลี่ย',
                        data: rows.map(row => toFloat(row.avg_total_wait_min))
                    },
                    {
                        label: 'P90',
                        data: rows.map(row => toFloat(row.p90_total_wait_min))
                    }
                ]
            },
            options: chartBarOptions('นาที')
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

    function renderTables(daily, monthly, yearly) {
        dailyTable = renderGroupTable('#dailyTable', dailyTable, daily);
        monthlyTable = renderGroupTable('#monthlyTable', monthlyTable, monthly);
        yearlyTable = renderGroupTable('#yearlyTable', yearlyTable, yearly);
    }

    function renderGroupTable(selector, tableInstance, rows) {
        if (tableInstance) {
            tableInstance.clear().rows.add(rows).draw();
            return tableInstance;
        }

        const dailyColumns = selector === '#dailyTable' ? [
            { data: 'doctor_count', defaultContent: '—', className: 'dt-body-right', render: numberRender }
        ] : [];

        return $(selector).DataTable({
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
                    data: 'visit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                ...dailyColumns,
                {
                    data: 'avg_wait_visit_to_screen_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'avg_wait_screen_to_doctor_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'avg_wait_doctor_to_rx_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'avg_total_wait_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'median_total_wait_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'p90_total_wait_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'p95_total_wait_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'max_total_wait_min',
                    className: 'dt-body-right',
                    render: waitRender
                },
                {
                    data: 'within_60_percent',
                    className: 'dt-body-right',
                    render: percentRender
                },
                {
                    data: 'within_120_percent',
                    className: 'dt-body-right',
                    render: percentRender
                },
                {
                    data: 'over_120_percent',
                    className: 'dt-body-right',
                    render: percentRenderDanger
                },
                {
                    data: 'first_visit_time'
                },
                {
                    data: 'last_rx_time'
                }
            ]
        });
    }

    function waitRender(data) {
        const value = toFloat(data);
        let cls = 'wt-good';

        if (value >= 120) {
            cls = 'wt-bad';
        } else if (value >= 60) {
            cls = 'wt-mid';
        }

        return `<span class="${cls}">${numberFormat(value)}</span>`;
    }

    function percentRender(data) {
        const value = toFloat(data);
        let cls = 'wt-badge-bad';

        if (value >= 80) {
            cls = 'wt-badge-good';
        } else if (value >= 60) {
            cls = 'wt-badge-mid';
        }

        return `<span class="wt-badge ${cls}">${percentFormat(value)}</span>`;
    }

    function percentRenderDanger(data) {
        const value = toFloat(data);
        let cls = 'wt-badge-good';

        if (value >= 20) {
            cls = 'wt-badge-bad';
        } else if (value >= 10) {
            cls = 'wt-badge-mid';
        }

        return `<span class="wt-badge ${cls}">${percentFormat(value)}</span>`;
    }

    function numberRender(data) {
        return numberFormat(data);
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

    function percentFormat(value) {
        return numberFormat(value) + '%';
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
