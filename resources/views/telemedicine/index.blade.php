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
    .tele-page,
    .tele-page * {
        box-sizing: border-box;
    }

    .tele-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .tele-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        margin-bottom: 20px;
    }

    .tele-title {
        margin: 0 0 6px;
        color: #0f2a5f;
        font-size: 30px;
        font-weight: 950;
    }

    .tele-subtitle {
        color: #64748b;
        font-size: 15px;
        line-height: 1.65;
    }

    .tele-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .tele-chip {
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 850;
        white-space: nowrap;
    }

    .tele-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .tele-card-body {
        padding: 20px;
    }

    .tele-filter-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .tele-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .tele-input {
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

    .tele-btn {
        width: 100%;
        height: 42px;
        border: 1px solid transparent;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .tele-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .tele-btn-secondary {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .tele-updated {
        margin-top: 12px;
        color: #64748b;
        font-size: 13px;
    }

    .tele-loading {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        background: #eff6ff;
        color: #1d4ed8;
        font-weight: 850;
    }

    .tele-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        background: #fef2f2;
        color: #b91c1c;
        font-weight: 850;
        white-space: pre-wrap;
    }

    .tele-kpi-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .tele-kpi {
        position: relative;
        min-height: 118px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .tele-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 50%;
        background: #eff6ff;
        content: "";
    }

    .tele-kpi-label,
    .tele-kpi-value,
    .tele-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .tele-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .tele-kpi-value {
        color: #0f172a;
        font-size: 30px;
        font-weight: 950;
        line-height: 1;
    }

    .tele-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
    }

    .tele-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .tele-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .tele-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .tele-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.5;
    }

    .tele-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .tele-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .tele-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .tele-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .tele-page .dataTables_wrapper .dataTables_filter input,
    .tele-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    @media (max-width: 1450px) {
        .tele-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .tele-header,
        .tele-grid-main,
        .tele-grid-2,
        .tele-filter-grid {
            grid-template-columns: 1fr;
        }

        .tele-header {
            display: flex;
            flex-direction: column;
        }

        .tele-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .tele-page {
            padding: 14px;
        }

        .tele-title {
            font-size: 24px;
        }

        .tele-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .tele-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="tele-page mis-page">
    <div class="tele-header">
        <div>
            <h1 class="tele-title">รายงาน Telemedicine</h1>

            <div class="tele-subtitle">
                รายงานข้อมูลเชิงสถิติการให้บริการ Telemedicine และการส่งยากลับบ้าน
                ไม่มีการแสดงชื่อ เลข HN เบอร์โทร หรือข้อมูลรายบุคคล
            </div>
        </div>

        <div class="tele-chip-wrap">
            <span class="tele-chip">Telemedicine</span>
            <span class="tele-chip">สถิติผู้รับบริการ</span>
            <span class="tele-chip">ส่งยากลับบ้าน</span>
            <span class="tele-chip">แผนก</span>
            <span class="tele-chip">สิทธิการรักษา</span>
        </div>
    </div>

    <div class="tele-card">
        <div class="tele-card-body">
            <form id="teleFilterForm">
                <div class="tele-filter-grid">
                    <div class="tele-form-group">
                        <label for="tele_start_date">วันที่เริ่มต้น</label>
                        <input
                            id="tele_start_date"
                            class="tele-input"
                            type="date"
                            value="{{ $startDate }}"
                        >
                    </div>

                    <div class="tele-form-group">
                        <label for="tele_end_date">วันที่สิ้นสุด</label>
                        <input
                            id="tele_end_date"
                            class="tele-input"
                            type="date"
                            value="{{ $endDate }}"
                        >
                    </div>

                    <div>
                        <button class="tele-btn tele-btn-primary" type="submit">
                            โหลดข้อมูล
                        </button>
                    </div>

                    <div>
                        <button
                            id="teleTodayBtn"
                            class="tele-btn tele-btn-secondary"
                            type="button"
                        >
                            วันนี้
                        </button>
                    </div>

                    <div>
                        <button
                            id="teleMonthBtn"
                            class="tele-btn tele-btn-secondary"
                            type="button"
                        >
                            เดือนนี้
                        </button>
                    </div>
                </div>
            </form>

            <div class="tele-updated">
                อัปเดตล่าสุด:
                <span id="teleUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="teleLoadingBox" class="tele-loading">
        กำลังโหลดข้อมูล Telemedicine...
    </div>

    <div id="teleErrorBox" class="tele-error"></div>

    <div class="tele-kpi-grid">
        <div class="tele-kpi">
            <div class="tele-kpi-label">ยอดรับบริการ</div>
            <div id="teleVisitCount" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">จำนวน Visit Telemedicine</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">ผู้รับบริการไม่ซ้ำ</div>
            <div id="telePatientCount" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">นับผู้รับบริการแบบไม่ซ้ำ</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">ผู้รับบริการใหม่</div>
            <div id="teleNewPatientCount" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">รับบริการครั้งแรกในช่วงที่เลือก</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">บริการวันนี้</div>
            <div id="teleTodayVisitCount" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">ยอดบริการในวันปัจจุบัน</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">อายุเฉลี่ย</div>
            <div id="teleAvgAge" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">ปี</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">เวลาให้บริการ</div>
            <div id="teleFirstVisitTime" class="tele-kpi-value" style="font-size: 21px;">-</div>
            <div id="teleLastVisitTime" class="tele-kpi-unit">ถึง -</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">ส่งยากลับบ้าน</div>
            <div id="teleHomeDeliveryVisitCount" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">จำนวน Visit ที่พบรหัสยา 3000261</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">ผู้รับบริการส่งยากลับบ้าน</div>
            <div id="teleHomeDeliveryPatientCount" class="tele-kpi-value">0</div>
            <div class="tele-kpi-unit">นับผู้รับบริการแบบไม่ซ้ำ</div>
        </div>

        <div class="tele-kpi">
            <div class="tele-kpi-label">อัตราส่งยากลับบ้าน</div>
            <div id="teleHomeDeliveryRate" class="tele-kpi-value">0%</div>
            <div class="tele-kpi-unit">เทียบกับ Visit Telemedicine ทั้งหมด</div>
        </div>
    </div>

    <div class="tele-grid-main">
        <div class="tele-card">
            <div class="tele-card-body">
                <div class="tele-section-title">แนวโน้มยอด Telemedicine รายวัน</div>
                <div class="tele-section-subtitle">
                    จำนวน Visit ผู้รับบริการไม่ซ้ำ ผู้รับบริการใหม่ และ Visit ที่ส่งยากลับบ้านในแต่ละวัน
                </div>
                <canvas id="teleDailyChart" height="105"></canvas>
            </div>
        </div>

        <div class="tele-card">
            <div class="tele-card-body">
                <div class="tele-section-title">สัดส่วนการส่งยากลับบ้าน</div>
                <div class="tele-section-subtitle">
                    เปรียบเทียบ Visit ที่ส่งยากลับบ้านกับ Visit ที่ไม่พบรายการส่งยา
                </div>
                <canvas id="teleHomeDeliveryChart" height="210"></canvas>
            </div>
        </div>
    </div>

    <div class="tele-grid-2">
        <div class="tele-card">
            <div class="tele-card-body">
                <div class="tele-section-title">10 อันดับแผนก</div>
                <div class="tele-section-subtitle">
                    แผนกที่มีจำนวน Visit Telemedicine สูงสุด
                </div>
                <canvas id="teleDepartmentChart" height="220"></canvas>
            </div>
        </div>

        <div class="tele-card">
            <div class="tele-card-body">
                <div class="tele-section-title">สิทธิการรักษา</div>
                <div class="tele-section-subtitle">
                    สรุปจำนวน Visit Telemedicine แยกตามสิทธิการรักษา
                </div>
                <canvas id="telePttypeChart" height="220"></canvas>
            </div>
        </div>
    </div>

    <div class="tele-grid-2">
        <div class="tele-card">
            <div class="tele-card-body">
                <div class="tele-section-title">ตารางยอดบริการรายวัน</div>
                <div class="tele-section-subtitle">
                    สถิติรวมรายวัน โดยไม่แสดงข้อมูลรายบุคคล
                </div>

                <div class="tele-table-wrap">
                    <table id="teleDailyTable" class="display nowrap" style="width: 100%;">
                        <thead>
                            <tr>
                                <th>sort</th>
                                <th>วันที่</th>
                                <th>Visit</th>
                                <th>ผู้รับบริการ</th>
                                <th>ผู้รับบริการใหม่</th>
                                <th>ส่งยากลับบ้าน</th>
                                <th>อัตราส่งยา</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>

        <div class="tele-card">
            <div class="tele-card-body">
                <div class="tele-section-title">ตารางแผนก</div>
                <div class="tele-section-subtitle">
                    สถิติการให้บริการและการส่งยากลับบ้านแยกตามแผนก
                </div>

                <div class="tele-table-wrap">
                    <table id="teleDepartmentTable" class="display nowrap" style="width: 100%;">
                        <thead>
                            <tr>
                                <th>แผนก</th>
                                <th>Visit</th>
                                <th>ผู้รับบริการ</th>
                                <th>ส่งยากลับบ้าน</th>
                                <th>อัตราส่งยา</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="tele-card">
        <div class="tele-card-body">
            <div class="tele-section-title">ตารางสิทธิการรักษา</div>
            <div class="tele-section-subtitle">
                สถิติการให้บริการและการส่งยากลับบ้านแยกตามสิทธิการรักษา
            </div>

            <div class="tele-table-wrap">
                <table id="telePttypeTable" class="display nowrap" style="width: 100%;">
                    <thead>
                        <tr>
                            <th>สิทธิการรักษา</th>
                            <th>Visit</th>
                            <th>ผู้รับบริการ</th>
                            <th>ส่งยากลับบ้าน</th>
                            <th>อัตราส่งยา</th>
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
    const teleDataUrl = "{{ route('telemedicine.data') }}";

    let teleDailyChart = null;
    let teleHomeDeliveryChart = null;
    let teleDepartmentChart = null;
    let telePttypeChart = null;

    let teleDailyTable = null;
    let teleDepartmentTable = null;
    let telePttypeTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadTelemedicineDashboard();

        document.getElementById('teleFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadTelemedicineDashboard();
            });

        document.getElementById('teleTodayBtn')
            .addEventListener('click', function () {
                const today = getLocalDateString(new Date());

                document.getElementById('tele_start_date').value = today;
                document.getElementById('tele_end_date').value = today;

                loadTelemedicineDashboard();
            });

        document.getElementById('teleMonthBtn')
            .addEventListener('click', function () {
                const now = new Date();
                const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);

                document.getElementById('tele_start_date').value =
                    getLocalDateString(firstDay);

                document.getElementById('tele_end_date').value =
                    getLocalDateString(now);

                loadTelemedicineDashboard();
            });
    });

    function getLocalDateString(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');

        return `${year}-${month}-${day}`;
    }

    async function loadTelemedicineDashboard() {
        setTeleLoading(true);
        showTeleError(null);

        const startDate = document.getElementById('tele_start_date').value;
        const endDate = document.getElementById('tele_end_date').value;

        const requestUrl =
            `${teleDataUrl}?start_date=${encodeURIComponent(startDate)}` +
            `&end_date=${encodeURIComponent(endDate)}`;

        try {
            const response = await fetch(requestUrl, {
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
                    'ไม่สามารถโหลดข้อมูล Telemedicine ได้'
                );
            }

            renderTeleSummary(json.summary || {}, json.filters || {});
            renderTeleCharts(json);
            renderTeleTables(json);
        } catch (error) {
            console.error(error);

            showTeleError(
                error.message ||
                'เกิดข้อผิดพลาดในการโหลดข้อมูล Telemedicine'
            );
        } finally {
            setTeleLoading(false);
        }
    }

    function renderTeleSummary(summary, filters) {
        setTeleText('teleUpdatedAt', filters.updated_at || '-');
        setTeleText('teleVisitCount', formatTeleNumber(summary.visit_count));
        setTeleText('telePatientCount', formatTeleNumber(summary.patient_count));
        setTeleText(
            'teleNewPatientCount',
            formatTeleNumber(summary.new_patient_count)
        );
        setTeleText(
            'teleTodayVisitCount',
            formatTeleNumber(summary.today_visit_count)
        );
        setTeleText('teleAvgAge', formatTeleNumber(summary.avg_age));
        setTeleText('teleFirstVisitTime', summary.first_visit_time || '-');
        setTeleText(
            'teleLastVisitTime',
            `ถึง ${summary.last_visit_time || '-'}`
        );
        setTeleText(
            'teleHomeDeliveryVisitCount',
            formatTeleNumber(summary.home_delivery_visit_count)
        );
        setTeleText(
            'teleHomeDeliveryPatientCount',
            formatTeleNumber(summary.home_delivery_patient_count)
        );
        setTeleText(
            'teleHomeDeliveryRate',
            `${formatTeleNumber(summary.home_delivery_rate)}%`
        );
    }

    function renderTeleCharts(json) {
        renderTeleDailyChart(json.daily || []);
        renderTeleHomeDeliveryChart(json.summary || {});
        renderTeleDepartmentChart(json.departments || []);
        renderTelePttypeChart(json.pttypes || []);
    }

    function renderTeleDailyChart(rows) {
        const canvas = document.getElementById('teleDailyChart');

        if (teleDailyChart) {
            teleDailyChart.destroy();
        }

        teleDailyChart = new Chart(canvas, {
            type: 'line',
            data: {
                labels: rows.map(row => row.period_text),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toTeleNumber(row.visit_count)),
                        borderWidth: 3,
                        tension: 0.35
                    },
                    {
                        label: 'ผู้รับบริการ',
                        data: rows.map(row => toTeleNumber(row.patient_count)),
                        borderWidth: 2,
                        tension: 0.35
                    },
                    {
                        label: 'ผู้รับบริการใหม่',
                        data: rows.map(row => toTeleNumber(row.new_patient_count)),
                        borderWidth: 2,
                        tension: 0.35
                    },
                    {
                        label: 'ส่งยากลับบ้าน',
                        data: rows.map(row =>
                            toTeleNumber(row.home_delivery_visit_count)
                        ),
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

    function renderTeleHomeDeliveryChart(summary) {
        const canvas = document.getElementById('teleHomeDeliveryChart');

        if (teleHomeDeliveryChart) {
            teleHomeDeliveryChart.destroy();
        }

        const visitCount = toTeleNumber(summary.visit_count);
        const homeDeliveryVisitCount = toTeleNumber(
            summary.home_delivery_visit_count
        );
        const noHomeDeliveryVisitCount = Math.max(
            visitCount - homeDeliveryVisitCount,
            0
        );

        teleHomeDeliveryChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: [
                    'ส่งยากลับบ้าน',
                    'ไม่พบรายการส่งยา'
                ],
                datasets: [
                    {
                        data: [
                            homeDeliveryVisitCount,
                            noHomeDeliveryVisitCount
                        ]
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

    function renderTeleDepartmentChart(rows) {
        const canvas = document.getElementById('teleDepartmentChart');

        if (teleDepartmentChart) {
            teleDepartmentChart.destroy();
        }

        teleDepartmentChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(row => row.department_name),
                datasets: [
                    {
                        label: 'Visit',
                        data: rows.map(row => toTeleNumber(row.visit_count))
                    },
                    {
                        label: 'ส่งยากลับบ้าน',
                        data: rows.map(row =>
                            toTeleNumber(row.home_delivery_visit_count)
                        )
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

    function renderTelePttypeChart(rows) {
        const canvas = document.getElementById('telePttypeChart');

        if (telePttypeChart) {
            telePttypeChart.destroy();
        }

        telePttypeChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: rows.map(row => row.pttype_name),
                datasets: [
                    {
                        data: rows.map(row => toTeleNumber(row.visit_count))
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

    function renderTeleTables(json) {
        renderTeleDailyTable(json.daily || []);
        renderTeleDepartmentTable(json.departments || []);
        renderTelePttypeTable(json.pttypes || []);
    }

    function renderTeleDailyTable(rows) {
        if (teleDailyTable) {
            teleDailyTable.clear().rows.add(rows).draw();
            return;
        }

        teleDailyTable = $('#teleDailyTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[0, 'asc']],
            language: teleDataTableLanguage(),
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
                    render: teleNumberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'new_patient_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'home_delivery_visit_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'home_delivery_rate',
                    className: 'dt-body-right',
                    render: telePercentRender
                }
            ]
        });
    }

    function renderTeleDepartmentTable(rows) {
        if (teleDepartmentTable) {
            teleDepartmentTable.clear().rows.add(rows).draw();
            return;
        }

        teleDepartmentTable = $('#teleDepartmentTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[1, 'desc']],
            language: teleDataTableLanguage(),
            columns: [
                {
                    data: 'department_name'
                },
                {
                    data: 'visit_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'home_delivery_visit_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'home_delivery_rate',
                    className: 'dt-body-right',
                    render: telePercentRender
                }
            ]
        });
    }

    function renderTelePttypeTable(rows) {
        if (telePttypeTable) {
            telePttypeTable.clear().rows.add(rows).draw();
            return;
        }

        telePttypeTable = $('#telePttypeTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 10,
            order: [[1, 'desc']],
            language: teleDataTableLanguage(),
            columns: [
                {
                    data: 'pttype_name'
                },
                {
                    data: 'visit_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'patient_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'home_delivery_visit_count',
                    className: 'dt-body-right',
                    render: teleNumberRender
                },
                {
                    data: 'home_delivery_rate',
                    className: 'dt-body-right',
                    render: telePercentRender
                }
            ]
        });
    }

    function setTeleLoading(show) {
        document.getElementById('teleLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showTeleError(message) {
        const errorBox = document.getElementById('teleErrorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    function setTeleText(id, value) {
        const element = document.getElementById(id);

        if (element) {
            element.textContent = value;
        }
    }

    function toTeleNumber(value) {
        const number = Number(value);

        return Number.isFinite(number) ? number : 0;
    }

    function formatTeleNumber(value) {
        return toTeleNumber(value).toLocaleString('th-TH', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    }

    function teleNumberRender(value) {
        return formatTeleNumber(value);
    }

    function telePercentRender(value) {
        return `${formatTeleNumber(value)}%`;
    }

    function teleDataTableLanguage() {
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
