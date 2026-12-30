<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>เข้าสู่ระบบเจ้าหน้าที่ — ระบบข้อมูลโรงพยาบาลแม่วงก์</title>
    <style>
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            min-height: 100vh;
            font-family: "Leelawadee UI", "Sarabun", "Tahoma", -apple-system, sans-serif;
            background: linear-gradient(145deg, #eef4fa 0%, #e4edf7 50%, #e7f4f1 100%);
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 460px;
            background: #ffffff;
            border: 1px solid #dbe5f3;
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(15, 42, 95, 0.12);
            overflow: hidden;
        }
        .card-head {
            background: linear-gradient(135deg, #0f2a5f 0%, #1e4d8c 60%, #0f766e 100%);
            color: #ffffff;
            padding: 22px 26px 20px;
        }
        .badge {
            display: inline-block;
            font-size: 11.5px;
            font-weight: 700;
            background: rgba(255,255,255,0.18);
            border: 1px solid rgba(255,255,255,0.3);
            padding: 3px 10px;
            border-radius: 999px;
            margin-bottom: 8px;
        }
        .card-head h1 {
            margin: 0 0 4px;
            font-size: 20px;
            line-height: 1.3;
        }
        .card-head p {
            margin: 0;
            font-size: 13px;
            color: #e2e8f0;
            line-height: 1.45;
        }
        .card-body { padding: 20px 24px 24px; }
        .alert {
            padding: 10px 13px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.45;
            margin-bottom: 14px;
        }
        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
        }
        .alert-info {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
        }
        .alert-warn {
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
        }
        .provider-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 14px 18px;
            border-radius: 12px;
            text-decoration: none;
            color: #ffffff;
            font-size: 15.5px;
            font-weight: 800;
            background: linear-gradient(135deg, #047857 0%, #0f766e 55%, #0e7490 100%);
            box-shadow: 0 10px 22px rgba(4, 120, 87, 0.24);
        }
        .provider-btn:hover { filter: brightness(1.06); }
        .provider-btn svg {
            width: 22px;
            height: 22px;
            stroke: #ffffff;
            fill: none;
            stroke-width: 2.1;
            stroke-linecap: round;
            stroke-linejoin: round;
            flex-shrink: 0;
        }
        .provider-box {
            margin-top: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 12.5px;
            color: #334155;
            line-height: 1.5;
        }
        .provider-box ul {
            margin: 6px 0 0;
            padding-left: 18px;
        }
        .fallback-sep {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 18px 0 12px;
            font-size: 12px;
            font-weight: 700;
            color: #64748b;
        }
        .fallback-sep::before,
        .fallback-sep::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }
        .tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            margin-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }
        .tab-btn {
            appearance: none;
            border: 1px solid transparent;
            border-bottom: none;
            background: #f8fafc;
            color: #475569;
            padding: 9px 10px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            border-radius: 8px 8px 0 0;
        }
        .tab-btn.is-active {
            background: #ffffff;
            color: #0f2a5f;
            border-color: #e2e8f0;
            margin-bottom: -1px;
            padding-bottom: 10px;
        }
        .form-group { margin-bottom: 13px; }
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }
        .form-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-family: inherit;
            font-size: 14.5px;
            color: #0f172a;
            background: #ffffff;
        }
        .form-group input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
        }
        .hint {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 4px;
            line-height: 1.35;
        }
        .captcha-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 7px;
        }
        .captcha-box {
            border-radius: 8px;
            overflow: hidden;
            line-height: 0;
            flex-shrink: 0;
        }
        .captcha-refresh {
            appearance: none;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #334155;
            border-radius: 8px;
            padding: 8px 11px;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
            height: 54px;
        }
        .captcha-refresh:hover { background: #e2e8f0; }
        .submit-btn {
            width: 100%;
            appearance: none;
            border: none;
            border-radius: 11px;
            padding: 12px 16px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 800;
            color: #ffffff;
            background: linear-gradient(135deg, #0f2a5f, #1d4ed8);
            cursor: pointer;
            margin-top: 6px;
        }
        .submit-btn.is-teal {
            background: linear-gradient(135deg, #0f766e, #059669);
        }
        .foot-note {
            margin-top: 16px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
            font-size: 11.8px;
            color: #64748b;
            line-height: 1.5;
            text-align: center;
        }
        .back-link {
            display: inline-block;
            margin-top: 8px;
            color: #1d4ed8;
            text-decoration: none;
            font-weight: 700;
            font-size: 13px;
        }
        .back-link:hover { text-decoration: underline; }
        .pane[hidden] { display: none !important; }
    </style>
</head>
<body>
@php
    $resolvedProviderEnabled = $providerIdEnabled ?? true;
    $resolvedProviderConfigured = $providerIdConfigured ?? false;
    $resolvedProviderEnv = strtoupper((string) ($providerIdEnv ?? 'prd'));
    $resolvedProviderUrl = $providerIdRedirectUrl ?? route('provider-id.redirect', ['flow' => 'staff', 'next' => $nextUrl ?? '/queue-flow']);
    $resolvedFallbackLocal = (bool) ($fallbackLocalEnabled ?? false);
@endphp

<div class="card">
    <div class="card-head">
        <span class="badge">MOPH Provider ID • โรงพยาบาลแม่วงก์</span>
        <h1>ยืนยันตัวตนเจ้าหน้าที่</h1>
        <p>สำหรับเข้าดูข้อมูลรายเคส ไทม์ไลน์ และดาวน์โหลดรายงาน Excel (ภาพรวม KPI ยังเปิดดูได้ตามปกติ)</p>
    </div>

    <div class="card-body">
        @if(session('staff_auth_error'))
            <div class="alert alert-error" role="alert">{{ session('staff_auth_error') }}</div>
        @endif
        @if(session('staff_auth_notice'))
            <div class="alert alert-info" role="status">{{ session('staff_auth_notice') }}</div>
        @endif

        @if($resolvedProviderEnabled)
            @if(!$resolvedProviderConfigured)
                <div class="alert alert-warn" role="status">
                    ยังไม่ได้ตั้งค่า PROVIDER_ID_CLIENT_ID / PROVIDER_ID_CLIENT_SECRET ในไฟล์ .env (โหมด {{ $resolvedProviderEnv }}) กรุณาแจ้งฝ่าย IT ใส่ค่าหลังลงทะเบียนกับ Provider ID
                </div>
            @endif

            <a class="provider-btn" href="{{ $resolvedProviderUrl }}">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    <circle cx="12" cy="10" r="2.5"></circle>
                    <path d="M8.5 16c.8-1.6 2.1-2.4 3.5-2.4s2.7.8 3.5 2.4"></path>
                </svg>
                <span>เข้าสู่ระบบด้วย Provider ID</span>
            </a>

            <div class="provider-box">
                <strong>เงื่อนไขการเข้าใช้งานข้อมูลรายเคส (PDPA)</strong>
                <ul>
                    <li>ยืนยันตัวตนผ่านบัญชี <strong>Provider ID กระทรวงสาธารณสุข</strong></li>
                    <li>เฉพาะบุคลากรสังกัด <strong>โรงพยาบาลแม่วงก์ (11220)</strong> ที่มีสถานะ Active ใน HOSxP</li>
                    <li>บันทึกประวัติการเข้าดูและส่งออกไฟล์ทุกครั้งในระบบ Audit Log</li>
                </ul>
            </div>
        @endif

        @if($resolvedFallbackLocal)
            <div class="fallback-sep">โหมดสำรองฉุกเฉิน (บัญชี MIS เดิม)</div>

            <div class="tabs" role="tablist">
                <button type="button" class="tab-btn {{ $activeTab === 'login' ? 'is-active' : '' }}" data-tab="login" role="tab">
                    เข้าสู่ระบบ
                </button>
                <button type="button" class="tab-btn {{ $activeTab === 'setup' ? 'is-active' : '' }}" data-tab="setup" role="tab">
                    ตั้งรหัสผ่านครั้งแรก
                </button>
            </div>

            <form id="pane-login" class="pane" method="POST" action="{{ route('staff.login.submit') }}" {{ $activeTab === 'login' ? '' : 'hidden' }} autocomplete="off">
                @csrf
                <input type="hidden" name="next" value="{{ $nextUrl }}">

                <div class="form-group">
                    <label for="login-cid">เลขบัตรประชาชน (13 หลัก)</label>
                    <input id="login-cid" type="text" name="cid" inputmode="numeric" maxlength="17" placeholder="x-xxxx-xxxxx-xx-x" required>
                </div>

                <div class="form-group">
                    <label for="login-password">รหัสผ่านส่วนตัว</label>
                    <input id="login-password" type="password" name="password" placeholder="กรอกรหัสผ่านที่ตั้งไว้" required>
                </div>

                <div class="form-group">
                    <label for="login-captcha">ยืนยันตัวตน (CAPTCHA)</label>
                    <div class="captcha-row">
                        <div class="captcha-box" data-captcha-slot>{!! $captchaSvg !!}</div>
                        <button type="button" class="captcha-refresh" data-refresh-captcha>เปลี่ยนโจทย์</button>
                    </div>
                    <input id="login-captcha" type="text" name="captcha" inputmode="numeric" maxlength="4" placeholder="พิมพ์คำตอบตัวเลข" required>
                </div>

                <button type="submit" class="submit-btn">เข้าสู่ระบบด้วยบัญชีสำรอง</button>
            </form>

            <form id="pane-setup" class="pane" method="POST" action="{{ route('staff.setup.submit') }}" {{ $activeTab === 'setup' ? '' : 'hidden' }} autocomplete="off">
                @csrf
                <input type="hidden" name="next" value="{{ $nextUrl }}">

                <div class="form-group">
                    <label for="setup-cid">เลขบัตรประชาชน (13 หลัก)</label>
                    <input id="setup-cid" type="text" name="cid" inputmode="numeric" maxlength="17" placeholder="ตรวจสอบกับทะเบียนเจ้าหน้าที่ HOSxP" required>
                </div>

                <div class="form-group">
                    <label for="setup-dob">วันเดือนปีเกิด (ยืนยันครั้งแรก)</label>
                    <input id="setup-dob" type="text" name="birth_date" placeholder="เช่น 15/03/2530 หรือ 1987-03-15" required>
                </div>

                <div class="form-group">
                    <label for="setup-password">ตั้งรหัสผ่านส่วนตัวใหม่</label>
                    <input id="setup-password" type="password" name="password" placeholder="อย่างน้อย 8 ตัวอักษร (ตัวอักษรอังกฤษ + ตัวเลข)" required>
                </div>

                <div class="form-group">
                    <label for="setup-password-confirm">ยืนยันรหัสผ่านใหม่</label>
                    <input id="setup-password-confirm" type="password" name="password_confirmation" placeholder="พิมพ์รหัสผ่านใหม่อีกครั้ง" required>
                </div>

                <div class="form-group">
                    <label for="setup-captcha">ยืนยันตัวตน (CAPTCHA)</label>
                    <div class="captcha-row">
                        <div class="captcha-box" data-captcha-slot>{!! $captchaSvg !!}</div>
                        <button type="button" class="captcha-refresh" data-refresh-captcha>เปลี่ยนโจทย์</button>
                    </div>
                    <input id="setup-captcha" type="text" name="captcha" inputmode="numeric" maxlength="4" placeholder="พิมพ์คำตอบตัวเลข" required>
                </div>

                <button type="submit" class="submit-btn is-teal">ยืนยันตัวตนและตั้งรหัสผ่าน</button>
            </form>
        @endif

        <div class="foot-note">
            ระบบบันทึกประวัติการเข้าดูข้อมูลรายเคส (Audit Log) เพื่อความปลอดภัยตามมาตรฐาน PDPA<br>
            <a class="back-link" href="{{ url('/queue-flow') }}">← กลับหน้าภาพรวมระยะเวลารอคอย</a>
        </div>
    </div>
</div>

@if($resolvedFallbackLocal)
<script>
(function () {
    var btns = document.querySelectorAll('[data-tab]');
    var loginPane = document.getElementById('pane-login');
    var setupPane = document.getElementById('pane-setup');
    btns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = btn.getAttribute('data-tab');
            btns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            if (loginPane) loginPane.hidden = target !== 'login';
            if (setupPane) setupPane.hidden = target !== 'setup';
        });
    });

    function refreshCaptcha() {
        fetch('{{ route('staff.captcha') }}?_=' + Date.now(), {
            headers: { 'Accept': 'image/svg+xml' },
            cache: 'no-store'
        })
        .then(function (r) { return r.ok ? r.text() : ''; })
        .then(function (svg) {
            if (!svg) return;
            document.querySelectorAll('[data-captcha-slot]').forEach(function (slot) {
                slot.innerHTML = svg;
            });
        })
        .catch(function () {});
    }
    document.querySelectorAll('[data-refresh-captcha]').forEach(function (btn) {
        btn.addEventListener('click', refreshCaptcha);
    });
})();
</script>
@endif
</body>
</html>
