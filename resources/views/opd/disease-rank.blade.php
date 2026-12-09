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
    .opd-rank-page,
    .opd-rank-page * {
        box-sizing: border-box;
    }

    .opd-rank-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .opd-rank-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-rank-title {
        margin: 0 0 6px;
        color: #0f2a5f;
        font-size: 30px;
        font-weight: 950;
    }

    .opd-rank-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.65;
    }

    .opd-rank-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .opd-rank-chip {
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 850;
        white-space: nowrap;
    }

    .opd-rank-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .opd-rank-card-body {
        padding: 20px;
    }

    .opd-rank-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .opd-rank-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .opd-rank-input {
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

    .opd-rank-btn {
        width: 100%;
        height: 42px;
        border: 1px solid transparent;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .opd-rank-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .opd-rank-btn-secondary {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .opd-rank-updated {
        margin-top: 12px;
        color: #64748b;
        font-size: 13px;
    }

    .opd-rank-loading,
    .opd-rank-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        font-weight: 850;
    }

    .opd-rank-loading {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .opd-rank-error {
        background: #fef2f2;
        color: #b91c1c;
        white-space: pre-wrap;
    }

    .opd-rank-kpi-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .opd-rank-kpi {
        position: relative;
        min-height: 120px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .opd-rank-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 50%;
        background: #eff6ff;
        content: "";
    }

    .opd-rank-kpi-label,
    .opd-rank-kpi-value,
    .opd-rank-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .opd-rank-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .opd-rank-kpi-value {
        color: #0f172a;
        font-size: 29px;
        font-weight: 950;
        line-height: 1;
    }

    .opd-rank-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .opd-rank-grid-main {
        display: grid;
        grid-template-columns: 1.25fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-rank-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .opd-rank-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    .opd-rank-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .opd-rank-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .opd-rank-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .opd-rank-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .opd-rank-page .dataTables_wrapper .dataTables_filter input,
    .opd-rank-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    .opd-rank-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 32px;
        padding: 4px 8px;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 900;
    }

    .opd-rank-number {
        color: #0f2a5f;
        font-size: 20px;
        font-weight: 950;
    }

    @media (max-width: 1400px) {
        .opd-rank-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .opd-rank-header,
        .opd-rank-filter-grid,
        .opd-rank-grid-main {
            grid-template-columns: 1fr;
        }

        .opd-rank-header {
            display: flex;
            flex-direction: column;
        }

        .opd-rank-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .opd-rank-page {
            padding: 14px;
        }

        .opd-rank-title {
            font-size: 24px;
        }

        .opd-rank-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .opd-rank-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="opd-rank-page mis-page">
    <div class="opd-rank-header">
        <div>
            <h1 class="opd-rank-title">อันดับกลุ่มโรค OPD</h1>

            <div class="opd-rank-subtitle">
                สรุปกลุ่มโรคผู้ป่วยนอกจาก PDX ใน vn_stat
                ตามการจัดกลุ่มโรค 299 กลุ่ม โดยแสดงข้อมูลเชิงสถิติเท่านั้น
            </div>
        </div>

        <div class="opd-rank-chip-wrap">
            <span class="opd-rank-chip">OPD</span>
            <span class="opd-rank-chip">PDX</span>
            <span class="opd-rank-chip">299 กลุ่มโรค</span>
            <span class="opd-rank-chip">เชิงสถิติ</span>
        </div>
    </div>

    <div class="opd-rank-card">
        <div class="opd-rank-card-body">
            <form id="opdRankFilterForm">
                <div class="opd-rank-filter-grid">
                    <div class="opd-rank-form-group">
                        <label for="opdRankStartDate">วันที่เริ่มต้น</label>
                        <input
                            id="opdRankStartDate"
                            class="opd-rank-input"
                            type="date"
                            value="{{ $startDate }}"
                        >
                    </div>

                    <div class="opd-rank-form-group">
                        <label for="opdRankEndDate">วันที่สิ้นสุด</label>
                        <input
                            id="opdRankEndDate"
                            class="opd-rank-input"
                            type="date"
                            value="{{ $endDate }}"
                        >
                    </div>

                    <div class="opd-rank-form-group">
                        <label for="opdRankBy">เรียงอันดับตาม</label>
                        <select id="opdRankBy" class="opd-rank-input">
                            <option value="visit">จำนวนครั้งรับบริการ</option>
                            <option value="person">จำนวนคน</option>
                        </select>
                    </div>

                    <div>
                        <button
                            class="opd-rank-btn opd-rank-btn-primary"
                            type="submit"
                        >
                            โหลดรายงาน
                        </button>
                    </div>

                    <div>
                        <button
                            id="opdRankTodayBtn"
                            class="opd-rank-btn opd-rank-btn-secondary"
                            type="button"
                        >
                            วันนี้
                        </button>
                    </div>

                    <div>
                        <button
                            id="opdRankMonthBtn"
                            class="opd-rank-btn opd-rank-btn-secondary"
                            type="button"
                        >
                            เดือนนี้
                        </button>
                    </div>

                    <div>
                        <button
                            id="opdRankFiscalBtn"
                            class="opd-rank-btn opd-rank-btn-secondary"
                            type="button"
                        >
                            ปีงบประมาณนี้
                        </button>
                    </div>
                </div>
            </form>

            <div class="opd-rank-updated">
                อัปเดตล่าสุด: <span id="opdRankUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="opdRankLoadingBox" class="opd-rank-loading">
        กำลังโหลดอันดับกลุ่มโรค OPD...
    </div>

    <div id="opdRankErrorBox" class="opd-rank-error"></div>

    <div class="opd-rank-kpi-grid">
        <div class="opd-rank-kpi">
            <div class="opd-rank-kpi-label">จำนวน Visit OPD</div>
            <div id="opdRankTotalVisit" class="opd-rank-kpi-value">0</div>
            <div class="opd-rank-kpi-unit">Visit ที่จัดเข้ากลุ่มโรคแล้ว</div>
        </div>

        <div class="opd-rank-kpi">
            <div class="opd-rank-kpi-label">กลุ่มโรคที่พบ</div>
            <div id="opdRankActiveDisease" class="opd-rank-kpi-value">0</div>
            <div class="opd-rank-kpi-unit">จากทั้งหมด 299 กลุ่ม</div>
        </div>

        <div class="opd-rank-kpi">
            <div class="opd-rank-kpi-label">อันดับ 1</div>
            <div id="opdRankTopValue" class="opd-rank-kpi-value">0</div>
            <div id="opdRankTopName" class="opd-rank-kpi-unit">-</div>
        </div>

        <div class="opd-rank-kpi">
            <div class="opd-rank-kpi-label">กลุ่มโรคอันดับ 1</div>
            <div id="opdRankTopGroup" class="opd-rank-kpi-value">-</div>
            <div class="opd-rank-kpi-unit">รหัสกลุ่มโรค</div>
        </div>

        <div class="opd-rank-kpi">
            <div class="opd-rank-kpi-label">กลุ่มไม่มีข้อมูล</div>
            <div id="opdRankEmptyDisease" class="opd-rank-kpi-value">0</div>
            <div class="opd-rank-kpi-unit">ในช่วงวันที่เลือก</div>
        </div>
    </div>

    <div class="opd-rank-grid-main">
        <div class="opd-rank-card">
            <div class="opd-rank-card-body">
                <div class="opd-rank-section-title">10 อันดับกลุ่มโรค OPD</div>
                <div class="opd-rank-section-subtitle">
                    กราฟจะเปลี่ยนตามการเลือก “จำนวนครั้งรับบริการ” หรือ “จำนวนคน”
                </div>

                <canvas id="opdRankChart" height="135"></canvas>
            </div>
        </div>

        <div class="opd-rank-card">
            <div class="opd-rank-card-body">
                <div class="opd-rank-section-title">สรุปอันดับ 1</div>
                <div class="opd-rank-section-subtitle">
                    รายละเอียดกลุ่มโรคที่พบสูงสุดในช่วงวันที่เลือก
                </div>

                <div style="padding: 14px 4px;">
                    <div id="opdRankTopGroupBadge" class="opd-rank-badge">-</div>

                    <div
                        id="opdRankTopDiseaseTitle"
                        style="margin-top: 16px; color: #0f172a; font-size: 19px; font-weight: 950; line-height: 1.55;"
                    >
                        -
                    </div>

                    <div
                        id="opdRankTopDiseaseStats"
                        style="margin-top: 16px; color: #475569; font-size: 14px; line-height: 1.9;"
                    >
                        -
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="opd-rank-card">
        <div class="opd-rank-card-body">
            <div class="opd-rank-section-title">ตารางอันดับกลุ่มโรค OPD</div>

            <div class="opd-rank-section-subtitle">
                แสดงเฉพาะกลุ่มโรคที่พบข้อมูลจริงในช่วงวันที่เลือก ไม่แสดงข้อมูลผู้ป่วยรายบุคคล
            </div>

            <div class="opd-rank-table-wrap">
                <table
                    id="opdRankTable"
                    class="display nowrap"
                    style="width:100%"
                >
                    <thead>
                        <tr>
                            <th>อันดับ</th>
                            <th>กลุ่มโรค</th>
                            <th>ชื่อโรค</th>
                            <th>จำนวนครั้ง</th>
                            <th>จำนวนคน</th>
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
    const opdRankDataUrl = "{{ route('opd.disease-rank.data') }}";

    let opdRankChart = null;
    let opdRankTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadOpdDiseaseRank();

        document.getElementById('opdRankFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadOpdDiseaseRank();
            });

        document.getElementById('opdRankTodayBtn')
            .addEventListener('click', function () {
                const today = localDateString(new Date());

                document.getElementById('opdRankStartDate').value = today;
                document.getElementById('opdRankEndDate').value = today;

                loadOpdDiseaseRank();
            });

        document.getElementById('opdRankMonthBtn')
            .addEventListener('click', function () {
                const now = new Date();

                document.getElementById('opdRankStartDate').value =
                    localDateString(
                        new Date(now.getFullYear(), now.getMonth(), 1)
                    );

                document.getElementById('opdRankEndDate').value =
                    localDateString(now);

                loadOpdDiseaseRank();
            });

        document.getElementById('opdRankFiscalBtn')
            .addEventListener('click', function () {
                const now = new Date();
                const fiscalStartYear = now.getMonth() >= 9
                    ? now.getFullYear()
                    : now.getFullYear() - 1;

                document.getElementById('opdRankStartDate').value =
                    `${fiscalStartYear}-10-01`;

                document.getElementById('opdRankEndDate').value =
                    localDateString(now);

                loadOpdDiseaseRank();
            });
    });

    async function loadOpdDiseaseRank() {
        setOpdRankLoading(true);
        showOpdRankError(null);

        const startDate = document.getElementById('opdRankStartDate').value;
        const endDate = document.getElementById('opdRankEndDate').value;
        const rankingBy = document.getElementById('opdRankBy').value;

        const url = new URL(opdRankDataUrl, window.location.origin);

        url.searchParams.set('start_date', startDate);
        url.searchParams.set('end_date', endDate);
        url.searchParams.set('ranking_by', rankingBy);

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
                    'ไม่สามารถโหลดอันดับโรค OPD ได้'
                );
            }

            renderOpdRankSummary(
                json.summary || {},
                json.filters || {}
            );

            renderOpdRankChart(
                json.top10 || [],
                (json.filters || {}).ranking_by || 'visit'
            );

            renderOpdRankTable(json.all_rows || []);
        } catch (error) {
            console.error(error);

            showOpdRankError(
                error.message ||
                'เกิดข้อผิดพลาดในการโหลดข้อมูล'
            );
        } finally {
            setOpdRankLoading(false);
        }
    }

    function renderOpdRankSummary(summary, filters) {
        const rankByPerson = filters.ranking_by === 'person';
        const topValue = rankByPerson
            ? summary.top_person_count
            : summary.top_visit_count;

        setOpdRankText(
            'opdRankUpdatedAt',
            filters.updated_at || '-'
        );

        setOpdRankText(
            'opdRankTotalVisit',
            numberFormat(summary.total_visit_count)
        );

        setOpdRankText(
            'opdRankActiveDisease',
            numberFormat(summary.active_disease_count)
        );

        setOpdRankText(
            'opdRankEmptyDisease',
            numberFormat(summary.empty_disease_count)
        );

        setOpdRankText(
            'opdRankTopValue',
            numberFormat(topValue)
        );

        setOpdRankText(
            'opdRankTopName',
            shortText(summary.top_disease_name || '-', 70)
        );

        setOpdRankText(
            'opdRankTopGroup',
            summary.top_disease_group_no
                ? `#${summary.top_disease_group_no}`
                : '-'
        );

        setOpdRankText(
            'opdRankTopGroupBadge',
            summary.top_disease_group_no
                ? `กลุ่มโรค ${summary.top_disease_group_no}`
                : '-'
        );

        setOpdRankText(
            'opdRankTopDiseaseTitle',
            summary.top_disease_name || '-'
        );

        setOpdRankText(
            'opdRankTopDiseaseStats',
            `จำนวนครั้งรับบริการ: ${numberFormat(summary.top_visit_count)} ครั้ง\n` +
            `จำนวนคน: ${numberFormat(summary.top_person_count)} คน\n` +
            `จัดอันดับตาม: ${summary.ranking_label || '-'}`
        );
    }

    function renderOpdRankChart(rows, rankingBy) {
        const canvas = document.getElementById('opdRankChart');

        if (opdRankChart) {
            opdRankChart.destroy();
        }

        const valueKey = rankingBy === 'person'
            ? 'person_count'
            : 'visit_count';

        const label = rankingBy === 'person'
            ? 'จำนวนคน'
            : 'จำนวนครั้งรับบริการ';

        opdRankChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: rows.map(function (row) {
                    return shortText(
                        `${row.rank_no}. ${row.disease_name}`,
                        48
                    );
                }),
                datasets: [
                    {
                        label: label,
                        data: rows.map(row => toNumber(row[valueKey]))
                    }
                ]
            },
            options: {
                responsive: true,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return `${label}: ${numberFormat(context.raw)}`;
                            }
                        }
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

    function renderOpdRankTable(rows) {
        if (opdRankTable) {
            opdRankTable.clear().rows.add(rows).draw();
            return;
        }

        opdRankTable = $('#opdRankTable').DataTable({
            data: rows,
            responsive: true,
            pageLength: 25,
            order: [[0, 'asc']],
            language: thaiDataTableLanguage(),
            columns: [
                {
                    data: 'rank_no',
                    className: 'dt-body-center',
                    render: function (value) {
                        return `<span class="opd-rank-badge">${numberFormat(value)}</span>`;
                    }
                },
                {
                    data: 'disease_group_no',
                    className: 'dt-body-center',
                    render: function (value) {
                        return `<span class="opd-rank-badge">${numberFormat(value)}</span>`;
                    }
                },
                {
                    data: 'disease_name'
                },
                {
                    data: 'visit_count',
                    className: 'dt-body-right',
                    render: numberRender
                },
                {
                    data: 'person_count',
                    className: 'dt-body-right',
                    render: numberRender
                }
            ]
        });
    }

    function localDateString(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');

        return `${year}-${month}-${day}`;
    }

    function setOpdRankLoading(show) {
        document.getElementById('opdRankLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showOpdRankError(message) {
        const errorBox = document.getElementById('opdRankErrorBox');

        if (!message) {
            errorBox.style.display = 'none';
            errorBox.textContent = '';
            return;
        }

        errorBox.style.display = 'block';
        errorBox.textContent = message;
    }

    function setOpdRankText(id, value) {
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
