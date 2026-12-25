(function (window, document) {
    'use strict';

    var ROOT_CONFIG = window.QUEUE_FLOW_CONFIG || {};
    var ER_CONFIG = ROOT_CONFIG.er || {};
    var URLS = {
        data: ER_CONFIG.dataUrl || '/queue-flow/er/data',
        visits: ER_CONFIG.visitsUrl || '/queue-flow/er/visits',
        visitDetailBase: (ER_CONFIG.visitDetailBaseUrl || '/queue-flow/er/visits').replace(/\/+$/, ''),
        export: ER_CONFIG.exportUrl || '/queue-flow/er/export'
    };

    var state = {
        activeTab: ROOT_CONFIG.activeTab === 'er' ? 'er' : 'opd',
        erLoaded: false,
        report: null,
        mmMetric: 'mean', // 'mean' | 'median' | 'p90'
        mmSelectedNodeId: null,
        hmMetric: 'count', // 'count' | 'wait' | 'los'
        visits: {
            page: 1,
            perPage: 25,
            total: 0,
            lastPage: 1
        },
        esiChart: null,
        shiftChart: null,
        hourlyChart: null,
        dataAbort: null,
        visitsAbort: null,
        timelineAbort: null,
        searchTimer: null,
        lastModalOpener: null
    };

    /* ================= Utility & Security Helpers ================= */

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function safeExternalUrl(raw) {
        var str = String(raw || '').trim();
        if (!str) return null;
        try {
            var u = new URL(str, window.location.origin);
            if (u.protocol === 'https:' || u.protocol === 'http:') {
                return u.href;
            }
        } catch (e) {
            return null;
        }
        return null;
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
        if (n === null) return '—';
        return Math.round(n).toLocaleString('th-TH');
    }

    function fmtIntZero(v) {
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
        if (n === null) return '—';
        return fmtNum(n, 1) + '%';
    }

    function byId(id) {
        return document.getElementById(id);
    }

    function setText(id, text) {
        var el = byId(id);
        if (el) el.textContent = text;
    }

    function severityInfo(sev) {
        var map = {
            ok: { cls: 'qfe-badge-ok', dot: 'qfe-dot-ok', text: 'ผ่านเกณฑ์', stroke: '#059669', fill: '#ecfdf5', bar: '#10b981' },
            warn: { cls: 'qfe-badge-warn', dot: 'qfe-dot-warn', text: 'เฝ้าระวัง', stroke: '#d97706', fill: '#fffbeb', bar: '#f59e0b' },
            critical: { cls: 'qfe-badge-critical', dot: 'qfe-dot-critical', text: 'เกินเกณฑ์', stroke: '#dc2626', fill: '#fef2f2', bar: '#ef4444' },
            neutral: { cls: 'qfe-badge-neutral', dot: 'qfe-dot-neutral', text: 'อ้างอิง', stroke: '#64748b', fill: '#f8fafc', bar: '#64748b' }
        };
        return map[sev] || map.neutral;
    }

    function severityBadgeHtml(sev, customText) {
        var info = severityInfo(sev);
        var label = customText || info.text;
        return '<span class="qfe-badge ' + info.cls + '">' +
            '<span class="qfe-dot ' + info.dot + '"></span>' + escapeHtml(label) +
            '</span>';
    }

    function sourceTagHtml(source) {
        var s = String(source || '').toLowerCase();
        if (s === 'er_regist' || s === 'er' || s.indexOf('er_regist.') === 0) {
            return '<span class="qfe-src-tag qfe-src-er" title="' + escapeHtml(source) + '">' + escapeHtml(source) + '</span>';
        }
        if (s === 'ovst_service_time' || s === 'fallback' || s === 'opd_er') {
            return '<span class="qfe-src-tag qfe-src-fallback">fallback: OPD-ER</span>';
        }
        if (s === 'ovst') {
            return '<span class="qfe-src-tag qfe-src-ovst">ovst</span>';
        }
        if (s === 'missing' || !s) {
            return '<span class="qfe-src-tag qfe-src-missing">ขาดเวลา</span>';
        }
        return '<span class="qfe-src-tag qfe-src-missing">' + escapeHtml(source) + '</span>';
    }

    function esiBadgeHtml(level, label) {
        var lvl = toNum(level);
        var code = (lvl !== null && lvl >= 1 && lvl <= 5) ? Math.round(lvl) : 0;
        var defaultLabels = {
            1: 'ESI 1 แดง',
            2: 'ESI 2 ชมพู',
            3: 'ESI 3 เหลือง',
            4: 'ESI 4 เขียว',
            5: 'ESI 5 ขาว',
            0: 'ไม่ระบุ'
        };
        return '<span class="qfe-esi-pill qfe-esi-' + code + '">' + escapeHtml(label || defaultLabels[code]) + '</span>';
    }

    function pickMetricValue(obj, metric) {
        if (!obj || typeof obj !== 'object') return null;
        if (metric === 'median') {
            return toNum(obj.median_min !== undefined ? obj.median_min : (obj.median !== undefined ? obj.median : obj.med));
        }
        if (metric === 'p90') {
            return toNum(obj.p90_min !== undefined ? obj.p90_min : obj.p90);
        }
        return toNum(obj.mean_min !== undefined ? obj.mean_min : (obj.avg_min !== undefined ? obj.avg_min : (obj.mean !== undefined ? obj.mean : obj.avg)));
    }

    function metricLabelTh(metric) {
        if (metric === 'median') return 'มัธยฐาน';
        if (metric === 'p90') return 'P90';
        return 'เฉลี่ย';
    }

    /* ================= Date Helpers (ThaiDatePicker compatible) ================= */

    function localIsoDate(dateObj) {
        var y = dateObj.getFullYear();
        var m = String(dateObj.getMonth() + 1).padStart(2, '0');
        var d = String(dateObj.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function normalizeDateInput(raw) {
        var str = String(raw || '').trim();
        if (!str) return null;
        if (/^\d{4}-\d{2}-\d{2}$/.test(str)) return str;
        var m = str.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (!m) return null;
        var day = Number(m[1]);
        var month = Number(m[2]);
        var year = Number(m[3]);
        if (year >= 2400) year -= 543;
        return year + '-' + String(month).padStart(2, '0') + '-' + String(day).padStart(2, '0');
    }

    function getDateValue(inputId, fallback) {
        var el = byId(inputId);
        if (!el) return fallback || localIsoDate(new Date());
        var raw = '';
        if (window.ThaiDatePicker && typeof window.ThaiDatePicker.getDate === 'function') {
            raw = window.ThaiDatePicker.getDate(el) || '';
        }
        if (!raw) raw = el.value || '';
        return normalizeDateInput(raw) || fallback || localIsoDate(new Date());
    }

    function setDateValue(inputId, isoDate) {
        var el = byId(inputId);
        if (!el || !isoDate) return;
        if (window.ThaiDatePicker && typeof window.ThaiDatePicker.setDate === 'function') {
            window.ThaiDatePicker.setDate(el, isoDate, true);
            return;
        }
        el.value = isoDate;
    }

    function applyDatePreset(preset) {
        var now = new Date();
        var end = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        var start = new Date(end.getTime());

        if (preset === 'yesterday') {
            end.setDate(end.getDate() - 1);
            start = new Date(end.getTime());
        } else if (preset === '7d') {
            start.setDate(end.getDate() - 6);
        } else if (preset === '30d') {
            start.setDate(end.getDate() - 29);
        } else if (preset === 'month') {
            start = new Date(end.getFullYear(), end.getMonth(), 1);
        }

        setDateValue('qfeStartDate', localIsoDate(start));
        setDateValue('qfeEndDate', localIsoDate(end));

        var buttons = document.querySelectorAll('[data-qfe-preset]');
        buttons.forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-qfe-preset') === preset);
        });
    }

    function clearPresetHighlight() {
        document.querySelectorAll('[data-qfe-preset]').forEach(function (btn) {
            btn.classList.remove('is-active');
        });
    }

    /* ================= Filters & Query Builder ================= */

    function collectFilters() {
        var today = localIsoDate(new Date());
        var startDate = getDateValue('qfeStartDate', ROOT_CONFIG.startDate || today);
        var endDate = getDateValue('qfeEndDate', ROOT_CONFIG.endDate || today);
        if (startDate > endDate) {
            var tmp = startDate;
            startDate = endDate;
            endDate = tmp;
            setDateValue('qfeStartDate', startDate);
            setDateValue('qfeEndDate', endDate);
        }

        var esiEl = byId('qfeEsiScope');
        var shiftEl = byId('qfeShift');
        var dispEl = byId('qfeDisposition');
        var fallbackEl = byId('qfeUseFallback');

        return {
            start_date: startDate,
            end_date: endDate,
            esi_scope: esiEl ? esiEl.value : 'all',
            shift: shiftEl ? shiftEl.value : 'all',
            disposition: dispEl ? dispEl.value : 'all',
            use_fallback: (!fallbackEl || fallbackEl.checked) ? '1' : '0'
        };
    }

    function collectVisitParams(pageOverride) {
        var base = collectFilters();
        var searchEl = byId('qfeVisitsSearch');
        var overEl = byId('qfeOnlyOver120');
        var missingOnlyEl = byId('qfeMissingOnly');
        var missingFieldEl = byId('qfeMissingField');
        var minWaitEl = byId('qfeMinWait');
        var sortEl = byId('qfeVisitsSort');

        base.page = String(pageOverride || state.visits.page || 1);
        base.per_page = String(state.visits.perPage || 25);
        base.sort = sortEl ? sortEl.value : 'total_desc';
        if (searchEl && searchEl.value.trim()) base.search = searchEl.value.trim();
        if (overEl && overEl.checked) base.over_120 = '1';
        if (missingOnlyEl && missingOnlyEl.checked) base.missing_only = '1';
        if (missingFieldEl && missingFieldEl.value && missingFieldEl.value !== 'all') base.missing_field = missingFieldEl.value;
        if (minWaitEl && minWaitEl.value.trim() !== '') base.min_wait = minWaitEl.value.trim();
        return base;
    }

    function buildQueryString(params) {
        var sp = new URLSearchParams();
        Object.keys(params || {}).forEach(function (k) {
            if (params[k] !== null && params[k] !== undefined && params[k] !== '') {
                sp.set(k, String(params[k]));
            }
        });
        return sp.toString();
    }

    /* ================= UI State Helpers ================= */

    function setLoading(isLoading) {
        var bar = byId('qfeLoadingBar');
        if (bar) bar.classList.toggle('is-loading', !!isLoading);
        var btn = byId('qfeBtnRefresh');
        if (btn) btn.disabled = !!isLoading;
    }

    function showError(msg) {
        var banner = byId('qfeErrorBanner');
        var text = byId('qfeErrorText');
        if (!banner || !text) return;
        if (!msg) {
            banner.classList.remove('is-show');
            text.textContent = '';
            return;
        }
        text.textContent = msg;
        banner.classList.add('is-show');
    }

    function showEmpty(flag) {
        var banner = byId('qfeEmptyBanner');
        if (banner) banner.classList.toggle('is-show', !!flag);
    }

    function showTooltip(evt, htmlContent) {
        var tip = byId('qfeTooltip');
        if (!tip) return;
        tip.innerHTML = htmlContent;
        tip.classList.add('is-visible');
        positionTooltip(evt);
    }

    function positionTooltip(evt) {
        var tip = byId('qfeTooltip');
        if (!tip || !tip.classList.contains('is-visible')) return;
        var pad = 14;
        var x = evt.clientX + pad;
        var y = evt.clientY + pad;
        var rect = tip.getBoundingClientRect();
        if (x + rect.width > window.innerWidth - 10) {
            x = evt.clientX - rect.width - pad;
        }
        if (y + rect.height > window.innerHeight - 10) {
            y = evt.clientY - rect.height - pad;
        }
        tip.style.left = Math.max(8, x) + 'px';
        tip.style.top = Math.max(8, y) + 'px';
    }

    function hideTooltip() {
        var tip = byId('qfeTooltip');
        if (tip) tip.classList.remove('is-visible');
    }

    /* ================= Tab Switcher (Lazy-Load + URL Sync) ================= */

    function activateTab(tab, options) {
        var target = tab === 'er' ? 'er' : 'opd';
        var opts = options || {};
        state.activeTab = target;

        var opdPane = byId('qfOpdPane');
        var erPane = byId('qfErPane');
        if (opdPane) opdPane.hidden = (target !== 'opd');
        if (erPane) erPane.hidden = (target !== 'er');

        document.querySelectorAll('[data-qf-tab]').forEach(function (btn) {
            var isMatch = btn.getAttribute('data-qf-tab') === target;
            btn.classList.toggle('is-active', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });

        if (opts.syncUrl !== false && window.history && typeof window.history.replaceState === 'function') {
            try {
                var url = new URL(window.location.href);
                if (target === 'er') {
                    url.searchParams.set('tab', 'er');
                } else {
                    url.searchParams.delete('tab');
                }
                window.history.replaceState(null, '', url.pathname + (url.search ? url.search : '') + url.hash);
            } catch (e) {
                // ignore URL update failures
            }
        }

        if (target === 'er') {
            if (!state.erLoaded) {
                state.erLoaded = true;
                loadAll(false);
            } else {
                resizeCharts();
            }
        } else {
            // Trigger resize so any hidden OPD Chart.js canvases repaint cleanly
            window.dispatchEvent(new Event('resize'));
        }
    }

    function resizeCharts() {
        window.requestAnimationFrame(function () {
            if (state.esiChart && typeof state.esiChart.resize === 'function') state.esiChart.resize();
            if (state.shiftChart && typeof state.shiftChart.resize === 'function') state.shiftChart.resize();
            if (state.hourlyChart && typeof state.hourlyChart.resize === 'function') state.hourlyChart.resize();
        });
    }

    /* ================= Fetchers ================= */

    function loadAll(forceRefresh) {
        loadReport(!!forceRefresh);
        state.visits.page = 1;
        loadVisits(1);
    }

    function loadReport(forceRefresh) {
        if (state.dataAbort) {
            state.dataAbort.abort();
        }
        state.dataAbort = typeof AbortController === 'function' ? new AbortController() : null;

        var params = collectFilters();
        if (forceRefresh) params.refresh = '1';

        setLoading(true);
        showError('');

        fetch(URLS.data + '?' + buildQueryString(params), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: state.dataAbort ? state.dataAbort.signal : undefined
        })
            .then(function (resp) {
                return resp.json().catch(function () { return {}; }).then(function (json) {
                    if (!resp.ok || json.ok === false) {
                        var errMsg = json.message || json.error || ('ไม่สามารถโหลดข้อมูล ER ได้ (HTTP ' + resp.status + ')');
                        throw new Error(errMsg);
                    }
                    return json;
                });
            })
            .then(function (report) {
                state.report = report;
                renderReport(report);
                setLoading(false);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                setLoading(false);
                showError((err && err.message) ? err.message : 'เกิดข้อผิดพลาดในการโหลดข้อมูล ER');
            });
    }

    function loadVisits(page) {
        if (state.visitsAbort) {
            state.visitsAbort.abort();
        }
        state.visitsAbort = typeof AbortController === 'function' ? new AbortController() : null;

        var targetPage = Math.max(1, Number(page) || 1);
        state.visits.page = targetPage;

        var tbody = byId('qfeVisitsTableBody');
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="15" class="qfe-empty-row"><i class="fas fa-spinner fa-spin"></i> กำลังโหลดรายการเคส ER...</td></tr>';
        }

        fetch(URLS.visits + '?' + buildQueryString(collectVisitParams(targetPage)), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: state.visitsAbort ? state.visitsAbort.signal : undefined
        })
            .then(function (resp) {
                return resp.json().catch(function () { return {}; }).then(function (json) {
                    if (!resp.ok || json.ok === false) {
                        var err = new Error(json.message || json.error || ('โหลดรายการเคสไม่สำเร็จ (HTTP ' + resp.status + ')'));
                        if (resp.status === 401 && json.auth_required) {
                            err.authRequired = true;
                            err.loginUrl = json.login_url;
                        }
                        throw err;
                    }
                    return json;
                });
            })
            .then(function (payload) {
                renderVisitsTable(payload);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                if (tbody) {
                    if (err && err.authRequired) {
                        var loginHref = safeSameOriginLoginUrl(err.loginUrl, '/staff/login?next=%2Fqueue-flow%3Ftab%3Der');
                        tbody.innerHTML = '<tr><td colspan="15" class="qfe-empty-row" style="padding:26px 16px;">' +
                            '<div style="display:inline-flex;flex-direction:column;align-items:center;gap:10px;max-width:480px;">' +
                            '<div style="color:#1e3a8a;font-weight:700;"><i class="fas fa-user-lock"></i> ' +
                            escapeHtml(err.message || 'กรุณาเข้าสู่ระบบเจ้าหน้าที่เพื่อดูข้อมูลรายเคส') + '</div>' +
                            '<div style="color:#64748b;font-size:12.5px;">ข้อมูลภาพรวม KPI กราฟ และ Mind-Map เปิดดูได้ปกติโดยไม่ต้องล็อกอิน</div>' +
                            '<a href="' + escapeHtml(loginHref) + '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;background:#0f766e;color:#fff;font-weight:700;text-decoration:none;font-size:13px;">' +
                            '<i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบเจ้าหน้าที่</a>' +
                            '</div></td></tr>';
                        return;
                    }
                    tbody.innerHTML = '<tr><td colspan="15" class="qfe-empty-row" style="color:#b91c1c;">' +
                        escapeHtml((err && err.message) ? err.message : 'ไม่สามารถโหลดรายการเคสได้') +
                        '</td></tr>';
                }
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

    function openTimelineModal(visitToken, openerBtn) {
        if (!/^[a-f0-9]{64}$/.test(String(visitToken || ''))) {
            return;
        }
        state.lastModalOpener = openerBtn || document.activeElement;

        var backdrop = byId('qfeTimelineModal');
        var body = byId('qfeModalBody');
        var title = byId('qfeModalTitle');
        var sub = byId('qfeModalSub');
        if (!backdrop || !body) return;

        backdrop.classList.add('is-open');
        if (title) title.textContent = 'ไทม์ไลน์ผู้ป่วยห้องฉุกเฉิน';
        if (sub) sub.textContent = 'กำลังโหลดรายละเอียด...';
        body.innerHTML = '<div style="text-align:center;padding:30px;color:#64748b;"><i class="fas fa-spinner fa-spin"></i> กำลังดึงข้อมูลไทม์ไลน์...</div>';

        var closeBtn = byId('qfeModalCloseBtn');
        if (closeBtn) closeBtn.focus();

        if (state.timelineAbort) {
            state.timelineAbort.abort();
        }
        state.timelineAbort = typeof AbortController === 'function' ? new AbortController() : null;

        fetch(URLS.visitDetailBase + '/' + encodeURIComponent(visitToken), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: state.timelineAbort ? state.timelineAbort.signal : undefined
        })
            .then(function (resp) {
                return resp.json().catch(function () { return {}; }).then(function (json) {
                    if (!resp.ok || json.ok === false) {
                        var err = new Error(json.message || 'โทเค็นหมดอายุหรือพบข้อผิดพลาด กรุณารีเฟรชตารางแล้วลองใหม่');
                        if (resp.status === 401 && json.auth_required) {
                            err.authRequired = true;
                            err.loginUrl = json.login_url;
                        }
                        throw err;
                    }
                    return json;
                });
            })
            .then(function (data) {
                renderTimelineModalContent(data);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                if (err && err.authRequired) {
                    var loginHref = safeSameOriginLoginUrl(err.loginUrl, '/staff/login?next=%2Fqueue-flow%3Ftab%3Der');
                    if (sub) sub.textContent = 'ต้องยืนยันตัวตนเจ้าหน้าที่';
                    body.innerHTML = '<div style="text-align:center;padding:28px 16px;">' +
                        '<div style="color:#1e3a8a;font-weight:700;margin-bottom:8px;"><i class="fas fa-user-lock"></i> ' +
                        escapeHtml(err.message || 'กรุณาเข้าสู่ระบบเจ้าหน้าที่เพื่อดูไทม์ไลน์รายเคส') + '</div>' +
                        '<a href="' + escapeHtml(loginHref) + '" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;background:#0f766e;color:#fff;font-weight:700;text-decoration:none;font-size:13px;">' +
                        '<i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบเจ้าหน้าที่</a></div>';
                    return;
                }
                body.innerHTML = '<div class="qfe-banner qfe-banner-error is-show" style="margin:0;">' +
                    '<i class="fas fa-exclamation-triangle"></i><span>' +
                    escapeHtml((err && err.message) ? err.message : 'ไม่สามารถเปิดไทม์ไลน์ได้') +
                    '</span></div>';
            });
    }

    function closeTimelineModal() {
        if (state.timelineAbort) {
            state.timelineAbort.abort();
            state.timelineAbort = null;
        }
        var backdrop = byId('qfeTimelineModal');
        if (backdrop) backdrop.classList.remove('is-open');
        if (state.lastModalOpener && typeof state.lastModalOpener.focus === 'function') {
            try { state.lastModalOpener.focus(); } catch (e) { /* noop */ }
        }
    }

    /* ================= Renderers ================= */

    function renderReport(report) {
        if (!report || typeof report !== 'object') return;

        var kpi = report.kpi || {};
        var totalVisits = toNum(kpi.total_visits) || 0;

        setText('qfeUpdatedAtText', 'อัปเดตล่าสุด: ' + (report.updated_at || '—'));
        showEmpty(totalVisits === 0);

        renderSourceNotice(report);
        renderHero207030(report);
        renderKpiCards(report);
        renderEsiSection(report);
        renderInsights(report.rule_insights || []);
        renderFastTrack(report.fast_track || {});
        renderMindMap(report.mindmap || {});
        renderShiftsAndHourly(report.shifts || [], report.hourly_heatmap || {});
        renderSources(report.sources || []);
        resizeCharts();
    }

    function renderSourceNotice(report) {
        var el = byId('qfeSourceNoticeText');
        var chipsEl = byId('qfeFilterMetaChips');
        var kpi = report.kpi || {};
        var comp = kpi.data_completeness || {};
        var fb = toNum(comp.fallback_visits) || 0;
        var useFallback = !(report.filters && (report.filters.use_fallback === false || String(report.filters.use_fallback) === '0'));
        var overallPct = toNum(comp.overall_pct);

        if (el) {
            var parts = [];
            if (overallPct !== null) {
                parts.push('ความครบถ้วนเวลาเฉลี่ย <strong>' + escapeHtml(fmtPct(overallPct)) + '</strong>');
            }
            if (useFallback) {
                parts.push('เปิดใช้ fallback จาก <code>ovst_service_time (OPD-ER)</code> จำนวน <strong>' + escapeHtml(fmtIntZero(fb)) + '</strong> ราย (ติดป้ายระบุชัดเจน)');
            } else {
                parts.push('ปิด fallback — นับเฉพาะเวลาจริงจาก <code>er_regist</code> เท่านั้น');
            }
            var schema = report.schema || {};
            var optFields = schema.available_optional_fields;
            if (optFields && typeof optFields === 'object' && !Array.isArray(optFields)) {
                var missingOpt = Object.keys(optFields).filter(function (k) { return !optFields[k]; });
                if (missingOpt.length > 0) {
                    parts.push('ฟิลด์เสริมที่ยังไม่พบในฐานข้อมูล: <code>' + escapeHtml(missingOpt.slice(0, 6).join(', ')) +
                        (missingOpt.length > 6 ? ' +' + (missingOpt.length - 6) : '') + '</code>');
                }
            }
            el.innerHTML = parts.join(' • ');
        }

        if (chipsEl) {
            var f = report.filters || {};
            var chipHtml = [];
            if (f.start_date && f.end_date) {
                chipHtml.push('<span class="qfe-chip"><i class="far fa-calendar"></i> ' + escapeHtml(f.start_date + ' → ' + f.end_date) + '</span>');
            }
            if (f.esi_scope && f.esi_scope !== 'all') {
                chipHtml.push('<span class="qfe-chip qfe-chip-er">ESI: ' + escapeHtml(f.esi_scope) + '</span>');
            }
            if (f.shift && f.shift !== 'all') {
                chipHtml.push('<span class="qfe-chip qfe-chip-teal">เวร: ' + escapeHtml(f.shift) + '</span>');
            }
            chipsEl.innerHTML = chipHtml.join('');
        }
    }

    function renderHero207030(report) {
        var goal = report.goal_20_70_30 || {};
        var kpi = report.kpi || {};
        var los = kpi.total_los || {};

        var passPct = toNum(los.pass_pct);
        var passCount = toNum(los.pass_count);
        var overCount = toNum(los.over_count);
        var missingCount = toNum(los.missing_count);

        setText('qfeHeroPassPct', fmtPct(passPct));
        setText('qfeHeroPassCount', fmtInt(passCount));
        setText('qfeHeroOverCount', fmtInt(overCount));
        setText('qfeHeroMissingCount', fmtInt(missingCount));

        var pins = goal.summary_pins || los;
        var medVal = toNum(pins.median_min);
        var meanVal = toNum(pins.avg_min);
        var p90Val = toNum(pins.p90_min);

        setText('qfeRulerSummaryText', 'มัธยฐาน ' + fmtMin(medVal) + ' | เฉลี่ย ' + fmtMin(meanVal) + ' | P90 ' + fmtMin(p90Val));

        placeRulerPin('qfePinMed', 'qfePinMedTag', medVal, 'Med');
        placeRulerPin('qfePinMean', 'qfePinMeanTag', meanVal, 'Avg');
        placeRulerPin('qfePinP90', 'qfePinP90Tag', p90Val, 'P90');

        // 3 Segments (exclude total_los summary entry from the 3-column 20-70-30 grid)
        var rawSegs = Array.isArray(goal.segments) ? goal.segments : [];
        var segs = rawSegs.filter(function (s) { return s && s.key !== 'total_los'; });
        var segWrap = byId('qfeGoalSegments');
        if (segWrap) {
            if (segs.length === 0) {
                segs = [
                    Object.assign({ key: 'door_to_doctor', label: 'เข้าประตู → พบแพทย์', target_min: 20 }, kpi.door_to_doctor || {}),
                    Object.assign({ key: 'treatment', label: 'ตรวจรักษา / รอผลตรวจ', target_min: 70 }, kpi.treatment || {}),
                    Object.assign({ key: 'disposition', label: 'ตัดสินใจ / จำหน่าย', target_min: 30 }, kpi.disposition || {})
                ];
            }
            segWrap.innerHTML = segs.map(function (seg) {
                var target = toNum(seg.target_min) || 0;
                var mean = toNum(seg.avg_min);
                var med = toNum(seg.median_min);
                var p90 = toNum(seg.p90_min);
                var pPct = toNum(seg.pass_pct);
                var miss = toNum(seg.missing_count);
                var sev = seg.severity || (mean === null ? 'neutral' : (mean <= target ? 'ok' : (mean <= target * 1.25 ? 'warn' : 'critical')));
                var sInfo = severityInfo(sev);
                var ratio = (mean !== null && target > 0) ? Math.min(100, Math.round((mean / target) * 100)) : 0;

                return '<div class="qfe-seg-card is-' + escapeHtml(sev) + '">' +
                    '<div class="qfe-seg-head">' +
                        '<span class="qfe-seg-title">' + escapeHtml(seg.label || seg.key || '') + '</span>' +
                        '<span class="qfe-seg-target qfe-num">เป้า ≤ ' + escapeHtml(fmtInt(target)) + ' น.</span>' +
                    '</div>' +
                    '<div class="qfe-seg-value-row">' +
                        '<span class="qfe-seg-value qfe-num">' + escapeHtml(fmtMin(mean)) + '</span>' +
                        '<span class="qfe-seg-pass qfe-num">ผ่าน ' + escapeHtml(fmtPct(pPct)) + '</span>' +
                    '</div>' +
                    '<div class="qfe-seg-bar"><div class="qfe-seg-bar-fill" style="width:' + ratio + '%;background:' + sInfo.bar + ';"></div></div>' +
                    '<div class="qfe-seg-meta qfe-num">' +
                        '<span>Med: <strong>' + escapeHtml(fmtMin(med)) + '</strong></span>' +
                        '<span>P90: <strong>' + escapeHtml(fmtMin(p90)) + '</strong></span>' +
                        '<span>ขาดเวลา: <strong>' + escapeHtml(fmtInt(miss)) + '</strong></span>' +
                    '</div>' +
                '</div>';
            }).join('');
        }

        // LOS Distribution Bands
        var bands = Array.isArray(goal.los_bands) ? goal.los_bands : [];
        var bandColors = ['#059669', '#10b981', '#0ea5e9', '#38bdf8', '#f59e0b', '#f97316', '#dc2626'];
        var totalBandCount = bands.reduce(function (sum, b) { return sum + (toNum(b.count) || 0); }, 0);
        setText('qfeLosBandsNote', 'รวมเคสที่มีเวลาจำหน่ายจริง ' + fmtIntZero(totalBandCount) + ' ราย');

        var stackEl = byId('qfeLosStack');
        var legEl = byId('qfeLosLegend');
        if (stackEl && legEl) {
            if (bands.length === 0 || totalBandCount === 0) {
                stackEl.innerHTML = '';
                legEl.innerHTML = '<span style="color:#e2e8f0;">ยังไม่มีเคสที่มีเวลาจำหน่ายครบถ้วนสำหรับคำนวณการกระจาย LOS</span>';
            } else {
                stackEl.innerHTML = bands.map(function (b, i) {
                    var cnt = toNum(b.count) || 0;
                    var pct = toNum(b.pct !== undefined ? b.pct : (b.share_pct !== undefined ? b.share_pct : (cnt / totalBandCount * 100))) || 0;
                    var color = b.color || bandColors[i % bandColors.length];
                    if (pct <= 0) return '';
                    return '<div class="qfe-los-seg" style="width:' + pct.toFixed(2) + '%;background:' + escapeHtml(color) + ';" ' +
                        'title="' + escapeHtml((b.label || b.key || '') + ': ' + fmtIntZero(cnt) + ' ราย (' + fmtPct(pct) + ')') + '"></div>';
                }).join('');

                legEl.innerHTML = bands.map(function (b, i) {
                    var cnt = toNum(b.count) || 0;
                    var pct = toNum(b.pct !== undefined ? b.pct : (b.share_pct !== undefined ? b.share_pct : (cnt / totalBandCount * 100))) || 0;
                    var color = b.color || bandColors[i % bandColors.length];
                    return '<span class="qfe-los-leg-item qfe-num">' +
                        '<span class="qfe-los-swatch" style="background:' + escapeHtml(color) + ';"></span>' +
                        '<span>' + escapeHtml(b.label || b.key || '') + ': <strong>' + escapeHtml(fmtIntZero(cnt)) + '</strong> (' + escapeHtml(fmtPct(pct)) + ')</span>' +
                    '</span>';
                }).join('');
            }
        }
    }

    function placeRulerPin(pinId, tagId, val, prefix) {
        var pin = byId(pinId);
        var tag = byId(tagId);
        if (!pin || !tag) return;
        if (val === null) {
            pin.style.display = 'none';
            return;
        }
        var clamped = Math.max(0, Math.min(240, val));
        var pct = (clamped / 240) * 100;
        pin.style.left = pct.toFixed(2) + '%';
        pin.style.display = 'flex';
        tag.textContent = prefix + ' ' + fmtNum(val, 0) + (val > 240 ? '+' : '') + ' น.';
    }

    function renderKpiCards(report) {
        var kpi = report.kpi || {};
        var triage = kpi.triage_4m || {};
        var doctor = kpi.door_to_doctor || {};
        var los = kpi.total_los || {};
        var obs = kpi.observe || {};
        var comp = kpi.data_completeness || {};
        var disp = kpi.dispositions || {};
        var esiRows = Array.isArray(report.esi_breakdown) ? report.esi_breakdown : [];
        var urgent13Count = esiRows.reduce(function (sum, r) {
            var lvl = toNum(r.esi_level);
            return sum + ((lvl !== null && lvl >= 1 && lvl <= 3) ? (toNum(r.visit_count) || 0) : 0);
        }, 0);

        // 1. Visits
        setText('qfeKpiVisits', fmtIntZero(kpi.total_visits));
        setText('qfeKpiPatientsSub', 'ผู้ป่วยไม่ซ้ำ ' + fmtInt(kpi.unique_patients) + ' คน');
        var vMeta = byId('qfeKpiVisitsMeta');
        if (vMeta) {
            vMeta.innerHTML =
                '<span class="qfe-badge qfe-badge-neutral qfe-num">ESI 1–3: ' + escapeHtml(fmtIntZero(urgent13Count)) + '</span>' +
                '<span class="qfe-badge qfe-badge-neutral qfe-num">Observe: ' + escapeHtml(fmtIntZero(obs.total_count)) + '</span>';
        }

        // 2. Triage <= 4m
        setText('qfeKpiTriage', fmtPct(triage.pass_pct));
        setText('qfeKpiTriageSub', 'เฉลี่ย ' + fmtMin(triage.avg_min) + ' | มัธยฐาน ' + fmtMin(triage.median_min) + ' | ขาดบันทึก ' + fmtInt(triage.missing_count));
        var tMeta = byId('qfeKpiTriageMeta');
        if (tMeta) {
            tMeta.innerHTML = severityBadgeHtml(triage.severity || 'neutral', 'เป้า ≤ 4 นาที') +
                '<span class="qfe-badge qfe-badge-neutral qfe-num">N=' + escapeHtml(fmtInt(triage.count)) + '</span>';
        }

        // 3. Door -> Doctor
        setText('qfeKpiDoctor', fmtMin(doctor.avg_min));
        setText('qfeKpiDoctorSub', 'มัธยฐาน ' + fmtMin(doctor.median_min) + ' | P90 ' + fmtMin(doctor.p90_min) + ' | ≤ 20 น.: ' + fmtPct(doctor.pass_pct));
        var dMeta = byId('qfeKpiDoctorMeta');
        if (dMeta) {
            var fbDr = toNum(doctor.fallback_count) || 0;
            dMeta.innerHTML = severityBadgeHtml(doctor.severity || 'neutral', 'เป้า ≤ 20 น.') +
                (fbDr > 0 ? '<span class="qfe-src-tag qfe-src-fallback qfe-num">fallback ' + escapeHtml(fmtIntZero(fbDr)) + '</span>' : '<span class="qfe-src-tag qfe-src-er">er_regist</span>');
        }

        // 4. Total LOS <= 120m
        setText('qfeKpiLos', fmtPct(los.pass_pct));
        setText('qfeKpiLosSub', 'เฉลี่ย ' + fmtMin(los.avg_min) + ' | มัธยฐาน ' + fmtMin(los.median_min) + ' | P90 ' + fmtMin(los.p90_min));
        var lMeta = byId('qfeKpiLosMeta');
        if (lMeta) {
            lMeta.innerHTML = severityBadgeHtml(los.severity || 'neutral', 'เป้า ≤ 120 น.') +
                '<span class="qfe-badge qfe-badge-neutral qfe-num">ขาดเวลา ' + escapeHtml(fmtInt(los.missing_count)) + '</span>';
        }

        // 5. Observe <= 4h (240m)
        setText('qfeKpiObserve', fmtPct(obs.pass_pct));
        setText('qfeKpiObserveSub', 'เคส Observe ' + fmtInt(obs.total_count) + ' ราย | เกิน 240 น.: ' + fmtInt(obs.over_count) + ' | ขาดเวลา ' + fmtInt(obs.missing_count));
        var oMeta = byId('qfeKpiObserveMeta');
        if (oMeta) {
            oMeta.innerHTML = severityBadgeHtml(obs.severity || 'neutral', 'เป้า ≤ 240 น.') +
                '<span class="qfe-badge qfe-badge-neutral qfe-num">Avg ' + escapeHtml(fmtMin(obs.avg_min)) + '</span>';
        }

        // 6. Completeness
        setText('qfeKpiComplete', fmtPct(comp.overall_pct));
        var fbTotal = toNum(comp.fallback_visits) || 0;
        setText('qfeKpiCompleteSub', 'ใช้ fallback OPD-ER ' + fmtIntZero(fbTotal) + ' ราย');
        var cMeta = byId('qfeKpiCompleteMeta');
        if (cMeta) {
            cMeta.innerHTML =
                '<span class="qfe-badge qfe-badge-neutral qfe-num">กลับบ้าน ' + escapeHtml(fmtIntZero(disp.home_count)) + '</span>' +
                '<span class="qfe-badge qfe-badge-neutral qfe-num">Admit ' + escapeHtml(fmtIntZero(disp.admit_count)) + '</span>' +
                '<span class="qfe-badge qfe-badge-neutral qfe-num">Refer ' + escapeHtml(fmtIntZero(disp.refer_count)) + '</span>';
        }
    }

    function renderEsiSection(report) {
        var rows = Array.isArray(report.esi_breakdown) ? report.esi_breakdown : [];
        var tbody = byId('qfeEsiTableBody');

        if (tbody) {
            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="qfe-empty-row">ไม่พบข้อมูลระดับ ESI ในช่วงวันที่เลือก</td></tr>';
            } else {
                tbody.innerHTML = rows.map(function (r) {
                    var lvl = toNum(r.esi_level);
                    var target = toNum(r.wait_target_min);
                    var legacy = toNum(r.legacy_wait_target_min);
                    var targetHtml = target === null ? '—' : ('≤ ' + escapeHtml(fmtInt(target)) + ' น.');
                    if (legacy !== null && target !== null && legacy !== target) {
                        targetHtml += '<div style="font-size:10.5px;color:#92400e;">เดิม ≤ ' + escapeHtml(fmtInt(legacy)) + ' น.</div>';
                    }

                    var wMean = toNum(r.wait_avg_min);
                    var wMed = toNum(r.wait_median_min);
                    var wP90 = toNum(r.wait_p90_min);
                    var wPass = toNum(r.wait_pass_pct);
                    var losPass = toNum(r.los_pass_120_pct);
                    var missing = toNum(r.wait_missing_count);
                    var admit = toNum(r.admit_count) || 0;
                    var refer = toNum(r.refer_count) || 0;

                    return '<tr>' +
                        '<td>' + esiBadgeHtml(lvl, r.short_label || r.label) + '</td>' +
                        '<td class="is-right qfe-num"><strong>' + escapeHtml(fmtIntZero(r.visit_count)) + '</strong></td>' +
                        '<td class="is-right qfe-num">' + escapeHtml(fmtPct(r.share_pct)) + '</td>' +
                        '<td class="is-center qfe-num">' + targetHtml + '</td>' +
                        '<td class="is-right qfe-num">' + (wPass === null ? '—' : severityBadgeHtml(r.severity || 'neutral', fmtPct(wPass))) + '</td>' +
                        '<td class="is-right qfe-num">' + escapeHtml(fmtMin(wMean)) + ' / ' + escapeHtml(fmtMin(wMed)) + ' / ' + escapeHtml(fmtMin(wP90)) + '</td>' +
                        '<td class="is-right qfe-num">' + escapeHtml(fmtPct(losPass)) + '</td>' +
                        '<td class="is-right qfe-num">' + escapeHtml(fmtInt(missing)) + '</td>' +
                        '<td class="is-right qfe-num">' + escapeHtml(fmtIntZero(admit)) + ' / ' + escapeHtml(fmtIntZero(refer)) + '</td>' +
                    '</tr>';
                }).join('');
            }
        }

        renderEsiChart(rows);
    }

    function renderEsiChart(rows) {
        var canvas = byId('qfeEsiChart');
        if (!canvas || typeof window.Chart !== 'function') return;

        var chartRows = rows.filter(function (r) {
            var lvl = toNum(r.esi_level);
            return lvl !== null && lvl >= 1 && lvl <= 5;
        });

        var labels = chartRows.map(function (r) { return r.short_label || ('ESI ' + r.esi_level); });
        var actualWait = chartRows.map(function (r) { return toNum(r.wait_avg_min); });
        var targetWait = chartRows.map(function (r) { return toNum(r.wait_target_min); });
        var legacyWait = chartRows.map(function (r) { return toNum(r.legacy_wait_target_min); });

        if (state.esiChart) {
            state.esiChart.destroy();
            state.esiChart = null;
        }

        state.esiChart = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'รอพบแพทย์จริง Avg (น.)',
                        data: actualWait,
                        backgroundColor: ['#dc2626', '#ec4899', '#eab308', '#16a34a', '#64748b'],
                        borderRadius: 6
                    },
                    {
                        label: 'เป้า ER อุ่นใจ 2570 (น.)',
                        data: targetWait,
                        backgroundColor: 'rgba(15, 42, 95, 0.75)',
                        borderRadius: 6
                    },
                    {
                        label: 'เป้าเดิม MOPH (น.)',
                        data: legacyWait,
                        backgroundColor: 'rgba(148, 163, 184, 0.55)',
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { font: { family: 'Sarabun', size: 12 } } },
                    title: { display: true, text: 'เทียบเวลารอพบแพทย์จริง vs เป้าหมาย (นาที)', font: { family: 'Sarabun', size: 13, weight: 'bold' }, color: '#0f2a5f' }
                },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'นาที', font: { family: 'Sarabun' } } },
                    x: { ticks: { font: { family: 'Sarabun', size: 11 } } }
                }
            }
        });
    }

    function renderInsights(insights) {
        var wrap = byId('qfeInsightsList');
        if (!wrap) return;
        if (!Array.isArray(insights) || insights.length === 0) {
            wrap.innerHTML = '<div class="qfe-insight-item is-info"><div class="qfe-insight-body">ไม่พบประเด็นคอขวดเร่งด่วนในช่วงวันที่และตัวกรองที่เลือก</div></div>';
            return;
        }
        wrap.innerHTML = insights.map(function (ins) {
            var sev = String(ins.severity || ins.level || 'info').toLowerCase();
            var cls = (sev === 'critical' || sev === 'warn' || sev === 'ok') ? ('is-' + sev) : 'is-info';
            var title = ins.title || ins.label || 'ข้อสังเกต';
            var detail = ins.detail || ins.message || ins.description || '';
            var rec = ins.recommendation || ins.action || '';
            var metricBadge = ins.metric || ins.metric_text || '';
            return '<div class="qfe-insight-item ' + cls + '">' +
                '<div class="qfe-insight-head">' +
                    '<span>' + escapeHtml(title) + '</span>' +
                    (metricBadge ? '<span class="qfe-num" style="font-size:11.5px;color:#334155;">' + escapeHtml(metricBadge) + '</span>' : '') +
                '</div>' +
                '<div class="qfe-insight-body">' + escapeHtml(detail) + '</div>' +
                (rec ? '<div class="qfe-insight-action"><i class="fas fa-arrow-right"></i> ' + escapeHtml(rec) + '</div>' : '') +
            '</div>';
        }).join('');
    }

    function renderFastTrack(ft) {
        var grid = byId('qfeFastTrackGrid');
        if (!grid) return;

        var byKey = {};
        if (Array.isArray(ft && ft.metrics)) {
            ft.metrics.forEach(function (item) {
                if (item && item.key) byKey[String(item.key)] = item;
            });
        }

        var groups = [
            {
                key: 'stroke',
                title: 'Stroke Fast Track',
                icon: 'fa-brain',
                cls: 'is-stroke',
                metrics: [
                    { key: 'stroke_ct', label: 'Door → CT (สแกนสมอง)', target: 25, op: '≤' },
                    { key: 'stroke_needle', label: 'Door → Needle (IV rt-PA)', target: 60, op: '<' }
                ]
            },
            {
                key: 'stemi',
                title: 'STEMI Fast Track',
                icon: 'fa-heartbeat',
                cls: 'is-stemi',
                metrics: [
                    { key: 'stemi_ekg', label: 'Door → EKG (คลื่นไฟฟ้าหัวใจ)', target: 10, op: '≤' },
                    { key: 'stemi_balloon', label: 'Door → Balloon / PCI', target: 90, op: '<' }
                ]
            },
            {
                key: 'sepsis',
                title: 'Sepsis 1-Hour Bundle',
                icon: 'fa-virus',
                cls: 'is-sepsis',
                metrics: [
                    { key: 'sepsis_door_abx', label: 'Door → Antibiotic (1-Hr)', target: 60, op: '≤' },
                    { key: 'sepsis_rec_abx', label: 'Recognition → Antibiotic', target: 60, op: '≤' }
                ]
            }
        ];

        grid.innerHTML = groups.map(function (g) {
            var mHtml = g.metrics.map(function (m) {
                var md = byKey[m.key] || {};
                var recCount = toNum(md.recorded_count) || 0;
                var target = toNum(md.target_min) !== null ? toNum(md.target_min) : m.target;
                var op = md.comparator === 'lt' ? '<' : m.op;
                if (recCount === 0) {
                    return '<div class="qfe-ft-metric">' +
                        '<div class="qfe-ft-metric-top">' +
                            '<span class="qfe-ft-metric-label">' + escapeHtml(md.label || m.label) + '</span>' +
                            '<span class="qfe-ft-metric-target qfe-num">เป้า ' + escapeHtml(op + ' ' + target) + ' น.</span>' +
                        '</div>' +
                        '<div class="qfe-ft-empty"><i class="far fa-folder-open"></i> ยังไม่พบการบันทึกเวลาจริงในช่วงวันที่เลือก</div>' +
                    '</div>';
                }
                return '<div class="qfe-ft-metric">' +
                    '<div class="qfe-ft-metric-top">' +
                        '<span class="qfe-ft-metric-label">' + escapeHtml(md.label || m.label) + '</span>' +
                        '<span class="qfe-ft-metric-target qfe-num">เป้า ' + escapeHtml(op + ' ' + target) + ' น.</span>' +
                    '</div>' +
                    '<div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;">' +
                        '<span class="qfe-ft-val qfe-num">' + escapeHtml(fmtMin(md.avg_min)) + '</span>' +
                        severityBadgeHtml(md.status || 'neutral', 'ผ่าน ' + fmtPct(md.pass_pct)) +
                    '</div>' +
                    '<div class="qfe-ft-stats qfe-num">บันทึก ' + escapeHtml(fmtIntZero(recCount)) + ' ราย | Med ' + escapeHtml(fmtMin(md.median_min)) + ' | P90 ' + escapeHtml(fmtMin(md.p90_min)) + '</div>' +
                '</div>';
            }).join('');

            return '<div class="qfe-ft-card ' + g.cls + '">' +
                '<div class="qfe-ft-head">' +
                    '<span class="qfe-ft-name"><i class="fas ' + g.icon + '" style="margin-right:6px;"></i>' + escapeHtml(g.title) + '</span>' +
                '</div>' +
                mHtml +
            '</div>';
        }).join('');
    }

    /* ================= Interactive ER Mind-Map (SVG) ================= */

    var MM_LAYOUT = {
        arrival:     { x: 20,  y: 175, w: 128, h: 72, title: 'เข้าประตู ER' },
        triage:      { x: 185, y: 175, w: 138, h: 72, title: 'คัดแยก Triage' },
        wait_doctor: { x: 360, y: 175, w: 145, h: 72, title: 'รอพบแพทย์' },
        treatment:   { x: 545, y: 175, w: 150, h: 72, title: 'ตรวจรักษา' },
        lab:         { x: 500, y: 38,  w: 128, h: 66, title: 'Lab / แลป' },
        xray:        { x: 660, y: 38,  w: 128, h: 66, title: 'X-Ray / CT' },
        disposition: { x: 740, y: 175, w: 148, h: 72, title: 'ตัดสินใจ/จำหน่าย' },
        home:        { x: 965, y: 50,  w: 185, h: 60, title: 'กลับบ้าน (Home)' },
        admit:       { x: 965, y: 132, w: 185, h: 60, title: 'Admit (รับไว้)' },
        refer:       { x: 965, y: 214, w: 185, h: 60, title: 'Refer (ส่งต่อ)' },
        observe:     { x: 965, y: 296, w: 185, h: 64, title: 'Observe (≤ 4 ชม.)' }
    };

    var MM_EDGES_DEFAULT = [
        ['arrival', 'triage'],
        ['triage', 'wait_doctor'],
        ['wait_doctor', 'treatment'],
        ['treatment', 'lab'],
        ['treatment', 'xray'],
        ['treatment', 'disposition'],
        ['disposition', 'home'],
        ['disposition', 'admit'],
        ['disposition', 'refer'],
        ['disposition', 'observe']
    ];

    function normalizeNodeMap(mm) {
        var map = {};
        var nodes = Array.isArray(mm.nodes) ? mm.nodes : [];
        nodes.forEach(function (n) {
            if (n && n.id) {
                map[String(n.id)] = n;
            }
        });
        return map;
    }

    function renderMindMap(mm) {
        var svg = byId('qfeMindmapSvg');
        if (!svg) return;

        var nodeMap = normalizeNodeMap(mm || {});
        var edges = (Array.isArray(mm && mm.edges) && mm.edges.length > 0)
            ? mm.edges.map(function (e) { return [String(e.from), String(e.to), e]; })
            : MM_EDGES_DEFAULT;

        var defs = '<defs>' +
            '<marker id="qfeArrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">' +
                '<path d="M 0 0 L 10 5 L 0 10 z" fill="#64748b"></path>' +
            '</marker>' +
            '<marker id="qfeArrowCrit" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">' +
                '<path d="M 0 0 L 10 5 L 0 10 z" fill="#dc2626"></path>' +
            '</marker>' +
        '</defs>';

        var edgesHtml = edges.map(function (edge) {
            var a = MM_LAYOUT[edge[0]];
            var b = MM_LAYOUT[edge[1]];
            if (!a || !b) return '';
            var meta = edge[2] || {};
            var sev = meta.severity || 'neutral';
            var stroke = sev === 'critical' ? '#dc2626' : (sev === 'warn' ? '#d97706' : '#64748b');
            var marker = sev === 'critical' ? 'url(#qfeArrowCrit)' : 'url(#qfeArrow)';
            var d = '';

            if ((edge[1] === 'lab' || edge[1] === 'xray') && edge[0] === 'treatment') {
                var sx = a.x + a.w / 2;
                var sy = a.y;
                var ex = b.x + b.w / 2;
                var ey = b.y + b.h;
                var midY = (sy + ey) / 2;
                d = 'M ' + sx + ' ' + sy + ' C ' + sx + ' ' + midY + ', ' + ex + ' ' + midY + ', ' + ex + ' ' + ey;
            } else {
                var x1 = a.x + a.w;
                var y1 = a.y + a.h / 2;
                var x2 = b.x;
                var y2 = b.y + b.h / 2;
                var dx = Math.max(24, (x2 - x1) * 0.5);
                d = 'M ' + x1 + ' ' + y1 + ' C ' + (x1 + dx) + ' ' + y1 + ', ' + (x2 - dx) + ' ' + y2 + ', ' + x2 + ' ' + y2;
            }

            var isBranch = (edge[1] === 'lab' || edge[1] === 'xray');
            return '<path class="qfe-mm-edge" d="' + d + '" fill="none" stroke="' + stroke + '" ' +
                'stroke-width="' + (sev === 'critical' ? '2.6' : '2') + '"' +
                (isBranch ? ' stroke-dasharray="5,4"' : '') +
                ' marker-end="' + marker + '"></path>';
        }).join('');

        var nodesHtml = Object.keys(MM_LAYOUT).map(function (id) {
            var pos = MM_LAYOUT[id];
            var n = nodeMap[id] || { id: id, label: pos.title, severity: 'neutral' };
            var info = severityInfo(n.severity || 'neutral');
            var label = n.label || pos.title;
            var metricVal = pickMetricValue(n, state.mmMetric);
            var cnt = toNum(n.visit_count !== undefined ? n.visit_count : n.count);
            var target = toNum(n.target_min);
            var isSelected = (state.mmSelectedNodeId === id);

            var subLine = '';
            if (metricVal !== null) {
                subLine = metricLabelTh(state.mmMetric) + ' ' + fmtMin(metricVal);
            } else if (cnt !== null) {
                subLine = fmtIntZero(cnt) + ' ราย';
            } else {
                subLine = '—';
            }

            // Avoid duplicating the count text on line 3 for count-only nodes (arrival / home / admit / refer)
            var thirdLine = target !== null
                ? ('เป้า ≤ ' + fmtInt(target) + ' น.')
                : (metricVal !== null && cnt !== null ? (fmtIntZero(cnt) + ' ราย') : '');

            var yTitle = thirdLine ? (pos.h <= 66 ? 21 : 24) : Math.round(pos.h * 0.39);
            var ySub = thirdLine ? (pos.h <= 66 ? 39 : 44) : Math.round(pos.h * 0.72);
            var yThird = pos.h <= 66 ? 55 : 60;

            return '<g class="qfe-mm-node' + (isSelected ? ' is-selected' : '') + '" data-qfe-mm-node="' + escapeHtml(id) + '" transform="translate(' + pos.x + ',' + pos.y + ')" role="button" tabindex="0">' +
                '<rect class="qfe-mm-rect" width="' + pos.w + '" height="' + pos.h + '" rx="12" ry="12" fill="' + info.fill + '" stroke="' + info.stroke + '" stroke-width="2"></rect>' +
                '<text x="' + (pos.w / 2) + '" y="' + yTitle + '" text-anchor="middle" font-family="Sarabun, sans-serif" font-size="12.5" font-weight="800" fill="#0f2a5f">' + escapeHtml(label) + '</text>' +
                '<text x="' + (pos.w / 2) + '" y="' + ySub + '" text-anchor="middle" font-family="Sarabun, sans-serif" font-size="13" font-weight="800" fill="' + info.stroke + '">' + escapeHtml(subLine) + '</text>' +
                (thirdLine ? '<text x="' + (pos.w / 2) + '" y="' + yThird + '" text-anchor="middle" font-family="Sarabun, sans-serif" font-size="10.5" font-weight="600" fill="#475569">' + escapeHtml(thirdLine) + '</text>' : '') +
            '</g>';
        }).join('');

        // Subtle labels on frame
        var frameLabel = '<text x="590" y="22" text-anchor="middle" font-family="Sarabun, sans-serif" font-size="11.5" font-weight="700" fill="#64748b">งานตรวจสนับสนุนแบบขนาน (Ancillary)</text>';

        svg.innerHTML = defs + frameLabel + edgesHtml + nodesHtml;

        svg.querySelectorAll('[data-qfe-mm-node]').forEach(function (el) {
            el.addEventListener('click', function () {
                var nid = el.getAttribute('data-qfe-mm-node');
                state.mmSelectedNodeId = nid;
                renderMindMap(state.report ? state.report.mindmap : {});
                renderMindMapInspector(nid, nodeMap[nid]);
            });
            el.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter' || ev.key === ' ') {
                    ev.preventDefault();
                    el.click();
                }
            });
        });

        if (state.mmSelectedNodeId) {
            renderMindMapInspector(state.mmSelectedNodeId, nodeMap[state.mmSelectedNodeId]);
        } else if (nodeMap.wait_doctor) {
            renderMindMapInspector('wait_doctor', nodeMap.wait_doctor);
        }
    }

    function renderMindMapInspector(id, node) {
        var n = node || { id: id, label: (MM_LAYOUT[id] && MM_LAYOUT[id].title) || id };
        setText('qfeMmInsTitle', n.label || id);
        var subParts = [];
        if (n.sublabel) subParts.push(n.sublabel);
        if (toNum(n.target_min) !== null) subParts.push('เกณฑ์เป้าหมาย ≤ ' + fmtInt(n.target_min) + ' นาที');
        if (n.source_note) subParts.push(n.source_note);
        setText('qfeMmInsSub', subParts.join(' • ') || 'รายละเอียดสถิติของจุดบริการในแผนผัง ER');

        var metrics = byId('qfeMmInsMetrics');
        if (!metrics) return;
        var mean = pickMetricValue(n, 'mean');
        var med = pickMetricValue(n, 'median');
        var p90 = pickMetricValue(n, 'p90');
        var cnt = toNum(n.visit_count !== undefined ? n.visit_count : n.count);
        var miss = toNum(n.missing_count !== undefined ? n.missing_count : n.missing);
        var pass = toNum(n.pass_pct);

        metrics.innerHTML =
            '<div class="qfe-mm-ins-chip">จำนวนเคส<strong class="qfe-num">' + escapeHtml(fmtInt(cnt)) + '</strong></div>' +
            '<div class="qfe-mm-ins-chip">เฉลี่ย<strong class="qfe-num">' + escapeHtml(fmtMin(mean)) + '</strong></div>' +
            '<div class="qfe-mm-ins-chip">มัธยฐาน<strong class="qfe-num">' + escapeHtml(fmtMin(med)) + '</strong></div>' +
            '<div class="qfe-mm-ins-chip">P90<strong class="qfe-num">' + escapeHtml(fmtMin(p90)) + '</strong></div>' +
            (pass !== null ? '<div class="qfe-mm-ins-chip">ผ่านเกณฑ์<strong class="qfe-num">' + escapeHtml(fmtPct(pass)) + '</strong></div>' : '') +
            (miss !== null ? '<div class="qfe-mm-ins-chip">ขาดเวลา<strong class="qfe-num">' + escapeHtml(fmtIntZero(miss)) + '</strong></div>' : '');
    }

    /* ================= Shifts & 24h Heatmap ================= */

    function renderShiftsAndHourly(shifts, heatmap) {
        renderShiftChart(Array.isArray(shifts) ? shifts : []);
        var hours = Array.isArray(heatmap && heatmap.hours) ? heatmap.hours : [];
        renderHourlyChart(hours);
        renderHeatmapTable(heatmap || {});
    }

    function renderShiftChart(shifts) {
        var canvas = byId('qfeShiftChart');
        if (!canvas || typeof window.Chart !== 'function') return;

        var labels = shifts.map(function (s) { return s.label || s.key || ''; });
        var counts = shifts.map(function (s) { return toNum(s.visit_count) || 0; });
        var drAvg = shifts.map(function (s) { return toNum(s.wait_avg_min); });
        var losAvg = shifts.map(function (s) { return toNum(s.los_avg_min); });

        if (state.shiftChart) {
            state.shiftChart.destroy();
            state.shiftChart = null;
        }

        state.shiftChart = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'จำนวนเคส (ราย)',
                        data: counts,
                        backgroundColor: 'rgba(37, 99, 235, 0.72)',
                        borderRadius: 6,
                        yAxisID: 'y'
                    },
                    {
                        label: 'รอแพทย์ Avg (น.)',
                        data: drAvg,
                        type: 'line',
                        borderColor: '#dc2626',
                        backgroundColor: '#dc2626',
                        tension: 0.3,
                        yAxisID: 'y1'
                    },
                    {
                        label: 'ER LOS Avg (น.)',
                        data: losAvg,
                        type: 'line',
                        borderColor: '#0f766e',
                        backgroundColor: '#0f766e',
                        tension: 0.3,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { font: { family: 'Sarabun', size: 11 } } },
                    title: { display: true, text: 'เปรียบเทียบ 3 เวร (ปริมาณเคส vs เวลารอเฉลี่ย)', font: { family: 'Sarabun', size: 13, weight: 'bold' }, color: '#0f2a5f' }
                },
                scales: {
                    y: { beginAtZero: true, position: 'left', title: { display: true, text: 'ราย', font: { family: 'Sarabun' } } },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'นาที', font: { family: 'Sarabun' } } },
                    x: { ticks: { font: { family: 'Sarabun', size: 11 } } }
                }
            }
        });
    }

    function renderHourlyChart(hours) {
        var canvas = byId('qfeHourlyChart');
        if (!canvas || typeof window.Chart !== 'function') return;

        var labels = hours.map(function (h) {
            var hr = h.hour !== undefined ? String(h.hour).padStart(2, '0') + ':00' : (h.label || '');
            return hr;
        });
        var counts = hours.map(function (h) { return toNum(h.visit_count) || 0; });
        var losAvg = hours.map(function (h) { return toNum(h.los_avg_min); });

        if (state.hourlyChart) {
            state.hourlyChart.destroy();
            state.hourlyChart = null;
        }

        state.hourlyChart = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'ปริมาณเคสรายชั่วโมง',
                        data: counts,
                        backgroundColor: 'rgba(15, 118, 110, 0.65)',
                        borderRadius: 4,
                        yAxisID: 'y'
                    },
                    {
                        label: 'ER LOS Avg (น.)',
                        data: losAvg,
                        type: 'line',
                        borderColor: '#d97706',
                        backgroundColor: '#d97706',
                        pointRadius: 2,
                        tension: 0.3,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { font: { family: 'Sarabun', size: 11 } } },
                    title: { display: true, text: 'ความหนาแน่นรายชั่วโมง (00:00–23:00)', font: { family: 'Sarabun', size: 13, weight: 'bold' }, color: '#0f2a5f' }
                },
                scales: {
                    y: { beginAtZero: true, position: 'left' },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } },
                    x: { ticks: { font: { family: 'Sarabun', size: 10 }, maxRotation: 45 } }
                }
            }
        });
    }

    function heatColor(ratio) {
        if (ratio <= 0) return { bg: '#f1f5f9', fg: '#94a3b8' };
        if (ratio < 0.25) return { bg: '#dbeafe', fg: '#1e3a8a' };
        if (ratio < 0.5) return { bg: '#93c5fd', fg: '#0f172a' };
        if (ratio < 0.75) return { bg: '#fbbf24', fg: '#0f172a' };
        return { bg: '#dc2626', fg: '#ffffff' };
    }

    function renderHeatmapTable(heatmap) {
        var wrap = byId('qfeHeatmapWrap');
        if (!wrap) return;

        var matrix = Array.isArray(heatmap.matrix) ? heatmap.matrix : [];
        var peakHour = heatmap.peak_hour;
        var peakCount = (peakHour && typeof peakHour === 'object')
            ? (toNum(peakHour.visit_count !== undefined ? peakHour.visit_count : peakHour.count) || 0)
            : 0;
        if (peakHour && typeof peakHour === 'object' && peakHour.hour !== null && peakHour.hour !== undefined && peakCount > 0) {
            setText('qfePeakHourText', 'ชั่วโมงพีค: ' + String(peakHour.hour).padStart(2, '0') + ':00 (' + fmtIntZero(peakCount) + ' ราย)');
        } else if (typeof peakHour === 'number' && Number.isFinite(peakHour)) {
            setText('qfePeakHourText', 'ชั่วโมงพีค: ' + String(peakHour).padStart(2, '0') + ':00');
        } else {
            setText('qfePeakHourText', '');
        }

        if (matrix.length === 0) {
            wrap.innerHTML = '<div style="font-size:12.5px;color:#64748b;padding:12px;">ยังไม่มีข้อมูลตาราง Heatmap ในช่วงวันที่เลือก</div>';
            return;
        }

        var metric = state.hmMetric;
        var maxVal = 0;
        matrix.forEach(function (row) {
            var cells = Array.isArray(row.cells) ? row.cells : (Array.isArray(row.hours) ? row.hours : []);
            cells.forEach(function (c) {
                var v = cellMetric(c, metric);
                if (v !== null && v > maxVal) maxVal = v;
            });
        });

        var headCells = '<th class="is-label">วัน / กลุ่ม</th>';
        for (var h = 0; h < 24; h++) {
            headCells += '<th>' + String(h).padStart(2, '0') + '</th>';
        }

        var bodyRows = matrix.map(function (row) {
            var rowLabel = row.label || row.day_label || row.date || '';
            var cells = Array.isArray(row.cells) ? row.cells : (Array.isArray(row.hours) ? row.hours : []);
            var byHour = {};
            cells.forEach(function (c, idx) {
                var hr = c && c.hour !== undefined ? Number(c.hour) : idx;
                byHour[hr] = c || {};
            });

            var tdHtml = '<th class="is-label">' + escapeHtml(rowLabel) + '</th>';
            for (var hr = 0; hr < 24; hr++) {
                var cell = byHour[hr] || {};
                var val = cellMetric(cell, metric);
                var ratio = (val !== null && maxVal > 0) ? (val / maxVal) : 0;
                var pal = heatColor(val === null || val === 0 ? 0 : ratio);
                var disp = val === null ? '·' : (metric === 'count' ? fmtIntZero(val) : fmtNum(val, 0));

                var tipData = JSON.stringify({
                    label: rowLabel,
                    hour: String(hr).padStart(2, '0') + ':00',
                    count: cell.count,
                    wait: cell.wait_avg_min,
                    los: cell.los_avg_min
                });

                tdHtml += '<td class="qfe-hm-cell qfe-num" style="background:' + pal.bg + ';color:' + pal.fg + ';" data-qfe-hm-tip="' + escapeHtml(tipData) + '">' + escapeHtml(disp) + '</td>';
            }
            return '<tr>' + tdHtml + '</tr>';
        }).join('');

        wrap.innerHTML = '<table class="qfe-hm-table"><thead><tr>' + headCells + '</tr></thead><tbody>' + bodyRows + '</tbody></table>';

        wrap.querySelectorAll('[data-qfe-hm-tip]').forEach(function (td) {
            td.addEventListener('mouseenter', function (evt) {
                try {
                    var info = JSON.parse(td.getAttribute('data-qfe-hm-tip'));
                    showTooltip(evt,
                        '<strong>' + escapeHtml(info.label + ' • ' + info.hour) + '</strong><br>' +
                        'จำนวนเคส: ' + escapeHtml(fmtIntZero(info.count)) + ' ราย<br>' +
                        'รอพบแพทย์ Avg: ' + escapeHtml(fmtMin(info.wait)) + '<br>' +
                        'ER LOS Avg: ' + escapeHtml(fmtMin(info.los))
                    );
                } catch (e) { /* noop */ }
            });
            td.addEventListener('mousemove', positionTooltip);
            td.addEventListener('mouseleave', hideTooltip);
        });
    }

    function cellMetric(cell, metric) {
        if (!cell) return null;
        if (metric === 'wait') return toNum(cell.wait_avg_min);
        if (metric === 'los') return toNum(cell.los_avg_min);
        var c = toNum(cell.count);
        return c === null ? 0 : c;
    }

    /* ================= PDPA-Safe Visits Drill-Down & Modal ================= */

    function renderMissingBar(missingSummary) {
        var bar = byId('qfeMissingBar');
        if (!bar) return;
        if (!missingSummary || typeof missingSummary !== 'object') {
            bar.innerHTML = '';
            return;
        }
        var total = toNum(missingSummary.scope_total) || 0;
        var incomplete = toNum(missingSummary.incomplete_visits) || 0;
        var fields = Array.isArray(missingSummary.fields) ? missingSummary.fields : [];
        var activeField = (byId('qfeMissingField') && byId('qfeMissingField').value) || 'all';
        var missingOnly = !!(byId('qfeMissingOnly') && byId('qfeMissingOnly').checked);

        if (total === 0) {
            bar.innerHTML = '';
            return;
        }

        var parts = [
            '<span class="qfe-missing-summary-title"><i class="fas fa-clipboard-list" style="color:#be123c;"></i> ข้อมูลไม่ครบ ' +
                '<span class="qfe-num">' + escapeHtml(fmtIntZero(incomplete)) + '</span> / ' +
                '<span class="qfe-num">' + escapeHtml(fmtIntZero(total)) + '</span> ราย:</span>'
        ];

        fields.forEach(function (f) {
            var cnt = toNum(f.count) || 0;
            var isActive = activeField === f.key;
            var cls = 'qfe-miss-chip' + (isActive ? ' is-active' : (cnt === 0 ? ' is-zero' : ''));
            parts.push(
                '<button type="button" class="' + cls + '" data-qfe-miss-field="' + escapeHtml(f.key) + '">' +
                escapeHtml(f.label) + ' <strong class="qfe-num">' + escapeHtml(fmtIntZero(cnt)) + '</strong></button>'
            );
        });

        if (missingOnly || activeField !== 'all') {
            parts.push('<button type="button" class="qfe-miss-chip is-clear" data-qfe-miss-field="reset"><i class="fas fa-times"></i> ล้างตัวกรอง</button>');
        }

        bar.innerHTML = parts.join('');
        bar.querySelectorAll('[data-qfe-miss-field]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var key = btn.getAttribute('data-qfe-miss-field');
                var selEl = byId('qfeMissingField');
                var chkEl = byId('qfeMissingOnly');
                if (key === 'reset') {
                    if (selEl) selEl.value = 'all';
                    if (chkEl) chkEl.checked = false;
                } else {
                    if (selEl) selEl.value = (selEl.value === key) ? 'all' : key;
                    if (chkEl && selEl && selEl.value !== 'all') chkEl.checked = true;
                }
                loadVisits(1);
            });
        });
    }

    function renderMissingTagsHtml(missingFields, zeroPlaceholder) {
        var list = Array.isArray(missingFields) ? missingFields : [];
        if (list.length === 0) {
            return '<span class="qfe-miss-ok"><i class="fas fa-check"></i> ครบถ้วน</span>';
        }
        var tags = list.map(function (mf) {
            var label = typeof mf === 'string' ? mf : (mf.label || mf.key || '');
            var title = (mf && mf.key === 'triage' && zeroPlaceholder)
                ? ' title="พบ time_to_triage_second = 0 แต่ไม่มี triage_datetime จริง"'
                : '';
            return '<span class="qfe-miss-tag"' + title + '>' + escapeHtml(label) + '</span>';
        });
        return '<div class="qfe-miss-tags">' + tags.join('') + '</div>';
    }

    function renderVisitsTable(payload) {
        var tbody = byId('qfeVisitsTableBody');
        var pg = payload.pagination || payload;
        var rows = Array.isArray(payload.rows) ? payload.rows : [];

        renderMissingBar(payload.missing_summary);

        state.visits.page = toNum(pg.page) || 1;
        state.visits.perPage = toNum(pg.per_page) || 25;
        state.visits.total = toNum(pg.total) || rows.length;
        state.visits.lastPage = Math.max(1, toNum(pg.total_pages) || toNum(pg.last_page) || Math.ceil(state.visits.total / state.visits.perPage));

        setText('qfeVisitsPageInfo', 'แสดง ' + fmtIntZero(rows.length) + ' จากทั้งหมด ' + fmtIntZero(state.visits.total) + ' รายการ');
        setText('qfeVisitsPageNum', 'หน้า ' + fmtIntZero(state.visits.page) + ' / ' + fmtIntZero(state.visits.lastPage));

        var prevBtn = byId('qfeVisitsPrevBtn');
        var nextBtn = byId('qfeVisitsNextBtn');
        if (prevBtn) prevBtn.disabled = state.visits.page <= 1;
        if (nextBtn) nextBtn.disabled = state.visits.page >= state.visits.lastPage;

        if (!tbody) return;
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="15" class="qfe-empty-row">ไม่พบรายการเคส ER ตามเงื่อนไขที่เลือก</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(function (r) {
            var token = String(r.visit_token || '');
            var canOpen = /^[a-f0-9]{64}$/.test(token);
            var arrStr = r.arrival_time || r.enter_time || '—';
            var leaveStr = r.leave_time || r.finish_time || '—';
            var totalLos = toNum(r.total_los_min !== undefined ? r.total_los_min : r.los_min);
            var losClass = (totalLos !== null && totalLos > 120 && !r.is_observe) ? ' style="color:#dc2626;font-weight:800;"' :
                (totalLos !== null && totalLos > 240 && r.is_observe) ? ' style="color:#dc2626;font-weight:800;"' : '';

            var srcTag = sourceTagHtml(r.time_source || r.doctor_source || (r.used_fallback ? 'ovst_service_time' : 'er_regist'));
            var missHtml = renderMissingTagsHtml(r.missing_fields, r.triage_zero_placeholder);

            return '<tr>' +
                '<td class="qfe-num">' + escapeHtml(r.vstdate_th || r.vstdate || '—') + '</td>' +
                '<td class="is-center qfe-num">' + escapeHtml(r.queue_no !== undefined ? r.queue_no : (r.oqueue || '—')) + '</td>' +
                '<td class="qfe-num"><code>' + escapeHtml(r.visit_ref || '••••') + '</code></td>' +
                '<td class="qfe-num">' + escapeHtml(arrStr + '–' + leaveStr) + '</td>' +
                '<td>' + esiBadgeHtml(r.esi_level, r.esi_short_label || r.esi_label) + '</td>' +
                '<td>' + escapeHtml(r.shift_label || r.shift || '—') + '</td>' +
                '<td>' + escapeHtml(r.disposition_label || r.disposition || '—') + (r.is_observe ? ' <span class="qfe-badge qfe-badge-warn">Observe</span>' : '') + '</td>' +
                '<td class="is-right qfe-num">' + escapeHtml(fmtMin(r.triage_min)) + '</td>' +
                '<td class="is-right qfe-num">' + escapeHtml(fmtMin(r.door_to_doctor_min)) + '</td>' +
                '<td class="is-right qfe-num">' + escapeHtml(fmtMin(r.treatment_min)) + '</td>' +
                '<td class="is-right qfe-num">' + escapeHtml(fmtMin(r.disposition_min)) + '</td>' +
                '<td class="is-right qfe-num"' + losClass + '>' + escapeHtml(fmtMin(totalLos)) + '</td>' +
                '<td>' + missHtml + '</td>' +
                '<td class="is-center">' + srcTag + '</td>' +
                '<td class="is-center">' +
                    (canOpen
                        ? '<button type="button" class="qfe-btn qfe-btn-ghost qfe-btn-sm" data-qfe-open-token="' + escapeHtml(token) + '"><i class="fas fa-stream"></i> ไทม์ไลน์</button>'
                        : '—') +
                '</td>' +
            '</tr>';
        }).join('');

        tbody.querySelectorAll('[data-qfe-open-token]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openTimelineModal(btn.getAttribute('data-qfe-open-token'), btn);
            });
        });
    }

    function renderTimelineModalContent(data) {
        var title = byId('qfeModalTitle');
        var sub = byId('qfeModalSub');
        var body = byId('qfeModalBody');
        if (!body) return;

        if (title) title.textContent = 'ไทม์ไลน์เคส ' + (data.visit_ref || '••••') + (data.queue_no ? ' (คิว ' + data.queue_no + ')' : '');
        if (sub) sub.textContent = 'วันที่ ' + (data.vstdate_th || data.vstdate || '—') + ' • ' + (data.shift_label || '—') + ' • ' + (data.disposition_label || '—');

        var summaryChips = [
            esiBadgeHtml(data.esi_level, data.esi_label),
            data.total_los_min !== null && data.total_los_min !== undefined
                ? severityBadgeHtml(data.pass_120 ? 'ok' : 'critical', 'รวม ' + fmtMin(data.total_los_min))
                : '<span class="qfe-badge qfe-badge-neutral">ขาดเวลาจำหน่าย</span>',
            data.is_observe ? '<span class="qfe-badge qfe-badge-warn">เคส Observe (เป้า ≤ 240 น.)</span>' : ''
        ].join('');

        var steps = Array.isArray(data.steps) ? data.steps : [];
        var stepsHtml = steps.length === 0
            ? '<div class="qfe-ft-empty">ไม่พบรายละเอียดขั้นตอนเวลาของเคสนี้</div>'
            : steps.map(function (st, idx) {
                var sev = st.pass === true ? 'ok' : (st.pass === false ? 'critical' : (st.time ? 'neutral' : 'missing'));
                var numCls = (sev === 'ok' || sev === 'warn' || sev === 'critical') ? ('is-' + sev) : (st.time ? '' : 'is-missing');
                var meta = [];
                if (st.time) meta.push('<span class="qfe-num"><i class="far fa-clock"></i> ' + escapeHtml(st.time) + '</span>');
                if (st.source) meta.push(sourceTagHtml(st.is_fallback ? 'ovst_service_time' : st.source));
                if (toNum(st.target_min) !== null) meta.push('<span class="qfe-num">เป้า ≤ ' + escapeHtml(fmtInt(st.target_min)) + ' น.</span>');
                return '<div class="qfe-tl-step">' +
                    '<span class="qfe-tl-num ' + numCls + '">' + escapeHtml(String(idx + 1)) + '</span>' +
                    '<div>' +
                        '<div class="qfe-tl-step-title">' + escapeHtml(st.label || st.key || '') + '</div>' +
                        '<div class="qfe-tl-step-meta">' + meta.join(' ') + '</div>' +
                    '</div>' +
                    '<div class="qfe-tl-step-time qfe-num">' + (st.duration_min !== null && st.duration_min !== undefined ? escapeHtml(fmtMin(st.duration_min)) : (st.time ? '' : 'ขาดเวลา')) + '</div>' +
                '</div>';
            }).join('');

        var ft = data.fast_track;
        var ftHtml = '';
        if (ft && typeof ft === 'object') {
            var ftItems = Array.isArray(ft) ? ft : [];
            var validFt = ftItems.filter(function (it) { return it && it.duration_min !== null && it.duration_min !== undefined; });
            if (validFt.length > 0) {
                ftHtml = '<div class="qfe-tl-ft-box">' +
                    '<h4 class="qfe-tl-ft-title"><i class="fas fa-bolt" style="color:#d97706;"></i> เวลา Fast Track ที่บันทึกไว้</h4>' +
                    '<div class="qfe-tl-ft-grid">' +
                    validFt.map(function (it) {
                        var badge = it.pass === true ? severityBadgeHtml('ok', 'ผ่าน') : (it.pass === false ? severityBadgeHtml('critical', 'เกิน') : '');
                        var op = (it.key === 'stroke_needle' || it.key === 'stemi_balloon') ? '<' : '≤';
                        return '<div class="qfe-tl-ft-item">' +
                            '<div style="font-weight:700;color:#0f2a5f;">' + escapeHtml(it.label) + '</div>' +
                            '<div class="qfe-num" style="margin-top:3px;display:flex;justify-content:space-between;align-items:center;gap:6px;">' +
                                '<strong>' + escapeHtml(fmtMin(it.duration_min)) + '</strong>' + badge +
                            '</div>' +
                            (toNum(it.target_min) !== null ? '<div style="font-size:11px;color:#64748b;">เป้า ' + op + ' ' + escapeHtml(fmtInt(it.target_min)) + ' น.</div>' : '') +
                        '</div>';
                    }).join('') +
                    '</div></div>';
            }
        }

        var missBoxHtml = '';
        if (Array.isArray(data.missing_fields) && data.missing_fields.length > 0) {
            missBoxHtml = '<div class="qfe-tl-miss-box">' +
                '<h4 class="qfe-tl-miss-title"><i class="fas fa-exclamation-triangle"></i> ช่องข้อมูลที่ยังขาดใน HOSxP (er_regist) — โปรดเติมให้ครบ</h4>' +
                renderMissingTagsHtml(data.missing_fields, data.triage_zero_placeholder) +
                (data.triage_zero_placeholder ? '<div style="margin-top:6px;font-size:11.5px;color:#9f1239;">หมายเหตุ: พบค่า <code>time_to_triage_second = 0</code> โดยไม่มี <code>triage_datetime</code> จริง ระบบจึงไม่นับว่าผ่านเกณฑ์ ≤ 4 น.</div>' : '') +
            '</div>';
        }

        body.innerHTML = '<div class="qfe-tl-summary">' + summaryChips + '</div>' +
            missBoxHtml +
            '<div class="qfe-tl-list">' + stepsHtml + '</div>' + ftHtml;
    }

    /* ================= Policy Sources Footer ================= */

    function renderSources(sources) {
        var grid = byId('qfeSourcesGrid');
        if (!grid) return;
        if (!Array.isArray(sources) || sources.length === 0) {
            grid.innerHTML = '<div class="qfe-source-card"><div class="qfe-source-desc">อ้างอิงนโยบายของขวัญปีใหม่ 2570 “ER อุ่นใจ ปีใหม่ 2570” กระทรวงสาธารณสุข และคู่มือ MOPH ED Triage กรมการแพทย์</div></div>';
            return;
        }
        grid.innerHTML = sources.map(function (s) {
            var safeUrl = safeExternalUrl(s.url);
            var titleHtml = safeUrl
                ? '<a class="qfe-source-title" href="' + escapeHtml(safeUrl) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(s.title || s.name || s.url) + ' <i class="fas fa-external-link-alt" style="font-size:10px;"></i></a>'
                : '<span class="qfe-source-title">' + escapeHtml(s.title || s.name || 'แหล่งอ้างอิง') + '</span>';
            var subText = s.note || s.description || '';
            return '<div class="qfe-source-card">' +
                titleHtml +
                (s.publisher ? '<div style="font-size:11.5px;font-weight:700;color:#0f766e;">' + escapeHtml(s.publisher) + '</div>' : '') +
                (subText ? '<div class="qfe-source-desc">' + escapeHtml(subText) + '</div>' : '') +
            '</div>';
        }).join('');
    }

    /* ================= Event Binding ================= */

    function bindEvents() {
        // Tab switcher
        document.querySelectorAll('[data-qf-tab]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                activateTab(btn.getAttribute('data-qf-tab'), { syncUrl: true });
            });
        });

        // Date presets
        document.querySelectorAll('[data-qfe-preset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                applyDatePreset(btn.getAttribute('data-qfe-preset'));
                loadAll(false);
            });
        });

        // Date inputs & dropdowns
        ['qfeStartDate', 'qfeEndDate'].forEach(function (id) {
            var el = byId(id);
            if (el) {
                el.addEventListener('change', function () {
                    clearPresetHighlight();
                    loadAll(false);
                });
            }
        });

        ['qfeEsiScope', 'qfeShift', 'qfeDisposition', 'qfeUseFallback'].forEach(function (id) {
            var el = byId(id);
            if (el) {
                el.addEventListener('change', function () {
                    loadAll(false);
                });
            }
        });

        // Refresh button
        var refreshBtn = byId('qfeBtnRefresh');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () {
                loadAll(true);
            });
        }

        // Export Excel button
        var exportBtn = byId('qfeBtnExport');
        if (exportBtn) {
            exportBtn.addEventListener('click', function () {
                var qs = buildQueryString(collectFilters());
                window.location.href = URLS.export + (qs ? '?' + qs : '');
            });
        }

        // Hero quick button -> Over 120m visits
        var jumpBtn = byId('qfeBtnJumpOver120');
        if (jumpBtn) {
            jumpBtn.addEventListener('click', function () {
                var overChk = byId('qfeOnlyOver120');
                if (overChk) overChk.checked = true;
                var sec = byId('qfeVisitsSection');
                if (sec && typeof sec.scrollIntoView === 'function') {
                    sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                loadVisits(1);
            });
        }

        // Mind-map metric toggle
        document.querySelectorAll('[data-qfe-mm-metric]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.mmMetric = btn.getAttribute('data-qfe-mm-metric') || 'mean';
                document.querySelectorAll('[data-qfe-mm-metric]').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                if (state.report) renderMindMap(state.report.mindmap || {});
            });
        });

        // Heatmap metric toggle
        document.querySelectorAll('[data-qfe-hm-metric]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.hmMetric = btn.getAttribute('data-qfe-hm-metric') || 'count';
                document.querySelectorAll('[data-qfe-hm-metric]').forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                });
                if (state.report) renderHeatmapTable(state.report.hourly_heatmap || {});
            });
        });

        // Visits drill-down filters
        var searchEl = byId('qfeVisitsSearch');
        if (searchEl) {
            searchEl.addEventListener('input', function () {
                if (state.searchTimer) clearTimeout(state.searchTimer);
                state.searchTimer = setTimeout(function () {
                    loadVisits(1);
                }, 320);
            });
        }
        ['qfeOnlyOver120', 'qfeMissingOnly', 'qfeMissingField', 'qfeVisitsSort'].forEach(function (id) {
            var el = byId(id);
            if (el) el.addEventListener('change', function () { loadVisits(1); });
        });
        var minWaitEl = byId('qfeMinWait');
        if (minWaitEl) {
            minWaitEl.addEventListener('change', function () { loadVisits(1); });
        }

        // Pagination
        var prevBtn = byId('qfeVisitsPrevBtn');
        var nextBtn = byId('qfeVisitsNextBtn');
        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                if (state.visits.page > 1) loadVisits(state.visits.page - 1);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                if (state.visits.page < state.visits.lastPage) loadVisits(state.visits.page + 1);
            });
        }

        // Timeline modal close handlers
        var closeBtn = byId('qfeModalCloseBtn');
        var backdrop = byId('qfeTimelineModal');
        if (closeBtn) closeBtn.addEventListener('click', closeTimelineModal);
        if (backdrop) {
            backdrop.addEventListener('click', function (evt) {
                if (evt.target === backdrop) closeTimelineModal();
            });
        }
        document.addEventListener('keydown', function (evt) {
            if (evt.key === 'Escape' && backdrop && backdrop.classList.contains('is-open')) {
                closeTimelineModal();
            }
        });
    }

    function init() {
        bindEvents();

        // Check URL query ?tab=er on initial load
        var initialTab = ROOT_CONFIG.activeTab === 'er' ? 'er' : 'opd';
        try {
            var sp = new URLSearchParams(window.location.search);
            if (sp.get('tab') === 'er') initialTab = 'er';
        } catch (e) { /* noop */ }

        if (initialTab === 'er') {
            activateTab('er', { syncUrl: false });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
