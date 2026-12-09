@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/dental-dashboard.css') }}?v=dtmain-2">
@endpush

@section('content')
    @php
        $thaiDate = static function (string $date): string {
            [$year, $month, $day] = explode('-', $date);
            return $day.'/'.$month.'/'.((int) $year + 543);
        };
    @endphp
    <div class="dental-dashboard">
        <header class="dental-hero">
            <div>
                <p>โรงพยาบาลแม่วงก์ · HOSxP</p>
                <h1>แดชบอร์ดงานทันตกรรม</h1>
            </div>
            @if ($stats && $stats['metadata']['basis']['min_date'])
                <span class="dental-source">
                    ช่วงข้อมูลในฐาน
                    <strong>{{ $thaiDate($stats['metadata']['basis']['min_date']) }}
                        – {{ $thaiDate($stats['metadata']['basis']['max_date']) }}</strong>
                </span>
            @endif
        </header>

        <section class="dental-card dental-filters" aria-labelledby="dental-filter-heading">
            <h2 id="dental-filter-heading">ช่วงวันที่และเวลาเริ่มรักษา</h2>
            <form method="get" action="{{ route('dental.index') }}" class="dental-filter">
                <div>
                    <label for="dental-start">วันที่เริ่มต้น</label>
                    <input id="dental-start" name="start_date" type="date" min="1900-01-01" max="{{ $today }}" value="{{ $form['start_date'] }}" required>
                </div>
                <div>
                    <label for="dental-end">วันที่สิ้นสุด</label>
                    <input id="dental-end" name="end_date" type="date" min="1900-01-01" max="{{ $today }}" value="{{ $form['end_date'] }}" required>
                </div>
                <div class="dental-time-field">
                    <label for="dental-time-start">ตั้งแต่เวลา</label>
                    <input id="dental-time-start" name="start_time" type="time" value="{{ $form['start_time'] }}" aria-describedby="dental-time-hint">
                </div>
                <div class="dental-time-field">
                    <label for="dental-time-end">ถึงเวลา</label>
                    <input id="dental-time-end" name="end_time" type="time" value="{{ $form['end_time'] }}" aria-describedby="dental-time-hint">
                </div>
                <button type="submit">แสดงสถิติ</button>
            </form>
            <div class="dental-filter-footer">
                <div class="dental-presets" aria-label="ช่วงวันที่ที่ใช้บ่อย">
                    @foreach ($presets as $label => [$startDate, $endDate])
                        <a href="{{ route('dental.index', array_filter(['start_date' => $startDate, 'end_date' => $endDate, 'start_time' => $form['start_time'], 'end_time' => $form['end_time']])) }}"
                           @if ($form['start_date'] === $startDate && $form['end_date'] === $endDate) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
                <p id="dental-time-hint" class="dental-muted">เว้นช่องเวลาไว้เพื่อดูทุกช่วงเวลา</p>
            </div>
        </section>

        @if ($message)
            <p class="dental-notice" role="alert">{{ $message }}</p>
        @elseif ($stats)
            @php
                $thaiMonth = static function (string $ym): string {
                    [$year, $month] = explode('-', $ym);
                    $names = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
                    return $names[(int) $month - 1].' '.((int) $year + 543);
                };
                $kpi = $stats['kpis'];
                $basis = $stats['metadata']['basis'];
                $departments = array_map(static function ($row) {
                    $row['department_active'] = match ($row['department_active']) {
                        true, 'Y', 'y', '1', 1 => 'ใช้งาน',
                        false, 'N', 'n', '0', 0 => 'ไม่ใช้งาน',
                        default => $row['department_active'],
                    };
                    return $row;
                }, $stats['metadata']['departments']);
                $counts = ['patients' => ['คน', 'number'], 'visits' => ['ครั้ง', 'number'], 'procedures' => ['หัตถการ', 'number']];
                $fees = ['fee_total' => ['ค่าบริการ (บาท)', 'decimal']];
                $weekdayLabels = [1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ', 4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์', 0 => 'อาทิตย์'];
                $countsByDay = array_column($stats['weekdays'], null, 'dow');
                $weekdays = [];
                foreach ($weekdayLabels as $dow => $label) {
                    $weekdays[] = ['label' => $label] + ($countsByDay[$dow] ?? ['patients' => 0, 'visits' => 0, 'procedures' => 0]);
                }
                $hours = array_map(static fn ($row) => ['label' => sprintf('%02d:00–%02d:59 น.', $row['hour'], $row['hour'])] + $row, $stats['hours']);
                $periodCounts = array_column($stats['service_periods'], null, 'period');
                $ageLabels = [1 => '0–4 ปี', '5–12 ปี', '13–19 ปี', '20–34 ปี', '35–59 ปี', '60 ปีขึ้นไป', 'ไม่ระบุ'];
                $demographics = array_map(static fn ($row) => [
                    'age_label' => $ageLabels[$row['age_order']],
                    'sex_label' => ['1' => 'ชาย', '2' => 'หญิง'][$row['sex']] ?? 'ไม่ระบุ',
                ] + $row, $stats['demographics']);
                $schemes = array_map(static fn ($row) => $row + ['share' => 100 * $row['procedures'] / max(1, $kpi['procedures'])], $stats['schemes']);
                $monthly = array_map(static fn ($row) => ['label' => $thaiMonth($row['ym'])] + $row, $stats['monthly']);
                $chartMonths = array_slice($monthly, -36);
                $peak = max(1, max(array_column($chartMonths, 'procedures') ?: [0]));
                $registrations = array_map(static fn ($row) => ['label' => $thaiMonth($row['ym'])] + $row, $stats['registrations']);
                $quality = [];
                foreach (['with_begin' => 'เวลาเริ่มรักษา (begin_time)', 'with_end' => 'เวลาสิ้นสุดการรักษา (end_time)', 'with_vsttime' => 'เวลารับบริการ (vsttime)'] as $key => $label) {
                    $total = $stats['quality']['total'];
                    $recorded = $stats['quality'][$key];
                    $quality[] = ['label' => $label, 'recorded' => $recorded, 'missing' => $total - $recorded, 'share' => $total ? 100 * $recorded / $total : null];
                }
            @endphp

            <nav class="dental-nav" aria-label="หัวข้อแดชบอร์ดทันตกรรม">
                <a href="#dental-overview">ภาพรวม</a>
                <a href="#dental-procedures">หัตถการ</a>
                <a href="#dental-patients">ผู้รับบริการ</a>
                <a href="#dental-times">ช่วงเวลา</a>
                <a href="#dental-diagnosis">วินิจฉัย</a>
                <a href="#dental-registry">ทะเบียน</a>
                <a href="#dental-reference">ข้อมูลอ้างอิง</a>
            </nav>

            <section id="dental-overview" class="dental-section">
                <header class="dental-section-head">
                    <h2>ภาพรวมการให้บริการ</h2>
                    <p>{{ $thaiDate($form['start_date']) }} – {{ $thaiDate($form['end_date']) }}
                        · {{ $form['start_time'] === '' ? 'ทุกช่วงเวลา' : $form['start_time'].'–'.$form['end_time'].' น.' }}</p>
                </header>

                <dl class="dental-kpis">
                    @foreach ([
                        ['ผู้รับบริการไม่ซ้ำ', $kpi['patients'], 'คน', 'person'],
                        ['ครั้งรับบริการ', $kpi['visits'], 'ครั้ง', 'visit'],
                        ['หัตถการทั้งหมด', $kpi['procedures'], 'รายการ', 'procedure'],
                        ['ค่าบริการที่บันทึก', $kpi['fee_total'], 'บาท', 'fee'],
                    ] as [$label, $value, $unit, $theme])
                        <div class="dental-kpi dental-kpi--{{ $theme }}">
                            <dt>{{ $label }}</dt>
                            <dd><strong>{{ number_format($value, $theme === 'fee' ? 2 : 0) }}</strong> <span>{{ $unit }}</span></dd>
                        </div>
                    @endforeach
                </dl>

                <dl class="dental-operational dental-card">
                    @foreach ([
                        ['ทะเบียนทันตกรรม (DN)', $kpi['dn_count'], 0, 'ทะเบียน'],
                        ['หน่วยที่ให้บริการ', $kpi['departments'], 0, 'หน่วย'],
                        ['หัตถการผู้ป่วยใน', $kpi['ipd_procedures'], 0, 'รายการ'],
                        ['หัตถการต่อครั้ง', $kpi['procedures_per_visit'], 2, 'รายการ/ครั้ง'],
                        ['ค่าบริการเฉลี่ยต่อหัตถการ', $kpi['avg_fee_per_procedure'], 2, 'บาท/รายการ'],
                        ['จำนวนฟันตามบันทึก', $kpi['teeth_total'], 0, 'ซี่'],
                        ['ปริมาณตามบันทึก', $kpi['qty_total'], fmod((float) $kpi['qty_total'], 1.0) === 0.0 ? 0 : 2, 'หน่วย'],
                    ] as [$label, $value, $decimals, $unit])
                        <div><dt>{{ $label }}</dt><dd><strong>{{ $value === null ? '—' : number_format($value, $decimals) }}</strong> {{ $unit }}</dd></div>
                    @endforeach
                </dl>

                <article class="dental-card">
                    <header class="dental-card-heading">
                        <h3>แนวโน้มรายเดือน</h3>
                        @if (count($monthly) > count($chartMonths))
                            <p>กราฟแสดง 36 เดือนล่าสุดในช่วงที่เลือก ดูครบทุกเดือนได้ในตาราง</p>
                        @endif
                    </header>
                    @if ($kpi['procedures'] > 0)
                        <ul class="dental-legend" aria-label="หน่วยในกราฟ">
                            <li class="dental-series--patients">คน</li>
                            <li class="dental-series--visits">ครั้ง</li>
                            <li class="dental-series--procedures">หัตถการ</li>
                        </ul>
                        <div class="dental-chart-scroll" role="region" tabindex="0" aria-label="กราฟรายเดือน เลื่อนแนวนอนเพื่อดูทุกเดือน">
                            <div class="dental-chart" aria-hidden="true">
                                @foreach ($chartMonths as $row)
                                    <div class="dental-chart-column" title="{{ $row['label'] }} · {{ number_format($row['patients']) }} คน · {{ number_format($row['visits']) }} ครั้ง · {{ number_format($row['procedures']) }} หัตถการ">
                                        <div class="dental-chart-track">
                                            @foreach (array_keys($counts) as $metric)
                                                <span class="dental-series--{{ $metric }}" style="--fill: {{ 100 * $row[$metric] / $peak }}%"></span>
                                            @endforeach
                                        </div>
                                        <span>{{ $row['label'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <details class="dental-details" {{ $kpi['procedures'] === 0 ? 'open' : '' }}>
                        <summary>ตารางรายเดือนและค่าบริการ</summary>
                        @include('dental.table', ['title' => 'แนวโน้มรายเดือน', 'rows' => $monthly, 'columns' => ['label' => ['เดือน', 'text']] + $counts + $fees, 'barColumn' => null])
                    </details>
                </article>
                <p class="dental-muted">หัตถการนับตามแถวใน dtmain ครั้งนับ VN ไม่ซ้ำ และคนนับ HN ไม่ซ้ำในแต่ละกลุ่มหรือช่วงเวลา</p>
            </section>

            <section id="dental-procedures" class="dental-section">
                <header class="dental-section-head"><h2>หัตถการและผลงาน</h2></header>
                <article class="dental-card">
                    <header class="dental-card-heading"><h3>25 อันดับหัตถการที่ให้บริการมากที่สุด</h3></header>
                    @include('dental.table', ['title' => 'อันดับหัตถการ', 'rows' => $stats['ranking'], 'columns' => ['proc_name' => ['หัตถการ', 'text'], 'tmcode' => ['รหัส', 'text']] + $counts + $fees, 'barColumn' => 'procedures'])
                </article>
                <div class="dental-grid">
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>กลุ่มหัตถการหลัก</h3><p>รวมกลุ่มโดยตัดเลขท้ายชื่อกลุ่มย่อย</p></header>
                        @include('dental.table', ['title' => 'กลุ่มหัตถการหลัก', 'rows' => $stats['main_groups'], 'columns' => ['label' => ['กลุ่มหลัก', 'text']] + $counts + $fees, 'barColumn' => 'procedures'])
                    </article>
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>กลุ่มหัตถการย่อย</h3></header>
                        @include('dental.table', ['title' => 'กลุ่มหัตถการย่อย', 'rows' => $stats['groups'], 'columns' => ['label' => ['กลุ่มย่อย', 'text']] + $counts + $fees, 'barColumn' => 'procedures'])
                    </article>
                </div>
                <article class="dental-card">
                    <header class="dental-card-heading"><h3>20 อันดับผลงานทันตแพทย์</h3></header>
                    @include('dental.table', ['title' => 'ผลงานทันตแพทย์', 'rows' => $stats['providers'], 'columns' => ['doctor_name' => ['ชื่อทันตแพทย์', 'text'], 'code' => ['รหัส', 'text']] + $counts + $fees, 'barColumn' => 'procedures'])
                </article>
            </section>

            <section id="dental-patients" class="dental-section">
                <header class="dental-section-head"><h2>ผู้รับบริการ</h2></header>
                <div class="dental-grid">
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>สิทธิการรักษา</h3><p>สัดส่วนคำนวณจากจำนวนหัตถการ</p></header>
                        @include('dental.table', ['title' => 'สิทธิการรักษา', 'rows' => $schemes, 'columns' => ['label' => ['สิทธิ', 'text']] + $counts + ['share' => ['สัดส่วน', 'percent']] + $fees, 'barColumn' => 'share'])
                    </article>
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>กลุ่มอายุและเพศ</h3><p>อายุ ณ วันที่รับบริการ เฉพาะรายการที่พบทะเบียนผู้ป่วย</p></header>
                        @include('dental.table', ['title' => 'กลุ่มอายุและเพศ', 'rows' => $demographics, 'columns' => ['age_label' => ['กลุ่มอายุ', 'text'], 'sex_label' => ['เพศ', 'text']] + $counts, 'barColumn' => 'patients'])
                    </article>
                </div>
            </section>

            <section id="dental-times" class="dental-section">
                <header class="dental-section-head"><h2>วันและเวลาให้บริการ</h2></header>
                <article class="dental-card" aria-labelledby="dental-service-period-heading">
                    <header class="dental-card-heading">
                        <h3 id="dental-service-period-heading">การให้บริการในเวลาและนอกเวลา</h3>
                        <p>จัดกลุ่มจากเวลาเริ่มรักษาของทุกวันที่เลือก</p>
                    </header>
                    <div class="dental-period-cards">
                        @foreach ([
                            ['regular', 'ในเวลา', '08:30 ถึงก่อน 16:30 น.'],
                            ['after_hours', 'นอกเวลา', 'ก่อน 08:30 หรือ 16:30 น. เป็นต้นไป'],
                            ['unknown', 'ไม่ระบุเวลา', 'ไม่มีเวลาเริ่มรักษาที่ใช้จัดกลุ่มได้'],
                        ] as [$key, $label, $description])
                            @php
                                $period = $periodCounts[$key] ?? ['patients' => 0, 'visits' => 0, 'procedures' => 0];
                                $share = $kpi['procedures'] ? 100 * $period['procedures'] / $kpi['procedures'] : 0;
                            @endphp
                            <section class="dental-period-card dental-period-card--{{ $key }}">
                                <h4>{{ $label }}</h4>
                                <p>{{ $description }}</p>
                                <dl class="dental-period-metrics">
                                    @foreach (['patients' => 'คน', 'visits' => 'ครั้ง', 'procedures' => 'หัตถการ'] as $metric => $unit)
                                        <div><dt>{{ $unit }}</dt><dd>{{ number_format($period[$metric]) }}</dd></div>
                                    @endforeach
                                </dl>
                                <span class="dental-period-bar" aria-hidden="true"><span style="--fill: {{ $share }}%"></span></span>
                                <p>{{ number_format($share, 1) }}% ของหัตถการตามตัวกรอง</p>
                            </section>
                        @endforeach
                    </div>
                </article>
                <div class="dental-grid">
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>แยกตามวันในสัปดาห์</h3></header>
                        @include('dental.table', ['title' => 'วันในสัปดาห์', 'rows' => $weekdays, 'columns' => ['label' => ['วัน', 'text']] + $counts, 'barColumn' => 'procedures'])
                    </article>
                    <article class="dental-card dental-hourly">
                        <header class="dental-card-heading"><h3>แยกตามชั่วโมงที่เริ่มรักษา</h3><p>นับเฉพาะรายการที่มีเวลาเริ่มรักษา (begin_time)</p></header>
                        @include('dental.table', ['title' => 'ชั่วโมงที่เริ่มรักษา', 'rows' => $hours, 'columns' => ['label' => ['ช่วงเวลา', 'text']] + $counts, 'barColumn' => 'procedures'])
                    </article>
                </div>
                <article class="dental-card">
                    <header class="dental-card-heading"><h3>ความครบถ้วนของข้อมูลเวลา</h3><p>จากทั้งหมด {{ number_format($stats['quality']['total']) }} รายการตามตัวกรอง</p></header>
                    @include('dental.table', ['title' => 'ความครบถ้วนของข้อมูลเวลา', 'rows' => $quality, 'columns' => ['label' => ['คอลัมน์', 'text'], 'recorded' => ['มีเวลา', 'number'], 'missing' => ['ไม่มีเวลา', 'number'], 'share' => ['ความครบถ้วน', 'percent']], 'barColumn' => null])
                </article>
            </section>

            <section id="dental-diagnosis" class="dental-section">
                <header class="dental-section-head"><h2>การวินิจฉัย ICD-10</h2></header>
                <article class="dental-card">
                    <header class="dental-card-heading"><h3>15 อันดับรหัสวินิจฉัยในครั้งที่มีหัตถการทันตกรรม</h3><p>ครั้งเดียวอาจมีหลายรหัสวินิจฉัย</p></header>
                    @include('dental.table', ['title' => 'อันดับการวินิจฉัย ICD-10', 'rows' => $stats['diagnosis'], 'columns' => ['label' => ['การวินิจฉัย', 'text'], 'code' => ['ICD-10', 'text'], 'english_name' => ['ชื่อภาษาอังกฤษ', 'text'], 'patients' => ['คน', 'number'], 'visits' => ['ครั้ง', 'number'], 'diag_rows' => ['รายการวินิจฉัย', 'number']], 'barColumn' => 'visits'])
                </article>
            </section>

            <section id="dental-registry" class="dental-section">
                <header class="dental-section-head"><h2>ทะเบียนผู้ป่วยทันตกรรม</h2><p>ใช้วันที่ลงทะเบียน (regdate) ตามช่วงวันที่เลือก</p></header>
                <div class="dental-grid">
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>ประเภทผู้ป่วยทันตกรรม</h3></header>
                        @include('dental.table', ['title' => 'ประเภทผู้ป่วยทันตกรรม', 'rows' => $stats['patient_types'], 'columns' => ['label' => ['ประเภท', 'text'], 'patients' => ['คน', 'number'], 'dn_count' => ['ทะเบียนไม่ซ้ำ', 'number']], 'barColumn' => 'dn_count'])
                    </article>
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>ลงทะเบียนใหม่รายเดือน</h3></header>
                        @include('dental.table', ['title' => 'ทะเบียนใหม่รายเดือน', 'rows' => $registrations, 'columns' => ['label' => ['เดือน', 'text'], 'new_patients' => ['คน', 'number'], 'new_dn' => ['รายการลงทะเบียน', 'number']], 'barColumn' => 'new_dn'])
                    </article>
                </div>
            </section>

            <section id="dental-reference" class="dental-section">
                <header class="dental-section-head"><h2>ข้อมูลอ้างอิงจากฐาน</h2><p>ข้อมูลทั้งฐานและตารางอ้างอิง</p></header>
                <dl class="dental-operational dental-card">
                    @foreach ([
                        ['ข้อมูลตั้งแต่', $basis['min_date'] ? $thaiDate($basis['min_date']) : '—'],
                        ['ข้อมูลถึง', $basis['max_date'] ? $thaiDate($basis['max_date']) : '—'],
                        ['รายการใน dtmain', number_format($basis['total_rows'])],
                        ['ผู้รับบริการไม่ซ้ำ', number_format($basis['total_patients'])],
                        ['ครั้งรับบริการ', number_format($basis['total_visits'])],
                        ['ทะเบียนทันตกรรมไม่ซ้ำ', number_format($basis['total_dn'])],
                    ] as [$label, $value])
                        <div><dt>{{ $label }}</dt><dd><strong>{{ $value }}</strong></dd></div>
                    @endforeach
                </dl>
                <div class="dental-grid">
                    <article class="dental-card">
                        <header class="dental-card-heading"><h3>หน่วยบริการที่มีคำว่า “ทันต”</h3></header>
                        @include('dental.table', ['title' => 'หน่วยบริการทันตกรรม', 'rows' => $departments, 'columns' => ['department' => ['หน่วยบริการ', 'text'], 'depcode' => ['รหัส', 'text'], 'department_active' => ['สถานะในฐาน', 'text']], 'barColumn' => null])
                    </article>
                    <details class="dental-card dental-details">
                        <summary>โครงสร้างกลุ่มหัตถการ · สูงสุด 100 กลุ่ม</summary>
                        @include('dental.table', ['title' => 'โครงสร้างกลุ่มหัตถการ', 'rows' => $stats['metadata']['group_tree'], 'columns' => ['name' => ['กลุ่ม', 'text'], 'dttm_group_id' => ['รหัส', 'text'], 'master_id' => ['รหัสกลุ่มแม่', 'text'], 'group_level' => ['ระดับ', 'text']], 'barColumn' => null])
                    </details>
                </div>
            </section>
        @endif
    </div>
@endsection
