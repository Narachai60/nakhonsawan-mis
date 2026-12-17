@extends('layouts.app')

@section('content')
@php
    $qfDefaultEnd = $endDate ?? now()->toDateString();
    $qfDefaultStart = $startDate ?? now()->subDays(6)->toDateString();
    $qfSla = $sla ?? [
        'wait_between_points' => ['ok' => 15, 'warn' => 30],
        'lab_turnaround' => ['ok' => 45, 'warn' => 60],
        'total_visit' => ['ok' => 90, 'warn' => 120, 'target' => 120],
    ];
    $qfTargetMin = (int) ($qfSla['total_visit']['target'] ?? $qfSla['total_visit']['warn'] ?? 120);
    $qfCssVer = file_exists(public_path('css/queue-flow.css')) ? filemtime(public_path('css/queue-flow.css')) : time();
    $qfMmVer = file_exists(public_path('js/queue-flow-mindmap.js')) ? filemtime(public_path('js/queue-flow-mindmap.js')) : time();
    $qfJsVer = file_exists(public_path('js/queue-flow-dashboard.js')) ? filemtime(public_path('js/queue-flow-dashboard.js')) : time();
@endphp

<link rel="stylesheet" href="{{ asset('css/queue-flow.css') }}?v={{ $qfCssVer }}">

