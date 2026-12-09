{{-- resources/views/components/thai-datepicker-global.blade.php --}}
{{-- 
    Thai Date Picker กลางทั้งเว็บไซต์
    - แปลง input[type="date"] เป็น Date Picker ภาษาไทย / ปี พ.ศ.
    - ค่าใน input เดิมยังเป็น YYYY-MM-DD เพื่อให้ Laravel, API และฐานข้อมูลใช้ต่อได้ทันที
    - ไม่ต้องแก้ JavaScript ปุ่ม "วันนี้" / "เดือนนี้" เดิม
    - หากหน้าใดไม่ต้องการใช้ ให้เพิ่ม data-thai-datepicker="off" ใน input นั้น
--}}

<style>
    .thdp-native-date {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        min-width: 1px !important;
        min-height: 1px !important;
        margin: -1px !important;
        padding: 0 !important;
        overflow: hidden !important;
        clip: rect(0, 0, 0, 0) !important;
        border: 0 !important;
        white-space: nowrap !important;
    }

    .thdp-field-wrap {
        position: relative;
        display: block;
        width: 100%;
    }

    .thdp-display-input {
        width: 100%;
        padding-right: 42px !important;
        cursor: pointer;
        caret-color: transparent;
        background-color: #ffffff !important;
    }

    .thdp-field-wrap.is-disabled .thdp-display-input {
        cursor: not-allowed;
        opacity: .65;
    }

    .thdp-calendar-button {
        position: absolute;
        top: 50%;
        right: 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        padding: 0;
        transform: translateY(-50%);
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: #2563eb;
        cursor: pointer;
    }

    .thdp-calendar-button:hover {
        background: #eff6ff;
    }

    .thdp-calendar-button:focus-visible,
    .thdp-display-input:focus-visible,
    .thdp-nav-button:focus-visible,
    .thdp-footer-button:focus-visible,
    .thdp-month-select:focus-visible,
    .thdp-year-input:focus-visible {
        outline: 3px solid rgba(37, 99, 235, .22);
        outline-offset: 1px;
    }

    .thdp-calendar-button svg {
        width: 18px;
        height: 18px;
    }

    .thdp-popup {
        position: fixed;
        z-index: 20000;
        display: none;
        width: 340px;
        padding: 16px;
        border: 1px solid #e2e8f0;
        border-radius: 15px;
        background: #ffffff;
        box-shadow: 0 18px 45px rgba(15, 23, 42, .20);
        color: #1f2937;
        font-family: "Sarabun", "Noto Sans Thai", Tahoma, sans-serif;
    }

    .thdp-popup.is-open {
        display: block;
    }

    .thdp-popup-header {
        display: grid;
        grid-template-columns: 32px 1fr 32px;
        align-items: center;
        gap: 10px;
        margin-bottom: 15px;
    }

    .thdp-nav-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        padding: 0;
        border: 1px solid #94a3b8;
        border-radius: 7px;
        background: #ffffff;
        color: #64748b;
        font-size: 24px;
        line-height: 1;
        cursor: pointer;
    }

    .thdp-nav-button:hover {
        border-color: #2563eb;
        background: #eff6ff;
        color: #1d4ed8;
    }

    .thdp-popup-title {
        overflow: hidden;
        color: #1f2937;
        font-size: 16px;
        font-weight: 800;
        text-align: center;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .thdp-picker-controls {
        display: grid;
        grid-template-columns: 1.35fr .9fr;
        gap: 10px;
        margin-bottom: 14px;
    }

    .thdp-control-label {
        display: block;
        margin: 0 0 5px;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
    }

    .thdp-month-select,
    .thdp-year-input {
        width: 100%;
        height: 31px;
        padding: 0 10px;
        border: 1px solid #d6dee9;
        border-radius: 6px;
        background: #ffffff;
        color: #334155;
        font-family: inherit;
        font-size: 13px;
    }

    .thdp-weekdays,
    .thdp-days {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 3px;
    }

    .thdp-weekdays {
        margin-bottom: 5px;
    }

    .thdp-weekday {
        padding: 5px 0;
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
        text-align: center;
    }

    .thdp-day {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        min-width: 0;
        height: 33px;
        padding: 0;
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: #334155;
        font-family: inherit;
        font-size: 13px;
        cursor: pointer;
    }

    .thdp-day:hover:not(:disabled) {
        background: #dbeafe;
        color: #1d4ed8;
    }

    .thdp-day.is-today {
        box-shadow: inset 0 0 0 1px #60a5fa;
        color: #1d4ed8;
        font-weight: 800;
    }

    .thdp-day.is-selected {
        background: #1677ff;
        color: #ffffff;
        font-weight: 800;
        box-shadow: 0 3px 8px rgba(22, 119, 255, .28);
    }

    .thdp-day.is-outside {
        color: #cbd5e1;
    }

    .thdp-day:disabled {
        cursor: not-allowed;
        opacity: .34;
    }

    .thdp-popup-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 15px;
        padding-top: 11px;
        border-top: 1px solid #eef2f7;
    }

    .thdp-footer-button {
        min-height: 31px;
        padding: 6px 11px;
        border: 1px solid #d6dee9;
        border-radius: 6px;
        background: #ffffff;
        color: #475569;
        font-family: inherit;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
    }

    .thdp-footer-button:hover {
        background: #f8fafc;
    }

    .thdp-today-button {
        flex: 1;
        border-color: #1677ff;
        color: #1677ff;
    }

    .thdp-today-button:hover {
        background: #eff6ff;
    }

    @media (max-width: 420px) {
        .thdp-popup {
            width: min(340px, calc(100vw - 18px));
            padding: 13px;
        }
    }
