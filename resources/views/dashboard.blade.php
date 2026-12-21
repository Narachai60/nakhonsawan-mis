@extends(!empty($dashboardPartial) ? 'layouts.dashboard-fragment' : 'layouts.app')

@push('styles')
<style>
    /* ===== PAGE HEADER CARD ===== */
    .page-header-card {
        background: #fff;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        padding: 12px 18px;
        display: flex;
        align-items: center;
        gap: 14px;
        margin-bottom: 12px;
    }

    .page-header-logo {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        border: 2px solid #1e4d8c;
        background: #eff6ff;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .page-header-logo i {
        font-size: 18px;
        color: #1e4d8c;
    }

    .page-header-name {
        font-size: 14px;
        font-weight: 700;
        color: #1e4d8c;
    }

    .page-header-divider {
        width: 3px;
        height: 30px;
        background: #1e4d8c;
        border-radius: 2px;
        margin: 0 4px;
    }

    .page-header-datetime {
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 13px;
        color: #374151;
        font-weight: 500;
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

    .year-label {
        font-size: 12px;
        color: #6b7280;
    }

    .year-input {
        border: 1px solid #d1d5db;
        border-radius: 6px;
        padding: 5px 10px;
        font-size: 13px;
        font-family: 'Sarabun', sans-serif;
        color: #374151;
        width: 160px;
    }

    .btn-green {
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

    .btn-green:hover {
        background: #008f46;
    }

    /* ===== TOP 3 STAT CARDS ===== */
    .top-stats {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 12px;
        margin-bottom: 12px;
    }

    .top-stat {
        background: #fff;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        padding: 14px 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .top-stat-label {
        font-size: 12px;
        color: #6b7280;
        margin-bottom: 4px;
    }

    .top-stat-value {
        font-size: 22px;
        font-weight: 700;
        color: #1e4d8c;
    }

    .top-stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        flex-shrink: 0;
    }

    .bg-blue-soft {
        background: #dbeafe;
        color: #1e4d8c;
    }

    .bg-green-soft {
        background: #d1fae5;
        color: #065f46;
    }

    .bg-orange-soft {
        background: #ffedd5;
        color: #9a3412;
    }


    /* ===== OPD WAITING TIME SUMMARY ===== */
    .waiting-time-summary {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 12px;
    }

    .waiting-time-card {
        position: relative;
        min-height: 118px;
        overflow: hidden;
        padding: 16px 18px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
    }

    .waiting-time-card::after {
        position: absolute;
        top: -30px;
        right: -22px;
        width: 88px;
        height: 88px;
        border-radius: 50%;
        background: #eff6ff;
        content: "";
    }

    .waiting-time-card>* {
        position: relative;
        z-index: 1;
    }

    .waiting-time-label {
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
    }

    .waiting-time-value {
        margin-top: 7px;
        color: #0f172a;
        font-size: 30px;
        font-weight: 800;
        letter-spacing: -.4px;
        line-height: 1;
    }

    .waiting-time-unit {
        margin-top: 7px;
        color: #64748b;
        font-size: 12px;
        font-weight: 600;
    }

    .waiting-time-footer {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 10px;
        color: #94a3b8;
        font-size: 11px;
        line-height: 1.4;
    }

    .waiting-time-live-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        flex: 0 0 auto;
        background: #10b981;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, .12);
    }

    .waiting-time-footer.is-loading .waiting-time-live-dot {
        background: #f59e0b;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, .12);
        animation: waitingTimePulse 1s infinite;
    }

    .waiting-time-footer.is-error .waiting-time-live-dot {
        background: #ef4444;
        box-shadow: 0 0 0 3px rgba(239, 68, 68, .12);
    }

    @keyframes waitingTimePulse {
        0% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.35);
        }

        100% {
            transform: scale(1);
        }
    }

    @media (max-width: 920px) {
        .waiting-time-summary {
            grid-template-columns: 1fr;
        }
    }

    /* ===== WARD + DONUT SECTION ===== */
    .ward-donut-section {
        display: grid;
        grid-template-columns: 1fr 300px;
        gap: 12px;
        margin-bottom: 12px;
    }

    /* Ward Card (single definition) */
    .ward-card {
        background: #fff;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        padding: 18px 20px;
        width: 100%;
        box-sizing: border-box;
    }

    .ward-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
    }

    .ward-title {
        margin: 0;
        font-size: 14px;
        font-weight: 600;
        color: #1f2937;
    }

    .occupancy-badge {
        font-size: 12px;
        padding: 3px 10px;
        border-radius: 20px;
        color: #fff;
        font-weight: 700;
    }

    .bg-primary {
        background: #3b82f6;
    }

    .bg-danger {
        background: #ef4444;
    }

    .main-stat {
        margin-bottom: 6px;
    }

    .stat-value {
        font-size: 32px;
        font-weight: 700;
        color: #111827;
    }

    .stat-label {
        font-size: 13px;
        color: #6b7280;
        margin-left: 4px;
    }

    .ward-bar-track {
        height: 8px;
        background: #f3f4f6;
        border-radius: 4px;
        overflow: hidden;
        margin-bottom: 16px;
    }

    .ward-bar-fill {
        height: 100%;
        background: linear-gradient(90deg, #3b82f6, #60a5fa);
        transition: width 0.3s ease;
    }

    /* Gender section inside ward card */
    .gender-grid {
        display: flex;
        gap: 24px;
        border-top: 1px solid #f3f4f6;
        padding-top: 14px;
    }

    .gender-item {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .gender-info {
        display: flex;
        flex-direction: column;
    }

    .gender-label {
        font-size: 12px;
        color: #6b7280;
    }

    .gender-value {
        font-size: 28px;
        font-weight: 700;
        color: #374151;
        line-height: 1.2;
    }

    .gender-icon {
        font-size: 32px;
        line-height: 1;
    }

    /* Pyramid card */
    .pyramid-card {
        background: #fff;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        padding: 18px 20px;
        margin-top: 12px;
    }

    .pyramid-card-title {
        font-size: 13px;
        font-weight: 600;
        color: #1a202c;
        margin-bottom: 4px;
    }

    .pyramid-card-meta {
        font-size: 12px;
        color: #6b7280;
        margin-bottom: 10px;
    }

    #pyramidChart {
        width: 100%;
        height: 380px;
    }

    /* ===== LEFT COLUMN: Ward + Pyramid stacked ===== */
    .ward-left-col {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    /* ===== DONUT CARD ===== */
    .donut-card {
        background: #fff;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        padding: 16px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
    }

    .donut-legend {
        width: 100%;
        margin-top: 10px;
    }

    .donut-legend-row {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 6px 0;
        border-bottom: 1px solid #f1f5f9;
        font-size: 12px;
    }

    .donut-legend-row:last-child {
        border-bottom: none;
    }

    .donut-dot {
        width: 11px;
        height: 11px;
        border-radius: 50%;
        flex-shrink: 0;
    }

    .donut-label {
        flex: 1;
        color: #374151;
    }

    .donut-count {
        color: #1e4d8c;
        font-weight: 600;
        white-space: nowrap;
    }

    /* ===== DISEASE TABLES ===== */
    .disease-section {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }

    .disease-card {
        background: #fff;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        overflow: hidden;
    }

    .disease-card-header {
        padding: 11px 16px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 6px;
    }

    .disease-card-title {
        font-size: 13px;
        font-weight: 600;
        color: #1e4d8c;
    }

    .dt-controls {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        color: #6b7280;
    }

    .dt-select {
        border: 1px solid #d1d5db;
        border-radius: 4px;
        padding: 3px 6px;
        font-size: 12px;
        font-family: 'Sarabun', sans-serif;
    }

    .dt-search-input {
        border: 1px solid #d1d5db;
        border-radius: 4px;
        padding: 3px 8px;
        font-size: 12px;
        font-family: 'Sarabun', sans-serif;
        width: 130px;
        color: #374151;
    }

    .disease-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
    }

    .disease-table th {
        padding: 8px 14px;
        background: #f8fafc;
        color: #6b7280;
        font-weight: 600;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
        font-size: 11px;
    }

    .disease-table th:last-child {
        text-align: right;
    }

    .disease-table td {
        padding: 8px 14px;
        color: #374151;
        border-bottom: 1px solid #f1f5f9;
    }

    .disease-table td:last-child {
        text-align: right;
        font-weight: 600;
        color: #1e4d8c;
    }

    .disease-table tr:last-child td {
        border-bottom: none;
    }

    .disease-table tbody tr:hover td {
        background: #f8fafc;
    }

    .disease-table tbody tr:nth-child(odd) td {
        background: #fafbfc;
    }

    .disease-table tbody tr:nth-child(odd):hover td {
        background: #f1f5f9;
    }


    /* ===== REFER SUMMARY ===== */
    .refer-summary-card {
        margin-bottom: 12px;
        overflow: hidden;
        border: 1px solid #dbeafe;
        border-radius: 10px;
        background: #ffffff;
    }

    .refer-summary-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 13px 18px;
        border-bottom: 1px solid #dbeafe;
        background: #f8fbff;
    }

    .refer-summary-heading {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .refer-summary-icon {
        width: 34px;
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        border-radius: 9px;
        background: #e0ecff;
        color: #1d4ed8;
    }

    .refer-summary-title {
        margin: 0;
        color: #1f2937;
        font-size: 14px;
        font-weight: 750;
    }

    .refer-summary-subtitle {
        margin-top: 2px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .refer-summary-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 10px;
        border: 1px solid #bfdbfe;
        border-radius: 8px;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
    }

    .refer-summary-link:hover {
        background: #eff6ff;
        color: #1e40af;
        text-decoration: none;
    }

    .refer-summary-stats {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 10px;
        padding: 14px;
    }

    .refer-summary-stat {
        position: relative;
        min-height: 96px;
        overflow: hidden;
        padding: 13px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #ffffff;
    }

    .refer-summary-stat::after {
        position: absolute;
        top: -24px;
        right: -24px;
        width: 70px;
        height: 70px;
        border-radius: 50%;
        background: #f1f5f9;
        content: "";
    }

    .refer-summary-stat.refer-out::after {
        background: #dbeafe;
    }

    .refer-summary-stat.refer-in::after {
        background: #dcfce7;
    }

    .refer-summary-stat.refer-back::after {
        background: #ede9fe;
    }

    .refer-summary-stat.refer-back .refer-summary-stat-value {
        color: #6d28d9;
    }

    .refer-summary-stat-label,
    .refer-summary-stat-value,
    .refer-summary-stat-unit {
        position: relative;
        z-index: 1;
    }

    .refer-summary-stat-label {
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.45;
    }

    .refer-summary-stat-value {
        margin-top: 8px;
        color: #0f172a;
        font-size: 27px;
        font-weight: 800;
        line-height: 1;
    }

    .refer-summary-stat-unit {
        margin-top: 6px;
        color: #64748b;
        font-size: 11px;
        font-weight: 600;
    }

    .refer-summary-ranking-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        padding: 0 14px 14px;
    }

    .refer-summary-ranking {
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        overflow: hidden;
    }

    .refer-summary-ranking-title {
        padding: 10px 12px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-size: 12px;
        font-weight: 750;
    }

    .refer-summary-ranking-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 12px;
        border-bottom: 1px solid #f1f5f9;
        color: #475569;
        font-size: 12px;
    }

    .refer-summary-ranking-row:last-child {
        border-bottom: 0;
    }

    .refer-summary-hospital-code,
    .refer-summary-type-code {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 3px 7px;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 11px;
        font-weight: 800;
        white-space: nowrap;
    }

    .refer-summary-type-code {
        background: #f3e8ff;
        color: #7e22ce;
    }

    .refer-summary-count {
        color: #0f172a;
        font-size: 13px;
        font-weight: 800;
        white-space: nowrap;
    }

    .refer-summary-empty {
        padding: 14px;
        color: #94a3b8;
        font-size: 12px;
    }

    .refer-summary-warning {
        margin: 0 14px 14px;
        padding: 10px 12px;
        border: 1px solid #fde68a;
        border-radius: 8px;
        background: #fffbeb;
        color: #92400e;
        font-size: 12px;
        line-height: 1.5;
    }

    @media (max-width: 1250px) {
        .refer-summary-stats {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 980px) {
        .refer-summary-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .refer-summary-ranking-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 560px) {
        .refer-summary-header {
            align-items: flex-start;
            flex-direction: column;
        }

        .refer-summary-stats {
            grid-template-columns: 1fr;
        }
    }

    /* ===== CURRENT DEPARTMENT BLOCKS ===== */
    .current-department-card {
        margin-bottom: 12px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
    }

    .current-department-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 13px 18px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fbff;
    }

    .current-department-heading {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .current-department-heading-icon {
        width: 34px;
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        border-radius: 9px;
        background: #dbeafe;
        color: #1e4d8c;
    }

    .current-department-title {
        margin: 0;
        color: #1f2937;
        font-size: 14px;
        font-weight: 700;
    }

    .current-department-subtitle {
        margin-top: 2px;
        color: #6b7280;
        font-size: 12px;
    }

    .current-department-total {
        flex-shrink: 0;
        text-align: right;
    }

    .current-department-total-label {
        color: #6b7280;
        font-size: 11px;
    }

    .current-department-total-value {
        margin-top: 2px;
        color: #1e4d8c;
        font-size: 20px;
        font-weight: 800;
        line-height: 1;
    }

    .current-department-total-value span {
        margin-left: 3px;
        color: #64748b;
        font-size: 12px;
        font-weight: 600;
    }

    /* The dashboard lives in a flex item beside the fixed sidebar. */
    #mainContent {min-width:0;}
    #mainContent>.content {min-width:0;max-width:100%;box-sizing:border-box;}
    #currentDepartmentMap {width:100%;max-width:100%;min-width:0;box-sizing:border-box;}
    #currentDepartmentMap .mf-toolbar,#currentDepartmentMap .mf-3d-controls,
    #currentDepartmentMap .mf-3d-wrap,#currentDepartmentMap .mf-3d-stage,
    #currentDepartmentMap .mf-room-directory,#currentDepartmentMap .mf-room-cards,
    #currentDepartmentMap .mf-visit-tools {width:100%;max-width:100%;min-width:0;box-sizing:border-box;}
    .mf-toolbar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:12px 18px; border-bottom:1px solid #e2e8f0; }
    .mf-toolbar-note {margin:0;color:#64748b;font-size:12px;}
    .mf-toolbar-note strong {color:#1e4d8c;}
    .mf-pause {flex:0 0 auto;min-height:44px;padding:8px 14px;border:1px solid #cbd5e1;border-radius:9px;background:white;color:#1e4d8c;font:inherit;font-size:12px;cursor:pointer;}
    .mf-pause:hover {background:#eff6ff;}
    .mf-pause:focus-visible, .mf-3d-controls select:focus-visible {outline:3px solid #2563eb;outline-offset:2px;}
    #currentDepartmentMap [hidden] {display:none !important;}
    .mf-3d-wrap {position:relative; background:#edf4f6;}
    .mf-3d-stage {height:640px;min-width:0;overflow:hidden;}
    .mf-3d-stage canvas {display:block;width:100%;height:100%;touch-action:none;cursor:grab;}
    .mf-3d-stage canvas:active {cursor:grabbing;}
    .mf-3d-controls {display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:12px 18px;background:#f7fafb;border-bottom:1px solid #e2e8f0;}
    .mf-3d-controls label {font-size:12px;color:#486581;}
    .mf-3d-controls select {width:240px;max-width:100%;min-width:0;min-height:44px;padding:8px 10px;color:#244966;border:1px solid #cbd9e2;border-radius:8px;background:white;font:inherit;font-size:12px;}
    .mf-3d-controls .mf-zoom {font-size:18px;width:44px;padding:5px;}
    .mf-3d-controls .mf-controls-spacer {flex:1;}
    .mf-3d-hint {position:absolute;bottom:12px;left:16px;right:16px;pointer-events:none;font-size:11px;color:#567082;text-align:center;}
    .mf-3d-hint span {display:inline-block;background:#fffffff2;padding:7px 12px;border-radius:20px;border:1px solid #dce7ec;}
    .mf-service-list {padding:12px 18px;color:#486581;font-size:12px;border-top:1px solid #dce6ed;}
    .mf-service-list summary {cursor:pointer;min-height:32px;line-height:32px;font-weight:700;}
    .current-department-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px;padding:8px 0;}
    .mf-room {padding:10px;border:1px solid #e2e8f0;border-radius:8px;background:#fff;min-width:0;}
    .mf-room-label {display:flex;justify-content:space-between;gap:10px;}
    .mf-room-heading {min-width:0;}
    .mf-room-code {font-size:10px;color:#69829b;}
    .mf-room-name {font-size:13px;margin:3px 0;line-height:1.5;overflow-wrap:anywhere;}
    .mf-room-count {display:flex;align-items:baseline;gap:4px;color:#1e4d8c;flex-shrink:0;}
    .mf-room-count strong {font-size:20px;}
    .mf-room-count span {font-size:10px;}
    .mf-room-density {font-size:10px;color:#64748b;}
    .mf-empty {grid-column:1/-1;padding:25px;text-align:center;color:#64748b;}
    .mf-legend {display:flex;flex-wrap:wrap;gap:8px 18px;padding:12px 18px;border-top:1px solid #e2e8f0;color:#64748b;font-size:11px;}
    .mf-legend span {display:inline-flex;gap:6px;align-items:center;}
    .mf-legend i {width:7px;height:7px;background:var(--dot);border-radius:50%;}
    #department3dError {margin:0;padding:14px 18px;color:#805c22;background:#fffbeb;font-size:12px;}
    @media(max-width:768px) {
        .mf-3d-stage {height:500px;}
        .mf-3d-controls {padding:10px;gap:6px;}
        .mf-3d-controls select {flex:1;min-width:130px;width:160px;}
        .mf-3d-controls .mf-controls-spacer {display:none;}
        .mf-3d-controls label {flex-basis:100%;}
        .mf-toolbar {padding:10px 14px;}
        .mf-toolbar-note {flex:1 1 190px;}
        .current-department-grid {grid-template-columns:1fr;}
    }
    @media(prefers-reduced-motion:reduce) {#currentDepartmentMap .current-department-live-dot{animation:none;}}

    .mf-3d-stage {position:relative;height:700px;}
    .mf-room-signs {position:absolute;inset:0;overflow:hidden;pointer-events:none;}
    .mf-room-directory {padding:12px 18px;background:#f8fbfd;border-top:1px solid #dce7ed;min-width:0;}
    .mf-room-directory>p {margin:0 0 8px;font-size:12px;color:#486581;}
    .mf-room-cards {display:flex;gap:10px;overflow-x:auto;overscroll-behavior-x:contain;padding:3px 3px 10px;scroll-snap-type:x proximity;}
    .mf-room-sign {position:relative;flex:0 0 170px;width:170px;scroll-snap-align:start;padding:8px 10px;border:1px solid #cbdce5;border-top:4px solid var(--room-accent);border-radius:10px;background:#fff;text-align:left;font:inherit;color:#244966;cursor:pointer;}
    .mf-room-marker {position:absolute;top:0;left:0;pointer-events:auto;box-sizing:border-box;min-width:44px;max-width:160px;height:30px;padding:3px 6px;border:1px solid var(--room-accent);border-radius:6px;background:#fffffff2;color:#244966;font:700 13px Tahoma,sans-serif;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .mf-room-sign.is-selected,.mf-room-marker.is-selected {background:#eaf5ff;border-color:#2563eb;}
    .mf-room-sign:focus-visible,.mf-room-marker:focus-visible {outline:3px solid #2563eb;outline-offset:1px;}
    .mf-exit-sign {font-size:15px;font-weight:700;color:#087f78;text-align:center;}
    .mf-sign-code {font-size:10px;color:#64748b;}
    .mf-sign-name {display:block;font-size:14px;line-height:1.35;overflow-wrap:anywhere;}
    .mf-sign-count {display:block;font-size:27px;font-weight:800;line-height:1.3;color:#1e4d8c;}
    .mf-sign-wait {display:block;font-size:11px;line-height:1.4;}
    .mf-visit-tools {padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#f8fbfd;border-top:1px solid #dce7ed;}
    .mf-visit-tools input,.mf-visit-tools select {border:1px solid #cbd9e2;border-radius:8px;padding:10px;min-height:44px;max-width:100%;font:inherit;font-size:13px;background:white;color:#244966;}
    .mf-visit-tools input {width:180px;}
    .mf-visit-tools select {flex:1;min-width:180px;}
    #visitMapCount {font-size:12px;color:#486581;}
    #visitDetail {position:fixed;z-index:2000;top:90px;right:20px;width:min(460px,calc(100vw - 24px));max-height:calc(100vh - 110px);overflow:auto;margin:0;padding:20px;border:1px solid #b9d8e5;border-radius:14px;background:#f8fcff;color:#234763;box-shadow:0 14px 50px #173c6533;}
    .mf-detail-header {display:flex;justify-content:space-between;align-items:flex-start;gap:12px;}
    #visitDetailTitle {margin:0;font-size:23px;color:#1e4d8c;}
    #visitCurrentRoom {margin:4px 0;font-size:18px;}
    #visitStatus {font-size:13px;color:#087f78;}
    .mf-detail-stats {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:18px 0;}
    .mf-detail-stats div {padding:12px;border:1px solid #e0eaf0;border-radius:10px;background:white;}
    .mf-detail-stats dt {font-size:12px;color:#698295;}
    .mf-detail-stats dd {margin:7px 0 0;font-size:18px;font-weight:700;}
    #visitAverageSample,#visitDetailSnapshot {font-size:12px;color:#607f90;}
    #visitTimeline {padding-left:22px;line-height:1.7;font-size:13px;}
    #visitTimeline li {padding:6px 0;}
    #visitTimeline span {display:block;color:#607f90;}
    @media(max-width:768px){.mf-3d-stage{height:560px;}.mf-room-directory{padding:10px;}.mf-room-sign{flex-basis:160px;width:160px;}.mf-detail-stats{grid-template-columns:repeat(2,minmax(0,1fr));}.mf-visit-tools input{width:100%;}.mf-visit-tools select{width:100%;}#visitDetail{top:auto;bottom:10px;right:12px;max-height:70vh;padding:14px;}}

    .current-department-footnote {
        padding: 0 18px 14px;
        color: #94a3b8;
        font-size: 11px;
        line-height: 1.5;
    }


    .current-department-live-status {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        margin-top: 6px;
        color: #64748b;
        font-size: 11px;
        line-height: 1.4;
    }

    .current-department-live-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #10b981;
        box-shadow: 0 0 0 4px rgba(16, 185, 129, .12);
    }

    .current-department-live-status.is-loading .current-department-live-dot {
        background: #f59e0b;
        box-shadow: 0 0 0 4px rgba(245, 158, 11, .12);
        animation: currentDepartmentPulse 1s infinite;
    }

    .current-department-live-status.is-error .current-department-live-dot {
        background: #ef4444;
        box-shadow: 0 0 0 4px rgba(239, 68, 68, .12);
    }

    @keyframes currentDepartmentPulse {
        0% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.35);
        }

        100% {
            transform: scale(1);
        }
    }

    @media (max-width: 768px) {
        .current-department-header {
            align-items: flex-start;
            flex-direction: column;
        }

        .current-department-total {
            text-align: left;
        }

    }


    /* Admit Today Card */
    .admit-today-card {
        position: relative;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 14px;

        padding: 18px;
        overflow: hidden;
        border: 1px solid #dbeafe;
        border-radius: 18px;
        background: linear-gradient(135deg, #9edcf5 0%, #ffffff 100%);
        box-shadow: 0 10px 24px rgba(37, 99, 235, 0.08);
    }

    .admit-today-card::after {
        content: "";
        position: absolute;
        top: -38px;
        right: -35px;
        width: 118px;
        height: 118px;
        border-radius: 50%;
        background: rgba(37, 99, 235, 0.08);
    }

    .admit-today-icon {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        border-radius: 15px;
        background: #2563eb;
        color: #ffffff;
        font-size: 21px;
        box-shadow: 0 8px 16px rgba(37, 99, 235, 0.22);
    }

    .admit-today-content {
        position: relative;
        z-index: 1;
        min-width: 0;
        flex: 1 1 140px;
        overflow-wrap: anywhere;
        display: flex;
        flex-direction: column;
    }

    .admit-today-label {
        color: #1e3a8a;
        font-size: 13px;
        font-weight: 800;
    }

    .admit-today-value-wrap {
        display: flex;
        align-items: baseline;
        gap: 6px;
        margin-top: 2px;
    }

    .admit-today-value {
        color: #0f172a;
        font-size: 31px;
        line-height: 1;
        font-weight: 900;
    }

    .admit-today-unit {
        color: #475569;
        font-size: 13px;
        font-weight: 700;
    }

    .admit-today-subtitle {
        margin-top: 5px;
        color: #64748b;
        font-size: 11px;
        line-height: 1.4;
    }

    .admit-today-badge {
        position: relative;
        z-index: 1;
        flex: 0 0 auto;
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 8px;
        border: 1px solid #bfdbfe;
        border-radius: 999px;
        background: #ffffff;
        color: #2563eb;
        font-size: 10px;
        font-weight: 800;
    }

    @media (max-width: 576px) {
        .admit-today-card {
            padding: 15px;
            gap: 12px;
        }

        .admit-today-icon {
            width: 43px;
            height: 43px;
            flex-basis: 43px;
            font-size: 18px;
        }

        .admit-today-value {
            font-size: 27px;
        }

        .admit-today-badge {
            position: static;
            margin-left: auto;
            align-self: flex-start;
        }

        .admit-today-subtitle {
            max-width: 185px;
        }
    }
    /* Dashboard responsive layout: keep every section within its actual available width. */
    .top-stats {grid-template-columns:repeat(3,minmax(0,1fr));}
    .ward-donut-section {grid-template-columns:minmax(0,1fr) 300px;}
    .disease-section {grid-template-columns:repeat(2,minmax(0,1fr));}
    .top-stats>*,.waiting-time-summary>*,.ward-donut-section>*,.disease-section>*,
    .refer-summary-stats>*,.refer-summary-heading,.top-stat>div:first-child {min-width:0;}
    .top-stat {gap:12px;}
    .top-stat-icon {flex-shrink:0;}
    .page-header-name,.page-header-datetime,.refer-summary-title,.refer-summary-subtitle,
    .current-department-title,.waiting-time-footer,.disease-card-title {overflow-wrap:anywhere;}
    .dt-controls {flex-wrap:wrap;max-width:100%;}
    .dt-search-input {max-width:100%;min-width:0;}
    .disease-table {table-layout:fixed;}
    .disease-table th:first-child {width:22%;}
    .disease-table th:last-child {width:23%;}
    .disease-table td {overflow-wrap:anywhere;}
    .gender-grid,.ward-header {flex-wrap:wrap;gap:12px;}
    .donut-card svg {max-width:100%;height:auto;flex-shrink:0;}
    @media(max-width:1100px) {
        .ward-donut-section,.disease-section {grid-template-columns:minmax(0,1fr);}
        .page-header-card {flex-wrap:wrap;}
        .page-header-datetime {min-width:0;}
    }
    @media(max-width:768px) {
        .top-stats,.waiting-time-summary {grid-template-columns:minmax(0,1fr);gap:10px;}
        .page-header-card {padding:12px;gap:10px;align-items:center;}
        .page-header-name {flex:1;min-width:0;font-size:14px;}
        .page-header-datetime {width:100%;flex-basis:100%;font-size:12px;line-height:1.6;}
        .page-header-divider {display:none;}
        .top-stat,.ward-card,.admit-today-card,.donut-card {padding:14px;}
        .top-stat-icon {width:44px;height:44px;}
        .refer-summary-header {flex-wrap:wrap;padding:12px;gap:10px;}
        .refer-summary-heading {flex:1 1 220px;}
        .refer-summary-link {min-height:44px;}
        .disease-card-header {padding:12px;align-items:stretch;}
        .disease-card-title {width:100%;line-height:1.6;}
        .dt-controls {width:100%;gap:6px;}
        .dt-select,.dt-search-input {min-height:44px;font-size:16px;}
        .dt-search-input {flex:1 1 130px;width:auto;}
        .disease-table th,.disease-table td {padding:9px 7px;}
        .disease-table th:first-child {width:20%;}
        .disease-table th:last-child {width:25%;}
        .mf-3d-stage {height:420px;height:clamp(320px,58svh,480px);}
        .mf-3d-controls select {flex:1 1 100%;width:100%;font-size:16px;}
        .mf-visit-tools input,.mf-visit-tools select {min-width:0;width:100%;flex-basis:100%;font-size:16px;}
        .mf-3d-hint {left:8px;right:8px;bottom:8px;}
        .mf-3d-hint span {border-radius:8px;padding:5px 8px;}
        .mf-room-marker {min-height:30px;}
        .mf-room-cards {scroll-padding-inline:3px;}
        #visitDetail {max-height:70svh;}
    }
    @media(max-width:380px) {
        .refer-summary-stats {padding:10px;gap:8px;}
        .mf-toolbar,.mf-visit-tools {padding:10px;}
        .mf-pause {padding-inline:10px;}
        .mf-detail-stats {grid-template-columns:minmax(0,1fr);}
    }

.mf-selected-patient{position:absolute;z-index:8;pointer-events:none;transform:translate(-50%,-100%);max-width:150px;white-space:nowrap;background:#056c85;color:white;border:2px solid white;border-radius:8px;padding:5px 9px;font:700 13px Tahoma,sans-serif;box-shadow:0 3px 12px #17466444}
.mf-patient-meta{margin:10px 0;color:#385b72;font-size:15px}
.mf-detail-section-title{margin:18px 0 8px;font-size:15px;color:#1e4d8c}
.mf-detail-note{font-size:12px;color:#607080;line-height:1.6;margin:8px 0}
.mf-visit-clocks{margin-top:12px}.mf-visit-clocks>div{background:#e5f5f6!important}
.mf-visit-journey{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;counter-reset:stage}
.mf-visit-journey li{min-width:0;border:1px solid #d5e1e8;border-radius:8px;padding:9px;background:#f0f4f7;color:#61798b;counter-increment:stage}
.mf-visit-journey strong{display:block;font-size:13px}.mf-visit-journey strong::before{content:counter(stage) '. ';}
.mf-visit-journey span{display:block;line-height:1.6;font-size:11px;margin-top:5px;overflow-wrap:anywhere}
.mf-visit-journey .is-current{border:2px solid #087f94;background:#def6f8;color:#075e71;box-shadow:0 0 0 2px #0aa7b51c}
.mf-visit-journey .is-done{background:#e4f4eb;color:#216043}.mf-visit-journey .is-recorded:not(.is-current){background:#ecf2ff;color:#365782}
.mf-vital-grid>div{min-width:0}.mf-vital-grid dd{font-size:17px;overflow-wrap:anywhere}.mf-vital-grid span{font-size:12px;color:#426579}
#visitDetail{overscroll-behavior:contain}#visitDetailClose{min-height:44px;flex-shrink:0}#visitDetail h4{overflow-wrap:anywhere}
@media(max-width:768px){#visitDetail{max-height:60svh}.mf-visit-journey{grid-template-columns:repeat(2,minmax(0,1fr))}}

</style>
<link rel="stylesheet" href="{{ asset('css/hospital-flow.css') }}?v=home-ward-1">
<link rel="stylesheet" href="{{ asset('css/dashboard-ward-summary.css') }}?v=occupancy-2">
@endpush

@section('content')

{{-- ===== PAGE HEADER CARD ===== --}}
<div class="page-header-card">
    <div class="page-header-logo">
        <i class="fas fa-shield-alt"></i>
    </div>
    <span class="page-header-name">MIS Dashboard Maewong Hospital</span>
    <div class="page-header-divider"></div>
    <div class="page-header-datetime">
        <i class="fas fa-calendar-alt"></i>
        <div>
            <span id="live-date"></span>
            <span id="live-time"></span>
        </div>
    </div>
    <!-- <div class="page-header-right">
        <span class="year-label">ปีงบประมาณ</span>
        <input type="text" class="year-input"
               placeholder="กรอกปีงบประมาณ Ex.2567"
               value="{{ $fiscalYear ?? '' }}"
               id="fiscal-year-input">
        <button class="btn-green" onclick="reloadWithYear()">ค้นหา</button>
    </div> -->
</div>

{{-- ===== TOP 3 SUMMARY STATS ===== --}}
<div class="top-stats">
    <div class="top-stat">
        <div>
            <div class="top-stat-label">จำนวนผู้มารับบริการ ผู้ป่วยนอก วันนี้</div>
            <div class="top-stat-value">OPD : {{ number_format($stats['opd_today'] ?? 181) }} คน</div>
        </div>
        <div class="top-stat-icon bg-blue-soft">
            <i class="fas fa-user-friends"></i>
        </div>
    </div>
    <div class="top-stat">
        <div>
            <div class="top-stat-label">จำนวนผู้มารับบริการ ผู้ป่วย NCD วันนี้</div>
            <div class="top-stat-value">NCD : {{ number_format($stats['ncd_today'] ?? 41) }} คน</div>
        </div>
        <div class="top-stat-icon bg-green-soft">
            <i class="fas fa-heartbeat"></i>
        </div>
    </div>
    <div class="top-stat">
        <div>
            <div class="top-stat-label">จำนวนผู้มารับบริการ ผู้ป่วยอุบัติเหตุฉุกเฉิน วันนี้</div>
            <div class="top-stat-value">ER : {{ number_format($stats['er_today'] ?? 15) }} คน</div>
        </div>
        <div class="top-stat-icon bg-orange-soft">
            <i class="fas fa-ambulance"></i>
        </div>
    </div>
</div>

{{-- ===== OPD WAITING TIME SUMMARY ===== --}}
<div class="waiting-time-summary">
    <div class="waiting-time-card">
        <div class="waiting-time-label">รอซักประวัติเฉลี่ย</div>
        <div id="waitingTimeScreenValue" class="waiting-time-value">-</div>
        <div class="waiting-time-unit">นาที</div>
    </div>

    <div class="waiting-time-card">
        <div class="waiting-time-label">รอตรวจเฉลี่ย</div>
        <div id="waitingTimeDoctorValue" class="waiting-time-value">-</div>
        <div class="waiting-time-unit">นาที</div>
    </div>

    <div class="waiting-time-card">
        <div class="waiting-time-label">รอรับยาเฉลี่ย</div>
        <div id="waitingTimeRxValue" class="waiting-time-value">-</div>
        <div class="waiting-time-unit">นาที</div>

        <div id="waitingTimeStatus" class="waiting-time-footer">
            <span class="waiting-time-live-dot"></span>
            <span id="waitingTimeStatusText">
                กำลังโหลดข้อมูลระยะเวลารอคอย...
            </span>
        </div>
    </div>
</div>

{{-- ===== REFER SUMMARY ===== --}}
@php
$referSummary = $referSummary ?? [];
$referAvailable = (bool) ($referSummary['available'] ?? true);
$referOutTop = $referSummary['top_out_destinations'] ?? [];
$referInTop = $referSummary['top_in_sources'] ?? [];
$referBackTop = $referSummary['top_back_sources'] ?? [];
$referBackAvailable = (bool) ($referSummary['back_available'] ?? true);
$referBackMessage = $referSummary['back_message'] ?? null;
@endphp



@include('components.hospital-flow')
        <div class="refer-summary-card">
            <div class="refer-summary-header">
                <div class="refer-summary-heading">
                    <div class="refer-summary-icon">
                        <i class="fas fa-exchange-alt"></i>
                    </div>

                    <div>
                        <h3 class="refer-summary-title">ข้อมูลการรีเฟอร์</h3>

                        <div class="refer-summary-subtitle">
                            สรุป Refer Out, Refer In และ Refer Back โดยแสดงข้อมูลเชิงสถิติ ไม่มีข้อมูลผู้ป่วยรายบุคคล
                        </div>
                    </div>
                </div>

                <a class="refer-summary-link" href="{{ route('refer.index') }}">
                    <i class="fas fa-chart-line"></i>
                    ดูรายงานรีเฟอร์
                </a>
            </div>

            <div class="refer-summary-stats">
                <div class="refer-summary-stat refer-out">
                    <div class="refer-summary-stat-label">ส่งต่อออกวันนี้</div>
                    <div class="refer-summary-stat-value">
                        {{ number_format((int) ($referSummary['out_today'] ?? 0)) }}
                    </div>
                    <div class="refer-summary-stat-unit">รายการ Refer Out</div>
                </div>

                <div class="refer-summary-stat refer-in">
                    <div class="refer-summary-stat-label">รับส่งต่อวันนี้</div>
                    <div class="refer-summary-stat-value">
                        {{ number_format((int) ($referSummary['in_today'] ?? 0)) }}
                    </div>
                    <div class="refer-summary-stat-unit">รายการ Refer In</div>
                </div>

                <div class="refer-summary-stat refer-back">
                    <div class="refer-summary-stat-label">Refer Back วันนี้</div>
                    <div class="refer-summary-stat-value">
                        {{ number_format((int) ($referSummary['back_today'] ?? 0)) }}
                    </div>
                    <div class="refer-summary-stat-unit">รายการ Refer Back</div>
                </div>

                <div class="refer-summary-stat refer-out">
                    <div class="refer-summary-stat-label">
                        ส่งต่อออก ปีงบประมาณ {{ $fiscalYear ?? '-' }}
                    </div>
                    <div class="refer-summary-stat-value">
                        {{ number_format((int) ($referSummary['out_fiscal'] ?? 0)) }}
                    </div>
                    <div class="refer-summary-stat-unit">รายการสะสม</div>
                </div>

                <div class="refer-summary-stat refer-in">
                    <div class="refer-summary-stat-label">
                        รับส่งต่อ ปีงบประมาณ {{ $fiscalYear ?? '-' }}
                    </div>
                    <div class="refer-summary-stat-value">
                        {{ number_format((int) ($referSummary['in_fiscal'] ?? 0)) }}
                    </div>
                    <div class="refer-summary-stat-unit">รายการสะสม</div>
                </div>

                <div class="refer-summary-stat refer-back">
                    <div class="refer-summary-stat-label">
                        Refer Back ปีงบประมาณ {{ $fiscalYear ?? '-' }}
                    </div>
                    <div class="refer-summary-stat-value">
                        {{ number_format((int) ($referSummary['back_fiscal'] ?? 0)) }}
                    </div>
                    <div class="refer-summary-stat-unit">รายการสะสม</div>
                </div>
            </div>

            @if(!$referAvailable)
            <div class="refer-summary-warning">
                {{ $referSummary['message'] ?? 'ไม่สามารถโหลดข้อมูลรีเฟอร์ได้' }}
            </div>
            @endif

            @if(!$referBackAvailable)
            <div class="refer-summary-warning">
                {{ $referBackMessage ?? 'ไม่สามารถโหลดข้อมูล Refer Back ได้' }}
            </div>
            @endif

            <div class="refer-summary-ranking-grid">
                <div class="refer-summary-ranking">
                    <div class="refer-summary-ranking-title">
                        5 อันดับปลายทาง Refer Out ปีงบประมาณ
                    </div>

                    @forelse($referOutTop as $row)
                    <div class="refer-summary-ranking-row">
                        <span style="display: flex; align-items: center; gap: 7px; min-width: 0;">
                            <span class="refer-summary-hospital-code">
                                {{ $row['hospital_code'] ?? '-' }}
                            </span>

                            <span
                                title="{{ $row['hospital_name'] ?? '-' }}"
                                style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                {{ $row['hospital_name'] ?? '-' }}
                            </span>
                        </span>

                        <span class="refer-summary-count">
                            {{ number_format((int) ($row['total'] ?? 0)) }} รายการ
                        </span>
                    </div>
                    @empty
                    <div class="refer-summary-empty">
                        ยังไม่มีข้อมูลปลายทาง Refer Out
                    </div>
                    @endforelse
                </div>

                <div class="refer-summary-ranking">
                    <div class="refer-summary-ranking-title">
                        5 อันดับต้นทาง Refer In ปีงบประมาณ
                    </div>

                    @forelse($referInTop as $row)
                    <div class="refer-summary-ranking-row">
                        <span style="display: flex; align-items: center; gap: 7px; min-width: 0;">
                            <span class="refer-summary-hospital-code">
                                {{ $row['hospital_code'] ?? '-' }}
                            </span>

                            <span
                                title="{{ $row['hospital_name'] ?? '-' }}"
                                style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                {{ $row['hospital_name'] ?? '-' }}
                            </span>
                        </span>

                        <span class="refer-summary-count">
                            {{ number_format((int) ($row['total'] ?? 0)) }} รายการ
                        </span>
                    </div>
                    @empty
                    <div class="refer-summary-empty">
                        ยังไม่มีข้อมูลต้นทาง Refer In
                    </div>
                    @endforelse
                </div>

                <div class="refer-summary-ranking">
                    <div class="refer-summary-ranking-title">
                        5 อันดับโรงพยาบาลต้นทาง Refer Back ปีงบประมาณ
                    </div>

                    @forelse($referBackTop as $row)
                    <div class="refer-summary-ranking-row">
                        <span style="display: flex; align-items: center; gap: 7px; min-width: 0;">
                            <i class="fas fa-hospital" style="color: #7c3aed; font-size: 13px; flex: 0 0 auto;"></i>

                            <span
                                title="{{ $row['hospital_name'] ?? '-' }}"
                                style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                {{ $row['hospital_name'] ?? '-' }}
                            </span>
                        </span>

                        <span class="refer-summary-count">
                            {{ number_format((int) ($row['total'] ?? 0)) }} รายการ
                        </span>
                    </div>
                    @empty
                    <div class="refer-summary-empty">
                        ยังไม่มีข้อมูลโรงพยาบาลต้นทาง Refer Back
                    </div>
                    @endforelse
                </div>
            </div>
        </div>
        @include('components.dashboard-ward-summary')
        {{-- Population Pyramid --}}
        <!-- <div class="pyramid-card">
    <div class="pyramid-card-title">คนไข้ในเขตรับผิดชอบแม่วงก์</div>
    <div class="pyramid-card-meta">รวมทั้งหมด : {{ number_format($totalPopulation ?? 0) }} คน</div>
    <div id="pyramidChart"></div>
</div> -->
        {{-- ===== DISEASE TABLES ===== --}}
        <div class="disease-section">

            {{-- OPD Diseases --}}
            <div class="disease-card">
                <div class="disease-card-header">
                    <span class="disease-card-title">
                        10 อันดับโรคสูงสุดผู้ป่วยนอก ปีงบประมาณ {{ $fiscalYear ?? date('Y') + 543 }}
                    </span>
                    <div class="dt-controls">
                        Show
                        <select class="dt-select" id="opd-show" onchange="limitTable('opd-tbody', this.value)">
                            <option value="10" selected>10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                        entries
                        Search: <input type="text" class="dt-search-input" id="opd-search"
                            oninput="filterTable('opd-tbody', this.value)">
                    </div>
                </div>
                <table class="disease-table">
                    <thead>
                        <tr>
                            <th>กลุ่มโรค</th>
                            <th>ชื่อโรค</th>
                            <th>จำนวน</th>
                        </tr>
                    </thead>
                    <tbody id="opd-tbody">
                        @php
                        $opdTop10 = $opdTop10 ?? [
                        ['icd10' => 'E119', 'diagna' => 'Type 2 diabetes mellitus', 'count' => 3133],
                        ];
                        @endphp

                        @foreach($opdTop10 as $row)
                        <tr>
                            <td>{{ is_array($row) ? $row['icd10'] : $row->icd10 }}</td>
                            <td>{{ is_array($row) ? $row['diagna'] : $row->diagna }}</td>
                            <td>{{ number_format(is_array($row) ? $row['count'] : $row->count) }} คน</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- IPD Diseases --}}
            <div class="disease-card">
                <div class="disease-card-header">
                    <span class="disease-card-title">
                        10 อันดับโรคสูงสุดผู้ป่วยใน ปีงบประมาณ {{ $fiscalYear ?? date('Y') + 543 }}
                    </span>
                    <div class="dt-controls">
                        Show
                        <select class="dt-select" id="ipd-show" onchange="limitTable('ipd-tbody', this.value)">
                            <option value="10" selected>10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                        entries
                        Search: <input type="text" class="dt-search-input" id="ipd-search"
                            oninput="filterTable('ipd-tbody', this.value)">
                    </div>
                </div>
                <table class="disease-table">
                    <thead>
                        <tr>
                            <th>กลุ่มโรค</th>
                            <th>ชื่อโรค</th>
                            <th>จำนวน</th>
                        </tr>
                    </thead>
                    <tbody id="ipd-tbody">
                        @php
                        $ipdTop10 = $ipdTop10 ?? [
                        ['icd10' => 'E119', 'diagna' => 'Type 2 diabetes mellitus', 'count' => 3133],
                        ];
                        @endphp

                        @foreach($ipdTop10 as $row)
                        <tr>
                            <td>{{ is_array($row) ? $row['icd10'] : $row->icd10 }}</td>
                            <td>{{ is_array($row) ? $row['diagna'] : $row->diagna }}</td>
                            <td>{{ number_format(is_array($row) ? $row['count'] : $row->count) }} คน</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        </div>{{-- end .disease-section --}}


    <script src="{{ asset('js/mis-departments-3d.js') }}?v=flow-15"></script>
    <script src="{{ asset('js/hospital-flow-core.js') }}?v=realtime-finance-2"></script>
    <script src="{{ asset('js/hospital-flow.js') }}?v=realtime-finance-2"></script>
    <script>
            const waitingTimeDataUrl = "{{ route('queue.data') }}";
            const waitingTimeRefreshInterval = 300000;

            let waitingTimeTimer = null;
            let waitingTimeRequestRunning = false;

            (function (ready) {
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, {once: true});
                else window.setTimeout(ready, 0);
            })(function() {
                refreshDashboardWaitingTime();

                waitingTimeTimer = window.setInterval(function() {
                    refreshDashboardWaitingTime();
                }, waitingTimeRefreshInterval);

                document.addEventListener('visibilitychange', function() {
                    if (document.hidden) {
                        return;
                    }

                    refreshDashboardWaitingTime();
                });
            });

            async function refreshDashboardWaitingTime() {
                if (waitingTimeRequestRunning || document.hidden) {
                    return;
                }

                waitingTimeRequestRunning = true;
                setWaitingTimeStatus('กำลังอัปเดตระยะเวลารอคอย...', 'loading');

                try {
                    const today = localDashboardDateString(new Date());
                    const url = new URL(waitingTimeDataUrl, window.location.origin);

                    url.searchParams.set('start_date', today);
                    url.searchParams.set('end_date', today);
                    url.searchParams.set('_', Date.now().toString());

                    const response = await fetch(url.toString(), {
                        method: 'GET',
                        headers: {
                            Accept: 'application/json'
                        },
                        cache: 'no-store'
                    });

                    const json = await response.json();

                    if (!response.ok || !json.ok) {
                        throw new Error(
                            json.message ||
                            'ไม่สามารถโหลดข้อมูลระยะเวลารอคอยได้'
                        );
                    }

                    const summary = json.summary || {};

                    setDashboardWaitingTimeValue(
                        'waitingTimeScreenValue',
                        summary.avg_wait_visit_to_screen_min
                    );

                    setDashboardWaitingTimeValue(
                        'waitingTimeDoctorValue',
                        summary.avg_wait_screen_to_doctor_min
                    );

                    setDashboardWaitingTimeValue(
                        'waitingTimeRxValue',
                        summary.avg_wait_doctor_to_rx_min
                    );

                    const count = Number(summary.visit_count || 0)
                        .toLocaleString('th-TH');

                    setWaitingTimeStatus(
                        `อัปเดตล่าสุด · คำนวณจาก ${count} Visit · ทุก 5 นาที`,
                        'success'
                    );
                } catch (error) {
                    console.error('Waiting time dashboard refresh error:', error);

                    setWaitingTimeStatus(
                        'อัปเดตไม่สำเร็จ จะลองใหม่อัตโนมัติ',
                        'error'
                    );
                } finally {
                    waitingTimeRequestRunning = false;
                }
            }

            function setDashboardWaitingTimeValue(elementId, value) {
                const element = document.getElementById(elementId);

                if (!element) {
                    return;
                }

                const number = Number(value);

                element.textContent = Number.isFinite(number) ?
                    number.toLocaleString('th-TH', {
                        minimumFractionDigits: 0,
                        maximumFractionDigits: 2
                    }) :
                    '-';
            }

            function setWaitingTimeStatus(message, status) {
                const box = document.getElementById('waitingTimeStatus');
                const text = document.getElementById('waitingTimeStatusText');

                if (box) {
                    box.classList.remove('is-loading', 'is-error');

                    if (status === 'loading') {
                        box.classList.add('is-loading');
                    }

                    if (status === 'error') {
                        box.classList.add('is-error');
                    }
                }

                if (text) {
                    text.textContent = message;
                }
            }

            function localDashboardDateString(date) {
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');

                return `${year}-${month}-${day}`;
            }
        </script>

        @endsection

        @push('scripts')
        <script src="https://code.highcharts.com/highcharts.js"></script>
        <script>
            // ---- Live clock ----
            // ✅ แสดง "วันที่" ครั้งเดียว
            (function showDate() {
                const now = new Date();

                const date = now.toLocaleDateString('th-TH', {
                    weekday: 'long',
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                });

                document.getElementById('live-date').textContent = date;
            })();

            // 🔁 อัปเดตเฉพาะ "เวลา"
            (function updateTime() {
                const now = new Date();

                const time = now.toLocaleTimeString('th-TH');

                document.getElementById('live-time').textContent = time;

                setTimeout(updateTime, 1000);
            })();

            // ---- Population Pyramid (Highcharts) ----
            (function (ready) {
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, {once: true});
                else window.setTimeout(ready, 0);
            })(function() {
                Highcharts.chart('pyramidChart', {
                    chart: {
                        type: 'bar',
                        margin: [10, 10, 30, 10],

                        /* บังคับพื้นหลังกราฟให้สว่าง */
                        backgroundColor: '#ffffff',
                        plotBackgroundColor: '#ffffff',
                        plotBorderColor: '#e5e7eb',
                        plotBorderWidth: 1
                    },

                    title: {
                        text: null
                    },
                    credits: {
                        enabled: false
                    },

                    legend: {
                        enabled: true,
                        align: 'center',
                        verticalAlign: 'bottom',
                        itemStyle: {
                            color: '#374151',
                            fontSize: '12px',
                            fontFamily: 'Sarabun, sans-serif'
                        },
                        itemHoverStyle: {
                            color: '#1e4d8c'
                        }
                    },

                    xAxis: [{
                        categories: @json($ageLabels ?? []),
                        reversed: false,
                        lineColor: '#cbd5e1',
                        tickColor: '#cbd5e1',
                        labels: {
                            step: 1,
                            style: {
                                fontSize: '11px',
                                color: '#374151',
                                fontFamily: 'Sarabun, sans-serif'
                            }
                        }
                    }, {
                        opposite: true,
                        reversed: false,
                        categories: @json($ageLabels ?? []),
                        linkedTo: 0,
                        lineColor: '#cbd5e1',
                        tickColor: '#cbd5e1',
                        labels: {
                            step: 1,
                            style: {
                                fontSize: '11px',
                                color: '#374151',
                                fontFamily: 'Sarabun, sans-serif'
                            }
                        }
                    }],

                    yAxis: {
                        title: {
                            text: null
                        },
                        gridLineColor: '#e5e7eb',
                        lineColor: '#cbd5e1',
                        labels: {
                            formatter: function() {
                                return Math.abs(this.value);
                            },
                            style: {
                                fontSize: '11px',
                                color: '#374151',
                                fontFamily: 'Sarabun, sans-serif'
                            }
                        }
                    },

                    tooltip: {
                        backgroundColor: '#ffffff',
                        borderColor: '#cbd5e1',
                        style: {
                            color: '#1f2937',
                            fontFamily: 'Sarabun, sans-serif'
                        }
                    },

                    plotOptions: {
                        series: {
                            stacking: 'normal',
                            pointPadding: 0,
                            groupPadding: 0.1,
                            borderWidth: 0
                        }
                    },

                    series: [{
                        name: 'ชาย',
                        color: '#3b82f6',
                        data: @json($male ?? [])
                    }, {
                        name: 'หญิง',
                        color: '#ec4899',
                        data: @json($female ?? [])
                    }]
                });
            });

            // ---- Table search filter ----
            function filterTable(tbodyId, keyword) {
                const kw = keyword.toLowerCase();
                const rows = document.querySelectorAll('#' + tbodyId + ' tr');
                rows.forEach(function(row) {
                    row.style.display = row.textContent.toLowerCase().includes(kw) ? '' : 'none';
                });
            }

            // ---- Table show N entries ----
            function limitTable(tbodyId, limit) {
                const rows = document.querySelectorAll('#' + tbodyId + ' tr');
                rows.forEach(function(row, i) {
                    row.style.display = i < parseInt(limit) ? '' : 'none';
                });
            }

            // ---- Reload with fiscal year ----
            function reloadWithYear() {
                const year = document.getElementById('fiscal-year-input').value.trim();
                if (!year) {
                    alert('กรุณากรอกปีงบประมาณ');
                    return;
                }
                const url = new URL(window.location.href);
                url.searchParams.set('fiscal_year', year);
                window.location.href = url.toString();
            }

            // ---- Enter key on year input ----
            const fiscalYearInput = document.getElementById('fiscal-year-input');

            if (fiscalYearInput) {
                fiscalYearInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        reloadWithYear();
                    }
                });
            }
        </script>
        @endpush
