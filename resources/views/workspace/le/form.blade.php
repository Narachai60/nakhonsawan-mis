@extends('workspace.layout')
@section('workspace-content')
<header class="le-heading"><div><div class="le-eyebrow">สุขภาพประชากร / ข้อมูลรายปี</div><h1>{{ $dataset->exists ? 'แก้ไขข้อมูล LE' : 'เพิ่มข้อมูล LE' }}</h1><p class="le-muted">เว้นว่าง = ยังไม่มีข้อมูล · ใส่ 0 เมื่อยืนยันว่าไม่มีเหตุการณ์จริง</p></div><a class="le-btn le-btn-light" href="{{ route('workspace.le.index') }}">กลับรายการ</a></header>
@if($dataset->status === 'published')<div class="le-notice">ชุดนี้เผยแพร่อยู่ หากเลือกบันทึกฉบับร่างจะถอดข้อมูลปีนี้จากหน้าสาธารณะ เลือก “ตรวจสอบและเผยแพร่” เพื่อเผยแพร่ฉบับแก้ไขทันที</div>@endif
<form method="POST" action="{{ $dataset->exists ? route('workspace.le.update', $dataset) : route('workspace.le.store') }}">
@csrf @if($dataset->exists)@method('PUT')@endif
<input type="hidden" name="revision" value="{{ $dataset->revision }}">
<section class="le-section"><h2>1. ปีข้อมูลและแหล่งที่มา</h2><div class="le-fields">
<label>ปี พ.ศ. (ปีปฏิทิน)<input name="year_be" type="number" min="2500" max="{{ now()->year + 543 }}" value="{{ old('year_be', $dataset->year_ad + 543) }}" required></label>
<label class="le-wide">แหล่งข้อมูลและวันที่อ้างอิง<input name="source" maxlength="500" value="{{ old('source', $dataset->source) }}" placeholder="เช่น ทะเบียนราษฎร ประชากรกลางปี ณ ... และทะเบียนตายปี ..." required></label>
<label>เกิดมีชีพ ชาย (คน)<input name="births_male" type="number" min="0" max="10000000" value="{{ old('births_male', $dataset->births_male) }}"></label>
<label>เกิดมีชีพ หญิง (คน)<input name="births_female" type="number" min="0" max="10000000" value="{{ old('births_female', $dataset->births_female) }}"></label>
<label class="le-wide">หมายเหตุภายใน (ไม่เผยแพร่)<textarea name="notes" maxlength="4000" rows="3">{{ old('notes', $dataset->notes) }}</textarea></label>
</div><p class="le-muted le-small">นับผู้อยู่อาศัยในอำเภอแม่วงก์ รวมการเกิด/ตายนอกโรงพยาบาลของประชากรกลุ่มเดียวกัน ไม่รวมคนนอกพื้นที่เพียงเพราะมารับบริการ และไม่รวมทารกตายคลอดในยอดเกิดมีชีพ</p></section>
<section class="le-section"><h2>2. ประชากรกลางปีและผู้เสียชีวิตทุกสาเหตุ</h2><p class="le-muted">ใช้พื้นที่ ปี และนิยามประชากรเดียวกันทุกช่อง · ไม่ใช้ยอดผู้มารับบริการแทนประชากร</p>
<div class="le-table-wrap"><table class="le-input-table"><thead><tr><th rowspan="2" scope="col">ช่วงอายุ</th><th colspan="2" scope="colgroup">ชาย</th><th colspan="2" scope="colgroup">หญิง</th></tr><tr><th scope="col">ประชากร (คน)</th><th scope="col">ตาย (คน)</th><th scope="col">ประชากร (คน)</th><th scope="col">ตาย (คน)</th></tr></thead><tbody>
@foreach($bands as $age => $band)
<tr><th scope="row">{{ $band['label'] }}</th>
    @foreach(['male' => 'ชาย', 'female' => 'หญิง'] as $sex => $sexLabel)
        @foreach(['population' => 'ประชากร', 'deaths' => 'ตาย'] as $key => $keyLabel)
            <td><input type="number" min="0" max="10000000" step="1" name="ages[{{ $sex }}][{{ $age }}][{{ $key }}]" value="{{ old('ages.'.$sex.'.'.$age.'.'.$key, $ages[$sex][$age][$key] ?? null) }}" aria-label="{{ $keyLabel.' '.$sexLabel.' '.$band['label'] }}"></td>
        @endforeach
    @endforeach
