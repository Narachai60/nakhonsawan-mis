@extends('layouts.app')
@section('body-class', 'le-layout')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/population-le.css') }}?v=2">
@endpush
@section('content')
<div class="le-page">
    <nav class="le-work-nav" aria-label="พื้นที่ทำงาน">
        <a href="{{ route('workspace.index') }}">พื้นที่ทำงาน</a>
        <a href="{{ route('le.dashboard') }}">ดูแดชบอร์ด LE</a>
        @if(auth('workspace')->check())
            <span class="le-work-user">{{ auth('workspace')->user()->firstname ?: auth('workspace')->user()->username }}</span>
            <form method="POST" action="{{ route('workspace.logout') }}">@csrf<button class="le-btn le-btn-light" type="submit">ออกจากระบบ</button></form>
        @endif
    </nav>
    @if(session('success'))<div class="le-notice le-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="le-notice le-error" role="alert" tabindex="-1"><strong>ยังบันทึกไม่สำเร็จ</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('workspace-content')
</div>
@endsection
