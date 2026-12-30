<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>ยืนยันตัวตนเข้าดูตารางนัดหมาย — โรงพยาบาลแม่วงก์</title>
    <style nonce="{{ $cspNonce ?? '' }}">
        *, *::before, *::after { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            min-height: 100vh;
            font-family: 'Sarabun', 'Noto Sans Thai', 'Segoe UI', Tahoma, sans-serif;
            background: linear-gradient(145deg, #e8f0fa 0%, #edf4f9 52%, #e6f4f1 100%);
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 14px;
            line-height: 1.5;
        }
        .login-card {
            width: 100%;
            max-width: 470px;
            background: #ffffff;
            border: 1px solid #d5e2f2;
            border-radius: 20px;
            box-shadow: 0 22px 48px rgba(15, 42, 95, 0.14);
            overflow: hidden;
        }
        .login-header {
            background: linear-gradient(135deg, #0f2a5f 0%, #1e4d8c 58%, #0f766e 100%);
            color: #ffffff;
            padding: 22px 24px 20px;
        }
        .header-top {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
        }
        .shield-badge {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.3);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .shield-badge svg {
            width: 24px;
            height: 24px;
            stroke: #ffffff;
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .login-header h1 {
            margin: 0;
            font-size: 19px;
            font-weight: 700;
            line-height: 1.3;
        }
        .login-header .subtitle {
            margin: 2px 0 0;
            font-size: 13px;
            color: #dbeafe;
        }
        .security-strip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 6px;
            padding: 5px 11px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.28);
            border: 1px solid rgba(255, 255, 255, 0.24);
            font-size: 11.5px;
            font-weight: 600;
            color: #f0fdf4;
        }
        .login-body {
            padding: 20px 24px 22px;
        }
        .alert {
            padding: 10px 13px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.45;
            margin-bottom: 14px;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }
        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
        }
        .alert-notice {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
        }
        .alert-warn {
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
        }
        .provider-id-panel {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .provider-id-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 14px 18px;
            border-radius: 12px;
            text-decoration: none;
            background: linear-gradient(135deg, #047857 0%, #0f766e 55%, #0e7490 100%);
            color: #ffffff;
            font-size: 15.5px;
            font-weight: 700;
            box-shadow: 0 10px 22px rgba(4, 120, 87, 0.25);
            transition: filter 0.15s ease, transform 0.15s ease;
        }
        .provider-id-btn:hover {
            filter: brightness(1.06);
        }
        .provider-id-btn svg {
            width: 22px;
            height: 22px;
            stroke: #ffffff;
            fill: none;
            stroke-width: 2.1;
            stroke-linecap: round;
            stroke-linejoin: round;
            flex-shrink: 0;
        }
        .provider-meta-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 12.5px;
            color: #334155;
        }
        .provider-meta-title {
            font-weight: 700;
            color: #0f2a5f;
            margin-bottom: 6px;
        }
        .provider-meta-list {
            margin: 0;
            padding-left: 18px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .fallback-divider {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 18px 0 14px;
            font-size: 12px;
            font-weight: 700;
            color: #64748b;
        }
        .fallback-divider::before,
        .fallback-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }
        .form-group {
            margin-bottom: 14px;
        }
        .form-group label {
            display: block;
            font-size: 13.5px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }
        .input-wrap {
            position: relative;
        }
        .form-control {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-family: inherit;
            font-size: 14.5px;
            color: #0f172a;
            background: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .form-control.has-toggle {
            padding-right: 66px;
        }
        .form-control:focus {
            outline: none;
            border-color: #1e4d8c;
            box-shadow: 0 0 0 3px rgba(30, 77, 140, 0.15);
        }
        .toggle-pw-btn {
            position: absolute;
            top: 50%;
            right: 8px;
            transform: translateY(-50%);
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #334155;
            border-radius: 7px;
            padding: 4px 9px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .toggle-pw-btn:hover {
            background: #e2e8f0;
        }
        .field-hint {
            margin-top: 4px;
            font-size: 11.8px;
            color: #64748b;
        }
        .captcha-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }
        .captcha-frame {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #f8fafc;
            overflow: hidden;
            line-height: 0;
            flex-shrink: 0;
            min-width: 180px;
            min-height: 54px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .captcha-frame img {
            display: block;
            width: 180px;
            height: 54px;
        }
        .captcha-refresh-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 54px;
            padding: 0 13px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #f8fafc;
            color: #1e293b;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .captcha-refresh-btn:hover {
            background: #e2e8f0;
        }
        .captcha-refresh-btn svg {
            width: 15px;
            height: 15px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2.1;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .submit-btn {
            width: 100%;
            margin-top: 4px;
            padding: 12px 16px;
            border: none;
            border-radius: 11px;
            background: linear-gradient(135deg, #0f2a5f 0%, #1e4d8c 65%, #0f766e 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 10px 20px rgba(15, 42, 95, 0.22);
            transition: filter 0.15s ease, opacity 0.15s ease;
        }
        .submit-btn:hover {
            filter: brightness(1.06);
        }
        .submit-btn:disabled {
            opacity: 0.65;
            cursor: wait;
        }
        .login-footer {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 12.5px;
            color: #475569;
        }
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #1e4d8c;
            font-weight: 700;
            text-decoration: none;
            font-size: 13px;
        }
        .back-link:hover {
            text-decoration: underline;
        }
        .policy-note {
            margin-top: 10px;
            font-size: 11.5px;
            color: #64748b;
        }
        @media (max-width: 460px) {
            .login-header { padding: 18px 18px 16px; }
            .login-body { padding: 18px 18px 20px; }
            .captcha-row { flex-wrap: wrap; }
            .captcha-refresh-btn { height: 42px; width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
@php
    $resolvedError = $errorMsg ?? session('error') ?? (isset($errors) && $errors->any() ? $errors->first() : null);
    $resolvedNotice = $noticeMsg ?? session('notice') ?? session('status') ?? null;
    $resolvedCaptchaUrl = $captchaUrl ?? route('appointments.captcha');
    $resolvedProviderEnabled = $providerIdEnabled ?? true;
    $resolvedProviderConfigured = $providerIdConfigured ?? false;
    $resolvedProviderEnv = strtoupper((string) ($providerIdEnv ?? 'prd'));
    $resolvedProviderUrl = $providerIdRedirectUrl ?? route('provider-id.redirect', ['flow' => 'appointments']);
    $resolvedFallbackLocal = (bool) ($fallbackLocalEnabled ?? false);
@endphp

<main class="login-card" aria-label="ยืนยันตัวตนเข้าสู่ระบบตารางนัดหมายผู้ป่วย">
    <header class="login-header">
        <div class="header-top">
            <div class="shield-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    <path d="M9 12l2 2 4-4"></path>
                </svg>
            </div>
            <div>
                <h1>ตารางนัดหมายผู้ป่วย (ว่าง / เต็ม)</h1>
                <p class="subtitle">โรงพยาบาลแม่วงก์ • ยืนยันตัวตนเจ้าหน้าที่ทุกครั้งก่อนเข้าดู</p>
            </div>
        </div>
        <div class="security-strip">
            MOPH Provider ID • รพ.แม่วงก์ (11220) • Zero-PII • ล็อกอัตโนมัติใน 5 นาที
        </div>
    </header>

    <section class="login-body">
        @if (!empty($resolvedError))
            <div class="alert alert-error" role="alert">{{ $resolvedError }}</div>
        @endif

        @if (!empty($resolvedNotice))
            <div class="alert alert-notice" role="status">{{ $resolvedNotice }}</div>
        @endif

        @if ($resolvedProviderEnabled)
            <div class="provider-id-panel">
                @if (!$resolvedProviderConfigured)
                    <div class="alert alert-warn" role="status">
                        ยังไม่ได้ตั้งค่า PROVIDER_ID_CLIENT_ID / PROVIDER_ID_CLIENT_SECRET ในไฟล์ .env (โหมด {{ $resolvedProviderEnv }}) กรุณาแจ้งฝ่าย IT ใส่ค่าหลังลงทะเบียนกับ Provider ID
                    </div>
                @endif

                <a class="provider-id-btn" href="{{ $resolvedProviderUrl }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <circle cx="12" cy="10" r="2.5"></circle>
                        <path d="M8.5 16c.8-1.6 2.1-2.4 3.5-2.4s2.7.8 3.5 2.4"></path>
                    </svg>
                    <span>เข้าสู่ระบบด้วย Provider ID</span>
                </a>

                <div class="provider-meta-box">
                    <div class="provider-meta-title">มาตรการความปลอดภัยหน้าตารางนัดหมาย</div>
                    <ul class="provider-meta-list">
                        <li>ยืนยันตัวตนด้วยบัญชีบุคลากรกระทรวงสาธารณสุข (Health ID / Provider ID) ทุกครั้ง</li>
                        <li>อนุญาตเฉพาะเจ้าหน้าที่สังกัด <strong>โรงพยาบาลแม่วงก์ (11220)</strong> ที่มีสถานะ Active ใน HOSxP</li>
                        <li>ล็อกหน้าจออัตโนมัติเมื่อไม่ใช้งาน 5 นาที (สูงสุด 15 นาที) และบันทึก PDPA Audit Log</li>
                    </ul>
                </div>
            </div>
        @endif

        @if ($resolvedFallbackLocal)
            <div class="fallback-divider">โหมดสำรองฉุกเฉิน (รหัสผ่าน MIS + 2FA)</div>
            <form id="apptLoginForm" method="POST" action="{{ route('appointments.login.submit') }}" autocomplete="off">
                @csrf

                <div class="form-group">
                    <label for="apptCid">เลขบัตรประชาชน 13 หลัก</label>
                    <input
                        id="apptCid"
                        name="cid"
                        type="text"
                        class="form-control"
                        inputmode="numeric"
                        maxlength="17"
                        autocomplete="off"
                        placeholder="กรอกเลขบัตรประชาชน 13 หลัก"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="apptPassword">รหัสผ่านส่วนตัว MIS</label>
                    <div class="input-wrap">
                        <input
                            id="apptPassword"
                            name="password"
                            type="password"
                            class="form-control has-toggle"
                            autocomplete="current-password"
                            placeholder="กรอกรหัสผ่านส่วนตัว (ไม่ใช่รหัส HOSxP)"
                            required
                        >
                        <button type="button" id="apptTogglePwBtn" class="toggle-pw-btn" aria-label="แสดงหรือซ่อนรหัสผ่าน">แสดง</button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="apptTotpCode">รหัสยืนยัน 2FA 6 หลัก หรือรหัสกู้คืน</label>
                    <input
                        id="apptTotpCode"
                        name="totp_code"
                        type="text"
                        class="form-control"
                        maxlength="16"
                        autocomplete="one-time-code"
                        placeholder="6 หลักจาก Authenticator (เว้นว่างได้เฉพาะครั้งแรก)"
                    >
                </div>

                <div class="form-group">
                    <label for="apptCaptchaInput">รหัสป้องกันบอท (CAPTCHA)</label>
                    <div class="captcha-row">
                        <div class="captcha-frame">
                            <img
                                id="apptCaptchaImg"
                                src="{{ $resolvedCaptchaUrl }}"
                                data-base-url="{{ $resolvedCaptchaUrl }}"
                                alt="CAPTCHA"
                                width="180"
                                height="54"
                            >
                        </div>
                        <button type="button" id="apptCaptchaRefreshBtn" class="captcha-refresh-btn">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <polyline points="23 4 23 10 17 10"></polyline>
                                <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path>
                            </svg>
                            เปลี่ยนโจทย์
                        </button>
                    </div>
                    <input
                        id="apptCaptchaInput"
                        name="captcha"
                        type="text"
                        class="form-control"
                        inputmode="numeric"
                        maxlength="10"
                        autocomplete="off"
                        placeholder="กรอกผลลัพธ์จากภาพด้านบน"
                        required
                    >
                </div>

                <button type="submit" id="apptLoginSubmitBtn" class="submit-btn">ยืนยันตัวตนด้วยบัญชีสำรอง</button>
            </form>
        @endif

        <footer class="login-footer">
            <a class="back-link" href="{{ route('dashboard') }}">← กลับหน้าหลัก MIS Dashboard</a>
            <div class="policy-note">
                ข้อมูลแสดงเฉพาะจำนวนนัดหมายและโควตาแบบรวม (Zero-PII) และบันทึก Log การเข้าใช้งานตามมาตรฐาน PDPA
            </div>
        </footer>
    </section>
</main>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    'use strict';

    try {
        window.sessionStorage.removeItem('mwg_appt_win_tok');
    } catch (e) {}

    var img = document.getElementById('apptCaptchaImg');
    var refreshBtn = document.getElementById('apptCaptchaRefreshBtn');
    var captchaInput = document.getElementById('apptCaptchaInput');

    if (refreshBtn && img) {
        refreshBtn.addEventListener('click', function () {
            var baseUrl = img.getAttribute('data-base-url') || img.getAttribute('src') || '';
            var sep = baseUrl.indexOf('?') >= 0 ? '&' : '?';
            img.src = baseUrl + sep + 't=' + String(Date.now());
            if (captchaInput) {
                captchaInput.value = '';
                captchaInput.focus();
            }
        });
    }

    var pwInput = document.getElementById('apptPassword');
    var toggleBtn = document.getElementById('apptTogglePwBtn');
    if (pwInput && toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            var show = pwInput.type === 'password';
            pwInput.type = show ? 'text' : 'password';
            toggleBtn.textContent = show ? 'ซ่อน' : 'แสดง';
        });
    }

    var form = document.getElementById('apptLoginForm');
    var submitBtn = document.getElementById('apptLoginSubmitBtn');
    if (form && submitBtn) {
        form.addEventListener('submit', function () {
            submitBtn.disabled = true;
            submitBtn.textContent = 'กำลังตรวจสอบสิทธิ์...';
        });
    }
}());
</script>
</body>
</html>
