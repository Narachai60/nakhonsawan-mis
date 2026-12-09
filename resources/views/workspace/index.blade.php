@extends('workspace.layout')
@section('workspace-content')
<header class="le-heading"><div><div class="le-eyebrow">พื้นที่ทำงานส่วนบุคคล</div><h1>เลือกหมวดงาน</h1><p class="le-muted">โรงพยาบาลแม่วงก์ · แสดงเฉพาะงานที่บัญชีนี้ได้รับสิทธิ์</p></div></header>
@forelse(config('workspace.categories') as $categoryKey => $category)
    @php($items = array_filter($modules, fn($module) => $module['category'] === $categoryKey))
    @if(count($items))
    <section class="le-section"><h2>{{ $category['title'] }}</h2><p class="le-muted">{{ $category['description'] }}</p>
        <div class="le-module-grid">@foreach($items as $module)<a class="le-module" href="{{ route($module['route']) }}"><span class="le-module-icon" aria-hidden="true">LE</span><h3>{{ $module['title'] }}</h3><p>{{ $module['description'] }}</p><span>เปิดหมวดงาน →</span></a>@endforeach</div>
    </section>
    @endif
@empty
@endforelse
@if(!count($modules))<div class="le-empty"><h2>ยังไม่มีหมวดงานที่ได้รับสิทธิ์</h2><p>ติดต่อผู้ดูแลระบบเพื่อเพิ่มสิทธิ์ให้บัญชีนี้</p></div>@endif
@endsection
