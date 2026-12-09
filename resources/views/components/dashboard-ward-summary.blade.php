<section class="dws-section" aria-label="สรุปหอผู้ป่วยในและ HOME WARD">
    <header class="dws-heading"><h2>ผู้ป่วยที่รับไว้ดูแล</h2><p>แยกการใช้เตียงในโรงพยาบาล และการดูแลที่บ้าน</p></header>
    @if (!$wardOverview['available'])
        <div class="dws-unavailable" role="status">ยังอ่านข้อมูลหอผู้ป่วยใน / HOME WARD ไม่สำเร็จ กรุณาโหลดหน้าใหม่</div>
    @else
        <div class="dws-grid">
        @foreach (['inpatient'=>'หอผู้ป่วยใน', 'home_ward'=>'HOME WARD'] as $kind=>$title)
            @php
                $data = $wardOverview[$kind];
                $isHome = $kind === 'home_ward';
                $capacity = $isHome ? $data['capacity'] : $data['occupancy_base_beds'];
                $used = $isHome ? $data['patients'] : $data['active_beds'];
                $free = $isHome ? $data['remaining'] : $data['base_beds_remaining'];
                $excess = $isHome ? 0 : $data['over_capacity_beds'];
                $percent = $data['occupancy_percent'];
                $fill = $percent === null ? 0 : min(100, $percent);
                $circumference = 2 * pi() * 52;
                $dash = $capacity > 0 ? min($used, $capacity) / $capacity * $circumference : 0;
                $overflowCircumference = 2 * pi() * 65;
                $overflowDash = $excess > 0 ? min(1, $excess / $capacity) * $overflowCircumference : 0;
            @endphp
            <article class="dws-card {{ $isHome ? 'dws-home' : 'dws-inpatient' }} {{ $excess > 0 ? 'dws-over-capacity' : '' }}" data-ward-summary="{{ $kind }}">
                <div class="dws-card-header"><div class="dws-card-title"><span class="dws-icon" aria-hidden="true"><i class="fas {{ $isHome ? 'fa-house-medical' : 'fa-hospital' }}"></i></span><div><h3>{{ $title }}</h3><span>{{ $isHome ? 'ดูแลต่อเนื่องที่บ้าน' : 'เตียงหลัก + เตียงแทรก T' }}</span></div></div><span class="dws-badge">{{ $percent === null ? '—' : number_format($percent, 1).'%' }}<small>{{ $isHome ? 'ตามจำนวนรองรับ' : 'อัตราครองเตียงรวม' }}</small></span></div>
                <div class="dws-content">
                    <div class="dws-main">
                        <div class="dws-patients"><strong data-field="patients">{{ number_format($data['patients']) }}</strong><span>ผู้ป่วยปัจจุบัน <b>ราย</b></span></div>
                        @if ($isHome)
                            <p class="dws-capacity">จำนวนรองรับ <b data-field="capacity">{{ $capacity === null ? 'ไม่ระบุ' : number_format($capacity) }}</b> ราย</p>
                            <div class="dws-bed-row"><span>รับดูแลอยู่</span><strong>{{ number_format($data['patients']) }} ราย</strong></div><div class="dws-bed-row"><span>จำนวนรองรับคงเหลือ</span><strong>{{ $free === null ? '—' : number_format($free) }} ราย</strong></div>
                        @else
                            <p class="dws-capacity">เตียงหลัก <b data-field="capacity">{{ number_format($data['regular_beds']) }}</b> เตียง · เตียงแทรก T <b data-field="supplemental-beds">{{ number_format($data['supplemental_beds']) }}</b> เตียง</p>
                            <div class="dws-bed-row"><span><i class="dws-dot"></i>เตียงหลัก</span><strong data-field="regular-patients">{{ number_format($data['regular_patients']) }} ราย</strong><small>ใช้ {{ number_format($data['regular_occupied']) }} / {{ number_format($data['regular_beds']) }} เตียง</small></div>
                            <div class="dws-bed-row dws-insert"><span><i class="dws-dot"></i>เตียงแทรก T</span><strong data-field="supplemental-patients">{{ number_format($data['supplemental_patients']) }} ราย</strong><small>ใช้ {{ number_format($data['supplemental_occupied']) }} / {{ number_format($data['supplemental_beds']) }} เตียง</small></div>
                        @endif
                        <div class="dws-progress" role="img" aria-label="{{ $isHome ? 'การใช้จำนวนรองรับ' : 'อัตราครองเตียงรวม' }} {{ $percent === null ? 'ยังไม่ระบุ' : $percent.' เปอร์เซ็นต์' }}"><i style="width:{{ $fill }}%"></i></div>
                        <div class="dws-genders"><span><i class="fas fa-venus" aria-hidden="true"></i> หญิง <b data-field="female">{{ number_format($data['female']) }}</b></span><span><i class="fas fa-mars" aria-hidden="true"></i> ชาย <b data-field="male">{{ number_format($data['male']) }}</b></span>@if($data['unknown_sex'] > 0)<span class="dws-unknown">ไม่ระบุ <b>{{ number_format($data['unknown_sex']) }}</b></span>@endif</div>
                    </div>
                    <div class="dws-donut">
                        <svg viewBox="0 0 150 150" role="img" aria-label="{{ $isHome ? 'สัดส่วนรับดูแล HOME WARD' : 'อัตราครองเตียงรวม '.$percent.' เปอร์เซ็นต์ ใช้งาน '.$used.' จากฐาน '.$capacity.' เตียง' }}">
                            <circle cx="75" cy="75" r="52" fill="none" stroke="#e9eff6" stroke-width="19"/>
                            <circle class="dws-ring" cx="75" cy="75" r="52" fill="none" stroke-width="19" stroke-dasharray="{{ round($dash, 2) }} {{ round($circumference - $dash, 2) }}" transform="rotate(-90 75 75)"/>
                            @if ($excess > 0)<circle class="dws-overflow-ring" cx="75" cy="75" r="65" fill="none" stroke-width="5" stroke-dasharray="{{ round($overflowDash, 2) }} {{ round($overflowCircumference - $overflowDash, 2) }}" transform="rotate(-90 75 75)"/>@endif
                            <text x="75" y="72" text-anchor="middle" class="dws-ring-count">{{ $isHome ? ($capacity === null ? '—' : number_format($capacity)) : number_format($percent, 1).'%' }}</text><text x="75" y="91" text-anchor="middle" class="dws-ring-label">{{ $isHome ? 'รายที่รองรับ' : 'อัตราครองเตียง' }}</text>
                        </svg>
                        @if ($isHome)
                            <p>รับดูแลอยู่ <b>{{ number_format($used) }}</b></p><small>รองรับคงเหลือ {{ $free === null ? '—' : number_format($free) }} ราย</small>
                        @else
                            <p>ใช้งานรวม <b data-field="active-beds">{{ number_format($used) }}</b> / <b data-field="occupancy-base">{{ number_format($capacity) }}</b> เตียง</p>
                            @if ($excess > 0)<small class="dws-excess" data-field="over-capacity">เกินฐาน {{ number_format($excess) }} เตียง</small>@else<small>คงเหลือตามฐาน {{ number_format($free) }} เตียง</small>@endif
                        @endif
                    </div>
                </div>
                <footer class="dws-footer"><div><span>{{ $isHome ? 'รับ HOME WARD ใหม่วันนี้' : 'รับ Admit ใหม่วันนี้' }}</span><strong data-field="new-today">{{ number_format($data['new_today']) }} <small>ราย</small></strong></div><div><span>จำหน่ายวันนี้</span><strong data-field="discharged-today">{{ number_format($data['discharged_today']) }} <small>ราย</small></strong></div></footer>
            </article>
        @endforeach
        </div>
        <p class="dws-method">อัตราครองเตียงรวม = (เตียงหลักที่ใช้อยู่ + เตียงแทรก T ที่ใช้อยู่) ÷ {{ number_format($wardOverview['inpatient']['occupancy_base_beds']) }} × 100 · ไม่รวม HOME WARD และรอรับ · รับใหม่/จำหน่ายวันนี้แยกตามหอและเตียงล่าสุดที่บันทึก</p>
        @if ($wardOverview['warnings'])<p class="dws-warning" role="status">{{ implode(' · ', $wardOverview['warnings']) }}</p>@endif
    @endif
</section>
