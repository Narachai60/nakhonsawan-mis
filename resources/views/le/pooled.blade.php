@if(!($preview ?? false))
<section class="le-section"><div class="le-chart-heading"><div><div class="le-eyebrow">ดูภาพระยะยาวของพื้นที่ขนาดเล็ก</div><h2>LE จากอัตราตายรวมหลายปี</h2></div><form method="GET" action="{{ route('le.dashboard') }}" class="le-year-form le-no-print"><input type="hidden" name="year" value="{{ $dataset->year_ad + 543 }}"><label for="leSpan">ช่วงข้อมูล</label><select name="span" id="leSpan"><option value="3" {{ $span === 3 ? 'selected' : '' }}>3 ปี</option><option value="5" {{ $span === 5 ? 'selected' : '' }}>5 ปี</option></select><button class="le-btn le-btn-light" type="submit">แสดงผล</button></form></div>
<p class="le-muted">พ.ศ. {{ $dataset->year_ad + 543 - $span + 1 }}–{{ $dataset->year_ad + 543 }} · ใช้ยอดตายรวม ÷ ผลรวมประชากรกลางปี (ปีคน) ในแต่ละอายุและเพศ แล้วสร้างตารางชีพใหม่</p>
@if($pooled && $pooled['valid'])
    <div class="le-pool-grid">
    @foreach(['all' => 'รวมทุกเพศ', 'male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label)
        <article><span>{{ $label }} · LE เมื่อแรกเกิด</span><strong>{{ number_format($pooled['report'][$sex]['e0'], 2) }} <small>ปี</small></strong><p>อายุ 60 ปี อยู่ต่ออีก {{ $pooled['report'][$sex]['e60'] === null ? '—' : number_format($pooled['report'][$sex]['e60'], 2) }} ปี</p></article>
    @endforeach
    </div>
@else
    <div class="le-health-empty">{{ $pooled && count($pooled['missing']) ? 'ยังไม่มีข้อมูลที่เผยแพร่ครบปี พ.ศ. '.implode(', ', $pooled['missing']) : 'ข้อมูลรายอายุ/เพศยังไม่เพียงพอหรือปิดตารางชีพของช่วงนี้ไม่ได้' }} · ระบบไม่เติมปีที่ขาดหรือเฉลี่ยค่า LE รายปี</div>
@endif
<p class="le-small le-muted">เป็นทางเลือกเสริมของระบบเพื่อลดความผันผวนของอัตราตาย ไม่ใช่แบบจำลอง Bayesian ในรายงาน ต้องตรวจว่าทุกปีใช้ขอบเขตพื้นที่และนิยามประชากรเดียวกัน และยังไม่ปรับการตกหล่น การรวมปีอาจกลบเหตุการณ์สำคัญ จึงควรอ่านคู่กับแนวโน้มรายปี</p></section>
@endif
