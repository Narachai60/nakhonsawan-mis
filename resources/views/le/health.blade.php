<section class="le-section le-health" aria-label="อายุคาดเฉลี่ยของการมีสุขภาวะ">
    <div class="le-chart-heading"><div><div class="le-eyebrow">มีชีวิตยืนยาว และมีสุขภาวะ</div><h2>LE กับ HALE ต่างกันอย่างไร</h2></div><label>ช่วงอายุ <select data-le-health-age><option value="0">เมื่อแรกเกิด</option><option value="60">เมื่ออายุ 60 ปี</option></select></label></div>
    <p class="le-muted">LE คือจำนวนปีที่คาดว่าจะมีชีวิตอยู่ต่อ ส่วน HALE คือจำนวนปีเทียบเท่าการมีสุขภาพสมบูรณ์ ส่วนต่างเป็นปีเทียบเท่าที่สูญเสียสุขภาวะ ไม่ใช่จำนวนปีป่วยจริงของบุคคล</p>
    @if($report['health']['available'])
        <div class="le-chart" data-le-chart="health"></div>
        <div class="le-table-wrap"><table class="le-health-values"><caption>ผลคำนวณจากข้อมูลพื้นที่ · หน่วยปี</caption><thead><tr><th>เพศ</th><th>LE แรกเกิด</th><th>HALE แรกเกิด</th><th>ส่วนต่าง</th><th>LE อายุ 60</th><th>HALE อายุ 60</th><th>ส่วนต่าง</th></tr></thead><tbody>
        @foreach(['all' => 'รวม', 'male' => 'ชาย', 'female' => 'หญิง'] as $sex => $label)
            <tr><th scope="row">{{ $label }}</th>
            @foreach(['e0', 'hale0', 'gap0', 'e60', 'hale60', 'gap60'] as $key)
                <td>{{ $report[$sex][$key] === null ? '—' : number_format($report[$sex][$key], 2) }}</td>
            @endforeach
            </tr>
        @endforeach
        </tbody></table></div>
        <p class="le-source">ข้อมูลสุขภาพ พ.ศ. {{ $dataset->health_year_ad + 543 }} · {{ \App\Services\LifeExpectancyReport::HEALTH_SCOPES[$dataset->health_scope] }} · {{ $dataset->health_source }}</p>
        @if($dataset->health_scope !== 'district' || $dataset->health_year_ad !== $dataset->year_ad)
            <div class="le-notice">HALE ใช้ข้อมูลสุขภาพต่างปีหรือตัวแทนพื้นที่ที่กว้างกว่าอำเภอ จึงยังไม่สะท้อนสถานะสุขภาพเฉพาะอำเภอแม่วงก์ในปีนี้โดยตรง</div>
        @endif
    @elseif($report['health']['inputs_valid'])
        <div class="le-health-empty"><span class="le-status">HALE ยังประเมินไม่ได้</span><h3>ข้อมูลสุขภาพครบ แต่ตารางชีพรายปียังคำนวณไม่ได้ครบทุกเพศ</h3><p>HALE ต้องใช้ค่า L และ l จากตารางชีพที่คำนวณได้ โปรดดูสาเหตุในส่วน LE ด้านบน ระบบจะไม่สร้างอัตราตายทดแทนเพื่อให้ได้ HALE</p></div>
    @else
        <div class="le-health-empty"><span class="le-status">HALE ยังประเมินไม่ได้</span><h3>ต้องมีข้อมูลสถานะสุขภาพรายอายุและเพศก่อน</h3><p>ขณะนี้มีน้ำหนักสุขภาพ {{ $report['health']['entered'] }} / 38 ช่วงอายุ–เพศ ต้องใช้ผลสำรวจที่เป็นตัวแทนประชากร พร้อมปีสำรวจและแหล่งที่มา ข้อมูลเกิด–ตายเพียงอย่างเดียวใช้คำนวณ HALE ไม่ได้</p><p class="le-small">ระบบจะไม่ใช้สัดส่วนผู้ป่วยในโรงพยาบาล หรือกำหนดน้ำหนักสุขภาพเป็น 1 แทนข้อมูลที่ยังไม่มี</p></div>
        @if($preview && $report['health']['entered'])<ul class="le-small">@foreach($report['health']['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @endif
</section>
<section class="le-section"><h2>คุณภาพข้อมูลและการตีความผล</h2><div class="le-quality-grid">
    <div><strong>{{ $report['quality']['complete_rows'] }} / 38</strong><span>แถวประชากรและตายที่มีข้อมูล</span></div>
    <div><strong>{{ $report['quality']['zero_death_rows'] }}</strong><span>ช่วงอายุ–เพศที่รายงานตายเป็นศูนย์</span></div>
    <div><strong>{{ $report['quality']['infant_deaths'] === null ? '—' : number_format($report['quality']['infant_deaths']) }}</strong><span>ผู้เสียชีวิตอายุต่ำกว่า 1 ปี</span></div>
    <div><strong>ยังไม่ปรับ</strong><span>การตกหล่นของการตาย / ความไม่แน่นอน</span></div>
</div><p class="le-small le-muted">จำนวนช่องที่กรอกครบไม่ยืนยันความครบถ้วนของทะเบียนตาย ศูนย์หมายถึงไม่มีรายงานตายในช่องนั้น ผลระดับอำเภอผันผวนได้ โดยเฉพาะช่วงต้นชีวิตและอายุสูงมาก ไม่มีช่วงความเชื่อมั่น จึงไม่ใช้จัดอันดับหรือตัดสินผลนโยบายจากความต่างปีเดียว</p></section>