<div class="qf-page" id="qfPageRoot">
    {{-- ===== Header ===== --}}
    <div class="qf-header">
        <div class="qf-header-left">
            <div class="qf-title-row">
                <div class="qf-title-icon"><i class="fas fa-gift"></i></div>
                <h1 class="qf-title">ของขวัญปีใหม่ 2570 ระยะเวลารอคอยไม่เกิน 2 ชั่วโมง ตามนโยบาย สธ.</h1>
            </div>
            <p class="qf-subtitle">
                วิเคราะห์เส้นทางผู้รับบริการ <strong>เฉพาะผู้ป่วยนอก (OPD) เท่านั้น ไม่รวมจุดบริการ One-Stop Service (แพทย์แผนไทย, กายภาพ, ทันตกรรม, ส่งเสริมฯ, จิตเวช, ER ฯลฯ)</strong>
                จาก HOSxP XE v4 (<code>ovst</code>, <code>ovst_service_time</code>, <code>lab_head</code>, <code>rcpt_print</code>)
                ครอบคลุมจุดทำบัตร ซักประวัติ ห้องปฏิบัติการ ห้องตรวจแพทย์ หลังพบแพทย์ การเงิน และห้องยา พร้อมแผนที่ความหนาแน่นรายช่วงเวลา
            </p>
        </div>
        <div class="qf-header-badges">
            <span class="qf-chip qf-chip-pdpa">
                <i class="fas fa-shield-alt"></i> PDPA-Safe (ไม่แสดง HN/ชื่อผู้ป่วย)
            </span>
            <span class="qf-chip">
                <i class="far fa-clock"></i> <span id="qfUpdatedAtText">อัปเดตล่าสุด: กำลังโหลด...</span>
            </span>
        </div>
    </div>

    {{-- ===== Loading & Banners ===== --}}
    <div class="qf-loading-bar" id="qfLoadingBar" aria-hidden="true"></div>

    <div class="qf-banner qf-banner-error" id="qfErrorBanner" role="alert">
        <i class="fas fa-exclamation-triangle"></i>
        <span id="qfErrorText"></span>
    </div>

    <div class="qf-banner qf-banner-info" id="qfEmptyBanner" role="status">
        <i class="fas fa-info-circle"></i>
        <span>ไม่พบข้อมูลการรับบริการในช่วงวันที่และตัวกรองที่เลือก กรุณาปรับช่วงวันที่หรือเงื่อนไขตัวกรอง</span>
    </div>

    {{-- ===== Section A: Comprehensive Filter Bar ===== --}}
    <section class="qf-card" aria-label="ตัวกรองข้อมูล">
        <div class="qf-card-body">
            <div class="qf-filter-top">
                <div class="qf-preset-group" role="group" aria-label="ช่วงวันที่ด่วน">
                    <span class="qf-preset-label"><i class="far fa-calendar-alt"></i> ช่วงเวลาด่วน:</span>
                    <button type="button" class="qf-preset-btn" data-preset="today">วันนี้</button>
                    <button type="button" class="qf-preset-btn" data-preset="yesterday">เมื่อวาน</button>
                    <button type="button" class="qf-preset-btn is-active" data-preset="7d">7 วัน</button>
                    <button type="button" class="qf-preset-btn" data-preset="30d">30 วัน</button>
                    <button type="button" class="qf-preset-btn" data-preset="month">เดือนนี้</button>
                </div>
                <div class="qf-filter-actions">
                    <button type="button" class="qf-btn qf-btn-primary" id="qfBtnRefresh">
                        <i class="fas fa-sync-alt"></i> รีเฟรช
                    </button>
                    <button type="button" class="qf-btn qf-btn-excel" id="qfBtnExport">
                        <i class="fas fa-file-excel"></i> ดาวน์โหลด Excel (.xlsx)
                    </button>
                </div>
            </div>

            <div class="qf-filter-grid">
                <div class="qf-form-group">
                    <label for="qfStartDate">วันที่เริ่มต้น</label>
                    <input type="date" id="qfStartDate" class="qf-input thai-datepicker" value="{{ $qfDefaultStart }}">
                </div>
                <div class="qf-form-group">
                    <label for="qfEndDate">วันที่สิ้นสุด</label>
                    <input type="date" id="qfEndDate" class="qf-input thai-datepicker" value="{{ $qfDefaultEnd }}">
                </div>
                <div class="qf-form-group">
                    <label for="qfTimeWindow">ช่วงเวลารับบริการ</label>
                    <select id="qfTimeWindow" class="qf-select">
                        <option value="all">ทั้งวัน (ค่าเริ่มต้น)</option>
                        <option value="0700_1630">ช่วงเวลา 07:00–16:30 น.</option>
                        <option value="office">ในเวลาราชการ (08:30–16:30)</option>
                        <option value="after_hours">นอกเวลาราชการ</option>
                    </select>
                </div>
                <div class="qf-form-group">
                    <label for="qfDayType">ประเภทวัน</label>
                    <select id="qfDayType" class="qf-select">
                        <option value="all">ทุกวัน (ค่าเริ่มต้น)</option>
                        <option value="workday">เฉพาะวันราชการ</option>
                        <option value="holiday">วันหยุด-เสาร์อาทิตย์</option>
                    </select>
                </div>
                <div class="qf-form-group">
                    <label for="qfVisitGroup">กลุ่มผู้ป่วย</label>
                    <select id="qfVisitGroup" class="qf-select">
                        <option value="all">ผู้ป่วยทั้งหมด (ค่าเริ่มต้น)</option>
                        <option value="walk_in">Walk-in (ไม่นัด)</option>
                        <option value="appointed">ผู้ป่วยนัด</option>
                    </select>
                </div>
                <div class="qf-form-group">
                    <label for="qfLabFilter">การตรวจทางห้องปฏิบัติการ</label>
                    <select id="qfLabFilter" class="qf-select">
                        <option value="all">ทั้งหมด (ค่าเริ่มต้น)</option>
                        <option value="with_lab">เฉพาะมีแลป</option>
                        <option value="without_lab">เฉพาะไม่มีแลป</option>
                    </select>
                </div>
                <div class="qf-form-group">
                    <label for="qfDepcode">แผนก / จุดบริการ</label>
                    <select id="qfDepcode" class="qf-select">
                        <option value="all">ทุกแผนก / จุดบริการ</option>
                    </select>
                </div>
            </div>

            <div class="qf-hygiene-panel" aria-label="ตัวกรองคัดกรองความถูกต้องข้อมูล">
                <div class="qf-hygiene-head">
                    <div class="qf-hygiene-title">
                        <i class="fas fa-sliders-h"></i>
                        <span>ตัวกรองคัดกรองความถูกต้องข้อมูล (เปิด/ปิดได้ทุกข้อ)</span>
                    </div>
                    <div class="qf-hygiene-presets" role="group" aria-label="ชุดตัวกรองด่วน">
                        <button type="button" class="qf-preset-mode-btn is-active" id="qfPresetStandardOpd" title="เปิดการคัดกรองมาตรฐานผู้ป่วยนอก OPD ทั้งหมดตามเกณฑ์ สธ.">
                            <i class="fas fa-check-double"></i> กรองมาตรฐาน OPD (แนะนำ)
                        </button>
                        <button type="button" class="qf-preset-mode-btn" id="qfPresetOnlyLunch" title="แสดงเฉพาะผู้ป่วยนอก OPD ที่ช่วงเวลารับบริการทับซ้อนพักเที่ยง 12:00–13:00 เพื่อวิเคราะห์สาเหตุ">
                            <i class="fas fa-utensils"></i> เฉพาะคนติดเที่ยง (12:00–13:00)
                        </button>
                        <button type="button" class="qf-preset-mode-btn" id="qfPresetRawAll" title="ปิดการตัดออกทั้งหมดเพื่อดูยอดดิบ 100% จากตาราง ovst">
                            <i class="fas fa-database"></i> ดูยอดดิบทั้งหมด (100% ovst)
                        </button>
                    </div>
                </div>

                <div class="qf-switch-grid">
                    <label class="qf-switch-wrap qf-switch-card" for="qfExcludeOneStop" title="ตัดจุดบริการ One-Stop Service (แพทย์แผนไทย, กายภาพ, ทันตกรรม, ส่งเสริมฯ, จิตเวช, คลินิกพิเศษ) ออกเพื่อให้เหลือเฉพาะ OPD หลัก">
                        <input type="checkbox" id="qfExcludeOneStop" class="qf-switch-input" checked>
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">ตัด One-Stop Service <small>(แผนไทย/กายภาพ/ทันตกรรม/ส่งเสริม/จิตเวช/คลินิก)</small></span>
                    </label>

                    <label class="qf-switch-wrap qf-switch-card" for="qfExcludeAnnualBlood" title="ตัดเคสเจาะเลือดประจำปี รพ.สต. โดยใช้ ovst.spclty = 31 (แผนก 30 เจาะเลือด)">
                        <input type="checkbox" id="qfExcludeAnnualBlood" class="qf-switch-input" checked>
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">ตัดเจาะเลือดประจำปี รพ.สต. <small>(แผนก 30 / spclty 31)</small></span>
                    </label>

                    <label class="qf-switch-wrap qf-switch-card" for="qfExcludeAbnormal" title="ตัดเคส Admit (ipt), ฉุกเฉิน ER (er_regist), ยกเลิก Visit (ovst_cancel) และไม่รอตรวจ (Z532)">
                        <input type="checkbox" id="qfExcludeAbnormal" class="qf-switch-input" checked>
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">ตัด Admit (ipt) / ER / ยกเลิก / ไม่รอตรวจ <small>(Z532)</small></span>
                    </label>

                    <label class="qf-switch-wrap qf-switch-card" for="qfExcludeLunchBreak" title="ไม่นับผู้ป่วยที่ช่วงเวลารับบริการทับซ้อนพักเที่ยง 12:00–13:00 น.">
                        <input type="checkbox" id="qfExcludeLunchBreak" class="qf-switch-input" checked>
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">ตัดติดพักเที่ยง <small>(12:00–13:00)</small></span>
                    </label>

                    <label class="qf-switch-wrap qf-switch-card" for="qfOnlyLunchBreak" title="แสดงเฉพาะผู้ป่วยที่ช่วงเวลารับบริการทับซ้อนพักเที่ยง 12:00–13:00 น. เพื่อเจาะดูสาเหตุ (จะปิดสวิตช์ตัดติดพักเที่ยงให้อัตโนมัติ)">
                        <input type="checkbox" id="qfOnlyLunchBreak" class="qf-switch-input">
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">ดูเฉพาะคนติดเที่ยง <small>(เจาะสาเหตุ 12:00–13:00)</small></span>
                    </label>

                    <label class="qf-switch-wrap qf-switch-card" for="qfExcludeRetroactive" title="ไม่นับเวลาที่เจ้าหน้าที่กดปิดบิลการเงินหรือยืนยันจ่ายยาย้อนหลัง/ข้ามวัน (ยังคงนับจำนวน Visit ตามปกติ)">
                        <input type="checkbox" id="qfExcludeRetroactive" class="qf-switch-input" checked>
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">ตัดบันทึกย้อนหลัง <small>(ปิดบิล/จ่ายยาย้อนหลัง/ข้ามวัน)</small></span>
                    </label>

                    <label class="qf-switch-wrap qf-switch-card" for="qfIncludeOutliers" title="รวมเคสที่มีเวลารวมผิดปกติ (< 1 นาที หรือ > 8 ชั่วโมง / 480 นาที)">
                        <input type="checkbox" id="qfIncludeOutliers" class="qf-switch-input">
                        <span class="qf-switch-track"></span>
                        <span class="qf-switch-text">รวมเคสเวลาผิดปกติ <small>(&lt; 1 น. หรือ &gt; 8 ชม. / 480 น.)</small></span>
                    </label>
                </div>

                {{-- Visit Reconciliation Strip ("สรุปยอด Visit หายไปไหน?") --}}
                <div class="qf-recon-bar" id="qfReconciliationBar" aria-label="สรุปยอด Visit หายไปไหน">
                    <div class="qf-recon-loading">กำลังคำนวณสรุปยอด Visit (Reconciliation)...</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== Section B0: Hero 120-Minute Target Scorecard (เริ่มกิจกรรม → กลับบ้าน) ===== --}}
    <section class="qf-goal-banner" id="qfGoalBanner" aria-label="เกณฑ์เป้าหมายระยะเวลารับบริการไม่เกิน 120 นาที">
        <div class="qf-goal-left">
            <div class="qf-goal-badge">
                <i class="fas fa-gift"></i> นโยบายของขวัญปีใหม่ 2570 สธ.: เริ่มกิจกรรม → กลับบ้าน ≤ {{ $qfTargetMin }} นาที (2 ชั่วโมง)
            </div>
            <div class="qf-goal-pass-row">
                <div class="qf-goal-pct qf-num" id="qfGoalPassPct">—</div>
                <div class="qf-goal-pass-meta">
                    <div class="qf-goal-pass-title">ผ่านเกณฑ์เป้าหมาย (≤ {{ $qfTargetMin }} นาที)</div>
                    <div class="qf-goal-pass-counts" id="qfGoalCounts">กำลังคำนวณ...</div>
                </div>
            </div>
            <div class="qf-goal-actions">
                <span class="qf-goal-status-pill" id="qfGoalStatusPill">รอโหลดข้อมูล...</span>
                <button type="button" class="qf-btn qf-btn-danger-soft qf-btn-sm" id="qfBtnFilterOver120">
                    <i class="fas fa-exclamation-triangle"></i> ดูเฉพาะเคสเกิน {{ $qfTargetMin }} นาที (<span id="qfGoalOver120BtnCount">0</span> ราย)
                </button>
            </div>
        </div>

        <div class="qf-goal-right">
            <div class="qf-goal-ruler-head">
                <span class="qf-goal-ruler-title">เปรียบเทียบเวลารวมทั้งระบบกับเส้นเป้าหมาย {{ $qfTargetMin }} นาที</span>
                <span class="qf-goal-diff-text" id="qfGoalDiffText">—</span>
            </div>

            <div class="qf-goal-ruler" id="qfGoalRuler">
                <div class="qf-ruler-track">
                    <div class="qf-ruler-zone qf-ruler-zone-ok" style="width:50%;"></div>
                    <div class="qf-ruler-zone qf-ruler-zone-warn" style="width:16.67%;"></div>
                    <div class="qf-ruler-zone qf-ruler-zone-crit" style="width:33.33%;"></div>
                    <div class="qf-ruler-target-line" style="left:66.67%;">
                        <span class="qf-ruler-target-tag">เป้า {{ $qfTargetMin }} น.</span>
                    </div>
                    <div class="qf-ruler-pin qf-ruler-pin-med" id="qfRulerPinMed" style="left:0%;display:none;" title="มัธยฐาน">
                        <span class="qf-ruler-pin-label" id="qfRulerLblMed">Med</span>
                    </div>
                    <div class="qf-ruler-pin qf-ruler-pin-mean" id="qfRulerPinMean" style="left:0%;display:none;" title="ค่าเฉลี่ย">
                        <span class="qf-ruler-pin-label" id="qfRulerLblMean">เฉลี่ย</span>
                    </div>
                    <div class="qf-ruler-pin qf-ruler-pin-p90" id="qfRulerPinP90" style="left:0%;display:none;" title="P90">
                        <span class="qf-ruler-pin-label" id="qfRulerLblP90">P90</span>
                    </div>
                </div>
                <div class="qf-ruler-ticks">
                    <span>0 น.</span>
                    <span>60 น.</span>
                    <span>90 น.</span>
                    <strong class="qf-ruler-tick-target">{{ $qfTargetMin }} น.</strong>
                    <span>180+ น.</span>
                </div>
            </div>

            <div class="qf-goal-bands-wrap">
                <div class="qf-goal-bands-bar" id="qfGoalBandsBar"></div>
                <div class="qf-goal-bands-legend" id="qfGoalBandsLegend"></div>
            </div>
        </div>
    </section>

    {{-- ===== Section B: Executive KPI Strip (6 Cards) ===== --}}
    <section class="qf-kpi-grid" aria-label="ตัวชี้วัดหลัก">
        <article class="qf-kpi-card" style="--qf-kpi-accent:#2563eb;">
            <div class="qf-kpi-top">
                <span class="qf-kpi-label">จำนวน Visit ทั้งหมด</span>
                <span class="qf-kpi-icon"><i class="fas fa-users"></i></span>
            </div>
            <div class="qf-kpi-value qf-num" id="qfKpiVisits">—</div>
            <div class="qf-kpi-meta" id="qfKpiVisitsMeta">
                <span>ผู้ป่วยไม่ซ้ำ — คน</span>
            </div>
        </article>

        <article class="qf-kpi-card" style="--qf-kpi-accent:#0f2a5f;">
            <div class="qf-kpi-top">
                <span class="qf-kpi-label">เวลารวมทั้งระบบเฉลี่ย</span>
                <span class="qf-kpi-icon" style="background:#eef2ff;color:#3730a3;"><i class="fas fa-stopwatch"></i></span>
            </div>
            <div class="qf-kpi-value qf-num" id="qfKpiTotalMean">—</div>
            <div class="qf-kpi-meta" id="qfKpiTotalMeta">
                <span>Median: — • P90: —</span>
            </div>
        </article>

        <article class="qf-kpi-card" style="--qf-kpi-accent:#dc2626;">
            <div class="qf-kpi-top">
                <span class="qf-kpi-label">คอขวดอันดับ 1</span>
                <span class="qf-kpi-icon" style="background:#fef2f2;color:#dc2626;"><i class="fas fa-exclamation-circle"></i></span>
            </div>
            <div class="qf-kpi-value qf-kpi-value-sm" id="qfKpiBottleneckName">—</div>
            <div class="qf-kpi-meta" id="qfKpiBottleneckMeta">
                <span>กำลังวิเคราะห์...</span>
            </div>
        </article>

        <article class="qf-kpi-card" style="--qf-kpi-accent:#f59e0b;">
            <div class="qf-kpi-top">
                <span class="qf-kpi-label">ช่วงเวลาหนาแน่นสูงสุด</span>
                <span class="qf-kpi-icon" style="background:#fffbeb;color:#d97706;"><i class="fas fa-fire"></i></span>
            </div>
            <div class="qf-kpi-value qf-num" id="qfKpiPeakSlot">—</div>
            <div class="qf-kpi-meta" id="qfKpiPeakMeta">
                <span>จำนวน — Visit</span>
            </div>
        </article>

        <article class="qf-kpi-card" style="--qf-kpi-accent:#7c3aed;">
            <div class="qf-kpi-top">
                <span class="qf-kpi-label">รอผลแลปเฉลี่ย (Order→Report)</span>
                <span class="qf-kpi-icon" style="background:#f5f3ff;color:#7c3aed;"><i class="fas fa-flask"></i></span>
            </div>
            <div class="qf-kpi-value qf-num" id="qfKpiLabAvg">—</div>
            <div class="qf-kpi-meta" id="qfKpiLabMeta">
                <span>รอรับ — • วิเคราะห์ — น.</span>
            </div>
        </article>

        <article class="qf-kpi-card" style="--qf-kpi-accent:#059669;">
            <div class="qf-kpi-top">
                <span class="qf-kpi-label">ผ่านเกณฑ์เป้าหมาย (≤{{ $qfTargetMin }} น.)</span>
                <span class="qf-kpi-icon" style="background:#ecfdf5;color:#059669;"><i class="fas fa-check-circle"></i></span>
            </div>
            <div class="qf-kpi-value qf-num" id="qfKpiSlaPct">—</div>
            <div id="qfKpiSlaBarWrap"></div>
        </article>
    </section>

    {{-- ===== Section B2: Executive Summary & Data Reliability Notes ===== --}}
    <section class="qf-card qf-reliability-card" id="qfReliabilityCard" aria-label="สรุปผลและหมายเหตุความน่าเชื่อถือของข้อมูล">
        <div class="qf-card-header qf-rel-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon" style="background:#eff6ff;color:#1d4ed8;"><i class="fas fa-shield-alt"></i></div>
                <div>
                    <h2 class="qf-card-title">สรุปผลอัตโนมัติ &amp; หมายเหตุความน่าเชื่อถือของข้อมูล</h2>
                    <p class="qf-card-desc">ประเมินความน่าเชื่อถือตามตัวกรองที่เลือก พร้อมคำอธิบายเหตุผลของตัวเลขแต่ละจุด (เปิด/ปิดตัวกรองได้อิสระด้านบนโดยไม่ตัดข้อมูลทิ้งถาวร)</p>
                </div>
            </div>
            <div class="qf-rel-header-actions">
                <span class="qf-rel-mode-badge" id="qfRelModeBadge">กำลังประเมิน...</span>
                <button type="button" class="qf-btn qf-btn-ghost qf-btn-sm" id="qfToggleRelBodyBtn" aria-expanded="true">
                    <i class="fas fa-chevron-up"></i> <span>ซ่อนรายละเอียด</span>
                </button>
            </div>
        </div>
        <div class="qf-card-body qf-rel-body" id="qfReliabilityBody">
            <div class="qf-rel-grid">
                <div class="qf-rel-col">
                    <h3 class="qf-rel-col-title"><i class="fas fa-lightbulb"></i> สรุปข้อค้นพบสำคัญ (Executive Summary)</h3>
                    <ul class="qf-rel-list" id="qfRelSummaryList">
                        <li>กำลังวิเคราะห์ข้อมูล...</li>
                    </ul>
                </div>
                <div class="qf-rel-col">
                    <h3 class="qf-rel-col-title"><i class="fas fa-info-circle"></i> หมายเหตุและข้อจำกัดข้อมูล HOSxP (ทำไมตัวเลขจึงเป็นแบบนี้)</h3>
                    <ul class="qf-rel-notes" id="qfRelNotesList">
                        <li>กำลังตรวจสอบโครงสร้างข้อมูลต้นทาง...</li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== Section B3: Google Gemini AI Whole-Page Analyzer ===== --}}
    <section class="qf-card qf-ai-card" id="qfGeminiCard" aria-label="วิเคราะห์ข้อมูลทั้งหน้าด้วย Google Gemini AI">
        <div class="qf-card-header qf-ai-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon qf-ai-icon"><i class="fas fa-sparkles"></i><i class="fas fa-robot"></i></div>
                <div>
                    <h2 class="qf-card-title">ผู้ช่วยวิเคราะห์ข้อมูลทั้งหน้าด้วย Google Gemini AI</h2>
                    <p class="qf-card-desc">วิเคราะห์สาเหตุคอขวด ภาพรวม 120 นาที และเคสติดพักเที่ยงจากตัวเลขสรุปหน้านี้ (PDPA-Safe: ส่งเฉพาะตัวเลขสรุป ไม่ส่ง HN/ชื่อผู้ป่วย)</p>
                </div>
            </div>
            <div class="qf-ai-header-badges">
                @if (!empty($geminiConfigured))
                    <span class="qf-ai-status-pill is-ready"><i class="fas fa-check-circle"></i> พร้อมใช้งาน ({{ $geminiModel ?? 'gemini-2.5-flash' }})</span>
                @else
                    <span class="qf-ai-status-pill is-unconfigured"><i class="fas fa-key"></i> ยังไม่ได้ใส่ GEMINI_API_KEY ใน .env</span>
                @endif
            </div>
        </div>
        <div class="qf-card-body">
            <div class="qf-ai-prompts" role="group" aria-label="คำถามวิเคราะห์ด่วน">
                <button type="button" class="qf-ai-chip" data-ai-prompt="">
                    <i class="fas fa-magic"></i> วิเคราะห์ภาพรวมทั้งหน้า (แนะนำ)
                </button>
                <button type="button" class="qf-ai-chip" data-ai-prompt="ช่วยวิเคราะห์เจาะลึกว่าทำไมคนไข้ถึงติดพักเที่ยง (12:00-13:00) เยอะ เป็นเพราะคนไข้เยอะเกินไป รอแลป รอหมอ หรือมาสาย พร้อมเสนอวิธีแก้ไข">
                    <i class="fas fa-utensils"></i> ทำไมคนไข้ติดเที่ยงเยอะ?
                </button>
                <button type="button" class="qf-ai-chip" data-ai-prompt="จุดคอขวดหลักที่ทำให้ผู้ป่วยรอนานเกิน 120 นาทีอยู่ที่จุดไหนบ้าง และควรเรียงลำดับการแก้ปัญหาจุดไหนก่อน">
                    <i class="fas fa-fire"></i> คอขวดหลัก &amp; วิธีแก้
                </button>
                <button type="button" class="qf-ai-chip" data-ai-prompt="วิเคราะห์ผลกระทบของการตรวจแลป (Lab/X-Ray) ต่อเวลารอคอยรวม เปรียบเทียบกลุ่มมีแลปและไม่มีแลป พร้อมแนวทางลดเวลารอผลแลป">
                    <i class="fas fa-vial"></i> ผลกระทบจากแลป
                </button>
                <button type="button" class="qf-ai-chip" data-ai-prompt="สรุปผลสั้นกระชับไม่เกิน 8 บรรทัด สำหรับส่งรายงานผู้บริหารทาง LINE กลุ่ม พร้อมตัวเลขสำคัญและจุดที่ต้องเร่งแก้ไข">
                    <i class="fas fa-comment-dots"></i> สรุปสั้นส่ง LINE ผู้บริหาร
                </button>
            </div>

            <div class="qf-ai-input-row">
                <input type="text" id="qfAiQuestion" class="qf-input qf-ai-input" maxlength="500"
                       placeholder="พิมพ์คำถามที่ต้องการให้ Gemini วิเคราะห์เพิ่มเติม หรือเว้นว่างเพื่อวิเคราะห์ภาพรวมทั้งหน้า...">
                <button type="button" class="qf-btn qf-btn-ai" id="qfAiRunBtn">
                    <i class="fas fa-wand-magic-sparkles"></i> <span>วิเคราะห์ด้วย Gemini AI</span>
                </button>
                <button type="button" class="qf-btn qf-btn-ghost" id="qfAiCopyBtn" style="display:none;" title="คัดลอกบทวิเคราะห์">
                    <i class="fas fa-copy"></i> คัดลอก
                </button>
            </div>

            <div class="qf-ai-error" id="qfAiError" role="alert"></div>

            <div class="qf-ai-loading" id="qfAiLoading">
                <span class="qf-ai-spinner"></span>
                <span>Google Gemini กำลังอ่านข้อมูลสรุปทั้งหน้าและวิเคราะห์สาเหตุ กรุณารอสักครู่ (ประมาณ 3–8 วินาที)...</span>
            </div>

            <div class="qf-ai-output" id="qfAiOutput">
                <div class="qf-ai-output-meta" id="qfAiOutputMeta"></div>
                <div class="qf-ai-markdown" id="qfAiMarkdown"></div>
            </div>
        </div>
    </section>

    {{-- ===== Section C: Hero Interactive Mind-Map Canvas ===== --}}
    <section class="qf-card qf-mindmap-card" id="qfMindMapCard" aria-label="แผนผัง Mind Map เส้นทางผู้ป่วย">
        <div class="qf-card-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon"><i class="fas fa-sitemap"></i></div>
                <div>
                    <h2 class="qf-card-title">แผนผังเส้นทางผู้ป่วยนอก OPD (Interactive Queue Flow Mind-Map)</h2>
                    <p class="qf-card-desc">แสดงการไหลผู้ป่วยนอก (OPD) ตั้งแต่เปิด Visit / ห้องเวชระเบียน (006) → ซักประวัติ → แลป/พบแพทย์ → หลังพบแพทย์ → การเงิน/ห้องยา → กลับบ้าน (เปิด/ปิดตัวกรองได้ด้านบน)</p>
                </div>
            </div>
            <div class="qf-legend-group">
                <span class="qf-legend-item"><span class="qf-dot qf-dot-ok"></span> ปกติ (≤{{ $qfSla['wait_between_points']['ok'] ?? 15 }} น.)</span>
                <span class="qf-legend-item"><span class="qf-dot qf-dot-warn"></span> เฝ้าระวัง (≤{{ $qfSla['wait_between_points']['warn'] ?? 30 }} น.)</span>
                <span class="qf-legend-item"><span class="qf-dot qf-dot-critical"></span> คอขวด (&gt;{{ $qfSla['wait_between_points']['warn'] ?? 30 }} น.)</span>
            </div>
        </div>

        <div class="qf-mindmap-toolbar">
            <div class="qf-mm-toolbar-left">
                <div class="qf-segmented" role="group" aria-label="รูปแบบแผนผัง">
                    <button type="button" class="qf-seg-btn is-active" data-mm-layout="tree">
                        <i class="fas fa-sitemap"></i> มายแมพเข้าใจง่าย
                    </button>
                    <button type="button" class="qf-seg-btn" data-mm-layout="flow">
                        <i class="fas fa-project-diagram"></i> เส้นทางไหลจริง
                    </button>
                </div>
                <div class="qf-segmented" role="group" aria-label="ค่าสถิติที่แสดงบนแผนผัง">
                    <button type="button" class="qf-seg-btn is-active" data-mm-metric="mean">Mean (เฉลี่ย)</button>
                    <button type="button" class="qf-seg-btn" data-mm-metric="median">Median</button>
                    <button type="button" class="qf-seg-btn" data-mm-metric="p90">P90</button>
                </div>
                <div class="qf-mm-search-wrap">
                    <i class="fas fa-search"></i>
                    <input type="text" id="qfMmSearch" class="qf-mm-search" placeholder="ค้นหา/ไฮไลต์แผนกหรือรหัส...">
                </div>
            </div>

            <div class="qf-mm-toolbar-right">
                <div class="qf-zoom-group" role="group" aria-label="ควบคุมการซูม">
                    <button type="button" class="qf-zoom-btn" id="qfZoomOutBtn" title="ซูมออก (-)"><i class="fas fa-minus"></i></button>
                    <button type="button" class="qf-zoom-btn qf-zoom-pct" id="qfZoomPct" title="รีเซ็ต 100%">100%</button>
                    <button type="button" class="qf-zoom-btn" id="qfZoomInBtn" title="ซูมเข้า (+)"><i class="fas fa-plus"></i></button>
                </div>
                <button type="button" class="qf-btn qf-btn-primary qf-btn-sm" id="qfMmExpandSubBtn" data-expanded="1" title="เปิด/ปิดการแตกจุดย่อยบนแผนผัง">
                    <i class="fas fa-code-branch"></i> แตกจุดย่อย
                </button>
                <button type="button" class="qf-btn qf-btn-ghost qf-btn-sm" id="qfMmFitBtn">
                    <i class="fas fa-compress-arrows-alt"></i> จัดกึ่งกลาง (Fit)
                </button>
                <button type="button" class="qf-btn qf-btn-ghost qf-btn-sm" id="qfMmFullscreenBtn">
                    <i class="fas fa-expand"></i> ขยายเต็มจอ
                </button>
            </div>
        </div>

        <div class="qf-mindmap-workspace">
            <div class="qf-mm-viewport" id="qfMindMapViewport" aria-label="พื้นที่แผนผัง Mind Map"></div>

            <aside class="qf-inspector is-closed" id="qfInspector" aria-label="รายละเอียดจุดบริการหรือรอยต่อที่เลือก">
                <div class="qf-inspector-head">
                    <div>
                        <h3 class="qf-inspector-title" id="qfInspectorTitle">—</h3>
                        <p class="qf-inspector-sub" id="qfInspectorSub">—</p>
                    </div>
                    <button type="button" class="qf-inspector-close" id="qfInspectorClose" aria-label="ปิดหน้าต่างรายละเอียด">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="qf-inspector-body" id="qfInspectorBody"></div>
                <div class="qf-inspector-foot" id="qfInspectorFoot"></div>
            </aside>
        </div>
    </section>

    {{-- ===== Section D1: 15-Stage OPD Breakdown Strip ===== --}}
    <section class="qf-card" aria-label="สรุประยะเวลารายขั้นตอนผู้ป่วยนอก (OPD)">
        <div class="qf-card-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon"><i class="fas fa-tasks"></i></div>
                <div>
                    <h2 class="qf-card-title">รายละเอียดระยะเวลารายขั้นตอนผู้ป่วยนอก (OPD)</h2>
                    <p class="qf-card-desc">แยกระยะเวลารอระหว่างจุด เวลาให้บริการจริง ห้องปฏิบัติการ และเวลารวมทั้ง Visit เฉพาะผู้ป่วยนอก (OPD • ไม่รวมจุดบริการ One-Stop Service)</p>
                </div>
            </div>
            <div class="qf-segmented" role="group" aria-label="กรองหมวดหมู่ขั้นตอน">
                <button type="button" class="qf-seg-btn is-active" data-stage-cat="all">ทั้งหมด</button>
                <button type="button" class="qf-seg-btn" data-stage-cat="wait">รอระหว่างจุด</button>
                <button type="button" class="qf-seg-btn" data-stage-cat="service">เวลาบริการ</button>
                <button type="button" class="qf-seg-btn" data-stage-cat="lab">ห้องแลป</button>
                <button type="button" class="qf-seg-btn" data-stage-cat="total">รวมทั้งหมด</button>
            </div>
        </div>
        <div class="qf-card-body">
            <div class="qf-stage-grid" id="qfStagesGrid">
                <div class="qf-empty-row" style="grid-column:1/-1;">กำลังโหลดข้อมูลขั้นตอน...</div>
            </div>
        </div>
    </section>

    {{-- ===== Section D2: Bottleneck & Department Comparison Charts ===== --}}
    <section class="qf-charts-grid" aria-label="กราฟวิเคราะห์คอขวดและเปรียบเทียบแผนก">
        <article class="qf-card">
            <div class="qf-card-header">
                <div class="qf-card-title-wrap">
                    <div class="qf-card-icon" style="background:#fef2f2;color:#dc2626;"><i class="fas fa-chart-bar"></i></div>
                    <div>
                        <h2 class="qf-card-title">10 อันดับจุดคอขวดที่รอนานที่สุด (Top Bottlenecks)</h2>
                        <p class="qf-card-desc">เรียงตามเวลารอเฉลี่ย (นาที) แยกสีตามระดับเกณฑ์ SLA</p>
                    </div>
                </div>
            </div>
            <div class="qf-card-body">
                <div class="qf-chart-box">
                    <canvas id="qfBottleneckChart"></canvas>
                </div>
            </div>
        </article>

        <article class="qf-card">
            <div class="qf-card-header">
                <div class="qf-card-title-wrap">
                    <div class="qf-card-icon" style="background:#eef2ff;color:#4f46e5;"><i class="fas fa-layer-group"></i></div>
                    <div>
                        <h2 class="qf-card-title">โครงสร้างระยะเวลารับบริการแยกตามแผนก (Top 10 แผนก)</h2>
                        <p class="qf-card-desc">เปรียบเทียบสัดส่วนเวลาแต่ละช่วง: ซักประวัติ • รอหมอ • แลป • พบหมอ • หลังพบแพทย์ • การเงิน • ห้องยา</p>
                    </div>
                </div>
            </div>
            <div class="qf-card-body">
                <div class="qf-chart-box">
                    <canvas id="qfDeptJourneyChart"></canvas>
                </div>
            </div>
        </article>
    </section>

    {{-- ===== Section D3: Executive MOPH 2570 Analytics ===== --}}
    <section class="qf-moph-section" aria-label="รายงานผู้บริหารมาตรฐาน สธ. 2570">
        {{-- Row 1: 4-Group Cohort Matrix (Left) + Data Quality >= 80% (Right) --}}
        <div class="qf-moph-grid-top">
            <article class="qf-card qf-moph-card">
                <div class="qf-card-header">
                    <div class="qf-card-title-wrap">
                        <div class="qf-card-icon" style="background:#eff6ff;color:#1d4ed8;"><i class="fas fa-th-large"></i></div>
                        <div>
                            <h2 class="qf-card-title">ตารางสรุปผู้บริหาร 4 กลุ่มผู้ป่วย (Walk-in vs นัดหมาย × มี/ไม่มี Lab/X-Ray)</h2>
                            <p class="qf-card-desc">เปรียบเทียบอัตราผ่านเกณฑ์ ≤{{ $qfTargetMin }} นาที เวลารอแต่ละช่วง และคอขวดหลักแยกตามกลุ่มผู้รับบริการ</p>
                        </div>
                    </div>
                </div>
                <div class="qf-card-body">
                    <div class="qf-table-wrap">
                        <table class="qf-table qf-moph-table">
                            <thead>
                                <tr>
                                    <th>กลุ่มผู้ป่วย</th>
                                    <th class="is-right">Visit</th>
                                    <th class="is-right">Valid</th>
                                    <th class="is-right">% ผ่าน ≤{{ $qfTargetMin }} น.</th>
                                    <th class="is-right">เฉลี่ย (น.)</th>
                                    <th class="is-right">มัธยฐาน</th>
                                    <th class="is-right">รอซักประวัติ</th>
                                    <th class="is-right">รอหมอ</th>
                                    <th class="is-right">ห้องยา</th>
                                    <th>คอขวดหลัก</th>
                                </tr>
                            </thead>
                            <tbody id="qfCohortTableBody">
                                <tr><td colspan="10" class="qf-empty-row">กำลังโหลดตารางสรุป 4 กลุ่มผู้ป่วย...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </article>

            <article class="qf-card qf-moph-card">
                <div class="qf-card-header">
                    <div class="qf-card-title-wrap">
                        <div class="qf-card-icon" style="background:#ecfdf5;color:#059669;"><i class="fas fa-clipboard-check"></i></div>
                        <div>
                            <h2 class="qf-card-title">คุณภาพและความครบถ้วนการลงเวลา</h2>
                            <p class="qf-card-desc">Data Quality — เกณฑ์มาตรฐาน สธ. ≥ 80%</p>
                        </div>
                    </div>
                </div>
                <div class="qf-card-body">
                    <div class="qf-dq-box" id="qfDataQualityBox">
                        <div class="qf-empty-row">กำลังประเมินความครบถ้วนการลงเวลา...</div>
                    </div>
                </div>
            </article>
        </div>

        {{-- Row 2: 5 Time Periods Summary (Left) + Daily/Weekly Trend Chart (Right) --}}
        <div class="qf-moph-grid-bottom">
            <article class="qf-card qf-moph-card">
                <div class="qf-card-header">
                    <div class="qf-card-title-wrap">
                        <div class="qf-card-icon" style="background:#fffbeb;color:#d97706;"><i class="fas fa-clock"></i></div>
                        <div>
                            <h2 class="qf-card-title">สรุป 5 ช่วงเวลาบริการ</h2>
                            <p class="qf-card-desc">เช้ามืด / เช้าหลัก / ใกล้เที่ยง / บ่าย / นอกเวลา</p>
                        </div>
                    </div>
                </div>
                <div class="qf-card-body">
                    <div class="qf-table-wrap">
                        <table class="qf-table qf-moph-table">
                            <thead>
                                <tr>
                                    <th>ช่วงเวลาบริการ</th>
                                    <th class="is-right">Visit</th>
                                    <th class="is-right">Valid</th>
                                    <th class="is-right">% ผ่าน ≤{{ $qfTargetMin }} น.</th>
                                    <th class="is-right">เฉลี่ย (น.)</th>
                                    <th class="is-right">มัธยฐาน</th>
                                </tr>
                            </thead>
                            <tbody id="qfTimePeriodsBody">
                                <tr><td colspan="6" class="qf-empty-row">กำลังโหลดข้อมูล 5 ช่วงเวลา...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </article>

            <article class="qf-card qf-moph-card">
                <div class="qf-card-header">
                    <div class="qf-card-title-wrap">
                        <div class="qf-card-icon" style="background:#f5f3ff;color:#7c3aed;"><i class="fas fa-chart-line"></i></div>
                        <div>
                            <h2 class="qf-card-title">แนวโน้มรายวัน / รายสัปดาห์ (% ผ่าน ≤{{ $qfTargetMin }} น. &amp; นาทีเฉลี่ย)</h2>
                            <p class="qf-card-desc">ติดตามผลการดำเนินงานเทียบเป้าหมาย สธ. อย่างต่อเนื่อง</p>
                        </div>
                    </div>
                    <div class="qf-segmented" role="group" aria-label="สลับมุมมองแนวโน้ม">
                        <button type="button" class="qf-seg-btn is-active" data-trend-mode="daily">รายวัน</button>
                        <button type="button" class="qf-seg-btn" data-trend-mode="weekly">รายสัปดาห์</button>
                    </div>
                </div>
                <div class="qf-card-body">
                    <div class="qf-chart-box qf-trend-chart-box">
                        <canvas id="qfTrendChart"></canvas>
                    </div>
                </div>
            </article>
        </div>
    </section>

    {{-- ===== Section E: Time-of-Day Density Heatmap ===== --}}
    <section class="qf-card" aria-label="แผนที่ความหนาแน่นรายช่วงเวลา">
        <div class="qf-card-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon" style="background:#fffbeb;color:#d97706;"><i class="fas fa-th"></i></div>
                <div>
                    <h2 class="qf-card-title">แผนที่ความหนาแน่นและเวลารอรายช่วงเวลา (Time-of-Day Density Heatmap)</h2>
                    <p class="qf-card-desc">แสดงคลื่นผู้ป่วยเข้าโรงพยาบาล (Arrival Wave) และความหนาแน่น/เวลารอของทุกแผนกในแต่ละช่วงเวลา</p>
                </div>
            </div>
            <div class="qf-heatmap-controls">
                <div class="qf-segmented" role="group" aria-label="ความละเอียดช่วงเวลา">
                    <button type="button" class="qf-seg-btn is-active" data-hm-bucket="60">ราย 1 ชั่วโมง</button>
                    <button type="button" class="qf-seg-btn" data-hm-bucket="30">ราย 30 นาที</button>
                </div>
                <div class="qf-segmented" role="group" aria-label="ตัวชี้วัดบนตารางสี">
                    <button type="button" class="qf-seg-btn is-active" data-hm-metric="count">จำนวนผู้ป่วย (ความหนาแน่น)</button>
                    <button type="button" class="qf-seg-btn" data-hm-metric="wait">เวลารอคอยเฉลี่ย (นาที)</button>
                </div>
            </div>
        </div>
        <div class="qf-card-body">
            <div class="qf-heatmap-scroll" id="qfHeatmapContainer">
                <div class="qf-empty-row">กำลังโหลดแผนที่ความหนาแน่น...</div>
            </div>
            <div class="qf-heatmap-legend">
                <span><i class="fas fa-mouse-pointer"></i> ชี้ที่ช่องเวลาเพื่อดูจำนวนผู้ป่วย เวลารอเฉลี่ย และเวลาบริการเฉลี่ย</span>
                <span class="qf-hm-scale">
                    <span class="qf-hm-scale-bar" id="qfHeatmapScaleBar"></span>
                    <span id="qfHeatmapScaleText">สเกลสี: อ่อน (ผู้ป่วยน้อย) → เข้ม (หนาแน่นสูงสุด)</span>
                </span>
            </div>
        </div>
    </section>

    {{-- ===== Section F: OPD Department Summary Table ===== --}}
    <section class="qf-card" aria-label="ตารางสรุปรายจุดบริการผู้ป่วยนอก (OPD)">
        <div class="qf-card-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon"><i class="fas fa-hospital-user"></i></div>
                <div>
                    <h2 class="qf-card-title">ตารางสรุปรายจุดบริการผู้ป่วยนอก (OPD)</h2>
                    <p class="qf-card-desc">เฉพาะจุดบริการผู้ป่วยนอก OPD (ไม่รวม One-Stop Service) • คลิกหัวคอลัมน์เพื่อเรียงลำดับ หรือกดปุ่ม "ดู Visit" เพื่อเจาะดูรายเคสของจุดบริการนั้น</p>
                </div>
            </div>
            <span class="qf-chip" id="qfDeptTableCount">แสดง 0 แผนก</span>
        </div>
        <div class="qf-card-body">
            <div class="qf-table-toolbar">
                <div class="qf-table-toolbar-left">
                    <div class="qf-segmented" role="group" aria-label="กลุ่มแผนก">
                        <button type="button" class="qf-seg-btn is-active" data-dept-group="all">ทั้งหมด</button>
                        <button type="button" class="qf-seg-btn" data-dept-group="main_opd">OPD หลัก</button>
                        <button type="button" class="qf-seg-btn" data-dept-group="fin_rx">การเงิน / ห้องยา</button>
                        <button type="button" class="qf-seg-btn" data-dept-group="ancillary">สนับสนุน (แลป/รังสี)</button>
                    </div>
                </div>
                <div class="qf-table-toolbar-right">
                    <input type="text" id="qfDeptSearch" class="qf-input" style="width:240px;height:34px;" placeholder="ค้นหารหัส หรือชื่อแผนก...">
                </div>
            </div>

            <div class="qf-table-wrap">
                <table class="qf-table" id="qfDeptTable">
                    <thead>
                        <tr>
                            <th class="qf-sortable" data-sort="depcode">รหัส <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable" data-sort="department">แผนก / จุดบริการ <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable is-right is-desc" data-sort="visit_count">จำนวน Visit <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable is-right" data-sort="avg_wait_in_min">รอเข้าจุด (น.) <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable is-right" data-sort="avg_service_min">เวลาบริการ (น.) <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable is-right" data-sort="avg_total_visit_min">รวมทั้ง Visit (น.) <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable is-right" data-sort="within_120_pct">ผ่านเป้า ≤{{ $qfTargetMin }} น. <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="qf-sortable is-center" data-sort="peak_slot">ช่วงพีค <i class="fas fa-sort qf-sort-icon"></i></th>
                            <th class="is-center">สถานะ</th>
                            <th class="is-center">เจาะดู</th>
                        </tr>
                    </thead>
                    <tbody id="qfDeptTableBody">
                        <tr><td colspan="10" class="qf-empty-row">กำลังโหลดข้อมูลแผนก...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- ===== Section G: PDPA-Safe Individual Visit Drill-Down ===== --}}
    <section class="qf-card" id="qfVisitsSection" aria-label="ตารางเจาะดูราย Visit">
        <div class="qf-card-header">
            <div class="qf-card-title-wrap">
                <div class="qf-card-icon" style="background:#ecfdf5;color:#059669;"><i class="fas fa-list-ol"></i></div>
                <div>
                    <h2 class="qf-card-title">เจาะดูราย Visit (PDPA-Safe Visit Drill-Down)</h2>
                    <p class="qf-card-desc">แสดงเฉพาะเลขคิว (oqueue) และ VN โดยไม่แสดง HN หรือชื่อผู้ป่วย • คลิกแถวหรือปุ่ม "ดู Timeline" เพื่อตรวจสอบทุกขั้นตอน</p>
                </div>
            </div>
            <span class="qf-chip qf-chip-pdpa"><i class="fas fa-user-shield"></i> ไม่มีข้อมูลส่วนบุคคล (Zero PII)</span>
        </div>
        <div class="qf-card-body">
            <div class="qf-table-toolbar">
                <div class="qf-table-toolbar-left">
                    <input type="text" id="qfVisitSearch" class="qf-input" style="width:210px;height:36px;" placeholder="ค้นหาเลขคิว (oqueue) / VN...">
                    <select id="qfVisitDepFilter" class="qf-select" style="width:220px;height:36px;">
                        <option value="all">ทุกแผนก / จุดบริการ</option>
                    </select>
                    <input type="number" id="qfVisitMinWait" class="qf-input" style="width:155px;height:36px;" min="0" step="5" placeholder="เวลารวมขั้นต่ำ (น.)">
                    <button type="button" class="qf-btn qf-btn-danger-soft qf-btn-sm" id="qfVisitOver120QuickBtn" title="กรองเฉพาะผู้ป่วยที่ใช้เวลารวมเกิน 120 นาที">
                        <i class="fas fa-clock"></i> เฉพาะเกิน {{ $qfTargetMin }} น.
                    </button>
                </div>
                <div class="qf-table-toolbar-right">
                    <select id="qfVisitSort" class="qf-select" style="width:190px;height:36px;">
                        <option value="total_desc">เรียง: รอนานสุดก่อน</option>
                        <option value="total_asc">เรียง: สั้นสุดก่อน</option>
                        <option value="open_asc">เรียง: เวลาเปิด Visit (เก่า→ใหม่)</option>
                        <option value="open_desc">เรียง: เวลาเปิด Visit (ใหม่→เก่า)</option>
                    </select>
                </div>
            </div>

            <div class="qf-table-wrap">
                <table class="qf-table" id="qfVisitsTable">
                    <thead>
                        <tr>
                            <th>วันที่</th>
                            <th class="is-center">คิว</th>
                            <th>VN</th>
                            <th>เวลาเปิด–จบ</th>
                            <th>แผนกหลัก</th>
                            <th>เส้นทางรับบริการ</th>
                            <th class="is-right">รอซักประวัติ</th>
                            <th class="is-right">ซักประวัติ</th>
                            <th class="is-right">รอหมอ</th>
                            <th class="is-right">แลป</th>
                            <th class="is-right">พบหมอ</th>
                            <th class="is-right">หลังพบแพทย์</th>
                            <th class="is-right">การเงิน</th>
                            <th class="is-right">รับยา</th>
                            <th class="is-right">รวม (น.)</th>
                            <th class="is-center">ไทม์ไลน์</th>
                        </tr>
                    </thead>
                    <tbody id="qfVisitsTableBody">
                        <tr><td colspan="16" class="qf-empty-row">กำลังโหลดรายการ Visit...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="qf-pagination">
                <div id="qfVisitsPageInfo">แสดง 0 รายการ</div>
                <div class="qf-page-btns">
                    <button type="button" class="qf-btn qf-btn-ghost qf-btn-sm" id="qfVisitsPrevBtn" disabled>
                        <i class="fas fa-chevron-left"></i> ก่อนหน้า
                    </button>
                    <span id="qfVisitsPageNum" style="font-weight:700;padding:0 6px;">หน้า 1 / 1</span>
                    <button type="button" class="qf-btn qf-btn-ghost qf-btn-sm" id="qfVisitsNextBtn" disabled>
                        ถัดไป <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </section>

    {{-- Shared Floating Tooltip --}}
    <div class="qf-tooltip" id="qfTooltip" role="tooltip"></div>

    {{-- ===== Visit Timeline Modal ===== --}}
    <div class="qf-modal-backdrop" id="qfTimelineModal" role="dialog" aria-modal="true" aria-labelledby="qfModalTitle">
        <div class="qf-modal">
            <div class="qf-modal-head">
                <div>
                    <h3 class="qf-modal-title" id="qfModalTitle">ไทม์ไลน์เส้นทางรับบริการ</h3>
                    <p class="qf-modal-sub" id="qfModalSub">—</p>
                </div>
                <button type="button" class="qf-modal-close" id="qfModalCloseBtn" aria-label="ปิดหน้าต่าง">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="qf-modal-body" id="qfModalBody"></div>
        </div>
    </div>
</div>

@php
    $qfClientConfig = [
        'dataUrl' => route('queue-flow.data'),
        'visitsUrl' => route('queue-flow.visits'),
        'visitDetailBaseUrl' => url('/queue-flow/visits'),
        'exportUrl' => route('queue-flow.export'),
        'aiAnalyzeUrl' => route('queue-flow.ai-analyze'),
        'csrfToken' => csrf_token(),
        'geminiConfigured' => !empty($geminiConfigured),
        'startDate' => $qfDefaultStart,
        'endDate' => $qfDefaultEnd,
        'sla' => $qfSla,
    ];
@endphp
<script>
    window.QUEUE_FLOW_CONFIG = {!! json_encode($qfClientConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="{{ asset('js/queue-flow-mindmap.js') }}?v={{ $qfMmVer }}"></script>
<script src="{{ asset('js/queue-flow-dashboard.js') }}?v={{ $qfJsVer }}"></script>
@endsection
