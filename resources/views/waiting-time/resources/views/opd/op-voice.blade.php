@extends('layouts.app')

@section('content')

{{-- OP VOICE Dashboard Blade v2.0.0
     รองรับ API Dashboard v2.0.0 detailed
     View: resources/views/opd/op-voice.blade.php
--}}

<style>
    .opd-page,
    .opd-page * {
        box-sizing: border-box;
    }

    .opd-page {
        padding: 26px;
        background: #f4f7fb;
        min-height: calc(100vh - 60px);
        color: #0f172a;
    }

    .opd-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 18px;
    }

    .opd-title {
        margin: 0 0 6px 0;
        font-size: 30px;
        font-weight: 950;
        color: #0f2a5f;
    }

    .opd-subtitle {
        color: #64748b;
        font-size: 15px;
        line-height: 1.6;
    }

    .opd-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .opd-chip {
        border-radius: 999px;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 850;
        color: #1e40af;
        background: #eef4ff;
        border: 1px solid #dbeafe;
        white-space: nowrap;
    }

    .opd-chip-success {
        color: #166534;
        background: #ecfdf5;
        border-color: #bbf7d0;
    }

    .opd-chip-warning {
        color: #9a3412;
        background: #fff7ed;
        border-color: #fed7aa;
    }

    .opd-chip-danger {
        color: #991b1b;
        background: #fef2f2;
        border-color: #fecaca;
    }

    .opd-card {
        background: #ffffff;
        border-radius: 22px;
        border: 1px solid #e8eef8;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
        margin-bottom: 18px;
    }

    .opd-card-body {
        padding: 20px;
    }

    .opd-filter-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 150px 150px 150px;
        gap: 14px;
        align-items: end;
    }

    .opd-form-group label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 850;
        color: #334155;
    }

    .opd-input {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        padding: 0 12px;
        font-size: 14px;
        outline: none;
    }

    .opd-input:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .opd-btn {
        width: 100%;
        height: 42px;
        border-radius: 12px;
        border: 0;
        padding: 0 14px;
        font-size: 14px;
        font-weight: 900;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: .15s ease;
    }

    .opd-btn-primary {
        color: #ffffff;
        background: #1d4ed8;
    }

    .opd-btn-primary:hover {
        background: #1e40af;
        color: #ffffff;
    }

    .opd-btn-secondary {
        color: #0f172a;
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
    }

    .opd-btn-secondary:hover {
        color: #0f172a;
        background: #e2e8f0;
    }

    .opd-updated {
        margin-top: 12px;
        font-size: 13px;
        color: #64748b;
        line-height: 1.65;
    }

    .opd-error,
    .opd-warning,
    .opd-info {
        padding: 14px 18px;
        border-radius: 18px;
        font-weight: 800;
        white-space: pre-wrap;
        margin-bottom: 18px;
        line-height: 1.55;
    }

    .opd-error {
        background: #fef2f2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }

    .opd-warning {
        background: #fffbeb;
        color: #92400e;
        border: 1px solid #fde68a;
    }

    .opd-info {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
    }

    .opd-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .opd-kpi {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid #e8eef8;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
        padding: 18px;
        min-height: 122px;
        position: relative;
        overflow: hidden;
    }

    .opd-kpi:after {
        content: "";
        position: absolute;
        right: -28px;
        top: -28px;
        width: 85px;
        height: 85px;
        border-radius: 999px;
        background: #eff6ff;
    }

    .opd-kpi-label {
        position: relative;
        z-index: 1;
        font-size: 13px;
        font-weight: 850;
        color: #64748b;
        margin-bottom: 10px;
    }

    .opd-kpi-value {
        position: relative;
        z-index: 1;
        font-size: 30px;
        line-height: 1;
        font-weight: 950;
        color: #0f172a;
    }

    .opd-kpi-unit {
        position: relative;
        z-index: 1;
        margin-top: 8px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }

    .opd-grid-main {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-grid-4 {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .opd-section-title {
        font-size: 18px;
        font-weight: 950;
        color: #0f172a;
        margin-bottom: 4px;
    }

    .opd-section-subtitle {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 14px;
        line-height: 1.5;
    }

    .opd-section-tag {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 5px 9px;
        font-size: 11px;
        font-weight: 900;
        color: #1d4ed8;
        background: #eff6ff;
        border: 1px solid #dbeafe;
    }

    .opd-chart-box {
        position: relative;
        width: 100%;
        height: 310px;
        min-height: 310px;
        max-height: 310px;
        overflow: hidden;
    }

    .opd-chart-box.opd-chart-sm {
        height: 225px;
        min-height: 225px;
        max-height: 225px;
    }

    .opd-chart-box.opd-chart-md {
        height: 270px;
        min-height: 270px;
        max-height: 270px;
    }

    .opd-chart-box.opd-chart-lg {
        height: 365px;
        min-height: 365px;
        max-height: 365px;
    }

    .opd-chart-box > canvas {
        display: block !important;
        width: 100% !important;
        height: 100% !important;
        max-height: 100% !important;
    }

    .opd-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .opd-voice-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .opd-voice-table thead th {
        background: #f8fafc;
        color: #334155;
        font-weight: 900;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
        text-align: left;
        padding: 12px;
    }

    .opd-voice-table tbody td {
        padding: 12px;
        vertical-align: middle;
        border-bottom: 1px solid #edf2f7;
    }

    .opd-voice-table tbody tr:hover {
        background: #f8fbff;
    }

    .opd-score-badge {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        min-width: 54px;
        border-radius: 999px;
        padding: 5px 9px;
        font-size: 12px;
        font-weight: 900;
        background: #eff6ff;
        color: #1d4ed8;
    }

    .opd-score-good {
        background: #ecfdf5;
        color: #166534;
    }

    .opd-score-watch {
        background: #fff7ed;
        color: #9a3412;
    }

    .opd-score-priority {
        background: #fef2f2;
        color: #991b1b;
    }

    .opd-score-none {
        background: #f1f5f9;
        color: #64748b;
    }

    .opd-mini-progress {
        height: 9px;
        min-width: 150px;
        border-radius: 999px;
        overflow: hidden;
        background: #e2e8f0;
    }

    .opd-mini-progress > span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: #2563eb;
    }

    .opd-progress-stack {
        display: flex;
        width: 150px;
        height: 10px;
        overflow: hidden;
        border-radius: 999px;
        background: #e2e8f0;
    }

    .opd-progress-stack > span {
        display: block;
        height: 100%;
    }

    .opd-progress-positive { background: #16a34a; }
    .opd-progress-neutral { background: #f59e0b; }
    .opd-progress-negative { background: #dc2626; }

    .opd-empty {
        padding: 28px 14px;
        text-align: center;
        color: #64748b;
        font-size: 13px;
    }

    .opd-note {
        margin-top: 10px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.55;
    }

    .opd-footer {
        padding: 4px 0 18px;
        color: #64748b;
        font-size: 12px;
        text-align: center;
    }

    .opd-comparison-list,
    .opd-insight-list,
    .opd-quality-list {
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .opd-comparison-list li,
    .opd-insight-list li,
    .opd-quality-list li {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        padding: 11px 0;
        border-bottom: 1px dashed #e2e8f0;
    }

    .opd-comparison-list li:last-child,
    .opd-insight-list li:last-child,
    .opd-quality-list li:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }

    .opd-list-title {
        font-size: 13px;
        font-weight: 850;
        color: #334155;
        line-height: 1.45;
    }

    .opd-list-subtitle {
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
        margin-top: 3px;
    }

    .opd-delta-up {
        color: #166534;
        background: #ecfdf5;
        border: 1px solid #bbf7d0;
    }

    .opd-delta-down {
        color: #991b1b;
        background: #fef2f2;
        border: 1px solid #fecaca;
    }

    .opd-delta-neutral {
        color: #475569;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
    }

    .opd-delta {
        flex: 0 0 auto;
        border-radius: 999px;
        padding: 5px 8px;
        font-weight: 900;
        font-size: 12px;
        white-space: nowrap;
    }

    .opd-group-card {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 15px;
        background: #fbfdff;
        height: 100%;
    }

    .opd-group-card h4 {
        margin: 0;
        font-size: 15px;
        font-weight: 950;
        color: #0f172a;
    }

    .opd-group-score {
        margin-top: 9px;
        font-size: 28px;
        font-weight: 950;
        color: #1d4ed8;
    }

    .opd-group-meta {
        margin-top: 7px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.55;
    }

    .opd-group-rows {
        margin-top: 11px;
        padding-top: 11px;
        border-top: 1px solid #e2e8f0;
        font-size: 12px;
        color: #475569;
        line-height: 1.55;
    }

    .opd-alert {
        border-radius: 14px;
        padding: 12px;
        border: 1px solid #fde68a;
        background: #fffbeb;
        color: #92400e;
        margin-bottom: 10px;
    }

    .opd-alert:last-child {
        margin-bottom: 0;
    }

    .opd-alert-title {
        font-size: 13px;
        font-weight: 950;
        margin-bottom: 3px;
    }

    .opd-alert-message {
        font-size: 12px;
        line-height: 1.55;
    }

    .opd-breakdown-card {
        border-radius: 16px;
        border: 1px solid #e2e8f0;
        background: #fbfdff;
        padding: 14px;
        height: 100%;
    }

    .opd-breakdown-title {
        font-size: 13px;
        font-weight: 900;
        color: #334155;
        line-height: 1.45;
        min-height: 38px;
    }

    .opd-breakdown-metric {
        margin-top: 10px;
        font-size: 22px;
        font-weight: 950;
        color: #0f172a;
    }

    .opd-breakdown-note {
        margin-top: 6px;
        font-size: 12px;
        color: #64748b;
    }

    /*
     * Q28 / Q29 feedback panels
     * กำหนดความสูงคงที่และ scroll ภายใน ไม่ดันหน้า/ไม่ขยายต่อเนื่อง
     */
    .opd-feedback-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 18px;
    }

    .opd-feedback-card {
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        overflow: hidden;
        background: #ffffff;
    }

    .opd-feedback-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 16px;
        border-bottom: 1px solid #e2e8f0;
        background: #fbfdff;
    }

    .opd-feedback-card-title {
        margin: 0;
        font-size: 15px;
        color: #0f172a;
        font-weight: 950;
    }

    .opd-feedback-count {
        border-radius: 999px;
        padding: 5px 9px;
        font-size: 11px;
        font-weight: 900;
        color: #1d4ed8;
        background: #eff6ff;
        border: 1px solid #dbeafe;
        white-space: nowrap;
    }

    .opd-feedback-summary {
        padding: 12px 16px;
        border-bottom: 1px solid #edf2f7;
        background: #ffffff;
    }

    .opd-feedback-tag-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
    }

    .opd-feedback-tag {
        border-radius: 999px;
        padding: 5px 9px;
        font-size: 11px;
        font-weight: 850;
        color: #9a3412;
        background: #fff7ed;
        border: 1px solid #fed7aa;
    }

    .opd-feedback-rank {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 9px;
        padding: 7px 0;
        border-bottom: 1px dashed #e2e8f0;
        font-size: 12px;
    }

    .opd-feedback-rank:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }

    .opd-feedback-rank-name {
        color: #334155;
        font-weight: 800;
        line-height: 1.45;
    }

    .opd-feedback-rank-count {
        flex: 0 0 auto;
        border-radius: 999px;
        padding: 4px 8px;
        color: #166534;
        background: #ecfdf5;
        border: 1px solid #bbf7d0;
        font-size: 11px;
        font-weight: 900;
    }

    .opd-feedback-scroll {
        height: 365px;
        min-height: 365px;
        max-height: 365px;
        overflow-y: auto;
        overscroll-behavior: contain;
        padding: 10px 12px;
        background: #f8fafc;
    }

    .opd-feedback-item {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        padding: 10px 12px;
        margin-bottom: 8px;
    }

    .opd-feedback-item:last-child {
        margin-bottom: 0;
    }

    .opd-feedback-date {
        font-size: 11px;
        color: #64748b;
        margin-bottom: 6px;
    }

    .opd-feedback-text {
        font-size: 13px;
        line-height: 1.55;
        color: #334155;
        white-space: pre-wrap;
        word-break: break-word;
    }

    .opd-feedback-name {
        display: flex;
        gap: 7px;
        align-items: flex-start;
        color: #334155;
        font-size: 13px;
        line-height: 1.5;
        margin-bottom: 3px;
    }

    .opd-feedback-name:last-child {
        margin-bottom: 0;
    }

    .opd-feedback-name:before {
        content: "★";
        flex: 0 0 auto;
        color: #f59e0b;
    }

    .opd-feedback-disabled {
        padding: 34px 16px;
        text-align: center;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
        background: #f8fafc;
    }

    @media (max-width: 1400px) {
        .opd-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .opd-grid-4 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 1100px) {
        .opd-filter-grid,
        .opd-grid-main,
        .opd-grid-3,
        .opd-grid-2,
        .opd-feedback-grid {
            grid-template-columns: 1fr;
        }

        .opd-header {
            flex-direction: column;
        }

        .opd-chip-wrap {
            justify-content: flex-start;
        }
    }

    @media (max-width: 700px) {
        .opd-page {
            padding: 14px;
        }

        .opd-title {
            font-size: 23px;
        }

        .opd-kpi-grid,
        .opd-grid-4 {
            grid-template-columns: 1fr 1fr;
        }

        .opd-kpi-value {
            font-size: 23px;
        }

        .opd-filter-grid {
            grid-template-columns: 1fr;
        }

        .opd-chart-box,
        .opd-chart-box.opd-chart-md,
        .opd-chart-box.opd-chart-lg {
            height: 250px;
            min-height: 250px;
            max-height: 250px;
        }

        .opd-chart-box.opd-chart-sm {
            height: 220px;
            min-height: 220px;
            max-height: 220px;
        }

        .opd-feedback-scroll {
            height: 320px;
            min-height: 320px;
            max-height: 320px;
        }
    }
</style>

@php
    $dashboard = $dashboard ?? [];

    $summary = data_get($dashboard, 'summary', []);
    $period = data_get($dashboard, 'period', []);
    $comparison = data_get($period, 'comparison', []);
    $demographics = data_get($dashboard, 'demographics', []);
    $visit = data_get($dashboard, 'visit', []);
    $satisfaction = data_get($dashboard, 'satisfaction', []);
    $opinions = data_get($dashboard, 'opinions', []);
    $trends = data_get($dashboard, 'trends', []);
    $dataQuality = data_get($dashboard, 'data_quality', []);
    $insights = data_get($dashboard, 'insights', []);
    $feedback = data_get($dashboard, 'feedback', []);
    $feedbackEnabled = (bool) data_get($feedback, 'enabled', false);
    $feedbackQ28 = data_get($feedback, 'q28', []);
    $feedbackQ29 = data_get($feedback, 'q29', []);

    $satisfactionItems = array_values(data_get($satisfaction, 'items', []));
    $groups = data_get($satisfaction, 'groups', []);
    $strengths = data_get($insights, 'strengths', []);
    $watchList = data_get($insights, 'watch_list', []);
    $alerts = data_get($insights, 'alerts', []);
    $actionItems = data_get($satisfaction, 'action_items', []);

    $formatNumber = static function ($value, int $digits = 0): string {
        return is_numeric($value) ? number_format((float) $value, $digits) : '-';
    };

    $formatScore = static function ($value): string {
        return is_numeric($value) ? number_format((float) $value, 2) : '-';
    };

    $formatPercent = static function ($value, int $digits = 1): string {
        return is_numeric($value) ? number_format((float) $value, $digits) . '%' : '-';
    };

    $formatMinutes = static function ($value): string {
        if (!is_numeric($value)) {
            return '-';
        }

        $total = (int) round((float) $value);

        if ($total < 60) {
            return $total . ' นาที';
        }

        return intdiv($total, 60) . ' ชม. ' . ($total % 60) . ' นาที';
    };

    $formatFeedbackDate = static function ($value): string {
        if (!$value) {
            return '-';
        }

        try {
            return \Carbon\Carbon::parse($value)
                ->locale('th')
                ->translatedFormat('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    };

    $statusClass = static function ($status): string {
        $code = is_array($status) ? data_get($status, 'code') : $status;

        return match ($code) {
            'good' => 'opd-score-good',
            'watch' => 'opd-score-watch',
            'priority' => 'opd-score-priority',
            default => 'opd-score-none',
        };
    };

    $statusLabel = static function ($status): string {
        return is_array($status)
            ? (string) data_get($status, 'label', 'ไม่มีข้อมูล')
            : 'ไม่มีข้อมูล';
    };

    $deltaClass = static function ($value, bool $inverse = false): string {
        if (!is_numeric($value) || (float) $value == 0.0) {
            return 'opd-delta-neutral';
        }

        $positive = (float) $value > 0;

        if ($inverse) {
            $positive = !$positive;
        }

        return $positive ? 'opd-delta-up' : 'opd-delta-down';
    };

    $deltaText = static function ($value, string $suffix = ''): string {
        if (!is_numeric($value)) {
            return 'ไม่มีฐานเทียบ';
        }

        $value = (float) $value;

        return ($value > 0 ? '+' : '') . number_format($value, 1) . $suffix;
    };

    $q26Total = (int) data_get($opinions, 'q26.total', 0);
    $q26Recommend = (int) data_get($opinions, 'q26.data.0', 0);
    $q26RecommendPercent = $q26Total > 0 ? ($q26Recommend / $q26Total) * 100 : 0;

    $q27Total = (int) data_get($opinions, 'q27.total', 0);
    $q27Return = (int) data_get($opinions, 'q27.data.0', 0);
    $q27ReturnPercent = $q27Total > 0 ? ($q27Return / $q27Total) * 100 : 0;

    $comparisonAvailable = (bool) data_get($comparison, 'available', false);
    $sourceVersion = data_get($sourceMeta ?? [], 'version');
@endphp

<div class="opd-page mis-page">
    <div class="opd-header">
        <div>
            <h1 class="opd-title">Dashboard ความพึงพอใจ OP VOICE</h1>
            <div class="opd-subtitle">
                วิเคราะห์ผลแบบสอบถามผู้รับบริการผู้ป่วยนอกเชิงสถิติ
                พร้อมแนวโน้ม คุณภาพข้อมูล และประเด็นที่ควรติดตาม
            </div>
        </div>

        <div class="opd-chip-wrap">
            <span class="opd-chip">OPD</span>
            <span class="opd-chip">OP VOICE</span>
            <span class="opd-chip">Detailed Analytics</span>
            <span class="opd-chip {{ ($apiAvailable ?? false) ? 'opd-chip-success' : 'opd-chip-warning' }}">
                {{ ($apiAvailable ?? false) ? 'เชื่อมต่อข้อมูลแล้ว' : 'ใช้ข้อมูลสำรอง / ติดต่อ API ไม่ได้' }}
            </span>
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <form method="GET" action="{{ route('opd.op-voice.index') }}">
                <div class="opd-filter-grid">
                    <div class="opd-form-group">
                        <label for="from">วันที่เริ่มต้น</label>
                        <input
                            type="date"
                            id="from"
                            name="from"
                            class="opd-input"
                            value="{{ $filters['from'] ?? '' }}"
                        >
                    </div>

                    <div class="opd-form-group">
                        <label for="to">วันที่สิ้นสุด</label>
                        <input
                            type="date"
                            id="to"
                            name="to"
                            class="opd-input"
                            value="{{ $filters['to'] ?? '' }}"
                        >
                    </div>

                    <div>
                        <button type="submit" class="opd-btn opd-btn-primary">โหลดข้อมูล</button>
                    </div>

                    <div>
                        <a href="{{ route('opd.op-voice.index') }}" class="opd-btn opd-btn-secondary">
                            ล้างตัวกรอง
                        </a>
                    </div>

                    <div>
                        <a
                            href="{{ route('opd.op-voice.index', array_filter([
                                'from' => $filters['from'] ?? null,
                                'to' => $filters['to'] ?? null,
                                'refresh' => 1,
                            ], static fn($value) => $value !== null && $value !== '')) }}"
                            class="opd-btn opd-btn-secondary"
                        >
                            โหลดใหม่
                        </a>
                    </div>
                </div>
            </form>

            <div class="opd-updated">
                ช่วงรายงาน:
                <strong>{{ ($filters['from'] ?? null) ?: 'ทั้งหมด' }}</strong>
                ถึง
                <strong>{{ ($filters['to'] ?? null) ?: 'ปัจจุบัน' }}</strong>

                @if(data_get($period, 'days_inclusive'))
                    <span style="margin: 0 6px;">|</span>
                    รวม <strong>{{ $formatNumber(data_get($period, 'days_inclusive')) }}</strong> วัน
                @endif

                <span style="margin: 0 6px;">|</span>
                อัปเดตจากต้นทาง: <strong>{{ $sourceGeneratedAt ?? '-' }}</strong>

                @if($sourceVersion)
                    <span style="margin-left: 6px;">API {{ $sourceVersion }}</span>
                @endif
            </div>
        </div>
    </div>

    @if(!empty($apiError))
        <div class="{{ ($usedStaleFallback ?? false) ? 'opd-warning' : 'opd-error' }}">
            {{ $apiError }}
        </div>
    @endif

    @if(!empty(data_get($insights, 'disclaimer')))
        <div class="opd-info">
            {{ data_get($insights, 'disclaimer') }}
        </div>
    @endif

    <div class="opd-kpi-grid">
        <div class="opd-kpi">
            <div class="opd-kpi-label">ผู้ตอบแบบสอบถาม</div>
            <div class="opd-kpi-value">{{ $formatNumber(data_get($summary, 'total_responses')) }}</div>
            <div class="opd-kpi-unit">
                เก็บข้อมูล {{ $formatNumber(data_get($summary, 'active_days')) }} วันที่มีผู้ตอบ
            </div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">คุณภาพบริการโดยรวม Q25</div>
            <div class="opd-kpi-value">{{ $formatScore(data_get($summary, 'average_q25')) }}</div>
            <div class="opd-kpi-unit">
                ตอบ Q25 {{ $formatPercent(data_get($summary, 'q25_response_rate')) }}
            </div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">เวลารอเฉลี่ย Q30</div>
            <div class="opd-kpi-value" style="font-size: 23px;">{{ $formatMinutes(data_get($summary, 'average_wait_minutes')) }}</div>
            <div class="opd-kpi-unit">
                ตอบ Q30 {{ $formatPercent(data_get($summary, 'q30_response_rate')) }}
            </div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">แนะนำให้มารักษา Q26</div>
            <div class="opd-kpi-value">{{ $formatPercent($q26RecommendPercent) }}</div>
            <div class="opd-kpi-unit">
                {{ $formatNumber($q26Recommend) }} จาก {{ $formatNumber($q26Total) }} ราย
            </div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">จะกลับมารักษาอีก Q27</div>
            <div class="opd-kpi-value">{{ $formatPercent($q27ReturnPercent) }}</div>
            <div class="opd-kpi-unit">
                {{ $formatNumber($q27Return) }} จาก {{ $formatNumber($q27Total) }} ราย
            </div>
        </div>

        <div class="opd-kpi">
            <div class="opd-kpi-label">คำตอบความพึงพอใจ</div>
            <div class="opd-kpi-value">{{ $formatNumber(data_get($satisfaction, 'total_answers')) }}</div>
            <div class="opd-kpi-unit">
                ความครบถ้วน {{ $formatPercent(data_get($satisfaction, 'response_rate')) }}
            </div>
        </div>
    </div>

    <div class="opd-grid-main">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">แนวโน้มคุณภาพบริการและเวลารอ</div>
                <div class="opd-section-subtitle">
                    แสดงตามช่วงวันที่ที่เลือก โดยใช้ Q25 และเวลารอ Q30
                </div>
                <div class="opd-chart-box opd-chart-lg">
                    <canvas id="selectedTrendChart"></canvas>
                </div>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">ภาพรวมสถานะคุณภาพ</div>
                <div class="opd-section-subtitle">
                    เกณฑ์การประเมินจาก API Dashboard
                </div>

                <ul class="opd-comparison-list">
                    <li>
                        <div>
                            <div class="opd-list-title">ความพึงพอใจโดยรวม</div>
                            <div class="opd-list-subtitle">Q25 คะแนนเต็ม 5.00</div>
                        </div>
                        <span class="opd-score-badge {{ $statusClass(data_get($summary, 'overall_satisfaction_status')) }}">
                            {{ $statusLabel(data_get($summary, 'overall_satisfaction_status')) }}
                        </span>
                    </li>

                    <li>
                        <div>
                            <div class="opd-list-title">รายการแจ้งเตือน</div>
                            <div class="opd-list-subtitle">ประเด็นเชิงสถิติที่ควรติดตาม</div>
                        </div>
                        <span class="opd-score-badge {{ count($alerts) > 0 ? 'opd-score-watch' : 'opd-score-good' }}">
                            {{ count($alerts) }} รายการ
                        </span>
                    </li>

                    <li>
                        <div>
                            <div class="opd-list-title">คะแนนที่ควรปรับปรุง</div>
                            <div class="opd-list-subtitle">ข้อที่ต่ำกว่าเกณฑ์เฝ้าระวัง</div>
                        </div>
                        <span class="opd-score-badge {{ count($actionItems) > 0 ? 'opd-score-priority' : 'opd-score-good' }}">
                            {{ count($actionItems) }} ข้อ
                        </span>
                    </li>

                    <li>
                        <div>
                            <div class="opd-list-title">อัตราตอบแบบประเมิน</div>
                            <div class="opd-list-subtitle">Q11-Q25 รวมทุกหัวข้อ</div>
                        </div>
                        <span class="opd-score-badge opd-score-good">
                            {{ $formatPercent(data_get($satisfaction, 'response_rate')) }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="opd-grid-2">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">เปรียบเทียบกับช่วงก่อนหน้า</div>
                <div class="opd-section-subtitle">
                    ใช้ได้เมื่อระบุวันที่เริ่มต้นและสิ้นสุดครบทั้งสองค่า
                </div>

                @if($comparisonAvailable)
                    <ul class="opd-comparison-list">
                        <li>
                            <div>
                                <div class="opd-list-title">จำนวนผู้ตอบแบบสอบถาม</div>
                                <div class="opd-list-subtitle">
                                    ช่วงก่อนหน้า {{ $formatNumber(data_get($comparison, 'previous_period.summary.total_responses')) }} ราย
                                </div>
                            </div>
                            @php $delta = data_get($comparison, 'change.total_responses_percent'); @endphp
                            <span class="opd-delta {{ $deltaClass($delta) }}">
                                {{ $deltaText($delta, '%') }}
                            </span>
                        </li>

                        <li>
                            <div>
                                <div class="opd-list-title">คะแนนคุณภาพบริการโดยรวม Q25</div>
                                <div class="opd-list-subtitle">
                                    ช่วงก่อนหน้า {{ $formatScore(data_get($comparison, 'previous_period.summary.average_q25')) }}
                                </div>
                            </div>
                            @php $delta = data_get($comparison, 'change.average_q25'); @endphp
                            <span class="opd-delta {{ $deltaClass($delta) }}">
                                {{ $deltaText($delta) }} คะแนน
                            </span>
                        </li>

                        <li>
                            <div>
                                <div class="opd-list-title">เวลารอเฉลี่ย Q30</div>
                                <div class="opd-list-subtitle">
                                    ช่วงก่อนหน้า {{ $formatMinutes(data_get($comparison, 'previous_period.summary.average_wait_minutes')) }}
                                </div>
                            </div>
                            @php $delta = data_get($comparison, 'change.average_wait_minutes'); @endphp
                            <span class="opd-delta {{ $deltaClass($delta, true) }}">
                                {{ $deltaText($delta) }} นาที
                            </span>
                        </li>
                    </ul>
                @else
                    <div class="opd-empty">
                        เลือกวันที่เริ่มต้นและสิ้นสุด เพื่อดูการเปรียบเทียบกับช่วงก่อนหน้าที่มีจำนวนวันเท่ากัน
                    </div>
                @endif
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">Alert และข้อเสนอแนะเชิงสถิติ</div>
                <div class="opd-section-subtitle">
                    สร้างจากกฎเกณฑ์ใน API ไม่ใช่การวิเคราะห์ข้อมูลรายบุคคล
                </div>

                @forelse($alerts as $alert)
                    <div class="opd-alert">
                        <div class="opd-alert-title">{{ data_get($alert, 'title', '-') }}</div>
                        <div class="opd-alert-message">{{ data_get($alert, 'message', '-') }}</div>
                    </div>
                @empty
                    <div class="opd-empty">ไม่พบประเด็นที่เข้าเกณฑ์แจ้งเตือนในช่วงข้อมูลนี้</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <div class="opd-section-title">คะแนนความพึงพอใจตามกลุ่มผู้ให้บริการ</div>
            <div class="opd-section-subtitle">
                สรุปกลุ่มแพทย์ พยาบาล และเจ้าหน้าที่/สถานที่ จากคะแนน Q11-Q24
            </div>

            <div class="opd-grid-3" style="margin-bottom: 0;">
                @forelse($groups as $group)
                    <div class="opd-group-card">
                        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
                            <h4>{{ data_get($group, 'label', '-') }}</h4>
                            <span class="opd-score-badge {{ $statusClass(data_get($group, 'status')) }}">
                                {{ $statusLabel(data_get($group, 'status')) }}
                            </span>
                        </div>

                        <div class="opd-group-score">{{ $formatScore(data_get($group, 'average')) }}</div>

                        <div class="opd-group-meta">
                            อัตราตอบ {{ $formatPercent(data_get($group, 'response_rate')) }}
                            • {{ $formatNumber(data_get($group, 'answered_total')) }} คำตอบ
                        </div>

                        <div class="opd-group-rows">
                            <div>
                                จุดเด่น:
                                <strong>
                                    {{ data_get($group, 'highest_item.label', '-') }}
                                    ({{ $formatScore(data_get($group, 'highest_item.average')) }})
                                </strong>
                            </div>
                            <div style="margin-top:4px;">
                                ควรติดตาม:
                                <strong>
                                    {{ data_get($group, 'lowest_item.label', '-') }}
                                    ({{ $formatScore(data_get($group, 'lowest_item.average')) }})
                                </strong>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="opd-empty">ยังไม่มีข้อมูลคะแนนรายกลุ่ม</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="opd-grid-2">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">จุดเด่นของบริการ</div>
                <div class="opd-section-subtitle">3 หัวข้อที่มีคะแนนเฉลี่ยสูงสุด</div>

                <ul class="opd-insight-list">
                    @forelse($strengths as $item)
                        <li>
                            <div>
                                <div class="opd-list-title">
                                    Q{{ data_get($item, 'question_no') }} {{ data_get($item, 'label', '-') }}
                                </div>
                                <div class="opd-list-subtitle">
                                    เชิงบวก {{ $formatPercent(data_get($item, 'positive_percent')) }}
                                    • ผู้ตอบ {{ $formatNumber(data_get($item, 'count')) }} ราย
                                </div>
                            </div>
                            <span class="opd-score-badge opd-score-good">
                                {{ $formatScore(data_get($item, 'average')) }}
                            </span>
                        </li>
                    @empty
                        <li><div class="opd-empty">ยังไม่มีข้อมูลเพียงพอสำหรับจัดอันดับ</div></li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">ประเด็นที่ควรติดตาม</div>
                <div class="opd-section-subtitle">คะแนนต่ำสุดและข้อที่ต่ำกว่าเกณฑ์เฝ้าระวัง</div>

                <ul class="opd-insight-list">
                    @forelse($watchList as $item)
                        <li>
                            <div>
                                <div class="opd-list-title">
                                    Q{{ data_get($item, 'question_no') }} {{ data_get($item, 'label', '-') }}
                                </div>
                                <div class="opd-list-subtitle">
                                    เชิงลบ {{ $formatPercent(data_get($item, 'negative_percent')) }}
                                    • ผู้ตอบ {{ $formatNumber(data_get($item, 'count')) }} ราย
                                </div>
                            </div>
                            <span class="opd-score-badge {{ $statusClass(data_get($item, 'status')) }}">
                                {{ $formatScore(data_get($item, 'average')) }}
                            </span>
                        </li>
                    @empty
                        <li><div class="opd-empty">ยังไม่มีข้อมูลเพียงพอสำหรับจัดอันดับ</div></li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="opd-grid-3">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">เพศผู้ตอบแบบสอบถาม</div>
                <div class="opd-section-subtitle">
                    ความครบถ้วน {{ $formatPercent(data_get($demographics, 'gender.response_rate')) }}
                </div>
                <div class="opd-chart-box opd-chart-sm">
                    <canvas id="genderChart"></canvas>
                </div>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">กลุ่มอายุ</div>
                <div class="opd-section-subtitle">
                    ความครบถ้วน {{ $formatPercent(data_get($demographics, 'age.response_rate')) }}
                </div>
                <div class="opd-chart-box opd-chart-sm">
                    <canvas id="ageChart"></canvas>
                </div>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">สิทธิการรักษา</div>
                <div class="opd-section-subtitle">
                    ความครบถ้วน {{ $formatPercent(data_get($demographics, 'payment.response_rate')) }}
                </div>
                <div class="opd-chart-box opd-chart-sm">
                    <canvas id="paymentChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="opd-grid-2">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">เหตุผลที่เลือกมารับบริการ Q6</div>
                <div class="opd-section-subtitle">
                    ผู้ตอบเลือกได้มากกว่า 1 ข้อ • เลือกอย่างน้อย 1 ข้อ {{ $formatPercent(data_get($visit, 'reasons_q6.response_rate')) }}
                </div>
                <div class="opd-chart-box opd-chart-lg">
                    <canvas id="reasonChart"></canvas>
                </div>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">เวลารอ Q30</div>
                <div class="opd-section-subtitle">
                    น้อยกว่า 60 นาที {{ $formatPercent(data_get($visit, 'wait_time_q30.under_60_minutes_percent')) }}
                    • มากกว่า 3 ชั่วโมง {{ $formatPercent(data_get($visit, 'wait_time_q30.over_180_minutes_percent')) }}
                </div>
                <div class="opd-chart-box opd-chart-lg">
                    <canvas id="waitTimeChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap;">
                <div>
                    <div class="opd-section-title">ข้อเสนอแนะและคำชมเชย</div>
                    <div class="opd-section-subtitle">
                        ข้อมูล Q28 และ Q29 จาก API โดย Q28 ผ่านการปกปิดเลขบัตร เบอร์โทร อีเมล และรหัสผู้รับบริการแล้ว
                    </div>
                </div>

                @if($feedbackEnabled)
                    <span class="opd-section-tag">แสดงวันที่โดยไม่มีเวลา</span>
                @else
                    <span class="opd-section-tag">ยังไม่ได้เปิด Feedback Detail ใน API</span>
                @endif
            </div>

            @if($feedbackEnabled)
                <div class="opd-feedback-grid" style="margin-bottom: 0;">
                    <section class="opd-feedback-card">
                        <div class="opd-feedback-card-header">
                            <h3 class="opd-feedback-card-title">🛠 Q28 — สิ่งที่ควรปรับปรุง</h3>
                            <span class="opd-feedback-count">{{ $formatNumber(data_get($feedbackQ28, 'total')) }} รายการ</span>
                        </div>

                        <div class="opd-feedback-summary">
                            @forelse(data_get($feedbackQ28, 'themes', []) as $theme)
                                <div class="opd-feedback-tag-wrap">
                                    <span class="opd-feedback-tag">
                                        {{ data_get($theme, 'label', '-') }}
                                        {{ $formatNumber(data_get($theme, 'count')) }} ครั้ง
                                    </span>
                                </div>
                            @empty
                                <span class="opd-note" style="margin-top:0;">ยังไม่พบคำสำคัญสำหรับจัดกลุ่มข้อเสนอแนะ</span>
                            @endforelse
                        </div>

                        <div class="opd-feedback-scroll">
                            @forelse(data_get($feedbackQ28, 'recent', []) as $feedbackItem)
                                <article class="opd-feedback-item">
                                    <div class="opd-feedback-date">
                                        📅 {{ $formatFeedbackDate(data_get($feedbackItem, 'date')) }}
                                    </div>
                                    <div class="opd-feedback-text">{{ data_get($feedbackItem, 'text', '-') }}</div>
                                </article>
                            @empty
                                <div class="opd-feedback-disabled">ยังไม่มีข้อเสนอแนะ Q28 ในช่วงข้อมูลที่เลือก</div>
                            @endforelse
                        </div>
                    </section>

                    <section class="opd-feedback-card">
                        <div class="opd-feedback-card-header">
                            <h3 class="opd-feedback-card-title">💡 Q29 — บุคลากร/หน่วยงานที่ได้รับคำชม</h3>
                            <span class="opd-feedback-count">{{ $formatNumber(data_get($feedbackQ29, 'total')) }} รายการ</span>
                        </div>

                        <div class="opd-feedback-summary">
                            @forelse(data_get($feedbackQ29, 'top_mentions', []) as $mention)
                                <div class="opd-feedback-rank">
                                    <span class="opd-feedback-rank-name">⭐ {{ data_get($mention, 'label', '-') }}</span>
                                    <span class="opd-feedback-rank-count">
                                        {{ $formatNumber(data_get($mention, 'count')) }} คำชม
                                    </span>
                                </div>
                            @empty
                                <span class="opd-note" style="margin-top:0;">ยังไม่มีข้อมูลการจัดอันดับคำชม</span>
                            @endforelse
                        </div>

                        <div class="opd-feedback-scroll">
                            @forelse(data_get($feedbackQ29, 'recent', []) as $feedbackItem)
                                <article class="opd-feedback-item">
                                    <div class="opd-feedback-date">
                                        📅 {{ $formatFeedbackDate(data_get($feedbackItem, 'date')) }}
                                    </div>

                                    @forelse(data_get($feedbackItem, 'names', []) as $name)
                                        <div class="opd-feedback-name">{{ $name }}</div>
                                    @empty
                                        <div class="opd-feedback-text">-</div>
                                    @endforelse
                                </article>
                            @empty
                                <div class="opd-feedback-disabled">ยังไม่มีคำชม Q29 ในช่วงข้อมูลที่เลือก</div>
                            @endforelse
                        </div>
                    </section>
                </div>
            @else
                <div class="opd-feedback-disabled">
                    ฝั่ง API ยังไม่ได้เปิดการส่ง Q28 / Q29<br>
                    เพิ่ม <strong>'feedback_detail_enabled' => true</strong> ในไฟล์ <strong>api_secret.php</strong> ของ Server ต้นทาง
                </div>
            @endif
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap;">
                <div>
                    <div class="opd-section-title">การรับรู้ข้อมูลและความสะดวกของบริการ</div>
                    <div class="opd-section-subtitle">สรุป Q7 - Q10 จาก API แบบละเอียด</div>
                </div>
                <span class="opd-section-tag">ตอบคำถามตามรายการบริการที่ได้รับ</span>
            </div>

            <div class="opd-grid-4" style="margin-bottom: 0;">
                @php
                    $serviceQuestions = [
                        'q7' => 'Q7 การได้รับข้อมูลการรักษา',
                        'q8' => 'Q8 การได้รับข้อมูลยา',
                        'q9' => 'Q9 ความรวดเร็วของการผ่าตัด',
                        'q10' => 'Q10 ความรวดเร็วของการเอ็กซ์เรย์',
                    ];
                @endphp

                @foreach($serviceQuestions as $key => $title)
                    @php
                        $distribution = data_get($visit, $key, []);
                        $selected = data_get($distribution, 'most_selected', []);
                    @endphp
                    <div class="opd-breakdown-card">
                        <div class="opd-breakdown-title">{{ $title }}</div>
                        <div class="opd-breakdown-metric">
                            {{ $formatPercent(data_get($selected, 'percent_of_answered')) }}
                        </div>
                        <div class="opd-breakdown-note">
                            ตัวเลือกสูงสุด:
                            <strong>{{ data_get($selected, 'label', '-') }}</strong>
                            <br>
                            ตอบครบ {{ $formatPercent(data_get($distribution, 'response_rate')) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="opd-grid-2">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">คะแนนเฉลี่ยรายข้อ Q11 - Q25</div>
                <div class="opd-section-subtitle">
                    สีเขียว ≥ 4.50 • สีส้ม 3.50-4.49 • สีแดง &lt; 3.50
                </div>
                <div class="opd-chart-box opd-chart-lg">
                    <canvas id="satisfactionChart"></canvas>
                </div>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">สัดส่วนความพึงพอใจรวม</div>
                <div class="opd-section-subtitle">คำตอบ Q11 - Q25 ทุกข้อรวมกัน</div>
                <div class="opd-chart-box opd-chart-lg">
                    <canvas id="satisfactionLevelChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="opd-card">
        <div class="opd-card-body">
            <div class="opd-section-title">รายละเอียดคะแนนความพึงพอใจ Q11 - Q25</div>
            <div class="opd-section-subtitle">
                แสดงคะแนนเฉลี่ย สัดส่วนเชิงบวก/กลาง/ลบ ความครบถ้วนของคำตอบ และสถานะ
            </div>

            <div class="opd-table-wrap">
                <table class="opd-voice-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;">ข้อ</th>
                            <th>หัวข้อประเมิน</th>
                            <th style="text-align:center;">คะแนนเฉลี่ย</th>
                            <th style="min-width:200px;">โครงสร้างความพึงพอใจ</th>
                            <th style="text-align:center;">อัตราตอบ</th>
                            <th style="text-align:center;">คำตอบ</th>
                            <th style="text-align:center;">สถานะ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($satisfactionItems as $item)
                            @php
                                $positive = (float) data_get($item, 'positive_percent', 0);
                                $neutral = (float) data_get($item, 'neutral_percent', 0);
                                $negative = (float) data_get($item, 'negative_percent', 0);
                            @endphp
                            <tr>
                                <td><strong>Q{{ data_get($item, 'question_no') }}</strong></td>
                                <td>{{ data_get($item, 'label', '-') }}</td>
                                <td style="text-align:center;">
                                    <span class="opd-score-badge {{ $statusClass(data_get($item, 'status')) }}">
                                        {{ $formatScore(data_get($item, 'average')) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="opd-progress-stack" title="เชิงบวก {{ $positive }}% | ปานกลาง {{ $neutral }}% | เชิงลบ {{ $negative }}%">
                                        <span class="opd-progress-positive" style="width: {{ max(0, min(100, $positive)) }}%;"></span>
                                        <span class="opd-progress-neutral" style="width: {{ max(0, min(100, $neutral)) }}%;"></span>
                                        <span class="opd-progress-negative" style="width: {{ max(0, min(100, $negative)) }}%;"></span>
                                    </div>
                                    <div class="opd-note" style="margin-top:5px;">
                                        บวก {{ $formatPercent($positive) }}
                                        • กลาง {{ $formatPercent($neutral) }}
                                        • ลบ {{ $formatPercent($negative) }}
                                    </div>
                                </td>
                                <td style="text-align:center;">
                                    {{ $formatPercent(data_get($item, 'response_rate')) }}
                                </td>
                                <td style="text-align:center;">
                                    {{ $formatNumber(data_get($item, 'count')) }}
                                </td>
                                <td style="text-align:center;">
                                    <span class="opd-score-badge {{ $statusClass(data_get($item, 'status')) }}">
                                        {{ $statusLabel(data_get($item, 'status')) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="opd-empty">ยังไม่มีข้อมูลคะแนนความพึงพอใจในช่วงที่เลือก</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="opd-grid-2">
        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">คุณภาพและความครบถ้วนของข้อมูล</div>
                <div class="opd-section-subtitle">
                    ใช้ตรวจสอบว่าหัวข้อใดมีข้อมูลตอบกลับเพียงพอสำหรับนำไปใช้ตัดสินใจ
                </div>

                <ul class="opd-quality-list">
                    <li>
                        <div>
                            <div class="opd-list-title">ข้อมูลเพศ</div>
                            <div class="opd-list-subtitle">ช่องข้อมูล Profile</div>
                        </div>
                        <strong>{{ $formatPercent(data_get($dataQuality, 'profile_fields.gender.response_rate')) }}</strong>
                    </li>
                    <li>
                        <div>
                            <div class="opd-list-title">ข้อมูลอายุ</div>
                            <div class="opd-list-subtitle">ช่องข้อมูล Profile</div>
                        </div>
                        <strong>{{ $formatPercent(data_get($dataQuality, 'profile_fields.age.response_rate')) }}</strong>
                    </li>
                    <li>
                        <div>
                            <div class="opd-list-title">ข้อมูลสิทธิการรักษา</div>
                            <div class="opd-list-subtitle">ช่องข้อมูล Profile</div>
                        </div>
                        <strong>{{ $formatPercent(data_get($dataQuality, 'profile_fields.payment.response_rate')) }}</strong>
                    </li>
                    <li>
                        <div>
                            <div class="opd-list-title">ข้อมูลเวลารอ Q30</div>
                            <div class="opd-list-subtitle">ข้อมูลประกอบการวิเคราะห์ความล่าช้า</div>
                        </div>
                        <strong>{{ $formatPercent(data_get($dataQuality, 'visit_fields.wait_time_q30.response_rate')) }}</strong>
                    </li>
                    <li>
                        <div>
                            <div class="opd-list-title">ข้อมูลความพึงพอใจ Q11-Q25</div>
                            <div class="opd-list-subtitle">รวมทุกหัวข้อประเมิน</div>
                        </div>
                        <strong>{{ $formatPercent(data_get($dataQuality, 'satisfaction.response_rate')) }}</strong>
                    </li>
                </ul>
            </div>
        </div>

        <div class="opd-card">
            <div class="opd-card-body">
                <div class="opd-section-title">คำถามที่มีอัตราตอบต่ำสุด</div>
                <div class="opd-section-subtitle">
                    ใช้เป็นข้อมูลตรวจสอบคุณภาพการเก็บแบบสอบถาม
                </div>

                <ul class="opd-quality-list">
                    @forelse(data_get($dataQuality, 'satisfaction.lowest_response_rate_questions', []) as $question)
                        <li>
                            <div>
                                <div class="opd-list-title">
                                    Q{{ data_get($question, 'question_no') }} {{ data_get($question, 'label', '-') }}
                                </div>
                                <div class="opd-list-subtitle">
                                    ขาดข้อมูล {{ $formatNumber(data_get($question, 'missing_total')) }} ราย
                                </div>
                            </div>
                            <strong>{{ $formatPercent(data_get($question, 'response_rate')) }}</strong>
                        </li>
                    @empty
                        <li><div class="opd-empty">ยังไม่มีข้อมูลคุณภาพการตอบแบบสอบถาม</div></li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="opd-footer">
        OP VOICE Dashboard • แสดงเฉพาะข้อมูลเชิงสถิติ • ไม่แสดงข้อมูลรายบุคคล Q28 หรือ Q29
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    const opVoiceDashboard = @json($dashboard);

    const chartPalette = [
        '#1d4ed8', '#16a34a', '#f59e0b', '#dc2626',
        '#7c3aed', '#0891b2', '#ea580c', '#475569', '#db2777'
    ];

    Chart.defaults.font.family = 'Arial, "Sarabun", sans-serif';
    Chart.defaults.color = '#475569';
    Chart.defaults.responsive = true;
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.resizeDelay = 150;

    function safeArray(value) {
        return Array.isArray(value) ? value : [];
    }

    function numberOrNull(value) {
        const number = Number(value);
        return Number.isFinite(number) ? number : null;
    }

    function getCanvas(id) {
        return document.getElementById(id);
    }

    const noDataPlugin = {
        id: 'opVoiceNoData',
        afterDraw(chart) {
            const values = (chart.data.datasets || [])
                .flatMap(dataset => safeArray(dataset.data))
                .filter(value => value !== null && value !== undefined && value !== '');

            const hasData = values.some(value => Number(value) !== 0);

            if (hasData) {
                return;
            }

            const area = chart.chartArea;

            if (!area) {
                return;
            }

            const context = chart.ctx;
            context.save();
            context.fillStyle = '#94a3b8';
            context.textAlign = 'center';
            context.font = '13px Arial';
            context.fillText(
                'ยังไม่มีข้อมูล',
                (area.left + area.right) / 2,
                (area.top + area.bottom) / 2
            );
            context.restore();
        }
    };

    Chart.register(noDataPlugin);

    function commonOptions() {
        return {
            responsive: true,
            maintainAspectRatio: false,
            resizeDelay: 150,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        boxWidth: 12,
                        padding: 14
                    }
                }
            }
        };
    }

    function createDoughnutChart(id, labels, values, colors) {
        const canvas = getCanvas(id);

        if (!canvas) {
            return;
        }

        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: safeArray(labels),
                datasets: [{
                    data: safeArray(values),
                    backgroundColor: safeArray(values).map(
                        (_, index) => colors[index % colors.length]
                    ),
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                ...commonOptions(),
                cutout: '58%'
            }
        });
    }

    function createBarChart(id, labels, values, color, horizontal = false, max = null, label = 'จำนวน') {
        const canvas = getCanvas(id);

        if (!canvas) {
            return;
        }

        const options = commonOptions();
        options.indexAxis = horizontal ? 'y' : 'x';
        options.plugins.legend.display = false;

        const valueAxis = {
            beginAtZero: true,
            grid: {
                color: 'rgba(148, 163, 184, 0.22)'
            }
        };

        if (max !== null) {
            valueAxis.max = max;
        }

        options.scales = horizontal
            ? {
                x: valueAxis,
                y: { grid: { display: false } }
            }
            : {
                y: valueAxis,
                x: { grid: { display: false } }
            };

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: safeArray(labels),
                datasets: [{
                    label: label,
                    data: safeArray(values),
                    backgroundColor: Array.isArray(color)
                        ? color
                        : safeArray(values).map(() => color),
                    borderRadius: 7,
                    borderSkipped: false
                }]
            },
            options: options
        });
    }

    function createSelectedTrendChart() {
        const canvas = getCanvas('selectedTrendChart');

        if (!canvas) {
            return;
        }

        const trend = opVoiceDashboard?.trends?.daily_selected_period || {};
        const labels = safeArray(trend.labels);
        const scores = safeArray(trend.average_q25).map(numberOrNull);
        const waits = safeArray(trend.average_wait_minutes).map(numberOrNull);
        const responses = safeArray(trend.response_count).map(value => Number(value || 0));

        new Chart(canvas, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'จำนวนผู้ตอบ',
                        data: responses,
                        yAxisID: 'yResponses',
                        backgroundColor: 'rgba(29, 78, 216, .20)',
                        borderColor: '#1d4ed8',
                        borderWidth: 1,
                        borderRadius: 5,
                        order: 3
                    },
                    {
                        label: 'คะแนน Q25',
                        data: scores,
                        yAxisID: 'yScore',
                        borderColor: '#16a34a',
                        backgroundColor: 'rgba(22, 163, 74, .12)',
                        fill: false,
                        tension: .35,
                        pointRadius: 3,
                        spanGaps: true,
                        order: 1
                    },
                    {
                        label: 'เวลารอเฉลี่ย (นาที)',
                        data: waits,
                        yAxisID: 'yWait',
                        borderColor: '#ea580c',
                        backgroundColor: 'rgba(234, 88, 12, .10)',
                        fill: false,
                        tension: .35,
                        pointRadius: 3,
                        spanGaps: true,
                        order: 2
                    }
                ]
            },
            options: {
                ...commonOptions(),
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 }
                    },
                    yScore: {
                        type: 'linear',
                        position: 'left',
                        min: 0,
                        max: 5,
                        ticks: { stepSize: 1 },
                        title: { display: true, text: 'คะแนน Q25' },
                        grid: { color: 'rgba(148, 163, 184, .20)' }
                    },
                    yWait: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        title: { display: true, text: 'นาที' },
                        grid: { drawOnChartArea: false }
                    },
                    yResponses: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        display: false,
                        grid: { drawOnChartArea: false }
                    }
                }
            }
        });
    }

    function createSatisfactionLevelChart() {
        const canvas = getCanvas('satisfactionLevelChart');

        if (!canvas) {
            return;
        }

        const levels = safeArray(opVoiceDashboard?.satisfaction?.levels);

        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: levels.map(item => item.label || '-'),
                datasets: [{
                    data: levels.map(item => Number(item.total || 0)),
                    backgroundColor: ['#dc2626', '#f97316', '#f59e0b', '#94a3b8', '#16a34a', '#15803d'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                ...commonOptions(),
                cutout: '56%',
                plugins: {
                    ...commonOptions().plugins,
                    tooltip: {
                        callbacks: {
                            label: context => {
                                const total = Number(levels[context.dataIndex]?.total || 0);
                                const percent = Number(levels[context.dataIndex]?.percent || 0);
                                return `${context.label}: ${total.toLocaleString()} (${percent.toFixed(1)}%)`;
                            }
                        }
                    }
                }
            }
        });
    }

    function createSatisfactionChart() {
        const canvas = getCanvas('satisfactionChart');

        if (!canvas) {
            return;
        }

        const items = Object.values(opVoiceDashboard?.satisfaction?.items || {});
        const values = items.map(item => numberOrNull(item.average));
        const colors = values.map(value => {
            if (value === null) return '#cbd5e1';
            if (value >= 4.5) return '#16a34a';
            if (value >= 3.5) return '#f59e0b';
            return '#dc2626';
        });

        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: items.map(item => `Q${item.question_no}`),
                datasets: [{
                    label: 'คะแนนเฉลี่ย',
                    data: values,
                    backgroundColor: colors,
                    borderRadius: 7,
                    borderSkipped: false
                }]
            },
            options: {
                ...commonOptions(),
                plugins: {
                    ...commonOptions().plugins,
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            title: items => items[0] ? (items[0].datasetIndex === 0 ? (Object.values(opVoiceDashboard?.satisfaction?.items || {})[items[0].dataIndex]?.label || '') : '') : '',
                            label: item => `คะแนนเฉลี่ย ${item.parsed.y === null ? '-' : item.parsed.y.toFixed(2)}`
                        }
                    }
                },
                scales: {
                    y: {
                        min: 0,
                        max: 5,
                        ticks: { stepSize: 1 },
                        grid: { color: 'rgba(148, 163, 184, .22)' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const demographics = opVoiceDashboard?.demographics || {};
        const visit = opVoiceDashboard?.visit || {};

        createSelectedTrendChart();
        createSatisfactionLevelChart();

        createDoughnutChart(
            'genderChart',
            demographics?.gender?.labels || [],
            demographics?.gender?.data || [],
            ['#0ea5e9', '#ec4899', '#94a3b8']
        );

        createBarChart(
            'ageChart',
            demographics?.age?.labels || [],
            demographics?.age?.data || [],
            '#7c3aed'
        );

        createBarChart(
            'paymentChart',
            demographics?.payment?.labels || [],
            demographics?.payment?.data || [],
            chartPalette,
            true
        );

        createBarChart(
            'reasonChart',
            visit?.reasons_q6?.labels || [],
            visit?.reasons_q6?.data || [],
            '#1d4ed8',
            true
        );

        createBarChart(
            'waitTimeChart',
            visit?.wait_time_q30?.labels || [],
            visit?.wait_time_q30?.data || [],
            ['#16a34a', '#65a30d', '#f59e0b', '#ea580c', '#dc2626']
        );

        createSatisfactionChart();
    });
</script>

@endsection
