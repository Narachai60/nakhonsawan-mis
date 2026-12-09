@extends('layouts.app')
@section('body-class', 'le-layout')
@push('styles')<link rel="stylesheet" href="{{ asset('css/population-le.css') }}?v=2">@endpush
@section('content')
@php
    $preview = $preview ?? false;
    $fmt = fn($v, $decimals = 0) => $v === null ? 'ยังไม่มีข้อมูล' : number_format($v, $decimals);
    $chartRows = $dataset ? $dataset->ageRows->map(fn($r) => ['age' => $r->age_start, 'sex' => $r->sex, 'population' => $r->population, 'deaths' => $r->deaths])->all() : [];
    $chartMonths = $dataset ? $dataset->monthRows->map(fn($r) => ['month' => $r->month, 'births_male' => $r->births_male, 'births_female' => $r->births_female, 'deaths_male' => $r->deaths_male, 'deaths_female' => $r->deaths_female])->all() : [];
    $healthChart = null;
    if ($report && $report['health']['available']) foreach (['all', 'male', 'female'] as $sex) $healthChart[$sex] = array_intersect_key($report[$sex], array_flip(['e0', 'e60', 'hale0', 'hale60']));
    $chartData = ['trend' => $trend, 'rows' => $chartRows, 'months' => $chartMonths, 'bands' => \App\Services\LifeTableCalculator::bands(), 'health' => $healthChart];
