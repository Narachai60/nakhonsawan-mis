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
    var elDayCards = document.getElementById('apptDayCards');
    var elClinicPills = document.getElementById('apptClinicPills');
    var slotFilterButtons = document.querySelectorAll('[data-slot-filter]');
    var activeSlotFilter = 'all';
    var lastDayPayload = null;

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
        lastDayPayload = null;
        if (elCalendarGrid) {
            elCalendarGrid.replaceChildren();
        }
        if (elDayCards) {
            elDayCards.replaceChildren();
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

                var fullClinicsCnt = Number(d.full_clinics_count || 0);
                if (fullClinicsCnt > 0 && currentFilters().clinic === '' && status !== 'full') {
                    var fullTag = document.createElement('span');
                    fullTag.className = 'day-full-clinics-tag';
                    fullTag.textContent = 'เต็ม ' + formatNumber(fullClinicsCnt) + ' คลินิก';
                    cell.appendChild(fullTag);
                }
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

    function syncClinicPills(selectedCode) {
        if (!elClinicPills) {
            return;
        }
        var pills = elClinicPills.querySelectorAll('.clinic-pill');
        for (var i = 0; i < pills.length; i += 1) {
            var pill = pills[i];
            var code = String(pill.getAttribute('data-clinic-code') || '');
            if (code === selectedCode) {
                pill.classList.add('is-active');
            } else {
                pill.classList.remove('is-active');
            }
        }
    }

    function applyClinicSelection(clinicCode) {
        var code = String(clinicCode || '');
        if (elClinicFilter) {
            var found = false;
            for (var i = 0; i < elClinicFilter.options.length; i += 1) {
                if (elClinicFilter.options[i].value === code) {
                    found = true;
                    break;
                }
            }
            if (found || code === '') {
                elClinicFilter.value = code;
            }
        }
        syncClinicPills(code);
        loadMonth(currentMonth);
    }

    function createSlotChip(slot) {
        var chip = document.createElement('div');
        var st = String(slot.status || 'available');
        chip.className = 'slot-chip st-' + st;

        var timeEl = document.createElement('div');
        timeEl.className = 'slot-chip-time';
        timeEl.textContent = String(slot.time_label || '-');
        chip.appendChild(timeEl);

        if (slot.slot_type_name && String(slot.slot_type_name).trim() !== '') {
            var typeEl = document.createElement('div');
            typeEl.className = 'slot-chip-type';
            typeEl.textContent = String(slot.slot_type_name);
            typeEl.title = String(slot.slot_type_name);
            chip.appendChild(typeEl);
        }

        var countsRow = document.createElement('div');
        countsRow.className = 'slot-chip-counts';

        var availEl = document.createElement('span');
        availEl.className = 'slot-chip-avail';
        var availCnt = Number(slot.available_count || 0);
        var totalCnt = Number(slot.slot_total || 0);
        var bookedCnt = Number(slot.booked_count || 0);
        if (availCnt <= 0) {
            availEl.textContent = 'เต็ม (' + formatNumber(bookedCnt) + '/' + formatNumber(totalCnt) + ')';
        } else {
            availEl.textContent = 'ว่าง ' + formatNumber(availCnt) + '/' + formatNumber(totalCnt);
        }
        countsRow.appendChild(availEl);

        var bookedEl = document.createElement('span');
        bookedEl.className = 'slot-chip-booked';
        bookedEl.textContent = 'จอง ' + formatNumber(bookedCnt);
        countsRow.appendChild(bookedEl);

        chip.appendChild(countsRow);
        return chip;
    }

    function renderDayBreakdown(payload) {
        lastDayPayload = payload;

        if (elDayTitle) {
            elDayTitle.textContent = payload.date_th || payload.date || '-';
        }
        if (elDaySubtitle) {
            elDaySubtitle.textContent = payload.quota_available_in_hosxp
                ? 'แสดงความจุและช่วงเวลา (Slot) รายคลินิกจาก HOSxP (Zero-PII)'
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

        if (!elDayCards) {
            return;
        }

        var items = Array.isArray(payload.items) ? payload.items : [];
        if (items.length === 0) {
            var emptyBox = document.createElement('div');
            emptyBox.className = 'appt-empty-cell';
            emptyBox.textContent = 'ไม่พบรายการนัดหมายในวันที่เลือกตามเงื่อนไขตัวกรอง';
            elDayCards.replaceChildren(emptyBox);
            return;
        }

        var selectedClinicFilter = currentFilters().clinic;
        var frag = document.createDocumentFragment();

        for (var i = 0; i < items.length; i += 1) {
            var item = items[i];
            var st = String(item.status || 'empty');
            var card = document.createElement('article');
            card.className = 'clinic-card st-' + st;

            var head = document.createElement('div');
            head.className = 'clinic-card-head';

            var titleWrap = document.createElement('div');
            var titleEl = document.createElement('div');
            titleEl.className = 'clinic-card-title';
            titleEl.textContent = (item.clinic_name && item.clinic_name !== '-')
                ? String(item.clinic_name)
                : (item.dep_name ? String(item.dep_name) : 'ไม่ระบุคลินิก');
            titleWrap.appendChild(titleEl);

            var subParts = [];
            if (item.clinic_code && item.clinic_code !== '-') {
                subParts.push('คลินิก ' + String(item.clinic_code));
            }
            if (item.dep_name && item.dep_name !== '-' && item.dep_name !== titleEl.textContent) {
                subParts.push(String(item.dep_name));
            } else if (item.depcode && item.depcode !== '-') {
                subParts.push('แผนก ' + String(item.depcode));
            }
            var morningCnt = Number(item.morning_count || 0);
            var afternoonCnt = Number(item.afternoon_count || 0);
            if ((morningCnt + afternoonCnt) > 0) {
                subParts.push('เช้า ' + formatNumber(morningCnt) + ' • บ่าย ' + formatNumber(afternoonCnt));
            }
            if (subParts.length > 0) {
                var subEl = document.createElement('div');
                subEl.className = 'clinic-card-sub';
                subEl.textContent = subParts.join(' • ');
                titleWrap.appendChild(subEl);
            }
            if (item.interval_summary && String(item.interval_summary).trim() !== '') {
                var ivBadge = document.createElement('div');
                ivBadge.className = 'clinic-interval-badge';
                ivBadge.textContent = 'ช่วงเวลาเปิดรับ: ' + String(item.interval_summary);
                titleWrap.appendChild(ivBadge);
            }
            head.appendChild(titleWrap);

            var actions = document.createElement('div');
            actions.className = 'clinic-card-actions';

            if (item.clinic_code && selectedClinicFilter === '') {
                var focusBtn = document.createElement('button');
                focusBtn.type = 'button';
                focusBtn.className = 'clinic-focus-btn';
                focusBtn.textContent = 'ดูปฏิทินนี้';
                (function (cCode) {
                    focusBtn.addEventListener('click', function () {
                        applyClinicSelection(cCode);
                    });
                }(String(item.clinic_code)));
                actions.appendChild(focusBtn);
            }

            var badge = document.createElement('span');
            badge.className = 'status-badge st-' + st;
            badge.textContent = statusThaiLabel(st);
            actions.appendChild(badge);
            head.appendChild(actions);
            card.appendChild(head);

            var booked = Number(item.booked_count || 0);
            var hasQuota = item.quota_limit !== null && item.quota_limit !== undefined && Number(item.quota_limit) > 0;
            var quota = hasQuota ? Number(item.quota_limit) : 0;
            var avail = (item.available_slots !== null && item.available_slots !== undefined) ? Number(item.available_slots) : null;

            var metricsRow = document.createElement('div');
            metricsRow.className = 'clinic-metrics-row';

            var numsWrap = document.createElement('div');
            numsWrap.className = 'clinic-metrics-nums';

            var bookedSpan = document.createElement('span');
            bookedSpan.textContent = 'จองแล้ว ' + formatNumber(booked);
            numsWrap.appendChild(bookedSpan);

            var quotaSpan = document.createElement('span');
            quotaSpan.textContent = hasQuota ? ('รับได้ ' + formatNumber(quota) + ' คิว') : 'ไม่ระบุโควตา';
            numsWrap.appendChild(quotaSpan);

            metricsRow.appendChild(numsWrap);

            if (hasQuota && avail !== null) {
                var availSpan = document.createElement('span');
                availSpan.className = 'clinic-metric-avail' + (avail <= 0 ? ' is-zero' : '');
                availSpan.textContent = avail > 0 ? ('ว่าง ' + formatNumber(avail) + ' คิว') : 'เต็มแล้ว (ว่าง 0)';
                metricsRow.appendChild(availSpan);
            }
            card.appendChild(metricsRow);

            if (hasQuota) {
                var prog = document.createElement('progress');
                prog.className = 'clinic-progress st-' + st;
                prog.setAttribute('max', String(quota));
                prog.setAttribute('value', String(Math.min(quota, Math.max(booked, quota - (avail !== null ? avail : 0)))));
                card.appendChild(prog);
            }

            // 1. HOSxP Schedule Windows (left-table style: 08:00 - 15:00 | booked X/Y avail Z | status)
            var rawWindows = Array.isArray(item.schedule_windows) ? item.schedule_windows : [];
            var filteredWindows = [];
            for (var wIdx = 0; wIdx < rawWindows.length; wIdx += 1) {
                var win = rawWindows[wIdx];
                var winAvail = Number(win.available_count || 0);
                if (activeSlotFilter === 'available' && winAvail <= 0) {
                    continue;
                }
                if (activeSlotFilter === 'full' && winAvail > 0) {
                    continue;
                }
                filteredWindows.push(win);
            }

            if (rawWindows.length > 0) {
                var winSec = document.createElement('div');
                winSec.className = 'clinic-slots-section';

                var winHead = document.createElement('div');
                winHead.className = 'clinic-slots-label';
                var winHeadL = document.createElement('span');
                winHeadL.textContent = 'ช่วงเวลาเปิดคิวนัดหมาย (HOSxP)';
                winHead.appendChild(winHeadL);
                var winHeadR = document.createElement('span');
                winHeadR.textContent = formatNumber(filteredWindows.length) + ' / ' + formatNumber(rawWindows.length) + ' ช่วง';
                winHead.appendChild(winHeadR);
                winSec.appendChild(winHead);

                if (filteredWindows.length === 0) {
                    var emptyWin = document.createElement('div');
                    emptyWin.className = 'clinic-slots-empty';
                    emptyWin.textContent = activeSlotFilter === 'available'
                        ? 'ไม่มีช่วงเวลาว่างในคลินิกนี้'
                        : 'ไม่มีช่วงเวลาที่เต็มในคลินิกนี้';
                    winSec.appendChild(emptyWin);
                } else {
                    var winList = document.createElement('div');
                    winList.className = 'schedule-win-list';

                    for (var fw = 0; fw < filteredWindows.length; fw += 1) {
                        var w = filteredWindows[fw];
                        var wSt = String(w.status || 'available');
                        var wTotal = Number(w.slot_total || 0);
                        var wBooked = Number(w.booked_count || 0);
                        var wAvail = Number(w.available_count || 0);

                        var rowEl = document.createElement('div');
                        rowEl.className = 'schedule-win-row st-' + wSt;

                        var seqEl = document.createElement('span');
                        seqEl.className = 'win-seq';
                        seqEl.textContent = String(w.seq || (fw + 1));
                        rowEl.appendChild(seqEl);

                        var timeWrap = document.createElement('div');
                        timeWrap.className = 'win-time-wrap';

                        var timeEl = document.createElement('span');
                        timeEl.className = 'win-time';
                        timeEl.textContent = String(w.time_label || '-');
                        timeWrap.appendChild(timeEl);

                        var qRange = String(w.queue_range || '').trim();
                        var slotMin = w.slot_minutes ? Number(w.slot_minutes) : 0;
                        if (qRange !== '' || slotMin > 0) {
                            var metaParts = [];
                            if (qRange !== '') {
                                metaParts.push('คิว ' + qRange);
                            }
                            if (slotMin > 0) {
                                metaParts.push('~' + formatNumber(slotMin) + ' น./คิว');
                            }
                            var qMetaEl = document.createElement('span');
                            qMetaEl.className = 'win-qrange';
                            qMetaEl.textContent = metaParts.join(' • ');
                            timeWrap.appendChild(qMetaEl);
                        }
                        rowEl.appendChild(timeWrap);

                        var barWrap = document.createElement('div');
                        barWrap.className = 'win-bar-wrap';

                        var cntEl = document.createElement('div');
                        cntEl.className = 'win-counts';
                        cntEl.textContent = 'จอง ' + formatNumber(wBooked) + ' / ' + formatNumber(wTotal) + ' • ว่าง ' + formatNumber(wAvail);
                        barWrap.appendChild(cntEl);

                        if (wTotal > 0) {
                            var wProg = document.createElement('progress');
                            wProg.className = 'win-progress st-' + wSt;
                            wProg.setAttribute('max', String(wTotal));
                            wProg.setAttribute('value', String(Math.min(wTotal, Math.max(wBooked, wTotal - wAvail))));
                            barWrap.appendChild(wProg);
                        }
                        rowEl.appendChild(barWrap);

                        var wBadge = document.createElement('span');
                        wBadge.className = 'status-badge st-' + wSt;
                        wBadge.textContent = statusThaiLabel(wSt);
                        rowEl.appendChild(wBadge);

                        winList.appendChild(rowEl);
                    }
                    winSec.appendChild(winList);
                }

                card.appendChild(winSec);
            }

            // 2. Per-clinic hourly/sub-slot distribution from opd_qs_slot (collapsible when schedule_windows present)
            var rawSlots = Array.isArray(item.time_slots) ? item.time_slots : [];
            if (rawSlots.length > 0) {
                var filteredSlots = [];
                for (var sIdx = 0; sIdx < rawSlots.length; sIdx += 1) {
                    var sl = rawSlots[sIdx];
                    var slAvail = Number(sl.available_count || 0);
                    if (activeSlotFilter === 'available' && slAvail <= 0) {
                        continue;
                    }
                    if (activeSlotFilter === 'full' && slAvail > 0) {
                        continue;
                    }
                    filteredSlots.push(sl);
                }

                var slotsContent = document.createElement('div');
                if (filteredSlots.length === 0) {
                    var emptySlots = document.createElement('div');
                    emptySlots.className = 'clinic-slots-empty';
                    emptySlots.textContent = activeSlotFilter === 'available'
                        ? 'ไม่มีช่วงเวลาว่างในคลินิกนี้'
                        : 'ไม่มีช่วงเวลาที่เต็มในคลินิกนี้';
                    slotsContent.appendChild(emptySlots);
                } else {
                    var morningSlots = [];
                    var afternoonSlots = [];
                    for (var fIdx = 0; fIdx < filteredSlots.length; fIdx += 1) {
                        if (filteredSlots[fIdx].period === 'afternoon') {
                            afternoonSlots.push(filteredSlots[fIdx]);
                        } else {
                            morningSlots.push(filteredSlots[fIdx]);
                        }
                    }

                    var periodGroups = [];
                    if (morningSlots.length > 0) {
                        periodGroups.push({ title: 'ช่วงเช้า (ก่อน 12:00)', list: morningSlots });
                    }
                    if (afternoonSlots.length > 0) {
                        periodGroups.push({ title: 'ช่วงบ่าย (ตั้งแต่ 12:00)', list: afternoonSlots });
                    }

                    for (var gIdx = 0; gIdx < periodGroups.length; gIdx += 1) {
                        var grp = periodGroups[gIdx];
                        var grpWrap = document.createElement('div');
                        grpWrap.className = 'slot-period-group';

                        if (periodGroups.length > 1) {
                            var grpTitle = document.createElement('div');
                            grpTitle.className = 'slot-period-title';
                            grpTitle.textContent = grp.title;
                            grpWrap.appendChild(grpTitle);
                        }

                        var grid = document.createElement('div');
                        grid.className = 'slot-grid';
                        for (var cIdx = 0; cIdx < grp.list.length; cIdx += 1) {
                            grid.appendChild(createSlotChip(grp.list[cIdx]));
                        }
                        grpWrap.appendChild(grid);
                        slotsContent.appendChild(grpWrap);
                    }
                }

                if (rawWindows.length > 0) {
                    var detailsEl = document.createElement('details');
                    detailsEl.className = 'clinic-hourly-details';
                    var summaryEl = document.createElement('summary');
                    summaryEl.className = 'clinic-hourly-summary';
                    summaryEl.textContent = (item.slots_grouped_hourly ? 'ดูการกระจายคิวรายชั่วโมง (' : 'ดูช่วงเวลาย่อยจาก HOSxP (')
                        + formatNumber(filteredSlots.length) + ' ช่วง)';
                    detailsEl.appendChild(summaryEl);
                    detailsEl.appendChild(slotsContent);
                    card.appendChild(detailsEl);
                } else {
                    var slotsSec = document.createElement('div');
                    slotsSec.className = 'clinic-slots-section';
                    var slotsLabel = document.createElement('div');
                    slotsLabel.className = 'clinic-slots-label';
                    var labelLeft = document.createElement('span');
                    labelLeft.textContent = item.slots_grouped_hourly
                        ? 'ช่วงเวลานัด (สรุปรายชั่วโมงจาก HOSxP)'
                        : 'ช่วงเวลานัดจริงจาก HOSxP (Slot เวลา)';
                    slotsLabel.appendChild(labelLeft);
                    var labelRight = document.createElement('span');
                    labelRight.textContent = formatNumber(filteredSlots.length) + ' / ' + formatNumber(rawSlots.length) + ' ช่วง';
                    slotsLabel.appendChild(labelRight);
                    slotsSec.appendChild(slotsLabel);
                    slotsSec.appendChild(slotsContent);
                    card.appendChild(slotsSec);
                }
            }

            frag.appendChild(card);
        }

        elDayCards.replaceChildren(frag);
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
            syncClinicPills(elClinicFilter.value);
            loadMonth(currentMonth);
        });
    }

    if (elClinicPills) {
        elClinicPills.addEventListener('click', function (ev) {
            var target = ev.target;
            if (!target || !target.classList || !target.classList.contains('clinic-pill')) {
                return;
            }
            applyClinicSelection(target.getAttribute('data-clinic-code') || '');
        });
    }

    for (var sf = 0; sf < slotFilterButtons.length; sf += 1) {
        (function (btn) {
            btn.addEventListener('click', function () {
                activeSlotFilter = String(btn.getAttribute('data-slot-filter') || 'all');
                for (var j = 0; j < slotFilterButtons.length; j += 1) {
                    slotFilterButtons[j].classList.toggle('is-active', slotFilterButtons[j] === btn);
                }
                if (lastDayPayload) {
                    renderDayBreakdown(lastDayPayload);
                }
            });
        }(slotFilterButtons[sf]));
    }

    if (elDepFilter) {
        elDepFilter.addEventListener('change', function () {
            loadMonth(currentMonth);
        });
    }

    loadMonth(currentMonth);
}());
