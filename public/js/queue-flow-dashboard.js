(function (window, document) {
    'use strict';

    var CONFIG = window.QUEUE_FLOW_CONFIG || {};

    var state = {
        report: null,
        bucketMinutes: 60,
        heatmapMetric: 'count', // 'count' | 'wait'
        stageCategory: 'all',
        deptGroup: 'all',
        deptSearch: '',
        deptSortKey: 'visit_count',
        deptSortDir: 'desc',
        visits: {
            page: 1,
            perPage: 25,
            total: 0,
            lastPage: 1,
            search: '',
            depcode: 'all',
            minWait: '',
            sort: 'total_desc'
        },
        selectedInspector: null,
        mindmap: null,
        bottleneckChart: null,
        deptJourneyChart: null,
        trendChart: null,
        trendMode: 'daily', // 'daily' | 'weekly'
        dataAbort: null,
        visitsAbort: null,
        timelineAbort: null,
        searchTimer: null
    };

    /* ================= Utility Helpers ================= */

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toNum(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = Number(v);
        return Number.isFinite(n) ? n : null;
    }

    function fmtNum(v, digits) {
        var n = toNum(v);
        if (n === null) return '—';
        var d = typeof digits === 'number' ? digits : 1;
        return n.toLocaleString('th-TH', {
            minimumFractionDigits: 0,
            maximumFractionDigits: d
        });
    }

    function fmtInt(v) {
        var n = toNum(v);
        if (n === null) return '0';
        return Math.round(n).toLocaleString('th-TH');
    }

    function fmtMin(v) {
        var n = toNum(v);
        if (n === null) return '—';
        return fmtNum(n, 1) + ' น.';
    }

    function fmtPct(v) {
        var n = toNum(v);
        if (n === null) return '0%';
        return fmtNum(n, 1) + '%';
    }

    function severityBadgeHtml(sev, customText) {
        var map = {
            ok: { cls: 'qf-badge-ok', dot: 'qf-dot-ok', text: 'ปกติ' },
            warn: { cls: 'qf-badge-warn', dot: 'qf-dot-warn', text: 'เฝ้าระวัง' },
            critical: { cls: 'qf-badge-critical', dot: 'qf-dot-critical', text: 'คอขวด' },
            neutral: { cls: 'qf-badge-neutral', dot: 'qf-dot-neutral', text: 'อ้างอิง' }
        };
        var item = map[sev] || map.neutral;
        var label = customText || item.text;
        return '<span class="qf-badge ' + item.cls + '">' +
            '<span class="qf-dot ' + item.dot + '"></span>' + escapeHtml(label) +
            '</span>';
    }

    function severityBarColor(sev) {
        if (sev === 'critical') return '#ef4444';
        if (sev === 'warn') return '#f59e0b';
        if (sev === 'ok') return '#10b981';
        return '#64748b';
    }

    function localIsoDate(dateObj) {
        var y = dateObj.getFullYear();
        var m = String(dateObj.getMonth() + 1).padStart(2, '0');
        var d = String(dateObj.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function normalizeDateInput(raw) {
        var str = String(raw || '').trim();
        if (!str) return null;
        if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
            return str;
        }
        var m = str.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (!m) return null;
        var day = Number(m[1]);
        var month = Number(m[2]);
        var year = Number(m[3]);
        if (year >= 2400) year -= 543;
        return year + '-' + String(month).padStart(2, '0') + '-' + String(day).padStart(2, '0');
    }

    function getDateValue(inputId, fallback) {
        var el = document.getElementById(inputId);
        if (!el) return fallback || localIsoDate(new Date());
        var raw = '';
        if (window.ThaiDatePicker && typeof window.ThaiDatePicker.getDate === 'function') {
            raw = window.ThaiDatePicker.getDate(el) || '';
        }
        if (!raw) raw = el.value || '';
        return normalizeDateInput(raw) || fallback || localIsoDate(new Date());
    }

    function setDateValue(inputId, isoDate) {
        var el = document.getElementById(inputId);
        if (!el || !isoDate) return;
        if (window.ThaiDatePicker && typeof window.ThaiDatePicker.setDate === 'function') {
            window.ThaiDatePicker.setDate(el, isoDate, true);
            return;
        }
        el.value = isoDate;
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function setElText(id, text) {
        var el = document.getElementById(id);
        if (el) el.textContent = text;
    }

    function setLoading(isLoading) {
        var bar = document.getElementById('qfLoadingBar');
        if (bar) bar.classList.toggle('is-loading', !!isLoading);
        var btn = document.getElementById('qfBtnRefresh');
        if (btn) btn.disabled = !!isLoading;
    }

    function showError(msg) {
        var banner = document.getElementById('qfErrorBanner');
        var textEl = document.getElementById('qfErrorText');
        if (!banner || !textEl) return;
        if (!msg) {
            banner.classList.remove('is-show');
            textEl.textContent = '';
            return;
        }
        textEl.textContent = msg;
        banner.classList.add('is-show');
    }

    function showEmptyNotice(show) {
        var banner = document.getElementById('qfEmptyBanner');
        if (banner) {
            banner.classList.toggle('is-show', !!show);
        }
    }

    /* ================= Filter State ================= */

    function collectMainFilters() {
        var today = localIsoDate(new Date());
        var startDate = getDateValue('qfStartDate', CONFIG.startDate || today);
        var endDate = getDateValue('qfEndDate', CONFIG.endDate || today);
        if (startDate > endDate) {
            var tmp = startDate;
            startDate = endDate;
            endDate = tmp;
            setDateValue('qfStartDate', startDate);
            setDateValue('qfEndDate', endDate);
        }

        var timeWindowEl = document.getElementById('qfTimeWindow');
        var dayTypeEl = document.getElementById('qfDayType');
        var visitGroupEl = document.getElementById('qfVisitGroup');
        var labFilterEl = document.getElementById('qfLabFilter');
        var depcodeEl = document.getElementById('qfDepcode');
        var excludeOneStopEl = document.getElementById('qfExcludeOneStop');
        var excludeAnnualBloodEl = document.getElementById('qfExcludeAnnualBlood');
        var excludeAbnormalEl = document.getElementById('qfExcludeAbnormal');
        var excludeLunchBreakEl = document.getElementById('qfExcludeLunchBreak');
        var onlyLunchBreakEl = document.getElementById('qfOnlyLunchBreak');
        var excludeRetroactiveEl = document.getElementById('qfExcludeRetroactive');
        var outliersEl = document.getElementById('qfIncludeOutliers');
        var onlyLunchOn = !!(onlyLunchBreakEl && onlyLunchBreakEl.checked);

        return {
            start_date: startDate,
            end_date: endDate,
            time_window: timeWindowEl ? timeWindowEl.value : 'all',
            day_type: dayTypeEl ? dayTypeEl.value : 'all',
            visit_group: visitGroupEl ? visitGroupEl.value : 'all',
            lab_filter: labFilterEl ? labFilterEl.value : 'all',
            depcode: depcodeEl ? depcodeEl.value : 'all',
            exclude_one_stop: (!excludeOneStopEl || excludeOneStopEl.checked) ? '1' : '0',
            exclude_annual_blood: (!excludeAnnualBloodEl || excludeAnnualBloodEl.checked) ? '1' : '0',
            exclude_abnormal: (!excludeAbnormalEl || excludeAbnormalEl.checked) ? '1' : '0',
            exclude_lunch_break: onlyLunchOn ? '0' : ((!excludeLunchBreakEl || excludeLunchBreakEl.checked) ? '1' : '0'),
            only_lunch_break: onlyLunchOn ? '1' : '0',
            exclude_retroactive: (!excludeRetroactiveEl || excludeRetroactiveEl.checked) ? '1' : '0',
            include_outliers: outliersEl && outliersEl.checked ? '1' : '0',
            bucket_minutes: String(state.bucketMinutes)
        };
    }

    function syncHygienePresetButtons() {
        var f = collectMainFilters();
        var isStandard = f.exclude_one_stop === '1' &&
            f.exclude_annual_blood === '1' &&
            f.exclude_abnormal === '1' &&
            f.exclude_lunch_break === '1' &&
            f.only_lunch_break === '0' &&
            f.exclude_retroactive === '1' &&
            f.include_outliers === '0';
        var isOnlyLunch = f.only_lunch_break === '1' &&
            f.exclude_one_stop === '1' &&
            f.exclude_annual_blood === '1' &&
            f.exclude_abnormal === '1' &&
            f.exclude_retroactive === '1';
        var isRawAll = f.exclude_one_stop === '0' &&
            f.exclude_annual_blood === '0' &&
            f.exclude_abnormal === '0' &&
            f.exclude_lunch_break === '0' &&
            f.only_lunch_break === '0' &&
            f.exclude_retroactive === '0' &&
            f.include_outliers === '1';

        var stdBtn = document.getElementById('qfPresetStandardOpd');
        var lunchBtn = document.getElementById('qfPresetOnlyLunch');
        var rawBtn = document.getElementById('qfPresetRawAll');
        if (stdBtn) stdBtn.classList.toggle('is-active', isStandard);
        if (lunchBtn) lunchBtn.classList.toggle('is-active', isOnlyLunch);
        if (rawBtn) rawBtn.classList.toggle('is-active', isRawAll);
    }

    function applyHygienePreset(mode) {
        var isRaw = mode === 'raw_all';
        var isOnlyLunch = mode === 'only_lunch';
        var map = {
            qfExcludeOneStop: !isRaw,
            qfExcludeAnnualBlood: !isRaw,
            qfExcludeAbnormal: !isRaw,
            qfExcludeLunchBreak: !isRaw && !isOnlyLunch,
            qfOnlyLunchBreak: isOnlyLunch,
            qfExcludeRetroactive: !isRaw,
            qfIncludeOutliers: isRaw
        };
        Object.keys(map).forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.checked = map[id];
        });
        syncHygienePresetButtons();
        loadAllData(true);
    }

    function buildQueryString(params) {
        var usp = new URLSearchParams();
        Object.keys(params).forEach(function (k) {
            var v = params[k];
            if (v !== null && v !== undefined && v !== '') {
                usp.set(k, String(v));
            }
        });
        return usp.toString();
    }

    function syncUrlParams(filters) {
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('start_date', filters.start_date);
            url.searchParams.set('end_date', filters.end_date);
            if (filters.depcode && filters.depcode !== 'all') {
                url.searchParams.set('depcode', filters.depcode);
            } else {
                url.searchParams.delete('depcode');
            }
            window.history.replaceState({}, '', url.toString());
        } catch (e) {
            // ignore history errors
        }
    }

    function hydrateFromUrl() {
        try {
            var url = new URL(window.location.href);
            var s = normalizeDateInput(url.searchParams.get('start_date'));
            var e = normalizeDateInput(url.searchParams.get('end_date'));
            if (s) setDateValue('qfStartDate', s);
            if (e) setDateValue('qfEndDate', e);
            if (s || e) {
                setActivePresetBtn(null);
            }
        } catch (err) {
            // ignore
        }
    }

    function applyDatePreset(preset) {
        var now = new Date();
        var end = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        var start = new Date(end.getTime());

        if (preset === 'yesterday') {
            start.setDate(start.getDate() - 1);
            end.setDate(end.getDate() - 1);
        } else if (preset === '7d') {
            start.setDate(start.getDate() - 6);
        } else if (preset === '30d') {
            start.setDate(start.getDate() - 29);
        } else if (preset === 'month') {
            start = new Date(now.getFullYear(), now.getMonth(), 1);
        }

        setDateValue('qfStartDate', localIsoDate(start));
        setDateValue('qfEndDate', localIsoDate(end));
        setActivePresetBtn(preset);
        loadAllData(true);
    }

    function setActivePresetBtn(preset) {
        var btns = document.querySelectorAll('.qf-preset-btn');
        for (var i = 0; i < btns.length; i++) {
            var isMatch = preset && btns[i].getAttribute('data-preset') === preset;
            btns[i].classList.toggle('is-active', !!isMatch);
        }
    }

    /* ================= Data Loading ================= */

    function loadAllData(resetVisitsPage, forceRefresh) {
        var filters = collectMainFilters();
        syncUrlParams(filters);
        showError('');
        setLoading(true);

        if (resetVisitsPage) {
            state.visits.page = 1;
            state.visits.depcode = filters.depcode;
            var visitDepEl = document.getElementById('qfVisitDepFilter');
            if (visitDepEl) visitDepEl.value = filters.depcode;
        }

        if (state.dataAbort) {
            state.dataAbort.abort();
        }
        state.dataAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;

        var requestParams = Object.assign({}, filters);
        if (forceRefresh) {
            requestParams.refresh = '1';
        }
        var url = (CONFIG.dataUrl || '/queue-flow/data') + '?' + buildQueryString(requestParams);

        fetch(url, {
            method: 'GET',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: state.dataAbort ? state.dataAbort.signal : undefined
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (body) {
                    if (!res.ok || body.ok === false) {
                        throw new Error(body.message || ('ไม่สามารถโหลดข้อมูลได้ (HTTP ' + res.status + ')'));
                    }
                    return body;
                });
            })
            .then(function (data) {
                state.report = data;
                renderFullDashboard(data);
                loadVisitsTable();
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                showError(err && err.message ? err.message : 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์');
            })
            .finally(function () {
                setLoading(false);
            });
    }

    function renderFullDashboard(data) {
        var summary = data.summary || {};
        var filters = data.filters || {};
        var hasVisits = (toNum(summary.visit_count) || 0) > 0;

        showEmptyNotice(!hasVisits);

        // Header metadata badges
        setElText('qfUpdatedAtText', filters.updated_at ? ('อัปเดตล่าสุด: ' + filters.updated_at) : 'อัปเดตล่าสุด: —');

        syncHygienePresetButtons();
        renderReconciliationBar(summary, filters);

        populateDepartmentSelects(data.filter_options && data.filter_options.departments ? data.filter_options.departments : []);
        renderGoalBanner(summary);
        renderKpiStrip(summary, data.lab_detail || {});
        renderMindMapSection(data);
        renderStagesGrid(data.stages || []);
        renderBottleneckChart(data.bottlenecks || []);
        renderDeptJourneyChart(data.departments || []);
        renderCohortMatrix(data.cohort_matrix || []);
        renderDataQuality(data.data_quality || {});
        renderRuleBasedDiagnosis(data, collectMainFilters());
        renderTimePeriods(data.time_periods || []);
        renderTrendChart(data.trends || {});
        renderHeatmap(data.density || {});
        renderDepartmentsTable(data.departments || []);
    }

    function renderReconciliationBar(summary, filters) {
        var bar = document.getElementById('qfReconciliationBar');
        if (!bar) return;

        var rec = (summary && summary.reconciliation && typeof summary.reconciliation === 'object')
            ? summary.reconciliation
            : {};
        var f = filters || {};

        var analyzed = toNum(rec.analyzed_visits);
        if (analyzed === null) analyzed = toNum(summary.visit_count) || 0;

        var exOneStop = toNum(rec.excluded_one_stop);
        if (exOneStop === null) exOneStop = toNum(summary.excluded_one_stop_visits) || 0;

        var exBlood = toNum(rec.excluded_annual_blood);
        if (exBlood === null) exBlood = toNum(summary.excluded_annual_blood_visits) || 0;

        var exAdmit = toNum(rec.excluded_admit) || 0;
        var exEr = toNum(rec.excluded_er) || 0;
        var exCancel = toNum(rec.excluded_cancelled) || 0;
        var exLwbs = toNum(rec.excluded_left_without_seen) || 0;
        var exAbnTotal = toNum(rec.excluded_abnormal_total);
        if (exAbnTotal === null) {
            exAbnTotal = toNum(summary.excluded_abnormal_visits);
            if (exAbnTotal === null) exAbnTotal = exAdmit + exEr + exCancel + exLwbs;
        }

        var exLunch = toNum(rec.excluded_lunch_break);
        if (exLunch === null) exLunch = toNum(summary.excluded_lunch_break_visits) || 0;

        var exOutlier = toNum(rec.excluded_short_or_outlier_visits);
        if (exOutlier === null) exOutlier = toNum(summary.excluded_outlier_visits) || 0;

        var exRetro = toNum(rec.excluded_retroactive_events);
        if (exRetro === null) {
            exRetro = (toNum(summary.excluded_batch_billing_events) || 0) + (toNum(summary.excluded_audit_events) || 0);
        }

        var rawTotal = toNum(rec.raw_total_visits);
        if (rawTotal === null) {
            rawTotal = analyzed + exOneStop + exBlood + exAbnTotal + exLunch + exOutlier;
        }
        var keptPct = rawTotal > 0 ? ((analyzed / rawTotal) * 100) : 0;

        var abnSubParts = [];
        if (exAdmit > 0) abnSubParts.push('Admit ' + fmtInt(exAdmit));
        if (exEr > 0) abnSubParts.push('ER ' + fmtInt(exEr));
        if (exCancel > 0) abnSubParts.push('ยกเลิก ' + fmtInt(exCancel));
        if (exLwbs > 0) abnSubParts.push('Z532 ' + fmtInt(exLwbs));
        var abnSubText = abnSubParts.length > 0
            ? abnSubParts.join(' • ')
            : 'Admit 0 • ER 0 • ยกเลิก 0 • Z532 0';

        var isOneStopOn = f.exclude_one_stop !== false;
        var isBloodOn = f.exclude_annual_blood !== false;
        var isAbnOn = f.exclude_abnormal !== false;
        var isLunchOn = f.exclude_lunch_break !== false;
        var isRetroOn = f.exclude_retroactive !== false;
        var isOutlierCutOn = !f.include_outliers;

        function minusChip(label, count, isActive, sub, titleAttr) {
            var cls = 'qf-recon-chip is-minus' + (!isActive ? ' is-off' : (count <= 0 ? ' is-zero' : ''));
            var statusTag = !isActive ? ' (ปิดกรอง)' : '';
            return '<div class="' + cls + '"' + (titleAttr ? ' title="' + escapeHtml(titleAttr) + '"' : '') + '>' +
                '<span>− ' + escapeHtml(label) + ': <strong>' + escapeHtml(fmtInt(count)) + '</strong>' + escapeHtml(statusTag) + '</span>' +
                (sub ? '<span class="qf-recon-sub">' + escapeHtml(sub) + '</span>' : '') +
            '</div>';
        }

        var html =
            '<div class="qf-recon-head">' +
                '<span><i class="fas fa-funnel-dollar"></i> สรุปยอด Visit หายไปไหน? (Visit Reconciliation)</span>' +
                '<span style="font-size:11.5px;font-weight:600;color:#64748b;">เทียบยอดดิบตาราง ovst → ยอดวิเคราะห์จริง</span>' +
            '</div>' +
            '<div class="qf-recon-flow">' +
                '<div class="qf-recon-chip is-raw" title="จำนวน Visit ดิบทั้งหมดในช่วงวันที่และตัวกรองหลักจากตาราง ovst">' +
                    '<span>ยอด Visit ดิบทั้งหมด (ovst): <strong>' + escapeHtml(fmtInt(rawTotal)) + '</strong> ราย</span>' +
                '</div>' +
                '<span class="qf-recon-arrow">→</span>' +
                minusChip('One-Stop', exOneStop, isOneStopOn, '', 'จุดบริการ One-Stop Service ที่ถูกตัดออก') +
                '<span class="qf-recon-arrow">→</span>' +
                minusChip('30 เจาะเลือด', exBlood, isBloodOn, '', 'เจาะเลือดประจำปี รพ.สต. (spclty 31)') +
                '<span class="qf-recon-arrow">→</span>' +
                minusChip('Admit/ER/ยกเลิก/Z532', exAbnTotal, isAbnOn, abnSubText, 'รายละเอียด: ' + abnSubText) +
                '<span class="qf-recon-arrow">→</span>' +
                minusChip('พักเที่ยง', exLunch, isLunchOn, '', 'เคสที่ทับซ้อนช่วงพักเที่ยง 12:00–13:00 น.') +
                '<span class="qf-recon-arrow">→</span>' +
                minusChip('เวลา <1 น. / >8 ชม.', exOutlier, isOutlierCutOn, '', 'เคสเวลารวมผิดปกติ (< 1 นาที หรือ > 480 นาที)') +
                '<span class="qf-recon-arrow">→</span>' +
                '<div class="qf-recon-chip is-result" title="ยอด Visit สุทธิที่ใช้คำนวณสถิติและกราฟทั้งหมดบนหน้านี้">' +
                    '<span>= ยอดที่ใช้คำนวณจริง: <strong>' + escapeHtml(fmtInt(analyzed)) + '</strong> ราย (' + escapeHtml(fmtPct(keptPct)) + ')</span>' +
                '</div>' +
            '</div>' +
            '<div class="qf-recon-note">' +
                '<span><i class="fas fa-info-circle"></i> ตัดบันทึกย้อนหลังออก <strong>' + escapeHtml(fmtInt(exRetro)) + '</strong> รายการ (ยังนับ Visit อยู่' +
                (isRetroOn ? '' : ' • ปัจจุบันปิดการตัดบันทึกย้อนหลัง') + ')</span>' +
            '</div>';

        bar.innerHTML = html;
    }

    function populateDepartmentSelects(departments) {
        var mainSelect = document.getElementById('qfDepcode');
        var visitSelect = document.getElementById('qfVisitDepFilter');

        [mainSelect, visitSelect].forEach(function (selectEl) {
            if (!selectEl) return;
            var prev = selectEl.value || 'all';
            var html = '<option value="all">ทุกแผนก / จุดบริการ</option>';
            for (var i = 0; i < departments.length; i++) {
                var d = departments[i];
                var code = String(d.depcode || '');
                var name = String(d.department || code);
                html += '<option value="' + escapeHtml(code) + '">' +
                    escapeHtml(code + ' — ' + name) + '</option>';
            }
            selectEl.innerHTML = html;
            var exists = false;
            for (var j = 0; j < selectEl.options.length; j++) {
                if (selectEl.options[j].value === prev) {
                    exists = true;
                    break;
                }
            }
            selectEl.value = exists ? prev : 'all';
        });
    }

    /* ================= 0. Hero 120-Min Target Scorecard ================= */

    function renderGoalBanner(summary) {
        var targetMin = toNum(summary.target_total_min) ||
            (CONFIG.sla && CONFIG.sla.total_visit && (toNum(CONFIG.sla.total_visit.target) || toNum(CONFIG.sla.total_visit.warn))) ||
            120;
        var visitCount = toNum(summary.visit_count) || 0;
        var totalSamples = toNum(summary.total_samples) || visitCount;
        var avgMin = toNum(summary.avg_total_min) || 0;
        var medMin = toNum(summary.median_total_min) || 0;
        var p90Min = toNum(summary.p90_total_min) || 0;

        var w60Pct = toNum(summary.within_60_pct) || 0;
        var b61_90Pct = toNum(summary.band_61_90_pct);
        var w90Pct = toNum(summary.within_90_pct) || 0;
        if (b61_90Pct === null) b61_90Pct = Math.max(0, w90Pct - w60Pct);
        var w120Pct = toNum(summary.within_120_pct);
        if (w120Pct === null) w120Pct = w90Pct;
        var b91_120Pct = toNum(summary.band_91_120_pct);
        if (b91_120Pct === null) b91_120Pct = Math.max(0, w120Pct - w90Pct);
        var over120Pct = toNum(summary.over_120_pct);
        if (over120Pct === null) over120Pct = Math.max(0, 100 - w120Pct);

        var w60Cnt = toNum(summary.within_60_count) || 0;
        var b61_90Cnt = toNum(summary.band_61_90_count) || 0;
        var b91_120Cnt = toNum(summary.band_91_120_count) || 0;
        var w120Cnt = toNum(summary.within_120_count) || 0;
        var over120Cnt = toNum(summary.over_120_count) || 0;

        var b121_150Pct = toNum(summary.band_121_150_pct);
        var over150Pct = toNum(summary.over_150_pct);
        var b121_150Cnt = toNum(summary.band_121_150_count);
        var over150Cnt = toNum(summary.over_150_count);
        if (b121_150Pct === null && over150Pct === null) {
            b121_150Pct = 0;
            over150Pct = over120Pct;
            b121_150Cnt = 0;
            over150Cnt = over120Cnt;
        } else {
            if (b121_150Pct === null) b121_150Pct = Math.max(0, over120Pct - (over150Pct || 0));
            if (over150Pct === null) over150Pct = Math.max(0, over120Pct - b121_150Pct);
            if (b121_150Cnt === null) b121_150Cnt = Math.max(0, over120Cnt - (over150Cnt || 0));
            if (over150Cnt === null) over150Cnt = Math.max(0, over120Cnt - b121_150Cnt);
        }
        var validTimed = toNum(summary.valid_timed_visits);
        var timedCovPct = toNum(summary.timed_coverage_pct);

        var bannerEl = document.getElementById('qfGoalBanner');
        var passPctEl = document.getElementById('qfGoalPassPct');
        var countsEl = document.getElementById('qfGoalCounts');
        var statusPillEl = document.getElementById('qfGoalStatusPill');
        var overBtnCntEl = document.getElementById('qfGoalOver120BtnCount');
        var diffTextEl = document.getElementById('qfGoalDiffText');

        if (overBtnCntEl) overBtnCntEl.textContent = fmtInt(over120Cnt);

        if (totalSamples <= 0) {
            if (passPctEl) passPctEl.textContent = '—';
            if (countsEl) countsEl.textContent = 'ยังไม่มีข้อมูลในช่วงวันที่ที่เลือก';
            if (statusPillEl) {
                statusPillEl.textContent = 'ไม่มีข้อมูล';
                statusPillEl.className = 'qf-goal-status-pill';
            }
            if (diffTextEl) diffTextEl.textContent = '—';
            ['qfRulerPinMed', 'qfRulerPinMean', 'qfRulerPinP90'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.style.display = 'none';
            });
            return;
        }

        var passedAvg = avgMin <= targetMin;
        if (bannerEl) {
            bannerEl.classList.toggle('is-pass', passedAvg);
            bannerEl.classList.toggle('is-over', !passedAvg);
        }
        if (passPctEl) {
            passPctEl.textContent = fmtPct(w120Pct);
            passPctEl.classList.toggle('is-ok', w120Pct >= 80);
            passPctEl.classList.toggle('is-warn', w120Pct >= 60 && w120Pct < 80);
            passPctEl.classList.toggle('is-crit', w120Pct < 60);
        }
        if (countsEl) {
            var sampleBasis = validTimed !== null ? validTimed : totalSamples;
            var covNote = timedCovPct !== null ? (' • ลงเวลาครบ ' + escapeHtml(fmtPct(timedCovPct))) : '';
            countsEl.innerHTML =
                'ผ่านเกณฑ์ <strong>' + escapeHtml(fmtInt(w120Cnt)) + '</strong> ราย • ' +
                'เกิน ' + escapeHtml(String(targetMin)) + ' น. <strong class="qf-text-crit">' +
                escapeHtml(fmtInt(over120Cnt)) + '</strong> ราย (จาก ' + escapeHtml(fmtInt(sampleBasis)) + ' ราย' + covNote + ')';
        }

        var diff = avgMin - targetMin;
        if (statusPillEl) {
            if (passedAvg) {
                statusPillEl.className = 'qf-goal-status-pill is-ok';
                statusPillEl.innerHTML = '<i class="fas fa-check-circle"></i> เฉลี่ยผ่านเกณฑ์ (ต่ำกว่าเป้า ' + escapeHtml(fmtNum(Math.abs(diff), 1)) + ' น.)';
            } else {
                statusPillEl.className = 'qf-goal-status-pill is-crit';
                statusPillEl.innerHTML = '<i class="fas fa-exclamation-circle"></i> เฉลี่ยเกินเป้า +' + escapeHtml(fmtNum(diff, 1)) + ' นาที';
            }
        }
        if (diffTextEl) {
            diffTextEl.innerHTML =
                'เฉลี่ย <strong>' + escapeHtml(fmtNum(avgMin, 1)) + ' น.</strong> • ' +
                'Med <strong>' + escapeHtml(fmtNum(medMin, 1)) + ' น.</strong> • ' +
                'P90 <strong>' + escapeHtml(fmtNum(p90Min, 1)) + ' น.</strong>';
        }

        // Ruler scale: 0 to 180 min (120 min is at 66.67%)
        var rulerMax = Math.max(180, targetMin * 1.5);
        function placePin(pinId, lblId, val, prefix) {
            var pin = document.getElementById(pinId);
            var lbl = document.getElementById(lblId);
            if (!pin) return;
            var pct = Math.max(2, Math.min(98, (val / rulerMax) * 100));
            pin.style.left = pct.toFixed(1) + '%';
            pin.style.display = 'block';
            if (lbl) lbl.textContent = prefix + ' ' + fmtNum(val, 0) + ' น.';
        }
        placePin('qfRulerPinMed', 'qfRulerLblMed', medMin, 'Med');
        placePin('qfRulerPinMean', 'qfRulerLblMean', avgMin, 'เฉลี่ย');
        placePin('qfRulerPinP90', 'qfRulerLblP90', p90Min, 'P90');

        // 5-band Traffic-Light distribution bar (MOPH 2570 Standard)
        var bandsBar = document.getElementById('qfGoalBandsBar');
        var bandsLegend = document.getElementById('qfGoalBandsLegend');
        if (bandsBar) {
            bandsBar.innerHTML =
                '<div class="qf-band-seg is-fast" style="width:' + Math.max(0, w60Pct).toFixed(1) + '%;" title="≤60 น.: ' + escapeHtml(fmtInt(w60Cnt)) + ' ราย (' + escapeHtml(fmtPct(w60Pct)) + ')"></div>' +
                '<div class="qf-band-seg is-good" style="width:' + Math.max(0, b61_90Pct).toFixed(1) + '%;" title="61–90 น.: ' + escapeHtml(fmtInt(b61_90Cnt)) + ' ราย (' + escapeHtml(fmtPct(b61_90Pct)) + ')"></div>' +
                '<div class="qf-band-seg is-near" style="width:' + Math.max(0, b91_120Pct).toFixed(1) + '%;" title="91–120 น. (ผ่านเป้า): ' + escapeHtml(fmtInt(b91_120Cnt)) + ' ราย (' + escapeHtml(fmtPct(b91_120Pct)) + ')"></div>' +
                '<div class="qf-band-seg is-warn-over" style="width:' + Math.max(0, b121_150Pct).toFixed(1) + '%;" title="121–150 น. (เฝ้าระวัง): ' + escapeHtml(fmtInt(b121_150Cnt)) + ' ราย (' + escapeHtml(fmtPct(b121_150Pct)) + ')"></div>' +
                '<div class="qf-band-seg is-over" style="width:' + Math.max(0, over150Pct).toFixed(1) + '%;" title=">150 น. (เกินเกณฑ์วิกฤต): ' + escapeHtml(fmtInt(over150Cnt)) + ' ราย (' + escapeHtml(fmtPct(over150Pct)) + ')"></div>';
        }
        if (bandsLegend) {
            bandsLegend.innerHTML =
                '<span><i class="qf-bdot is-fast"></i> ≤60 น.: <strong>' + escapeHtml(fmtNum(w60Pct, 1)) + '%</strong> (' + escapeHtml(fmtInt(w60Cnt)) + ')</span>' +
                '<span><i class="qf-bdot is-good"></i> 61–90 น.: <strong>' + escapeHtml(fmtNum(b61_90Pct, 1)) + '%</strong> (' + escapeHtml(fmtInt(b61_90Cnt)) + ')</span>' +
                '<span><i class="qf-bdot is-near"></i> 91–120 น. (ผ่านเป้า): <strong>' + escapeHtml(fmtNum(b91_120Pct, 1)) + '%</strong> (' + escapeHtml(fmtInt(b91_120Cnt)) + ')</span>' +
                '<span class="qf-text-warn"><i class="qf-bdot is-warn-over"></i> 121–150 น. (เฝ้าระวัง): <strong>' + escapeHtml(fmtNum(b121_150Pct, 1)) + '%</strong> (' + escapeHtml(fmtInt(b121_150Cnt)) + ')</span>' +
                '<span class="qf-text-crit"><i class="qf-bdot is-over"></i> &gt;150 น. (วิกฤต): <strong>' + escapeHtml(fmtNum(over150Pct, 1)) + '%</strong> (' + escapeHtml(fmtInt(over150Cnt)) + ')</span>';
        }
    }

    /* ================= 1. Executive KPI Strip ================= */

    function renderKpiStrip(summary, labDetail) {
        // Card 1: Visit count
        setElText('qfKpiVisits', fmtInt(summary.visit_count));
        var kpiVisitsMeta = document.getElementById('qfKpiVisitsMeta');
        if (kpiVisitsMeta) {
            kpiVisitsMeta.innerHTML =
                '<span>ผู้ป่วยไม่ซ้ำ <strong>' + escapeHtml(fmtInt(summary.patient_count)) + '</strong> คน</span>' +
                '<span>ครอบคลุม <strong>' + escapeHtml(fmtInt(summary.department_count)) + '</strong> แผนก/จุดบริการ</span>';
        }

        // Card 2: Total journey time
        setElText('qfKpiTotalMean', fmtMin(summary.avg_total_min));
        var kpiTotalMeta = document.getElementById('qfKpiTotalMeta');
        if (kpiTotalMeta) {
            kpiTotalMeta.innerHTML =
                '<span>Median: <strong>' + escapeHtml(fmtMin(summary.median_total_min)) + '</strong></span>' +
                '<span>P90: <strong>' + escapeHtml(fmtMin(summary.p90_total_min)) + '</strong></span>';
        }

        // Card 3: #1 Bottleneck
        var bn = summary.top_bottleneck || null;
        var bnNameEl = document.getElementById('qfKpiBottleneckName');
        var bnMetaEl = document.getElementById('qfKpiBottleneckMeta');
        if (bn && bn.label && bn.label !== '-' && (toNum(bn.count) || 0) > 0) {
            if (bnNameEl) bnNameEl.textContent = bn.label;
            if (bnMetaEl) {
                bnMetaEl.innerHTML =
                    '<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;">' +
                    '<strong>' + escapeHtml(fmtMin(bn.avg_min)) + '</strong>' +
                    severityBadgeHtml(bn.severity) +
                    '</div>' +
                    '<span>P90: ' + escapeHtml(fmtMin(bn.p90_min)) + ' (' + escapeHtml(fmtInt(bn.count)) + ' เคส)</span>';
            }
        } else {
            if (bnNameEl) bnNameEl.textContent = 'ไม่พบคอขวด';
            if (bnMetaEl) bnMetaEl.innerHTML = '<span>ไม่มีข้อมูลรอยต่อในช่วงนี้</span>';
        }

        // Card 4: Peak Hour
        var peak = summary.peak_slot || null;
        var hasPeak = peak && (toNum(peak.count) || 0) > 0 && ((peak.label && peak.label !== '-') || (peak.slot && peak.slot !== '-'));
        setElText('qfKpiPeakSlot', hasPeak ? (peak.label || peak.slot) : '—');
        var peakMetaEl = document.getElementById('qfKpiPeakMeta');
        if (peakMetaEl) {
            if (hasPeak) {
                peakMetaEl.innerHTML =
                    '<span>หนาแน่นสูงสุด <strong>' + escapeHtml(fmtInt(peak.count)) + '</strong> Visit</span>' +
                    '<span>รอเฉลี่ยช่วงนี้ <strong>' + escapeHtml(fmtMin(peak.avg_wait_min)) + '</strong></span>';
            } else {
                peakMetaEl.innerHTML = '<span>ไม่มีข้อมูลความหนาแน่น</span>';
            }
        }

        // Card 5: Lab Turnaround
        var labTotal = labDetail.total_turnaround || {};
        var labRec = labDetail.wait_receive || {};
        var labProc = labDetail.process_report || {};
        setElText('qfKpiLabAvg', fmtMin(labTotal.avg_min));
        var labMetaEl = document.getElementById('qfKpiLabMeta');
        if (labMetaEl) {
            labMetaEl.innerHTML =
                '<span>รอรับ <strong>' + escapeHtml(fmtNum(labRec.avg_min, 1)) + '</strong> • วิเคราะห์ <strong>' + escapeHtml(fmtNum(labProc.avg_min, 1)) + '</strong> น.</span>' +
                '<span>เคสมีแลป <strong>' + escapeHtml(fmtInt(labDetail.visit_count || summary.lab_visit_count)) + '</strong> Visit</span>';
        }

        // Card 6: SLA Compliance (Target <= 120 min)
        var w60 = toNum(summary.within_60_pct) || 0;
        var w90 = toNum(summary.within_90_pct) || 0;
        var w120 = toNum(summary.within_120_pct);
        if (w120 === null) w120 = w90;
        var o120 = toNum(summary.over_120_pct);
        if (o120 === null) o120 = Math.max(0, 100 - w120);
        var band91to120 = toNum(summary.band_91_120_pct);
        if (band91to120 === null) band91to120 = Math.max(0, w120 - w90);

        setElText('qfKpiSlaPct', fmtPct(w120));
        var slaWrap = document.getElementById('qfKpiSlaBarWrap');
        if (slaWrap) {
            slaWrap.innerHTML =
                '<div class="qf-sla-bar" title="≤90 น.: ' + escapeHtml(fmtPct(w90)) + ' | 91–120 น.: ' + escapeHtml(fmtPct(band91to120)) + ' | >120 น.: ' + escapeHtml(fmtPct(o120)) + '">' +
                    '<div class="qf-sla-seg-ok" style="width:' + Math.min(100, Math.max(0, w90)).toFixed(1) + '%;"></div>' +
                    '<div class="qf-sla-seg-warn" style="width:' + Math.min(100, Math.max(0, band91to120)).toFixed(1) + '%;"></div>' +
                    '<div class="qf-sla-seg-crit" style="width:' + Math.min(100, Math.max(0, o120)).toFixed(1) + '%;"></div>' +
                '</div>' +
                '<div class="qf-sla-labels">' +
                    '<span class="qf-text-ok">≤90: ' + escapeHtml(fmtNum(w90, 0)) + '%</span>' +
                    '<span class="qf-text-warn">91–120: ' + escapeHtml(fmtNum(band91to120, 0)) + '%</span>' +
                    '<span class="qf-text-crit">&gt;120: ' + escapeHtml(fmtNum(o120, 0)) + '%</span>' +
                '</div>';
        }
    }

    /* ================= 2. Mind-Map & Inspector Drawer ================= */

    function initMindMap() {
        var viewport = document.getElementById('qfMindMapViewport');
        if (!viewport || !window.QueueFlowMindMap) return;

        state.mindmap = new window.QueueFlowMindMap(viewport, {
            tooltipEl: document.getElementById('qfTooltip'),
            zoomDisplayEl: document.getElementById('qfZoomPct'),
            onSelect: function (payload) {
                state.selectedInspector = payload;
                renderInspectorDrawer(payload);
            }
        });
    }

    function renderMindMapSection(data) {
        if (!state.mindmap) initMindMap();
        if (state.mindmap) {
            state.mindmap.setData(data.mindmap || { nodes: [], edges: [] }, false, {
                summary: data.summary || {},
                labDetail: data.lab_detail || {},
                sla: data.sla || CONFIG.sla || {}
            });
        }
        closeInspectorDrawer();
    }

    function closeInspectorDrawer() {
        var drawer = document.getElementById('qfInspector');
        if (drawer) drawer.classList.add('is-closed');
    }

    function renderInspectorDrawer(payload) {
        var drawer = document.getElementById('qfInspector');
        var titleEl = document.getElementById('qfInspectorTitle');
        var subEl = document.getElementById('qfInspectorSub');
        var bodyEl = document.getElementById('qfInspectorBody');
        var footEl = document.getElementById('qfInspectorFoot');
        if (!drawer || !bodyEl) return;

        if (!payload) {
            drawer.classList.add('is-closed');
            return;
        }

        drawer.classList.remove('is-closed');

        if (payload.type === 'node' && payload.node) {
            var n = payload.node;
            titleEl.textContent = n.label || n.id;
            subEl.textContent = (n.code ? ('รหัส: ' + n.code + ' • ') : '') +
                fmtInt(n.visit_count) + ' Visit (' + fmtPct(n.share_pct) + ')';

            var html = '';
            html += '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">' +
                severityBadgeHtml(n.severity) +
                '<span style="font-size:12px;color:#64748b;font-weight:700;">ช่วงพีค: ' + escapeHtml(n.peak_slot || '—') + '</span>' +
                '</div>';

            // Active Service Stats
            html += '<div>' +
                '<div class="qf-insp-section-title"><i class="fas fa-stopwatch"></i> เวลาให้บริการจริง (Service Time)</div>' +
                '<div class="qf-insp-stat-grid">' +
                    '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">เฉลี่ย (Mean)</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(n.avg_service_min)) + '</div></div>' +
                    '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">มัธยฐาน</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(n.median_service_min)) + '</div></div>' +
                    '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">P90</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(n.p90_service_min)) + '</div></div>' +
                '</div></div>';

            // Wait-in Stats
            html += '<div>' +
                '<div class="qf-insp-section-title"><i class="fas fa-hourglass-half"></i> เวลารอเข้าจุดบริการ (Wait-In)</div>' +
                '<div class="qf-insp-stat-grid">' +
                    '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">เฉลี่ย (Mean)</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(n.avg_wait_in_min)) + '</div></div>' +
                    '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">มัธยฐาน</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(n.median_wait_in_min)) + '</div></div>' +
                    '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">P90</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(n.p90_wait_in_min)) + '</div></div>' +
                '</div></div>';

            // Lab 3-phase breakdown if this is the lab node
            if (n.id === 'lab' && state.report && state.report.lab_detail) {
                var ld = state.report.lab_detail;
                html += '<div>' +
                    '<div class="qf-insp-section-title"><i class="fas fa-flask"></i> แยกระยะเวลาห้องปฏิบัติการ (3 ระยะ)</div>' +
                    '<div class="qf-insp-list">' +
                        '<div class="qf-insp-row"><div><div class="qf-insp-row-name">1. สั่งแลป → รับสิ่งส่งตรวจ</div><div class="qf-insp-row-sub">Order → Receive</div></div>' +
                        '<div class="qf-insp-row-val">' + escapeHtml(fmtMin(ld.wait_receive && ld.wait_receive.avg_min)) + '<div class="qf-insp-row-sub">P90: ' + escapeHtml(fmtMin(ld.wait_receive && ld.wait_receive.p90_min)) + '</div></div></div>' +
                        '<div class="qf-insp-row"><div><div class="qf-insp-row-name">2. รับสิ่งส่งตรวจ → รายงานผล</div><div class="qf-insp-row-sub">Receive → Report</div></div>' +
                        '<div class="qf-insp-row-val">' + escapeHtml(fmtMin(ld.process_report && ld.process_report.avg_min)) + '<div class="qf-insp-row-sub">P90: ' + escapeHtml(fmtMin(ld.process_report && ld.process_report.p90_min)) + '</div></div></div>' +
                        '<div class="qf-insp-row"><div><div class="qf-insp-row-name">3. รวมระยะเวลารอผลแลปทั้งหมด</div><div class="qf-insp-row-sub">' + escapeHtml(fmtInt(ld.order_count)) + ' ใบสั่งแลป</div></div>' +
                        '<div class="qf-insp-row-val">' + escapeHtml(fmtMin(ld.total_turnaround && ld.total_turnaround.avg_min)) + '<div class="qf-insp-row-sub">P90: ' + escapeHtml(fmtMin(ld.total_turnaround && ld.total_turnaround.p90_min)) + '</div></div></div>' +
                    '</div></div>';
            }

            // Sub-items (sub-departments or pharmacy 3 sub-steps)
            if (Array.isArray(n.sub_items) && n.sub_items.length > 0) {
                html += '<div>' +
                    '<div class="qf-insp-section-title"><i class="fas fa-layer-group"></i> รายละเอียดจุดย่อย / ขั้นตอนย่อย (' + n.sub_items.length + ')</div>' +
                    '<div class="qf-insp-list">';
                for (var s = 0; s < n.sub_items.length; s++) {
                    var sub = n.sub_items[s];
                    var subName = sub.name || sub.type_label || sub.depcode || '—';
                    var subCode = [sub.depcode, sub.type_label].filter(Boolean).join(' • ');
                    html += '<div class="qf-insp-row">' +
                        '<div style="min-width:0;">' +
                            '<div class="qf-insp-row-name">' + escapeHtml(subName) + '</div>' +
                            '<div class="qf-insp-row-sub">' + escapeHtml(subCode) + ' • ' + escapeHtml(fmtInt(sub.visit_count)) + ' Visit</div>' +
                        '</div>' +
                        '<div class="qf-insp-row-val">' +
                            escapeHtml(fmtMin(sub.avg_service_min)) +
                            '<div class="qf-insp-row-sub">รอเข้า ' + escapeHtml(fmtNum(sub.avg_wait_in_min, 1)) + ' น.</div>' +
                        '</div>' +
                    '</div>';
                }
                html += '</div></div>';
            }

            // Connected incoming/outgoing transitions
            var inEdges = payload.incomingEdges || [];
            var outEdges = payload.outgoingEdges || [];
            if (inEdges.length > 0 || outEdges.length > 0) {
                html += '<div>' +
                    '<div class="qf-insp-section-title"><i class="fas fa-route"></i> เส้นทางเชื่อมต่อ (' + (inEdges.length + outEdges.length) + ')</div>' +
                    '<div class="qf-insp-list">';
                inEdges.concat(outEdges).slice(0, 8).forEach(function (ed) {
                    var isIn = ed.to === n.id;
                    var arrowLbl = isIn ? ('เข้าจาก: ' + (ed.label || ed.from)) : ('ต่อไป: ' + (ed.label || ed.to));
                    html += '<div class="qf-insp-row">' +
                        '<div style="min-width:0;">' +
                            '<div class="qf-insp-row-name">' + escapeHtml(arrowLbl) + '</div>' +
                            '<div class="qf-insp-row-sub">' + escapeHtml(fmtInt(ed.transition_count)) + ' คน (' + escapeHtml(fmtPct(ed.share_pct)) + ')</div>' +
                        '</div>' +
                        '<div class="qf-insp-row-val">' +
                            escapeHtml(fmtMin(ed.avg_wait_min)) +
                            '<div class="qf-insp-row-sub">P90: ' + escapeHtml(fmtNum(ed.p90_wait_min, 1)) + ' น.</div>' +
                        '</div>' +
                    '</div>';
                });
                html += '</div></div>';
            }

            bodyEl.innerHTML = html;

            // Drill-down button
            var primaryDep = (Array.isArray(n.depcodes) && n.depcodes.length > 0) ? n.depcodes[0] : 'all';
            footEl.innerHTML =
                '<button type="button" class="qf-btn qf-btn-primary" style="width:100%;" id="qfInspDrillBtn" data-depcode="' + escapeHtml(primaryDep) + '">' +
                    '<i class="fas fa-list-ul"></i> เจาะดูราย Visit ของจุดนี้' +
                '</button>';

            var drillBtn = document.getElementById('qfInspDrillBtn');
            if (drillBtn) {
                drillBtn.addEventListener('click', function () {
                    drillDownToDepartment(drillBtn.getAttribute('data-depcode') || 'all');
                });
            }
        } else if (payload.type === 'edge' && payload.edge) {
            var e = payload.edge;
            var fromName = payload.fromNode ? payload.fromNode.label : e.from;
            var toName = payload.toNode ? payload.toNode.label : e.to;
            titleEl.textContent = fromName + ' → ' + toName;
            subEl.textContent = (e.label || 'รอยต่อระหว่างจุดบริการ') + ' • ' + fmtInt(e.transition_count) + ' คน';

            bodyEl.innerHTML =
                '<div style="display:flex;align-items:center;justify-content:space-between;">' +
                    severityBadgeHtml(e.severity) +
                    '<span style="font-size:12px;color:#64748b;font-weight:700;">สัดส่วน ' + escapeHtml(fmtPct(e.share_pct)) + '</span>' +
                '</div>' +
                '<div>' +
                    '<div class="qf-insp-section-title"><i class="fas fa-hourglass-end"></i> เวลารอระหว่างรอยต่อ (Waiting Gap)</div>' +
                    '<div class="qf-insp-stat-grid">' +
                        '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">เฉลี่ย (Mean)</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(e.avg_wait_min)) + '</div></div>' +
                        '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">มัธยฐาน</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(e.median_wait_min)) + '</div></div>' +
                        '<div class="qf-insp-stat"><div class="qf-insp-stat-lbl">P90</div><div class="qf-insp-stat-val">' + escapeHtml(fmtMin(e.p90_wait_min)) + '</div></div>' +
                    '</div>' +
                '</div>';

            var targetDep = (payload.toNode && Array.isArray(payload.toNode.depcodes) && payload.toNode.depcodes.length > 0)
                ? payload.toNode.depcodes[0]
                : 'all';
            footEl.innerHTML =
                '<button type="button" class="qf-btn qf-btn-primary" style="width:100%;" id="qfInspDrillBtn" data-depcode="' + escapeHtml(targetDep) + '">' +
                    '<i class="fas fa-list-ul"></i> เจาะดูราย Visit ของจุดปลายทาง' +
                '</button>';

            var edgeDrillBtn = document.getElementById('qfInspDrillBtn');
            if (edgeDrillBtn) {
                edgeDrillBtn.addEventListener('click', function () {
                    drillDownToDepartment(edgeDrillBtn.getAttribute('data-depcode') || 'all');
                });
            }
        }
    }

    function drillDownToDepartment(depcode) {
        var code = depcode || 'all';
        var visitDepEl = document.getElementById('qfVisitDepFilter');
        if (visitDepEl) {
            var found = false;
            for (var i = 0; i < visitDepEl.options.length; i++) {
                if (visitDepEl.options[i].value === code) {
                    found = true;
                    break;
                }
            }
            visitDepEl.value = found ? code : 'all';
        }
        state.visits.depcode = (visitDepEl && visitDepEl.value) ? visitDepEl.value : 'all';
        state.visits.page = 1;
        loadVisitsTable();

        // Exit fullscreen if active
        var mmCard = document.getElementById('qfMindMapCard');
        if (mmCard && mmCard.classList.contains('is-fullscreen')) {
            toggleMindMapFullscreen();
        }

        var sec = document.getElementById('qfVisitsSection');
        if (sec) {
            sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    /* ================= 3. 15-Stage OPD Breakdown Strip ================= */

    function renderStagesGrid(stages) {
        var container = document.getElementById('qfStagesGrid');
        if (!container) return;

        var catLabels = {
            wait: 'รอระหว่างจุด',
            service: 'เวลาบริการ',
            lab: 'ห้องแลป',
            total: 'เวลารวม'
        };

        var filtered = stages.filter(function (st) {
            if (state.stageCategory === 'all') return true;
            return st.category === state.stageCategory;
        });

        if (filtered.length === 0) {
            container.innerHTML = '<div class="qf-empty-row" style="grid-column:1/-1;">ไม่มีข้อมูลขั้นตอนในหมวดที่เลือก</div>';
            return;
        }

        var html = '';
        for (var i = 0; i < filtered.length; i++) {
            var st = filtered[i];
            var sevCls = 'sev-' + (st.severity || 'neutral');
            var catCls = st.category === 'total' ? 'cat-total' : '';
            html += '<div class="qf-stage-card ' + escapeHtml(sevCls) + ' ' + escapeHtml(catCls) + '">' +
                '<div class="qf-stage-head">' +
                    '<div class="qf-stage-name">' + escapeHtml(st.label || st.key) + '</div>' +
                    '<span class="qf-stage-cat">' + escapeHtml(catLabels[st.category] || st.category || 'อื่นๆ') + '</span>' +
                '</div>' +
                '<div class="qf-stage-main">' +
                    '<div><span class="qf-stage-avg">' + escapeHtml(fmtNum(st.avg_min, 1)) + '</span> <span class="qf-stage-unit">นาที</span></div>' +
                    severityBadgeHtml(st.severity) +
                '</div>' +
                '<div class="qf-stage-stats">' +
                    '<span>Med: <strong>' + escapeHtml(fmtNum(st.median_min, 1)) + '</strong> น.</span>' +
                    '<span>P90: <strong>' + escapeHtml(fmtNum(st.p90_min, 1)) + '</strong> น.</span>' +
                    '<span>' + escapeHtml(fmtInt(st.visit_count)) + ' เคส</span>' +
                '</div>' +
            '</div>';
        }
        container.innerHTML = html;
    }

    /* ================= 4. Charts (Bottlenecks & Dept Journey) ================= */

    function renderBottleneckChart(bottlenecks) {
        var canvas = document.getElementById('qfBottleneckChart');
        if (!canvas || typeof window.Chart === 'undefined') return;

        if (state.bottleneckChart) {
            state.bottleneckChart.destroy();
            state.bottleneckChart = null;
        }

        var items = (Array.isArray(bottlenecks) ? bottlenecks : []).slice(0, 10);
        var labels = items.map(function (b) { return b.label || b.key || '—'; });
        var values = items.map(function (b) { return toNum(b.avg_min) || 0; });
        var colors = items.map(function (b) { return severityBarColor(b.severity); });

        state.bottleneckChart = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'เวลารอเฉลี่ย (นาที)',
                    data: values,
                    backgroundColor: colors,
                    borderRadius: 6,
                    barThickness: 20
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                var b = items[ctx.dataIndex] || {};
                                return [
                                    'เฉลี่ย: ' + fmtNum(b.avg_min, 1) + ' นาที',
                                    'Median: ' + fmtNum(b.median_min, 1) + ' น. | P90: ' + fmtNum(b.p90_min, 1) + ' น.',
                                    'จำนวน: ' + fmtInt(b.visit_count) + ' เคส'
                                ];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        title: { display: true, text: 'นาที (Mean)' },
                        grid: { color: '#f1f5f9' }
                    },
                    y: {
                        grid: { display: false },
                        ticks: { font: { family: 'Sarabun', size: 12, weight: '600' } }
                    }
                }
            }
        });
    }

    function renderDeptJourneyChart(departments) {
        var canvas = document.getElementById('qfDeptJourneyChart');
        if (!canvas || typeof window.Chart === 'undefined') return;

        if (state.deptJourneyChart) {
            state.deptJourneyChart.destroy();
            state.deptJourneyChart = null;
        }

        var topDepts = (Array.isArray(departments) ? departments : [])
            .slice()
            .sort(function (a, b) { return (toNum(b.visit_count) || 0) - (toNum(a.visit_count) || 0); })
            .slice(0, 10);

        var labels = topDepts.map(function (d) {
            var nm = String(d.department || d.depcode || '');
            return nm.length > 22 ? (nm.slice(0, 21) + '…') : nm;
        });

        function extractStage(d, key) {
            var sb = d.stage_breakdown || {};
            return toNum(sb[key]) || 0;
        }

        var segments = [
            { key: 'wait_open_to_screen', label: 'รอซักประวัติ', color: '#94a3b8' },
            { key: 'service_screen', label: 'ซักประวัติ', color: '#38bdf8' },
            { key: 'wait_to_doctor', label: 'รอพบแพทย์', color: '#f59e0b' },
            { key: 'lab_turnaround', label: 'รอผลแลป', color: '#8b5cf6' },
            { key: 'service_doctor', label: 'พบแพทย์', color: '#2563eb' },
            { key: 'post_doctor', label: 'หลังพบแพทย์', color: '#14b8a6' },
            { key: 'wait_and_finance', label: 'การเงิน', color: '#f97316' },
            { key: 'wait_and_rx', label: 'ห้องยา', color: '#10b981' }
        ];

        var datasets = segments.map(function (seg) {
            return {
                label: seg.label,
                data: topDepts.map(function (d) { return extractStage(d, seg.key); }),
                backgroundColor: seg.color,
                borderRadius: 2
            };
        });

        var targetMin = (state.report && state.report.summary && toNum(state.report.summary.target_total_min)) || 120;
        var targetLinePlugin = {
            id: 'qfTarget120Line',
            afterDatasetsDraw: function (chart) {
                var yScale = chart.scales && chart.scales.y;
                var area = chart.chartArea;
                if (!yScale || !area) return;
                var yPos = yScale.getPixelForValue(targetMin);
                if (yPos < area.top || yPos > area.bottom) return;
                var ctx = chart.ctx;
                ctx.save();
                ctx.beginPath();
                ctx.setLineDash([6, 4]);
                ctx.lineWidth = 2;
                ctx.strokeStyle = '#dc2626';
                ctx.moveTo(area.left, yPos);
                ctx.lineTo(area.right, yPos);
                ctx.stroke();
                ctx.setLineDash([]);
                ctx.fillStyle = '#dc2626';
                ctx.font = '700 11.5px Sarabun, sans-serif';
                ctx.textAlign = 'right';
                ctx.fillText('เป้าหมาย ≤ ' + targetMin + ' นาที', area.right - 4, yPos - 6);
                ctx.restore();
            }
        };

        state.deptJourneyChart = new window.Chart(canvas, {
            type: 'bar',
            data: { labels: labels, datasets: datasets },
            plugins: [targetLinePlugin],
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 10, font: { family: 'Sarabun', size: 11.5 } }
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: function (ctx) {
                                var val = toNum(ctx.raw) || 0;
                                if (val <= 0) return null;
                                return ctx.dataset.label + ': ' + fmtNum(val, 1) + ' นาที';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        stacked: true,
                        grid: { display: false },
                        ticks: { font: { family: 'Sarabun', size: 11 } }
                    },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        suggestedMax: targetMin + 20,
                        title: { display: true, text: 'นาทีเฉลี่ย (เส้นแดง = เป้า ' + targetMin + ' น.)' },
                        grid: { color: '#f1f5f9' }
                    }
                }
            }
        });
    }

    /* ================= 4B. Executive MOPH 2570 Analytics ================= */

    function renderCohortMatrix(cohorts) {
        var tbody = document.getElementById('qfCohortTableBody');
        if (!tbody) return;

        var list = Array.isArray(cohorts) ? cohorts : [];
        if (list.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="qf-empty-row">ไม่มีข้อมูลแยกตาม 4 กลุ่มผู้ป่วยในช่วงวันที่ที่เลือก</td></tr>';
            return;
        }

        var targetMin = (state.report && state.report.summary && toNum(state.report.summary.target_total_min)) || 120;
        var html = '';
        for (var i = 0; i < list.length; i++) {
            var c = list[i] || {};
            var passPct = toNum(c.pass_120_pct);
            var avgTot = toNum(c.avg_total_min);
            var passCls = passPct === null ? '' : (passPct >= 80 ? 'qf-text-ok' : (passPct >= 60 ? 'qf-text-warn' : 'qf-text-crit'));
            var avgCls = avgTot === null ? '' : (avgTot <= 90 ? 'qf-text-ok' : (avgTot <= targetMin ? 'qf-text-warn' : 'qf-text-crit'));
            var bnText = c.main_bottleneck && c.main_bottleneck !== '-' ? String(c.main_bottleneck) : 'ไม่พบคอขวดเด่น';
            var bnCls = c.main_bottleneck && c.main_bottleneck !== '-' ? 'qf-cohort-bottleneck' : 'qf-cohort-bottleneck is-none';

            html += '<tr>' +
                '<td><strong style="color:#0f2a5f;">' + escapeHtml(c.label || c.group_key || '—') + '</strong></td>' +
                '<td class="is-right qf-num"><strong>' + escapeHtml(fmtInt(c.visit_count)) + '</strong></td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtInt(c.valid_visits)) + '</td>' +
                '<td class="is-right qf-num"><strong class="' + passCls + '">' + escapeHtml(passPct !== null ? fmtPct(passPct) : '—') + '</strong></td>' +
                '<td class="is-right qf-num"><strong class="' + avgCls + '">' + escapeHtml(fmtNum(c.avg_total_min, 1)) + '</strong></td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtNum(c.median_total_min, 1)) + '</td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtNum(c.avg_wait_screen_min, 1)) + '</td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtNum(c.avg_wait_doctor_min, 1)) + '</td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtNum(c.avg_pharmacy_min, 1)) + '</td>' +
                '<td><span class="' + bnCls + '">' + escapeHtml(bnText) + '</span></td>' +
            '</tr>';
        }
        tbody.innerHTML = html;
    }

    function renderDataQuality(dq) {
        var box = document.getElementById('qfDataQualityBox');
        if (!box) return;

        var d = dq && typeof dq === 'object' ? dq : {};
        var total = toNum(d.total_visits) || 0;
        if (total <= 0) {
            box.innerHTML = '<div class="qf-empty-row">ไม่มีข้อมูลประเมินความครบถ้วนการลงเวลา</div>';
            return;
        }

        var pctScreen = Math.max(0, Math.min(100, toNum(d.pct_screen) || 0));
        var pctDoctor = Math.max(0, Math.min(100, toNum(d.pct_doctor) || 0));
        var pctExit = Math.max(0, Math.min(100, toNum(d.pct_exit) || 0));
        var fullPct = Math.max(0, Math.min(100, toNum(d.full_completeness_pct) || 0));
        var passes = typeof d.passes_80_pct === 'boolean' ? d.passes_80_pct : (fullPct >= 80);
        var statusText = d.status_label || (passes ? 'ผ่านเกณฑ์ (≥80%)' : 'ควรปรับปรุง (<80%)');

        function barClass(pct) {
            if (pct >= 80) return 'is-pass';
            if (pct >= 60) return 'is-warn';
            return 'is-crit';
        }

        function dqRow(label, pct) {
            return '<div class="qf-dq-item">' +
                '<div class="qf-dq-item-head">' +
                    '<span>' + escapeHtml(label) + '</span>' +
                    '<strong class="qf-num ' + (pct >= 80 ? 'qf-text-ok' : (pct >= 60 ? 'qf-text-warn' : 'qf-text-crit')) + '">' + escapeHtml(fmtPct(pct)) + '</strong>' +
                '</div>' +
                '<div class="qf-dq-bar-track" title="เกณฑ์ สธ. ≥ 80%">' +
                    '<div class="qf-dq-bar-fill ' + barClass(pct) + '" style="width:' + pct.toFixed(1) + '%;"></div>' +
                    '<span class="qf-dq-threshold" title="เส้นเกณฑ์ สธ. 80%"></span>' +
                '</div>' +
            '</div>';
        }

        var badgeHtml = passes
            ? '<span class="qf-badge qf-badge-ok"><span class="qf-dot qf-dot-ok"></span>' + escapeHtml(statusText) + '</span>'
            : '<span class="qf-badge qf-badge-warn"><span class="qf-dot qf-dot-warn"></span>' + escapeHtml(statusText) + '</span>';

        box.innerHTML =
            '<div class="qf-dq-hero ' + (passes ? 'is-pass' : 'is-warn') + '">' +
                '<div class="qf-dq-score-wrap">' +
                    '<span class="qf-dq-score-lbl">ความครบถ้วนการลงเวลาทั้งเส้นทาง</span>' +
                    '<div class="qf-dq-score">' + escapeHtml(fmtPct(fullPct)) + '</div>' +
                '</div>' +
                badgeHtml +
            '</div>' +
            '<div class="qf-dq-list">' +
                dqRow('1. ลงเวลาซักประวัติ (Screen)', pctScreen) +
                dqRow('2. ลงเวลาพบแพทย์ (Doctor)', pctDoctor) +
                dqRow('3. ลงเวลาจบการบริการ / ห้องยา (Exit)', pctExit) +
            '</div>' +
            '<div class="qf-dq-foot">' +
                '<span>ฐานประเมิน: <strong>' + escapeHtml(fmtInt(total)) + '</strong> Visit</span>' +
                '<span>เส้นแนวตั้ง = เกณฑ์ สธ. 80%</span>' +
            '</div>';
    }

    function renderReliabilitySummary(data, filters) {
        var badgeEl = document.getElementById('qfRelModeBadge');
        var summaryEl = document.getElementById('qfRelSummaryList');
        var notesEl = document.getElementById('qfRelNotesList');
        if (!summaryEl || !notesEl) return;

        var s = (data && data.summary) || {};
        var dq = (data && data.data_quality) || {};
        var recon = s.reconciliation || {};
        var bottlenecks = Array.isArray(data && data.bottlenecks) ? data.bottlenecks : [];
        var cohorts = Array.isArray(data && data.cohort_matrix) ? data.cohort_matrix : [];
        var mmNodes = (data && data.mindmap && Array.isArray(data.mindmap.nodes)) ? data.mindmap.nodes : [];
        var f = filters || {};

        var isStandard = f.exclude_one_stop === '1' &&
            f.exclude_annual_blood === '1' &&
            f.exclude_abnormal === '1' &&
            f.exclude_lunch_break === '1' &&
            f.exclude_retroactive === '1' &&
            f.include_outliers === '0';
        var isRawAll = f.exclude_one_stop === '0' &&
            f.exclude_annual_blood === '0' &&
            f.exclude_abnormal === '0' &&
            f.exclude_lunch_break === '0' &&
            f.exclude_retroactive === '0' &&
            f.include_outliers === '1';

        var dqPct = toNum(dq.overall_pct);
        if (badgeEl) {
            badgeEl.classList.remove('is-high', 'is-warn', 'is-raw');
            if (f.only_lunch_break === '1') {
                badgeEl.classList.add('is-warn');
                badgeEl.innerHTML = '<i class="fas fa-utensils"></i> โหมดเจาะดูเฉพาะคนติดพักเที่ยง (12:00–13:00) • คลิกดูไทม์ไลน์ราย Visit ด้านล่างเพื่อหาสาเหตุ';
            } else if (isStandard) {
                badgeEl.classList.add('is-high');
                badgeEl.innerHTML = '<i class="fas fa-check-circle"></i> โหมดกรองมาตรฐาน OPD • น่าเชื่อถือสูง' +
                    (dqPct !== null ? (' (ความครบถ้วนเวลา ' + fmtPct(dqPct) + ')') : '');
            } else if (isRawAll) {
                badgeEl.classList.add('is-raw');
                badgeEl.innerHTML = '<i class="fas fa-exclamation-triangle"></i> โหมดยอดดิบ 100% ovst • ใช้เช็กยอด Visit (ไม่เหมาะรายงานเวลารอ)';
            } else {
                badgeEl.classList.add('is-warn');
                badgeEl.innerHTML = '<i class="fas fa-sliders-h"></i> โหมดกรองกำหนดเอง • ตรวจสอบตัวกรองที่ปิดไว้ก่อนใช้อ้างอิง';
            }
        }

        // ---- Column 1: Executive Summary ----
        var targetMin = toNum(s.target_total_min) || 120;
        var visits = toNum(s.visit_count) || 0;
        var rawVisits = toNum(recon.raw_total_visits) || visits;
        var avgTot = toNum(s.avg_total_min);
        var medTot = toNum(s.median_total_min);
        var p90Tot = toNum(s.p90_total_min);
        var passPct = toNum(s.within_120_pct);

        var summaryItems = [];
        if (visits === 0) {
            summaryItems.push('ไม่พบข้อมูลผู้ป่วยตามเงื่อนไขที่เลือก ลองขยายช่วงวันที่หรือสลับตัวกรองด้านบน');
        } else {
            var passTag = (passPct !== null && passPct >= 80)
                ? '<span class="qf-rel-tag is-ok">ผ่านเกณฑ์ดี</span>'
                : '<span class="qf-rel-tag is-warn">ต้องเร่งปรับปรุง</span>';
            summaryItems.push(
                passTag + 'ผ่านเป้าหมาย ≤ ' + escapeHtml(String(targetMin)) + ' นาที จำนวน <strong>' +
                escapeHtml(passPct !== null ? fmtPct(passPct) : '—') + '</strong> (' +
                escapeHtml(fmtInt(s.within_120_count)) + ' จาก ' + escapeHtml(fmtInt(s.valid_timed_visits || visits)) +
                ' รายที่คำนวณเวลาได้) • เฉลี่ย <strong>' + escapeHtml(fmtNum(avgTot, 1)) +
                ' น.</strong> / มัธยฐาน <strong>' + escapeHtml(fmtNum(medTot, 1)) +
                ' น.</strong> / P90 <strong>' + escapeHtml(fmtNum(p90Tot, 1)) + ' น.</strong>'
            );

            if (avgTot !== null && medTot !== null && (avgTot - medTot) >= 15) {
                summaryItems.push(
                    '<span class="qf-rel-tag is-info">ค่ากระจายตัว</span>ค่าเฉลี่ยสูงกว่ามัธยฐาน <strong>' +
                    escapeHtml(fmtNum(avgTot - medTot, 1)) + ' น.</strong> แสดงว่ามีผู้ป่วยบางกลุ่มรอนานมากดึงค่าเฉลี่ยขึ้น แนะนำดูค่า <strong>มัธยฐาน (Median)</strong> ควบคู่ด้วย'
                );
            }

            if (bottlenecks.length > 0) {
                var topBn = bottlenecks[0];
                summaryItems.push(
                    '<span class="qf-rel-tag is-warn">คอขวดอันดับ 1</span><strong>' +
                    escapeHtml(topBn.label || topBn.stage || '—') + '</strong> รอเฉลี่ย <strong>' +
                    escapeHtml(fmtNum(topBn.avg_min, 1)) + ' น.</strong> (P90: ' +
                    escapeHtml(fmtNum(topBn.p90_min, 1)) + ' น.) • ช่วงพีคทั้งโรงพยาบาลเวลา <strong>' +
                    escapeHtml((s.peak_slot && s.peak_slot.slot) || '—') + '</strong>'
                );
            }

            // Compare No-Lab vs With-Lab from cohort_matrix if available
            var noLabSum = 0, noLabCnt = 0, labSum = 0, labCnt = 0;
            for (var c = 0; c < cohorts.length; c++) {
                var co = cohorts[c] || {};
                var cv = toNum(co.valid_visits) || 0;
                var ca = toNum(co.avg_total_min);
                if (cv > 0 && ca !== null) {
                    if (String(co.key || '').indexOf('no_lab') !== -1) {
                        noLabSum += ca * cv; noLabCnt += cv;
                    } else if (String(co.key || '').indexOf('with_lab') !== -1) {
                        labSum += ca * cv; labCnt += cv;
                    }
                }
            }
            if (noLabCnt > 0 && labCnt > 0) {
                var avgNoLab = noLabSum / noLabCnt;
                var avgWithLab = labSum / labCnt;
                summaryItems.push(
                    '<span class="qf-rel-tag is-info">ผลกระทบ Lab/X-Ray</span>กลุ่มไม่มีแลปเฉลี่ย <strong>' +
                    escapeHtml(fmtNum(avgNoLab, 1)) + ' น.</strong> (' + escapeHtml(fmtInt(noLabCnt)) +
                    ' ราย) เทียบกับกลุ่มมี Lab/X-Ray เฉลี่ย <strong>' + escapeHtml(fmtNum(avgWithLab, 1)) +
                    ' น.</strong> (' + escapeHtml(fmtInt(labCnt)) + ' ราย, ต่างกัน +' +
                    escapeHtml(fmtNum(Math.max(0, avgWithLab - avgNoLab), 1)) + ' น.)'
                );
            }

            var diffRecon = Math.max(0, rawVisits - visits);
            summaryItems.push(
                '<span class="qf-rel-tag is-ok">กระทบยอด Visit</span>ยอดดิบ <code>ovst</code> <strong>' +
                escapeHtml(fmtInt(rawVisits)) + ' ราย</strong> → นำมาวิเคราะห์ <strong>' +
                escapeHtml(fmtInt(visits)) + ' ราย</strong>' +
                (diffRecon > 0
                    ? (' (คัดออกตามตัวกรองที่เปิดไว้ ' + escapeHtml(fmtInt(diffRecon)) + ' ราย — ดูรายละเอียดที่แถบสรุปยอดด้านบน หรือกด "ดูยอดดิบทั้งหมด" เพื่อตรวจสอบ)')
                    : ' (แสดงครบ 100% ของยอดดิบ ไม่มีการคัดออก)')
            );
        }

        summaryEl.innerHTML = summaryItems.map(function (t) { return '<li>' + t + '</li>'; }).join('');

        // ---- Column 2: Data Reliability Notes (Why data looks this way) ----
        var hasPostDoctorData = false;
        var doctorScreenSub = null;
        for (var ni = 0; ni < mmNodes.length; ni++) {
            var nd = mmNodes[ni] || {};
            if (nd.id === 'post_doctor' && (toNum(nd.visit_count) || 0) > 0) {
                hasPostDoctorData = true;
            }
            if (nd.id === 'doctor' && Array.isArray(nd.sub_items)) {
                for (var si = 0; si < nd.sub_items.length; si++) {
                    if (String(nd.sub_items[si].type_code || '').toUpperCase() === 'OPD-SCREEN') {
                        doctorScreenSub = nd.sub_items[si];
                    }
                }
            }
        }

        var notes = [];
        if (!isStandard) {
            notes.push(
                '<strong>กำลังปิดตัวกรองบางข้อ:</strong> ตัวเลขเวลารอคอยอาจสูงหรือต่ำกว่าความจริงเนื่องจากมีเคส One-Stop / Admit / ER / ติดพักเที่ยง หรือการบันทึกย้อนหลังปนอยู่ — หากต้องการนำไปรายงานผล สธ. แนะนำกดปุ่ม <strong>"กรองมาตรฐาน OPD (แนะนำ)"</strong> ด้านบน'
            );
        }
        notes.push(
            '<strong>เวลาให้บริการจริง (Service Time) เชื่อถือได้สูง:</strong> คำนวณจาก <code>service_time_second</code> ใน <code>ovst_service_time</code> เพื่อป้องกันปัญหาเจ้าหน้าที่เปิดหน้าจอค้างไว้ทั้งวันแล้วทำให้เวลาบวม'
        );
        notes.push(
            '<strong>เปิด Visit ล่วงหน้า / เช้ามืด (&lt;08:00 น.):</strong> หากคนไข้มาเปิด Visit หรือเจาะเลือดก่อนคลินิกเปิด เวลาที่รอคลินิกเปิดจะถูกนับรวมในช่วง <em>เปิด Visit → ซักประวัติ</em> สามารถใช้ตัวกรอง <strong>ช่วงเวลา "08:00–16:00"</strong> หรือแยกดู <strong>"ไม่มีแลป"</strong> เพื่อเปรียบเทียบได้โดยไม่เสียข้อมูล'
        );
        notes.push(
            '<strong>จุดหลังพบแพทย์ (008):</strong> ' +
            (hasPostDoctorData
                ? 'พบข้อมูลลงเวลาจุดหลังพบแพทย์ในช่วงวันที่เลือก'
                : 'ในช่วงวันที่เลือก <strong>ไม่มีการลงเวลาจุด 008 ใน HOSxP (0 ราย)</strong> เวลารอหลังพบแพทย์จึงถูกรวมอยู่ในช่วง <em>ห้องตรวจ → การเงิน / ห้องยา</em> แทน')
        );
        notes.push(
            '<strong>ห้องยา (010) และห้องการเงิน (007):</strong> ระบบอิงเวลาจาก <code>ovst_service_time</code> หากเจ้าหน้าที่กดปิดบิลสิทธิบัตรทอง/ข้าราชการ หรือกดยืนยันจ่ายยาช้ากว่าเวลาที่คนไข้รับยาจริงภายใน 10–30 นาที จะทำให้เวลารวมสูงขึ้นเล็กน้อย (เคสที่กดย้อนหลังเกินเกณฑ์จะถูกตัดเมื่อเปิดสวิตช์ <em>ตัดบันทึกย้อนหลัง</em>)'
        );
        if (doctorScreenSub && (toNum(doctorScreenSub.visit_count) || 0) > 0) {
            notes.push(
                '<strong>ห้องตรวจ (009) พบ "เปิดหน้าซักประวัติในห้องตรวจ" (' + escapeHtml(fmtInt(doctorScreenSub.visit_count)) + ' ราย):</strong> เกิดจากเครื่องคอมพิวเตอร์ในห้องตรวจแพทย์เปิดหน้าจอซักประวัติเพื่อแก้ไขข้อมูล (ไม่ใช่พยาบาลมาใช้ห้องตรวจ) ระบบแยกแสดงให้ตรวจสอบได้และไม่นำไปปนกับเวลาซักประวัติของพยาบาล'
            );
        }
        notes.push(
            '<strong>เส้นเชื่อม Lab ที่แสดงว่า "ทำคู่ขนาน":</strong> หมายถึงมีการสั่งหรือรับสิ่งส่งตรวจทางห้องปฏิบัติการคู่ขนานก่อนที่ขั้นตอนก่อนหน้าจะกดเสร็จสิ้น (เวลาซ้อนทับกัน ไม่ใช่เวลารอติดลบ)'
        );

        notesEl.innerHTML = notes.map(function (t) { return '<li>' + t + '</li>'; }).join('');
    }

    function renderTimePeriods(periods) {
        var tbody = document.getElementById('qfTimePeriodsBody');
        if (!tbody) return;

        var list = (Array.isArray(periods) ? periods : []).slice().sort(function (a, b) {
            return (toNum(a.order) || 99) - (toNum(b.order) || 99);
        });

        if (list.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="qf-empty-row">ไม่มีข้อมูลสรุปตามช่วงเวลาบริการ</td></tr>';
            return;
        }

        var targetMin = (state.report && state.report.summary && toNum(state.report.summary.target_total_min)) || 120;
        var html = '';
        for (var i = 0; i < list.length; i++) {
            var p = list[i] || {};
            var passPct = toNum(p.pass_120_pct);
            var avgTot = toNum(p.avg_total_min);
            var passCls = passPct === null ? '' : (passPct >= 80 ? 'qf-text-ok' : (passPct >= 60 ? 'qf-text-warn' : 'qf-text-crit'));
            var avgCls = avgTot === null ? '' : (avgTot <= 90 ? 'qf-text-ok' : (avgTot <= targetMin ? 'qf-text-warn' : 'qf-text-crit'));

            html += '<tr>' +
                '<td><strong style="color:#0f2a5f;">' + escapeHtml(p.label || p.key || '—') + '</strong></td>' +
                '<td class="is-right qf-num"><strong>' + escapeHtml(fmtInt(p.visit_count)) + '</strong></td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtInt(p.valid_visits)) + '</td>' +
                '<td class="is-right qf-num"><strong class="' + passCls + '">' + escapeHtml(passPct !== null ? fmtPct(passPct) : '—') + '</strong></td>' +
                '<td class="is-right qf-num"><strong class="' + avgCls + '">' + escapeHtml(fmtNum(p.avg_total_min, 1)) + '</strong></td>' +
                '<td class="is-right qf-num">' + escapeHtml(fmtNum(p.median_total_min, 1)) + '</td>' +
            '</tr>';
        }
        tbody.innerHTML = html;
    }

    function renderTrendChart(trends) {
        var canvas = document.getElementById('qfTrendChart');
        if (!canvas || typeof window.Chart === 'undefined') return;

        if (state.trendChart) {
            state.trendChart.destroy();
            state.trendChart = null;
        }

        var t = trends && typeof trends === 'object' ? trends : {};
        var mode = state.trendMode === 'weekly' ? 'weekly' : 'daily';
        var rows = Array.isArray(t[mode]) ? t[mode] : [];

        var labels = rows.map(function (r) {
            return mode === 'weekly'
                ? (r.week_label || r.year_week || '—')
                : (r.date_th || r.date || '—');
        });
        var passData = rows.map(function (r) { return toNum(r.pass_120_pct); });
        var avgData = rows.map(function (r) { return toNum(r.avg_total_min); });

        state.trendChart = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        type: 'bar',
                        label: '% ผ่าน ≤120 น.',
                        data: passData,
                        yAxisID: 'yPct',
                        backgroundColor: 'rgba(16, 185, 129, 0.72)',
                        borderColor: '#059669',
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 32,
                        order: 2
                    },
                    {
                        type: 'line',
                        label: 'เวลาเฉลี่ยทั้งระบบ (นาที)',
                        data: avgData,
                        yAxisID: 'yMin',
                        borderColor: '#1d4ed8',
                        backgroundColor: 'rgba(29, 78, 216, 0.12)',
                        pointBackgroundColor: '#1d4ed8',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        borderWidth: 2.5,
                        tension: 0.25,
                        fill: false,
                        order: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 12, font: { family: 'Sarabun', size: 12 } }
                    },
                    tooltip: {
                        callbacks: {
                            afterBody: function (items) {
                                var idx = items && items[0] ? items[0].dataIndex : -1;
                                var row = idx >= 0 ? rows[idx] : null;
                                if (!row) return '';
                                return 'จำนวน Visit: ' + fmtInt(row.visit_count) + ' ราย (Valid: ' + fmtInt(row.valid_visits) + ')';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'Sarabun', size: 11.5 } }
                    },
                    yPct: {
                        type: 'linear',
                        position: 'left',
                        min: 0,
                        max: 100,
                        title: { display: true, text: '% ผ่าน ≤120 น.' },
                        grid: { color: '#f1f5f9' }
                    },
                    yMin: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        suggestedMax: 150,
                        title: { display: true, text: 'นาทีเฉลี่ย' },
                        grid: { drawOnChartArea: false }
                    }
                }
            }
        });
    }

    /* ================= 5. Time-of-Day Density Heatmap ================= */

    function heatColorCount(value, maxVal) {
        if (!value || value <= 0) return { bg: '#ffffff', fg: '#cbd5e1' };
        var ratio = Math.min(1, value / Math.max(1, maxVal));
        // Soft blue -> rich navy blue ramp
        var alpha = 0.12 + ratio * 0.82;
        var fg = ratio > 0.55 ? '#ffffff' : '#0f2a5f';
        return { bg: 'rgba(29, 78, 216, ' + alpha.toFixed(2) + ')', fg: fg };
    }

    function heatColorWait(value) {
        if (value === null || value === undefined || value <= 0) {
            return { bg: '#ffffff', fg: '#cbd5e1' };
        }
        var slaWait = (CONFIG.sla && CONFIG.sla.wait_between_points) ? CONFIG.sla.wait_between_points : { ok: 15, warn: 30 };
        var okLim = toNum(slaWait.ok) || 15;
        var warnLim = toNum(slaWait.warn) || 30;
        if (value <= okLim) {
            var a1 = 0.18 + (value / okLim) * 0.32;
            return { bg: 'rgba(16, 185, 129, ' + a1.toFixed(2) + ')', fg: '#065f46' };
        }
        if (value <= warnLim) {
            var a2 = 0.25 + ((value - okLim) / Math.max(1, warnLim - okLim)) * 0.45;
            return { bg: 'rgba(245, 158, 11, ' + a2.toFixed(2) + ')', fg: '#78350f' };
        }
        var a3 = Math.min(0.88, 0.35 + ((value - warnLim) / 30) * 0.53);
        return { bg: 'rgba(239, 68, 68, ' + a3.toFixed(2) + ')', fg: a3 > 0.6 ? '#ffffff' : '#991b1b' };
    }

    function renderHeatmap(density) {
        var wrap = document.getElementById('qfHeatmapContainer');
        var scaleBar = document.getElementById('qfHeatmapScaleBar');
        var scaleText = document.getElementById('qfHeatmapScaleText');
        if (!wrap) return;

        var slots = Array.isArray(density.slots) ? density.slots : [];
        var wave = Array.isArray(density.hospital_wave) ? density.hospital_wave : [];
        var rows = Array.isArray(density.rows) ? density.rows : [];
        var metric = state.heatmapMetric;

        if (scaleBar && scaleText) {
            if (metric === 'wait') {
                scaleBar.style.background = 'linear-gradient(90deg, #dcfce7, #fde68a, #fca5a5, #dc2626)';
                scaleText.textContent = 'สเกลสี: เขียว (เร็ว) → เหลือง (เฝ้าระวัง) → แดง (รอนาน)';
            } else {
                scaleBar.style.background = 'linear-gradient(90deg, #eff6ff, #93c5fd, #2563eb, #1e3a8a)';
                scaleText.textContent = 'สเกลสี: อ่อน (ผู้ป่วยน้อย) → เข้ม (หนาแน่นสูงสุด)';
            }
        }

        if (slots.length === 0 || (wave.length === 0 && rows.length === 0)) {
            wrap.innerHTML = '<div class="qf-empty-row">ไม่มีข้อมูลความหนาแน่นรายช่วงเวลา</div>';
            return;
        }

        // Index hospital_wave by slot
        var waveBySlot = {};
        var maxWaveCount = 1;
        for (var w = 0; w < wave.length; w++) {
            waveBySlot[wave[w].slot] = wave[w];
            var wc = toNum(wave[w].visit_count) || toNum(wave[w].event_count) || 0;
            if (wc > maxWaveCount) maxWaveCount = wc;
        }

        var maxDeptCount = 1;
        for (var r = 0; r < rows.length; r++) {
            var cells = rows[r].cells || {};
            for (var s = 0; s < slots.length; s++) {
                var cObj = cells[slots[s]];
                if (cObj && (toNum(cObj.count) || 0) > maxDeptCount) {
                    maxDeptCount = toNum(cObj.count);
                }
            }
        }

        var html = '<table class="qf-heatmap-table"><thead><tr>' +
            '<th class="qf-hm-sticky-col">แผนก / จุดบริการ</th>';
        for (var si = 0; si < slots.length; si++) {
            html += '<th>' + escapeHtml(slots[si]) + '</th>';
        }
        html += '<th>รวม / พีค</th></tr></thead><tbody>';

        // Pinned top row: Hospital Arrival Wave
        var waveTotal = 0;
        html += '<tr class="qf-hm-wave-row">' +
            '<td class="qf-hm-sticky-col"><i class="fas fa-hospital" style="margin-right:6px;color:#1d4ed8;"></i>ภาพรวมโรงพยาบาล (Arrival Wave)</td>';
        for (var ws = 0; ws < slots.length; ws++) {
            var slotKey = slots[ws];
            var wItem = waveBySlot[slotKey] || null;
            var wCount = wItem ? (toNum(wItem.visit_count) || 0) : 0;
            var wEvents = wItem ? (toNum(wItem.event_count) || 0) : 0;
            var wWait = wItem ? toNum(wItem.avg_wait_min) : null;
            waveTotal += wCount;

            if (wCount <= 0 && wEvents <= 0) {
                html += '<td class="qf-hm-cell qf-hm-cell-empty">—</td>';
            } else {
                var colStyle = metric === 'wait' ? heatColorWait(wWait) : heatColorCount(wCount, maxWaveCount);
                var disp = metric === 'wait' ? fmtNum(wWait, 1) : fmtInt(wCount);
                html += '<td class="qf-hm-cell" style="background:' + colStyle.bg + ';color:' + colStyle.fg + ';" ' +
                    'data-hm-title="ภาพรวมโรงพยาบาล (' + escapeHtml(slotKey) + ')" ' +
                    'data-hm-count="' + escapeHtml(String(wCount)) + '" ' +
                    'data-hm-wait="' + escapeHtml(wWait === null ? '' : String(wWait)) + '" ' +
                    'data-hm-svc="">' + escapeHtml(disp) + '</td>';
            }
        }
        html += '<td style="background:#eff6ff;color:#0f2a5f;font-weight:800;">' + escapeHtml(fmtInt(waveTotal)) + '</td></tr>';

        // Department rows
        for (var ri = 0; ri < rows.length; ri++) {
            var row = rows[ri];
            var rowCells = row.cells || {};
            var depLabel = (row.depcode ? (row.depcode + ' ') : '') + (row.department || '');
            html += '<tr>' +
                '<td class="qf-hm-sticky-col" title="' + escapeHtml(depLabel) + '"><strong>' +
                escapeHtml(row.depcode || '') + '</strong> ' + escapeHtml(row.department || '') + '</td>';

            for (var cj = 0; cj < slots.length; cj++) {
                var sk = slots[cj];
                var cell = rowCells[sk] || null;
                var cnt = cell ? (toNum(cell.count) || 0) : 0;
                var waitM = cell ? toNum(cell.avg_wait_min) : null;
                var svcM = cell ? toNum(cell.avg_service_min) : null;

                if (cnt <= 0) {
                    html += '<td class="qf-hm-cell qf-hm-cell-empty">—</td>';
                } else {
                    var sty = metric === 'wait' ? heatColorWait(waitM) : heatColorCount(cnt, maxDeptCount);
                    var txt = metric === 'wait' ? fmtNum(waitM, 1) : fmtInt(cnt);
                    html += '<td class="qf-hm-cell" style="background:' + sty.bg + ';color:' + sty.fg + ';" ' +
                        'data-hm-title="' + escapeHtml(depLabel + ' (' + sk + ')') + '" ' +
                        'data-hm-count="' + escapeHtml(String(cnt)) + '" ' +
                        'data-hm-wait="' + escapeHtml(waitM === null ? '' : String(waitM)) + '" ' +
                        'data-hm-svc="' + escapeHtml(svcM === null ? '' : String(svcM)) + '">' +
                        escapeHtml(txt) + '</td>';
                }
            }
            html += '<td style="font-weight:700;color:#334155;">' + escapeHtml(fmtInt(row.total_events)) +
                (row.peak_slot ? (' <span style="font-size:10.5px;color:#1d4ed8;">(' + escapeHtml(row.peak_slot) + ')</span>') : '') +
                '</td></tr>';
        }

        html += '</tbody></table>';
        wrap.innerHTML = html;

        // Bind hover tooltip via delegation
        var tooltipEl = document.getElementById('qfTooltip');
        if (!tooltipEl) return;

        wrap.onmousemove = function (ev) {
            var td = ev.target.closest('td[data-hm-title]');
            if (!td) {
                tooltipEl.classList.remove('is-show');
                return;
            }
            var tTitle = td.getAttribute('data-hm-title');
            var tCount = td.getAttribute('data-hm-count');
            var tWait = td.getAttribute('data-hm-wait');
            var tSvc = td.getAttribute('data-hm-svc');

            var tipHtml = '<div class="qf-tooltip-title">' + escapeHtml(tTitle) + '</div>' +
                '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">จำนวนผู้รับบริการ</span><span class="qf-tooltip-val">' + escapeHtml(fmtInt(tCount)) + ' คน</span></div>' +
                '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">เวลารอคอยเฉลี่ย</span><span class="qf-tooltip-val">' + escapeHtml(tWait !== '' ? fmtMin(tWait) : '—') + '</span></div>';
            if (tSvc !== '') {
                tipHtml += '<div class="qf-tooltip-row"><span class="qf-tooltip-lbl">เวลาให้บริการเฉลี่ย</span><span class="qf-tooltip-val">' + escapeHtml(fmtMin(tSvc)) + '</span></div>';
            }
            tooltipEl.innerHTML = tipHtml;
            tooltipEl.classList.add('is-show');

            var pad = 14;
            var rect = tooltipEl.getBoundingClientRect();
            var left = ev.clientX + pad;
            var top = ev.clientY + pad;
            if (left + rect.width > window.innerWidth - 10) left = ev.clientX - rect.width - pad;
            if (top + rect.height > window.innerHeight - 10) top = ev.clientY - rect.height - pad;
            tooltipEl.style.left = Math.max(8, left) + 'px';
            tooltipEl.style.top = Math.max(8, top) + 'px';
        };

        wrap.onmouseleave = function () {
            tooltipEl.classList.remove('is-show');
        };
    }

    /* ================= 6. Full Department Summary Table (Vanilla JS) ================= */

    function renderDepartmentsTable(departments) {
        var tbody = document.getElementById('qfDeptTableBody');
        var countEl = document.getElementById('qfDeptTableCount');
        if (!tbody) return;

        var list = (Array.isArray(departments) ? departments : []).slice();
        var q = state.deptSearch.trim().toLowerCase();

        var allowedGroups = { all: true, main_opd: true, fin_rx: true, ancillary: true };
        var activeGroup = allowedGroups[state.deptGroup] ? state.deptGroup : 'all';
        if (activeGroup !== 'all') {
            list = list.filter(function (d) {
                if (activeGroup === 'fin_rx') {
                    return d.group === 'finance' || d.group === 'pharmacy';
                }
                return d.group === activeGroup;
            });
        }

        if (q) {
            list = list.filter(function (d) {
                var hay = ((d.depcode || '') + ' ' + (d.department || '') + ' ' + (d.group_label || '')).toLowerCase();
                return hay.indexOf(q) !== -1;
            });
        }

        var key = state.deptSortKey;
        var dir = state.deptSortDir === 'asc' ? 1 : -1;
        list.sort(function (a, b) {
            var va = a[key];
            var vb = b[key];
            if (key === 'depcode' || key === 'department' || key === 'group_label' || key === 'peak_slot') {
                return String(va || '').localeCompare(String(vb || ''), 'th') * dir;
            }
            return ((toNum(va) || 0) - (toNum(vb) || 0)) * dir;
        });

        if (countEl) {
            countEl.textContent = 'แสดง ' + fmtInt(list.length) + ' แผนก/จุดบริการ';
        }

        // Update sort header indicators
        var ths = document.querySelectorAll('#qfDeptTable thead th.qf-sortable');
        for (var h = 0; h < ths.length; h++) {
            var k = ths[h].getAttribute('data-sort');
            ths[h].classList.toggle('is-asc', k === key && state.deptSortDir === 'asc');
            ths[h].classList.toggle('is-desc', k === key && state.deptSortDir === 'desc');
        }

        if (list.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="qf-empty-row">ไม่พบแผนกที่ตรงกับเงื่อนไขการค้นหา</td></tr>';
            return;
        }

        var targetMin = (state.report && state.report.summary && toNum(state.report.summary.target_total_min)) || 120;
        var html = '';
        for (var i = 0; i < list.length; i++) {
            var d = list[i];
            var w120 = toNum(d.within_120_pct);
            var over120 = toNum(d.over_120_count) || 0;
            var avgTot = toNum(d.avg_total_visit_min) || 0;
            var totCls = avgTot > targetMin ? 'qf-text-crit' : (avgTot > 90 ? 'qf-text-warn' : 'qf-text-ok');
            var passCls = w120 === null ? '' : (w120 >= 80 ? 'qf-text-ok' : (w120 >= 60 ? 'qf-text-warn' : 'qf-text-crit'));
            html += '<tr>' +
                '<td><strong>' + escapeHtml(d.depcode || '—') + '</strong></td>' +
                '<td>' +
                    '<div style="font-weight:700;color:#0f2a5f;">' + escapeHtml(d.department || '—') + '</div>' +
                    '<span class="qf-sub-metric">' + escapeHtml(d.group_label || d.group || '') + '</span>' +
                '</td>' +
                '<td class="is-right"><strong>' + escapeHtml(fmtInt(d.visit_count)) + '</strong>' +
                    '<span class="qf-sub-metric">' + escapeHtml(fmtInt(d.event_count)) + ' รายการ</span></td>' +
                '<td class="is-right"><strong>' + escapeHtml(fmtNum(d.avg_wait_in_min, 1)) + '</strong>' +
                    '<span class="qf-sub-metric">Med ' + escapeHtml(fmtNum(d.median_wait_in_min, 1)) + ' | P90 ' + escapeHtml(fmtNum(d.p90_wait_in_min, 1)) + '</span></td>' +
                '<td class="is-right"><strong>' + escapeHtml(fmtNum(d.avg_service_min, 1)) + '</strong>' +
                    '<span class="qf-sub-metric">Med ' + escapeHtml(fmtNum(d.median_service_min, 1)) + ' | P90 ' + escapeHtml(fmtNum(d.p90_service_min, 1)) + '</span></td>' +
                '<td class="is-right"><strong class="' + totCls + '">' + escapeHtml(fmtNum(d.avg_total_visit_min, 1)) + '</strong>' +
                    '<span class="qf-sub-metric">Med ' + escapeHtml(fmtNum(d.median_total_visit_min, 1)) + ' | P90 ' + escapeHtml(fmtNum(d.p90_total_visit_min, 1)) + '</span></td>' +
                '<td class="is-right"><strong class="' + passCls + '">' + escapeHtml(w120 !== null ? fmtPct(w120) : '—') + '</strong>' +
                    '<span class="qf-sub-metric">เกินเป้า ' + escapeHtml(fmtInt(over120)) + ' ราย</span></td>' +
                '<td class="is-center">' + escapeHtml(d.peak_slot || '—') +
                    (d.peak_count ? '<span class="qf-sub-metric">' + escapeHtml(fmtInt(d.peak_count)) + ' คน</span>' : '') + '</td>' +
                '<td class="is-center">' + severityBadgeHtml(d.severity) + '</td>' +
                '<td class="is-center">' +
                    '<button type="button" class="qf-btn qf-btn-ghost qf-btn-sm qf-dept-drill-btn" data-depcode="' + escapeHtml(d.depcode || '') + '">' +
                        '<i class="fas fa-search"></i> ดู Visit' +
                    '</button>' +
                '</td>' +
            '</tr>';
        }
        tbody.innerHTML = html;
    }

    /* ================= 7. PDPA-Safe Individual Visit Drill-Down ================= */

    function loadVisitsTable() {
        var tbody = document.getElementById('qfVisitsTableBody');
        if (!tbody) return;

        var mainFilters = collectMainFilters();
        var params = {
            start_date: mainFilters.start_date,
            end_date: mainFilters.end_date,
            time_window: mainFilters.time_window,
            day_type: mainFilters.day_type,
            visit_group: mainFilters.visit_group,
            lab_filter: mainFilters.lab_filter,
            exclude_one_stop: mainFilters.exclude_one_stop,
            exclude_annual_blood: mainFilters.exclude_annual_blood,
            exclude_abnormal: mainFilters.exclude_abnormal,
            exclude_lunch_break: mainFilters.exclude_lunch_break,
            exclude_retroactive: mainFilters.exclude_retroactive,
            include_outliers: mainFilters.include_outliers,
            depcode: state.visits.depcode || 'all',
            search: state.visits.search || '',
            min_wait: state.visits.minWait || '',
            sort: state.visits.sort || 'total_desc',
            page: state.visits.page,
            per_page: state.visits.perPage
        };

        if (state.visitsAbort) {
            state.visitsAbort.abort();
        }
        state.visitsAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;

        tbody.innerHTML = '<tr><td colspan="16" class="qf-empty-row"><i class="fas fa-spinner fa-spin"></i> กำลังโหลดรายการ Visit...</td></tr>';

        var url = (CONFIG.visitsUrl || '/queue-flow/visits') + '?' + buildQueryString(params);

        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: state.visitsAbort ? state.visitsAbort.signal : undefined
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (body) {
                    if (!res.ok || body.ok === false) {
                        var err = new Error(body.message || 'ไม่สามารถโหลดข้อมูลราย Visit ได้');
                        if (res.status === 401 && body.auth_required) {
                            err.authRequired = true;
                            err.loginUrl = body.login_url;
                        }
                        throw err;
                    }
                    return body;
                });
            })
            .then(function (data) {
                state.visits.page = toNum(data.page) || 1;
                state.visits.total = toNum(data.total) || 0;
                state.visits.lastPage = Math.max(1, toNum(data.last_page) || 1);
                renderVisitsRows(data.items || []);
                renderVisitsPagination();
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                if (err && err.authRequired) {
                    var loginHref = safeSameOriginLoginUrl(err.loginUrl, '/staff/login?next=%2Fqueue-flow');
                    tbody.innerHTML = '<tr><td colspan="16" class="qf-empty-row" style="padding:26px 16px;">' +
                        '<div style="display:inline-flex;flex-direction:column;align-items:center;gap:10px;max-width:480px;">' +
                        '<div style="color:#1e3a8a;font-weight:700;"><i class="fas fa-user-lock"></i> ' +
                        escapeHtml(err.message || 'กรุณาเข้าสู่ระบบเจ้าหน้าที่เพื่อดูข้อมูลราย Visit') + '</div>' +
                        '<div style="color:#64748b;font-size:12.5px;">ข้อมูลภาพรวม KPI กราฟ และ Mind-Map เปิดดูได้ปกติโดยไม่ต้องล็อกอิน</div>' +
                        '<a href="' + escapeHtml(loginHref) + '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;background:#0f766e;color:#fff;font-weight:700;text-decoration:none;font-size:13px;">' +
                        '<i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบเจ้าหน้าที่</a>' +
                        '</div></td></tr>';
                    return;
                }
                tbody.innerHTML = '<tr><td colspan="16" class="qf-empty-row" style="color:#991b1b;">' +
                    escapeHtml(err && err.message ? err.message : 'เกิดข้อผิดพลาดในการโหลดข้อมูลราย Visit') + '</td></tr>';
            });
    }

    function safeSameOriginLoginUrl(raw, fallback) {
        var str = String(raw || '').trim();
        if (!str) return fallback;
        try {
            var u = new URL(str, window.location.origin);
            if ((u.protocol === 'https:' || u.protocol === 'http:') && u.origin === window.location.origin) {
                return u.pathname + u.search + u.hash;
            }
        } catch (e) {
            return fallback;
        }
        return fallback;
    }

    function renderVisitsRows(items) {
        var tbody = document.getElementById('qfVisitsTableBody');
        if (!tbody) return;

        if (!Array.isArray(items) || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="16" class="qf-empty-row">ไม่พบรายการ Visit ที่ตรงกับเงื่อนไข</td></tr>';
            return;
        }

        var html = '';
        for (var i = 0; i < items.length; i++) {
            var v = items[i];
            var timeSpan = (v.open_time || '—') + ' – ' + (v.last_time || '—');
            var labTag = v.has_lab ? ' <i class="fas fa-flask" title="มีแลป" style="color:#7c3aed;font-size:11px;"></i>' : '';
            var vTok = v.visit_token || '';
            var vRef = v.visit_ref || '—';
            html += '<tr class="is-clickable" data-visit-token="' + escapeHtml(vTok) + '">' +
                '<td>' + escapeHtml(v.vstdate_th || v.vstdate || '—') + '</td>' +
                '<td class="is-center"><strong>' + escapeHtml(v.oqueue !== null && v.oqueue !== undefined ? v.oqueue : '—') + '</strong></td>' +
                '<td class="qf-num">' + escapeHtml(vRef) + labTag + '</td>' +
                '<td class="qf-num" style="white-space:nowrap;">' + escapeHtml(timeSpan) + '</td>' +
                '<td><div style="font-weight:700;">' + escapeHtml(v.main_department || v.main_dep || '—') + '</div>' +
                    '<span class="qf-sub-metric">' + escapeHtml(v.visit_type || '') + '</span></td>' +
                '<td><div class="qf-path-cell" title="' + escapeHtml(v.path_summary || '') + '">' + escapeHtml(v.path_summary || '—') + '</div></td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.wait_open_to_screen_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.service_screen_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.wait_to_doctor_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.lab_total_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.service_doctor_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.post_doctor_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.wait_finance_min, 1)) + '</td>' +
                '<td class="is-right">' + escapeHtml(fmtNum(v.wait_rx_min, 1)) + '</td>' +
                '<td class="is-right">' + severityBadgeHtml(v.severity, fmtNum(v.total_min, 1) + ' น.') + '</td>' +
                '<td class="is-center">' +
                    '<button type="button" class="qf-btn qf-btn-ghost qf-btn-sm qf-open-timeline-btn" data-visit-token="' + escapeHtml(vTok) + '">' +
                        '<i class="fas fa-stream"></i> ดู Timeline' +
                    '</button>' +
                '</td>' +
            '</tr>';
        }
        tbody.innerHTML = html;
    }

    function renderVisitsPagination() {
        var infoEl = document.getElementById('qfVisitsPageInfo');
        var prevBtn = document.getElementById('qfVisitsPrevBtn');
        var nextBtn = document.getElementById('qfVisitsNextBtn');
        var pageNumEl = document.getElementById('qfVisitsPageNum');

        var startIdx = state.visits.total === 0 ? 0 : ((state.visits.page - 1) * state.visits.perPage + 1);
        var endIdx = Math.min(state.visits.total, state.visits.page * state.visits.perPage);

        if (infoEl) {
            infoEl.textContent = 'แสดง ' + fmtInt(startIdx) + ' – ' + fmtInt(endIdx) + ' จากทั้งหมด ' + fmtInt(state.visits.total) + ' Visit';
        }
        if (pageNumEl) {
            pageNumEl.textContent = 'หน้า ' + state.visits.page + ' / ' + state.visits.lastPage;
        }
        if (prevBtn) prevBtn.disabled = state.visits.page <= 1;
        if (nextBtn) nextBtn.disabled = state.visits.page >= state.visits.lastPage;
    }

    /* ================= 8. Visit Timeline Modal ================= */

    function openVisitTimelineModal(visitToken) {
        if (!visitToken) return;
        var backdrop = document.getElementById('qfTimelineModal');
        var titleEl = document.getElementById('qfModalTitle');
        var subEl = document.getElementById('qfModalSub');
        var bodyEl = document.getElementById('qfModalBody');
        if (!backdrop || !bodyEl) return;

        titleEl.textContent = 'ไทม์ไลน์เส้นทางรับบริการ';
        subEl.textContent = 'กำลังโหลดรายละเอียดขั้นตอนจากระบบ...';
        bodyEl.innerHTML = '<div style="text-align:center;padding:36px;color:#64748b;"><i class="fas fa-spinner fa-spin fa-2x"></i><div style="margin-top:10px;">กำลังดึงข้อมูลไทม์ไลน์...</div></div>';
        backdrop.classList.add('is-open');

        if (state.timelineAbort) {
            state.timelineAbort.abort();
        }
        state.timelineAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;

        var base = (CONFIG.visitDetailBaseUrl || '/queue-flow/visits').replace(/\/+$/, '');
        var url = base + '/' + encodeURIComponent(visitToken);

        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: state.timelineAbort ? state.timelineAbort.signal : undefined
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (body) {
                    if (!res.ok || body.ok === false) {
                        var err = new Error(body.message || 'ไม่สามารถโหลดข้อมูลไทม์ไลน์ได้');
                        if (res.status === 401 && body.auth_required) {
                            err.authRequired = true;
                            err.loginUrl = body.login_url;
                        }
                        throw err;
                    }
                    return body;
                });
            })
            .then(function (data) {
                renderTimelineModalContent(data);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                if (err && err.authRequired) {
                    var loginHref = safeSameOriginLoginUrl(err.loginUrl, '/staff/login?next=%2Fqueue-flow');
                    subEl.textContent = 'ต้องยืนยันตัวตนเจ้าหน้าที่';
                    bodyEl.innerHTML = '<div style="text-align:center;padding:28px 16px;">' +
                        '<div style="color:#1e3a8a;font-weight:700;margin-bottom:8px;"><i class="fas fa-user-lock"></i> ' +
                        escapeHtml(err.message || 'กรุณาเข้าสู่ระบบเจ้าหน้าที่เพื่อดูไทม์ไลน์ราย Visit') + '</div>' +
                        '<a href="' + escapeHtml(loginHref) + '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;background:#0f766e;color:#fff;font-weight:700;text-decoration:none;font-size:13px;">' +
                        '<i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบเจ้าหน้าที่</a></div>';
                    return;
                }
                subEl.textContent = 'ไม่สามารถโหลดข้อมูลได้';
                bodyEl.innerHTML = '<div class="qf-banner qf-banner-error is-show"><i class="fas fa-exclamation-triangle"></i> ' +
                    escapeHtml(err && err.message ? err.message : 'เกิดข้อผิดพลาดในการโหลดข้อมูล') + '</div>';
            });
    }

    function renderTimelineModalContent(data) {
        var visit = data.visit || {};
        var steps = Array.isArray(data.steps) ? data.steps : [];
        var labs = Array.isArray(data.labs) ? data.labs : [];

        setElText('qfModalTitle', 'ไทม์ไลน์รับบริการ • คิว ' + (visit.oqueue !== null && visit.oqueue !== undefined ? visit.oqueue : '—') + ' (รหัส: ' + (visit.visit_ref || '—') + ')');
        setElText('qfModalSub', (visit.vstdate_th || '') + ' • เปิด Visit ' + (visit.open_time || '—') + ' • แผนกหลัก: ' + (visit.main_department || '—'));

        var bodyEl = document.getElementById('qfModalBody');
        if (!bodyEl) return;

        var html = '<div class="qf-tl-summary">' +
            '<div class="qf-tl-meta-item">วันที่: <strong>' + escapeHtml(visit.vstdate_th || '—') + '</strong></div>' +
            '<div class="qf-tl-meta-item">เลขคิว: <strong>' + escapeHtml(visit.oqueue !== null && visit.oqueue !== undefined ? visit.oqueue : '—') + '</strong></div>' +
            '<div class="qf-tl-meta-item">เปิด Visit: <strong>' + escapeHtml(visit.open_time || '—') + '</strong></div>' +
            '<div class="qf-tl-meta-item">เวลารวมทั้งระบบ: <strong>' + escapeHtml(fmtMin(visit.total_min)) + '</strong></div>' +
            '<div class="qf-tl-meta-item">ผลแลป: <strong>' + (visit.has_lab ? 'มีรายการแลป' : 'ไม่มีแลป') + '</strong></div>' +
        '</div>';

        if (steps.length === 0) {
            html += '<div class="qf-empty-row">ไม่พบข้อมูลบันทึกขั้นตอน (ovst_service_time) ของ Visit นี้</div>';
        } else {
            html += '<div class="qf-timeline">';
            for (var i = 0; i < steps.length; i++) {
                var st = steps[i];
                var waitBefore = toNum(st.wait_before_min);
                if (waitBefore !== null && waitBefore > 0) {
                    var waitSev = st.wait_severity || 'neutral';
                    var badgeCls = waitSev === 'critical' ? 'qf-badge-critical' : (waitSev === 'warn' ? 'qf-badge-warn' : 'qf-badge-ok');
                    html += '<div class="qf-tl-wait-gap ' + badgeCls + '">' +
                        '<i class="fas fa-hourglass-half"></i> รอระหว่างจุด ' + escapeHtml(fmtNum(waitBefore, 1)) + ' นาที' +
                    '</div>';
                }

                var timeRange = (st.begin_time || '—') + (st.end_time ? (' – ' + st.end_time) : '');
                var isExcludedStep = !!(st.is_batch_billing || st.is_audit_anomaly);
                var stepNoteBadge = st.is_batch_billing
                    ? ' <span class="qf-badge qf-badge-warn" style="font-size:11px;margin-left:6px;"><i class="fas fa-receipt"></i> ปิดบิลย้อนหลังหลังรับยา (ไม่นับรวมเวลากลับบ้าน)</span>'
                    : (st.is_retroactive_rx
                        ? ' <span class="qf-badge qf-badge-warn" style="font-size:11px;margin-left:6px;"><i class="fas fa-pills"></i> กดยืนยันจ่ายยาย้อนหลัง (ไม่นับรวมเวลากลับบ้าน)</span>'
                        : (st.is_audit_anomaly
                            ? ' <span class="qf-badge qf-badge-warn" style="font-size:11px;margin-left:6px;"><i class="fas fa-history"></i> บันทึกย้อนหลัง/ข้ามวัน (ไม่นับรวม)</span>'
                            : ''));
                html += '<div class="qf-tl-step"' + (isExcludedStep ? ' style="opacity:0.72;border-style:dashed;background:#fffbeb;"' : '') + '>' +
                    '<span class="qf-tl-step-dot"></span>' +
                    '<div class="qf-tl-step-head">' +
                        '<div class="qf-tl-step-title">' +
                            escapeHtml(String(st.step || (i + 1)) + '. ' + (st.department || st.depcode || 'จุดบริการ')) +
                            (st.depcode ? ' <span class="qf-mm-code-pill">' + escapeHtml(st.depcode) + '</span>' : '') +
                            stepNoteBadge +
                        '</div>' +
                        '<div class="qf-tl-step-time">' + escapeHtml(timeRange) + '</div>' +
                    '</div>' +
                    '<div class="qf-tl-step-sub">' +
                        '<span><i class="fas fa-tag"></i> ' + escapeHtml(st.type_label || st.type_code || st.source || '—') + '</span>' +
                        '<span><i class="fas fa-stopwatch"></i> เวลาให้บริการจริง: <strong>' + escapeHtml(fmtMin(st.service_min)) + '</strong></span>' +
                    '</div>' +
                '</div>';
            }
            html += '</div>';
        }

        // Lab turnaround visual progress bars
        if (labs.length > 0) {
            html += '<div class="qf-tl-lab-box">' +
                '<div class="qf-tl-lab-title"><i class="fas fa-flask"></i> รายละเอียดระยะเวลาห้องปฏิบัติการ (Lab Order → Receive → Report)</div>';
            for (var l = 0; l < labs.length; l++) {
                var lb = labs[l];
                var wr = Math.max(0, toNum(lb.wait_receive_min) || 0);
                var pr = Math.max(0, toNum(lb.process_report_min) || 0);
                var tot = Math.max(0.1, toNum(lb.total_min) || (wr + pr));
                var wrPct = Math.min(100, (wr / tot) * 100);
                var prPct = Math.min(100 - wrPct, (pr / tot) * 100);

                html += '<div class="qf-lab-bar-item">' +
                    '<div style="display:flex;justify-content:space-between;align-items:center;font-size:12.5px;font-weight:700;color:#0f2a5f;">' +
                        '<span>ใบสั่งแลป #' + (l + 1) + '</span>' +
                        '<span>รวม ' + escapeHtml(fmtMin(lb.total_min)) + '</span>' +
                    '</div>' +
                    '<div class="qf-lab-track">' +
                        '<div class="qf-lab-seg-wait" style="width:' + wrPct.toFixed(1) + '%;" title="รอรับสิ่งส่งตรวจ: ' + escapeHtml(fmtMin(wr)) + '"></div>' +
                        '<div class="qf-lab-seg-proc" style="width:' + prPct.toFixed(1) + '%;" title="วิเคราะห์จนรายงานผล: ' + escapeHtml(fmtMin(pr)) + '"></div>' +
                    '</div>' +
                    '<div class="qf-lab-times">' +
                        '<span>สั่ง: <strong>' + escapeHtml(lb.order_time || '—') + '</strong></span>' +
                        '<span>รับสิ่งส่งตรวจ: <strong>' + escapeHtml(lb.receive_time || '—') + '</strong> (' + escapeHtml(fmtNum(lb.wait_receive_min, 1)) + ' น.)</span>' +
                        '<span>รายงานผล: <strong>' + escapeHtml(lb.report_time || '—') + '</strong> (' + escapeHtml(fmtNum(lb.process_report_min, 1)) + ' น.)</span>' +
                    '</div>' +
                '</div>';
            }
            html += '</div>';
        }

        bodyEl.innerHTML = html;
    }

    function closeVisitTimelineModal() {
        var backdrop = document.getElementById('qfTimelineModal');
        if (backdrop) backdrop.classList.remove('is-open');
    }

    /* ================= Fullscreen Helper ================= */

    function toggleMindMapFullscreen() {
        var card = document.getElementById('qfMindMapCard');
        var btn = document.getElementById('qfMmFullscreenBtn');
        if (!card) return;

        var willExpand = !card.classList.contains('is-fullscreen');
        card.classList.toggle('is-fullscreen', willExpand);
        document.body.style.overflow = willExpand ? 'hidden' : '';

        if (btn) {
            btn.innerHTML = willExpand
                ? '<i class="fas fa-compress"></i> ออกจากเต็มจอ'
                : '<i class="fas fa-expand"></i> ขยายเต็มจอ';
        }

        if (state.mindmap) {
            setTimeout(function () {
                state.mindmap.fitToView();
            }, 60);
        }
    }

    /* ================= Rule-Based Root-Cause Diagnostic Engine ================= */

    var lastDiagnosisCopyText = '';

    function renderRuleBasedDiagnosis(data, filters) {
        var verdictEl = document.getElementById('qfDiagVerdict');
        var gridEl = document.getElementById('qfDiagCheckpoints');
        var actionListEl = document.getElementById('qfDiagActionList');
        if (!verdictEl || !gridEl || !actionListEl) return;

        var s = (data && data.summary) || {};
        var f = filters || {};
        var recon = s.reconciliation || {};
        var lab = (data && data.lab_detail) || {};
        var stages = Array.isArray(data && data.stages) ? data.stages : [];
        var cohorts = Array.isArray(data && data.cohort_matrix) ? data.cohort_matrix : [];
        var periods = Array.isArray(data && data.time_periods) ? data.time_periods : [];
        var mmNodes = (data && data.mindmap && Array.isArray(data.mindmap.nodes)) ? data.mindmap.nodes : [];
        var density = (data && data.density) || {};

        var visits = toNum(s.visit_count) || 0;
        var validVisits = toNum(s.valid_timed_visits) || visits;
        var targetMin = toNum(s.target_total_min) || 120;
        var avgTot = toNum(s.avg_total_min) || 0;
        var medTot = toNum(s.median_total_min) || 0;
        var passPct = toNum(s.within_120_pct) || 0;
        var isOnlyLunch = f.only_lunch_break === '1';

        if (visits === 0) {
            verdictEl.className = 'qf-diag-verdict is-neutral';
            verdictEl.innerHTML = '<strong>ไม่พบข้อมูลผู้ป่วยตามตัวกรองที่เลือก</strong> — ลองขยายช่วงวันที่หรือปรับตัวกรองด้านบนเพื่อเริ่มการวิเคราะห์';
            gridEl.innerHTML = '';
            actionListEl.innerHTML = '<li>ยังไม่มีข้อมูลสำหรับการประเมินข้อเสนอแนะ</li>';
            lastDiagnosisCopyText = '';
            return;
        }

        // Index helpers
        var nodeById = {};
        for (var ni = 0; ni < mmNodes.length; ni++) {
            nodeById[mmNodes[ni].id] = mmNodes[ni];
        }
        var stageByKey = {};
        for (var si = 0; si < stages.length; si++) {
            stageByKey[stages[si].key] = stages[si];
        }
        var periodByKey = {};
        for (var pi = 0; pi < periods.length; pi++) {
            periodByKey[periods[pi].key] = periods[pi];
        }

        // Compute morning wave concentration
        var waveArr = Array.isArray(density.hospital_wave) ? density.hospital_wave : [];
        var slotArr = Array.isArray(density.slots) ? density.slots : [];
        var waveTotal = 0;
        var topSlots = [];
        for (var wi = 0; wi < waveArr.length; wi++) {
            var wc = toNum(waveArr[wi]) || 0;
            waveTotal += wc;
            if (wc > 0) topSlots.push({ slot: slotArr[wi] || '', count: wc });
        }
        topSlots.sort(function (a, b) { return b.count - a.count; });
        var top2Wave = (topSlots[0] ? topSlots[0].count : 0) + (topSlots[1] ? topSlots[1].count : 0);
        var top2Pct = waveTotal > 0 ? Math.round((top2Wave * 1000) / waveTotal) / 10 : 0;
        var earlyCnt = toNum(periodByKey.early_morning && periodByKey.early_morning.visit_count) || 0;
        var morningCnt = toNum(periodByKey.morning_peak && periodByKey.morning_peak.visit_count) || 0;
        var lateMorningCnt = toNum(periodByKey.late_morning && periodByKey.late_morning.visit_count) || 0;
        var earlyPct = visits > 0 ? Math.round((earlyCnt * 1000) / visits) / 10 : 0;
        var before11Pct = visits > 0 ? Math.round(((earlyCnt + morningCnt) * 1000) / visits) / 10 : 0;
        var lateMorningPct = visits > 0 ? Math.round((lateMorningCnt * 1000) / visits) / 10 : 0;

        // Compare With-Lab vs No-Lab from cohorts
        var noLabSum = 0, noLabCnt = 0, noLabPassSum = 0;
        var labSum = 0, labCnt = 0, labPassSum = 0;
        for (var ci = 0; ci < cohorts.length; ci++) {
            var co = cohorts[ci] || {};
            var cv = toNum(co.valid_visits) || 0;
            var ca = toNum(co.avg_total_min);
            var cp = toNum(co.pass_120_pct);
            if (cv > 0 && ca !== null) {
                if (String(co.key || '').indexOf('no_lab') !== -1) {
                    noLabSum += ca * cv; noLabCnt += cv;
                    if (cp !== null) noLabPassSum += cp * cv;
                } else if (String(co.key || '').indexOf('with_lab') !== -1) {
                    labSum += ca * cv; labCnt += cv;
                    if (cp !== null) labPassSum += cp * cv;
                }
            }
        }
        var avgNoLab = noLabCnt > 0 ? (noLabSum / noLabCnt) : null;
        var avgWithLab = labCnt > 0 ? (labSum / labCnt) : null;
        var passNoLab = noLabCnt > 0 ? (noLabPassSum / noLabCnt) : null;
        var passWithLab = labCnt > 0 ? (labPassSum / labCnt) : null;
        var labExtraMin = (avgWithLab !== null && avgNoLab !== null) ? Math.max(0, avgWithLab - avgNoLab) : null;

        // Collect 6 checkpoints + ranked causes
        var checkpoints = [];
        var rankedCauses = [];
        var actions = [];

        function pushCause(score, title, shortReason, actionText) {
            rankedCauses.push({ score: score, title: title, reason: shortReason, action: actionText });
        }

        // ---- Checkpoint 1: การมาถึง & เปิดคิว (เปิด Visit / 006) ----
        var openToScreen = toNum(stageByKey.open_to_screen && stageByKey.open_to_screen.avg_min);
        var openToScreenP90 = toNum(stageByKey.open_to_screen && stageByKey.open_to_screen.p90_min);
        var cp1Level = 'ok';
        var cp1Reason = '';
        if ((openToScreen !== null && openToScreen >= 30) || top2Pct >= 48 || earlyPct >= 30) {
            cp1Level = (openToScreen !== null && openToScreen >= 45) ? 'crit' : 'warn';
            cp1Reason = 'ผู้ป่วยมากระจุกตัวหนาแน่นช่วง ' +
                (topSlots[0] ? topSlots[0].slot : 'ช่วงเช้า') +
                (topSlots[1] ? ('–' + topSlots[1].slot) : '') +
                ' (' + fmtNum(top2Pct, 1) + '% ของทั้งวัน' +
                (earlyPct >= 15 ? (', เปิด Visit ก่อน 08:00 น. ' + fmtNum(earlyPct, 1) + '%') : '') +
                ') ทำให้รอตั้งแต่เปิด Visit ถึงซักประวัติเฉลี่ย ' + fmtNum(openToScreen, 1) + ' น.';
            pushCause(
                (openToScreen || 0) * 1.15 + (top2Pct >= 50 ? 15 : 0),
                'คิวกระจุกตัวช่วงเช้า / รอหลังเปิด Visit นาน',
                'รอเปิด Visit→ซักประวัติเฉลี่ย ' + fmtNum(openToScreen, 1) + ' น. และคนไข้กระจุกตัว ' + fmtNum(top2Pct, 1) + '% ใน 2 ช่วงเวลาพีค',
                'เหลื่อมเวลานัดคลินิกเรื้อรัง (เช่น แบ่งรอบ 08:00 / 09:30 / 10:30) และแยกช่องเปิดคิวผู้ป่วยนัด/เจาะเลือดล่วงหน้าไม่ให้ปนกับ Walk-in'
            );
        } else {
            cp1Reason = 'การกระจายตัวผู้ป่วยและการส่งต่อจากเปิด Visit สู่จุดซักประวัติอยู่ในเกณฑ์ดี (รอเฉลี่ย ' + fmtNum(openToScreen, 1) + ' น.)';
        }
        checkpoints.push({
            step: 'ด่าน 1',
            title: 'การมาถึง & เปิด Visit (006)',
            level: cp1Level,
            metrics: 'รอซักประวัติ ' + fmtNum(openToScreen, 1) + ' น. • P90 ' + fmtNum(openToScreenP90, 1) + ' น. • พีค ' + (topSlots[0] ? topSlots[0].slot : '—'),
            reason: cp1Reason
        });

        // ---- Checkpoint 2: ซักประวัติ / คัดกรอง ----
        var scrNode = nodeById.screen || {};
        var scrWait = toNum(scrNode.avg_wait_in_min);
        var scrSvc = toNum(scrNode.avg_service_min);
        var scrSubs = Array.isArray(scrNode.sub_items) ? scrNode.sub_items.slice() : [];
        scrSubs.sort(function (a, b) { return (toNum(b.avg_wait_in_min) || 0) - (toNum(a.avg_wait_in_min) || 0); });
        var worstScrSub = scrSubs.length > 0 ? scrSubs[0] : null;
        var cp2Level = (scrWait !== null && scrWait > 30) ? 'crit' : ((scrWait !== null && scrWait > 15) ? 'warn' : 'ok');
        var cp2Reason = '';
        if (cp2Level !== 'ok') {
            cp2Reason = 'เวลารอเข้าซักประวัติสูง (' + fmtNum(scrWait, 1) + ' น.) แม้พยาบาลซักประวัติจริงเพียง ' + fmtNum(scrSvc, 1) + ' น./ราย' +
                (worstScrSub ? (' — จุดที่รอนานสุดคือ ' + worstScrSub.name + ' (รอ ' + fmtNum(worstScrSub.avg_wait_in_min, 1) + ' น., ' + fmtInt(worstScrSub.visit_count) + ' ราย)') : '');
            var scrShare = visits > 0 ? Math.min(1, (toNum(scrNode.visit_count) || 0) / visits) : 1;
            pushCause(
                (scrWait || 0) * (0.8 + scrShare * 0.5),
                'คอขวดจุดซักประวัติ / คัดกรอง',
                'รอเข้าซักประวัติเฉลี่ย ' + fmtNum(scrWait, 1) + ' น.' + (worstScrSub ? (' โดยเฉพาะ ' + worstScrSub.name + ' รอ ' + fmtNum(worstScrSub.avg_wait_in_min, 1) + ' น.') : ''),
                'เสริมโต๊ะซักประวัติ/จุดวัดสัญญาณชีพช่วงพีค (' + (scrNode.peak_slot || '08:00–10:00') + ') หรือใช้จุด Fast-Track ซักประวัติสำหรับผู้ป่วยนัดเดิม'
            );
        } else {
            cp2Reason = 'จุดซักประวัติระบายคิวได้เร็ว รอเข้าจุดเฉลี่ย ' + fmtNum(scrWait, 1) + ' น. (บริการ ' + fmtNum(scrSvc, 1) + ' น./ราย)';
        }
        checkpoints.push({
            step: 'ด่าน 2',
            title: 'ซักประวัติ / คัดกรอง',
            level: cp2Level,
            metrics: 'รอเข้า ' + fmtNum(scrWait, 1) + ' น. • บริการ ' + fmtNum(scrSvc, 1) + ' น. • ' + fmtInt(scrNode.visit_count) + ' ราย',
            reason: cp2Reason
        });

        // ---- Checkpoint 3: ห้องปฏิบัติการ (Lab / X-Ray) ----
        var labVisits = toNum(lab.visit_count) || toNum(s.lab_visit_count) || 0;
        var labSharePct = visits > 0 ? Math.round((labVisits * 1000) / visits) / 10 : 0;
        var labWaitRec = toNum(lab.wait_receive && lab.wait_receive.avg_min);
        var labProcRep = toNum(lab.process_report && lab.process_report.avg_min);
        var labTotal = toNum(lab.total_turnaround && lab.total_turnaround.avg_min);
        var cp3Level = 'ok';
        var cp3Reason = '';
        if (labVisits === 0) {
            cp3Level = 'neutral';
            cp3Reason = 'ไม่มีผู้ป่วยตรวจแลปในกลุ่มข้อมูลที่เลือก';
        } else if ((labTotal !== null && labTotal > 60) || (labExtraMin !== null && labExtraMin >= 35)) {
            cp3Level = (labTotal !== null && labTotal > 75) || (labExtraMin !== null && labExtraMin >= 50) ? 'crit' : 'warn';
            var labPhaseCulprit = (labWaitRec !== null && labWaitRec >= 20 && (labProcRep === null || labWaitRec >= labProcRep * 0.4))
                ? ('ช้าตั้งแต่ขั้นตอนรอเจาะ/รับสิ่งส่งตรวจ (' + fmtNum(labWaitRec, 1) + ' น.)')
                : ('ช้าที่ขั้นตอนวิเคราะห์และออกผลแลป (' + fmtNum(labProcRep, 1) + ' น.)');
            cp3Reason = 'ผู้ป่วยมีแลป ' + fmtNum(labSharePct, 1) + '% (' + fmtInt(labVisits) + ' ราย) รวมเวลาแลปเฉลี่ย ' + fmtNum(labTotal, 1) + ' น. — ' + labPhaseCulprit +
                (labExtraMin !== null ? (' ทำให้กลุ่มมี Lab/X-Ray ใช้เวลารวมนานกว่ากลุ่มไม่มีแลปถึง +' + fmtNum(labExtraMin, 1) + ' น. (ผ่าน ≤' + targetMin + ' น. เหลือ ' + fmtNum(passWithLab, 1) + '% เทียบกับ ' + fmtNum(passNoLab, 1) + '%)') : '');
            pushCause(
                ((labTotal || 0) * 0.7 + (labExtraMin || 0) * 0.6) * Math.max(0.35, labSharePct / 100),
                'รอผลห้องปฏิบัติการ (Lab Turnaround นาน)',
                'คนไข้มีแลป ' + fmtNum(labSharePct, 1) + '% เวลาแลปเฉลี่ย ' + fmtNum(labTotal, 1) + ' น.' + (labExtraMin !== null ? (' (+' + fmtNum(labExtraMin, 1) + ' น. เมื่อเทียบกับไม่มีแลป)') : ''),
                'จัดระบบเจาะเลือดล่วงหน้า (Pre-Lab 1–3 วันก่อนนัด หรือเจาะเลือด รพ.สต.) สำหรับคลินิกเบาหวาน/ความดัน/ไต และตั้งระบบแจ้งเตือนผลแลปด่วนเข้าหน้าจอห้องตรวจ'
            );
        } else {
            cp3Reason = 'ระยะเวลาห้องปฏิบัติการอยู่ในเกณฑ์มาตรฐาน รวมเฉลี่ย ' + fmtNum(labTotal, 1) + ' น. (สัดส่วนมีแลป ' + fmtNum(labSharePct, 1) + '%)';
        }
        checkpoints.push({
            step: 'ด่าน 3',
            title: 'ห้องปฏิบัติการ (Lab)',
            level: cp3Level,
            metrics: 'รวมแลป ' + fmtNum(labTotal, 1) + ' น. (รับ ' + fmtNum(labWaitRec, 1) + ' / ผล ' + fmtNum(labProcRep, 1) + ') • ' + fmtNum(labSharePct, 1) + '%',
            reason: cp3Reason
        });

        // ---- Checkpoint 4: ห้องตรวจแพทย์ (009) ----
        var docNode = nodeById.doctor || {};
        var docWait = toNum(docNode.avg_wait_in_min);
        var docP90 = toNum(docNode.p90_wait_in_min);
        var docSvc = toNum(docNode.avg_service_min);
        var cp4Level = (docWait !== null && docWait > 30) ? 'crit' : ((docWait !== null && docWait > 15) ? 'warn' : 'ok');
        var cp4Reason = '';
        if (cp4Level !== 'ok') {
            var docDiagnosis = (docSvc !== null && docSvc <= 7)
                ? ('แพทย์ใช้เวลาตรวจจริงเร็วปกติ (' + fmtNum(docSvc, 1) + ' น./ราย) แต่ปริมาณคิวสะสมต่อห้องตรวจเกินกำลังรับไหวในช่วง ' + (docNode.peak_slot || '09:00–11:00'))
                : ('ใช้เวลาตรวจต่อรายค่อนข้างนาน (' + fmtNum(docSvc, 1) + ' น./ราย) และมีคิวรอสะสมสูงช่วง ' + (docNode.peak_slot || '09:00–11:00'));
            cp4Reason = 'รอเข้าห้องตรวจแพทย์เฉลี่ย ' + fmtNum(docWait, 1) + ' น. (P90: ' + fmtNum(docP90, 1) + ' น.) — ' + docDiagnosis;
            var docShare = visits > 0 ? Math.min(1, (toNum(docNode.visit_count) || 0) / visits) : 1;
            pushCause(
                (docWait || 0) * (0.9 + docShare * 0.5),
                'คอขวดหน้าห้องตรวจแพทย์ (009)',
                'รอเข้าห้องตรวจเฉลี่ย ' + fmtNum(docWait, 1) + ' น. (P90 ' + fmtNum(docP90, 1) + ' น.) ทั้งที่ตรวจจริง ' + fmtNum(docSvc, 1) + ' น./ราย พีคช่วง ' + (docNode.peak_slot || '—'),
                'เปิดห้องตรวจเสริมช่วงพีค (' + (docNode.peak_slot || '09:00–11:00') + ') หรือกระจายเคสรับยาเดิม/ผลแลปปกติไปช่อง Refill / Telemed เพื่อลดคิวหน้าห้องตรวจหลัก'
            );
        } else {
            cp4Reason = 'ห้องตรวจแพทย์ไหลลื่นดี รอเข้าห้องตรวจเฉลี่ย ' + fmtNum(docWait, 1) + ' น. (ตรวจจริง ' + fmtNum(docSvc, 1) + ' น./ราย)';
        }
        checkpoints.push({
            step: 'ด่าน 4',
            title: 'ห้องตรวจแพทย์ (009)',
            level: cp4Level,
            metrics: 'รอเข้า ' + fmtNum(docWait, 1) + ' น. • ตรวจจริง ' + fmtNum(docSvc, 1) + ' น. • พีค ' + (docNode.peak_slot || '—'),
            reason: cp4Reason
        });

        // ---- Checkpoint 5: ห้องยา (010) & การเงิน (007) ----
        var rxNode = nodeById.pharmacy || {};
        var finNode = nodeById.finance || {};
        var postDocNode = nodeById.post_doctor || {};
        var rxWait = toNum(rxNode.avg_wait_in_min);
        var finWait = toNum(finNode.avg_wait_in_min);
        var maxCloseWait = Math.max(rxWait || 0, finWait || 0);
        var cp5Level = maxCloseWait > 30 ? 'crit' : (maxCloseWait > 15 ? 'warn' : 'ok');
        var postDocMissing = (toNum(postDocNode.visit_count) || 0) === 0;
        var cp5Reason = '';
        if (cp5Level !== 'ok') {
            cp5Reason = 'รอห้องยาเฉลี่ย ' + fmtNum(rxWait, 1) + ' น. / ห้องการเงิน ' + fmtNum(finWait, 1) + ' น. (พีค ' + (rxNode.peak_slot || finNode.peak_slot || '11:00') + ')' +
                (postDocMissing ? ' — หมายเหตุ: ไม่มีการลงเวลาจุดหลังพบแพทย์ (008) เวลารอหลังพบแพทย์จึงรวมอยู่ในช่วงนี้ด้วย' : '');
            pushCause(
                maxCloseWait * 0.9,
                'คอขวดปลายน้ำ (ห้องยา / การเงิน)',
                'รอห้องยา ' + fmtNum(rxWait, 1) + ' น. • การเงิน ' + fmtNum(finWait, 1) + ' น. พีคช่วง ' + (rxNode.peak_slot || '11:00'),
                'แยกช่องจ่ายยา Fast-Track (≤ 3 รายการ) กับยาเรื้อรังหลายขนาน และตรวจวินัยการกดยืนยันจ่ายยา (OPD-RX-DISPENSE) ทันทีตอนยื่นยาจริง'
            );
        } else {
            cp5Reason = 'ปลายน้ำทำงานได้รวดเร็ว รอห้องยาเฉลี่ย ' + fmtNum(rxWait, 1) + ' น. และห้องการเงิน ' + fmtNum(finWait, 1) + ' น.' +
                (postDocMissing ? ' (จุด 008 หลังพบแพทย์ไม่มีการลงเวลาในระบบ)' : '');
        }
        checkpoints.push({
            step: 'ด่าน 5',
            title: 'ห้องยา (010) & การเงิน (007)',
            level: cp5Level,
            metrics: 'รอห้องยา ' + fmtNum(rxWait, 1) + ' น. • รอการเงิน ' + fmtNum(finWait, 1) + ' น. • พีค ' + (rxNode.peak_slot || '—'),
            reason: cp5Reason
        });

        // ---- Checkpoint 6: ผลกระทบช่วงพักเที่ยง (12:00–13:00) ----
        var exclLunchCnt = toNum(recon.excluded_lunch_break) || 0;
        var rawTotal = toNum(recon.raw_total_visits) || visits;
        var cp6Level = 'ok';
        var cp6Metrics = '';
        var cp6Reason = '';
        if (isOnlyLunch) {
            cp6Level = 'crit';
            cp6Metrics = 'ติดเที่ยง ' + fmtInt(visits) + ' ราย • มาเช้า (<11:00) ' + fmtNum(before11Pct, 1) + '% • ใกล้เที่ยง ' + fmtNum(lateMorningPct, 1) + '%';
            if (before11Pct >= 55) {
                cp6Reason = 'คนไข้ติดเที่ยงส่วนใหญ่ (' + fmtNum(before11Pct, 1) + '%) เปิด Visit ตั้งแต่ก่อน 11:00 น. แปลว่า "ไม่ได้ติดเพราะมาสาย" แต่เกิดจากคิวช่วงเช้าสะสม/รอแลป (' + fmtNum(labSharePct, 1) + '% มีแลป) ลากยาวข้ามเที่ยง!';
                pushCause(
                    95,
                    'คนไข้ช่วงเช้าล้นข้ามเที่ยง (Morning Ripple Effect)',
                    fmtNum(before11Pct, 1) + '% ของคนติดเที่ยงมาตั้งแต่ก่อน 11:00 น. (มีแลป ' + fmtNum(labSharePct, 1) + '%) แสดงว่าคิวเช้าล้นจนตรวจไม่ทันก่อน 12:00 น.',
                    'เร่งเคลียร์คิวก่อน 11:30 น. โดยจัดระบบเหลื่อมเวลาพักเที่ยงห้องตรวจ/ห้องยา 1 ช่อง และส่งผลแลปกลุ่มนัดให้เสร็จก่อน 09:30 น.'
                );
            } else if (lateMorningPct >= 45) {
                cp6Reason = 'คนไข้ติดเที่ยงจำนวนมาก (' + fmtNum(lateMorningPct, 1) + '%) มาเปิด Visit ช่วง 11:00–12:59 น. ทำให้เหลือเวลาก่อนพักเที่ยงไม่พอ จึงข้ามไปตรวจ/รับยาช่วงบ่าย';
                pushCause(
                    85,
                    'ผู้ป่วยมาเปิด Visit ใกล้เที่ยง (11:00–12:59 น.)',
                    fmtNum(lateMorningPct, 1) + '% ของคนติดเที่ยงมาเปิดคิวหลัง 11:00 น. เหลือเวลาก่อนพักเที่ยงไม่เพียงพอ',
                    'ประชาสัมพันธ์เวลาปิดรับคิวรอบเช้า / จัดห้องตรวจเวรเหลื่อมพักเที่ยง 12:00–13:00 สำหรับเคสไม่ซับซ้อน'
                );
            } else {
                cp6Reason = 'คนติดเที่ยงกระจายทั้งกลุ่มมาเช้า (' + fmtNum(before11Pct, 1) + '%) และใกล้เที่ยง (' + fmtNum(lateMorningPct, 1) + '%) โดยมีสัดส่วนตรวจแลป ' + fmtNum(labSharePct, 1) + '%';
            }
        } else {
            var lunchPctOfOpd = (visits + exclLunchCnt) > 0 ? Math.round((exclLunchCnt * 1000) / (visits + exclLunchCnt)) / 10 : 0;
            cp6Level = exclLunchCnt >= 30 || lunchPctOfOpd >= 20 ? 'warn' : 'ok';
            cp6Metrics = exclLunchCnt > 0
                ? ('ติดพักเที่ยง ' + fmtInt(exclLunchCnt) + ' ราย (' + fmtNum(lunchPctOfOpd, 1) + '% ของกลุ่ม OPD)')
                : 'ไม่มีเคสถูกตัดพักเที่ยง (หรือปิดสวิตช์ตัดพักเที่ยงอยู่)';
            cp6Reason = exclLunchCnt > 0
                ? ('มีผู้ป่วย OPD ทับซ้อนช่วง 12:00–13:00 จำนวน ' + fmtInt(exclLunchCnt) + ' ราย — กดปุ่ม "เฉพาะคนติดเที่ยง (12:00–13:00)" ด้านบนเพื่อเจาะดูทันทีว่ากลุ่มนี้มาสายหรือคิวเช้าล้น')
                : 'หากต้องการวิเคราะห์กลุ่มติดเที่ยงโดยเฉพาะ สามารถกดปุ่มด่วน "เฉพาะคนติดเที่ยง (12:00–13:00)" ด้านบนได้ทันที';
        }
        checkpoints.push({
            step: 'ด่าน 6',
            title: 'ผลกระทบช่วงพักเที่ยง (12:00–13:00)',
            level: cp6Level,
            metrics: cp6Metrics,
            reason: cp6Reason
        });

        // Sort root causes by impact score descending
        rankedCauses.sort(function (a, b) { return b.score - a.score; });

        // Render Verdict Banner
        var modeLabel = isOnlyLunch ? 'กลุ่มผู้ป่วยติดพักเที่ยง (12:00–13:00)' : 'ผู้ป่วยนอก OPD ตามตัวกรองปัจจุบัน';
        if (rankedCauses.length === 0) {
            verdictEl.className = 'qf-diag-verdict is-ok';
            verdictEl.innerHTML =
                '<div class="qf-diag-verdict-title"><i class="fas fa-check-circle"></i> สรุปฟันธง (' + escapeHtml(modeLabel) + '): ไม่พบจุดคอขวดรุนแรง!</div>' +
                '<div class="qf-diag-verdict-sub">ผ่านเกณฑ์ ≤ ' + targetMin + ' นาที สูงถึง <strong>' + fmtNum(passPct, 1) + '%</strong> (เฉลี่ย ' + fmtNum(avgTot, 1) + ' น. / มัธยฐาน ' + fmtNum(medTot, 1) + ' น.) ทุกด่านหลักไหลลื่นอยู่ในเกณฑ์มาตรฐาน</div>';
        } else {
            var top1 = rankedCauses[0];
            var top2 = rankedCauses[1] || null;
            verdictEl.className = 'qf-diag-verdict ' + (passPct < 70 || isOnlyLunch ? 'is-crit' : 'is-warn');
            verdictEl.innerHTML =
                '<div class="qf-diag-verdict-title"><i class="fas fa-exclamation-triangle"></i> สรุปสาเหตุหลัก (' + escapeHtml(modeLabel) + '): ' + escapeHtml(top1.title) + '</div>' +
                '<div class="qf-diag-verdict-sub">' +
                    '<strong>อันดับ 1:</strong> ' + escapeHtml(top1.reason) +
                    (top2 ? ('<br><strong>อันดับ 2:</strong> ' + escapeHtml(top2.title) + ' — ' + escapeHtml(top2.reason)) : '') +
                    '<br><span style="color:#475569;">ภาพรวมกลุ่มนี้: ' + fmtInt(visits) + ' ราย • เฉลี่ย <strong>' + fmtNum(avgTot, 1) + ' น.</strong> (มัธยฐาน ' + fmtNum(medTot, 1) + ' น.) • ผ่าน ≤' + targetMin + ' น. <strong>' + fmtNum(passPct, 1) + '%</strong></span>' +
                '</div>';
        }

        // Render 6 Checkpoint Cards
        var lvlLabel = { ok: 'ปกติ', warn: 'เฝ้าระวัง', crit: 'สาเหตุหลัก', neutral: 'ไม่มีข้อมูล' };
        gridEl.innerHTML = checkpoints.map(function (cp) {
            return '<div class="qf-diag-cp is-' + cp.level + '">' +
                '<div class="qf-diag-cp-head">' +
                    '<span class="qf-diag-cp-step">' + escapeHtml(cp.step) + '</span>' +
                    '<strong class="qf-diag-cp-title">' + escapeHtml(cp.title) + '</strong>' +
                    '<span class="qf-diag-cp-badge is-' + cp.level + '">' + escapeHtml(lvlLabel[cp.level] || '') + '</span>' +
                '</div>' +
                '<div class="qf-diag-cp-metrics">' + escapeHtml(cp.metrics) + '</div>' +
                '<div class="qf-diag-cp-reason">' + escapeHtml(cp.reason) + '</div>' +
            '</div>';
        }).join('');

        // Render Action Plan
        if (rankedCauses.length === 0) {
            actions.push('รักษามาตรฐานการจัดคิวปัจจุบัน และติดตามแนวโน้มรายวันในกราฟด้านล่างอย่างต่อเนื่อง');
        } else {
            for (var ai = 0; ai < Math.min(4, rankedCauses.length); ai++) {
                actions.push('<strong>' + escapeHtml(rankedCauses[ai].title) + ':</strong> ' + escapeHtml(rankedCauses[ai].action));
            }
        }
        actionListEl.innerHTML = actions.map(function (a) { return '<li>' + a + '</li>'; }).join('');

        // Build plain-text summary for 1-click Copy (LINE / Executive Report)
        var lines = [];
        lines.push('สรุปวิเคราะห์ระยะเวลารอคอย OPD (' + (f.start_date || '') + ' ถึง ' + (f.end_date || '') + ')');
        if (isOnlyLunch) lines.push('[โหมดเจาะเฉพาะผู้ป่วยติดพักเที่ยง 12:00-13:00]');
        lines.push('- จำนวนวิเคราะห์: ' + fmtInt(visits) + ' ราย (ผ่าน <= ' + targetMin + ' น. = ' + fmtNum(passPct, 1) + '%)');
        lines.push('- เวลารวมเฉลี่ย: ' + fmtNum(avgTot, 1) + ' น. | มัธยฐาน: ' + fmtNum(medTot, 1) + ' น. | P90: ' + fmtNum(s.p90_total_min, 1) + ' น.');
        if (rankedCauses.length > 0) {
            lines.push('');
            lines.push('สาเหตุหลักของความล่าช้า:');
            for (var ri = 0; ri < Math.min(3, rankedCauses.length); ri++) {
                lines.push((ri + 1) + '. ' + rankedCauses[ri].title + ' — ' + rankedCauses[ri].reason);
            }
            lines.push('');
            lines.push('แนวทางแก้ไขเร่งด่วน:');
            for (var rj = 0; rj < Math.min(3, rankedCauses.length); rj++) {
                lines.push('- ' + rankedCauses[rj].action);
            }
        } else {
            lines.push('- ผลการประเมิน: ทุกด่านหลักอยู่ในเกณฑ์ปกติ ไม่พบคอขวดรุนแรง');
        }
        lastDiagnosisCopyText = lines.join('\n');
    }

    /* ================= Event Binding ================= */

    function bindEvents() {
        // Quick date presets
        var presetBtns = document.querySelectorAll('.qf-preset-btn');
        for (var i = 0; i < presetBtns.length; i++) {
            presetBtns[i].addEventListener('click', function () {
                applyDatePreset(this.getAttribute('data-preset'));
            });
        }

        // Date inputs manual change clears preset highlight & reloads
        ['qfStartDate', 'qfEndDate'].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', function () {
                setActivePresetBtn(null);
                loadAllData(true);
            });
        });

        // Main filter dropdowns & 6 independent hygiene switches
        [
            'qfTimeWindow',
            'qfDayType',
            'qfVisitGroup',
            'qfLabFilter',
            'qfDepcode',
            'qfExcludeOneStop',
            'qfExcludeAnnualBlood',
            'qfExcludeAbnormal',
            'qfExcludeLunchBreak',
            'qfOnlyLunchBreak',
            'qfExcludeRetroactive',
            'qfIncludeOutliers'
        ].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', function () {
                if (id === 'qfOnlyLunchBreak' && el.checked) {
                    var exclLunch = document.getElementById('qfExcludeLunchBreak');
                    if (exclLunch) exclLunch.checked = false;
                } else if (id === 'qfExcludeLunchBreak' && el.checked) {
                    var onlyLunch = document.getElementById('qfOnlyLunchBreak');
                    if (onlyLunch) onlyLunch.checked = false;
                }
                syncHygienePresetButtons();
                loadAllData(true);
            });
        });

        // 3 quick hygiene presets ("กรองมาตรฐาน OPD" / "เฉพาะคนติดเที่ยง" / "ดูยอดดิบทั้งหมด 100%")
        var btnPresetStd = document.getElementById('qfPresetStandardOpd');
        if (btnPresetStd) {
            btnPresetStd.addEventListener('click', function () {
                applyHygienePreset('standard_opd');
            });
        }
        var btnPresetLunch = document.getElementById('qfPresetOnlyLunch');
        if (btnPresetLunch) {
            btnPresetLunch.addEventListener('click', function () {
                applyHygienePreset('only_lunch');
            });
        }
        var btnPresetRaw = document.getElementById('qfPresetRawAll');
        if (btnPresetRaw) {
            btnPresetRaw.addEventListener('click', function () {
                applyHygienePreset('raw_all');
            });
        }

        // Daily / Weekly Trend Chart Toggle
        var trendBtns = document.querySelectorAll('[data-trend-mode]');
        for (var tb = 0; tb < trendBtns.length; tb++) {
            trendBtns[tb].addEventListener('click', function () {
                var mode = this.getAttribute('data-trend-mode') === 'weekly' ? 'weekly' : 'daily';
                if (state.trendMode === mode) return;
                state.trendMode = mode;
                for (var k = 0; k < trendBtns.length; k++) {
                    trendBtns[k].classList.toggle('is-active', trendBtns[k] === this);
                }
                if (state.report) renderTrendChart(state.report.trends || {});
            });
        }

        // Refresh button (bypass backend cache with refresh=1)
        var btnRefresh = document.getElementById('qfBtnRefresh');
        if (btnRefresh) {
            btnRefresh.addEventListener('click', function () {
                loadAllData(false, true);
            });
        }

        // Excel Export button
        var btnExport = document.getElementById('qfBtnExport');
        if (btnExport) {
            btnExport.addEventListener('click', function () {
                var filters = collectMainFilters();
                var url = (CONFIG.exportUrl || '/queue-flow/export') + '?' + buildQueryString(filters);
                window.location.href = url;
            });
        }

        // Mind-Map Layout Mode Controls (tree = easy Mind-Map | flow = full graph)
        var mmLayoutBtns = document.querySelectorAll('[data-mm-layout]');
        for (var ml = 0; ml < mmLayoutBtns.length; ml++) {
            mmLayoutBtns[ml].addEventListener('click', function () {
                var layout = this.getAttribute('data-mm-layout');
                for (var k = 0; k < mmLayoutBtns.length; k++) {
                    mmLayoutBtns[k].classList.toggle('is-active', mmLayoutBtns[k] === this);
                }
                if (state.mindmap) state.mindmap.setLayoutMode(layout);
            });
        }

        // Quick 1-click "Over 120 min" drill-down buttons
        function filterVisitsOver120(scrollToSection) {
            var targetMin = (state.report && state.report.summary && toNum(state.report.summary.target_total_min)) || 120;
            var minWaitEl = document.getElementById('qfVisitMinWait');
            var quickBtn = document.getElementById('qfVisitOver120QuickBtn');
            var nextVal = (!scrollToSection && String(state.visits.minWait) === String(targetMin)) ? '' : String(targetMin);
            state.visits.minWait = nextVal;
            state.visits.page = 1;
            if (minWaitEl) minWaitEl.value = nextVal;
            if (quickBtn) quickBtn.classList.toggle('is-active', nextVal !== '');
            loadVisitsTable();
            if (scrollToSection) {
                var sec = document.getElementById('qfVisitsSection');
                if (sec && typeof sec.scrollIntoView === 'function') {
                    sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        }

        var btnFilterOver120 = document.getElementById('qfBtnFilterOver120');
        if (btnFilterOver120) {
            btnFilterOver120.addEventListener('click', function () {
                filterVisitsOver120(true);
            });
        }
        var btnVisitOver120 = document.getElementById('qfVisitOver120QuickBtn');
        if (btnVisitOver120) {
            btnVisitOver120.addEventListener('click', function () {
                filterVisitsOver120(false);
            });
        }

        // Mind-Map Toolbar Controls
        var mmMetricBtns = document.querySelectorAll('[data-mm-metric]');
        for (var m = 0; m < mmMetricBtns.length; m++) {
            mmMetricBtns[m].addEventListener('click', function () {
                var mode = this.getAttribute('data-mm-metric');
                for (var k = 0; k < mmMetricBtns.length; k++) {
                    mmMetricBtns[k].classList.toggle('is-active', mmMetricBtns[k] === this);
                }
                if (state.mindmap) state.mindmap.setMetricMode(mode);
            });
        }

        var mmSearch = document.getElementById('qfMmSearch');
        if (mmSearch) {
            mmSearch.addEventListener('input', function () {
                if (state.mindmap) state.mindmap.highlightSearch(this.value);
            });
        }

        var zoomInBtn = document.getElementById('qfZoomInBtn');
        var zoomOutBtn = document.getElementById('qfZoomOutBtn');
        var zoomResetBtn = document.getElementById('qfZoomPct');
        var expandSubBtn = document.getElementById('qfMmExpandSubBtn');
        var fitBtn = document.getElementById('qfMmFitBtn');
        var fsBtn = document.getElementById('qfMmFullscreenBtn');

        if (expandSubBtn) {
            expandSubBtn.addEventListener('click', function () {
                var isExp = this.getAttribute('data-expanded') === '1';
                var next = !isExp;
                this.setAttribute('data-expanded', next ? '1' : '0');
                this.classList.toggle('qf-btn-primary', next);
                this.classList.toggle('qf-btn-ghost', !next);
                if (state.mindmap) state.mindmap.setExpandSubItems(next);
            });
        }
        if (zoomInBtn) zoomInBtn.addEventListener('click', function () { if (state.mindmap) state.mindmap.zoomIn(); });
        if (zoomOutBtn) zoomOutBtn.addEventListener('click', function () { if (state.mindmap) state.mindmap.zoomOut(); });
        if (zoomResetBtn) zoomResetBtn.addEventListener('click', function () { if (state.mindmap) state.mindmap.resetZoom(); });
        if (fitBtn) fitBtn.addEventListener('click', function () { if (state.mindmap) state.mindmap.fitToView(); });
        if (fsBtn) fsBtn.addEventListener('click', toggleMindMapFullscreen);

        var inspClose = document.getElementById('qfInspectorClose');
        if (inspClose) {
            inspClose.addEventListener('click', function () {
                if (state.mindmap) state.mindmap.clearSelection();
                closeInspectorDrawer();
            });
        }

        // Stage Category Filter Tabs
        var stageBtns = document.querySelectorAll('[data-stage-cat]');
        for (var s = 0; s < stageBtns.length; s++) {
            stageBtns[s].addEventListener('click', function () {
                state.stageCategory = this.getAttribute('data-stage-cat');
                for (var k = 0; k < stageBtns.length; k++) {
                    stageBtns[k].classList.toggle('is-active', stageBtns[k] === this);
                }
                if (state.report) renderStagesGrid(state.report.stages || []);
            });
        }

        // Heatmap Resolution Toggle (60 / 30 -> reloads API)
        var resBtns = document.querySelectorAll('[data-hm-bucket]');
        for (var r = 0; r < resBtns.length; r++) {
            resBtns[r].addEventListener('click', function () {
                var val = Number(this.getAttribute('data-hm-bucket')) === 30 ? 30 : 60;
                if (state.bucketMinutes === val) return;
                state.bucketMinutes = val;
                for (var k = 0; k < resBtns.length; k++) {
                    resBtns[k].classList.toggle('is-active', resBtns[k] === this);
                }
                loadAllData(false);
            });
        }

        // Rule-Based Diagnosis Copy & Collapse buttons
        var diagCopyBtn = document.getElementById('qfDiagCopyBtn');
        if (diagCopyBtn) {
            diagCopyBtn.addEventListener('click', function () {
                if (!lastDiagnosisCopyText) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(lastDiagnosisCopyText).then(function () {
                        var oldHtml = diagCopyBtn.innerHTML;
                        diagCopyBtn.innerHTML = '<i class="fas fa-check"></i> คัดลอกแล้ว';
                        setTimeout(function () { diagCopyBtn.innerHTML = oldHtml; }, 1600);
                    });
                }
            });
        }
        var diagToggleBtn = document.getElementById('qfDiagToggleBtn');
        if (diagToggleBtn) {
            diagToggleBtn.addEventListener('click', function () {
                var body = document.getElementById('qfDiagnosisBody');
                if (!body) return;
                var collapsed = body.classList.toggle('is-collapsed');
                this.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                var icon = this.querySelector('i');
                var lbl = this.querySelector('span');
                if (icon) icon.className = collapsed ? 'fas fa-chevron-down' : 'fas fa-chevron-up';
                if (lbl) lbl.textContent = collapsed ? 'แสดง' : 'ซ่อน';
            });
        }

        // Heatmap Metric Toggle (count / wait -> instant re-render)
        var hmMetricBtns = document.querySelectorAll('[data-hm-metric]');
        for (var hm = 0; hm < hmMetricBtns.length; hm++) {
            hmMetricBtns[hm].addEventListener('click', function () {
                state.heatmapMetric = this.getAttribute('data-hm-metric');
                for (var k = 0; k < hmMetricBtns.length; k++) {
                    hmMetricBtns[k].classList.toggle('is-active', hmMetricBtns[k] === this);
                }
                if (state.report) renderHeatmap(state.report.density || {});
            });
        }

        // Department Table Controls
        var deptSearchEl = document.getElementById('qfDeptSearch');
        if (deptSearchEl) {
            deptSearchEl.addEventListener('input', function () {
                state.deptSearch = this.value;
                if (state.report) renderDepartmentsTable(state.report.departments || []);
            });
        }

        var deptGroupBtns = document.querySelectorAll('[data-dept-group]');
        for (var dg = 0; dg < deptGroupBtns.length; dg++) {
            deptGroupBtns[dg].addEventListener('click', function () {
                state.deptGroup = this.getAttribute('data-dept-group');
                for (var k = 0; k < deptGroupBtns.length; k++) {
                    deptGroupBtns[k].classList.toggle('is-active', deptGroupBtns[k] === this);
                }
                if (state.report) renderDepartmentsTable(state.report.departments || []);
            });
        }

        var sortHeaders = document.querySelectorAll('#qfDeptTable thead th.qf-sortable');
        for (var sh = 0; sh < sortHeaders.length; sh++) {
            sortHeaders[sh].addEventListener('click', function () {
                var key = this.getAttribute('data-sort');
                if (state.deptSortKey === key) {
                    state.deptSortDir = state.deptSortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    state.deptSortKey = key;
                    state.deptSortDir = (key === 'depcode' || key === 'department') ? 'asc' : 'desc';
                }
                if (state.report) renderDepartmentsTable(state.report.departments || []);
            });
        }

        var deptTbody = document.getElementById('qfDeptTableBody');
        if (deptTbody) {
            deptTbody.addEventListener('click', function (ev) {
                var btn = ev.target.closest('.qf-dept-drill-btn');
                if (!btn) return;
                drillDownToDepartment(btn.getAttribute('data-depcode') || 'all');
            });
        }

        // Visit Drill-Down Controls
        var visitSearchEl = document.getElementById('qfVisitSearch');
        if (visitSearchEl) {
            visitSearchEl.addEventListener('input', function () {
                var val = this.value.trim();
                clearTimeout(state.searchTimer);
                state.searchTimer = setTimeout(function () {
                    state.visits.search = val;
                    state.visits.page = 1;
                    loadVisitsTable();
                }, 320);
            });
        }

        var visitDepEl = document.getElementById('qfVisitDepFilter');
        if (visitDepEl) {
            visitDepEl.addEventListener('change', function () {
                state.visits.depcode = this.value;
                state.visits.page = 1;
                loadVisitsTable();
            });
        }

        var visitMinWaitEl = document.getElementById('qfVisitMinWait');
        if (visitMinWaitEl) {
            visitMinWaitEl.addEventListener('change', function () {
                state.visits.minWait = this.value;
                state.visits.page = 1;
                loadVisitsTable();
            });
        }

        var visitSortEl = document.getElementById('qfVisitSort');
        if (visitSortEl) {
            visitSortEl.addEventListener('change', function () {
                state.visits.sort = this.value;
                state.visits.page = 1;
                loadVisitsTable();
            });
        }

        var prevBtn = document.getElementById('qfVisitsPrevBtn');
        var nextBtn = document.getElementById('qfVisitsNextBtn');
        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                if (state.visits.page > 1) {
                    state.visits.page -= 1;
                    loadVisitsTable();
                }
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                if (state.visits.page < state.visits.lastPage) {
                    state.visits.page += 1;
                    loadVisitsTable();
                }
            });
        }

        // Click on Visit row or Timeline button
        var visitsTbody = document.getElementById('qfVisitsTableBody');
        if (visitsTbody) {
            visitsTbody.addEventListener('click', function (ev) {
                var btn = ev.target.closest('.qf-open-timeline-btn');
                var row = ev.target.closest('tr[data-visit-token]');
                var tok = btn ? btn.getAttribute('data-visit-token') : (row ? row.getAttribute('data-visit-token') : '');
                if (tok) openVisitTimelineModal(tok);
            });
        }

        // Modal Close Handlers
        var modalCloseBtn = document.getElementById('qfModalCloseBtn');
        var modalBackdrop = document.getElementById('qfTimelineModal');
        if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeVisitTimelineModal);
        if (modalBackdrop) {
            modalBackdrop.addEventListener('click', function (ev) {
                if (ev.target === modalBackdrop) closeVisitTimelineModal();
            });
        }

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') {
                if (modalBackdrop && modalBackdrop.classList.contains('is-open')) {
                    closeVisitTimelineModal();
                } else {
                    var mmCard = document.getElementById('qfMindMapCard');
                    if (mmCard && mmCard.classList.contains('is-fullscreen')) {
                        toggleMindMapFullscreen();
                    }
                }
            }
        });
    }

    /* ================= Boot ================= */

    document.addEventListener('DOMContentLoaded', function () {
        // Wait a microtask so global ThaiDatePicker initializes cleanly
        setTimeout(function () {
            if (CONFIG.startDate) setDateValue('qfStartDate', CONFIG.startDate);
            if (CONFIG.endDate) setDateValue('qfEndDate', CONFIG.endDate);
            hydrateFromUrl();
            initMindMap();
            bindEvents();
            loadAllData(true);
        }, 60);
    });
})(window, document);
