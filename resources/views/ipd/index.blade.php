@extends('layouts.app')

@section('content')

<link href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css" rel="stylesheet">

<style>
    .ipd-page,
    .ipd-page * {
        box-sizing: border-box;
    }

    .ipd-page {
        padding: 26px;
        background: #f4f7fb;
        min-height: calc(100vh - 60px);
        color: #0f172a;
    }

    .ipd-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .ipd-title {
        margin: 0 0 6px 0;
        font-size: 30px;
        font-weight: 950;
        color: #0f2a5f;
    }

    .ipd-subtitle {
        color: #64748b;
        font-size: 15px;
        line-height: 1.6;
    }

    .ipd-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .ipd-chip {
        border-radius: 999px;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 850;
        color: #1e40af;
        background: #eef4ff;
        border: 1px solid #dbeafe;
        white-space: nowrap;
    }

    .ipd-card {
        background: #ffffff;
        border-radius: 22px;
        border: 1px solid #e8eef8;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
        margin-bottom: 18px;
    }

    .ipd-card-body {
        padding: 20px;
    }

    .ipd-filter-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .ipd-form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 850;
        color: #334155;
    }

    .ipd-input {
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

    .ipd-btn {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 0;
        padding: 0 14px;
        font-size: 14px;
        font-weight: 900;
        cursor: pointer;
    }

    .ipd-btn-primary {
        color: #ffffff;
        background: #1d4ed8;
    }

    .ipd-btn-secondary {
        color: #0f172a;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
    }

    .ipd-updated {
        margin-top: 12px;
        font-size: 13px;
        color: #64748b;
    }

    .ipd-loading {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fff7ed;
        color: #9a3412;
        font-weight: 900;
        margin-bottom: 18px;
    }

    .ipd-error {
        display: none;
        padding: 14px 18px;
        border-radius: 18px;
        background: #fef2f2;
        color: #991b1b;
        font-weight: 800;
        white-space: pre-wrap;
        margin-bottom: 18px;
    }

    .ipd-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    /*
     * แถว KPI ด้านบนมี 7 รายการ
     * เพิ่ม "จำนวนวันนอน" เพื่อใช้คู่กับอัตราการครองเตียง
     */
    .ipd-kpi-grid-top {
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }

    .ipd-kpi {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e8eef8;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        padding: 18px;
        min-height: 118px;
        position: relative;
        overflow: hidden;
    }

    .ipd-kpi:after {
        content: "";
        position: absolute;
        right: -28px;
        top: -28px;
        width: 85px;
        height: 85px;
        border-radius: 999px;
        background: #eff6ff;
    }

    .ipd-kpi-label {
        position: relative;
        z-index: 1;
        font-size: 13px;
        font-weight: 850;
        color: #64748b;
        margin-bottom: 10px;
    }

    .ipd-kpi-value {
        position: relative;
        z-index: 1;
        font-size: 30px;
        line-height: 1;
        font-weight: 950;
        color: #0f172a;
    }

    .ipd-kpi-unit {
        position: relative;
        z-index: 1;
        margin-top: 8px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }

    .ipd-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .ipd-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .ipd-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .ipd-section-title {
        font-size: 18px;
        font-weight: 950;
        color: #0f172a;
        margin-bottom: 4px;
    }

    .ipd-section-subtitle {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 14px;
        line-height: 1.5;
    }

    .ipd-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .ipd-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .ipd-page table.dataTable thead th {
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .ipd-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .ipd-page .dataTables_wrapper .dataTables_filter input,
    .ipd-page .dataTables_wrapper .dataTables_length select {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 5px 8px;
        outline: none;
    }

    .ipd-badge {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 4px 9px;
        font-size: 12px;
        font-weight: 900;
        background: #e0f2fe;
        color: #075985;
    }

    @media (max-width: 1700px) {
        .ipd-kpi-grid-top {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
    }

    @media (max-width: 1400px) {

        .ipd-kpi-grid,
        .ipd-kpi-grid-top {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {

        .ipd-filter-grid,
        .ipd-grid-main,
        .ipd-grid-3,
        .ipd-grid-2 {
            grid-template-columns: 1fr;
        }

        .ipd-header {
            flex-direction: column;
        }

        .ipd-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .ipd-page {
            padding: 14px;
        }

        .ipd-title {
            font-size: 23px;
        }

        .ipd-kpi-grid,
        .ipd-kpi-grid-top {
            grid-template-columns: 1fr 1fr;
        }

        .ipd-kpi-value {
            font-size: 23px;
        }
    }
</style>

<div class="ipd-page mis-page">

    <div class="ipd-header">
        <div>
            <h1 class="ipd-title">Dashboard ผู้ป่วยใน IPD</h1>
            <div class="ipd-subtitle">
                ภาพรวมผู้ป่วยใน Admit / Discharge / กำลังนอน / จำนวนวันนอน / ครองเตียง / LOS / Ward / สิทธิ / แพทย์ / โรคหลัก
            </div>
        </div>

        <div class="ipd-chip-wrap">
            <span class="ipd-chip">IPD Admit</span>
            <span class="ipd-chip">Census</span>
            <span class="ipd-chip">LOS</span>
            <span class="ipd-chip">Patient Days</span>
            <span class="ipd-chip">Ward</span>
            <span class="ipd-chip">Top PDX</span>
        </div>
    </div>

    <div class="ipd-card">
        <div class="ipd-card-body">
            <form id="filterForm" data-ajax-form="true">
                <label for="care_group" style="display:block;margin-bottom:6px;font-weight:600">กลุ่มผู้ป่วยที่แสดงในกราฟและตาราง</label>
                <select id="care_group" class="ipd-input" style="max-width:340px;margin-bottom:16px">
                    <option value="regular" @selected($careGroup === 'regular')>ผู้ป่วยในสามัญ</option>
                    <option value="home" @selected($careGroup === 'home')>HOME WARD</option>
                </select>
                <div class="ipd-filter-grid">
                    <div class="ipd-form-group">
                        <label for="start_date">วันที่เริ่มต้น</label>
                        <input
                            type="date"
                            id="start_date"
                            class="ipd-input thai-datepicker"
                            value="{{ $startDate }}"
                            autocomplete="off">
                    </div>

                    <div class="ipd-form-group">
                        <label for="end_date">วันที่สิ้นสุด</label>
                        <input
                            type="date"
                            id="end_date"
                            class="ipd-input thai-datepicker"
                            value="{{ $endDate }}"
                            autocomplete="off">
                    </div>

                    <div>
                        <button type="submit" class="ipd-btn ipd-btn-primary">โหลดข้อมูล</button>
                    </div>

                    <div>
                        <button type="button" id="todayBtn" class="ipd-btn ipd-btn-secondary">วันนี้</button>
                    </div>

                    <div>
                        <button type="button" id="monthBtn" class="ipd-btn ipd-btn-secondary">เดือนนี้</button>
                    </div>
                </div>
            </form>

            <div class="ipd-updated">
                อัปเดตล่าสุด: <span id="updatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="loadingBox" class="ipd-loading">กำลังโหลดข้อมูล IPD...</div>
    <div id="errorBox" class="ipd-error"></div>

    <div id="cohortComparison" class="ipd-grid-2" aria-label="เปรียบเทียบสถิติสองกลุ่ม"></div>
    <p style="margin:12px 0;color:#64748b">จัดกลุ่มตาม ward ใน ipt: สามัญ {{ config('hospital_flow.inpatient.ward_code', '01') }} / HOME WARD {{ config('hospital_flow.inpatient.home_ward_code', '04') }} · ไม่รวม ward อื่นหรือไม่ระบุ · ใช้ ward ที่บันทึกในปัจจุบัน ไม่ใช่ประวัติการย้าย ward</p>
    <div id="cohortDetails" hidden>
    <h2 id="cohortTitle" style="margin:14px 0;font-size:20px"></h2>
    <div class="ipd-kpi-grid ipd-kpi-grid-top">
        <div class="ipd-kpi">
            <div class="ipd-kpi-label">กำลังนอน</div>
            <div id="currentAdmitCount" class="ipd-kpi-value">0</div>
            <div id="currentPatientCount" class="ipd-kpi-unit">0 คน</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">จำนวนเตียง</div>
            <div id="totalBeds" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">เตียงทั้งหมด</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">จำนวนวันนอน</div>
            <div id="patientDays" class="ipd-kpi-value">0</div>
            <div id="patientDaysDetail" class="ipd-kpi-unit">วันนอนรวมในช่วงที่เลือก</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">ครองเตียง</div>
            <div id="bedOccupancy" class="ipd-kpi-value">0%</div>
            <div id="bedOccupancyDetail" class="ipd-kpi-unit">วันนอน / (จำนวนเตียง × จำนวนวัน)</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">Admit ในช่วง</div>
            <div id="admitCount" class="ipd-kpi-value">0</div>
            <div id="admitPatientCount" class="ipd-kpi-unit">0 คน</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">Discharge ในช่วง</div>
            <div id="dischargeCount" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">จำหน่ายผู้ป่วย</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">LOS เฉลี่ย</div>
            <div id="avgLos" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">วัน จากผู้ป่วยที่จำหน่าย</div>
        </div>
    </div>

    <div class="ipd-kpi-grid">
        <div class="ipd-kpi">
            <div class="ipd-kpi-label">LOS สูงสุดกำลังนอน</div>
            <div id="maxLosCurrent" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">วัน</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">ชาย</div>
            <div id="maleCount" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">HN Admit ในช่วง</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">หญิง</div>
            <div id="femaleCount" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">HN Admit ในช่วง</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">อายุเฉลี่ย</div>
            <div id="avgAge" class="ipd-kpi-value">0</div>
            <div class="ipd-kpi-unit">ปี</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">Admit แรก</div>
            <div id="firstAdmitTime" class="ipd-kpi-value" style="font-size:22px;">-</div>
            <div class="ipd-kpi-unit">เวลารับ Admit แรกในช่วง</div>
        </div>

        <div class="ipd-kpi">
            <div class="ipd-kpi-label">Admit ล่าสุด</div>
            <div id="lastAdmitTime" class="ipd-kpi-value" style="font-size:22px;">-</div>
            <div class="ipd-kpi-unit">เวลารับ Admit ล่าสุดในช่วง</div>
        </div>
    </div>

    <div class="ipd-grid-main">
        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">Admit / Discharge / กำลังนอน รายวัน</div>
                <div class="ipd-section-subtitle">แสดงจำนวนรับใหม่ จำหน่าย และผู้ป่วยกำลังนอน ณ สิ้นวัน</div>
                <canvas id="dailyChart" height="105"></canvas>
            </div>
        </div>

        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">ผู้ป่วยกำลังนอนแยกตาม Ward</div>
                <div class="ipd-section-subtitle">เรียงตามจำนวนกำลังนอน ณ วันสิ้นสุด</div>
                <canvas id="wardCurrentChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="ipd-grid-3">
        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">Admit แยกตาม Ward</div>
                <canvas id="wardAdmitChart" height="210"></canvas>
            </div>
        </div>

        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">Admit แยกตามแพทย์</div>
                <canvas id="doctorChart" height="210"></canvas>
            </div>
        </div>

        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">สิทธิการรักษา</div>
                <canvas id="pttypeChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="ipd-grid-2">
        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">กลุ่มอายุ Admit</div>
                <canvas id="ageGroupChart" height="160"></canvas>
            </div>
        </div>

        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">10 อันดับโรคหลัก PDX ผู้ป่วยใน</div>
                <div class="ipd-table-wrap">
                    <table id="dxTable" class="display nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>ICD10</th>
                                <th>ชื่อโรค</th>
                                <th>Admit</th>
                                <th>คน</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="ipd-grid-2">
        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">ตารางสรุปรายวัน</div>
                <div class="ipd-table-wrap">
                    <table id="dailyTable" class="display nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>sort</th>
                                <th>วันที่</th>
                                <th>Admit</th>
                                <th>คน Admit</th>
                                <th>Discharge</th>
                                <th>กำลังนอน</th>
                                <th>คนกำลังนอน</th>
                                <th>ชาย</th>
                                <th>หญิง</th>
                                <th>LOS เฉลี่ย</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>

        <div class="ipd-card">
            <div class="ipd-card-body">
                <div class="ipd-section-title">ตารางสรุป Ward</div>
                <div class="ipd-table-wrap">
                    <table id="wardTable" class="display nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>Ward</th>
                                <th>กำลังนอน</th>
                                <th>คน</th>
                                <th>Admit</th>
                                <th>Discharge</th>
                                <th>LOS เฉลี่ยกำลังนอน</th>
                            </tr>
                        </thead>
                    </table>
                </div>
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
    const dataUrl = "{{ route('ipd.data') }}";

    let requestSequence = 0;
    let activeRequest = null;
    let dailyChart = null;
    let wardCurrentChart = null;
    let wardAdmitChart = null;
    let doctorChart = null;
    let pttypeChart = null;
    let ageGroupChart = null;

    let dailyTable = null;
    let wardTable = null;
    let dxTable = null;

    document.addEventListener('DOMContentLoaded', function() {
        loadDashboard();
        document.getElementById('care_group').addEventListener('change', loadDashboard);

        document.getElementById('filterForm').addEventListener('submit', function(e) {
            e.preventDefault();
            loadDashboard();
        });

        document.getElementById('todayBtn').addEventListener('click', function() {
            const today = localDateString(new Date());
            document.getElementById('start_date').value = today;
            document.getElementById('end_date').value = today;
            loadDashboard();
        });

        document.getElementById('monthBtn').addEventListener('click', function() {
            const now = new Date();
            const y = now.getFullYear();
            const m = now.getMonth();
            const first = new Date(y, m, 1);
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
        const sequence = ++requestSequence;
        if (activeRequest) activeRequest.abort();
        activeRequest = new AbortController();
        document.getElementById('cohortDetails').hidden = true;
        document.getElementById('cohortComparison').replaceChildren();
        showLoading(true);
        showError(null);

        const startDate = document.getElementById('start_date').value;
        const endDate = document.getElementById('end_date').value;
        const group = document.getElementById('care_group').value;
        const url = `${dataUrl}?start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}&care_group=${encodeURIComponent(group)}`;

        try {
            const response = await fetch(url, {
                method: 'GET',
                signal: activeRequest.signal,
                headers: {
                    'Accept': 'application/json'
                }
            });

            const json = await response.json();

            if (!response.ok || !json.ok) {
                throw new Error(json.error || json.message || 'โหลดข้อมูล IPD ไม่สำเร็จ');
            }

            if (sequence !== requestSequence) return;
            renderComparison(json.groups);
            setText('cohortTitle', `รายละเอียด: ${json.filters.care_group_label}`);
            document.getElementById('cohortDetails').hidden = false;
            renderSummary(json.summary, json.filters);
            renderCharts(json);
            renderTables(json);
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== requestSequence) return;
            document.getElementById('cohortDetails').hidden = true;
            document.getElementById('cohortComparison').replaceChildren();
            showError(error.message || 'เกิดข้อผิดพลาดในการโหลดข้อมูล IPD');
        } finally {
            if (sequence === requestSequence) showLoading(false);
        }
    }

    function renderComparison(groups) {
        const container = document.getElementById('cohortComparison');
        container.replaceChildren();
        for (const key of ['regular', 'home']) {
            const group = groups[key], summary = group.summary;
            const card = document.createElement('section');
            card.className = 'ipd-card';
            const body = document.createElement('div'); body.className = 'ipd-card-body';
            const title = document.createElement('h2'); title.style.fontSize = '19px'; title.textContent = group.label;
            body.appendChild(title);
            for (const [label, field, unit] of [['คงอยู่ ณ วันสิ้นสุด', 'current_admit_count', 'ราย'], ['รับใหม่ในช่วง', 'admit_count', 'ครั้ง'], ['ผู้รับใหม่ไม่ซ้ำ', 'admit_patient_count', 'คน'], ['จำหน่ายในช่วง', 'discharge_count', 'ครั้ง'], ['วันนอนในช่วง', 'patient_days', 'วัน']]) {
                const line = document.createElement('div'); line.style.cssText = 'display:flex;justify-content:space-between;gap:12px;padding:7px 0;border-bottom:1px solid #eef2f7';
                const text = document.createElement('span'); text.textContent = label;
                const value = document.createElement('strong'); value.textContent = `${numberFormat(summary[field])} ${unit}`;
                line.append(text, value); body.appendChild(line);
            }
            const note = document.createElement('p'); note.style.cssText = 'color:#64748b;font-size:12px;margin-top:12px';
            note.textContent = key === 'regular' ? `ครองเตียง ${percentFormat(summary.bed_occupancy_percent)} · ฐาน ${summary.total_beds} เตียง` : 'HOME WARD แยกจากเตียงในโรงพยาบาล ไม่ใช้ฐาน 30 เตียงคิดครองเตียง';
            body.appendChild(note); card.appendChild(body); container.appendChild(card);
        }
    }

    function renderSummary(summary, filters) {
        setText('updatedAt', filters.updated_at || '-');

        setText('currentAdmitCount', numberFormat(summary.current_admit_count));
        setText('currentPatientCount', `${numberFormat(summary.current_patient_count)} คน`);

        const totalBeds = toFloat(summary.total_beds);
        const patientDays = toFloat(summary.patient_days);
        const periodDays = toFloat(summary.period_days);
        const availableBedDays = toFloat(summary.available_bed_days) || (totalBeds * periodDays);

        setText('totalBeds', summary.total_beds === null ? '—' : numberFormat(totalBeds));
        setText('patientDays', numberFormat(patientDays));
        setText(
            'patientDaysDetail',
            periodDays > 0 ?
            `รวม ${numberFormat(periodDays)} วันในช่วงที่เลือก` :
            'วันนอนรวมในช่วงที่เลือก'
        );

        setText('bedOccupancy', summary.bed_occupancy_percent === null ? '—' : percentFormat(summary.bed_occupancy_percent));
        setText(
            'bedOccupancyDetail',
            availableBedDays > 0 ?
            `วันนอน ${numberFormat(patientDays)} / ${numberFormat(availableBedDays)} เตียง-วัน` :
            'HOME WARD ไม่ใช้ฐานเตียงในโรงพยาบาล'
        );

        setText('admitCount', numberFormat(summary.admit_count));
        setText('admitPatientCount', `${numberFormat(summary.admit_patient_count)} คน`);

        setText('dischargeCount', numberFormat(summary.discharge_count));
        setText('avgLos', numberFormat(summary.avg_los_discharged));
        setText('maxLosCurrent', numberFormat(summary.max_los_current));

        setText('maleCount', numberFormat(summary.male_count));
        setText('femaleCount', numberFormat(summary.female_count));
        setText('avgAge', numberFormat(summary.avg_age));

        setText('firstAdmitTime', summary.first_admit_time || '-');
        setText('lastAdmitTime', summary.last_admit_time || '-');
    }

    function renderCharts(json) {
        renderDailyChart(json.daily);
        renderWardCurrentChart(json.wards);
        renderWardAdmitChart(json.wards);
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
                datasets: [{
                        label: 'Admit',
                        data: rows.map(row => toFloat(row.admit_count)),
                        tension: 0.35,
                        borderWidth: 4
                    },
                    {
                        label: 'Discharge',
                        data: rows.map(row => toFloat(row.discharge_count)),
                        tension: 0.35
                    },
                    {
                        label: 'กำลังนอน',
                        data: rows.map(row => toFloat(row.current_admit_count)),
                        tension: 0.35
                    }
                ]
            },
            options: chartLineOptions('จำนวน')
        });
    }

    function renderWardCurrentChart(rows) {
        const ctx = document.getElementById('wardCurrentChart');

        if (wardCurrentChart) {
            wardCurrentChart.destroy();
        }

        wardCurrentChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.ward_name),
                datasets: [{
                    label: 'กำลังนอน',
                    data: rows.map(row => toFloat(row.current_admit_count))
                }]
            },
            options: chartBarOptions('จำนวน')
        });
    }

    function renderWardAdmitChart(rows) {
        const ctx = document.getElementById('wardAdmitChart');

        if (wardAdmitChart) {
            wardAdmitChart.destroy();
        }

        wardAdmitChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.ward_name),
                datasets: [{
                    label: 'Admit',
                    data: rows.map(row => toFloat(row.admit_count))
                }]
            },
            options: chartBarOptions('Admit')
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
                datasets: [{
                    label: 'Admit',
                    data: rows.map(row => toFloat(row.admit_count))
                }]
            },
            options: chartBarOptions('Admit')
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
                datasets: [{
                    data: rows.map(row => toFloat(row.admit_count))
                }]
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
                datasets: [{
                    label: 'Admit',
                    data: rows.map(row => toFloat(row.admit_count))
                }]
            },
            options: chartBarOptions('Admit')
        });
    }

    function renderTables(json) {
        renderDailyTable(json.daily);
        renderWardTable(json.wards);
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
            order: [
                [0, 'asc']
            ],
            language: thaiDataTableLanguage(),
            columns: [{
                    data: 'period_sort',
                    visible: false
                },
                {
                    data: 'period_text'
                },
                {
                    data: 'admit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'admit_patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'discharge_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'current_admit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'current_patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'male_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'female_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'avg_los_discharged',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function renderWardTable(rows) {
        if (wardTable) {
            wardTable.clear().rows.add(rows).draw();
            return;
        }

        wardTable = $('#wardTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [
                [1, 'desc']
            ],
            language: thaiDataTableLanguage(),
            columns: [{
                    data: 'ward_name'
                },
                {
                    data: 'current_admit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'current_patient_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'admit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'discharge_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'avg_los_current',
                    className: 'dt-body-right',
                    render: numberRender
                }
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
            order: [
                [2, 'desc']
            ],
            language: thaiDataTableLanguage(),
            columns: [{
                    data: 'icd10',
                    render: function(data) {
                        return `<span class="ipd-badge">${data}</span>`;
                    }
                },
                {
                    data: 'dx_name'
                },
                {
                    data: 'admit_count',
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
                        label: function(context) {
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
                        label: function(context) {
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
                        label: function(context) {
                            return `${context.label}: ${numberFormat(context.raw)} admit`;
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

    function percentFormat(value) {
        return numberFormat(value) + '%';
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