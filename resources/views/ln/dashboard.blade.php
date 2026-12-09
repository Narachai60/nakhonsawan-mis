@extends('layouts.app')

@section('content')

<style>
    .learning-webview-page,
    .learning-webview-page * {
        box-sizing: border-box;
    }

    .learning-webview-page {
        min-height: calc(100vh - 60px);
        padding: 26px;
        background: #f4f7fb;
        color: #0f172a;
    }

    .learning-webview-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 18px;
    }

    .learning-webview-title {
        margin: 0 0 6px;
        font-size: 30px;
        font-weight: 950;
        color: #0f2a5f;
    }

    .learning-webview-subtitle {
        color: #64748b;
        font-size: 14px;
        line-height: 1.6;
    }

    .learning-webview-chip-wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .learning-webview-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border: 1px solid #dbeafe;
        border-radius: 999px;
        background: #eef4ff;
        color: #1d4ed8;
        font-size: 12px;
        font-weight: 850;
        white-space: nowrap;
    }

    .learning-webview-card {
        overflow: hidden;
        border: 1px solid #e8eef8;
        border-radius: 22px;
        background: #ffffff;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.06);
    }

    .learning-webview-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 16px;
        border-bottom: 1px solid #e2e8f0;
        background: #fbfdff;
    }

    .learning-webview-source {
        min-width: 0;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .learning-webview-source strong {
        color: #334155;
    }

    .learning-webview-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 9px;
        flex: 0 0 auto;
    }

    .learning-webview-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 38px;
        padding: 0 13px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 850;
        text-decoration: none;
        cursor: pointer;
        transition: .15s ease;
    }

    .learning-webview-btn:hover {
        background: #f1f5f9;
        color: #0f172a;
        text-decoration: none;
    }

    .learning-webview-btn-primary {
        border-color: #1d4ed8;
        background: #1d4ed8;
        color: #ffffff;
    }

    .learning-webview-btn-primary:hover {
        border-color: #1e40af;
        background: #1e40af;
        color: #ffffff;
    }

    .learning-webview-frame-wrap {
        position: relative;
        width: 100%;
        min-height: calc(100vh - 250px);
        background: #f8fafc;
    }

    .learning-webview-loading {
        position: absolute;
        inset: 0;
        z-index: 2;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 25px;
        color: #64748b;
        background: #f8fafc;
        text-align: center;
        transition: opacity .25s ease, visibility .25s ease;
    }

    .learning-webview-loading.is-hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }

    .learning-webview-spinner {
        width: 34px;
        height: 34px;
        border: 4px solid #dbeafe;
        border-top-color: #1d4ed8;
        border-radius: 50%;
        animation: learning-webview-spin .8s linear infinite;
    }

    @keyframes learning-webview-spin {
        to { transform: rotate(360deg); }
    }

    .learning-webview-frame {
        display: block;
        width: 100%;
        min-height: calc(100vh - 250px);
        height: 900px;
        border: 0;
        background: #ffffff;
    }

    .learning-webview-help {
        margin-top: 16px;
        padding: 13px 15px;
        border: 1px solid #bfdbfe;
        border-radius: 16px;
        background: #eff6ff;
        color: #1e40af;
        font-size: 13px;
        line-height: 1.55;
    }

    .learning-webview-help strong {
        color: #1e3a8a;
    }

    @media (max-width: 900px) {
        .learning-webview-page {
            padding: 14px;
        }

        .learning-webview-header {
            flex-direction: column;
        }

        .learning-webview-chip-wrap {
            justify-content: flex-start;
        }

        .learning-webview-toolbar {
            align-items: flex-start;
            flex-direction: column;
        }

        .learning-webview-frame-wrap,
        .learning-webview-frame {
            min-height: 720px;
            height: 720px;
        }
    }

    @media (max-width: 560px) {
        .learning-webview-title {
            font-size: 24px;
        }

        .learning-webview-actions {
            width: 100%;
        }

        .learning-webview-btn {
            flex: 1;
        }

        .learning-webview-frame-wrap,
        .learning-webview-frame {
            min-height: 650px;
            height: 650px;
        }
    }
</style>

<div class="learning-webview-page mis-page">
    <div class="learning-webview-header">
        <div>
            <h1 class="learning-webview-title">E-Learning Dashboard</h1>
            <div class="learning-webview-subtitle">
                Dashboard การเรียนรู้ออนไลน์และการพัฒนาศักยภาพบุคลากรโรงพยาบาล
            </div>
        </div>

        <div class="learning-webview-chip-wrap">
            <span class="learning-webview-chip">E-Learning</span>
            <span class="learning-webview-chip">บุคลากรโรงพยาบาล</span>
            <span class="learning-webview-chip">WebView</span>
        </div>
    </div>

    <section class="learning-webview-card">
        <div class="learning-webview-toolbar">
            <div class="learning-webview-source">
                แหล่งข้อมูล:
                <strong>{{ $sourceUrl }}</strong>
            </div>

            <div class="learning-webview-actions">
                <button
                    type="button"
                    class="learning-webview-btn learning-webview-btn-primary"
                    id="learningRefreshButton"
                >
                    <i class="fas fa-sync-alt"></i>
                    โหลดใหม่
                </button>

                <a
                    href="{{ $sourceUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="learning-webview-btn"
                >
                    <i class="fas fa-external-link-alt"></i>
                    เปิดระบบ E-Learning
                </a>
            </div>
        </div>

        <div class="learning-webview-frame-wrap">
            <div class="learning-webview-loading" id="learningLoading">
                <div class="learning-webview-spinner"></div>
                <div>
                    <strong>กำลังโหลด E-Learning Dashboard</strong><br>
                    กรุณารอสักครู่
                </div>
            </div>

            <iframe
                id="learningDashboardFrame"
                class="learning-webview-frame"
                src="{{ $sourceUrl }}"
                title="E-Learning Dashboard"
                referrerpolicy="strict-origin-when-cross-origin"
                allowfullscreen
            ></iframe>
        </div>
    </section>

    <div class="learning-webview-help">
        <strong>หมายเหตุ:</strong>
        หากระบบต้นทางไม่อนุญาตให้แสดงใน WebView
        ให้กดปุ่ม <strong>“เปิดระบบ E-Learning”</strong> เพื่อเปิดในแท็บใหม่
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const frame = document.getElementById('learningDashboardFrame');
        const loading = document.getElementById('learningLoading');
        const refreshButton = document.getElementById('learningRefreshButton');

        if (!frame || !loading || !refreshButton) {
            return;
        }

        function showLoading() {
            loading.classList.remove('is-hidden');
        }

        function hideLoading() {
            loading.classList.add('is-hidden');
        }

        frame.addEventListener('load', hideLoading);

        refreshButton.addEventListener('click', function () {
            showLoading();

            const sourceUrl = @json($sourceUrl);
            const separator = sourceUrl.includes('?') ? '&' : '?';

            frame.src = sourceUrl + separator + '_webview_refresh=' + Date.now();
        });

        window.setTimeout(hideLoading, 12000);
    });
</script>

@endsection
