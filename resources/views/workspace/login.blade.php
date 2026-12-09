@extends('workspace.layout')
@section('workspace-content')
<div class="le-login">
    <div class="le-eyebrow">MAEWONG MIS</div><h1>เข้าสู่พื้นที่ทำงาน</h1>
    <p class="le-muted">จัดการข้อมูลตามหมวดงานที่ได้รับสิทธิ์ ด้วยบัญชี MIS ของคุณ</p>
    <form method="POST" action="{{ route('workspace.login') }}" class="le-form-stack">
        @csrf
        <label>ชื่อผู้ใช้หรืออีเมล<input name="identity" value="{{ old('identity') }}" autocomplete="username" required maxlength="254" autofocus></label>
        <label>รหัสผ่าน<input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label>
        <button type="submit" class="le-btn">เข้าสู่ระบบ</button>
    </form>
    <p class="le-muted le-small">บัญชีและสิทธิ์ใช้งานออกให้โดยผู้ดูแลระบบของหน่วยบริการ</p>
</div>
@endsection
