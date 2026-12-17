(function (window, document) {
    'use strict';

    var CONFIG = window.PHARMACY_DASHBOARD_CONFIG || {};
    var state = {
        data: null,
        drugMode: 'all',
        drugSearch: '',
        yearlyChart: null,
        monthlyChart: null,
        loading: false
    };

    function fmtInt(v) {
        var n = Number(v);
        if (!isFinite(n)) return '0';
        return Math.round(n).toLocaleString('th-TH');
    }

    function fmtDec(v, d) {
        var n = Number(v);
        if (!isFinite(n)) return '0.0';
        return n.toLocaleString('th-TH', { minimumFractionDigits: d || 1, maximumFractionDigits: d || 1 });
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showError(msg) {
        var box = document.getElementById('phErrorBanner');
        var txt = document.getElementById('phErrorText');
        if (!box || !txt) return;
        if (!msg) {
            box.classList.remove('is-show');
            txt.textContent = '';
            return;
        }
        txt.textContent = msg;
        box.classList.add('is-show');
    }

    function collectFilters(forceRefresh) {
        var sEl = document.getElementById('phStartDate');
        var eEl = document.getElementById('phEndDate');
        var mEl = document.getElementById('phYearMode');
        return {
            start_date: sEl ? sEl.value : (CONFIG.startDate || '2024-01-01'),
            end_date: eEl ? eEl.value : (CONFIG.endDate || '2026-12-31'),
            year_mode: mEl ? mEl.value : (CONFIG.yearMode || 'calendar'),
            refresh: forceRefresh ? '1' : '0'
        };
    }

    function toQuery(params) {
        var usp = new URLSearchParams();
        Object.keys(params).forEach(function (k) {
            if (params[k] !== undefined && params[k] !== null && params[k] !== '') {
                usp.set(k, params[k]);
            }
        });
        return usp.toString();
    }

    function setLoadingState(isLoading) {
        state.loading = isLoading;
        var btn = document.getElementById('phRefreshBtn');
        if (btn) {
            btn.disabled = isLoading;
            var icon = btn.querySelector('i');
            if (icon) icon.classList.toggle('fa-spin', isLoading);
        }
    }

    function loadData(forceRefresh) {
        if (!CONFIG.dataUrl) return;
        showError('');
        setLoadingState(true);

        var url = CONFIG.dataUrl + '?' + toQuery(collectFilters(!!forceRefresh));
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (res) {
                return res.json().then(function (body) {
                    if (!res.ok || !body || !body.ok) {
                        throw new Error((body && body.message) || 'โหลดข้อมูลไม่สำเร็จ');
                    }
                    return body.data;
                });
            })
            .then(function (data) {
                state.data = data;
                renderAll(data);
            })
            .catch(function (err) {
                showError(err && err.message ? err.message : 'เกิดข้อผิดพลาดในการโหลดข้อมูล');
            })
            .finally(function () {
                setLoadingState(false);
            });
    }

    function renderAll(data) {
        var upd = document.getElementById('phUpdatedAt');
        if (upd) {
            upd.innerHTML = '<i class="fas fa-clock"></i> อัปเดต: ' + escapeHtml(data.generated_at || '—');
        }
        renderKpis(data.summary || {});
        renderYearlyChart(data.yearly_comparison || []);
        renderMonthlyChart(data.monthly_trend || []);
        renderOpdTable(data.opd_yearly || [], (data.summary && data.summary.opd) || {});
        renderIpdAdmitTable(data.ipd_admit_yearly || [], (data.summary && data.summary.ipd_admit) || {});
        renderIpdRxTable(data.ipd_rx_yearly || [], (data.summary && data.summary.ipd_rx) || {});
        renderTopDrugs(data.top_drugs || []);
    }

    function renderKpis(s) {
        var opd = s.opd || {};
        var ia = s.ipd_admit || {};
        var ir = s.ipd_rx || {};

        var el;
        if ((el = document.getElementById('phKpiTotalRx'))) el.textContent = fmtInt(s.total_rx_sheets);
        if ((el = document.getElementById('phKpiTotalRxSub'))) {
            el.textContent = 'OPD ' + fmtDec(s.opd_rx_share_pct, 1) + '% • IPD ' + fmtDec(s.ipd_rx_share_pct, 1) + '%';
        }

        if ((el = document.getElementById('phKpiOpdRx'))) el.textContent = fmtInt(opd.rx_sheets);
        if ((el = document.getElementById('phKpiOpdRxSub'))) {
            el.textContent = 'ผู้ป่วย ' + fmtInt(opd.patients) + ' คน • เฉลี่ย ' + fmtDec(opd.avg_lines_per_rx, 2) + ' รายการ/ใบ';
        }

        if ((el = document.getElementById('phKpiIpdRx'))) el.textContent = fmtInt(ir.rx_sheets);
        if ((el = document.getElementById('phKpiIpdRxSub'))) {
            el.textContent = 'AN ที่มียา ' + fmtInt(ir.an_with_drugs) + ' • เฉลี่ย ' + fmtDec(ir.avg_lines_per_rx, 2) + ' รายการ/ใบ';
        }

        if ((el = document.getElementById('phKpiTotalLines'))) el.textContent = fmtInt(s.total_drug_lines);
        if ((el = document.getElementById('phKpiTotalLinesSub'))) {
            el.textContent = 'OPD ' + fmtInt(opd.drug_lines) + ' • IPD ' + fmtInt(ir.drug_lines);
        }

        if ((el = document.getElementById('phKpiDrugItems'))) el.textContent = fmtInt(s.total_drug_items_dup);
        if ((el = document.getElementById('phKpiDrugItemsSub'))) {
            el.textContent = 'OPD ' + fmtInt(opd.drug_items_dup) + ' • IPD ' + fmtInt(ir.drug_items_dup) +
                ' (ไม่ซ้ำ: ' + fmtInt(opd.drug_items) + ' / ' + fmtInt(ir.drug_items) + ' ขนาน)';
        }

        if ((el = document.getElementById('phKpiIpdAdmits'))) el.textContent = fmtInt(ia.admits) + ' ครั้ง';
        if ((el = document.getElementById('phKpiIpdAdmitsSub'))) {
            el.textContent = 'วันนอน ' + fmtInt(ia.bed_days) + ' วัน (ALOS ' + fmtDec(ia.avg_los, 1) + ') • ยังนอน ' + fmtInt(ia.still_admit);
        }
    }

    function renderYearlyChart(rows) {
        var canvas = document.getElementById('phYearlyChart');
        if (!canvas || typeof window.Chart === 'undefined') return;
        if (state.yearlyChart) {
            state.yearlyChart.destroy();
            state.yearlyChart = null;
        }

        var labels = rows.map(function (r) { return 'พ.ศ. ' + r.byear; });
        state.yearlyChart = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'ใบสั่งยา OPD',
                        data: rows.map(function (r) { return r.opd_rx_sheets; }),
                        backgroundColor: 'rgba(14, 165, 233, 0.85)',
                        borderRadius: 6,
                        yAxisID: 'y'
                    },
                    {
                        label: 'ใบสั่งยา IPD',
                        data: rows.map(function (r) { return r.ipd_rx_sheets; }),
                        backgroundColor: 'rgba(139, 92, 246, 0.85)',
                        borderRadius: 6,
                        yAxisID: 'y'
                    },
                    {
                        type: 'line',
                        label: 'รายการยารวม (บรรทัด)',
                        data: rows.map(function (r) { return r.total_drug_lines; }),
                        borderColor: '#059669',
                        backgroundColor: 'rgba(5, 150, 105, 0.12)',
                        borderWidth: 2.5,
                        pointRadius: 4,
                        tension: 0.25,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top', labels: { font: { family: 'Sarabun', size: 12 } } }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        position: 'left',
                        title: { display: true, text: 'ใบสั่งยา', font: { family: 'Sarabun', size: 11 } }
                    },
                    y1: {
                        beginAtZero: true,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        title: { display: true, text: 'รายการยา (บรรทัด)', font: { family: 'Sarabun', size: 11 } }
                    }
                }
            }
        });
    }

    function renderMonthlyChart(rows) {
        var canvas = document.getElementById('phMonthlyChart');
        if (!canvas || typeof window.Chart === 'undefined') return;
        if (state.monthlyChart) {
            state.monthlyChart.destroy();
            state.monthlyChart = null;
        }

        state.monthlyChart = new window.Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: rows.map(function (r) { return r.label; }),
                datasets: [
                    {
                        label: 'ใบสั่งยา OPD / เดือน',
                        data: rows.map(function (r) { return r.opd_rx_sheets; }),
                        borderColor: '#0284c7',
                        backgroundColor: 'rgba(14, 165, 233, 0.14)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2.2,
                        pointRadius: rows.length > 24 ? 1.5 : 3
                    },
                    {
                        label: 'ใบสั่งยา IPD / เดือน',
                        data: rows.map(function (r) { return r.ipd_rx_sheets; }),
                        borderColor: '#7c3aed',
                        backgroundColor: 'rgba(139, 92, 246, 0.14)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2.2,
                        pointRadius: rows.length > 24 ? 1.5 : 3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top', labels: { font: { family: 'Sarabun', size: 12 } } }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    }

    function renderOpdTable(rows, tot) {
        var tbody = document.getElementById('phOpdTableBody');
        var tfoot = document.getElementById('phOpdTableFoot');
        if (!tbody) return;

        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="ph-empty">ไม่พบข้อมูลผู้ป่วยนอกในช่วงวันที่ที่เลือก</td></tr>';
            if (tfoot) tfoot.innerHTML = '';
            return;
        }

        tbody.innerHTML = rows.map(function (r) {
            return '<tr>' +
                '<td><span class="ph-year-pill">พ.ศ. ' + escapeHtml(r.byear) + '</span></td>' +
                '<td class="is-right ph-num"><strong>' + fmtInt(r.rx_sheets) + '</strong></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.patients) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(r.drug_lines) + '</td>' +
                '<td class="is-right ph-num"><strong>' + fmtInt(r.drug_items_dup) + '</strong></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.drug_items) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(r.avg_lines_per_rx, 2) + '</td>' +
            '</tr>';
        }).join('');

        if (tfoot) {
            tfoot.innerHTML = '<tr>' +
                '<td>รวมทั้งหมด (Distinct ตลอดช่วง)</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.rx_sheets) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.patients) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.drug_lines) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.drug_items_dup) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.drug_items) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(tot.avg_lines_per_rx, 2) + '</td>' +
            '</tr>';
        }
    }

    function renderIpdAdmitTable(rows, tot) {
        var tbody = document.getElementById('phIpdAdmitTableBody');
        var tfoot = document.getElementById('phIpdAdmitTableFoot');
        if (!tbody) return;

        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="ph-empty">ไม่พบข้อมูลผู้ป่วยในในช่วงวันที่ที่เลือก</td></tr>';
            if (tfoot) tfoot.innerHTML = '';
            return;
        }

        tbody.innerHTML = rows.map(function (r) {
            var stillHtml = Number(r.still_admit) > 0
                ? '<span class="ph-still-badge">' + fmtInt(r.still_admit) + '</span>'
                : '0';
            return '<tr>' +
                '<td><span class="ph-year-pill">พ.ศ. ' + escapeHtml(r.byear) + '</span></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.patients) + '</td>' +
                '<td class="is-right ph-num"><strong>' + fmtInt(r.admits) + '</strong></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.bed_days) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(r.avg_los, 2) + '</td>' +
                '<td class="is-right ph-num">' + stillHtml + '</td>' +
            '</tr>';
        }).join('');

        if (tfoot) {
            tfoot.innerHTML = '<tr>' +
                '<td>รวมทั้งหมด</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.patients) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.admits) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.bed_days) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(tot.avg_los, 2) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.still_admit) + '</td>' +
            '</tr>';
        }
    }

    function renderIpdRxTable(rows, tot) {
        var tbody = document.getElementById('phIpdRxTableBody');
        var tfoot = document.getElementById('phIpdRxTableFoot');
        if (!tbody) return;

        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="ph-empty">ไม่พบข้อมูลใบสั่งยาผู้ป่วยในในช่วงวันที่ที่เลือก</td></tr>';
            if (tfoot) tfoot.innerHTML = '';
            return;
        }

        tbody.innerHTML = rows.map(function (r) {
            return '<tr>' +
                '<td><span class="ph-year-pill">พ.ศ. ' + escapeHtml(r.byear) + '</span></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.an_with_drugs) + '</td>' +
                '<td class="is-right ph-num"><strong>' + fmtInt(r.rx_sheets) + '</strong></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.drug_lines) + '</td>' +
                '<td class="is-right ph-num"><strong>' + fmtInt(r.drug_items_dup) + '</strong></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.drug_items) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(r.avg_lines_per_rx, 2) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(r.avg_rx_per_an, 2) + '</td>' +
            '</tr>';
        }).join('');

        if (tfoot) {
            tfoot.innerHTML = '<tr>' +
                '<td>รวมทั้งหมด</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.an_with_drugs) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.rx_sheets) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.drug_lines) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.drug_items_dup) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(tot.drug_items) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(tot.avg_lines_per_rx, 2) + '</td>' +
                '<td class="is-right ph-num">' + fmtDec(tot.avg_rx_per_an, 2) + '</td>' +
            '</tr>';
        }
    }

    function renderTopDrugs(rows) {
        var tbody = document.getElementById('phTopDrugsBody');
        if (!tbody) return;

        var q = state.drugSearch.trim().toLowerCase();
        var list = rows.slice().filter(function (r) {
            if (state.drugMode === 'opd' && Number(r.opd_lines) <= 0) return false;
            if (state.drugMode === 'ipd' && Number(r.ipd_lines) <= 0) return false;
            if (q) {
                var hay = (String(r.icode || '') + ' ' + String(r.drug_name || '')).toLowerCase();
                if (hay.indexOf(q) === -1) return false;
            }
            return true;
        });

        list.sort(function (a, b) {
            if (state.drugMode === 'opd') return (b.opd_lines || 0) - (a.opd_lines || 0);
            if (state.drugMode === 'ipd') return (b.ipd_lines || 0) - (a.ipd_lines || 0);
            return (b.total_lines || 0) - (a.total_lines || 0);
        });

        if (!list.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="ph-empty">ไม่พบรายการยาตามเงื่อนไขที่ค้นหา</td></tr>';
            return;
        }

        tbody.innerHTML = list.map(function (r, idx) {
            var rankCls = idx < 3 ? 'ph-rank-badge is-top' : 'ph-rank-badge';
            return '<tr>' +
                '<td><span class="' + rankCls + '">' + (idx + 1) + '</span></td>' +
                '<td><code>' + escapeHtml(r.icode) + '</code></td>' +
                '<td><strong>' + escapeHtml(r.drug_name) + '</strong></td>' +
                '<td class="is-right ph-num">' + fmtInt(r.opd_lines) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(r.opd_rx_sheets) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(r.ipd_lines) + '</td>' +
                '<td class="is-right ph-num">' + fmtInt(r.ipd_rx_sheets) + '</td>' +
                '<td class="is-right ph-num"><strong>' + fmtInt(r.total_lines) + '</strong></td>' +
            '</tr>';
        }).join('');
    }

    function applyPreset(preset) {
        var sEl = document.getElementById('phStartDate');
        var eEl = document.getElementById('phEndDate');
        if (!sEl || !eEl) return;

        var now = new Date();
        if (preset === '3y') {
            sEl.value = '2024-01-01';
            eEl.value = '2026-12-31';
        } else if (preset === '2569') {
            sEl.value = '2026-01-01';
            eEl.value = '2026-12-31';
        } else if (preset === '2568') {
            sEl.value = '2025-01-01';
            eEl.value = '2025-12-31';
        } else if (preset === '2567') {
            sEl.value = '2024-01-01';
            eEl.value = '2024-12-31';
        } else if (preset === 'this_month') {
            var y = now.getFullYear();
            var m = String(now.getMonth() + 1).padStart(2, '0');
            var lastDay = new Date(y, now.getMonth() + 1, 0).getDate();
            sEl.value = y + '-' + m + '-01';
            eEl.value = y + '-' + m + '-' + String(lastDay).padStart(2, '0');
        }
        loadData(false);
    }

    function bindEvents() {
        var presetBtns = document.querySelectorAll('.ph-preset-btn');
        presetBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                presetBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                applyPreset(btn.getAttribute('data-preset'));
            });
        });

        var applyBtn = document.getElementById('phApplyBtn');
        if (applyBtn) {
            applyBtn.addEventListener('click', function () {
                presetBtns.forEach(function (b) { b.classList.remove('is-active'); });
                loadData(false);
            });
        }

        var refreshBtn = document.getElementById('phRefreshBtn');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () { loadData(true); });
        }

        var exportBtn = document.getElementById('phExportBtn');
        if (exportBtn && CONFIG.exportUrl) {
            exportBtn.addEventListener('click', function () {
                window.location.href = CONFIG.exportUrl + '?' + toQuery(collectFilters(false));
            });
        }

        var yearModeEl = document.getElementById('phYearMode');
        if (yearModeEl) {
            yearModeEl.addEventListener('change', function () { loadData(false); });
        }

        var segBtns = document.querySelectorAll('[data-drug-mode]');
        segBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.drugMode = btn.getAttribute('data-drug-mode');
                segBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                if (state.data) renderTopDrugs(state.data.top_drugs || []);
            });
        });

        var searchEl = document.getElementById('phDrugSearch');
        if (searchEl) {
            searchEl.addEventListener('input', function () {
                state.drugSearch = this.value || '';
                if (state.data) renderTopDrugs(state.data.top_drugs || []);
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        bindEvents();
        loadData(false);
    });
})(window, document);