</tr>
@endforeach
</tbody></table></div><p class="le-muted le-small">อายุต่ำกว่า 1 ปีและ 85 ปีขึ้นไปมีผลต่อ LE มาก หากประชากรช่วงใดเป็น 0 หรือไม่มีการตายในกลุ่ม 85+ ระบบจะยังไม่คำนวณทดแทน หากยืนยันว่า 85+ ตายเป็นศูนย์จริงและข้อมูลอื่นครบ สามารถเผยแพร่สถิติได้ โดย LE รายปีที่ปิดตารางไม่ได้จะแสดง “—” และอาจประเมินจากช่วงรวม 3/5 ปีได้เมื่อมีการตายสะสมเพียงพอ</p></section>
<section class="le-section"><details><summary><strong>3. รายละเอียดเกิด–ตายรายเดือน (กรอกเพิ่มได้)</strong></summary><p class="le-muted">หากกรอก ให้ครบทั้ง 12 เดือนและทั้ง 4 รายการ ยอดรวมต้องตรงข้อมูลรายปี หากยังไม่มีให้เว้นว่างทั้งหมด</p><div class="le-table-wrap"><table class="le-input-table"><thead><tr><th>เดือน</th><th>เกิดชาย</th><th>เกิดหญิง</th><th>ตายชาย</th><th>ตายหญิง</th></tr></thead><tbody>
@for($month = 1; $month <= 12; $month++)<tr><th scope="row">{{ $month }}</th>@foreach(\App\Services\LifeExpectancyInput::MONTH_FIELDS as $key)<td><input type="number" min="0" max="10000000" name="months[{{ $month }}][{{ $key }}]" value="{{ old('months.'.$month.'.'.$key, $months[$month][$key] ?? null) }}" aria-label="เดือน {{ $month }} {{ \App\Services\LifeExpectancyInput::MONTH_LABELS[$key] }}"></td>@endforeach</tr>@endfor
</tbody></table></div></details></section>
<section class="le-section"><details><summary><strong>4. สถานะสุขภาพสำหรับ HALE (ไม่บังคับ หากยังไม่มีผลสำรวจ)</strong></summary>
<p class="le-muted">ใช้ผลสำรวจที่เป็นตัวแทนประชากร รายอายุและเพศ คำนวณน้ำหนักสุขภาพเฉลี่ย H = Σ(น้ำหนักสถานะ × ความชุก) ระหว่าง 0–1 จากสถานะที่ไม่ซ้ำซ้อน ความชุกรวมเป็น 1 และคำนึงถึงภาวะป่วยร่วมแล้ว ไม่ใช่ร้อยละผู้ป่วยใน HOSxP หรือจำนวนโรค</p>
<div class="le-fields">
<label class="le-wide">แหล่งสำรวจ เครื่องมือ/น้ำหนัก และวิธีจัดการภาวะป่วยร่วม (เผยแพร่)<textarea name="health_source" maxlength="500" rows="3">{{ old('health_source', $dataset->health_source) }}</textarea></label>
<label>ปีสำรวจ พ.ศ.<input type="number" min="2500" max="{{ now()->year + 543 }}" name="health_year_be" value="{{ old('health_year_be', $dataset->health_year_ad ? $dataset->health_year_ad + 543 : null) }}"></label>
<label class="le-wide">ระดับพื้นที่ที่สำรวจเป็นตัวแทน<select name="health_scope"><option value="">ยังไม่ระบุ</option>@foreach(\App\Services\LifeExpectancyReport::HEALTH_SCOPES as $key => $label)<option value="{{ $key }}" {{ old('health_scope', $dataset->health_scope) === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></label>
</div><p class="le-small le-muted">ข้อมูลต่างปี/ต่างระดับพื้นที่จะแสดงข้อจำกัดบนหน้าสาธารณะ ปีสำรวจต้องไม่เกินปีตารางชีพ และไม่ใส่ข้อมูลบุคคลในแหล่งอ้างอิง</p>
<div class="le-table-wrap"><table class="le-input-table"><thead><tr><th>ช่วงอายุ</th><th>น้ำหนักสุขภาพ ชาย (0–1)</th><th>น้ำหนักสุขภาพ หญิง (0–1)</th></tr></thead><tbody>
@foreach($bands as $age => $band)
<tr><th scope="row">{{ $band['label'] }}</th>
@foreach(['male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label)
<td><input type="number" min="0" max="1" step="0.00000001" name="ages[{{ $sex }}][{{ $age }}][health_weight]" value="{{ old('ages.'.$sex.'.'.$age.'.health_weight', $ages[$sex][$age]['health_weight'] ?? null) }}" aria-label="น้ำหนักสุขภาพ {{ $label }} {{ $band['label'] }}"></td>
@endforeach
</tr>
@endforeach
</tbody></table></div><p class="le-small le-muted">เว้นว่างทั้งส่วนหากยังไม่มีข้อมูล ระบบจะคำนวณเฉพาะ LE หากเริ่มกรอก HALE ต้องครบ 38 ค่า พร้อมแหล่ง ปี และระดับพื้นที่ก่อนเผยแพร่ ศูนย์เป็นข้อมูลจริง ส่วนช่องว่างไม่ใช่สุขภาพสมบูรณ์ (1)</p>
</details></section>
<section class="le-section"><h2>ตรวจสอบก่อนเผยแพร่</h2><label class="le-check"><input type="checkbox" name="resident_confirm" value="1" {{ old('resident_confirm') ? 'checked' : '' }}>ยืนยันว่าข้อมูลเกิด ตาย และประชากรใช้พื้นที่และนิยามถิ่นที่อยู่เดียวกัน รวมการตายนอกโรงพยาบาล ไม่ใช่เฉพาะผู้ป่วยโรงพยาบาล</label><label class="le-check"><input type="checkbox" name="complete_confirm" value="1" {{ old('complete_confirm') ? 'checked' : '' }}>ตรวจข้อมูลครบปีปฏิทิน ทุกช่วงอายุ/เพศ การตกหล่นของการตาย และแหล่ง/ความเป็นตัวแทนของข้อมูลสุขภาพแล้ว (ถ้ามี)</label><p class="le-muted le-small">ผลเป็นค่าประมาณจากข้อมูลที่บันทึกตามวิธีตารางชีพ ยังไม่ปรับการตกหล่นแบบชุดประมาณการระดับประเทศ/จังหวัด และยังไม่มีช่วงความเชื่อมั่น</p>
<div class="le-actions"><button type="submit" name="intent" value="draft" class="le-btn le-btn-light">บันทึกฉบับร่าง</button><button type="submit" name="intent" value="publish" class="le-btn">ตรวจสอบและเผยแพร่</button>@if($dataset->exists)<a class="le-btn le-btn-light" href="{{ route('workspace.le.preview', $dataset) }}">ดูตัวอย่างที่บันทึกแล้ว</a>@endif</div></section>
</form>
@endsection
