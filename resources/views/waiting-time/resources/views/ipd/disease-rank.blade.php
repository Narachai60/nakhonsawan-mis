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
    .ipd-rank-page,
    .ipd-rank-page * {
        box-sizing: border-box;
    }

    .ipd-rank-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .ipd-rank-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        margin-bottom: 18px;
    }

    .ipd-rank-title {
        margin: 0 0 6px;
        color: #0f2a5f;
        font-size: 30px;
        font-weight: 950;
    }

    .ipd-rank-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.65;
    }

    .ipd-rank-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .ipd-rank-chip {
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 850;
        white-space: nowrap;
    }

    .ipd-rank-card {
        margin-bottom: 18px;
        overflow: hidden;
        border: 1px solid #e7edf7;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .ipd-rank-card-body {
        padding: 20px;
    }

    .ipd-rank-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }

    .ipd-rank-form-group label {
        display: block;
        margin-bottom: 7px;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
    }

    .ipd-rank-input {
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

    .ipd-rank-btn {
        width: 100%;
        height: 42px;
        border: 1px solid transparent;
        border-radius: 12px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 900;
    }

    .ipd-rank-btn-primary {
        background: #1d4ed8;
        color: #ffffff;
    }

    .ipd-rank-btn-secondary {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }

    .ipd-rank-updated {
        margin-top: 12px;
        color: #64748b;
        font-size: 13px;
    }

    .ipd-rank-loading,
    .ipd-rank-error {
        display: none;
        margin-bottom: 18px;
        padding: 14px 18px;
        border-radius: 16px;
        font-weight: 850;
    }

    .ipd-rank-loading {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .ipd-rank-error {
        background: #fef2f2;
        color: #b91c1c;
        white-space: pre-wrap;
    }

    .ipd-rank-kpi-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .ipd-rank-kpi {
        position: relative;
        min-height: 120px;
        overflow: hidden;
        padding: 18px;
        border: 1px solid #e7edf7;
        border-radius: 20px;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .ipd-rank-kpi::after {
        position: absolute;
        top: -28px;
        right: -28px;
        width: 86px;
        height: 86px;
        border-radius: 50%;
        background: #eff6ff;
        content: "";
    }

    .ipd-rank-kpi-label,
    .ipd-rank-kpi-value,
    .ipd-rank-kpi-unit {
        position: relative;
        z-index: 1;
    }

    .ipd-rank-kpi-label {
        margin-bottom: 10px;
        color: #64748b;
        font-size: 13px;
        font-weight: 850;
    }

    .ipd-rank-kpi-value {
        color: #0f172a;
        font-size: 29px;
        font-weight: 950;
        line-height: 1;
    }

    .ipd-rank-kpi-unit {
        margin-top: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .ipd-rank-grid-main {
        display: grid;
        grid-template-columns: 1.25fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .ipd-rank-section-title {
        margin-bottom: 4px;
        color: #0f172a;
        font-size: 18px;
        font-weight: 950;
    }

    .ipd-rank-section-subtitle {
        margin-bottom: 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    .ipd-rank-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .ipd-rank-page table.dataTable {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 13px;
    }

    .ipd-rank-page table.dataTable thead th {
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        white-space: nowrap;
    }

    .ipd-rank-page table.dataTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .ipd-rank-page .dataTables_wrapper .dataTables_filter input,
    .ipd-rank-page .dataTables_wrapper .dataTables_length select {
        padding: 5px 8px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        outline: none;
    }

    .ipd-rank-badge {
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

    .ipd-rank-number {
        color: #0f2a5f;
        font-size: 20px;
        font-weight: 950;
    }

    @media (max-width: 1400px) {
        .ipd-rank-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .ipd-rank-header,
        .ipd-rank-filter-grid,
        .ipd-rank-grid-main {
            grid-template-columns: 1fr;
        }

        .ipd-rank-header {
            display: flex;
            flex-direction: column;
        }

        .ipd-rank-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .ipd-rank-page {
            padding: 14px;
        }

        .ipd-rank-title {
            font-size: 24px;
        }

        .ipd-rank-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .ipd-rank-kpi-value {
            font-size: 24px;
        }
    }
</style>

<div class="ipd-rank-page mis-page">
    <div class="ipd-rank-header">
        <div>
            <h1 class="ipd-rank-title">อันดับกลุ่มโรค IPD</h1>

            <div class="ipd-rank-subtitle">
                สรุปกลุ่มโรคผู้ป่วยในจาก PDX ใน an_stat
                ตามการจัดกลุ่มโรค 299 กลุ่ม โดยแสดงข้อมูลเชิงสถิติเท่านั้น
            </div>
        </div>

        <div class="ipd-rank-chip-wrap">
            <span class="ipd-rank-chip">IPD</span>
            <span class="ipd-rank-chip">PDX</span>
            <span class="ipd-rank-chip">299 กลุ่มโรค</span>
            <span class="ipd-rank-chip">เชิงสถิติ</span>
        </div>
    </div>

    <div class="ipd-rank-card">
        <div class="ipd-rank-card-body">
            <form id="ipdRankFilterForm">
                <div class="ipd-rank-filter-grid">
                    <div class="ipd-rank-form-group">
                        <label for="ipdRankStartDate">วันที่เริ่มต้น</label>
                        <input
                            id="ipdRankStartDate"
                            class="ipd-rank-input"
                            type="date"
                            value="{{ $startDate }}"
                        >
                    </div>

                    <div class="ipd-rank-form-group">
                        <label for="ipdRankEndDate">วันที่สิ้นสุด</label>
                        <input
                            id="ipdRankEndDate"
                            class="ipd-rank-input"
                            type="date"
                            value="{{ $endDate }}"
                        >
                    </div>

                    <div class="ipd-rank-form-group">
                        <label for="ipdRankBy">เรียงอันดับตาม</label>
                        <select id="ipdRankBy" class="ipd-rank-input">
                            <option value="visit">จำนวน Admit</option>
                            <option value="person">จำนวนคน</option>
                        </select>
                    </div>

                    <div>
                        <button
                            class="ipd-rank-btn ipd-rank-btn-primary"
                            type="submit"
                        >
                            โหลดรายงาน
                        </button>
                    </div>

                    <div>
                        <button
                            id="ipdRankTodayBtn"
                            class="ipd-rank-btn ipd-rank-btn-secondary"
                            type="button"
                        >
                            วันนี้
                        </button>
                    </div>

                    <div>
                        <button
                            id="ipdRankMonthBtn"
                            class="ipd-rank-btn ipd-rank-btn-secondary"
                            type="button"
                        >
                            เดือนนี้
                        </button>
                    </div>

                    <div>
                        <button
                            id="ipdRankFiscalBtn"
                            class="ipd-rank-btn ipd-rank-btn-secondary"
                            type="button"
                        >
                            ปีงบประมาณนี้
                        </button>
                    </div>
                </div>
            </form>

            <div class="ipd-rank-updated">
                อัปเดตล่าสุด: <span id="ipdRankUpdatedAt">-</span>
            </div>
        </div>
    </div>

    <div id="ipdRankLoadingBox" class="ipd-rank-loading">
        กำลังโหลดอันดับกลุ่มโรค IPD...
    </div>

    <div id="ipdRankErrorBox" class="ipd-rank-error"></div>

    <div class="ipd-rank-kpi-grid">
        <div class="ipd-rank-kpi">
            <div class="ipd-rank-kpi-label">จำนวน Admit IPD</div>
            <div id="ipdRankTotalVisit" class="ipd-rank-kpi-value">0</div>
            <div class="ipd-rank-kpi-unit">AN ที่จัดเข้ากลุ่มโรคแล้ว</div>
        </div>

        <div class="ipd-rank-kpi">
            <div class="ipd-rank-kpi-label">กลุ่มโรคที่พบ</div>
            <div id="ipdRankActiveDisease" class="ipd-rank-kpi-value">0</div>
            <div class="ipd-rank-kpi-unit">จากทั้งหมด 299 กลุ่ม</div>
        </div>

        <div class="ipd-rank-kpi">
            <div class="ipd-rank-kpi-label">อันดับ 1</div>
            <div id="ipdRankTopValue" class="ipd-rank-kpi-value">0</div>
            <div id="ipdRankTopName" class="ipd-rank-kpi-unit">-</div>
        </div>

        <div class="ipd-rank-kpi">
            <div class="ipd-rank-kpi-label">กลุ่มโรคอันดับ 1</div>
            <div id="ipdRankTopGroup" class="ipd-rank-kpi-value">-</div>
            <div class="ipd-rank-kpi-unit">รหัสกลุ่มโรค</div>
        </div>

        <div class="ipd-rank-kpi">
            <div class="ipd-rank-kpi-label">กลุ่มไม่มีข้อมูล</div>
            <div id="ipdRankEmptyDisease" class="ipd-rank-kpi-value">0</div>
            <div class="ipd-rank-kpi-unit">ในช่วงวันที่เลือก</div>
        </div>
    </div>

    <div class="ipd-rank-grid-main">
        <div class="ipd-rank-card">
            <div class="ipd-rank-card-body">
                <div class="ipd-rank-section-title">10 อันดับกลุ่มโรค IPD</div>
                <div class="ipd-rank-section-subtitle">
                    กราฟจะเปลี่ยนตามการเลือก “จำนวน Admit” หรือ “จำนวนคน”
                </div>

                <canvas id="ipdRankChart" height="135"></canvas>
            </div>
        </div>

        <div class="ipd-rank-card">
            <div class="ipd-rank-card-body">
                <div class="ipd-rank-section-title">สรุปอันดับ 1</div>
                <div class="ipd-rank-section-subtitle">
                    รายละเอียดกลุ่มโรคที่พบสูงสุดในช่วงวันที่เลือก
                </div>

                <div style="padding: 14px 4px;">
                    <div id="ipdRankTopGroupBadge" class="ipd-rank-badge">-</div>

                    <div
                        id="ipdRankTopDiseaseTitle"
                        style="margin-top: 16px; color: #0f172a; font-size: 19px; font-weight: 950; line-height: 1.55;"
                    >
                        -
                    </div>

                    <div
                        id="ipdRankTopDiseaseStats"
                        style="margin-top: 16px; color: #475569; font-size: 14px; line-height: 1.9;"
                    >
                        -
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="ipd-rank-card">
        <div class="ipd-rank-card-body">
            <div class="ipd-rank-section-title">ตารางอันดับกลุ่มโรค IPD</div>

            <div class="ipd-rank-section-subtitle">
                แสดงเฉพาะกลุ่มโรคที่พบข้อมูลจริงในช่วงวันที่เลือก ไม่แสดงข้อมูลผู้ป่วยรายบุคคล
            </div>

            <div class="ipd-rank-table-wrap">
                <table
                    id="ipdRankTable"
                    class="display nowrap"
                    style="width:100%"
                >
                    <thead>
                        <tr>
                            <th>อันดับ</th>
                            <th>กลุ่มโรค</th>
                            <th>ชื่อโรค</th>
                            <th>จำนวน Admit</th>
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
    const ipdRankDataUrl = "{{ route('ipd.disease-rank.data') }}";

    let ipdRankChart = null;
    let ipdRankTable = null;

    document.addEventListener('DOMContentLoaded', function () {
        loadOpdDiseaseRank();

        document.getElementById('ipdRankFilterForm')
            .addEventListener('submit', function (event) {
                event.preventDefault();
                loadOpdDiseaseRank();
            });

        document.getElementById('ipdRankTodayBtn')
            .addEventListener('click', function () {
                const today = localDateString(new Date());

                document.getElementById('ipdRankStartDate').value = today;
                document.getElementById('ipdRankEndDate').value = today;

                loadOpdDiseaseRank();
            });

        document.getElementById('ipdRankMonthBtn')
            .addEventListener('click', function () {
                const now = new Date();

                document.getElementById('ipdRankStartDate').value =
                    localDateString(
                        new Date(now.getFullYear(), now.getMonth(), 1)
                    );

                document.getElementById('ipdRankEndDate').value =
                    localDateString(now);

                loadOpdDiseaseRank();
            });

        document.getElementById('ipdRankFiscalBtn')
            .addEventListener('click', function () {
                const now = new Date();
                const fiscalStartYear = now.getMonth() >= 9
                    ? now.getFullYear()
                    : now.getFullYear() - 1;

                document.getElementById('ipdRankStartDate').value =
                    `${fiscalStartYear}-10-01`;

                document.getElementById('ipdRankEndDate').value =
                    localDateString(now);

                loadOpdDiseaseRank();
            });
    });

    async function loadOpdDiseaseRank() {
        setOpdRankLoading(true);
        showOpdRankError(null);

        const startDate = document.getElementById('ipdRankStartDate').value;
        const endDate = document.getElementById('ipdRankEndDate').value;
        const rankingBy = document.getElementById('ipdRankBy').value;

        const url = new URL(ipdRankDataUrl, window.location.origin);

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
                    'ไม่สามารถโหลดอันดับโรค IPD ได้'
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
            'ipdRankUpdatedAt',
            filters.updated_at || '-'
        );

        setOpdRankText(
            'ipdRankTotalVisit',
            numberFormat(summary.total_visit_count)
        );

        setOpdRankText(
            'ipdRankActiveDisease',
            numberFormat(summary.active_disease_count)
        );

        setOpdRankText(
            'ipdRankEmptyDisease',
            numberFormat(summary.empty_disease_count)
        );

        setOpdRankText(
            'ipdRankTopValue',
            numberFormat(topValue)
        );

        setOpdRankText(
            'ipdRankTopName',
            shortText(summary.top_disease_name || '-', 70)
        );

        setOpdRankText(
            'ipdRankTopGroup',
            summary.top_disease_group_no
                ? `#${summary.top_disease_group_no}`
                : '-'
        );

        setOpdRankText(
            'ipdRankTopGroupBadge',
            summary.top_disease_group_no
                ? `กลุ่มโรค ${summary.top_disease_group_no}`
                : '-'
        );

        setOpdRankText(
            'ipdRankTopDiseaseTitle',
            summary.top_disease_name || '-'
        );

        setOpdRankText(
            'ipdRankTopDiseaseStats',
            `จำนวน Admit: ${numberFormat(summary.top_visit_count)} ครั้ง\n` +
            `จำนวนคน: ${numberFormat(summary.top_person_count)} คน\n` +
            `จัดอันดับตาม: ${summary.ranking_label || '-'}`
        );
    }

    function renderOpdRankChart(rows, rankingBy) {
        const canvas = document.getElementById('ipdRankChart');

        if (ipdRankChart) {
            ipdRankChart.destroy();
        }

        const valueKey = rankingBy === 'person'
            ? 'person_count'
            : 'visit_count';

        const label = rankingBy === 'person'
            ? 'จำนวนคน'
            : 'จำนวน Admit';

        ipdRankChart = new Chart(canvas, {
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
        if (ipdRankTable) {
            ipdRankTable.clear().rows.add(rows).draw();
            return;
        }

        ipdRankTable = $('#ipdRankTable').DataTable({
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
                        return `<span class="ipd-rank-badge">${numberFormat(value)}</span>`;
                    }
                },
                {
                    data: 'disease_group_no',
                    className: 'dt-body-center',
                    render: function (value) {
                        return `<span class="ipd-rank-badge">${numberFormat(value)}</span>`;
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
        document.getElementById('ipdRankLoadingBox').style.display =
            show ? 'block' : 'none';
    }

    function showOpdRankError(message) {
        const errorBox = document.getElementById('ipdRankErrorBox');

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
