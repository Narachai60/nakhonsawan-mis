@extends('layouts.app')

@section('content')
@php
    $phClientConfig = [
        'dataUrl' => route('pharmacy.data'),
        'exportUrl' => route('pharmacy.export'),
        'startDate' => $startDate,
        'endDate' => $endDate,
        'yearMode' => $yearMode,
    ];
@endphp

<link rel="stylesheet" href="{{ asset('css/pharmacy-dashboard.css') }}?v={{ @filemtime(public_path('css/pharmacy-dashboard.css')) ?: time() }}">

<div class="ph-page" id="phApp">
    {{-- ===== Header ===== --}}
    <header class="ph-hero">
        <div class="ph-hero-left">
            <div class="ph-hero-icon"><i class="fas fa-pills"></i></div>
            <div>
                <h1 class="ph-hero-title">แดชบอร์ดสรุปผลงานเภสัชกรรม (OPD &amp; IPD)</h1>
                <p class="ph-hero-sub">สรุปใบสั่งยา จำนวนผู้ป่วย รายการยา ขนานยา และภาระงานผู้ป่วยใน (Admit &amp; วันนอน) จากฐานข้อมูล HOSxP XE v4</p>
            </div>
        </div>
        <div class="ph-hero-badges">
            <span class="ph-pill ph-pill-safe"><i class="fas fa-shield-alt"></i> PDPA-Safe (ข้อมูลเชิงสรุป)</span>
            <span class="ph-pill ph-pill-time" id="phUpdatedAt"><i class="fas fa-clock"></i> กำลังโหลด...</span>
        </div>
    </header>

    {{-- ===== Error Banner ===== --}}
    <div class="ph-alert ph-alert-error" id="phErrorBanner" role="alert">
        <i class="fas fa-exclamation-circle"></i>
        <span id="phErrorText"></span>
    </div>

    {{-- ===== Filter Bar ===== --}}
    <section class="ph-card ph-filter-card" aria-label="ตัวกรองช่วงเวลาและรูปแบบปี">
        <div class="ph-filter-top">
            <div class="ph-presets" role="group" aria-label="ช่วงเวลาด่วน">
                <span class="ph-presets-lbl"><i class="fas fa-calendar-alt"></i> ช่วงเวลาด่วน:</span>
                <button type="button" class="ph-preset-btn is-active" data-preset="3y">3 ปี (2567–2569)</button>
                <button type="button" class="ph-preset-btn" data-preset="2569">ปี 2569</button>
                <button type="button" class="ph-preset-btn" data-preset="2568">ปี 2568</button>
                <button type="button" class="ph-preset-btn" data-preset="2567">ปี 2567</button>
                <button type="button" class="ph-preset-btn" data-preset="this_month">เดือนนี้</button>
            </div>
            <div class="ph-actions">
                <button type="button" class="ph-btn ph-btn-primary" id="phRefreshBtn">
                    <i class="fas fa-sync-alt"></i> รีเฟรชข้อมูล
                </button>
                <button type="button" class="ph-btn ph-btn-success" id="phExportBtn">
                    <i class="fas fa-file-excel"></i> ดาวน์โหลด CSV
                </button>
            </div>
        </div>

        <div class="ph-filter-grid">
            <div class="ph-field">
                <label for="phStartDate">วันที่เริ่มต้น</label>
                <input type="date" id="phStartDate" class="ph-input" value="{{ $startDate }}">
            </div>
            <div class="ph-field">
                <label for="phEndDate">วันที่สิ้นสุด</label>
                <input type="date" id="phEndDate" class="ph-input" value="{{ $endDate }}">
            </div>
            <div class="ph-field">
                <label for="phYearMode">การจัดกลุ่มปี พ.ศ.</label>
                <select id="phYearMode" class="ph-select">
                    <option value="calendar" {{ $yearMode === 'calendar' ? 'selected' : '' }}>ปีปฏิทิน (ม.ค. – ธ.ค.)</option>
                    <option value="fiscal" {{ $yearMode === 'fiscal' ? 'selected' : '' }}>ปีงบประมาณ (ต.ค. – ก.ย.)</option>
                </select>
            </div>
            <div class="ph-field ph-field-btn">
                <button type="button" class="ph-btn ph-btn-dark" id="phApplyBtn">
                    <i class="fas fa-search"></i> แสดงข้อมูล
                </button>
            </div>
        </div>
    </section>

    {{-- ===== 6 Executive KPI Cards ===== --}}
    <section class="ph-kpi-grid" aria-label="ตัวชี้วัดผลงานเภสัชกรรมหลัก">
        <article class="ph-kpi-card" style="--ph-accent:#2563eb;">
            <div class="ph-kpi-head">
                <span class="ph-kpi-label">ใบสั่งยารวมทั้งหมด (OPD + IPD) <span class="ph-tip" tabindex="0" data-tip="ผลรวมจำนวนใบสั่งยาผู้ป่วยนอก (VN ที่มียา) และใบสั่งยาผู้ป่วยใน (AN + วันที่สั่งยา)"><i class="fas fa-question-circle"></i></span></span>
                <span class="ph-kpi-icon"><i class="fas fa-file-prescription"></i></span>
            </div>
            <div class="ph-kpi-val ph-num" id="phKpiTotalRx">—</div>
            <div class="ph-kpi-sub" id="phKpiTotalRxSub">OPD —% • IPD —%</div>
        </article>

        <article class="ph-kpi-card" style="--ph-accent:#0ea5e9;">
            <div class="ph-kpi-head">
                <span class="ph-kpi-label">ใบสั่งยาผู้ป่วยนอก (OPD) <span class="ph-tip" tabindex="0" data-tip="นับจำนวน Visit ผู้ป่วยนอกที่มีการสั่งจ่ายยาอย่างน้อย 1 รายการ (ไม่รวมผู้ป่วยใน)"><i class="fas fa-question-circle"></i></span></span>
                <span class="ph-kpi-icon" style="background:#e0f2fe;color:#0284c7;"><i class="fas fa-walking"></i></span>
            </div>
            <div class="ph-kpi-val ph-num" id="phKpiOpdRx">—</div>
            <div class="ph-kpi-sub" id="phKpiOpdRxSub">ผู้ป่วยไม่ซ้ำ — คน • เฉลี่ย — รายการ/ใบ</div>
        </article>

        <article class="ph-kpi-card" style="--ph-accent:#8b5cf6;">
            <div class="ph-kpi-head">
                <span class="ph-kpi-label">ใบสั่งยาผู้ป่วยใน (IPD) <span class="ph-tip" tabindex="0" data-tip="นับตามจำนวนครั้งการสั่งยาแยกตาม AN และวันที่สั่งยา (1 AN สั่งยา 3 วัน = 3 ใบสั่งยา)"><i class="fas fa-question-circle"></i></span></span>
                <span class="ph-kpi-icon" style="background:#f3e8ff;color:#7c3aed;"><i class="fas fa-bed"></i></span>
            </div>
            <div class="ph-kpi-val ph-num" id="phKpiIpdRx">—</div>
            <div class="ph-kpi-sub" id="phKpiIpdRxSub">AN ที่มียา — • เฉลี่ย — รายการ/ใบ</div>
        </article>

        <article class="ph-kpi-card" style="--ph-accent:#10b981;">
            <div class="ph-kpi-head">
                <span class="ph-kpi-label">จำนวนบรรทัดสั่งยารวม <span class="ph-tip" tabindex="0" data-tip="นับทุกบรรทัดยาที่คีย์ในระบบ รวมกรณีคีย์ยาตัวเดียวกันซ้ำหลายบรรทัดในใบสั่งยาเดียวกัน"><i class="fas fa-question-circle"></i></span></span>
                <span class="ph-kpi-icon" style="background:#dcfce7;color:#059669;"><i class="fas fa-list-ol"></i></span>
            </div>
            <div class="ph-kpi-val ph-num" id="phKpiTotalLines">—</div>
            <div class="ph-kpi-sub" id="phKpiTotalLinesSub">OPD — • IPD —</div>
        </article>

        <article class="ph-kpi-card" style="--ph-accent:#f59e0b;">
            <div class="ph-kpi-head">
                <span class="ph-kpi-label">จำนวนขนานยารวม <span class="ph-tip" tabindex="0" data-tip="นับจำนวนขนานยาจริงต่อใบสั่งยาแล้วรวมทุกใบสั่งยา (ยาตัวเดิมในใบสั่งเดียวกันนับ 1 ขนาน แต่ถ้าจ่ายให้คนอื่นหรือวันอื่นจะนับเพิ่ม)"><i class="fas fa-question-circle"></i></span></span>
                <span class="ph-kpi-icon" style="background:#fef3c7;color:#d97706;"><i class="fas fa-capsules"></i></span>
            </div>
            <div class="ph-kpi-val ph-num" id="phKpiDrugItems">—</div>
            <div class="ph-kpi-sub" id="phKpiDrugItemsSub">OPD — ขนาน • IPD — ขนาน</div>
        </article>

        <article class="ph-kpi-card" style="--ph-accent:#ef4444;">
            <div class="ph-kpi-head">
                <span class="ph-kpi-label">ภาระงานผู้ป่วยใน (Admit / วันนอน) <span class="ph-tip" tabindex="0" data-tip="จำนวนครั้ง Admit ทั้งหมด วันนอนรวม วันนอนเฉลี่ยต่อครั้ง (ALOS) และผู้ป่วยที่ยังนอนรักษาอยู่"><i class="fas fa-question-circle"></i></span></span>
                <span class="ph-kpi-icon" style="background:#fee2e2;color:#dc2626;"><i class="fas fa-hospital-user"></i></span>
            </div>
            <div class="ph-kpi-val ph-num" id="phKpiIpdAdmits">—</div>
            <div class="ph-kpi-sub" id="phKpiIpdAdmitsSub">วันนอน — วัน (ALOS —) • ยังนอน —</div>
        </article>
    </section>

    {{-- ===== Charts Row ===== --}}
    <section class="ph-charts-grid" aria-label="กราฟสรุปผลงานเภสัชกรรม">
        <article class="ph-card">
            <div class="ph-card-head">
                <div class="ph-card-title-wrap">
                    <div class="ph-card-icon"><i class="fas fa-chart-bar"></i></div>
                    <div>
                        <h2 class="ph-card-title">เปรียบเทียบใบสั่งยารายปี (OPD vs IPD)</h2>
                        <p class="ph-card-desc">จำนวนใบสั่งยา (แท่ง) และรายการยารวม (เส้น) แยกตามปี พ.ศ.</p>
                    </div>
                </div>
            </div>
            <div class="ph-card-body">
                <div class="ph-chart-wrap"><canvas id="phYearlyChart"></canvas></div>
            </div>
        </article>

        <article class="ph-card">
            <div class="ph-card-head">
                <div class="ph-card-title-wrap">
                    <div class="ph-card-icon" style="background:#f3e8ff;color:#7c3aed;"><i class="fas fa-chart-line"></i></div>
                    <div>
                        <h2 class="ph-card-title">แนวโน้มใบสั่งยารายเดือน (Monthly Trend)</h2>
                        <p class="ph-card-desc">ติดตามความหนาแน่นของใบสั่งยา OPD และ IPD รายเดือน</p>
                    </div>
                </div>
            </div>
            <div class="ph-card-body">
                <div class="ph-chart-wrap"><canvas id="phMonthlyChart"></canvas></div>
            </div>
        </article>
    </section>

    {{-- ===== Table 1: OPD Yearly Summary ===== --}}
    <section class="ph-card" aria-label="ตารางสรุปผู้ป่วยนอก OPD">
        <div class="ph-card-head">
            <div class="ph-card-title-wrap">
                <div class="ph-card-icon" style="background:#e0f2fe;color:#0284c7;"><i class="fas fa-walking"></i></div>
                <div>
                    <h2 class="ph-card-title">1. ผู้ป่วยนอก (OPD) — จำนวน Visit / ใบสั่งยา / รายการยา / ขนานยา</h2>
                    <p class="ph-card-desc">คัดเฉพาะรายการยาผู้ป่วยนอก (<code>an IS NULL OR an = ''</code>) เชื่อมตาราง <code>opitemrece</code> และ <code>drugitems</code></p>
                </div>
            </div>
        </div>
        <div class="ph-card-body">
            <div class="ph-table-wrap">
                <table class="ph-table">
                    <thead>
                        <tr>
                            <th>ปี พ.ศ.</th>
                            <th class="is-right">ใบสั่งยา (Visit ที่มียา) <span class="ph-tip" tabindex="0" data-tip="จำนวน Visit ผู้ป่วยนอกที่มีการสั่งยา (COUNT DISTINCT vn)"><i class="fas fa-question-circle"></i></span></th>
                            <th class="is-right">ผู้ป่วย (คนไม่ซ้ำ) <span class="ph-tip" tabindex="0" data-tip="จำนวนผู้ป่วยไม่ซ้ำราย (COUNT DISTINCT hn) ในปีนั้น"><i class="fas fa-question-circle"></i></span></th>
                            <th class="is-right">จำนวนบรรทัดสั่งยา <span class="ph-tip" tabindex="0" data-tip="นับทุกบรรทัดที่คีย์สั่งยาในระบบ รวมกรณีคีย์ยาตัวเดียวกันซ้ำหลายบรรทัดในใบสั่งยาเดียว"><i class="fas fa-question-circle"></i></span></th>
                            <th class="is-right">จำนวนขนานยา (รวมทุกใบสั่ง) <span class="ph-tip" tabindex="0" data-tip="นับขนานยาจริงต่อใบสั่งยา (ยาตัวเดิมในใบสั่งเดียวกันนับ 1 ขนาน แต่ถ้าคนอื่นหรือวันอื่นได้ยาเดิมจะนับเพิ่ม)"><i class="fas fa-question-circle"></i></span></th>
                            <th class="is-right">เฉลี่ยรายการ / ใบสั่งยา <span class="ph-tip" tabindex="0" data-tip="จำนวนบรรทัดสั่งยา ÷ จำนวนใบสั่งยา"><i class="fas fa-question-circle"></i></span></th>
                        </tr>
                    </thead>
                    <tbody id="phOpdTableBody">
                        <tr><td colspan="6" class="ph-empty">กำลังโหลดข้อมูล OPD...</td></tr>
                    </tbody>
                    <tfoot id="phOpdTableFoot"></tfoot>
                </table>
            </div>
        </div>
    </section>

    {{-- ===== Tables 2 & 3: IPD Admit + IPD Rx ===== --}}
    <section class="ph-two-col" aria-label="ตารางสรุปผู้ป่วยใน IPD">
        <article class="ph-card">
            <div class="ph-card-head">
                <div class="ph-card-title-wrap">
                    <div class="ph-card-icon" style="background:#fee2e2;color:#dc2626;"><i class="fas fa-hospital-user"></i></div>
                    <div>
                        <h2 class="ph-card-title">2. ผู้ป่วยใน (IPD) — จำนวนคน / Admit / วันนอน</h2>
                        <p class="ph-card-desc">จากตาราง <code>ipt</code> พร้อมจำนวนผู้ป่วยที่ยังคงนอนรักษา (Still Admit)</p>
                    </div>
                </div>
            </div>
            <div class="ph-card-body">
                <div class="ph-table-wrap">
                    <table class="ph-table">
                        <thead>
                            <tr>
                                <th>ปี พ.ศ.</th>
                                <th class="is-right">ผู้ป่วย (HN)</th>
                                <th class="is-right">จำนวน Admit (AN)</th>
                                <th class="is-right">วันนอนรวม</th>
                                <th class="is-right">วันนอนเฉลี่ย (ALOS)</th>
                                <th class="is-right">ยังนอนอยู่</th>
                            </tr>
                        </thead>
                        <tbody id="phIpdAdmitTableBody">
                            <tr><td colspan="6" class="ph-empty">กำลังโหลดข้อมูล IPD Admit...</td></tr>
                        </tbody>
                        <tfoot id="phIpdAdmitTableFoot"></tfoot>
                    </table>
                </div>
            </div>
        </article>

        <article class="ph-card">
            <div class="ph-card-head">
                <div class="ph-card-title-wrap">
                    <div class="ph-card-icon" style="background:#f3e8ff;color:#7c3aed;"><i class="fas fa-prescription-bottle-alt"></i></div>
                    <div>
                        <h2 class="ph-card-title">3. ผู้ป่วยใน (IPD) — ใบสั่งยาและขนานยา</h2>
                        <p class="ph-card-desc">ใบสั่งยา IPD นับจาก <code>COUNT(DISTINCT (an, rxdate))</code></p>
                    </div>
                </div>
            </div>
            <div class="ph-card-body">
                <div class="ph-table-wrap">
                    <table class="ph-table">
                        <thead>
                            <tr>
                                <th>ปี พ.ศ.</th>
                                <th class="is-right">AN ที่มียา <span class="ph-tip" tabindex="0" data-tip="จำนวนครั้ง Admit (AN) ที่มีการสั่งจ่ายยา"><i class="fas fa-question-circle"></i></span></th>
                                <th class="is-right">ใบสั่งยา (AN+วัน) <span class="ph-tip" tabindex="0" data-tip="นับตาม AN และวันที่สั่งยา (1 AN สั่งยา 3 วัน = 3 ใบสั่งยา)"><i class="fas fa-question-circle"></i></span></th>
                                <th class="is-right">จำนวนบรรทัดสั่งยา <span class="ph-tip" tabindex="0" data-tip="นับทุกบรรทัดที่คีย์สั่งยาในระบบ รวมกรณีคีย์ยาตัวเดียวกันซ้ำหลายบรรทัดในวันเดียวกัน"><i class="fas fa-question-circle"></i></span></th>
                                <th class="is-right">จำนวนขนานยา (รวมทุกใบสั่ง) <span class="ph-tip" tabindex="0" data-tip="นับขนานยาจริงต่อใบสั่งยา IPD (ยาตัวเดิมใน AN+วันเดียวกันนับ 1 ขนาน)"><i class="fas fa-question-circle"></i></span></th>
                                <th class="is-right">รายการ/ใบ</th>
                                <th class="is-right">ใบสั่งยา/AN</th>
                            </tr>
                        </thead>
                        <tbody id="phIpdRxTableBody">
                            <tr><td colspan="7" class="ph-empty">กำลังโหลดข้อมูล IPD Rx...</td></tr>
                        </tbody>
                        <tfoot id="phIpdRxTableFoot"></tfoot>
                    </table>
                </div>
            </div>
        </article>
    </section>

    {{-- ===== Top 20 Most Prescribed Drugs ===== --}}
    <section class="ph-card" aria-label="20 อันดับรายการยาที่สั่งใช้มากที่สุด">
        <div class="ph-card-head ph-head-between">
            <div class="ph-card-title-wrap">
                <div class="ph-card-icon" style="background:#fef3c7;color:#d97706;"><i class="fas fa-award"></i></div>
                <div>
                    <h2 class="ph-card-title">20 อันดับรายการยาที่สั่งใช้มากที่สุด (OPD &amp; IPD)</h2>
                    <p class="ph-card-desc">เรียงตามจำนวนรายการสั่งใช้ (บรรทัด) ในช่วงวันที่ที่เลือก</p>
                </div>
            </div>
            <div class="ph-top-controls">
                <div class="ph-segmented" role="group" aria-label="สลับมุมมองอันดับยา">
                    <button type="button" class="ph-seg-btn is-active" data-drug-mode="all">รวมทั้งหมด</button>
                    <button type="button" class="ph-seg-btn" data-drug-mode="opd">เฉพาะ OPD</button>
                    <button type="button" class="ph-seg-btn" data-drug-mode="ipd">เฉพาะ IPD</button>
                </div>
                <input type="text" id="phDrugSearch" class="ph-search" placeholder="ค้นหาชื่อยา หรือ icode...">
            </div>
        </div>
        <div class="ph-card-body">
            <div class="ph-table-wrap">
                <table class="ph-table">
                    <thead>
                        <tr>
                            <th style="width:52px;">อันดับ</th>
                            <th style="width:110px;">รหัสยา (icode)</th>
                            <th>ชื่อรายการยา</th>
                            <th class="is-right">OPD (รายการ)</th>
                            <th class="is-right">OPD (ใบสั่งยา)</th>
                            <th class="is-right">IPD (รายการ)</th>
                            <th class="is-right">IPD (ใบสั่งยา)</th>
                            <th class="is-right">รวมทั้งหมด (รายการ)</th>
                        </tr>
                    </thead>
                    <tbody id="phTopDrugsBody">
                        <tr><td colspan="8" class="ph-empty">กำลังโหลดอันดับรายการยา...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- ===== Methodology / SQL Notes ===== --}}
    <section class="ph-card ph-notes-card" aria-label="หมายเหตุนิยามสูตรคำนวณ">
        <div class="ph-card-body">
            <h3 class="ph-notes-title"><i class="fas fa-info-circle"></i> หมายเหตุนิยามตัวชี้วัด (HOSxP XE v4 PostgreSQL)</h3>
            <ul class="ph-notes-list">
                <li><strong>ใบสั่งยา OPD (`rx_sheets`):</strong> นับจำนวน Visit ที่มีการสั่งจ่ายยา (<code>COUNT(DISTINCT o.vn)</code> จาก <code>opitemrece</code> เชื่อม <code>drugitems</code> โดยตัดรายการผู้ป่วยใน <code>o.an IS NULL OR o.an = ''</code>)</li>
                <li><strong>ใบสั่งยา IPD (`rx_sheets`):</strong> นับจากคู่ <code>(an, rxdate)</code> ที่ไม่ซ้ำกัน (<code>COUNT(DISTINCT (o.an, o.rxdate))</code>) โดยอ้างอิงปีจากวันที่รับไว้ในโรงพยาบาล (<code>ipt.regdate</code>)</li>
                <li><strong>วันนอนผู้ป่วยใน (`bed_days`):</strong> คำนวณจาก <code>GREATEST(COALESCE(NULLIF(dchdate, '1899-12-30'), CURRENT_DATE) - regdate, 0)</code> และแยกนับจำนวนผู้ป่วยที่ยังไม่จำหน่าย (<code>still_admit</code>)</li>
                <li><strong>จำนวนบรรทัดสั่งยา vs จำนวนขนานยา (รวมทุกใบสั่ง):</strong> สมมติใน 1 ใบสั่งยา แพทย์คีย์ยาพาราเซตามอล 2 บรรทัด (วิธีใช้ต่างกัน) + อะม็อกซีซิลลิน 1 บรรทัด → <strong>จำนวนบรรทัดสั่งยา = 3</strong> แต่ <strong>จำนวนขนานยา = 2</strong> (นับยาตัวเดียวกันในใบสั่งยาเดียวกันเป็น 1 ขนาน และนับเพิ่มเมื่อจ่ายให้คนไข้คนอื่นหรือวันอื่น)</li>
            </ul>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    window.PHARMACY_DASHBOARD_CONFIG = {!! json_encode($phClientConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};
</script>
<script src="{{ asset('js/pharmacy-dashboard.js') }}?v={{ @filemtime(public_path('js/pharmacy-dashboard.js')) ?: time() }}"></script>
@endsection
