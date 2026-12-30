(function () {
    'use strict';

    var STORAGE_KEY = 'mwg_appt_win_tok';
    var root = document.getElementById('apptAppRoot');
    if (!root) {
        return;
    }

    var config = {
        dataUrl: root.getAttribute('data-data-url') || '/appointments/data',
        dayUrl: root.getAttribute('data-day-url') || '/appointments/day',
        lockUrl: root.getAttribute('data-lock-url') || '/appointments/lock',
        loginUrl: root.getAttribute('data-login-url') || '/appointments/login',
        dashboardUrl: root.getAttribute('data-dashboard-url') || '/dashboard',
        defaultMonth: root.getAttribute('data-default-month') || '',
        todayIso: root.getAttribute('data-today-iso') || '',
        csrf: root.getAttribute('data-csrf') || ''
    };

    var remainingIdle = parseInt(root.getAttribute('data-idle-sec') || '300', 10);
    var remainingAbs = parseInt(root.getAttribute('data-abs-sec') || '900', 10);
    if (!isFinite(remainingIdle) || remainingIdle < 1) {
        remainingIdle = 300;
    }
    if (!isFinite(remainingAbs) || remainingAbs < 1) {
        remainingAbs = 900;
    }

    var windowToken = '';
    var lockedOut = false;
    var currentMonth = config.defaultMonth;
    var selectedDate = '';
    var monthRequestSeq = 0;
    var dayRequestSeq = 0;

    var elMonthLabel = document.getElementById('apptMonthLabel');
    var elCalendarGrid = document.getElementById('apptCalendarGrid');
    var elCalendarLoading = document.getElementById('apptCalendarLoading');
    var elQuotaNote = document.getElementById('apptQuotaNote');
    var elErrorBanner = document.getElementById('apptErrorBanner');
    var elCountdownBadge = document.getElementById('apptCountdownBadge');
    var elLockBtn = document.getElementById('apptLockBtn');
    var elBackBtn = document.getElementById('apptBackDashboardBtn');

    var elPrevMonthBtn = document.getElementById('apptPrevMonthBtn');
    var elNextMonthBtn = document.getElementById('apptNextMonthBtn');
    var elTodayBtn = document.getElementById('apptTodayBtn');
    var elRefreshBtn = document.getElementById('apptRefreshBtn');
    var elClinicFilter = document.getElementById('apptClinicFilter');
    var elDepFilter = document.getElementById('apptDepFilter');

    var elKpiBooked = document.getElementById('kpiTotalBooked');
    var elKpiQuota = document.getElementById('kpiTotalQuota');
    var elKpiAvail = document.getElementById('kpiAvailableSlots');
    var elKpiFullNear = document.getElementById('kpiFullNearDays');

    var elDayTitle = document.getElementById('apptDayTitle');
    var elDaySubtitle = document.getElementById('apptDaySubtitle');
    var elDayHolidayTag = document.getElementById('apptDayHolidayTag');
    var elDayBooked = document.getElementById('apptDayBooked');
    var elDayQuota = document.getElementById('apptDayQuota');
    var elDayAvail = document.getElementById('apptDayAvail');
    var elDayLoading = document.getElementById('apptDayLoading');
    var elDayTbody = document.getElementById('apptDayTbody');

    function initWindowToken() {
        var meta = document.querySelector('meta[name="appt-window-token"]');
        var metaToken = meta ? String(meta.getAttribute('content') || '').trim() : '';
        if (meta && meta.parentNode) {
            meta.parentNode.removeChild(meta);
        }

        try {
            if (metaToken !== '') {
                window.sessionStorage.setItem(STORAGE_KEY, metaToken);
                windowToken = metaToken;
            } else {
                windowToken = String(window.sessionStorage.getItem(STORAGE_KEY) || '').trim();
            }
        } catch (e) {
            windowToken = metaToken;
        }

        if (windowToken === '') {
            wipeSensitiveDom();
            window.location.replace(config.loginUrl);
            return false;
        }
        return true;
    }

    function clearStoredToken() {
        try {
            window.sessionStorage.removeItem(STORAGE_KEY);
        } catch (e) {}
        windowToken = '';
    }

    function wipeSensitiveDom() {
        if (elCalendarGrid) {
            elCalendarGrid.replaceChildren();
        }
        if (elDayTbody) {
            elDayTbody.replaceChildren();
        }
        if (elKpiBooked) { elKpiBooked.textContent = '-'; }
        if (elKpiQuota) { elKpiQuota.textContent = '-'; }
        if (elKpiAvail) { elKpiAvail.textContent = '-'; }
        if (elKpiFullNear) { elKpiFullNear.textContent = '-'; }
        if (elDayBooked) { elDayBooked.textContent = '-'; }
        if (elDayQuota) { elDayQuota.textContent = '-'; }
        if (elDayAvail) { elDayAvail.textContent = '-'; }
    }

    function sendLockBeacon() {
        var tokenToSend = windowToken;
        var fd = new FormData();
        if (config.csrf !== '') {
            fd.append('_token', config.csrf);
        }
        if (tokenToSend !== '') {
            fd.append('window_token', tokenToSend);
        }

        var sent = false;
        if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
            try {
                sent = navigator.sendBeacon(config.lockUrl, fd);
            } catch (e) {
                sent = false;
            }
        }
        if (!sent && typeof window.fetch === 'function') {
            try {
                window.fetch(config.lockUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    keepalive: true,
                    body: fd
                });
            } catch (e2) {}
        }
    }

    function lockAndRedirect(targetUrl, shouldBeacon) {
        if (lockedOut) {
            return;
        }
        lockedOut = true;
        if (shouldBeacon) {
            sendLockBeacon();
        }
        clearStoredToken();
        wipeSensitiveDom();
        window.location.replace(targetUrl || config.loginUrl);
    }

    function formatNumber(val) {
        var num = Number(val);
        if (!isFinite(num)) {
            return '-';
        }
        return num.toLocaleString('th-TH');
    }

    function formatClock(totalSeconds) {
        var s = Math.max(0, Math.floor(totalSeconds));
        var mm = Math.floor(s / 60);
        var ss = s % 60;
        return (mm < 10 ? '0' : '') + String(mm) + ':' + (ss < 10 ? '0' : '') + String(ss);
    }

    function updateCountdownDisplay() {
        if (!elCountdownBadge) {
            return;
        }
        var effective = Math.min(remainingIdle, remainingAbs);
        elCountdownBadge.textContent = 'ล็อกอัตโนมัติใน ' + formatClock(effective);
        elCountdownBadge.setAttribute(
            'title',
            'หมดเวลาเมื่อไม่ใช้งาน: ' + formatClock(remainingIdle) + ' | อายุเซสชันสูงสุด: ' + formatClock(remainingAbs)
        );

        elCountdownBadge.className = 'appt-countdown';
        if (effective <= 20) {
            elCountdownBadge.className = 'appt-countdown is-danger';
        } else if (effective <= 60) {
            elCountdownBadge.className = 'appt-countdown is-warn';
        }
    }

    function syncRemainingFromResponse(res, payload) {
        if (res && res.headers) {
            var hIdle = parseInt(res.headers.get('X-Appt-Remaining-Idle') || '', 10);
            var hAbs = parseInt(res.headers.get('X-Appt-Remaining-Absolute') || '', 10);
            if (isFinite(hIdle) && hIdle >= 0) {
                remainingIdle = hIdle;
            }
            if (isFinite(hAbs) && hAbs >= 0) {
                remainingAbs = hAbs;
            }
        }
        if (payload && typeof payload === 'object') {
            if (typeof payload.remaining_idle_sec === 'number' && isFinite(payload.remaining_idle_sec)) {
                remainingIdle = Math.max(0, Math.floor(payload.remaining_idle_sec));
            }
            if (typeof payload.remaining_absolute_sec === 'number' && isFinite(payload.remaining_absolute_sec)) {
                remainingAbs = Math.max(0, Math.floor(payload.remaining_absolute_sec));
            }
        }
        updateCountdownDisplay();
    }

    function showError(msg) {
        if (!elErrorBanner) {
            return;
        }
        if (!msg) {
            elErrorBanner.textContent = '';
            elErrorBanner.className = 'appt-error-banner is-hidden';
            return;
        }
        elErrorBanner.textContent = msg;
        elErrorBanner.className = 'appt-error-banner';
    }

    function apptFetchJson(url) {
        return window.fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Appt-Window-Token': windowToken
            }
        }).then(function (res) {
            if (res.status === 401) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    var target = (data && data.login_url) ? data.login_url : config.loginUrl;
                    lockAndRedirect(target, false);
                    return null;
                });
            }
            return res.json().then(function (data) {
                syncRemainingFromResponse(res, data);
                if (data && data.auth_required) {
                    lockAndRedirect(data.login_url || config.loginUrl, false);
                    return null;
                }
                if (!res.ok || !data || data.ok === false) {
                    throw new Error((data && data.message) ? data.message : 'ไม่สามารถโหลดข้อมูลได้');
                }
                return data;
            });
        });
    }

    function buildQuery(baseUrl, params) {
        var parts = [];
        var keys = Object.keys(params);
        for (var i = 0; i < keys.length; i += 1) {
            var k = keys[i];
            var v = params[k];
            if (v !== undefined && v !== null && String(v) !== '') {
                parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(String(v)));
            }
        }
        if (parts.length === 0) {
            return baseUrl;
        }
        return baseUrl + (baseUrl.indexOf('?') >= 0 ? '&' : '?') + parts.join('&');
    }

    function shiftMonth(yearMonth, delta) {
        var match = /^(\d{4})-(\d{2})$/.exec(String(yearMonth || ''));
        var y;
        var m;
        if (match) {
            y = parseInt(match[1], 10);
            m = parseInt(match[2], 10) - 1;
        } else {
            var now = new Date();
            y = now.getFullYear();
            m = now.getMonth();
        }
        var dt = new Date(y, m + delta, 1);
        var ny = dt.getFullYear();
        var nm = dt.getMonth() + 1;
        return String(ny) + '-' + (nm < 10 ? '0' : '') + String(nm);
    }

    function statusThaiLabel(status) {
        switch (status) {
            case 'available': return 'ว่าง';
            case 'near_full': return 'ใกล้เต็ม';
            case 'full': return 'เต็ม';
            case 'no_quota': return 'มีนัด (ไม่ระบุโควตา)';
            case 'holiday': return 'วันหยุด';
            default: return 'ไม่มีนัด';
        }
    }

    function renderSummary(payload) {
        var sum = (payload && payload.summary) ? payload.summary : {};
        if (elKpiBooked) {
            elKpiBooked.textContent = formatNumber(sum.total_booked || 0);
        }
        if (elKpiQuota) {
            elKpiQuota.textContent = (sum.total_quota === null || sum.total_quota === undefined)
                ? 'ไม่ระบุใน HOSxP'
                : formatNumber(sum.total_quota);
        }
        if (elKpiAvail) {
            elKpiAvail.textContent = (sum.available_slots === null || sum.available_slots === undefined)
                ? '-'
                : formatNumber(sum.available_slots);
        }
        if (elKpiFullNear) {
            var fullDays = Number(sum.days_full || 0);
            var nearDays = Number(sum.days_near_full || 0);
            elKpiFullNear.textContent = formatNumber(fullDays) + ' / ' + formatNumber(nearDays) + ' วัน';
        }

        if (elQuotaNote) {
            var note = (payload && payload.quota_source_note) ? String(payload.quota_source_note).trim() : '';
            if (note !== '') {
                elQuotaNote.textContent = note;
                elQuotaNote.className = 'appt-notice-banner';
            } else {
                elQuotaNote.textContent = '';
                elQuotaNote.className = 'appt-notice-banner is-hidden';
            }
        }
    }

    function highlightSelectedCell(dateIso) {
        if (!elCalendarGrid) {
            return;
        }
        var buttons = elCalendarGrid.querySelectorAll('.appt-day-cell');
        for (var i = 0; i < buttons.length; i += 1) {
            var btn = buttons[i];
            if (btn.getAttribute('data-date') === dateIso) {
                btn.classList.add('is-selected');
                btn.setAttribute('aria-pressed', 'true');
            } else {
                btn.classList.remove('is-selected');
                btn.setAttribute('aria-pressed', 'false');
            }
        }
    }

    function renderCalendar(payload) {
        if (elMonthLabel) {
            elMonthLabel.textContent = payload.month_label_th || payload.month || currentMonth;
        }
        renderSummary(payload);

        if (!elCalendarGrid) {
            return;
        }

        var fragment = document.createDocumentFragment();
        var days = Array.isArray(payload.days) ? payload.days : [];
        var monthMatch = /^(\d{4})-(\d{2})$/.exec(String(payload.month || currentMonth));
        var leadingBlanks = 0;
        if (monthMatch) {
            leadingBlanks = new Date(parseInt(monthMatch[1], 10), parseInt(monthMatch[2], 10) - 1, 1).getDay();
        }

        for (var b = 0; b < leadingBlanks; b += 1) {
            var blank = document.createElement('div');
            blank.className = 'appt-day-blank';
            blank.setAttribute('aria-hidden', 'true');
            fragment.appendChild(blank);
        }

        var defaultPick = '';
        var firstBookedPick = '';

        for (var i = 0; i < days.length; i += 1) {
            var d = days[i];
            var dateIso = String(d.date || '');
            var status = String(d.status || 'empty');
            var booked = Number(d.booked_count || 0);
            var hasQuota = d.quota_limit !== null && d.quota_limit !== undefined;
            var quota = hasQuota ? Number(d.quota_limit) : null;
            var avail = (d.available_slots !== null && d.available_slots !== undefined) ? Number(d.available_slots) : null;

            if (dateIso === config.todayIso) {
                defaultPick = dateIso;
            }
            if (firstBookedPick === '' && booked > 0) {
                firstBookedPick = dateIso;
            }

            var cell = document.createElement('button');
            cell.type = 'button';
            cell.className = 'appt-day-cell is-' + status + (dateIso === config.todayIso ? ' is-today' : '');
            cell.setAttribute('data-date', dateIso);
            cell.setAttribute('aria-pressed', 'false');

            var top = document.createElement('div');
            top.className = 'day-cell-top';

            var dayNum = document.createElement('span');
            dayNum.className = 'day-num';
            dayNum.textContent = String(d.day !== undefined ? d.day : '');
            top.appendChild(dayNum);

            if (dateIso === config.todayIso) {
                var todayTag = document.createElement('span');
                todayTag.className = 'day-today-tag';
                todayTag.textContent = 'วันนี้';
                top.appendChild(todayTag);
            }
            cell.appendChild(top);

            var countEl = document.createElement('div');
            countEl.className = 'day-count';
            if (hasQuota) {
                countEl.textContent = formatNumber(booked) + ' / ' + formatNumber(quota);
            } else if (booked > 0) {
                countEl.textContent = formatNumber(booked) + ' นัด';
            } else {
                countEl.textContent = d.is_holiday ? 'วันหยุด' : '0 นัด';
            }
            cell.appendChild(countEl);

            if (d.is_holiday) {
                var holEl = document.createElement('div');
                holEl.className = 'day-holiday-tag';
                holEl.textContent = d.holiday_name ? String(d.holiday_name) : (d.is_weekend ? 'เสาร์-อาทิตย์' : 'วันหยุด');
                cell.appendChild(holEl);
            } else {
                var metaEl = document.createElement('div');
                metaEl.className = 'day-meta';
                if (hasQuota && avail !== null) {
                    metaEl.textContent = avail > 0 ? ('ว่าง ' + formatNumber(avail)) : 'เต็มแล้ว';
                } else if (booked > 0) {
                    metaEl.textContent = 'ไม่ระบุโควตา';
                } else {
                    metaEl.textContent = 'ยังไม่มีนัด';
                }
                cell.appendChild(metaEl);
            }

            (function (pickedDate) {
                cell.addEventListener('click', function () {
                    selectDay(pickedDate);
                });
            }(dateIso));

            fragment.appendChild(cell);
        }

        elCalendarGrid.replaceChildren(fragment);

        var nextSelection = '';
        if (selectedDate !== '' && selectedDate.indexOf(String(payload.month || currentMonth) + '-') === 0) {
            nextSelection = selectedDate;
        } else if (defaultPick !== '') {
            nextSelection = defaultPick;
        } else if (firstBookedPick !== '') {
            nextSelection = firstBookedPick;
        } else if (days.length > 0 && days[0].date) {
            nextSelection = String(days[0].date);
        }

        if (nextSelection !== '') {
            selectDay(nextSelection);
        }
    }

    function renderDayBreakdown(payload) {
        if (elDayTitle) {
            elDayTitle.textContent = payload.date_th || payload.date || '-';
        }
        if (elDaySubtitle) {
            elDaySubtitle.textContent = payload.quota_available_in_hosxp
                ? 'แสดงยอดนัดเทียบโควตาจาก HOSxP (Zero-PII)'
                : 'แสดงยอดนัดรายคลินิก/แผนกจาก HOSxP (ไม่พบโควตาในฐานข้อมูล)';
        }

        if (elDayHolidayTag) {
            if (payload.is_holiday) {
                elDayHolidayTag.textContent = payload.holiday_name ? String(payload.holiday_name) : 'วันหยุด';
                elDayHolidayTag.className = 'appt-holiday-pill';
            } else {
                elDayHolidayTag.textContent = '';
                elDayHolidayTag.className = 'appt-holiday-pill is-hidden';
            }
        }

        var sum = payload.summary || {};
        if (elDayBooked) {
            elDayBooked.textContent = formatNumber(sum.total_booked || 0);
        }
        if (elDayQuota) {
            elDayQuota.textContent = (sum.total_quota === null || sum.total_quota === undefined)
                ? '-'
                : formatNumber(sum.total_quota);
        }
        if (elDayAvail) {
            elDayAvail.textContent = (sum.available_slots === null || sum.available_slots === undefined)
                ? '-'
                : formatNumber(sum.available_slots);
        }

        if (!elDayTbody) {
            return;
        }

        var items = Array.isArray(payload.items) ? payload.items : [];
        if (items.length === 0) {
            var emptyTr = document.createElement('tr');
            var emptyTd = document.createElement('td');
            emptyTd.setAttribute('colspan', '5');
            emptyTd.className = 'appt-empty-cell';
            emptyTd.textContent = 'ไม่พบรายการนัดหมายในวันที่เลือกตามเงื่อนไขตัวกรอง';
            emptyTr.appendChild(emptyTd);
            elDayTbody.replaceChildren(emptyTr);
            return;
        }

        var frag = document.createDocumentFragment();
        for (var i = 0; i < items.length; i += 1) {
            var item = items[i];
            var tr = document.createElement('tr');

            var tdName = document.createElement('td');
            var primary = document.createElement('div');
            primary.className = 'clinic-primary';
            primary.textContent = (item.clinic_name && item.clinic_name !== '-')
                ? String(item.clinic_name)
                : (item.dep_name ? String(item.dep_name) : 'ไม่ระบุคลินิก');
            tdName.appendChild(primary);

            var subTextParts = [];
            if (item.clinic_code && item.clinic_code !== '-') {
                subTextParts.push('คลินิก ' + String(item.clinic_code));
            }
            if (item.dep_name && item.dep_name !== '-' && item.dep_name !== primary.textContent) {
                subTextParts.push(String(item.dep_name));
            } else if (item.depcode && item.depcode !== '-') {
                subTextParts.push('แผนก ' + String(item.depcode));
            }
            if (subTextParts.length > 0) {
                var sub = document.createElement('div');
                sub.className = 'clinic-sub';
                sub.textContent = subTextParts.join(' • ');
                tdName.appendChild(sub);
            }
            tr.appendChild(tdName);

            var tdBooked = document.createElement('td');
            tdBooked.className = 'num';
            var bookedStrong = document.createElement('strong');
            bookedStrong.textContent = formatNumber(item.booked_count || 0);
            tdBooked.appendChild(bookedStrong);

            var morningCnt = Number(item.morning_count || 0);
            var afternoonCnt = Number(item.afternoon_count || 0);
            if ((morningCnt + afternoonCnt) > 0) {
                var splitEl = document.createElement('span');
                splitEl.className = 'split-sub';
                splitEl.textContent = 'เช้า ' + formatNumber(morningCnt) + ' / บ่าย ' + formatNumber(afternoonCnt);
                tdBooked.appendChild(splitEl);
            }
            tr.appendChild(tdBooked);

            var tdQuota = document.createElement('td');
            tdQuota.className = 'num';
            tdQuota.textContent = (item.quota_limit === null || item.quota_limit === undefined)
                ? 'ไม่ระบุ'
                : formatNumber(item.quota_limit);
            tr.appendChild(tdQuota);

            var tdAvail = document.createElement('td');
            tdAvail.className = 'num';
            tdAvail.textContent = (item.available_slots === null || item.available_slots === undefined)
                ? '-'
                : formatNumber(item.available_slots);
            tr.appendChild(tdAvail);

            var tdStatus = document.createElement('td');
            var badge = document.createElement('span');
            var st = String(item.status || 'empty');
            badge.className = 'status-badge st-' + st;
            badge.textContent = statusThaiLabel(st);
            tdStatus.appendChild(badge);
            tr.appendChild(tdStatus);

            frag.appendChild(tr);
        }

        elDayTbody.replaceChildren(frag);
    }

    function currentFilters() {
        return {
            clinic: elClinicFilter ? elClinicFilter.value : '',
            depcode: elDepFilter ? elDepFilter.value : ''
        };
    }

    function loadMonth(yearMonth) {
        if (lockedOut) {
            return;
        }
        currentMonth = yearMonth;
        monthRequestSeq += 1;
        var reqId = monthRequestSeq;
        showError('');
        if (elCalendarLoading) {
            elCalendarLoading.className = 'appt-loading-tag';
        }

        var filters = currentFilters();
        var url = buildQuery(config.dataUrl, {
            month: currentMonth,
            clinic: filters.clinic,
            depcode: filters.depcode
        });

        apptFetchJson(url).then(function (data) {
            if (!data || reqId !== monthRequestSeq || lockedOut) {
                return;
            }
            renderCalendar(data);
        }).catch(function (err) {
            if (reqId !== monthRequestSeq || lockedOut) {
                return;
            }
            showError(err && err.message ? err.message : 'ไม่สามารถโหลดข้อมูลปฏิทินได้');
        }).finally(function () {
            if (reqId === monthRequestSeq && elCalendarLoading) {
                elCalendarLoading.className = 'appt-loading-tag is-hidden';
            }
        });
    }

    function selectDay(dateIso) {
        if (lockedOut || !dateIso) {
            return;
        }
        selectedDate = dateIso;
        highlightSelectedCell(dateIso);

        dayRequestSeq += 1;
        var reqId = dayRequestSeq;
        if (elDayLoading) {
            elDayLoading.className = 'appt-day-loading';
        }

        var filters = currentFilters();
        var url = buildQuery(config.dayUrl, {
            date: dateIso,
            clinic: filters.clinic,
            depcode: filters.depcode
        });

        apptFetchJson(url).then(function (data) {
            if (!data || reqId !== dayRequestSeq || lockedOut) {
                return;
            }
            renderDayBreakdown(data);
        }).catch(function (err) {
            if (reqId !== dayRequestSeq || lockedOut) {
                return;
            }
            showError(err && err.message ? err.message : 'ไม่สามารถโหลดข้อมูลรายวันได้');
        }).finally(function () {
            if (reqId === dayRequestSeq && elDayLoading) {
                elDayLoading.className = 'appt-day-loading is-hidden';
            }
        });
    }

    if (!initWindowToken()) {
        return;
    }

    updateCountdownDisplay();
    window.setInterval(function () {
        if (lockedOut) {
            return;
        }
        remainingIdle -= 1;
        remainingAbs -= 1;
        updateCountdownDisplay();
        if (remainingIdle <= 0 || remainingAbs <= 0) {
            lockAndRedirect(config.loginUrl, true);
        }
    }, 1000);

    if (elLockBtn) {
        elLockBtn.addEventListener('click', function () {
            lockAndRedirect(config.loginUrl, true);
        });
    }

    if (elBackBtn) {
        elBackBtn.addEventListener('click', function (ev) {
            ev.preventDefault();
            lockAndRedirect(config.dashboardUrl, true);
        });
    }

    window.addEventListener('pagehide', function () {
        if (!lockedOut) {
            lockedOut = true;
            sendLockBeacon();
            clearStoredToken();
            wipeSensitiveDom();
        }
    });

    window.addEventListener('pageshow', function (ev) {
        if (ev && ev.persisted) {
            lockAndRedirect(config.loginUrl, false);
        }
    });

    if (elPrevMonthBtn) {
        elPrevMonthBtn.addEventListener('click', function () {
            loadMonth(shiftMonth(currentMonth, -1));
        });
    }

    if (elNextMonthBtn) {
        elNextMonthBtn.addEventListener('click', function () {
            loadMonth(shiftMonth(currentMonth, 1));
        });
    }

    if (elTodayBtn) {
        elTodayBtn.addEventListener('click', function () {
            selectedDate = config.todayIso;
            var todayMonth = config.todayIso.length >= 7 ? config.todayIso.slice(0, 7) : config.defaultMonth;
            loadMonth(todayMonth);
        });
    }

    if (elRefreshBtn) {
        elRefreshBtn.addEventListener('click', function () {
            loadMonth(currentMonth);
        });
    }

    if (elClinicFilter) {
        elClinicFilter.addEventListener('change', function () {
            loadMonth(currentMonth);
        });
    }

    if (elDepFilter) {
        elDepFilter.addEventListener('change', function () {
            loadMonth(currentMonth);
        });
    }

    loadMonth(currentMonth);
}());
