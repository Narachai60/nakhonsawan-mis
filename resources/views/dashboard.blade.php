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

    /* ===== LEFT COLUMN ===== */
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

    /* The dashboard lives in a flex item beside the fixed sidebar. */
    #mainContent {min-width:0;}
    #mainContent>.content {min-width:0;max-width:100%;box-sizing:border-box;}
    .mf-3d-stage canvas {display:block;width:100%;height:100%;touch-action:none;cursor:grab;}
    .mf-3d-stage canvas:active {cursor:grabbing;}
    .mf-room-signs {position:absolute;inset:0;overflow:hidden;pointer-events:none;}
    .mf-room-marker {position:absolute;top:0;left:0;pointer-events:auto;box-sizing:border-box;min-width:44px;max-width:220px;min-height:30px;padding:3px 7px;border:1px solid var(--room-accent);border-radius:8px;background:#fffffff2;color:#244966;font:700 12px Tahoma,sans-serif;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-align:left;}
    .mf-room-marker.is-selected {background:#eaf5ff;border-color:#2563eb;}
    .mf-room-marker:focus-visible {outline:3px solid #2563eb;outline-offset:1px;}
    .mf-selected-patient {position:absolute;z-index:8;pointer-events:none;transform:translate(-50%,-100%);max-width:150px;white-space:nowrap;background:#056c85;color:white;border:2px solid white;border-radius:8px;padding:5px 9px;font:700 13px Tahoma,sans-serif;box-shadow:0 3px 12px #17466444;}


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
    .waiting-time-footer,.disease-card-title {overflow-wrap:anywhere;}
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
        .mf-room-marker {min-height:30px;}
    }
    @media(max-width:380px) {
        .refer-summary-stats {padding:10px;gap:8px;}
    }

    /* ===== APPOINTMENT AVAILABILITY QUICK CARD ===== */
    .appt-quick-card {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 12px;
        padding: 14px 18px;
        border: 1px solid #bfdbfe;
        border-left: 4px solid #1e4d8c;
        border-radius: 10px;
        background: linear-gradient(135deg, #f8fbff 0%, #f0fdfa 100%);
        text-decoration: none;
        color: inherit;
        transition: box-shadow 0.15s ease, border-color 0.15s ease;
    }

    .appt-quick-card:hover {
        border-color: #1e4d8c;
        box-shadow: 0 6px 18px rgba(30, 77, 140, 0.12);
    }

    .appt-quick-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
        flex: 1 1 260px;
    }

    .appt-quick-icon {
        width: 44px;
        height: 44px;
        border-radius: 11px;
        background: linear-gradient(135deg, #1e4d8c, #0f766e);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 19px;
        flex-shrink: 0;
    }

    .appt-quick-title {
        font-size: 15px;
        font-weight: 700;
        color: #0f2a5f;
        line-height: 1.3;
    }

    .appt-quick-note {
        margin-top: 2px;
        font-size: 12px;
        color: #475569;
    }

    .appt-quick-cta {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 14px;
        border-radius: 8px;
        background: #1e4d8c;
        color: #ffffff;
        font-size: 12.5px;
        font-weight: 700;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .appt-quick-card:hover .appt-quick-cta {
        background: #0f2a5f;
    }
</style>
@php
    $hfCssVer = @filemtime(public_path('css/hospital-flow.css')) ?: 1;
    $dwsCssVer = @filemtime(public_path('css/dashboard-ward-summary.css')) ?: 1;
@endphp
<link rel="stylesheet" href="{{ asset('css/hospital-flow.css') }}?v={{ $hfCssVer }}">
<link rel="stylesheet" href="{{ asset('css/dashboard-ward-summary.css') }}?v={{ $dwsCssVer }}">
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
            <div class="top-stat-value">OPD : {{ number_format($stats['opd_today'] ?? 0) }} คน</div>
        </div>
        <div class="top-stat-icon bg-blue-soft">
            <i class="fas fa-user-friends"></i>
        </div>
    </div>
    <div class="top-stat">
        <div>
            <div class="top-stat-label">จำนวนผู้มารับบริการ ผู้ป่วย NCD วันนี้</div>
            <div class="top-stat-value">NCD : {{ number_format($stats['ncd_today'] ?? 0) }} คน</div>
        </div>
        <div class="top-stat-icon bg-green-soft">
            <i class="fas fa-heartbeat"></i>
        </div>
    </div>
    <div class="top-stat">
        <div>
            <div class="top-stat-label">จำนวนผู้มารับบริการ ผู้ป่วยอุบัติเหตุฉุกเฉิน วันนี้</div>
            <div class="top-stat-value">ER : {{ number_format($stats['er_today'] ?? 0) }} คน</div>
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

{{-- ===== APPOINTMENT AVAILABILITY LINK CARD ===== --}}
<a href="{{ route('appointments.index') }}" class="appt-quick-card">
    <div class="appt-quick-left">
        <div class="appt-quick-icon" aria-hidden="true">
            <i class="fas fa-calendar-check"></i>
        </div>
        <div>
            <div class="appt-quick-title">ตารางนัดหมายคนไข้ (ว่าง/เต็ม)</div>
            <div class="appt-quick-note">สำหรับเจ้าหน้าที่ • ต้องยืนยันตัวตน + 2FA ทุกครั้ง (Zero-PII)</div>
        </div>
    </div>
    <span class="appt-quick-cta">
        <i class="fas fa-lock" aria-hidden="true"></i>
        เข้าดูตารางนัดหมาย
    </span>
</a>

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


    @php
        $map3dVer = @filemtime(public_path('js/mis-departments-3d.js')) ?: 1;
        $hfCoreVer = @filemtime(public_path('js/hospital-flow-core.js')) ?: 1;
        $hfMainVer = @filemtime(public_path('js/hospital-flow.js')) ?: 1;
    @endphp
    <script src="{{ asset('js/mis-departments-3d.js') }}?v={{ $map3dVer }}"></script>
    <script src="{{ asset('js/hospital-flow-core.js') }}?v={{ $hfCoreVer }}"></script>
    <script src="{{ asset('js/hospital-flow.js') }}?v={{ $hfMainVer }}"></script>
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
                try {
                    const parts = new Intl.DateTimeFormat('en-CA', {
                        timeZone: 'Asia/Bangkok',
                        year: 'numeric',
                        month: '2-digit',
                        day: '2-digit'
                    }).formatToParts(date);
                    const y = parts.find(p => p.type === 'year')?.value;
                    const m = parts.find(p => p.type === 'month')?.value;
                    const d = parts.find(p => p.type === 'day')?.value;
                    if (y && m && d) return `${y}-${m}-${d}`;
                } catch (_) {}
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');

                return `${year}-${month}-${day}`;
            }
        </script>

        @endsection

        @push('scripts')
        <script>
            // ---- Live clock (Asia/Bangkok) ----
            (function showDate() {
                const now = new Date();
                const el = document.getElementById('live-date');
                if (!el) return;
                el.textContent = now.toLocaleDateString('th-TH', {
                    weekday: 'long',
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric',
                    timeZone: 'Asia/Bangkok'
                });
            })();

            (function updateTime() {
                const now = new Date();
                const el = document.getElementById('live-time');
                if (el) {
                    el.textContent = now.toLocaleTimeString('th-TH', {
                        timeZone: 'Asia/Bangkok'
                    });
                }
                setTimeout(updateTime, 1000);
            })();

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