@endphp
<div class="le-page">
<header class="le-heading"><div><div class="le-eyebrow">สุขภาพประชากร · {{ config('workspace.area') }}</div><h1>อายุคาดเฉลี่ยและการมีสุขภาวะ <span class="le-muted">LE / HALE</span></h1><p class="le-muted">อำเภอแม่วงก์ · ความยืนยาวของชีวิต และจำนวนปีเทียบเท่าที่มีสุขภาพสมบูรณ์</p></div><div class="le-actions le-no-print"><a class="le-btn le-btn-light" href="{{ route('workspace.le.index') }}">จัดการข้อมูล</a><button class="le-btn" type="button" data-le-print>พิมพ์สรุป</button></div></header>
@if($preview)<div class="le-notice le-no-print"><strong>ตัวอย่างสำหรับผู้มีสิทธิ์</strong> · แสดงเฉพาะข้อมูลที่บันทึกแล้ว สถานะ {{ $dataset->status === 'published' ? 'เผยแพร่' : 'ฉบับร่าง ยังไม่เปิดสาธารณะ' }} · <a href="{{ route('workspace.le.edit', $dataset) }}">กลับไปแก้ไข</a></div>@endif
<div class="le-toolbar"><div><span class="le-status">ตารางชีพช่วงเวลา 19 ช่วงอายุ</span> <span class="le-muted le-small">ปีปฏิทิน ม.ค.–ธ.ค. · ผลประมาณการของพื้นที่</span></div>
@if(!$preview && count($years))<form method="GET" action="{{ route('le.dashboard') }}" class="le-year-form"><label for="leYear">ปี พ.ศ.</label><select id="leYear" name="year">@foreach($years as $year)<option value="{{ $year + 543 }}" {{ (int)request('year', $dataset ? $dataset->year_ad + 543 : 0) === $year + 543 ? 'selected' : '' }}>{{ $year + 543 }}</option>@endforeach</select><button class="le-btn le-btn-light" type="submit">แสดงผล</button></form>@elseif($dataset)<strong>พ.ศ. {{ $dataset->year_ad + 543 }}</strong>@endif</div>
@if(!$dataset)
<section class="le-empty"><div class="le-empty-icon" aria-hidden="true">LE</div><h2>{{ $unavailable ? 'ยังไม่พร้อมแสดงข้อมูล' : 'ยังไม่มีข้อมูลที่เผยแพร่สำหรับปีนี้' }}</h2><p>{{ $unavailable ? 'ไม่สามารถอ่านข้อมูลสถิติได้ในขณะนี้ กรุณาลองใหม่ภายหลัง' : 'ผู้มีสิทธิ์สามารถเข้าสู่พื้นที่ทำงาน ดาวน์โหลดเทมเพลต และเริ่มบันทึกข้อมูลได้' }}</p><a class="le-btn le-no-print" href="{{ route('workspace.le.index') }}">เข้าสู่พื้นที่ทำงาน</a></section>
@else
<section class="le-kpis" aria-label="อายุคาดเฉลี่ย">
@foreach(['all' => ['รวมทุกเพศ', 'le-kpi-main'], 'male' => ['ชาย', 'le-kpi-male'], 'female' => ['หญิง', 'le-kpi-female']] as $sex => $meta)
<article class="le-kpi {{ $meta[1] }}"><div>{{ $meta[0] }}</div><div class="le-kpi-number">{{ $report[$sex]['e0'] === null ? '—' : number_format($report[$sex]['e0'], 2) }} <small>ปี</small></div><p>อายุคาดเฉลี่ยเมื่อแรกเกิด</p><span class="le-kpi-sub">อายุ 60 ปี คาดว่าจะอยู่ต่ออีก {{ $report[$sex]['e60'] === null ? '—' : number_format($report[$sex]['e60'], 2) }} ปี</span></article>
@endforeach
<article class="le-kpi le-kpi-light"><div>ประชากรกลางปี</div><div class="le-kpi-number">{{ $report['totals']['population'] === null ? '—' : number_format($report['totals']['population']) }} <small>คน</small></div><p>ฐานคำนวณของ พ.ศ. {{ $dataset->year_ad + 543 }}</p><span class="le-kpi-sub">รวมชายและหญิงทุกช่วงอายุ</span></article>
</section>
@if(!$report['all']['valid'] || !$report['male']['valid'] || !$report['female']['valid'])
<div class="le-notice le-error"><strong>บางค่ายังคำนวณไม่ได้</strong><ul>
@foreach(['all' => 'รวม', 'male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label)
    @foreach($report[$sex]['errors'] as $message)
        <li>{{ $label }}: {{ $message }}</li>
    @endforeach
@endforeach
</ul></div>
@endif
@include('le.health')
<section class="le-mini-grid" aria-label="สถิติชีพ">
<article class="le-mini"><span>เกิดมีชีพ</span><strong>{{ $fmt($report['totals']['births']) }} <small>คน</small></strong><p>ชาย {{ $fmt($dataset->births_male) }} · หญิง {{ $fmt($dataset->births_female) }}</p></article>
<article class="le-mini"><span>เสียชีวิตทุกสาเหตุ</span><strong>{{ $fmt($report['totals']['deaths']) }} <small>คน</small></strong><p>นับตามอายุเมื่อเสียชีวิตของประชากรพื้นที่</p></article>
<article class="le-mini"><span>อัตราเกิด / อัตราตายอย่างหยาบ</span><strong>{{ $fmt($report['totals']['birth_rate'], 2) }} / {{ $fmt($report['totals']['death_rate'], 2) }}</strong><p>ต่อประชากรกลางปี 1,000 คน</p></article>
<article class="le-mini"><span>อัตราตายทารก</span><strong>{{ $fmt($report['totals']['infant_mortality'], 2) }}</strong><p>ตายอายุต่ำกว่า 1 ปี ต่อเกิดมีชีพ 1,000 คน</p></article>
</section>
@include('le.pooled')
<div class="le-chart-grid"><section class="le-section"><div class="le-chart-heading"><h2>แนวโน้มอายุคาดเฉลี่ย</h2><label>ช่วงอายุ <select data-le-trend-age><option value="0">เมื่อแรกเกิด</option><option value="60">เมื่ออายุ 60 ปี</option></select></label></div><div class="le-chart" data-le-chart="trend"></div><p class="le-muted le-small">รวมทุกเพศคำนวณตารางชีพใหม่จากยอดประชากรและตายรวม · กราฟแสดงเฉพาะปีที่เผยแพร่</p></section>
<section class="le-section"><h2>โครงสร้างประชากรตามอายุ</h2><div class="le-chart le-chart-tall" data-le-chart="pyramid"></div></section></div>
<div class="le-chart-grid"><section class="le-section"><h2>อัตราตายจำเพาะอายุ</h2><div class="le-chart le-chart-tall" data-le-chart="mortality"></div><p class="le-muted le-small">ผู้เสียชีวิต ÷ ประชากรกลางปีในเพศ/ช่วงอายุเดียวกัน × 1,000</p></section><section class="le-section"><h2>เกิด–ตายรายเดือน</h2><div class="le-chart" data-le-chart="monthly"></div><p class="le-muted le-small">เพิ่มตามธรรมชาติ {{ $fmt($report['totals']['natural_change']) }} คน (เกิดมีชีพ − เสียชีวิต) · ไม่รวมการย้ายเข้าออก</p></section></div>
<section class="le-section"><div class="le-chart-heading"><h2>ตารางชีพและรายละเอียดการคำนวณ</h2><label class="le-no-print">เพศ <select data-le-sex><option value="all">รวมทุกเพศ</option><option value="male">ชาย</option><option value="female">หญิง</option></select></label></div>
@foreach(['all' => 'รวมทุกเพศ', 'male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label)
<div data-le-table="{{ $sex }}" {{ $sex === 'all' ? '' : 'hidden' }}>
@if($report[$sex]['valid'])<div class="le-table-wrap"><table class="le-life-table"><caption>{{ $label }} · พ.ศ. {{ $dataset->year_ad + 543 }} · radix 100,000</caption><thead><tr><th>อายุ</th><th>ประชากร P</th><th>ตาย D</th><th>อัตราตาย m</th><th>โอกาสตาย q</th><th>รอดชีวิต l</th><th>ตายในตาราง d</th><th>ปีคน L</th><th>ปีคนสะสม T</th><th>LE (ปี)</th></tr></thead><tbody>@foreach($report[$sex]['rows'] as $row)<tr><th scope="row">{{ $row['label'] }}</th><td>{{ number_format($row['population']) }}</td><td>{{ number_format($row['deaths']) }}</td><td>{{ number_format($row['mx'], 6) }}</td><td>{{ number_format($row['qx'], 6) }}</td><td>{{ number_format($row['lx'], 2) }}</td><td>{{ number_format($row['dx'], 2) }}</td><td>{{ number_format($row['Lx'], 2) }}</td><td>{{ number_format($row['Tx'], 2) }}</td><td><strong>{{ $row['ex'] === null ? '—' : number_format($row['ex'], 2) }}</strong></td></tr>@endforeach</tbody></table></div>@else<p class="le-muted">ข้อมูล{{ $label }}ยังไม่เพียงพอสำหรับตารางชีพ</p>@endif</div>
@endforeach</section>
@if($report['health']['available'])
<section class="le-section le-audit"><details><summary><strong>ตรวจสอบขั้นตอนคำนวณ HALE (วิธีซัลลิแวน)</strong></summary><p class="le-muted le-small">H = น้ำหนักสุขภาพเฉลี่ยรายอายุ · YLH = L × H · HALE อายุ x = ผลรวม YLH ตั้งแต่อายุ x ÷ l อายุ x · รวมเพศถ่วง H ด้วยประชากรชาย–หญิงรายอายุ แล้วใช้ตารางชีพรวม</p>
@foreach(['all' => 'รวมทุกเพศ', 'male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label)
<div class="le-table-wrap"><table><caption>{{ $label }}</caption><thead><tr><th>อายุ</th><th>น้ำหนักสุขภาพ H</th><th>ปีคน L</th><th>ปีคนสุขภาวะ YLH</th><th>LE (ปี)</th><th>HALE (ปี)</th></tr></thead><tbody>
@foreach($report[$sex]['rows'] as $row)
<tr><th>{{ $row['label'] }}</th><td>{{ number_format($row['health_weight'], 4) }}</td><td>{{ number_format($row['Lx'], 2) }}</td><td>{{ number_format($row['YLHx'], 2) }}</td><td>{{ $row['ex'] === null ? '—' : number_format($row['ex'], 2) }}</td><td>{{ $row['hale'] === null ? '—' : number_format($row['hale'], 2) }}</td></tr>
@endforeach
</tbody></table></div>
@endforeach
</details></section>
@endif
<div class="le-source">แหล่งข้อมูล: {{ $dataset->source }} · เผยแพร่ {{ $dataset->published_at ? $dataset->published_at->format('d/m/Y H:i') : 'ยังเป็นฉบับร่าง' }} · พ.ศ. {{ $dataset->year_ad + 543 }}</div>
@endif
@include('le.context')
<section class="le-section le-method"><h2>วิธีคำนวณและการอ่านค่า</h2><p>ใช้ตารางชีพแบบย่อ 19 ช่วงอายุ ตั้งแต่ต่ำกว่า 1 ปี ถึง 85 ปีขึ้นไป อ้างอิงบทความ <a href="{{ \App\Services\LifeTableCalculator::SOURCE }}" target="_blank" rel="noopener">การคำนวณอายุคาดเฉลี่ยโดยวิธีตารางชีพ (วารสารวิชาการสาธารณสุข 2567)</a> โดยผู้เขียนจากกองระบาดวิทยาและสำนักงานพัฒนานโยบายสุขภาพระหว่างประเทศ</p><p>HALE ใช้วิธีซัลลิแวนจากรายงาน LE/HALE ของประชากรไทย พ.ศ. 2562–2565 หน้า 5–6: H = Σ(น้ำหนักสถานะสุขภาพ × ความชุกของสถานะนั้น) และ YLH = L × H โดยความชุกต้องรวมเป็น 1 และพิจารณาภาวะป่วยร่วม ไม่ใช้ผลรวมความชุกของแต่ละโรคที่นับคนซ้ำ</p><details><summary>สูตรและข้อจำกัดของผลระดับอำเภอ</summary><p>m = D/P, q = n×m ÷ [1+(1−a)×n×m], d = l×q, L = n×(l ถัดไป+a×d), T = ผลรวม L ตั้งแต่อายุนั้น และ LE = T/l โดย a เท่ากับ 0.1, 0.4, 0.5 สำหรับต่ำกว่า 1 ปี, 1–4 ปี และตั้งแต่ 5 ปี ตามลำดับ กลุ่ม 85+ ใช้ q=1 และ L=l/m</p><p>ค่า LE เป็นอายุคาดเฉลี่ยภายใต้อัตราตายของปีนั้น ไม่ใช่อายุเฉลี่ยของผู้เสียชีวิตหรือการทำนายอายุรายบุคคล ข้อมูลอำเภอขนาดเล็กอาจผันผวนมาก โดยเฉพาะทารกและอายุ 85+ ไม่ควรสรุปความแตกต่างระหว่างปีว่าเกิดผลนโยบายโดยตรง</p><p>ระบบนี้ยังไม่ปรับการตกหล่นของการตาย ไม่ใช้แบบจำลองปรับระดับจังหวัด และยังไม่แสดงช่วงความเชื่อมั่น จึงเป็นผลประมาณการจากข้อมูลพื้นที่ ไม่ใช่ค่าทางการ LE/HALE ของกระทรวงฯ <a href="https://data.go.th/th/dataset/le-hale" target="_blank" rel="noopener">ดูรายละเอียดชุด LE/HALE ของไทย</a></p></details></section>
</div>
<script type="application/json" id="le-chart-data">@json($chartData)</script>
@endsection
@push('scripts')<script src="{{ asset('js/population-le.js') }}?v=2" defer></script>@endpush
