<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>ตั้งค่าความปลอดภัยระดับสูง (2FA) — โรงพยาบาลแม่วงก์</title>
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
        .enroll-card {
            width: 100%;
            max-width: 560px;
            background: #ffffff;
            border: 1px solid #d5e2f2;
            border-radius: 20px;
            box-shadow: 0 22px 48px rgba(15, 42, 95, 0.14);
            overflow: hidden;
        }
        .enroll-header {
            background: linear-gradient(135deg, #0f2a5f 0%, #1e4d8c 55%, #0f766e 100%);
            color: #ffffff;
            padding: 22px 24px 20px;
        }
        .header-row {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .header-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.28);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .header-icon svg {
            width: 24px;
            height: 24px;
            stroke: #ffffff;
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .enroll-header h1 {
            margin: 0;
            font-size: 19px;
            font-weight: 700;
            line-height: 1.3;
        }
        .enroll-header p {
            margin: 3px 0 0;
            font-size: 13px;
            color: #dbeafe;
        }
        .staff-chip {
            margin-top: 12px;
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border-radius: 10px;
            background: rgba(15, 23, 42, 0.28);
            border: 1px solid rgba(255, 255, 255, 0.22);
            font-size: 12.5px;
            color: #f8fafc;
        }
        .staff-chip strong {
            font-weight: 700;
        }
        .enroll-body {
            padding: 22px 24px 24px;
        }
        .alert {
            padding: 11px 14px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 16px;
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
        .alert-warning {
            background: #fffbeb;
            border: 1px solid #fcd34d;
            color: #92400e;
        }
        .alert-success {
            background: #f0fdf4;
            border: 1px solid #86efac;
            color: #166534;
        }
        .step-box {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #f8fafc;
            padding: 16px 18px;
            margin-bottom: 16px;
        }
        .step-title {
            margin: 0 0 8px;
            font-size: 15px;
            font-weight: 700;
            color: #0f2a5f;
        }
        .rules-list {
            margin: 0 0 12px;
            padding-left: 18px;
            font-size: 12.5px;
            color: #475569;
        }
        .rules-list li {
            margin-bottom: 3px;
        }
        .form-group {
            margin-bottom: 13px;
        }
        .form-group:last-child {
            margin-bottom: 0;
        }
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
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
        }
        .form-control:focus {
            outline: none;
            border-color: #1e4d8c;
            box-shadow: 0 0 0 3px rgba(30, 77, 140, 0.15);
        }
        .qr-layout {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 16px;
            margin: 12px 0 14px;
        }
        .qr-frame {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 10px;
            flex-shrink: 0;
            line-height: 0;
        }
        .qr-image {
            display: block;
            width: 176px;
            height: 176px;
        }
        .qr-instructions {
            flex: 1 1 220px;
            min-width: 0;
            font-size: 13px;
            color: #334155;
        }
        .qr-instructions ol {
            margin: 0 0 10px;
            padding-left: 18px;
        }
        .qr-instructions li {
            margin-bottom: 4px;
        }
        .secret-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: #ffffff;
            border: 1px dashed #94a3b8;
            border-radius: 9px;
            padding: 8px 10px;
        }
        .secret-code {
            font-family: Consolas, 'Courier New', monospace;
            font-size: 13px;
            font-weight: 700;
            color: #0f2a5f;
            letter-spacing: 0.06em;
            word-break: break-all;
        }
        .btn-copy-sm {
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            color: #1e293b;
            border-radius: 7px;
            padding: 5px 10px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            flex-shrink: 0;
        }
        .btn-copy-sm:hover {
            background: #e2e8f0;
        }
        .recovery-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin: 14px 0 16px;
            padding: 14px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
        }
        .recovery-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 9px 12px;
            background: #ffffff;
            border: 1px solid #dbe4f0;
            border-radius: 8px;
            font-family: Consolas, 'Courier New', monospace;
            font-size: 15px;
            font-weight: 700;
            color: #0f2a5f;
            letter-spacing: 0.08em;
        }
        .recovery-num {
            font-family: inherit;
            font-size: 11px;
            color: #64748b;
            min-width: 18px;
        }
        .action-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }
        .btn-secondary {
            flex: 1 1 140px;
            padding: 10px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #ffffff;
            color: #1e293b;
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 700;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }
        .btn-secondary:hover {
            background: #f1f5f9;
        }
        .btn-primary {
            display: block;
            width: 100%;
            padding: 12px 16px;
            border: none;
            border-radius: 11px;
            background: linear-gradient(135deg, #0f2a5f 0%, #1e4d8c 60%, #0f766e 100%);
            color: #ffffff;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            box-shadow: 0 10px 20px rgba(15, 42, 95, 0.22);
        }
        .btn-primary:hover {
            filter: brightness(1.06);
        }
        .btn-primary:disabled {
            opacity: 0.65;
            cursor: wait;
        }
        .enroll-footer {
            margin-top: 14px;
            text-align: center;
        }
        .cancel-link {
            color: #475569;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .cancel-link:hover {
            color: #0f2a5f;
            text-decoration: underline;
        }
        .copy-feedback {
            font-size: 12px;
            color: #0f766e;
            font-weight: 700;
            margin-bottom: 10px;
            min-height: 18px;
        }
        @media (max-width: 480px) {
            .recovery-grid { grid-template-columns: 1fr; }
            .enroll-header { padding: 18px; }
            .enroll-body { padding: 18px; }
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .enroll-card { box-shadow: none; border: 1px solid #94a3b8; max-width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
@php
    $resolvedError = $errorMsg ?? session('error') ?? (isset($errors) && $errors->any() ? $errors->first() : null);
    $resolvedNotice = $noticeMsg ?? session('notice') ?? null;
    $resolvedDisplayName = $displayName ?? 'เจ้าหน้าที่โรงพยาบาลแม่วงก์';
    $resolvedMaskedCid = $maskedCid ?? '-';
    $hasRecoveryCodes = !empty($recoveryCodes) && is_array($recoveryCodes);
@endphp

<main class="enroll-card">
    <header class="enroll-header">
        <div class="header-row">
            <div class="header-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
            </div>
            <div>
                <h1>{{ $hasRecoveryCodes ? 'บันทึกรหัสกู้คืน 2FA (แสดงเพียงครั้งเดียว)' : 'ตั้งค่าความปลอดภัยครั้งแรก (High-Security 2FA)' }}</h1>
                <p>ระบบตารางนัดหมายผู้ป่วย โรงพยาบาลแม่วงก์</p>
            </div>
        </div>
        <div class="staff-chip">
            <span>เจ้าหน้าที่: <strong>{{ $resolvedDisplayName }}</strong></span>
            <span>•</span>
            <span>เลขบัตรฯ: <strong>{{ $resolvedMaskedCid }}</strong></span>
        </div>
    </header>

    <section class="enroll-body">
        @if ($hasRecoveryCodes)
            <div class="alert alert-success" role="status">
                <strong>ตั้งค่าความปลอดภัยสำเร็จแล้ว!</strong> บัญชีของคุณพร้อมเข้าใช้งานตารางนัดหมายผู้ป่วยด้วย 2FA ทุกครั้ง
            </div>

            <div class="alert alert-warning" role="alert">
                <strong>คำเตือนสำคัญ:</strong> กรุณาพิมพ์หรือจดบันทึกรหัสกู้คืนทั้ง {{ count($recoveryCodes) }} ชุดด้านล่างเก็บไว้ในที่ปลอดภัย ระบบจะแสดงครั้งนี้เพียงครั้งเดียวเท่านั้น หากทำเครื่องมือถือ Authenticator สูญหาย สามารถใช้รหัสเหล่านี้แทนรหัส 6 หลักได้ (ใช้ได้ชุดละ 1 ครั้ง)
            </div>

            <div id="apptRecoveryList" class="recovery-grid" aria-label="รายการรหัสกู้คืน 2FA">
                @foreach ($recoveryCodes as $idx => $code)
                    <div class="recovery-item" data-code="{{ $code }}">
                        <span class="recovery-num">{{ $idx + 1 }}.</span>
                        <span>{{ $code }}</span>
                    </div>
                @endforeach
            </div>

            <div id="apptCopyStatus" class="copy-feedback" aria-live="polite"></div>

            <div class="action-row no-print">
                <button type="button" id="apptPrintRecoveryBtn" class="btn-secondary">พิมพ์รหัสกู้คืน</button>
                <button type="button" id="apptCopyRecoveryBtn" class="btn-secondary">คัดลอกรหัสทั้งหมด</button>
            </div>

            <a href="{{ route('appointments.index') }}" class="btn-primary no-print">ฉันบันทึกรหัสเรียบร้อยแล้ว — เข้าสู่ตารางนัดหมาย →</a>
        @else
            @if (!empty($resolvedError))
                <div class="alert alert-error" role="alert">{{ $resolvedError }}</div>
            @endif

            @if (!empty($resolvedNotice))
                <div class="alert alert-notice" role="status">{{ $resolvedNotice }}</div>
            @endif

            <form id="apptEnrollForm" method="POST" action="{{ route('appointments.enroll.submit') }}" autocomplete="off">
                @csrf

                @if (!empty($needsPasswordUpgrade))
                    <div class="step-box">
                        <h2 class="step-title">ยกระดับรหัสผ่านส่วนตัว (นโยบายความปลอดภัยระดับสูง)</h2>
                        <ul class="rules-list">
                            <li>ความยาวอย่างน้อย 10 ตัวอักษร</li>
                            <li>ต้องมีตัวอักษรพิมพ์ใหญ่ (A–Z), พิมพ์เล็ก (a–z) และตัวเลข (0–9)</li>
                            <li>ห้ามใช้เลขบัตรประชาชน หรือวันเดือนปีเกิดเป็นส่วนหนึ่งของรหัสผ่าน</li>
                        </ul>

                        <div class="form-group">
                            <label for="apptNewPassword">รหัสผ่านใหม่</label>
                            <input
                                id="apptNewPassword"
                                name="new_password"
                                type="password"
                                class="form-control"
                                autocomplete="new-password"
                                minlength="10"
                                maxlength="128"
                                placeholder="ตั้งรหัสผ่านใหม่อย่างน้อย 10 ตัวอักษร"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="apptNewPasswordConfirm">ยืนยันรหัสผ่านใหม่</label>
                            <input
                                id="apptNewPasswordConfirm"
                                name="new_password_confirmation"
                                type="password"
                                class="form-control"
                                autocomplete="new-password"
                                minlength="10"
                                maxlength="128"
                                placeholder="กรอกรหัสผ่านใหม่อีกครั้ง"
                                required
                            >
                        </div>
                    </div>
                @endif

                @if (!empty($needsTotpSetup))
                    <div class="step-box">
                        <h2 class="step-title">เปิดใช้งานยืนยันตัวตน 2 ชั้น (Authenticator 2FA แบบออฟไลน์)</h2>

                        <div class="qr-layout">
                            <div class="qr-frame">
                                <img src="{{ $qrDataUri ?? '' }}" alt="QR 2FA" class="qr-image">
                            </div>
                            <div class="qr-instructions">
                                <ol>
                                    <li>เปิดแอป <strong>Google Authenticator</strong> หรือ <strong>Microsoft Authenticator</strong> บนมือถือ</li>
                                    <li>เลือก <strong>สแกน QR Code</strong> ด้านซ้าย (สร้างแบบออฟไลน์ภายในระบบ)</li>
                                    <li>หากสแกนไม่ได้ ให้กรอกรหัสลับ (Base32) ด้านล่างด้วยตนเอง</li>
                                </ol>
                                <div class="secret-box">
                                    <code id="apptManualSecret" class="secret-code">{{ $manualSecret ?? '' }}</code>
                                    <button type="button" id="apptCopySecretBtn" class="btn-copy-sm">คัดลอก</button>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="apptEnrollTotp">รหัสยืนยัน 6 หลักจากแอป Authenticator</label>
                            <input
                                id="apptEnrollTotp"
                                name="totp_code"
                                type="text"
                                class="form-control"
                                inputmode="numeric"
                                maxlength="6"
                                autocomplete="one-time-code"
                                placeholder="กรอกรหัสตัวเลข 6 หลักที่แสดงบนแอป"
                                required
                            >
                        </div>
                    </div>
                @endif

                <button type="submit" id="apptEnrollSubmitBtn" class="btn-primary">บันทึกและเปิดใช้งานความปลอดภัย</button>
            </form>

            <footer class="enroll-footer">
                <a class="cancel-link" href="{{ route('appointments.login') }}">← ยกเลิกและกลับหน้าเข้าสู่ระบบ</a>
            </footer>
        @endif
    </section>
</main>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    'use strict';

    var printBtn = document.getElementById('apptPrintRecoveryBtn');
    if (printBtn) {
        printBtn.addEventListener('click', function () {
            window.print();
        });
    }

    function copyText(text, onDone) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                onDone(true);
            }).catch(function () {
                onDone(false);
            });
            return;
        }
        try {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', 'readonly');
            document.body.appendChild(ta);
            ta.select();
            var ok = document.execCommand('copy');
            document.body.removeChild(ta);
            onDone(!!ok);
        } catch (e) {
            onDone(false);
        }
    }

    var copySecretBtn = document.getElementById('apptCopySecretBtn');
    var secretEl = document.getElementById('apptManualSecret');
    if (copySecretBtn && secretEl) {
        copySecretBtn.addEventListener('click', function () {
            copyText((secretEl.textContent || '').trim(), function (ok) {
                copySecretBtn.textContent = ok ? 'คัดลอกแล้ว' : 'คัดลอกไม่สำเร็จ';
                window.setTimeout(function () {
                    copySecretBtn.textContent = 'คัดลอก';
                }, 2000);
            });
        });
    }

    var copyRecBtn = document.getElementById('apptCopyRecoveryBtn');
    var recList = document.getElementById('apptRecoveryList');
    var copyStatus = document.getElementById('apptCopyStatus');
    if (copyRecBtn && recList) {
        copyRecBtn.addEventListener('click', function () {
            var nodes = recList.querySelectorAll('.recovery-item');
            var lines = [];
            for (var i = 0; i < nodes.length; i += 1) {
                var c = nodes[i].getAttribute('data-code');
                if (c) {
                    lines.push(c);
                }
            }
            copyText(lines.join('\n'), function (ok) {
                if (copyStatus) {
                    copyStatus.textContent = ok
                        ? 'คัดลอกรหัสกู้คืนทั้งหมดลงคลิปบอร์ดแล้ว กรุณานำไปเก็บในที่ปลอดภัย'
                        : 'ไม่สามารถคัดลอกอัตโนมัติได้ กรุณาจดบันทึกหรือกดปุ่มพิมพ์';
                }
            });
        });
    }

    var enrollForm = document.getElementById('apptEnrollForm');
    var enrollSubmit = document.getElementById('apptEnrollSubmitBtn');
    if (enrollForm && enrollSubmit) {
        enrollForm.addEventListener('submit', function () {
            enrollSubmit.disabled = true;
            enrollSubmit.textContent = 'กำลังบันทึกการตั้งค่า...';
        });
    }
}());
</script>
</body>
</html>
