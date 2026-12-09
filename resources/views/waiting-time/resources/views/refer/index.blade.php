@extends('layouts.app')

@section('content')

<link href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css" rel="stylesheet">

<style>
    .refer-page,
    .refer-page * {
        box-sizing: border-box;
    }

    .refer-page {
        padding: 26px;
        background: #f4f7fb;
        min-height: calc(100vh - 60px);
        color: #0f172a;
    }

    .refer-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .refer-title {
        margin: 0 0 6px 0;
        font-size: 30px;
        font-weight: 950;
        color: #0f2a5f;
    }

    .refer-subtitle {
        color: #64748b;
        font-size: 15px;
        line-height: 1.6;
    }

    .refer-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .refer-chip {
        border-radius: 999px;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 850;
        color: #1e40af;
        background: #eef4ff;
        border: 1px solid #dbeafe;
        white-space: nowrap;
    }

    .refer-card {
        background: #ffffff;
        border-radius: 22px;
        border: 1px solid #e8eef8;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
        margin-bottom: 18px;
    }

    .refer-card-body {
        padding: 20px;
    }

    .refer-filter-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .refer-form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 850;
        color: #334155;
    }

    .refer-input {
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

    .refer-btn {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 0;
        padding: 0 14px;
        font-size: 14px;
        font-weight: 900;
        cursor: pointer;
    }

    .refer-btn-primary {
        color: #ffffff;
        background: #1d4ed8;
    }

    .refer-btn-secondary {
        color: #0f172a;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
    }

    .refer-updated {
        margin-top: 12px;
        font-size: 13px;
        color: #64748b;
    }

    .refer-loading {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fff7ed;
        color: #9a3412;
        font-weight: 900;
        margin-bottom: 18px;
    }

    .refer-error {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fef2f2;
        color: #991b1b;
        font-weight: 800;
        white-space: pre-wrap;
        margin-bottom: 18px;
    }

    .refer-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .refer-kpi {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e8eef8;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        padding: 18px;
        min-height: 118px;
        position: relative;
        overflow: hidden;
    }

    .refer-kpi:after {
        content: "";
        position: absolute;
        right: -28px;
        top: -28px;
        width: 85px;
        height: 85px;
        border-radius: 999px;
        background: #eff6ff;
    }

    .refer-kpi-label {
        position: relative;
        z-index: 1;
        font-size: 13px;
        font-weight: 850;
        color: #64748b;
        margin-bottom: 10px;
    }

    .refer-kpi-value {
        position: relative;
        z-index: 1;
        font-size: 30px;
        line-height: 1;
        font-weight: 950;
        color: #0f172a;
    }

    .refer-kpi-unit {
        position: relative;
        z-index: 1;
        margin-top: 8px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }

    .refer-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .refer-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .refer-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .refer-section-title {
        font-size: 18px;
        font-weight: 950;
        color: #0f172a;
        margin-bottom: 4px;
    }

    .refer-section-subtitle {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 14px;
        line-height: 1.5;
    }

    .refer-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .refer-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .refer-page table.dataTable thead th {
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .refer-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .refer-page .dataTables_wrapper .dataTables_filter input,
    .refer-page .dataTables_wrapper .dataTables_length select {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 5px 8px;
        outline: none;
    }

    .refer-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 9px;
        font-size: 12px;
        font-weight: 900;
        background: #e0f2fe;
        color: #075985;
    }

    .refer-back-kpi:after {
        background: #fff7ed;
    }

    .refer-back-card {
        border-color: #fed7aa;
    }

    .refer-back-card .refer-section-title {
        color: #9a3412;
    }

    @media (max-width: 1400px) {
        .refer-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .refer-filter-grid,
        .refer-grid-main,
        .refer-grid-3,
        .refer-grid-2 {
            grid-template-columns: 1fr;
        }

        .refer-header {
            flex-direction: column;
        }

        .refer-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .refer-page {
            padding: 14px;
        }

        .refer-title {
            font-size: 23px;
        }

        .refer-kpi-grid {
            grid-template-columns: 1fr 1fr;
        }

        .refer-kpi-value {
            font-size: 23px;
        }
    }
</style>

<div class="refer-page mis-page">

    <div class="refer-header">
        <div>
            <h1 class="refer-title">Dashboard Refer ผู้ป่วย</h1>
            <div class="refer-subtitle">
                ภาพรวม Refer Out, Refer In และ Refer Back โดย Refer Back อ้างอิงรายการจาก referback_reply แยกตามวัน โรงพยาบาลต้นทาง เหตุผล และประเภทผู้ป่วย
            </div>
        </div>

        <div class="refer-chip-wrap">
            <span class="refer-chip">Refer Out / Refer In / Refer Back</span>
            <span class="refer-chip">Hospcode</span>
            <span class="refer-chip">เหตุผลส่งต่อ</span>
            <span class="refer-chip">ความเร่งด่วน</span>
            <span class="refer-chip">Diagnosis</span>
            <span class="refer-chip">Intermediate Care</span>
        </div>
    </div>

    <div class="refer-card">
        <div class="refer-card-body">
            <form id="filterForm">
                <div class="refer-filter-grid">
                    <div class="refer-form-group">
                        <label for="start_date">วันที่เริ่มต้น</label>
                        <input type="date" id="start_date" class="refer-input" value="{{ $startDate }}">
                    </div>

                    <div class="refer-form-group">
                        <label for="end_date">วันที่สิ้นสุด</label>
                        <input type="date" id="end_date" class="refer-input" value="{{ $endDate }}">
                    </div>

                    <div>
                        <button type="submit" class="refer-btn refer-btn-primary">โหลดข้อมูล</button>
                    </div>

                    <div>
                        <button type="button" id="todayBtn" class="refer-btn refer-btn-secondary">วันนี้</button>
                    </div>

                    <div>
                        <button type="button" id="monthBtn" class="refer-btn refer-btn-secondary">เดือนนี้</button>
                    </div>
                </div>
            </form>

            <div class="refer-updated">
                อัปเดตล่าสุด: <span id="updatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="loadingBox" class="refer-loading">กำลังโหลดข้อมูล Refer / Refer Back...</div>
    <div id="errorBox" class="refer-error"></div>

    <div class="refer-kpi-grid">
        <div class="refer-kpi">
            <div class="refer-kpi-label">จำนวน Refer</div>
            <div id="referCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">จำนวนรายการ Refer ทั้งหมด</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">จำนวนผู้ป่วย</div>
            <div id="patientCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">HN ไม่ซ้ำ</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">Refer Out</div>
            <div id="referOutCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">ส่งต่อออก</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">Refer In</div>
            <div id="referInCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">รับส่งต่อเข้า</div>
        </div>

        <div class="refer-kpi refer-back-kpi">
            <div class="refer-kpi-label">Refer Back</div>
            <div id="referBackCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">รายการส่งกลับเพื่อติดตาม/รักษาต่อเนื่อง</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">ฉุกเฉิน / ER</div>
            <div id="emergencyCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">ER หรือ level acute</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">ทั่วไป / อื่น ๆ</div>
            <div id="normalCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">ไม่ใช่กลุ่มฉุกเฉิน</div>
        </div>
    

   
        <div class="refer-kpi"> 
            <div class="refer-kpi-label">อายุเฉลี่ย</div>
            <div id="avgAge" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">ปี</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">Refer แรก</div>
            <div id="firstReferTime" class="refer-kpi-value" style="font-size:22px;">-</div>
            <div class="refer-kpi-unit">เวลาแรกในช่วง</div>
        </div>

        <div class="refer-kpi">
            <div class="refer-kpi-label">Refer ล่าสุด</div>
            <div id="lastReferTime" class="refer-kpi-value" style="font-size:22px;">-</div>
            <div class="refer-kpi-unit">เวลาล่าสุดในช่วง</div>
        </div>

        <div class="refer-kpi refer-back-kpi">
            <div class="refer-kpi-label">Refer Back ประสานงานแล้ว</div>
            <div id="coordinationCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">มี coordination_date</div>
        </div>

        <div class="refer-kpi refer-back-kpi">
            <div class="refer-kpi-label">Refer Back รับกลับแล้ว</div>
            <div id="getbackCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">มี getback_date</div>
        </div>

        <div class="refer-kpi refer-back-kpi">
            <div class="refer-kpi-label">Intermediate Care</div>
            <div id="intermediateCareCount" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">จำนวนเคสที่ระบุ intermediate_care</div>
        </div>

        <div class="refer-kpi refer-back-kpi">
            <div class="refer-kpi-label">Barthel Index เฉลี่ย</div>
            <div id="avgBarthelIndex" class="refer-kpi-value">0</div>
            <div class="refer-kpi-unit">เฉพาะรายการที่บันทึกค่าไว้</div>
        </div>
    </div>

    <div class="refer-grid-main">
        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">แนวโน้ม Refer รายวัน</div>
                <div class="refer-section-subtitle">จำนวน Refer รวม, Refer Out, Refer In, Refer Back และเคสฉุกเฉิน</div>
                <canvas id="dailyChart" height="105"></canvas>
            </div>
        </div>

        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">Refer Out / Refer In / Refer Back</div>
                <div class="refer-section-subtitle">สัดส่วนการส่งต่อออก รับส่งต่อเข้า และส่งกลับ</div>
                <canvas id="referTypeChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="refer-grid-3">
        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">โรงพยาบาลปลายทาง / ต้นทาง</div>
                <canvas id="destinationChart" height="210"></canvas>
            </div>
        </div>

        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">แผนกที่ส่งต่อ</div>
                <canvas id="departmentChart" height="210"></canvas>
            </div>
        </div>

        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">เหตุผลการ Refer</div>
                <canvas id="reasonChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="refer-grid-3">
        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">ความเร่งด่วน / ประเภทผู้ป่วย</div>
                <canvas id="urgencyChart" height="160"></canvas>
            </div>
        </div>

        <!-- <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">10 อันดับ Diagnosis ที่ Refer บ่อย</div>
                <div class="refer-table-wrap">
                    <table id="dxTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>ICD10</th>
                            <th>Diagnosis</th>
                            <th>Refer</th>
                            <th>คน</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div> -->

    
        <div class="refer-card refer-back-card">
            <div class="refer-card-body">
                <div class="refer-section-title">เหตุผล Refer Back</div>
                <div class="refer-section-subtitle">สรุปจาก cause_referback_name</div>
                <canvas id="referBackReasonChart" height="210"></canvas>
            </div>
        </div>

        <div class="refer-card refer-back-card">
            <div class="refer-card-body">
                <div class="refer-section-title">โรงพยาบาลต้นทาง Refer Back</div>
                <div class="refer-section-subtitle">สรุปจาก from_hospname ในตาราง referback_reply</div>
                <canvas id="referBackSourceChart" height="210"></canvas>
            </div>
        </div>

        <!-- <div class="refer-card refer-back-card">
            <div class="refer-card-body">
                <div class="refer-section-title">ประเภทผู้ป่วย Refer Back</div>
                <div class="refer-section-subtitle">สรุปจาก referback_patient_type</div>
                <canvas id="referBackPatientTypeChart" height="210"></canvas>
            </div>
        </div> -->
    </div>
  

   

    <div class="refer-card refer-back-card">
        <div class="refer-card-body">
            <div class="refer-section-title">ตารางสรุป Refer Back</div>
            <div class="refer-section-subtitle">เรียงตามโรงพยาบาลต้นทาง ประเภทผู้ป่วย และเหตุผล พร้อมสถานะประสานงาน รับกลับ และ Intermediate Care</div>
            <div class="refer-table-wrap">
                <table id="referBackTable" class="display nowrap" style="width:100%">
                    <thead>
                    <tr>
                        <th>โรงพยาบาลต้นทาง</th>
                        <th>ประเภทผู้ป่วย</th>
                        <th>เหตุผล</th>
                        <th>Refer Back</th>
                        <th>คน</th>
                        <th>ประสานงานแล้ว</th>
                        <th>รับกลับแล้ว</th>
                        <th>Intermediate Care</th>
                    </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <div class="refer-grid-2">
        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">ตารางสรุปรายวัน</div>
                <div class="refer-table-wrap">
                    <table id="dailyTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>sort</th>
                            <th>วันที่</th>
                            <th>Refer</th>
                            <th>คน</th>
                            <th>Refer Out</th>
                            <th>Refer In</th>
                            <th>Refer Back</th>
                            <th>ฉุกเฉิน</th>
                            <th>ทั่วไป</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>

        <div class="refer-card">
            <div class="refer-card-body">
                <div class="refer-section-title">ตารางโรงพยาบาล</div>
                <div class="refer-table-wrap">
                    <table id="destinationTable" class="display nowrap" style="width:100%">
                        <thead>
                        <tr>
                            <th>รหัส</th>
                            <th>โรงพยาบาล</th>
                            <th>Refer</th>
                            <th>คน</th>
                            <th>Refer Out</th>
                            <th>Refer In</th>
                        </tr>
                        </thead>
                    </table>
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
    const dataUrl = "{{ route('refer.data') }}";

    let dailyChart = null;
    let referTypeChart = null;
    let destinationChart = null;
    let departmentChart = null;
    let reasonChart = null;
    let urgencyChart = null;
    let referBackReasonChart = null;
    let referBackSourceChart = null;
    let referBackPatientTypeChart = null;

    let dailyTable = null;
    let destinationTable = null;
    let dxTable = null;
    let referBackTable = null;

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

        document.getElementById('monthBtn').addEventListener('click', function () {
            const now = new Date();
            const first = new Date(now.getFullYear(), now.getMonth(), 1);
            document.getElementById('start_date').value = localDateString(first);
            document.getElementById('end_date').value = localDateString(now);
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
                throw new Error(json.error || json.message || 'โหลดข้อมูล Refer ไม่สำเร็จ');
            }

            renderSummary(json.summary || {}, json.filters || {}, (json.refer_back || {}).summary || {});
            renderCharts(json);
            renderTables(json);
        } catch (error) {
            console.error(error);
            showError(error.message || 'เกิดข้อผิดพลาดในการโหลดข้อมูล Refer');
        } finally {
            showLoading(false);
        }
    }

    function renderSummary(summary, filters, referBackSummary) {
        const referBack = referBackSummary || {};

        setText('updatedAt', filters.updated_at || '-');

        setText('referCount', numberFormat(summary.refer_count));
        setText('patientCount', numberFormat(summary.patient_count));

        setText('referOutCount', numberFormat(summary.refer_out_count));
        setText('referInCount', numberFormat(summary.refer_in_count));
        setText('referBackCount', numberFormat(firstAvailable(summary.refer_back_count, referBack.refer_back_count)));

        setText('emergencyCount', numberFormat(summary.emergency_count));
        setText('normalCount', numberFormat(summary.normal_count));

        setText('avgAge', numberFormat(summary.avg_age));

        setText('firstReferTime', summary.first_refer_time || '-');
        setText('lastReferTime', summary.last_refer_time || '-');

        setText('coordinationCount', numberFormat(firstAvailable(summary.coordination_count, referBack.coordination_count)));
        setText('getbackCount', numberFormat(firstAvailable(summary.getback_count, referBack.getback_count)));
        setText('intermediateCareCount', numberFormat(firstAvailable(summary.intermediate_care_count, referBack.intermediate_care_count)));
        setText('avgBarthelIndex', numberFormat(firstAvailable(summary.avg_barthel_index, referBack.avg_barthel_index)));
    }

    function renderCharts(json) {
        const referBack = json.refer_back || {};
        const mergedDaily = mergeDailyRows(safeRows(json.daily), safeRows(referBack.daily));

        renderDailyChart(mergedDaily);
        renderReferTypeChart(json.summary || {}, referBack.summary || {});
        renderDestinationChart(json.destinations);
        renderDepartmentChart(json.departments);
        renderReasonChart(json.reasons);
        renderUrgencyChart(json.urgencies);

        renderReferBackReasonChart(safeRows(referBack.reasons));
        renderReferBackSourceChart(safeRows(referBack.sources));
        renderReferBackPatientTypeChart(safeRows(referBack.patient_types));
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
                        label: 'Refer รวม',
                        data: rows.map(row => toFloat(row.refer_count)),
                        tension: 0.35,
                        borderWidth: 4
                    },
                    {
                        label: 'Refer Out',
                        data: rows.map(row => toFloat(row.refer_out_count)),
                        tension: 0.35
                    },
                    {
                        label: 'Refer In',
                        data: rows.map(row => toFloat(row.refer_in_count)),
                        tension: 0.35
                    },
                    {
                        label: 'Refer Back',
                        data: rows.map(row => toFloat(row.refer_back_count)),
                        tension: 0.35
                    },
                    {
                        label: 'ฉุกเฉิน',
                        data: rows.map(row => toFloat(row.emergency_count)),
                        tension: 0.35
                    }
                ]
            },
            options: chartLineOptions('จำนวน')
        });
    }

    function renderReferTypeChart(summary, referBackSummary) {
        const referBack = referBackSummary || {};
        const ctx = document.getElementById('referTypeChart');

        if (referTypeChart) {
            referTypeChart.destroy();
        }

        referTypeChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Refer Out', 'Refer In', 'Refer Back'],
                datasets: [
                    {
                        data: [
                            toFloat(summary.refer_out_count),
                            toFloat(summary.refer_in_count),
                            toFloat(firstAvailable(summary.refer_back_count, referBack.refer_back_count))
                        ]
                    }
                ]
            },
            options: doughnutOptions('รายการ')
        });
    }

    function renderDestinationChart(rows) {
        const ctx = document.getElementById('destinationChart');

        if (destinationChart) {
            destinationChart.destroy();
        }

        destinationChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.hospital_name),
                datasets: [
                    {
                        label: 'Refer',
                        data: rows.map(row => toFloat(row.refer_count))
                    }
                ]
            },
            options: chartBarOptions('Refer')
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
                        label: 'Refer',
                        data: rows.map(row => toFloat(row.refer_count))
                    }
                ]
            },
            options: chartBarOptions('Refer')
        });
    }

    function renderReasonChart(rows) {
        const ctx = document.getElementById('reasonChart');

        if (reasonChart) {
            reasonChart.destroy();
        }

        reasonChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.reason_name),
                datasets: [
                    {
                        label: 'Refer',
                        data: rows.map(row => toFloat(row.refer_count))
                    }
                ]
            },
            options: chartBarOptions('Refer')
        });
    }

    function renderUrgencyChart(rows) {
        const ctx = document.getElementById('urgencyChart');

        if (urgencyChart) {
            urgencyChart.destroy();
        }

        urgencyChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => row.urgency_name),
                datasets: [
                    {
                        data: rows.map(row => toFloat(row.refer_count))
                    }
                ]
            },
            options: doughnutOptions('รายการ')
        });
    }

    function renderReferBackReasonChart(rows) {
        const ctx = document.getElementById('referBackReasonChart');

        if (referBackReasonChart) {
            referBackReasonChart.destroy();
        }

        referBackReasonChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => rowLabel(row, ['reason_name', 'cause_referback_name', 'label'])),
                datasets: [{
                    label: 'Refer Back',
                    data: rows.map(row => rowNumber(row, ['refer_back_count', 'refer_count', 'count']))
                }]
            },
            options: chartBarOptions('Refer Back')
        });
    }

    function renderReferBackSourceChart(rows) {
        const ctx = document.getElementById('referBackSourceChart');

        if (referBackSourceChart) {
            referBackSourceChart.destroy();
        }

        referBackSourceChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => rowLabel(row, ['origin_hospital_name', 'from_hospname', 'hospital_name', 'label'])),
                datasets: [{
                    data: rows.map(row => rowNumber(row, ['refer_back_count', 'refer_count', 'count']))
                }]
            },
            options: doughnutOptions('รายการ')
        });
    }

    function renderReferBackPatientTypeChart(rows) {
        const ctx = document.getElementById('referBackPatientTypeChart');

        if (referBackPatientTypeChart) {
            referBackPatientTypeChart.destroy();
        }

        referBackPatientTypeChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => rowLabel(row, ['patient_type_name', 'referback_patient_type', 'label'])),
                datasets: [{
                    data: rows.map(row => rowNumber(row, ['refer_back_count', 'refer_count', 'count']))
                }]
            },
            options: doughnutOptions('รายการ')
        });
    }

    function renderTables(json) {
        const referBack = json.refer_back || {};
        renderDailyTable(mergeDailyRows(safeRows(json.daily), safeRows(referBack.daily)));
        renderDestinationTable(json.destinations);
        renderDxTable(json.top_dx);

        renderReferBackTable(safeRows(referBack.details));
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
                { data: 'refer_count', className: 'dt-body-right', render: numberRender },
                { data: 'patient_count', className: 'dt-body-right', render: numberRender },
                { data: 'refer_out_count', className: 'dt-body-right', render: numberRender },
                { data: 'refer_in_count', className: 'dt-body-right', render: numberRender },
                { data: 'refer_back_count', className: 'dt-body-right', render: numberRender },
                { data: 'emergency_count', className: 'dt-body-right', render: numberRender },
                { data: 'normal_count', className: 'dt-body-right', render: numberRender }
            ]
        });
    }

    function renderDestinationTable(rows) {
        if (destinationTable) {
            destinationTable.clear().rows.add(rows).draw();
            return;
        }

        destinationTable = $('#destinationTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[2, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                { data: 'hospital_code' },
                { data: 'hospital_name' },
                { data: 'refer_count', className: 'dt-body-right', render: numberRender },
                { data: 'patient_count', className: 'dt-body-right', render: numberRender },
                { data: 'refer_out_count', className: 'dt-body-right', render: numberRender },
                { data: 'refer_in_count', className: 'dt-body-right', render: numberRender }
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
                        return `<span class="refer-badge">${data}</span>`;
                    }
                },
                { data: 'dx_name' },
                { data: 'refer_count', className: 'dt-body-right', render: numberRender },
                { data: 'patient_count', className: 'dt-body-right', render: numberRender }
            ]
        });
    }

    function renderReferBackTable(rows) {
        if (referBackTable) {
            referBackTable.clear().rows.add(rows).draw();
            return;
        }

        referBackTable = $('#referBackTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[3, 'desc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: null,
                    render: function (_, __, row) {
                        return escapeHtml(rowLabel(row, ['origin_hospital_name', 'from_hospname', 'hospital_name']));
                    }
                },
                {
                    data: null,
                    render: function (_, __, row) {
                        return escapeHtml(rowLabel(row, ['patient_type_name', 'referback_patient_type']));
                    }
                },
                {
                    data: null,
                    render: function (_, __, row) {
                        return escapeHtml(rowLabel(row, ['reason_name', 'cause_referback_name']));
                    }
                },
                {
                    data: null,
                    className: 'dt-body-right',
                    render: function (_, __, row) {
                        return numberFormat(rowNumber(row, ['refer_back_count', 'refer_count', 'count']));
                    }
                },
                {
                    data: null,
                    className: 'dt-body-right',
                    render: function (_, __, row) {
                        return numberFormat(rowNumber(row, ['patient_count']));
                    }
                },
                {
                    data: null,
                    className: 'dt-body-right',
                    render: function (_, __, row) {
                        return numberFormat(rowNumber(row, ['coordination_count']));
                    }
                },
                {
                    data: null,
                    className: 'dt-body-right',
                    render: function (_, __, row) {
                        return numberFormat(rowNumber(row, ['getback_count']));
                    }
                },
                {
                    data: null,
                    className: 'dt-body-right',
                    render: function (_, __, row) {
                        return numberFormat(rowNumber(row, ['intermediate_care_count']));
                    }
                }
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

    function doughnutOptions(unit) {
        return {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return `${context.label}: ${numberFormat(context.raw)} ${unit}`;
                        }
                    }
                }
            }
        };
    }

    function safeRows(rows) {
        return Array.isArray(rows) ? rows : [];
    }

    function firstAvailable(...values) {
        for (const value of values) {
            if (value !== null && value !== undefined && value !== '') {
                return value;
            }
        }

        return 0;
    }

    function dailyKey(row) {
        return String(
            row && (row.period_sort || row.period_date || row.refer_date || row.date || '')
        ).trim();
    }

    function mergeDailyRows(referRows, referBackRows) {
        const merged = new Map();

        safeRows(referRows).forEach(row => {
            const key = dailyKey(row);
            if (!key) return;

            merged.set(key, {
                ...row,
                refer_back_count: toFloat(row.refer_back_count)
            });
        });

        safeRows(referBackRows).forEach(row => {
            const key = dailyKey(row);
            if (!key) return;

            const referBackCount = rowNumber(row, ['refer_back_count', 'refer_count', 'count']);
            const existing = merged.get(key);

            if (existing) {
                // ถ้า API หลักส่ง refer_back_count มาแล้ว ให้ใช้ค่าหลักเพื่อป้องกันการนับซ้ำ
                if (existing.refer_back_count === 0) {
                    existing.refer_back_count = referBackCount;
                }
                return;
            }

            merged.set(key, {
                period_sort: key,
                period_text: row.period_text || key,
                refer_count: 0,
                patient_count: 0,
                refer_out_count: 0,
                refer_in_count: 0,
                refer_back_count: referBackCount,
                emergency_count: 0,
                normal_count: 0
            });
        });

        return Array.from(merged.values()).sort((a, b) => dailyKey(a).localeCompare(dailyKey(b)));
    }

    function rowLabel(row, keys) {
        for (const key of keys) {
            const value = row && row[key];
            if (value !== null && value !== undefined && String(value).trim() !== '') {
                return String(value).trim();
            }
        }

        return 'ไม่ระบุ';
    }

    function rowNumber(row, keys) {
        for (const key of keys) {
            if (row && row[key] !== null && row[key] !== undefined && row[key] !== '') {
                return toFloat(row[key]);
            }
        }

        return 0;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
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