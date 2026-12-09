@extends('layouts.theme')

@section('pagetitle', 'Request APIs')

@section('activemenu_api', 'mm-active')
@section('activemenu_api_request', 'mm-active')
<!--@section('activemenu_api_request', Request::is('api/request') ? 'mm-active' : '') <!-- ตั้งคลาส mm-active สำหรับเมนูนี้ถ้า URL ตรงกัน -->-->

@section('content')

<div class="app-page-title">
    <div class="page-title-wrapper">
        <div class="page-title-heading">
            <div class="page-title-icon">
                <i class="fa fa-hospital icon-gradient bg-malibu-beach"></i>
            </div>
            <div>
                <h4><strong>@yield('pagetitle')</strong></h4>
                <div class="page-title-subheading">Nakhonsawan</div>
            </div>
        </div>

    </div>
</div>

<div class="app-page-content">

@dump('Connection API Failed !')

</div>

@endsection
