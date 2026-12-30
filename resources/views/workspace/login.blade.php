@extends('workspace.layout')
@section('workspace-content')
@php
    $resolvedProviderEnabled = $providerIdEnabled ?? true;
    $resolvedProviderConfigured = $providerIdConfigured ?? false;
    $resolvedProviderEnv = strtoupper((string) ($providerIdEnv ?? 'prd'));
    $resolvedProviderUrl = $providerIdRedirectUrl ?? route('provider-id.redirect', ['flow' => 'workspace']);
    $resolvedFallbackLocal = (bool) ($fallbackLocalEnabled ?? false);
@endphp
<div class="le-login">
    <div class="le-eyebrow">MAEWONG MIS • PROVIDER ID</div>
    <h1>เข้าสู่พื้นที่ทำงาน</h1>
    <p class="le-muted">จัดการข้อมูลตามหมวดงานที่ได้รับสิทธิ์ ด้วยบัญชี Provider ID โรงพยาบาลแม่วงก์ (11220)</p>

    @if ($resolvedProviderEnabled)
        @if (!$resolvedProviderConfigured)
            <div class="le-provider-warn" role="status">
                ยังไม่ได้ตั้งค่า PROVIDER_ID_CLIENT_ID / PROVIDER_ID_CLIENT_SECRET ในไฟล์ .env (โหมด {{ $resolvedProviderEnv }}) กรุณาแจ้งฝ่าย IT ใส่ค่าหลังลงทะเบียนกับ Provider ID
            </div>
        @endif

        <a href="{{ $resolvedProviderUrl }}" class="le-provider-btn">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                <circle cx="12" cy="10" r="2.5"></circle>
                <path d="M8.5 16c.8-1.6 2.1-2.4 3.5-2.4s2.7.8 3.5 2.4"></path>
            </svg>
            <span>เข้าสู่ระบบด้วย Provider ID</span>
        </a>
    @endif

    @if ($resolvedFallbackLocal)
        <div class="le-fallback-sep">โหมดสำรองฉุกเฉิน (บัญชี MIS เดิม)</div>
        <form method="POST" action="{{ route('workspace.login') }}" class="le-form-stack">
            @csrf
            <label>ชื่อผู้ใช้หรืออีเมล<input name="identity" value="{{ old('identity') }}" autocomplete="username" required maxlength="254"></label>
            <label>รหัสผ่าน<input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label>
            <button type="submit" class="le-btn">เข้าสู่ระบบด้วยบัญชีสำรอง</button>
        </form>
    @endif

    <p class="le-muted le-small">สิทธิ์เข้าใช้งานพื้นที่ทำงานกำหนดโดยผู้ดูแลระบบของหน่วยบริการ (ต้องสังกัด รพ.แม่วงก์ 11220 และมีสิทธิ์ในระบบ Workspace)</p>
</div>
@endsection