</style>

<script>
(function () {
    'use strict';

    const THAI_MONTHS = [
        'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน',
        'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม',
        'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'
    ];

    const THAI_WEEKDAYS = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];

    const calendarIcon = `
        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3.5" y="5.5" width="17" height="15" rx="2"></rect>
            <path d="M7.5 3.5v4M16.5 3.5v4M3.5 10h17"></path>
            <path d="M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01"></path>
        </svg>
    `;

    const state = {
        active: null,
        instances: new WeakMap()
    };

    function pad(value) {
        return String(value).padStart(2, '0');
    }

    function parseIsoDate(value) {
        if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return null;
        }

        const [year, month, day] = value.split('-').map(Number);
        const date = new Date(year, month - 1, day);

        if (
            date.getFullYear() !== year ||
            date.getMonth() !== month - 1 ||
            date.getDate() !== day
        ) {
            return null;
        }

        return date;
    }

    function formatIsoDate(date) {
        return [
            date.getFullYear(),
            pad(date.getMonth() + 1),
            pad(date.getDate())
        ].join('-');
    }

    function formatThaiDate(date) {
        if (!date) {
            return '';
        }

        return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear() + 543}`;
    }

    function normalizeDate(value) {
        if (value instanceof Date && !Number.isNaN(value.getTime())) {
            return new Date(value.getFullYear(), value.getMonth(), value.getDate());
        }

        if (typeof value === 'string') {
            return parseIsoDate(value);
        }

        return null;
    }

    function firstDayOfMonth(year, month) {
        return new Date(year, month, 1);
    }

    function lastDayOfMonth(year, month) {
        return new Date(year, month + 1, 0);
    }

    function compareIso(a, b) {
        return String(a || '').localeCompare(String(b || ''));
    }

    function isDateAllowed(instance, date) {
        const iso = formatIsoDate(date);
        const min = instance.input.min || '';
        const max = instance.input.max || '';

        if (min && compareIso(iso, min) < 0) {
            return false;
        }

        if (max && compareIso(iso, max) > 0) {
            return false;
        }

        return true;
    }

    function resolveInitialView(input) {
        const selected = parseIsoDate(input.value);

        if (selected) {
            return {
                year: selected.getFullYear(),
                month: selected.getMonth()
            };
        }

        const today = new Date();

        return {
            year: today.getFullYear(),
            month: today.getMonth()
        };
    }

    function dispatchDateEvents(input) {
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function setNativeDateValue(instance, date, dispatchEvents) {
        const value = date ? formatIsoDate(date) : '';
        instance.input.value = value;

        if (dispatchEvents) {
            dispatchDateEvents(instance.input);
        }

        refreshInstance(instance);
    }

    function movePopup(instance) {
        const popup = instance.popup;

        if (!popup.classList.contains('is-open')) {
            return;
        }

        const rect = instance.display.getBoundingClientRect();
        const margin = 9;
        const popupWidth = popup.offsetWidth || 340;
        const popupHeight = popup.offsetHeight || 410;

        let left = rect.left;
        let top = rect.bottom + margin;

        if (left + popupWidth > window.innerWidth - margin) {
            left = Math.max(margin, window.innerWidth - popupWidth - margin);
        }

        if (top + popupHeight > window.innerHeight - margin && rect.top - popupHeight - margin > margin) {
            top = rect.top - popupHeight - margin;
        }

        // Keep the calendar reachable on short/landscape mobile screens as well.
        left = Math.max(margin, Math.min(left, window.innerWidth - popupWidth - margin));
        top = Math.max(margin, Math.min(top, window.innerHeight - popupHeight - margin));

        popup.style.left = `${Math.round(left)}px`;
        popup.style.top = `${Math.round(top)}px`;
    }

    function openPicker(instance) {
        if (instance.input.disabled || instance.input.readOnly) {
            return;
        }

        if (state.active && state.active !== instance) {
            closePicker(state.active);
        }

        state.active = instance;
        instance.popup.classList.add('is-open');
        instance.display.setAttribute('aria-expanded', 'true');
        refreshInstance(instance);
        movePopup(instance);
    }

    function closePicker(instance) {
        if (!instance) {
            return;
        }

        instance.popup.classList.remove('is-open');
        instance.display.setAttribute('aria-expanded', 'false');

        if (state.active === instance) {
            state.active = null;
        }
    }

    function renderCalendar(instance) {
        const year = instance.view.year;
        const month = instance.view.month;
        const selected = parseIsoDate(instance.input.value);
        const today = new Date();
        const first = firstDayOfMonth(year, month);
        const last = lastDayOfMonth(year, month);
        const startWeekday = first.getDay();
        const daysInMonth = last.getDate();
        const previousMonthLastDate = lastDayOfMonth(year, month - 1).getDate();

        instance.title.textContent = `${THAI_MONTHS[month]} พ.ศ. ${year + 543}`;
        instance.monthSelect.value = String(month);
        instance.yearInput.value = String(year + 543);
        instance.days.replaceChildren();

        for (let cell = 0; cell < 42; cell += 1) {
            let date;
            let outside = false;

            if (cell < startWeekday) {
                date = new Date(year, month - 1, previousMonthLastDate - startWeekday + cell + 1);
                outside = true;
            } else if (cell >= startWeekday + daysInMonth) {
                date = new Date(year, month + 1, cell - (startWeekday + daysInMonth) + 1);
                outside = true;
            } else {
                date = new Date(year, month, cell - startWeekday + 1);
            }

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'thdp-day';
            button.textContent = String(date.getDate());
            button.dataset.iso = formatIsoDate(date);

            if (outside) {
                button.classList.add('is-outside');
            }

            if (
                selected &&
                selected.getFullYear() === date.getFullYear() &&
                selected.getMonth() === date.getMonth() &&
                selected.getDate() === date.getDate()
            ) {
                button.classList.add('is-selected');
            }

            if (
                today.getFullYear() === date.getFullYear() &&
                today.getMonth() === date.getMonth() &&
                today.getDate() === date.getDate()
            ) {
                button.classList.add('is-today');
            }

            if (!isDateAllowed(instance, date)) {
                button.disabled = true;
            }

            button.addEventListener('click', function () {
                const picked = parseIsoDate(button.dataset.iso);

                if (!picked || !isDateAllowed(instance, picked)) {
                    return;
                }

                setNativeDateValue(instance, picked, true);
                closePicker(instance);
            });

            instance.days.appendChild(button);
        }
    }

    function refreshInstance(instance) {
        const selected = parseIsoDate(instance.input.value);
        instance.display.value = formatThaiDate(selected);
        instance.wrapper.classList.toggle('is-disabled', instance.input.disabled);
        instance.display.disabled = instance.input.disabled;
        instance.button.disabled = instance.input.disabled;

        renderCalendar(instance);

        if (state.active === instance) {
            movePopup(instance);
        }
    }

    function setView(instance, year, month) {
        const normalized = new Date(year, month, 1);

        instance.view.year = normalized.getFullYear();
        instance.view.month = normalized.getMonth();

        renderCalendar(instance);
        movePopup(instance);
    }

    function captureInputAppearance(input) {
        const computed = window.getComputedStyle(input);

        return {
            height: computed.height,
            minHeight: computed.minHeight,
            paddingTop: computed.paddingTop,
            paddingRight: computed.paddingRight,
            paddingBottom: computed.paddingBottom,
            paddingLeft: computed.paddingLeft,
            borderTopWidth: computed.borderTopWidth,
            borderRightWidth: computed.borderRightWidth,
            borderBottomWidth: computed.borderBottomWidth,
            borderLeftWidth: computed.borderLeftWidth,
            borderTopStyle: computed.borderTopStyle,
            borderRightStyle: computed.borderRightStyle,
            borderBottomStyle: computed.borderBottomStyle,
            borderLeftStyle: computed.borderLeftStyle,
            borderTopColor: computed.borderTopColor,
            borderRightColor: computed.borderRightColor,
            borderBottomColor: computed.borderBottomColor,
            borderLeftColor: computed.borderLeftColor,
            borderRadius: computed.borderRadius,
            backgroundColor: computed.backgroundColor,
            color: computed.color,
            fontFamily: computed.fontFamily,
            fontSize: computed.fontSize,
            fontWeight: computed.fontWeight,
            lineHeight: computed.lineHeight,
            letterSpacing: computed.letterSpacing,
            textAlign: computed.textAlign,
            boxSizing: computed.boxSizing
        };
    }

    function applyInputAppearance(display, styles) {
        Object.keys(styles).forEach(function (property) {
            if (styles[property]) {
                display.style[property] = styles[property];
            }
        });
    }

    function makePopup(instance) {
        const popup = document.createElement('div');
        popup.className = 'thdp-popup';
        popup.setAttribute('role', 'dialog');
        popup.setAttribute('aria-label', 'ปฏิทินเลือกวันที่');

        const header = document.createElement('div');
        header.className = 'thdp-popup-header';

        const previous = document.createElement('button');
        previous.type = 'button';
        previous.className = 'thdp-nav-button';
        previous.setAttribute('aria-label', 'เดือนก่อนหน้า');
        previous.textContent = '‹';

        const title = document.createElement('div');
        title.className = 'thdp-popup-title';

        const next = document.createElement('button');
        next.type = 'button';
        next.className = 'thdp-nav-button';
        next.setAttribute('aria-label', 'เดือนถัดไป');
        next.textContent = '›';

        header.append(previous, title, next);

        const controls = document.createElement('div');
        controls.className = 'thdp-picker-controls';

        const monthControl = document.createElement('div');
        const monthLabel = document.createElement('label');
        monthLabel.className = 'thdp-control-label';
        monthLabel.textContent = 'เดือน';

        const monthSelect = document.createElement('select');
        monthSelect.className = 'thdp-month-select';

        THAI_MONTHS.forEach(function (monthName, monthIndex) {
            const option = document.createElement('option');
            option.value = String(monthIndex);
            option.textContent = monthName;
            monthSelect.appendChild(option);
        });

        monthLabel.htmlFor = `thdp-month-${instance.uid}`;
        monthSelect.id = monthLabel.htmlFor;
        monthControl.append(monthLabel, monthSelect);

        const yearControl = document.createElement('div');
        const yearLabel = document.createElement('label');
        yearLabel.className = 'thdp-control-label';
        yearLabel.textContent = 'ปี พ.ศ.';

        const yearInput = document.createElement('input');
        yearInput.type = 'number';
        yearInput.className = 'thdp-year-input';
        yearInput.min = '2400';
        yearInput.max = '2800';
        yearInput.step = '1';

        yearLabel.htmlFor = `thdp-year-${instance.uid}`;
        yearInput.id = yearLabel.htmlFor;
        yearControl.append(yearLabel, yearInput);

        controls.append(monthControl, yearControl);

        const weekdays = document.createElement('div');
        weekdays.className = 'thdp-weekdays';

        THAI_WEEKDAYS.forEach(function (weekday) {
            const label = document.createElement('div');
            label.className = 'thdp-weekday';
            label.textContent = weekday;
            weekdays.appendChild(label);
        });

        const days = document.createElement('div');
        days.className = 'thdp-days';

        const footer = document.createElement('div');
        footer.className = 'thdp-popup-footer';

        const todayButton = document.createElement('button');
        todayButton.type = 'button';
        todayButton.className = 'thdp-footer-button thdp-today-button';
        todayButton.textContent = '▣ วันนี้';

        const closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = 'thdp-footer-button';
        closeButton.textContent = 'ปิด';

        footer.append(todayButton, closeButton);
        popup.append(header, controls, weekdays, days, footer);

        previous.addEventListener('click', function () {
            setView(instance, instance.view.year, instance.view.month - 1);
        });

        next.addEventListener('click', function () {
            setView(instance, instance.view.year, instance.view.month + 1);
        });

        monthSelect.addEventListener('change', function () {
            setView(instance, instance.view.year, Number(monthSelect.value));
        });

        yearInput.addEventListener('change', function () {
            const thaiYear = Number(yearInput.value);

            if (!Number.isInteger(thaiYear) || thaiYear < 2400 || thaiYear > 2800) {
                yearInput.value = String(instance.view.year + 543);
                return;
            }

            setView(instance, thaiYear - 543, instance.view.month);
        });

        yearInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                yearInput.blur();
            }
        });

        todayButton.addEventListener('click', function () {
            const today = new Date();

            if (!isDateAllowed(instance, today)) {
                return;
            }

            instance.view.year = today.getFullYear();
            instance.view.month = today.getMonth();

            setNativeDateValue(instance, today, true);
            closePicker(instance);
        });

        closeButton.addEventListener('click', function () {
            closePicker(instance);
        });

        document.body.appendChild(popup);

        return {
            popup,
            title,
            monthSelect,
            yearInput,
            days
        };
    }

    function wrapNativeValueSetter(instance) {
        if (instance.input.dataset.thdpValueWrapped === '1') {
            return;
        }

        const nativeDescriptor = Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value'
        );

        if (!nativeDescriptor || typeof nativeDescriptor.set !== 'function') {
            return;
        }

        Object.defineProperty(instance.input, 'value', {
            configurable: true,
            enumerable: true,
            get: function () {
                return nativeDescriptor.get.call(this);
            },
            set: function (newValue) {
                nativeDescriptor.set.call(this, newValue);

                window.setTimeout(function () {
                    refreshInstance(instance);
                }, 0);
            }
        });

        instance.input.dataset.thdpValueWrapped = '1';
    }

    function createInstance(input) {
        if (
            !input ||
            input.type !== 'date' ||
            input.dataset.thaiDatepicker === 'off' ||
            input.dataset.thdpReady === '1'
        ) {
            return null;
        }

        input.dataset.thdpReady = '1';

        const uid = `thdp-${Date.now()}-${Math.random().toString(16).slice(2)}`;

        /*
         * สำคัญ:
         * เก็บหน้าตา CSS ของ input เดิมก่อนซ่อน
         * แล้วนำไปใช้กับช่องแสดงผล โดยไม่คัดลอก class เดิม
         *
         * เหตุผล: ถ้าคัดลอก class เช่น thai-datepicker / ipd-input
         * จะทำให้ JavaScript ของหน้าอื่น query เจอ input เพิ่มอีก 1 ช่อง
         * และเผลออ่านค่า พ.ศ. เช่น 30/06/2569 แทนค่า ISO 2026-06-30
         */
        const originalInputStyles = captureInputAppearance(input);

        const wrapper = document.createElement('div');
        wrapper.className = 'thdp-field-wrap';

        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        input.classList.add('thdp-native-date');
        input.setAttribute('tabindex', '-1');
        input.setAttribute('aria-hidden', 'true');

        const display = document.createElement('input');
        display.type = 'text';
        display.readOnly = true;
        display.autocomplete = 'off';

        /*
         * ห้ามคัดลอก class ของ input เดิมมายัง display
         * เพื่อให้ selector ของระบบยังพบเฉพาะ input จริง
         */
        display.className = 'thdp-display-input';
        applyInputAppearance(display, originalInputStyles);

        display.setAttribute('aria-haspopup', 'dialog');
        display.setAttribute('aria-expanded', 'false');
        display.setAttribute('aria-label', input.getAttribute('aria-label') || input.name || 'เลือกวันที่');

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'thdp-calendar-button';
        button.setAttribute('aria-label', 'เปิดปฏิทิน');
        button.innerHTML = calendarIcon;

        wrapper.append(display, button);

        const instance = {
            uid,
            input,
            wrapper,
            display,
            button,
            popup: null,
            title: null,
            monthSelect: null,
            yearInput: null,
            days: null,
            view: resolveInitialView(input)
        };

        const popupParts = makePopup(instance);
        instance.popup = popupParts.popup;
        instance.title = popupParts.title;
        instance.monthSelect = popupParts.monthSelect;
        instance.yearInput = popupParts.yearInput;
        instance.days = popupParts.days;

        state.instances.set(input, instance);
        wrapNativeValueSetter(instance);

        display.addEventListener('click', function () {
            openPicker(instance);
        });

        display.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openPicker(instance);
            }

            if (event.key === 'Escape') {
                closePicker(instance);
            }
        });

        button.addEventListener('click', function (event) {
            event.preventDefault();
            openPicker(instance);
        });

        input.addEventListener('change', function () {
            const selected = parseIsoDate(input.value);

            if (selected) {
                instance.view.year = selected.getFullYear();
                instance.view.month = selected.getMonth();
            }

            refreshInstance(instance);
        });

        input.addEventListener('input', function () {
            refreshInstance(instance);
        });

        const label = input.id
            ? document.querySelector(`label[for="${CSS.escape(input.id)}"]`)
            : null;

        if (label) {
            label.addEventListener('click', function (event) {
                event.preventDefault();
                openPicker(instance);
            });
        }

        refreshInstance(instance);

        return instance;
    }

    function initialize(root) {
        const scope = root || document;

        if (scope.matches && scope.matches('input[type="date"]')) {
            createInstance(scope);
        }

        scope.querySelectorAll('input[type="date"]').forEach(createInstance);
    }

    function getInstance(inputOrSelector) {
        const input = typeof inputOrSelector === 'string'
            ? document.querySelector(inputOrSelector)
            : inputOrSelector;

        return input ? state.instances.get(input) : null;
    }

    document.addEventListener('click', function (event) {
        if (!state.active) {
            return;
        }

        const instance = state.active;

        if (
            !instance.wrapper.contains(event.target) &&
            !instance.popup.contains(event.target)
        ) {
            closePicker(instance);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && state.active) {
            closePicker(state.active);
        }
    });

    window.addEventListener('resize', function () {
        if (state.active) {
            movePopup(state.active);
        }
    });

    window.addEventListener('scroll', function () {
        if (state.active) {
            movePopup(state.active);
        }
    }, true);

    const observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            mutation.addedNodes.forEach(function (node) {
                if (node.nodeType === Node.ELEMENT_NODE) {
                    initialize(node);
                }
            });
        });
    });

    function boot() {
        initialize(document);
        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }

    window.ThaiDatePicker = {
        refresh: function (inputOrSelector) {
            const instance = getInstance(inputOrSelector);

            if (instance) {
                refreshInstance(instance);
            }
        },

        setDate: function (inputOrSelector, value, dispatchEvents) {
            const instance = getInstance(inputOrSelector);
            const date = normalizeDate(value);

            if (!instance || !date) {
                return false;
            }

            instance.view.year = date.getFullYear();
            instance.view.month = date.getMonth();

            setNativeDateValue(instance, date, dispatchEvents !== false);

            return true;
        },

        getDate: function (inputOrSelector) {
            const instance = getInstance(inputOrSelector);

            return instance ? instance.input.value : null;
        },

        open: function (inputOrSelector) {
            const instance = getInstance(inputOrSelector);

            if (instance) {
                openPicker(instance);
            }
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
</script>
