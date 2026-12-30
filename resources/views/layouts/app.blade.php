<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ระบบข้อมูลพยาบาล โรงพยาบาลแม่วงก์</title>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html,
        body {
            height: 100%;
            font-family: 'Sarabun', sans-serif;
            font-size: 14px;
            background: #f0f2f5;
            color: #1a202c;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button {
            font-family: 'Sarabun', sans-serif;
            cursor: pointer;
        }

        /* ===== LAYOUT ===== */
        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* ===== SIDEBAR ===== */
        .sidebar {
            width: 200px;
            background: #fff;
            border-right: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 200;
            overflow-y: auto;
            transition: width 0.25s;
        }

        .sidebar-logo {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sidebar-logo-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #1e4d8c, #2563eb);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .sidebar-logo-icon i {
            color: #fff;
            font-size: 16px;
        }

        .sidebar-logo-text .title {
            font-size: 16px;
            font-weight: 700;
            color: #1e4d8c;
            line-height: 1.4;
        }

        .sidebar-logo-text .sub {
            font-size: 12px;
            color: #a0aec0;
            letter-spacing: 0.03em;
        }

        .nav-group-label {
            padding: 10px 12px 3px;
            font-size: 10.5px;
            font-weight: 700;
            color: #1e4d8c;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .nav-group-label::before {
            content: '';
            display: inline-block;
            width: 3px;
            height: 13px;
            background: #1e4d8c;
            border-radius: 2px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            font-size: 13px;
            color: #4a5568;
            border-left: 3px solid transparent;
            transition: all 0.15s;
        }

        .nav-item i {
            width: 16px;
            text-align: center;
            font-size: 13px;
        }

        .nav-item:hover {
            background: #eff6ff;
            color: #1e4d8c;
        }

        .nav-item.active {
            background: #1e4d8c;
            color: #fff;
            border-left-color: #1e4d8c;
        }

        .nav-item .badge-count {
            margin-left: auto;
            background: #ef4444;
            color: #fff;
            font-size: 10px;
            padding: 1px 5px;
            border-radius: 8px;
            font-weight: 700;
        }

        .nav-system {
            margin: 10px;
            margin-top: auto;
        }

        .nav-system-card {
            background: #1e4d8c;
            color: #fff;
            border-radius: 8px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-system-card i {
            font-size: 16px;
        }

        .nav-system-card .s1 {
            font-size: 11px;
            font-weight: 600;
            line-height: 1.4;
        }

        .nav-system-card .s2 {
            font-size: 9px;
            opacity: 0.75;
        }

        /* ===== TOPBAR ===== */
        .topbar {
            position: fixed;
            top: 0;
            left: 200px;
            right: 0;
            height: 50px;
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            z-index: 100;
            transition: left 0.25s;
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .topbar-hamburger {
            font-size: 18px;
            color: #6b7280;
            cursor: pointer;
        }

        .topbar-title {
            font-size: 13px;
            font-weight: 600;
            color: #1e4d8c;
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .topbar-title i {
            font-size: 14px;
        }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .topbar-btn {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: none;
            background: #f9fafb;
            color: #6b7280;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: pointer;
            position: relative;
        }

        .topbar-btn:hover {
            background: #e5e7eb;
        }

        .topbar-btn .notif-dot {
            position: absolute;
            top: 4px;
            right: 4px;
            width: 13px;
            height: 13px;
            background: #ef4444;
            border-radius: 50%;
            font-size: 7px;
            font-weight: 700;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #fff;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 7px;
            padding: 4px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            cursor: pointer;
            font-size: 13px;
            color: #374151;
        }

        .topbar-user:hover {
            background: #f9fafb;
        }

        .topbar-user-avatar {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #1e4d8c;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
        }

        /* ===== CONTENT ===== */
        .main {
            margin-left: 200px;
            padding-top: 50px;
            flex: 1;
            transition: margin-left 0.25s;
        }

        .content {
            padding: 14px;
        }

        /* ===== HEADER CARD ===== */
        .page-header-card {
            background: #fff;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            padding: 12px 18px;
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 12px;
        }

        .page-header-logo {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            border: 2px solid #1e4d8c;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #eff6ff;
            flex-shrink: 0;
        }

        .page-header-logo i {
            font-size: 20px;
            color: #1e4d8c;
        }

        .page-header-name {
            font-size: 15px;
            font-weight: 700;
            color: #1e4d8c;
        }

        .page-header-divider {
            width: 3px;
            height: 32px;
            background: #1e4d8c;
            border-radius: 2px;
            margin: 0 6px;
        }

        .page-header-datetime {
            font-size: 13px;
            color: #374151;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .page-header-datetime i {
            color: #1e4d8c;
        }

        .page-header-right {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .page-header-right label {
            font-size: 12px;
            color: #6b7280;
        }

        .page-header-right input {
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 5px 10px;
            font-size: 13px;
            font-family: 'Sarabun', sans-serif;
            color: #374151;
            width: 150px;
        }

        .btn-search {
            background: #00a651;
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 6px 18px;
            font-size: 13px;
            font-family: 'Sarabun', sans-serif;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-search:hover {
            background: #008f46;
        }

        .global-page-loading {
            position: fixed;
            inset: 0;
            z-index: 999999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, 0.35);
            backdrop-filter: blur(3px);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.18s ease, visibility 0.18s ease;
        }

        .global-page-loading.is-show {
            opacity: 1;
            visibility: visible;
            pointer-events: all;
        }

        .global-page-loading-card {
            width: min(280px, 100%);
            padding: 28px 24px;
            border: 1px solid rgba(255, 255, 255, 0.7);
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.96);
            box-shadow: 0 18px 50px rgba(15, 23, 42, 0.20);
            text-align: center;
        }

        .global-page-loading-spinner {
            width: 42px;
            height: 42px;
            margin: 0 auto 15px;
            border: 4px solid #dbeafe;
            border-top-color: #1d4ed8;
            border-radius: 50%;
            animation: globalPageLoadingSpin 0.75s linear infinite;
        }

        .global-page-loading-title {
            color: #0f2a5f;
            font-size: 16px;
            font-weight: 900;
        }

        .global-page-loading-subtitle {
            margin-top: 6px;
            color: #64748b;
            font-size: 13px;
        }

        body.is-page-loading {
            cursor: progress;
        }

        @keyframes globalPageLoadingSpin {
            to {
                transform: rotate(360deg);
            }
        }

        /* ===== RESPONSIVE LAYOUT / MOBILE SIDEBAR ===== */
        html,
        body {
            overflow-x: hidden;
        }

        .sidebar-backdrop {
            display: none;
        }

        .sidebar.is-collapsed {
            width: 0;
            overflow: hidden;
            border-right-width: 0;
        }

        body.sidebar-collapsed .topbar {
            left: 0;
        }

        body.sidebar-collapsed .main {
            margin-left: 0;
        }

        @media (max-width: 1024px) {
            .sidebar {
                width: 184px;
            }

            .topbar {
                left: 184px;
            }

            .main {
                margin-left: 184px;
            }

            .sidebar-logo-text .title {
                font-size: 14px;
            }

            .sidebar-logo-text .sub {
                font-size: 10px;
            }

            .nav-item {
                padding: 8px 12px;
                font-size: 12px;
            }

            .nav-group-label {
                padding-left: 10px;
                padding-right: 10px;
            }
        }

        @media (max-width: 768px) {
            html,
            body {
                min-width: 0;
            }

            body.mobile-menu-open {
                overflow: hidden;
            }

            .layout {
                display: block;
                min-width: 0;
            }

            .sidebar {
                width: min(86vw, 300px);
                max-width: 300px;
                border-right: 1px solid #e2e8f0;
                box-shadow: 12px 0 35px rgba(15, 23, 42, 0.16);
                transform: translateX(-105%);
                transition: transform 0.25s ease, width 0.25s ease;
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
            }

            /*
             * บนมือถือ Sidebar เป็น Off-canvas menu
             * ใช้ class นี้แทนการปรับ width inline เพื่อไม่ชนกับ Desktop toggle
             */
            .sidebar.is-mobile-open {
                width: min(86vw, 300px);
                border-right-width: 1px;
                transform: translateX(0);
            }

            .sidebar.is-collapsed {
                width: min(86vw, 300px);
                border-right-width: 1px;
                overflow-y: auto;
            }

            .sidebar-backdrop {
                position: fixed;
                inset: 0;
                z-index: 150;
                display: block;
                background: rgba(15, 23, 42, 0.42);
                opacity: 0;
                visibility: hidden;
                pointer-events: none;
                transition: opacity 0.2s ease, visibility 0.2s ease;
            }

            .sidebar-backdrop.is-show {
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
            }

            .topbar {
                left: 0 !important;
                height: 52px;
                padding: 0 12px;
            }

            .topbar-left {
                min-width: 0;
                gap: 10px;
            }

            .topbar-hamburger {
                width: 34px;
                height: 34px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex: 0 0 auto;
                border-radius: 9px;
                background: #f1f5f9;
                color: #1e4d8c;
            }

            .topbar-title {
                min-width: 0;
                overflow: hidden;
                font-size: 12px;
                line-height: 1.35;
                white-space: nowrap;
                text-overflow: ellipsis;
            }

            .topbar-title i {
                flex: 0 0 auto;
            }

            .topbar-right {
                flex: 0 0 auto;
            }

            .topbar-btn {
                width: 34px;
                height: 34px;
            }

            .main {
                margin-left: 0 !important;
                padding-top: 52px;
                min-width: 0;
            }

            .content {
                padding: 10px;
                min-width: 0;
            }

            .page-header-card {
                align-items: flex-start;
                flex-wrap: wrap;
                gap: 10px;
                padding: 12px;
            }

            .page-header-logo {
                width: 40px;
                height: 40px;
            }

            .page-header-logo i {
                font-size: 17px;
            }

            .page-header-name {
                font-size: 14px;
            }

            .page-header-divider {
                display: none;
            }

            .page-header-datetime {
                width: calc(100% - 50px);
                font-size: 12px;
                line-height: 1.45;
            }

            .page-header-right {
                width: 100%;
                margin-left: 0;
                flex-wrap: wrap;
                gap: 7px;
            }

            .page-header-right label {
                width: 100%;
            }

            .page-header-right input {
                flex: 1 1 180px;
                width: auto;
                min-width: 0;
            }

            .btn-search {
                flex: 0 0 auto;
                padding: 7px 14px;
            }

            .global-page-loading {
                padding: 16px;
            }

            .global-page-loading-card {
                width: min(300px, 100%);
                padding: 24px 20px;
            }
        }

        @media (max-width: 420px) {
            .topbar-title {
                max-width: calc(100vw - 118px);
                font-size: 11px;
            }

            .sidebar-logo {
                padding: 11px;
            }

            .nav-item {
                min-height: 40px;
                padding: 9px 13px;
                font-size: 13px;
            }

            .nav-group-label {
                padding-top: 11px;
            }

            .content {
                padding: 8px;
            }

            .page-header-datetime {
                width: 100%;
            }

            .page-header-right input,
            .btn-search {
                width: 100%;
                flex-basis: 100%;
            }
        }
    </style>
    @stack('styles')

<link rel="stylesheet" href="{{ asset('css/mis-responsive.css') }}?v=mobile-all-1">
</head>

<body class="mis-responsive @yield('body-class')">
    <div id="globalPageLoading" class="global-page-loading" aria-hidden="true">
        <div class="global-page-loading-card">
            <div class="global-page-loading-spinner"></div>
            <div class="global-page-loading-title">กำลังโหลดข้อมูล</div>
            <div class="global-page-loading-subtitle">กรุณารอสักครู่...</div>
        </div>
    </div>
    <div class="layout">

        {{-- ===== SIDEBAR ===== --}}
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-logo">
                <div class="sidebar-logo-icon"><i class="fas fa-shield-alt"></i></div>
                <div class="sidebar-logo-text">
                    <div class="title">โรงพยาบาลแม่วงก์</div>
                    <div class="sub">MIS Maewong Hospital</div>
                </div>
            </div>

            <nav style="flex:1; padding-bottom:8px;">
                <div class="nav-group-label">หน้าแรก</div>
                <a href="{{ route('dashboard') }}"
                    class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <i class="fas fa-home"></i> หน้าแรก
                </a>
                <a href="{{ route('campus-tour.index') }}"
                    class="nav-item {{ request()->routeIs('campus-tour.*') ? 'active' : '' }}">
                    <i class="fas fa-cubes" aria-hidden="true"></i> แผนที่โรงพยาบาล 3D
                </a>
                <div class="nav-group-label">ภาพรวมทั่วไป</div>
 <a
                    href="{{ route('service-statistics.index') }}"
                    class="nav-item {{ request()->routeIs('service-statistics.*') ? 'active' : '' }}">
                    <i class="fas fa-chart-column"></i>
                    สถิติผู้มารับบริการ
                </a>
 <a
                    href="{{ route('cmi.index') }}"
                    class="nav-item {{ request()->routeIs('cmi.*') ? 'active' : '' }}">
                    <i class="fas fa-chart-column"></i>
                    รายงาน CMI 
                </a>
                <a
                    href="{{ route('health-map.index') }}"
                    class="nav-item {{ request()->routeIs('health-map.*') ? 'active' : '' }}">
                    <i class="fas fa-map-marked-alt"></i>
                    ภาพรวมโรคตามพื้นที่
                </a>

                <a href="{{ route('queue.index') }}"
                    class="nav-item {{ request()->routeIs('queue.*') ? 'active' : '' }}">
                    <i class="fas fa-hourglass-half"></i> ระยะเวลารอคอย
                </a>
                <a href="{{ route('queue-flow.index') }}" class="nav-item {{ request()->routeIs('queue-flow.*') ? 'active' : '' }}" title="ของขวัญปีใหม่ 2570 ระยะเวลารอคอยไม่เกิน 2 ชั่วโมง ตามนโยบาย สธ."><i class="fas fa-gift"></i> ของขวัญปีใหม่ 2570 (รอไม่เกิน 2 ชม.)</a>
                <a href="{{ route('refer.index') }}"
                    class="nav-item {{ request()->routeIs('refer.index', 'refer.data') ? 'active' : '' }}">
                    <i class="fas fa-ambulance"></i> การส่งต่อผู้ป่วย Refer
                </a>
                <a href="{{ route('refer.disease-rank.index') }}"
                    class="nav-item {{ request()->routeIs('refer.disease-rank.*') ? 'active' : '' }}">
                    <i class="fas fa-chart-column"></i> อันดับโรค Refer out
                </a>
<div class="nav-group-label">อุบัติเหตุฉุกเฉิน ER</div>
                <a
    href="{{ route('er.index') }}"
    class="nav-item {{ request()->routeIs('er.*') ? 'active' : '' }}">
    <i class="fas fa-ambulance"></i>
    งานอุบัติเหตุฉุกเฉิน ER
</a>

<div class="nav-group-label">งานทันตกรรม</div>
    <a href="{{ route('dental.index') }}"
        class="nav-item {{ request()->routeIs('dental.*') ? 'active' : '' }}">
        <i class="fas fa-tooth" aria-hidden="true"></i> งานทันตกรรม
    </a>

                <div class="nav-group-label">ผู้ป่วยนอก (OPD)</div>
                <a href="{{ route('opd.report') }}"
                    class="nav-item {{ request()->routeIs('opd.report*') ? 'active' : '' }}">
                    <i class="fas fa-file-medical-alt"></i> สรุปแผนกผู้ป่วยนอก
                </a>
                <a href="{{ route('opd.index') }}"
                    class="nav-item {{ request()->routeIs('opd.index') ? 'active' : '' }}">
                    <i class="fas fa-user-friends"></i> ผู้ป่วยนอก OPD
                </a>
                <a
                    href="{{ route('opd.disease-rank.index') }}"
                    class="nav-item {{ request()->routeIs('opd.disease-rank.*') ? 'active' : '' }}">
                    <i class="fas fa-chart-bar"></i>
                    อันดับโรค OPD
                </a>
                <a
                    href="{{ route('opd.op-voice.index') }}"
                    class="nav-item {{ request()->routeIs('opd.op-voice.*') ? 'active' : '' }}">
                    <i class="fas fa-comments"></i>
                    OP VOICE
                </a>
                <a
                    href="{{ route('telemedicine.index') }}"
                    class="nav-item {{ request()->routeIs('telemedicine.index') ? 'active' : '' }}">
                    <i class="fas fa-video"></i>
                    Telemed & ส่งยากลับบ้าน
                </a>
                <a href="{{ route('appointments.index') }}" class="nav-item {{ request()->routeIs('appointments.*') ? 'active' : '' }}"><i class="fas fa-calendar-check"></i> ตารางนัดหมาย (ว่าง/เต็ม) <i class="fas fa-lock" style="margin-left:auto;font-size:10px;opacity:.75;"></i></a>

                <div class="nav-group-label">ผู้ป่วยใน (IPD)</div>

                <a href="{{ route('ipd.male') }}"
                    class="nav-item {{ request()->routeIs('ipd.male') ? 'active' : '' }}">
                    <i class="fas fa-male"></i> ผู้ป่วยใน IPD
                </a>
                <a
                    href="{{ route('ipd.disease-rank.index') }}"
                    class="nav-item {{ request()->routeIs('ipd.disease-rank.*') ? 'active' : '' }}">
                    <i class="fas fa-procedures"></i>
                    อันดับโรค IPD
                </a>
                <a
                    href="{{ route('ipd.death.index') }}"
                    class="nav-item {{ request()->routeIs('ipd.death.index') ? 'active' : '' }}">
                    <i class="fas fa-heart-broken"></i>
                    รายงานการเสียชีวิต IPD
                </a>

                <div class="nav-group-label">แลป (LAB)</div>
                <a
                    href="{{ route('lab.annual-order.index') }}"
                    class="nav-item {{ request()->routeIs('lab.annual-order.*') ? 'active' : '' }}">
                    <i class="fas fa-flask"></i>
                    รายงานการสั่ง Lab รายปี
                </a>
                <a
                    href="{{ route('lab.outlab.index') }}"
                    class="nav-item {{ request()->routeIs('lab.outlab.index') ? 'active' : '' }}">
                    <i class="fas fa-external-link-alt"></i>
                    รายงานยอดการสั่ง Lab นอก
                </a>

                <div class="nav-group-label">เภสัชกรรม (PHARMACY)</div>
                <a
                    href="{{ route('pharmacy.index') }}"
                    class="nav-item {{ request()->routeIs('pharmacy.*') ? 'active' : '' }}">
                    <i class="fas fa-pills"></i>
                    สรุปผลงานเภสัชกรรม
                </a>
                <div class="nav-group-label">สุขภาพประชากร</div>
                <a href="{{ route('le.dashboard') }}" class="nav-item {{ request()->routeIs('le.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-heart-pulse" aria-hidden="true"></i> อายุคาดเฉลี่ย (LE)
                </a>
                <div class="nav-group-label">พื้นที่ทำงาน</div>
                <a href="{{ route('workspace.index') }}" class="nav-item {{ request()->routeIs('workspace.*', 'login') ? 'active' : '' }}">
                    <i class="fas fa-lock" aria-hidden="true"></i> เข้าสู่พื้นที่ทำงาน
                </a>
                <div class="nav-group-label">พัฒนาบุคลากร</div>
                <a
                    href="{{ route('ln.dashboard.index') }}"
                    class="nav-item {{ request()->routeIs('ln.dashboard.*') ? 'active' : '' }}">
                    <i class="fas fa-graduation-cap"></i>

                    ผลการเรียน E-Learning
                </a>
            </nav>

            <div class="nav-system">
                <div class="nav-system-card">
                    <i class="fas fa-database"></i>
                    <div>
                        <div class="s1">ระบบข้อมูลพยาบาล</div>
                        <div class="s2">Hospital Dashboard System</div>
                    </div>
                </div>
            </div>
        </aside>

        <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

        {{-- ===== TOPBAR ===== --}}
        <header class="topbar" id="topbar">
            <div class="topbar-left">
                <span class="topbar-hamburger" id="hamburger">
                    <i class="fas fa-bars"></i>
                </span>
                <div class="topbar-title">
                    <i class="fas fa-database"></i>
                    ระบบข้อมูลพยาบาล โรงพยาบาลแม่วงก์
                </div>
            </div>
            <div class="topbar-right">
                <!-- <button class="topbar-btn" title="Dark mode" id="darkToggle">
                <i class="fas fa-moon"></i>
            </button>
            <button class="topbar-btn" title="แจ้งเตือน">
                <i class="fas fa-bell"></i>
                <span class="notif-dot">3</span>
            </button> -->
                <button class="topbar-btn" title="เต็มจอ" onclick="toggleFullscreen()">
                    <i class="fas fa-expand"></i>
                </button>
                <!-- <div class="topbar-user">
                <div class="topbar-user-avatar"><i class="fas fa-user" style="font-size:10px;"></i></div>
                {{ auth()->user()->name ?? 'ผู้ดูแลระบบ' }}
            </div> -->
            </div>
        </header>

        {{-- ===== MAIN ===== --}}
        <div class="main" id="mainContent">
            <div class="content">
                @yield('content')
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const loading = document.getElementById('globalPageLoading');
            if (!loading) return;
            function showPageLoading() {
                loading.classList.add('is-show');
                loading.setAttribute('aria-hidden', 'false');
                document.body.classList.add('is-page-loading');
            }
            function hidePageLoading() {
                loading.classList.remove('is-show');
                loading.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('is-page-loading');
            }
            window.showPageLoading = showPageLoading;
            window.hidePageLoading = hidePageLoading;
            window.addEventListener('pageshow', hidePageLoading);
            hidePageLoading();
            // Preserve native navigation, form validation and submit-button values.
            document.addEventListener('click', function(event) {
                const link = event.target.closest('a');
                if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ||
                    link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
                const href = link.getAttribute('href');
                if (!href || href.startsWith('#')) return;
                const url = new URL(link.href, location.href);
                if (url.origin !== location.origin || !/^https?:$/.test(url.protocol) ||
                    (url.pathname === location.pathname && url.search === location.search && url.hash)) return;
                queueMicrotask(function() { if (!event.defaultPrevented) showPageLoading(); });
            });
            document.addEventListener('submit', function(event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement) || (form.target && form.target !== '_self')) return;
                queueMicrotask(function() { if (!event.defaultPrevented) showPageLoading(); });
            });
        });
        // ---- Sidebar toggle: Desktop collapse + Mobile off-canvas ----
        (function() {
            const sidebar = document.getElementById('sidebar');
            const hamburger = document.getElementById('hamburger');
            const backdrop = document.getElementById('sidebarBackdrop');
            const mobileBreakpoint = window.matchMedia('(max-width: 768px)');

            if (!sidebar || !hamburger || !backdrop) {
                return;
            }

            function isMobile() {
                return mobileBreakpoint.matches;
            }

            function openMobileMenu() {
                sidebar.classList.remove('is-collapsed');
                sidebar.classList.add('is-mobile-open');
                backdrop.classList.add('is-show');
                document.body.classList.add('mobile-menu-open');
                hamburger.setAttribute('aria-expanded', 'true');
            }

            function closeMobileMenu() {
                sidebar.classList.remove('is-mobile-open');
                backdrop.classList.remove('is-show');
                document.body.classList.remove('mobile-menu-open');
                hamburger.setAttribute('aria-expanded', 'false');
            }

            function toggleDesktopSidebar() {
                const isCollapsed = sidebar.classList.toggle('is-collapsed');
                document.body.classList.toggle('sidebar-collapsed', isCollapsed);
                hamburger.setAttribute('aria-expanded', String(!isCollapsed));
            }

            hamburger.setAttribute('role', 'button');
            hamburger.setAttribute('tabindex', '0');
            hamburger.setAttribute('aria-label', 'เปิดหรือปิดเมนู');
            hamburger.setAttribute('aria-expanded', 'true');

            hamburger.addEventListener('click', function() {
                if (isMobile()) {
                    if (sidebar.classList.contains('is-mobile-open')) {
                        closeMobileMenu();
                    } else {
                        openMobileMenu();
                    }

                    return;
                }

                toggleDesktopSidebar();
            });

            hamburger.addEventListener('keydown', function(event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    hamburger.click();
                }
            });

            backdrop.addEventListener('click', closeMobileMenu);

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape' && isMobile()) {
                    closeMobileMenu();
                }
            });

            /*
             * เมื่อกดเมนูบนมือถือ ให้ปิด Sidebar ก่อนเริ่ม global page loading
             */
            sidebar.addEventListener('click', function(event) {
                const link = event.target.closest('a');

                if (link && isMobile()) {
                    closeMobileMenu();
                }
            });

            function syncLayoutByScreen() {
                if (isMobile()) {
                    /*
                     * ไม่ใช้สถานะ collapsed ของ Desktop บนมือถือ
                     * Sidebar จะเริ่มปิดแบบ Off-canvas ทุกครั้ง
                     */
                    sidebar.classList.remove('is-collapsed');
                    document.body.classList.remove('sidebar-collapsed');
                    closeMobileMenu();
                } else {
                    closeMobileMenu();
                }
            }

            mobileBreakpoint.addEventListener('change', syncLayoutByScreen);
            syncLayoutByScreen();
        })();

        // ---- Fullscreen ----
        function toggleFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen();
            } else {
                document.exitFullscreen();
            }
        }

        // ---- Live clock ----
        function updateClock() {
            const el = document.getElementById('live-clock');
            if (!el) return;
            const now = new Date();
            const day = now.getDate();
            const months = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
                'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'
            ];
            const year = now.getFullYear() + 543;
            const hh = String(now.getHours()).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const ss = String(now.getSeconds()).padStart(2, '0');
            el.textContent = `วันที่ ${day} ${months[now.getMonth()]} ${year} เวลา ${hh}:${mm}:${ss} น.`;
        }
        setInterval(updateClock, 1000);
        updateClock();
    </script>
    @stack('scripts')
   @include('components.thai-datepicker-global')
<script src="{{ asset('js/mis-responsive.js') }}?v=mobile-all-1" defer></script>
</body>

</html>
