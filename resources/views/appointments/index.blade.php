<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="appt-window-token" content="{{ $windowToken ?? '' }}">
    <title>ตารางนัดหมายผู้ป่วย (ว่าง / เต็ม) — โรงพยาบาลแม่วงก์</title>
    <link rel="stylesheet" href="{{ asset('css/appointments.css') }}?v={{ file_exists(public_path('css/appointments.css')) ? filemtime(public_path('css/appointments.css')) : 1 }}">
    <script nonce="{{ $cspNonce ?? '' }}" src="{{ asset('js/appointments.js') }}?v={{ file_exists(public_path('js/appointments.js')) ? filemtime(public_path('js/appointments.js')) : 1 }}" defer></script>
</head>
<body>
@php
    $resolvedStaffName = $staffName ?? (isset($staff) ? ($staff->display_name ?? 'เจ้าหน้าที่') : 'เจ้าหน้าที่');
    $resolvedClinics = $filters['clinics'] ?? [];
    $resolvedDepartments = $filters['departments'] ?? [];
    $resolvedDefaultMonth = $defaultMonth ?? now('Asia/Bangkok')->format('Y-m');
    $resolvedTodayIso = $todayIso ?? now('Asia/Bangkok')->format('Y-m-d');
    $resolvedIdleSec = (int) ($remainingIdleSec ?? $remainingIdle ?? $idleSec ?? $idleSeconds ?? 300);
    $resolvedAbsSec = (int) ($remainingAbsSec ?? $remainingAbsolute ?? $absSec ?? $absoluteSeconds ?? 900);
    $resolvedDataUrl = $dataUrl ?? (\Illuminate\Support\Facades\Route::has('appointments.data') ? route('appointments.data') : url('/appointments/data'));
    $resolvedDayUrl = $dayUrl ?? (\Illuminate\Support\Facades\Route::has('appointments.day') ? route('appointments.day') : url('/appointments/day'));
    $resolvedLockUrl = $lockUrl ?? (\Illuminate\Support\Facades\Route::has('appointments.lock') ? route('appointments.lock') : url('/appointments/lock'));
    $resolvedLoginUrl = $loginUrl ?? (\Illuminate\Support\Facades\Route::has('appointments.login') ? route('appointments.login') : url('/appointments/login'));
    $resolvedDashboardUrl = route('dashboard');
@endphp

<div
    id="apptAppRoot"
    class="appt-shell"
    data-data-url="{{ $resolvedDataUrl }}"
    data-day-url="{{ $resolvedDayUrl }}"
    data-lock-url="{{ $resolvedLockUrl }}"
    data-login-url="{{ $resolvedLoginUrl }}"
    data-dashboard-url="{{ $resolvedDashboardUrl }}"
    data-default-month="{{ $resolvedDefaultMonth }}"
    data-today-iso="{{ $resolvedTodayIso }}"
    data-idle-sec="{{ $resolvedIdleSec }}"
    data-abs-sec="{{ $resolvedAbsSec }}"
    data-csrf="{{ csrf_token() }}"
