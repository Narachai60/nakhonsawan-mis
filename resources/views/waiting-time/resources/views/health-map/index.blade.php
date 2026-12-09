@extends('layouts.app')

@section('content')

<link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
    crossorigin=""
>

<link
    rel="stylesheet"
    href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"
>

<link
    rel="stylesheet"
    href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css"
>

<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css"
>

<style>
    .health-map-page,
    .health-map-page * {
        box-sizing: border-box;
    }

    .health-map-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .health-map-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        margin-bottom: 18px;
    }

    .health-map-title {
        margin: 0 0 6px;
        color: #0f2a5f;
        font-size: 30px;
        font-weight: 950;
    }

    .health-map-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.65;
    }

    .health-map-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .health-map-chip {
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 850;
        white-space: nowrap;
    }

    .health-map-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .health-map-card-body {
        padding: 20px;
    }

    .health-map-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .health-map-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .health-map-input {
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

    .health-map-filter-grid--primary {
        grid-template-columns: repeat(12, minmax(0, 1fr));
    }

    .health-map-filter-col-date {
        grid-column: span 2;
    }

    .health-map-filter-col-select {
        grid-column: span 2;
    }

    .health-map-filter-col-disease {
        grid-column: span 3;
    }

    .health-map-filter-col-action {
        grid-column: span 1;
    }

    .health-map-advanced-filter {
        margin-top: 14px;
        border: 1px solid #dbe4f0;
        border-radius: 14px;
        background: #f8fafc;
    }

    .health-map-advanced-filter summary {
        padding: 12px 14px;
        cursor: pointer;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
        user-select: none;
    }

    .health-map-advanced-filter[open] summary {
        border-bottom: 1px solid #dbe4f0;
    }

    .health-map-advanced-content {
        padding: 14px;
    }

    .health-map-advanced-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
    }

    .health-map-quick-diseases {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        margin-top: 14px;
    }

    .health-map-quick-label {
        margin-right: 2px;
        color: #64748b;
        font-size: 12px;
        font-weight: 850;
    }

    .health-map-quick-btn {
        min-height: 32px;
        padding: 6px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 999px;
        background: #ffffff;
        color: #334155;
        cursor: pointer;
        font-size: 12px;
        font-weight: 850;
        transition: all 0.15s ease;
    }

    .health-map-quick-btn:hover,
    .health-map-quick-btn.is-active {
        border-color: #2563eb;
        background: #eff6ff;
        color: #1d4ed8;
    }

    .health-map-select2 + .select2-container {
        width: 100% !important;
    }

    .health-map-select2 + .select2-container .select2-selection--single {
        height: 42px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #ffffff;
    }

    .health-map-select2 + .select2-container .select2-selection__rendered {
        padding-left: 12px;
        color: #0f172a;
        font-size: 14px;
        line-height: 40px;
    }

    .health-map-select2 + .select2-container .select2-selection__arrow {
        right: 9px;
        height: 40px;
    }

    .select2-container--open .select2-selection--single {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .select2-dropdown {
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        overflow: hidden;
    }

    .select2-search--dropdown {
        padding: 10px;
    }

    .select2-search--dropdown .select2-search__field {
        min-height: 36px;
        padding: 0 10px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        outline: none;
    }

    .select2-results__option {
        padding: 9px 12px;
        font-size: 13px;
    }

    .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background: #1d4ed8;
    }

    .health-map-inline-note {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.5;
    }

    .health-map-btn {
        width: 100%;
        height: 42px;
        border: 1px solid transparent;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .health-map-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .health-map-btn-secondary {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .health-map-help {
        margin-top: 12px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.55;
    }

    .health-map-updated {
        margin-top: 8px;
        color: #64748b;
        font-size: 13px;
    }

    .health-map-loading,
    .health-map-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        font-weight: 850;
    }

    .health-map-loading {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .health-map-error {
        background: #fef2f2;
        color: #b91c1c;
        white-space: pre-wrap;
    }

    .health-map-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .health-map-kpi {
        position: relative;
        min-height: 118px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .health-map-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 50%;
        background: #eff6ff;
        content: "";
    }

    .health-map-kpi-label,
    .health-map-kpi-value,
    .health-map-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .health-map-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .health-map-kpi-value {
        color: #0f172a;
        font-size: 29px;
        font-weight: 950;
        line-height: 1;
    }

    .health-map-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .health-map-grid-main {
        display: grid;
        grid-template-columns: 1.45fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .health-map-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .health-map-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .health-map-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .health-map-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    #healthMap {
        width: 100%;
        min-height: 540px;
        overflow: hidden;
        border: 1px solid #dbeafe;
        border-radius: 16px;
        background: #eef4ff;
    }

    .health-map-legend {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
        color: #475569;
        font-size: 12px;
    }

    .health-map-legend-item {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .health-map-legend-color {
        width: 14px;
        height: 14px;
        border: 1px solid rgba(15, 23, 42, 0.18);
        border-radius: 4px;
    }

    .health-map-status {
        margin-top: 10px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.5;
    }

    .health-map-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .health-map-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .health-map-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .health-map-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .health-map-page .dataTables_wrapper .dataTables_filter input,
    .health-map-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    .health-map-code-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 8px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 850;
    }

    .health-map-popup-title {
        margin-bottom: 8px;
        color: #0f172a;
        font-size: 14px;
        font-weight: 950;
    }

    .health-map-popup-row {
        margin: 4px 0;
        color: #334155;
        font-size: 12px;
    }

    @media (max-width: 1400px) {
        .health-map-filter-grid--primary {
            grid-template-columns: repeat(6, minmax(0, 1fr));
        }

        .health-map-filter-col-date,
        .health-map-filter-col-select,
        .health-map-filter-col-disease,
        .health-map-filter-col-action {
            grid-column: span 2;
        }

        .health-map-filter-col-disease {
            grid-column: span 4;
        }

        .health-map-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .health-map-header,
        .health-map-filter-grid,
        .health-map-advanced-grid,
        .health-map-grid-main,
        .health-map-grid-2,
        .health-map-grid-3 {
            grid-template-columns: 1fr;
        }

        .health-map-filter-col-date,
        .health-map-filter-col-select,
        .health-map-filter-col-disease,
        .health-map-filter-col-action {
            grid-column: auto;
        }

        .health-map-header {
            display: flex;
            flex-direction: column;
        }

        .health-map-chip-wrap {
            justify-content: flex-start;
        }

        #healthMap {
            min-height: 420px;
        }
    }

    @media (max-width: 700px) {
        .health-map-page {
            padding: 14px;
        }

        .health-map-title {
            font-size: 24px;
        }

        .health-map-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .health-map-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="health-map-page mis-page">
    <div class="health-map-header">
        <div>
            <h1 class="health-map-title">ภาพรวมโรคตามพื้นที่</h1>

            <div class="health-map-subtitle">
                วิเคราะห์ผู้ป่วย OPD และ IPD แยกตามตำบลหรือหมู่บ้าน
                เพื่อสนับสนุนงานพยาบาลชุมชนและการวางแผนเชิงรุก
                โดยแสดงเฉพาะข้อมูลสถิติรวม — แผนที่ใช้ขอบเขตระดับตำบล
            </div>
        </div>

        <div class="health-map-chip-wrap">
            <span class="health-map-chip">เชิงสถิติ</span>
            <span class="health-map-chip">ICD-10</span>
            <span class="health-map-chip">OPD / IPD</span>
            <span class="health-map-chip">แผนที่ความหนาแน่น</span>
            <span class="health-map-chip">ตำบล / รายงานหมู่บ้าน</span>
        </div>
    </div>

    <div class="health-map-card">
        <div class="health-map-card-body">
            <form id="healthMapFilterForm">
                <div class="health-map-filter-grid health-map-filter-grid--primary">
                    <div class="health-map-form-group health-map-filter-col-date">
                        <label for="healthStartDate">วันที่เริ่มต้น</label>
                        <input
                            id="healthStartDate"
                            class="health-map-input"
                            type="date"
                            value="{{ $startDate }}"
                        >
                    </div>

                    <div class="health-map-form-group health-map-filter-col-date">
                        <label for="healthEndDate">วันที่สิ้นสุด</label>
                        <input
                            id="healthEndDate"
                            class="health-map-input"
                            type="date"
                            value="{{ $endDate }}"
                        >
                    </div>

                    <div class="health-map-form-group health-map-filter-col-select">
                        <label for="healthSourceType">ประเภทบริการ</label>
                        <select id="healthSourceType" class="health-map-input">
                            <option value="ALL">ทุกบริการ (OPD + IPD)</option>
                            <option value="OPD">เฉพาะผู้ป่วยนอก (OPD)</option>
                            <option value="IPD">เฉพาะผู้ป่วยใน (IPD)</option>
                        </select>
                    </div>

                    <div class="health-map-form-group health-map-filter-col-select">
                        <label for="healthAreaLevel">แสดงผลตามพื้นที่</label>
                        <select id="healthAreaLevel" class="health-map-input">
                            <option value="tambon">แผนที่ระดับตำบล</option>
                            <option value="village">รายงานระดับหมู่บ้าน (แผนที่สรุประดับตำบล)</option>
                        </select>
                    </div>

                    <div class="health-map-form-group health-map-filter-col-disease">
                        <label for="healthDiseaseFilter">โรคที่ต้องการดู</label>

                        <select
                            id="healthDiseaseFilter"
                            class="health-map-input health-map-select2"
                        >
                            <option value="all">ทุกโรค (ไม่กรอง)</option>

                            <optgroup label="โรคเรื้อรังที่ใช้บ่อย">
                                <option value="regex:^E1[0-4]">เบาหวานทุกชนิด (E10-E14)</option>
                                <option value="regex:^I1[0-5]">ความดันโลหิตสูง (I10-I15)</option>
                                <option value="regex:^N18">โรคไตเรื้อรัง (N18)</option>
                                <option value="regex:^J44">โรคปอดอุดกั้นเรื้อรัง COPD (J44)</option>
                                <option value="regex:^J45">โรคหอบหืด (J45)</option>
                                <option value="regex:^I2[0-5]">โรคหัวใจขาดเลือด (I20-I25)</option>
                                <option value="regex:^I6[0-9]">โรคหลอดเลือดสมอง (I60-I69)</option>
                                <option value="regex:^C">มะเร็ง (C00-C97)</option>
                            </optgroup>

                            <optgroup label="โรคติดเชื้อ/โรคตามฤดูกาล">
                                <option value="regex:^A90">ไข้เลือดออก (A90)</option>
                                <option value="regex:^U07">โควิด-19 (U07)</option>
                                <option value="regex:^J1[0-8]">ไข้หวัดใหญ่ (J10-J18)</option>
                                <option value="regex:^A09">อุจจาระร่วง/ลำไส้อักเสบ (A09)</option>
                            </optgroup>
                        </select>

                        <div class="health-map-inline-note">
                            เลือกจากรายการ หรือพิมพ์ชื่อโรค / ICD-10 เช่น <strong>E11</strong>, <strong>เบาหวาน</strong>, <strong>N18</strong>
                        </div>
                    </div>

                    <div class="health-map-filter-col-action">
                        <button
                            class="health-map-btn health-map-btn-primary"
                            type="submit"
                        >
                            แสดงรายงาน
                        </button>
                    </div>
                </div>

                <div class="health-map-quick-diseases">
                    <span class="health-map-quick-label">เลือกด่วน:</span>

                    <button
                        class="health-map-quick-btn"
                        type="button"
                        data-disease-value="all"
                    >
                        ทุกโรค
                    </button>

                    <button
                        class="health-map-quick-btn"
                        type="button"
                        data-disease-value="regex:^E1[0-4]"
                    >
                        เบาหวาน
                    </button>

                    <button
                        class="health-map-quick-btn"
                        type="button"
                        data-disease-value="regex:^I1[0-5]"
                    >
                        ความดัน
                    </button>

                    <button
                        class="health-map-quick-btn"
                        type="button"
                        data-disease-value="regex:^N18"
                    >
                        ไตเรื้อรัง
                    </button>

                    <button
                        class="health-map-quick-btn"
                        type="button"
                        data-disease-value="regex:^I6[0-9]"
                    >
                        หลอดเลือดสมอง
                    </button>

                    <button
                        class="health-map-quick-btn"
                        type="button"
                        data-disease-value="regex:^J45"
                    >
                        หอบหืด
                    </button>

                    <button
                        id="healthResetFilterBtn"
                        class="health-map-quick-btn"
                        type="button"
                    >
                        ล้างตัวกรองโรค
                    </button>
                </div>

                <details class="health-map-advanced-filter">
                    <summary>ตัวเลือกเพิ่มเติมสำหรับเจ้าหน้าที่</summary>

                    <div class="health-map-advanced-content">
                        <div class="health-map-advanced-grid">
                            <div class="health-map-form-group">
                                <label for="healthDiagtype">Diagnosis Type</label>
                                <input
                                    id="healthDiagtype"
                                    class="health-map-input"
                                    type="text"
                                    placeholder="ปล่อยว่าง = ทุกประเภท"
                                >
                            </div>

                            <div class="health-map-form-group">
                                <label for="healthChwpart">จังหวัด (รหัส)</label>
                                <input
                                    id="healthChwpart"
                                    class="health-map-input"
                                    type="text"
                                    value="{{ $chwpart }}"
                                    placeholder="เช่น 60"
                                >
                            </div>

                            <div class="health-map-form-group">
                                <label for="healthAmppart">อำเภอ (รหัส)</label>
                                <input
                                    id="healthAmppart"
                                    class="health-map-input"
                                    type="text"
                                    value="{{ $amppart }}"
                                    placeholder="เช่น 13"
                                >
                            </div>
                        </div>
                    </div>
                </details>
            </form>

            <div class="health-map-help">
                ตัวอย่างการค้นหา: เบาหวานใช้ <strong>ICD-10 Regex = ^E1[0-4]</strong>,
                ความดันใช้ <strong>^I1[0-5]</strong>, CKD ใช้ <strong>^N18</strong>
                และหอบหืดใช้ <strong>^J45</strong>
            </div>

            <div class="health-map-updated">
                อัปเดตล่าสุด: <span id="healthUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="healthLoadingBox" class="health-map-loading">
        กำลังประมวลผลข้อมูลโรคและพื้นที่...
    </div>

    <div id="healthErrorBox" class="health-map-error"></div>

    <div class="health-map-kpi-grid">
        <div class="health-map-kpi">
            <div class="health-map-kpi-label">ผู้ป่วย</div>
            <div id="healthPatientCount" class="health-map-kpi-value">0</div>
            <div class="health-map-kpi-unit">HN ไม่ซ้ำในผลรวม</div>
        </div>

        <div class="health-map-kpi">
            <div class="health-map-kpi-label">จำนวน Visit</div>
            <div id="healthVisitCount" class="health-map-kpi-value">0</div>
            <div class="health-map-kpi-unit">OPD / IPD ตามตัวกรอง</div>
        </div>

        <div class="health-map-kpi">
            <div class="health-map-kpi-label">Diagnosis</div>
            <div id="healthDiagnosisCount" class="health-map-kpi-value">0</div>
            <div class="health-map-kpi-unit">จำนวนบันทึก Diagnosis</div>
        </div>

        <div class="health-map-kpi">
            <div class="health-map-kpi-label">ชนิดโรค</div>
            <div id="healthDiseaseCount" class="health-map-kpi-value">0</div>
            <div class="health-map-kpi-unit">ICD-10 ไม่ซ้ำ</div>
        </div>

        <div class="health-map-kpi">
            <div class="health-map-kpi-label">จำนวนพื้นที่</div>
            <div id="healthAreaCount" class="health-map-kpi-value">0</div>
            <div id="healthAreaLevelUnit" class="health-map-kpi-unit">ตำบล / หมู่บ้าน</div>
        </div>

        <div class="health-map-kpi">
            <div class="health-map-kpi-label">ช่วงข้อมูล</div>
            <div id="healthPeriodValue" class="health-map-kpi-value" style="font-size:18px;">-</div>
            <div class="health-map-kpi-unit">วันรับบริการ</div>
        </div>
    </div>

    <div class="health-map-grid-main">
        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">แผนที่ความหนาแน่นของผู้ป่วย</div>

                <div class="health-map-section-subtitle">
                    สีเข้มหมายถึงจำนวนผู้ป่วยมากขึ้น • เมื่อเลือก “รายงานระดับหมู่บ้าน” แผนที่จะสรุปยอดหมู่บ้านรวมเป็นระดับตำบล และดูรายละเอียดหมู่บ้านจากกราฟ/ตารางด้านล่าง
                </div>

                <div id="healthMap"></div>

                <div class="health-map-legend">
                    <span class="health-map-legend-item">
                        <span class="health-map-legend-color" style="background:#eff6ff;"></span>
                        น้อย
                    </span>

                    <span class="health-map-legend-item">
                        <span class="health-map-legend-color" style="background:#bfdbfe;"></span>
                        ปานกลาง
                    </span>

                    <span class="health-map-legend-item">
                        <span class="health-map-legend-color" style="background:#60a5fa;"></span>
                        สูง
                    </span>

                    <span class="health-map-legend-item">
                        <span class="health-map-legend-color" style="background:#1d4ed8;"></span>
                        สูงมาก
                    </span>
                </div>

                <div id="healthMapStatus" class="health-map-status">
                    กำลังเตรียมแผนที่...
                </div>
            </div>
        </div>

        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">15 อันดับโรคที่พบมากที่สุด</div>

                <div class="health-map-section-subtitle">
                    เรียงตามจำนวนผู้ป่วยไม่ซ้ำภายในพื้นที่และช่วงวันที่เลือก
                </div>

                <canvas id="healthDiseaseChart" height="310"></canvas>
            </div>
        </div>
    </div>

    <div class="health-map-grid-3">
        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">แนวโน้มรายเดือน</div>
                <div class="health-map-section-subtitle">
                    จำนวนผู้ป่วยและ Visit ตามเดือนรับบริการ
                </div>
                <canvas id="healthMonthlyChart" height="230"></canvas>
            </div>
        </div>

        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">10 อันดับพื้นที่</div>
                <div class="health-map-section-subtitle">
                    พื้นที่ที่พบผู้ป่วยมากที่สุดตามตัวกรองปัจจุบัน
                </div>
                <canvas id="healthAreaChart" height="230"></canvas>
            </div>
        </div>

        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">กลุ่มอายุ</div>
                <div class="health-map-section-subtitle">
                    จำนวนผู้ป่วยไม่ซ้ำในแต่ละช่วงอายุ
                </div>
                <canvas id="healthAgeChart" height="230"></canvas>
            </div>
        </div>
    </div>

    <div class="health-map-grid-2">
        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">สัดส่วน OPD / IPD</div>
                <div class="health-map-section-subtitle">
                    แสดงตามประเภทบริการที่ได้จากฐานข้อมูล
                </div>
                <canvas id="healthPatientTypeChart" height="210"></canvas>
            </div>
        </div>

        <div class="health-map-card">
            <div class="health-map-card-body">
                <div class="health-map-section-title">ตาราง 15 อันดับโรค</div>
                <div class="health-map-section-subtitle">
                    สถิติรวม ไม่แสดงข้อมูลผู้ป่วยรายบุคคล
                </div>

                <div class="health-map-table-wrap">
                    <table
                        id="healthDiseaseTable"
                        class="display nowrap"
                        style="width:100%"
                    >
                        <thead>
                            <tr>
                                <th>ICD-10</th>
                                <th>โรค</th>
                                <th>ผู้ป่วย</th>
                                <th>Visit</th>
                                <th>Diagnosis</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="health-map-card">
        <div class="health-map-card-body">
            <div class="health-map-section-title">สรุปตามพื้นที่</div>

            <div class="health-map-section-subtitle">
                ตารางนี้เป็นข้อมูลที่ใช้ประกอบแผนที่ โดยไม่ส่งชื่อหรือข้อมูลผู้ป่วยออกมา
            </div>

            <div class="health-map-table-wrap">
                <table
                    id="healthAreaTable"
                    class="display nowrap"
                    style="width:100%"
                >
                    <thead>
                        <tr>
                            <th>รหัสพื้นที่</th>
                            <th>พื้นที่</th>
                            <th>พื้นที่แม่</th>
                            <th>ผู้ป่วย</th>
                            <th>Visit</th>
                            <th>Diagnosis</th>
                            <th>ชนิดโรค</th>
                            <th>โรคที่พบมากสุด</th>
                            <th>ผู้ป่วยโรคอันดับ 1</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script
    src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    crossorigin=""
></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>

<script>
    const healthMapDataUrl = "{{ route('health-map.data') }}";

    /*
     * ให้วางไฟล์ GeoJSON ที่นี่:
     * public/geojson/maewong-tambon.geojson
     * public/geojson/maewong-village.geojson
     *
     * GeoJSON ต้องมี property รหัสพื้นที่ที่ตรงกับ:
     * - tambon_code  เช่น 6013xx
     * - village_code เช่น 6013xxxx
     */
    /*
     * ไฟล์ที่คุณวางแล้ว:
     * public/geojson/maewong-tambon.geojson
     */
    /*
     * ใช้เฉพาะขอบเขตตำบล
     * ไม่ต้องมี GeoJSON ระดับหมู่บ้าน
     */
    const healthMapGeoJsonUrls = {
        tambon: @json(url('/geojson/maewong-tambon.geojson'))
    };

    /*
     * GeoJSON จาก OpenGISData-Thailand ใช้ tam_code เช่น 601301
     * ซึ่งตรงกับ tambon_code จาก HOSxP:
     * chwpart + amppart + tmbpart = 60 + 13 + 01 = 601301
     */
    const healthMapGeoJsonCodeKeys = {
        tambon: [
            'tam_code',
            'TAM_CODE',
            'tambon_code',
            'TAMBON_CODE',
            'tmb_code',
            'TMB_CODE',
            'tmbpart',
            'code'
        ],

        village: [
            'village_code',
            'VILLAGE_CODE',
            'moo_code',
            'MOO_CODE',
            'moopart',
            'code'
        ]
    };

    let healthLeafletMap = null;
    let healthLeafletLayer = null;
    let healthGeoJsonCache = {};

    let healthDiseaseChart = null;
    let healthMonthlyChart = null;
    let healthAreaChart = null;
    let healthAgeChart = null;
    let healthPatientTypeChart = null;

    let healthDiseaseTable = null;
    let healthAreaTable = null;
    let healthDiseaseSelect = null;

    document.addEventListener('DOMContentLoaded', function () {
        initializeHealthDiseaseSelect();
        initializeHealthMap();
        updateQuickDiseaseButtons();
        loadHealthDashboard();

        document.getElementById('healthMapFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadHealthDashboard();
            });

        document.querySelectorAll('[data-disease-value]')
            .forEach(function (button) {
                button.addEventListener('click', function () {
                    setHealthDiseaseFilter(button.dataset.diseaseValue);
                    loadHealthDashboard();
                });
            });

        document.getElementById('healthResetFilterBtn')
            .addEventListener('click', function () {
                setHealthDiseaseFilter('all');
                loadHealthDashboard();
            });

        $('#healthDiseaseFilter').on('change', function () {
            updateQuickDiseaseButtons();
        });

        document.getElementById('healthAreaLevel')
            .addEventListener('change', function () {
                updateHealthAreaLevelLabels();
            });

        updateHealthAreaLevelLabels();
    });

    function updateHealthAreaLevelLabels() {
        const isVillageMode =
            document.getElementById('healthAreaLevel').value === 'village';

        const mapSubtitle = document.querySelector(
            '#healthMap'
        )?.previousElementSibling;

        if (mapSubtitle && mapSubtitle.classList.contains('health-map-section-subtitle')) {
            mapSubtitle.textContent = isVillageMode
                ? 'ไม่มีขอบเขตหมู่บ้าน จึงแสดงสีสรุปจากหมู่บ้านบนขอบเขตตำบล และดูรายหมู่บ้านจากกราฟ/ตารางด้านล่าง'
                : 'สีเข้มหมายถึงจำนวนผู้ป่วยมากขึ้น คลิกพื้นที่บนแผนที่เพื่อดูสถิติและโรคที่พบมากที่สุด';
        }

        const areaChartTitle = Array.from(
            document.querySelectorAll('.health-map-section-title')
        ).find(function (element) {
            return element.textContent.includes('10 อันดับพื้นที่');
        });

        if (areaChartTitle) {
            areaChartTitle.textContent = isVillageMode
                ? '10 อันดับหมู่บ้าน'
                : '10 อันดับตำบล';
        }
    }

    function initializeHealthDiseaseSelect() {
        if (typeof $ === 'undefined' || !$.fn.select2) {
            showHealthError(
                'ไม่สามารถโหลด Select2 ได้ กรุณาตรวจสอบการเชื่อมต่อ CDN ของ Select2'
            );

            return;
        }

        healthDiseaseSelect = $('#healthDiseaseFilter').select2({
            width: '100%',
            tags: true,
            placeholder: 'เลือกโรค หรือพิมพ์ชื่อ/ICD-10',
            language: {
                noResults: function () {
                    return 'ไม่พบในรายการ — พิมพ์ชื่อโรคหรือ ICD-10 แล้วกด Enter เพื่อค้นหา';
                }

            },
            createTag: function (params) {
                const term = $.trim(params.term);

                if (!term) {
                    return null;
                }

                return {
                    id: `custom:${term}`,
                    text: `ค้นหา: ${term}`,
                    newTag: true
                };
            }
        });
    }

    function setHealthDiseaseFilter(value) {
        const select = $('#healthDiseaseFilter');

        if (select.find(`option[value="${escapeSelectorValue(value)}"]`).length === 0) {
            const displayText = diseaseFilterLabel(value);

            select.append(
                new Option(displayText, value, true, true)
            );
        }

        select.val(value).trigger('change');
        updateQuickDiseaseButtons();
    }

    function updateQuickDiseaseButtons() {
        const selectedValue = $('#healthDiseaseFilter').val() || 'all';

        document.querySelectorAll('[data-disease-value]')
            .forEach(function (button) {
                button.classList.toggle(
                    'is-active',
                    button.dataset.diseaseValue === selectedValue
                );
            });
    }

    function diseaseFilterLabel(value) {
        if (value === 'all') {
            return 'ทุกโรค (ไม่กรอง)';
        }

        if (value.startsWith('regex:')) {
            return `ICD-10: ${value.replace('regex:', '')}`;
        }

        if (value.startsWith('keyword:')) {
            return `ค้นหาโรค: ${value.replace('keyword:', '')}`;
        }

        if (value.startsWith('custom:')) {
            return `ค้นหา: ${value.replace('custom:', '')}`;
        }

        return value;
    }

    function getHealthDiseaseFilterQuery() {
        const rawValue = String(
            $('#healthDiseaseFilter').val() || 'all'
        ).trim();

        if (!rawValue || rawValue === 'all') {
            return {
                disease_keyword: '',
                icd10_regex: ''
            };
        }

        if (rawValue.startsWith('regex:')) {
            return {
                disease_keyword: '',
                icd10_regex: rawValue.replace('regex:', '')
            };
        }

        if (rawValue.startsWith('keyword:')) {
            return {
                disease_keyword: rawValue.replace('keyword:', ''),
                icd10_regex: ''
            };
        }

        const customValue = rawValue.replace(/^custom:/, '').trim();
        const normalizedIcd10 = customValue.toUpperCase().replace(/\s+/g, '');

        /*
         * ผู้ใช้พิมพ์ E11 / E11.9 / I10:
         * สร้าง Regex ให้ระบบค้นหารหัส ICD-10 ได้เลย
         */
        if (/^[A-TV-Z][0-9]{2}(\.[0-9A-Z]{1,4})?$/.test(normalizedIcd10)) {
            const escapedCode = normalizedIcd10.replace('.', '\\.');

            return {
                disease_keyword: '',
                icd10_regex: `^${escapedCode}`
            };
        }

        return {
            disease_keyword: customValue,
            icd10_regex: ''
        };
    }

    function escapeSelectorValue(value) {
        return String(value)
            .replace(/\\/g, '\\\\')
            .replace(/"/g, '\\"');
    }

    function initializeHealthMap() {
        if (typeof L === 'undefined') {
            showHealthError(
                'ไม่สามารถโหลด Leaflet ได้ กรุณาตรวจสอบว่า Browser ออก Internet ไปที่ unpkg.com ได้'
            );

            setHealthMapStatus(
                'Leaflet ไม่ถูกโหลด จึงยังสร้างแผนที่ไม่ได้'
            );

            return;
        }

        healthLeafletMap = L.map('healthMap', {
            preferCanvas: true,
            zoomControl: true
        }).setView([15.77, 99.52], 10);

        /*
         * แม้ OpenStreetMap โหลดไม่ได้ GeoJSON ยังสามารถแสดงขอบเขตได้
         */
        L.tileLayer(
            'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap contributors'
            }
        ).addTo(healthLeafletMap);

        setTimeout(function () {
            healthLeafletMap.invalidateSize(true);
        }, 250);
    }

    async function loadHealthDashboard() {
        setHealthLoading(true);
        showHealthError(null);

        const diseaseFilter = getHealthDiseaseFilterQuery();

        const filters = {
            start_date: document.getElementById('healthStartDate').value,
            end_date: document.getElementById('healthEndDate').value,
            source_type: document.getElementById('healthSourceType').value,
            area_level: document.getElementById('healthAreaLevel').value,
            disease_keyword: diseaseFilter.disease_keyword,
            icd10_regex: diseaseFilter.icd10_regex,
            diagtype: document.getElementById('healthDiagtype').value.trim(),
            chwpart: document.getElementById('healthChwpart').value.trim(),
            amppart: document.getElementById('healthAmppart').value.trim()
        };

        const url = new URL(healthMapDataUrl, window.location.origin);

        Object.entries(filters).forEach(function ([key, value]) {
            url.searchParams.set(key, value);
        });

        try {
            const response = await fetch(url.toString(), {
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
                    'ไม่สามารถโหลดรายงานพื้นที่โรคได้'
                );
            }

            renderHealthSummary(json.summary || {}, json.filters || {});
            renderHealthCharts(json);
            renderHealthTables(json);
            await renderHealthMap(
                json.areas || [],
                (json.filters || {}).area_level || 'tambon'
            );
        } catch (error) {
            console.error(error);

            showHealthError(
                error.message ||
                'เกิดข้อผิดพลาดในการโหลดข้อมูล'
            );

            setHealthMapStatus(
                'ไม่สามารถโหลดข้อมูลแผนที่ได้ กรุณาตรวจสอบ SQL, Route และไฟล์ GeoJSON'
            );
        } finally {
            setHealthLoading(false);
        }
    }

    function renderHealthSummary(summary, filters) {
        const areaLevelText = filters.area_level === 'village'
            ? 'หมู่บ้าน'
            : 'ตำบล';

        setHealthText('healthUpdatedAt', filters.updated_at || '-');

        setHealthText(
            'healthPatientCount',
            numberFormat(summary.patient_count)
        );

        setHealthText(
            'healthVisitCount',
            numberFormat(summary.visit_count)
        );

        setHealthText(
            'healthDiagnosisCount',
            numberFormat(summary.diagnosis_count)
        );

        setHealthText(
            'healthDiseaseCount',
            numberFormat(summary.disease_count)
        );

        setHealthText(
            'healthAreaCount',
            numberFormat(summary.area_count)
        );

        setHealthText(
            'healthAreaLevelUnit',
            `จำนวน${areaLevelText}ที่พบผู้ป่วย`
        );

        setHealthText(
            'healthPeriodValue',
            `${summary.first_service_date || '-'} ถึง ${summary.last_service_date || '-'}`
        );
    }

    function renderHealthCharts(json) {
        renderDiseaseChart(json.top_diseases || []);
        renderMonthlyChart(json.monthly || []);
        renderAreaChart(json.areas || []);
        renderAgeChart(json.age_groups || []);
        renderPatientTypeChart(json.patient_types || []);
    }

    function renderDiseaseChart(rows) {
        const canvas = document.getElementById('healthDiseaseChart');

        if (healthDiseaseChart) {
            healthDiseaseChart.destroy();
        }

        healthDiseaseChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(function (row) {
                    return shortText(
                        `${row.disease_code || '-'} : ${row.disease_name || '-'}`,
                        42
                    );
                }),
                datasets: [
                    {
                        label: 'ผู้ป่วย',
                        data: rows.map(row => toNumber(row.patient_count))
                    }
                ]
            },
            options: horizontalBarOptions('ผู้ป่วย')
        });
    }

    function renderMonthlyChart(rows) {
        const monthNames = {
            1: 'ม.ค.',
            2: 'ก.พ.',
            3: 'มี.ค.',
            4: 'เม.ย.',
            5: 'พ.ค.',
            6: 'มิ.ย.',
            7: 'ก.ค.',
            8: 'ส.ค.',
            9: 'ก.ย.',
            10: 'ต.ค.',
            11: 'พ.ย.',
            12: 'ธ.ค.'
        };

        const canvas = document.getElementById('healthMonthlyChart');

        if (healthMonthlyChart) {
            healthMonthlyChart.destroy();
        }

        healthMonthlyChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: rows.map(function (row) {
                    return monthNames[toNumber(row.month_no)] || row.period_sort;
                }),
                datasets: [
                    {
                        label: 'ผู้ป่วย',
                        data: rows.map(row => toNumber(row.patient_count)),
                        borderWidth: 3,
                        tension: 0.35
                    },
                    {
                        label: 'Visit',
                        data: rows.map(row => toNumber(row.visit_count)),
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

    function renderAreaChart(rows) {
        const canvas = document.getElementById('healthAreaChart');

        if (healthAreaChart) {
            healthAreaChart.destroy();
        }

        const topRows = rows.slice(0, 10);

        healthAreaChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: topRows.map(row => shortText(row.area_name, 32)),
                datasets: [
                    {
                        label: 'ผู้ป่วย',
                        data: topRows.map(row => toNumber(row.patient_count))
                    }
                ]
            },
            options: horizontalBarOptions('ผู้ป่วย')
        });
    }

    function renderAgeChart(rows) {
        const canvas = document.getElementById('healthAgeChart');

        if (healthAgeChart) {
            healthAgeChart.destroy();
        }

        healthAgeChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.age_group),
                datasets: [
                    {
                        label: 'ผู้ป่วย',
                        data: rows.map(row => toNumber(row.patient_count))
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
                        beginAtZero: true
                    }
                }
            }
        });
    }

    function renderPatientTypeChart(rows) {
        const canvas = document.getElementById('healthPatientTypeChart');

        if (healthPatientTypeChart) {
            healthPatientTypeChart.destroy();
        }

        healthPatientTypeChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => row.source_type),
                datasets: [
                    {
                        data: rows.map(row => toNumber(row.patient_count))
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

    function renderHealthTables(json) {
        renderDiseaseTable(json.top_diseases || []);
        renderAreaTable(json.areas || []);
    }

    function renderDiseaseTable(rows) {
        if (healthDiseaseTable) {
            healthDiseaseTable.clear().rows.add(rows).draw();
            return;
        }

        healthDiseaseTable = $('#healthDiseaseTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 15,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'disease_code',
                    render: function (value) {
                        return `<span class="health-map-code-badge">${escapeHtml(value)}</span>`;
                    }
                },
                {
                    data: 'disease_name'
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'visit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'diagnosis_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function renderAreaTable(rows) {
        if (healthAreaTable) {
            healthAreaTable.clear().rows.add(rows).draw();
            return;
        }

        healthAreaTable = $('#healthAreaTable').DataTable({
            data: rows,
            responsive: true,
            scrollX: true,
            pageLength: 25,
            order: [[3, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'area_code',
                    render: function (value) {
                        return `<span class="health-map-code-badge">${escapeHtml(value)}</span>`;
                    }
                },
                {
                    data: 'area_name'
                },
                {
                    data: 'parent_name'
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'visit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'diagnosis_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'disease_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: null,
                    render: function (_, __, row) {
                        return `${escapeHtml(row.top_disease_code || '-')} : ${escapeHtml(row.top_disease_name || '-')}`;
                    }
                },
                {
                    data: 'top_disease_patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    async function renderHealthMap(areas, areaLevel) {
        if (!healthLeafletMap) {
            setHealthMapStatus(
                'Leaflet ยังไม่พร้อม จึงไม่สามารถวาด GeoJSON ได้'
            );

            return;
        }

        /*
         * ไม่มี GeoJSON ระดับหมู่บ้าน:
         * - ระดับตำบล = ระบายสีตามยอดตำบลโดยตรง
         * - ระดับหมู่บ้าน = รวมยอดหมู่บ้านตาม parent_name แล้วระบายสีบนขอบเขตตำบล
         *   รายละเอียดรายหมู่บ้านยังคงแสดงในกราฟและตารางด้านล่างครบ
         */
        const isVillageMode = areaLevel === 'village';
        const mapLevel = 'tambon';

        const areaIndex = isVillageMode
            ? buildVillageTotalsByTambonName(areas)
            : new Map(
                areas.map(function (area) {
                    return [normalizeAreaCode(area.area_code), area];
                })
            );

        const maxPatientCount = Math.max(
            1,
            ...areas.map(area => toNumber(area.patient_count))
        );

        try {
            const geoJson = await getHealthGeoJson(mapLevel);

            if (healthLeafletLayer) {
                healthLeafletMap.removeLayer(healthLeafletLayer);
                healthLeafletLayer = null;
            }

            let matchedPolygonCount = 0;
            let totalPolygonCount = 0;

            healthLeafletLayer = L.geoJSON(geoJson, {
                style: function (feature) {
                    const area = resolveMapArea(
                        feature,
                        areaIndex,
                        isVillageMode
                    );

                    const count = area ? toNumber(area.patient_count) : 0;

                    return {
                        color: '#1e3a8a',
                        weight: count > 0 ? 1.5 : 1,
                        fillColor: densityColor(count, maxPatientCount),
                        fillOpacity: count > 0 ? 0.78 : 0.20
                    };
                },

                onEachFeature: function (feature, layer) {
                    totalPolygonCount += 1;

                    const area = resolveMapArea(
                        feature,
                        areaIndex,
                        isVillageMode
                    );

                    if (area) {
                        matchedPolygonCount += 1;
                    }

                    const popupHtml = area
                        ? (
                            isVillageMode
                                ? buildVillageSummaryPopup(area)
                                : buildHealthPopup(area)
                        )
                        : `
                            <div class="health-map-popup-title">
                                ไม่พบสถิติสำหรับพื้นที่นี้
                            </div>
                            <div class="health-map-popup-row">
                                ${isVillageMode
                                    ? 'ตำบลนี้ไม่มีข้อมูลหมู่บ้านตามตัวกรอง'
                                    : `รหัสพื้นที่จาก GeoJSON: ${escapeHtml(getGeoJsonAreaCode(feature, 'tambon') || '-')}`
                                }
                            </div>
                        `;

                    layer.bindPopup(popupHtml);

                    layer.on({
                        mouseover: function (event) {
                            event.target.setStyle({
                                weight: 3,
                                color: '#0f172a'
                            });
                        },

                        mouseout: function (event) {
                            healthLeafletLayer.resetStyle(event.target);
                        }
                    });
                }
            }).addTo(healthLeafletMap);

            const bounds = healthLeafletLayer.getBounds();

            if (bounds.isValid()) {
                healthLeafletMap.fitBounds(bounds, {
                    padding: [20, 20]
                });
            }

            setTimeout(function () {
                healthLeafletMap.invalidateSize(true);
            }, 150);

            setHealthMapStatus(
                isVillageMode
                    ? `รายงานหมู่บ้าน: ไม่มีขอบเขตหมู่บ้าน จึงสรุปยอดหมู่บ้านเป็นสีบนแผนที่ตำบล ` +
                      `${numberFormat(totalPolygonCount)} ตำบล / จับคู่ข้อมูลได้ ${numberFormat(matchedPolygonCount)} ตำบล ` +
                      `— ดูอันดับหมู่บ้านจากกราฟและตารางด้านล่าง`
                    : `โหลดแผนที่ตำบลสำเร็จ ${numberFormat(totalPolygonCount)} ตำบล / จับคู่สถิติได้ ${numberFormat(matchedPolygonCount)} ตำบล`
            );
        } catch (error) {
            console.error(error);

            if (healthLeafletLayer) {
                healthLeafletMap.removeLayer(healthLeafletLayer);
                healthLeafletLayer = null;
            }

            setHealthMapStatus(
                `อ่าน GeoJSON ตำบลไม่ได้: ${error.message}`
            );

            throw error;
        }
    }

    function buildVillageTotalsByTambonName(villageAreas) {
        const totals = new Map();

        villageAreas.forEach(function (area) {
            const key = normalizeAreaName(area.parent_name);

            if (!key) {
                return;
            }

            const current = totals.get(key) || {
                area_name: area.parent_name || '-',
                parent_name: 'รวมข้อมูลหมู่บ้าน',
                patient_count: 0,
                visit_count: 0,
                diagnosis_count: 0,
                disease_count: 0,
                village_count: 0
            };

            current.patient_count += toNumber(area.patient_count);
            current.visit_count += toNumber(area.visit_count);
            current.diagnosis_count += toNumber(area.diagnosis_count);
            current.disease_count = Math.max(
                current.disease_count,
                toNumber(area.disease_count)
            );
            current.village_count += 1;

            totals.set(key, current);
        });

        return totals;
    }

    function resolveMapArea(feature, areaIndex, isVillageMode) {
        if (isVillageMode) {
            const tambonName = getGeoJsonTambonName(feature);

            return areaIndex.get(normalizeAreaName(tambonName)) || null;
        }

        const tambonCode = getGeoJsonAreaCode(feature, 'tambon');

        return areaIndex.get(normalizeAreaCode(tambonCode)) || null;
    }

    function getGeoJsonTambonName(feature) {
        const properties = feature?.properties || {};

        return (
            properties.tam_th ||
            properties.TAM_TH ||
            properties.tambon_name ||
            properties.TAMBON_NAME ||
            ''
        );
    }

    function normalizeAreaName(value) {
        return String(value ?? '')
            .trim()
            .replace(/^ตำบล\s*/u, '')
            .replace(/\s+/g, '');
    }

    function buildVillageSummaryPopup(area) {
        return `
            <div class="health-map-popup-title">
                ${escapeHtml(area.area_name || '-')}
            </div>

            <div class="health-map-popup-row">
                สรุปรวมจาก <strong>${numberFormat(area.village_count)}</strong> หมู่บ้าน
            </div>

            <div class="health-map-popup-row">
                ผู้ป่วย: <strong>${numberFormat(area.patient_count)}</strong>
            </div>

            <div class="health-map-popup-row">
                Visit: <strong>${numberFormat(area.visit_count)}</strong>
            </div>

            <div class="health-map-popup-row">
                Diagnosis: <strong>${numberFormat(area.diagnosis_count)}</strong>
            </div>

            <div class="health-map-popup-row">
                ดูอันดับรายหมู่บ้านจากตาราง “สรุปตามพื้นที่” ด้านล่าง
            </div>
        `;
    }

    async function getHealthGeoJson(areaLevel) {
        /*
         * ระบบใช้ GeoJSON ตำบลเท่านั้น แม้ผู้ใช้เลือกดูรายงานหมู่บ้าน
         */
        const normalizedLevel = 'tambon';

        if (healthGeoJsonCache[normalizedLevel]) {
            return healthGeoJsonCache[normalizedLevel];
        }

        const mapUrl = healthMapGeoJsonUrls[normalizedLevel];

        if (!mapUrl) {
            throw new Error('ไม่พบ URL GeoJSON ตำบล');
        }

        const separator = mapUrl.includes('?') ? '&' : '?';
        const urlWithVersion = `${mapUrl}${separator}v=${Date.now()}`;

        const response = await fetch(urlWithVersion, {
            method: 'GET',
            cache: 'no-store',
            headers: {
                Accept: 'application/geo+json, application/json, text/plain;q=0.9, */*;q=0.8'
            }
        });

        const contentType = response.headers.get('content-type') || '-';
        const rawText = await response.text();

        if (!response.ok) {
            throw new Error(
                `โหลดไฟล์ไม่ได้ (HTTP ${response.status}) ` +
                `Content-Type: ${contentType}`
            );
        }

        const cleanText = rawText
            .replace(/^\uFEFF/, '')
            .trim();

        if (cleanText.startsWith('<')) {
            throw new Error(
                `URL ส่ง HTML แทน GeoJSON (Content-Type: ${contentType})`
            );
        }

        let geoJson;

        try {
            geoJson = JSON.parse(cleanText);
        } catch (error) {
            const positionMatch = String(error.message || '')
                .match(/position\s+(\d+)/i);

            const position = positionMatch
                ? Number(positionMatch[1])
                : -1;

            const context = position >= 0
                ? cleanText
                    .slice(Math.max(0, position - 100), position + 140)
                    .replace(/\s+/g, ' ')
                : cleanText
                    .slice(0, 220)
                    .replace(/\s+/g, ' ');

            throw new Error(
                `JSON parse ไม่ผ่าน: ${error.message} ` +
                `ตัวอย่าง: ${context}`
            );
        }

        if (
            !geoJson ||
            geoJson.type !== 'FeatureCollection' ||
            !Array.isArray(geoJson.features) ||
            geoJson.features.length === 0
        ) {
            throw new Error('รูปแบบ GeoJSON ตำบลไม่ถูกต้อง');
        }

        healthGeoJsonCache[normalizedLevel] = geoJson;

        return geoJson;
    }

    function getGeoJsonAreaCode(feature, areaLevel) {
        const properties = feature?.properties || {};
        const keys = healthMapGeoJsonCodeKeys[areaLevel] || [];

        for (const key of keys) {
            if (
                properties[key] !== undefined &&
                properties[key] !== null &&
                String(properties[key]).trim() !== ''
            ) {
                return normalizeAreaCode(properties[key]);
            }
        }

        return '';
    }

    function normalizeAreaCode(value) {
        return String(value ?? '')
            .trim()
            .replace(/\s+/g, '');
    }

    function densityColor(count, maxCount) {
        const ratio = count <= 0 ? 0 : count / Math.max(maxCount, 1);

        if (ratio >= 0.75) {
            return '#1d4ed8';
        }

        if (ratio >= 0.45) {
            return '#60a5fa';
        }

        if (ratio >= 0.2) {
            return '#bfdbfe';
        }

        return '#eff6ff';
    }

    function buildHealthPopup(area) {
        return `
            <div class="health-map-popup-title">
                ${escapeHtml(area.area_name || '-')}
            </div>

            <div class="health-map-popup-row">
                พื้นที่แม่: ${escapeHtml(area.parent_name || '-')}
            </div>

            <div class="health-map-popup-row">
                ผู้ป่วย: <strong>${numberFormat(area.patient_count)}</strong>
            </div>

            <div class="health-map-popup-row">
                Visit: <strong>${numberFormat(area.visit_count)}</strong>
            </div>

            <div class="health-map-popup-row">
                โรคที่พบมากสุด:
                <strong>${escapeHtml(area.top_disease_code || '-')}</strong>
                ${escapeHtml(area.top_disease_name || '-')}
            </div>

            <div class="health-map-popup-row">
                ผู้ป่วยโรคอันดับ 1:
                <strong>${numberFormat(area.top_disease_patient_count)}</strong>
            </div>
        `;
    }

    function horizontalBarOptions(unit) {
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
                            return `${context.dataset.label}: ${numberFormat(context.raw)} ${unit}`;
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

    function setHealthLoading(show) {
        document.getElementById('healthLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showHealthError(message) {
        const errorBox = document.getElementById('healthErrorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    function setHealthMapStatus(message) {
        document.getElementById('healthMapStatus').textContent = message;
    }

    function setHealthText(id, value) {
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

    function numberRender(value) {
        return numberFormat(value);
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