>
    <header class="appt-topbar">
        <div class="appt-topbar-left">
            <a id="apptBackDashboardBtn" href="{{ $resolvedDashboardUrl }}" class="appt-back-btn" title="กลับหน้าหลัก MIS (ระบบจะล็อกหน้านี้ทันที)">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>กลับ MIS</span>
            </a>
            <div class="appt-brand">
                <h1>ตารางนัดหมายผู้ป่วย (ว่าง / เต็ม)</h1>
                <p>โรงพยาบาลแม่วงก์ • ข้อมูลสถิติความจุรายวันแบบ Zero-PII</p>
            </div>
        </div>

        <div class="appt-topbar-right">
            <span class="appt-chip appt-chip-staff" title="ผู้ใช้งานที่ยืนยันตัวตนแล้ว">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                <span>{{ $resolvedStaffName }}</span>
            </span>

            <span class="appt-chip appt-chip-security">Zero-PII • Read-Only HOSxP</span>

            <span id="apptCountdownBadge" class="appt-countdown" role="timer" aria-live="off">
                ล็อกอัตโนมัติใน --:--
            </span>

            <button type="button" id="apptLockBtn" class="appt-lock-btn">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
                <span>ล็อกหน้าจอทันที</span>
            </button>
        </div>
    </header>

    <main class="appt-main">
        <section class="appt-filterbar" aria-label="ตัวกรองปฏิทินนัดหมาย">
            <div class="appt-month-nav">
                <button type="button" id="apptPrevMonthBtn" class="appt-btn-nav" aria-label="เดือนก่อนหน้า">‹ เดือนก่อน</button>
                <div id="apptMonthLabel" class="appt-month-label">กำลังโหลด...</div>
                <button type="button" id="apptTodayBtn" class="appt-btn-nav appt-btn-today">วันนี้</button>
                <button type="button" id="apptNextMonthBtn" class="appt-btn-nav" aria-label="เดือนถัดไป">เดือนถัดไป ›</button>
            </div>

            <div class="appt-filter-controls">
                <label class="appt-select-group">
                    <span>คลินิก</span>
                    <select id="apptClinicFilter" class="appt-select">
                        <option value="">ทุกคลินิก</option>
                        @foreach ($resolvedClinics as $clinic)
                            <option value="{{ $clinic['code'] ?? '' }}">{{ ($clinic['code'] ?? '') !== '' ? ($clinic['code'] . ' — ') : '' }}{{ $clinic['name'] ?? '-' }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="appt-select-group">
                    <span>แผนก / จุดบริการ</span>
                    <select id="apptDepFilter" class="appt-select">
                        <option value="">ทุกแผนก</option>
                        @foreach ($resolvedDepartments as $dep)
                            <option value="{{ $dep['code'] ?? '' }}">{{ ($dep['code'] ?? '') !== '' ? ($dep['code'] . ' — ') : '' }}{{ $dep['name'] ?? '-' }}</option>
                        @endforeach
                    </select>
                </label>

                <button type="button" id="apptRefreshBtn" class="appt-btn-refresh">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <polyline points="23 4 23 10 17 10"></polyline>
                        <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>
                    </svg>
                    <span>รีเฟรช</span>
                </button>
            </div>
        </section>

        @if (count($resolvedClinics) > 0)
            <section id="apptClinicPills" class="appt-clinic-pills" aria-label="เลือกคลินิกด่วน">
                <button type="button" class="clinic-pill is-active" data-clinic-code="">ทุกคลินิก</button>
                @foreach (array_slice($resolvedClinics, 0, 12) as $clinic)
                    <button type="button" class="clinic-pill" data-clinic-code="{{ $clinic['code'] ?? '' }}">
                        {{ ($clinic['code'] ?? '') !== '' ? ($clinic['code'] . ' ') : '' }}{{ $clinic['name'] ?? '-' }}
                    </button>
                @endforeach
            </section>
        @endif

        <section class="appt-legend" aria-label="คำอธิบายสถานะสี">
            <span class="legend-item"><span class="legend-dot dot-available"></span>ว่าง (&lt;80%)</span>
            <span class="legend-item"><span class="legend-dot dot-near"></span>ใกล้เต็ม (80–99%)</span>
            <span class="legend-item"><span class="legend-dot dot-full"></span>เต็ม (100%)</span>
            <span class="legend-item"><span class="legend-dot dot-no-quota"></span>มีนัด (ไม่จำกัดโควตาใน HOSxP)</span>
            <span class="legend-item"><span class="legend-dot dot-holiday"></span>วันหยุด / เสาร์-อาทิตย์</span>
        </section>

        <section class="appt-kpi-grid" aria-label="สรุปภาพรวมประจำเดือน">
            <article class="appt-kpi-card kpi-navy">
                <div class="kpi-label">นัดหมายรวมทั้งเดือน</div>
                <div id="kpiTotalBooked" class="kpi-value">-</div>
                <div class="kpi-sub">จำนวนนัดรวมตามตัวกรอง</div>
            </article>
            <article class="appt-kpi-card kpi-teal">
                <div class="kpi-label">โควตารวมทั้งเดือน (HOSxP)</div>
                <div id="kpiTotalQuota" class="kpi-value">-</div>
                <div class="kpi-sub">อ้างอิงจากโควตาที่ตั้งค่าใน HOSxP</div>
            </article>
            <article class="appt-kpi-card kpi-green">
                <div class="kpi-label">ช่องว่างคงเหลือรวม</div>
                <div id="kpiAvailableSlots" class="kpi-value">-</div>
                <div class="kpi-sub">คำนวณเฉพาะวันที่ระบุโควตา</div>
            </article>
            <article class="appt-kpi-card kpi-amber">
                <div class="kpi-label">วันเต็ม / วันใกล้เต็ม</div>
                <div id="kpiFullNearDays" class="kpi-value">-</div>
                <div class="kpi-sub">เต็ม 100% / ใกล้เต็ม 80–99%</div>
            </article>
        </section>

        <div id="apptQuotaNote" class="appt-notice-banner is-hidden" role="status"></div>
        <div id="apptErrorBanner" class="appt-error-banner is-hidden" role="alert"></div>

        <section class="appt-workspace">
            <div class="appt-calendar-card">
                <div class="appt-card-head">
                    <h2>ปฏิทินความจุการนัดหมายรายวัน</h2>
                    <span id="apptCalendarLoading" class="appt-loading-tag is-hidden">กำลังโหลดข้อมูล...</span>
                </div>

                <div class="appt-weekdays" aria-hidden="true">
                    <div class="weekday-cell is-weekend">อา.</div>
                    <div class="weekday-cell">จ.</div>
                    <div class="weekday-cell">อ.</div>
                    <div class="weekday-cell">พ.</div>
                    <div class="weekday-cell">พฤ.</div>
                    <div class="weekday-cell">ศ.</div>
                    <div class="weekday-cell is-weekend">ส.</div>
                </div>

                <div id="apptCalendarGrid" class="appt-calendar-grid" role="grid" aria-label="ปฏิทินนัดหมายประจำเดือน"></div>
            </div>

            <aside id="apptDayPanel" class="appt-day-panel" aria-label="รายละเอียดคลินิกประจำวันที่เลือก">
                <div class="appt-card-head">
                    <div>
                        <h2 id="apptDayTitle">เลือกวันที่จากปฏิทิน</h2>
                        <div id="apptDaySubtitle" class="appt-day-subtitle">คลิกวันใดก็ได้เพื่อดูยอดนัดแยกคลินิก/แผนก</div>
                    </div>
                    <span id="apptDayHolidayTag" class="appt-holiday-pill is-hidden">วันหยุด</span>
                </div>

                <div class="appt-day-summary">
                    <div class="day-mini-stat">
                        <span class="mini-label">นัดแล้ว</span>
                        <strong id="apptDayBooked">-</strong>
                    </div>
                    <div class="day-mini-stat">
                        <span class="mini-label">โควตา HOSxP</span>
                        <strong id="apptDayQuota">-</strong>
                    </div>
                    <div class="day-mini-stat">
                        <span class="mini-label">คงเหลือว่าง</span>
                        <strong id="apptDayAvail">-</strong>
                    </div>
                </div>

                <div id="apptDayLoading" class="appt-day-loading is-hidden">กำลังดึงรายละเอียดรายคลินิกและช่วงเวลา...</div>

                <div class="appt-slot-filter-bar" role="group" aria-label="กรองช่วงเวลาที่แสดง">
                    <span class="slot-filter-label">แสดงช่วงเวลา:</span>
                    <button type="button" class="slot-filter-btn is-active" data-slot-filter="all">ทั้งหมด</button>
                    <button type="button" class="slot-filter-btn" data-slot-filter="available">เฉพาะช่วงว่าง</button>
                    <button type="button" class="slot-filter-btn" data-slot-filter="full">เฉพาะเต็มแล้ว</button>
                </div>

                <div id="apptDayCards" class="appt-clinic-cards">
                    <div class="appt-empty-cell">เลือกวันที่บนปฏิทินเพื่อแสดงรายละเอียดคลินิกและช่วงเวลา</div>
                </div>
            </aside>
        </section>
    </main>
</div>
</body>
</html>
