@php
    $qfeDefaultEnd = $endDate ?? now()->toDateString();
    $qfeDefaultStart = $startDate ?? now()->subDays(6)->toDateString();
@endphp

<div class="qfe-root" id="qfeRoot">
    {{-- ===== ER Header Strip ===== --}}
    <div class="qfe-intro-strip">
        <div class="qfe-intro-left">
            <div class="qfe-intro-icon"><i class="fas fa-ambulance"></i></div>
            <div>
                <h2 class="qfe-intro-title">ห้องฉุกเฉิน “ER อุ่นใจ ปีใหม่ 2570” (เป้าหมาย ≤ 2 ชั่วโมง / สูตร 20-70-30)</h2>
                <p class="qfe-intro-sub">
                    วิเคราะห์เวลารอคอย ER จาก HOSxP XE v4 (<code>er_regist</code>, <code>er_emergency_type</code>, <code>ovst</code>, <code>lab_head</code>, <code>xray_head</code>, <code>ipt</code>)
                    ครอบคลุม Triage ≤ 4 นาที, เกณฑ์ ESI 1–5, สูตร 20-70-30, Observe ≤ 4 ชม. และ Fast Track (Stroke / STEMI / Sepsis)
                </p>
            </div>
        </div>
        <div class="qfe-intro-chips">
            <span class="qfe-chip qfe-chip-er"><i class="fas fa-heartbeat"></i> นโยบายของขวัญปีใหม่ สธ. 2570</span>
            <span class="qfe-chip qfe-chip-teal"><i class="far fa-clock"></i> <span id="qfeUpdatedAtText">ยังไม่โหลดข้อมูล</span></span>
        </div>
    </div>

    {{-- ===== Loading & Banners ===== --}}
    <div class="qfe-loading-bar" id="qfeLoadingBar" aria-hidden="true"></div>

    <div class="qfe-banner qfe-banner-error" id="qfeErrorBanner" role="alert">
        <i class="fas fa-exclamation-triangle"></i>
        <span id="qfeErrorText"></span>
    </div>

    <div class="qfe-banner qfe-banner-info" id="qfeEmptyBanner" role="status">
        <i class="fas fa-info-circle"></i>
        <span>ไม่พบข้อมูลผู้ป่วยห้องฉุกเฉิน (ER) ในช่วงวันที่และตัวกรองที่เลือก กรุณาปรับช่วงวันที่หรือเงื่อนไขตัวกรอง</span>
    </div>

    {{-- ===== 1. ER Filter Bar ===== --}}
    <section class="qfe-card" aria-label="ตัวกรองข้อมูลห้องฉุกเฉิน">
        <div class="qfe-card-body">
            <div class="qfe-filter-top">
                <div class="qfe-preset-group" role="group" aria-label="ช่วงวันที่ด่วน ER">
                    <span class="qfe-preset-label"><i class="far fa-calendar-alt"></i> ช่วงเวลาด่วน:</span>
                    <button type="button" class="qfe-preset-btn" data-qfe-preset="today">วันนี้</button>
                    <button type="button" class="qfe-preset-btn" data-qfe-preset="yesterday">เมื่อวาน</button>
                    <button type="button" class="qfe-preset-btn is-active" data-qfe-preset="7d">7 วัน</button>
                    <button type="button" class="qfe-preset-btn" data-qfe-preset="30d">30 วัน</button>
                    <button type="button" class="qfe-preset-btn" data-qfe-preset="month">เดือนนี้</button>
                </div>
                <div class="qfe-filter-actions">
                    <button type="button" class="qfe-btn qfe-btn-primary" id="qfeBtnRefresh">
                        <i class="fas fa-sync-alt"></i> รีเฟรช
                    </button>
                    <button type="button" class="qfe-btn qfe-btn-excel" id="qfeBtnExport">
                        <i class="fas fa-file-excel"></i> ดาวน์โหลด Excel (.xlsx)
                    </button>
                </div>
            </div>

            <div class="qfe-filter-grid">
                <div class="qfe-form-group">
                    <label for="qfeStartDate">วันที่เริ่มต้น</label>
                    <input type="date" id="qfeStartDate" class="qfe-input thai-datepicker" value="{{ $qfeDefaultStart }}">
                </div>
                <div class="qfe-form-group">
                    <label for="qfeEndDate">วันที่สิ้นสุด</label>
                    <input type="date" id="qfeEndDate" class="qfe-input thai-datepicker" value="{{ $qfeDefaultEnd }}">
                </div>
                <div class="qfe-form-group">
                    <label for="qfeEsiScope">ขอบเขตระดับ ESI</label>
                    <select id="qfeEsiScope" class="qfe-select">
                        <option value="all">ทั้งหมด (ESI 1–5)</option>
                        <option value="urgent_1_3">เฉพาะ ESI 1–3 (ฉุกเฉินจริง)</option>
                        <option value="observe">เฉพาะ Observe (≤ 4 ชม.)</option>
                        <option value="1">ESI 1 วิกฤต (สีแดง / เป้า 0 น.)</option>
                        <option value="2">ESI 2 ฉุกเฉินเร่งด่วน (สีชมพู / ≤ 10 น.)</option>
                        <option value="3">ESI 3 เร่งด่วน (สีเหลือง / ≤ 20 น.)</option>
                        <option value="4">ESI 4 ไม่รุนแรง (สีเขียว / ≤ 60 น.)</option>
                        <option value="5">ESI 5 ไม่ฉุกเฉิน (สีขาว / ≤ 120 น.)</option>
                    </select>
                </div>
                <div class="qfe-form-group">
                    <label for="qfeShift">เวรปฏิบัติงาน</label>
                    <select id="qfeShift" class="qfe-select">
                        <option value="all">ทุกเวร (24 ชม.)</option>
                        <option value="morning">เวรเช้า (08:00–16:00)</option>
                        <option value="afternoon">เวรบ่าย (16:00–00:00)</option>
                        <option value="night">เวรดึก (00:00–08:00)</option>
                    </select>
                </div>
                <div class="qfe-form-group">
                    <label for="qfeDisposition">สถานะจำหน่าย</label>
                    <select id="qfeDisposition" class="qfe-select">
                        <option value="all">ทั้งหมด</option>
                        <option value="home">กลับบ้าน</option>
                        <option value="admit">Admit (รับไว้ใน รพ.)</option>
                        <option value="refer">Refer (ส่งต่อ)</option>
                        <option value="other">อื่นๆ</option>
                    </select>
                </div>
            </div>

            <div class="qfe-switch-row">
                <label class="qfe-switch-wrap" for="qfeUseFallback">
                    <input type="checkbox" id="qfeUseFallback" class="qfe-switch-input" checked>
                    <span class="qfe-switch-track"></span>
                    <span class="qfe-switch-text">
                        ใช้ fallback <code>ovst_service_time</code> (OPD-ER) เมื่อเวลาใน <code>er_regist</code> ว่าง
                        <small>(ติดป้ายระบุแหล่งเวลาชัดเจนทุกจุด ไม่เฉลี่ยเคสที่ขาดเวลาจริง)</small>
                    </span>
                </label>
                <div id="qfeFilterMetaChips" class="qfe-intro-chips"></div>
            </div>

            <div class="qfe-banner-source" id="qfeSourceNotice">
                <i class="fas fa-database" style="margin-top:2px;color:#0f766e;"></i>
                <span id="qfeSourceNoticeText">
                    กำลังเตรียมข้อมูลแหล่งเวลาและระดับความครบถ้วนของบันทึกในฐานข้อมูล <code>er_regist</code>...
                </span>
            </div>
        </div>
    </section>

    {{-- ===== 2. Hero ER 20-70-30 Scorecard ===== --}}
    <section class="qfe-hero" aria-label="สรุปเป้าหมาย ER อุ่นใจ สูตร 20-70-30">
        <div class="qfe-hero-top">
            <div>
                <div class="qfe-hero-eyebrow">
                    <i class="fas fa-award"></i> เป้าหมาย ER อุ่นใจ ปีใหม่ 2570 • สูตร 20-70-30 (รวม ≤ 120 นาที)
                </div>
                <h3 class="qfe-hero-title">ผลลัพธ์เวลารวมผู้ป่วยห้องฉุกเฉิน (Door-to-Disposition)</h3>
                <p class="qfe-hero-sub" id="qfeHeroSubText">เข้าประตู→พบแพทย์ ≤ 20 น. | ตรวจรักษา/รอผล ≤ 70 น. | ตัดสินใจ/จำหน่าย ≤ 30 น.</p>
            </div>
            <div class="qfe-hero-score">
                <div class="qfe-hero-pct-box">
                    <div class="qfe-hero-pct-label">อัตราผ่านเกณฑ์ ≤ 120 นาที</div>
                    <div class="qfe-hero-pct qfe-num" id="qfeHeroPassPct">—</div>
                </div>
            </div>
        </div>

        <div class="qfe-hero-pills">
            <span class="qfe-hero-pill is-ok"><i class="fas fa-check-circle"></i> ผ่าน ≤ 120 น.: <strong class="qfe-num" id="qfeHeroPassCount">—</strong> ราย</span>
            <span class="qfe-hero-pill is-over"><i class="fas fa-exclamation-circle"></i> เกิน 120 น.: <strong class="qfe-num" id="qfeHeroOverCount">—</strong> ราย</span>
            <span class="qfe-hero-pill is-miss"><i class="far fa-question-circle"></i> ขาดเวลาจำหน่าย: <strong class="qfe-num" id="qfeHeroMissingCount">—</strong> ราย</span>
            <button type="button" class="qfe-hero-action-btn" id="qfeBtnJumpOver120">
                <i class="fas fa-search"></i> ดูเฉพาะเคสเกิน 120 น.
            </button>
        </div>

        {{-- Horizontal Ruler 0 / 20 / 90 / 120 / 240+ min --}}
        <div class="qfe-ruler-box">
            <div class="qfe-ruler-head">
                <span><i class="fas fa-ruler-horizontal"></i> ไม้บรรทัดเทียบเวลาจริงกับเป้าหมาย (นาที)</span>
                <span id="qfeRulerSummaryText" class="qfe-num">มัธยฐาน — | เฉลี่ย — | P90 —</span>
            </div>
            <div class="qfe-ruler-track" aria-hidden="true">
                <div class="qfe-ruler-zone z1" title="0–20 น. (เข้าประตู→พบแพทย์)"></div>
                <div class="qfe-ruler-zone z2" title="20–90 น. (ตรวจรักษา/รอผล 70 น.)"></div>
                <div class="qfe-ruler-zone z3" title="90–120 น. (ตัดสินใจ/จำหน่าย 30 น.)"></div>
                <div class="qfe-ruler-zone z4" title="> 120 น. (เกินเป้าหมาย)"></div>
                <div class="qfe-ruler-pin pin-med" id="qfePinMed" style="left:0%;display:none;">
                    <span class="qfe-ruler-pin-tag qfe-num" id="qfePinMedTag">Med —</span>
                    <span class="qfe-ruler-pin-stem"></span>
                </div>
                <div class="qfe-ruler-pin pin-mean" id="qfePinMean" style="left:0%;display:none;">
                    <span class="qfe-ruler-pin-tag qfe-num" id="qfePinMeanTag">Avg —</span>
                    <span class="qfe-ruler-pin-stem"></span>
                </div>
                <div class="qfe-ruler-pin pin-p90" id="qfePinP90" style="left:0%;display:none;">
                    <span class="qfe-ruler-pin-tag qfe-num" id="qfePinP90Tag">P90 —</span>
                    <span class="qfe-ruler-pin-stem"></span>
                </div>
            </div>
            <div class="qfe-ruler-ticks qfe-num">
                <span style="left:0%;">0 น.</span>
                <span style="left:8.333%;">20 น.</span>
                <span style="left:37.5%;">90 น.</span>
                <span style="left:50%;">120 น. (เป้า)</span>
                <span style="left:100%;">240+ น.</span>
            </div>
        </div>

        {{-- 3-Segment 20-70-30 Comparison --}}
        <div class="qfe-seg-grid" id="qfeGoalSegments"></div>

        {{-- LOS Distribution Bands --}}
        <div class="qfe-los-box">
            <div class="qfe-los-head">
                <span><i class="fas fa-layer-group"></i> การกระจายช่วงเวลารวม ER LOS</span>
                <span id="qfeLosBandsNote" class="qfe-num">รวมเคสที่มีเวลาจำหน่ายจริง — ราย</span>
            </div>
            <div class="qfe-los-stack" id="qfeLosStack"></div>
            <div class="qfe-los-legend" id="qfeLosLegend"></div>
        </div>
    </section>

    {{-- ===== 3. Six Executive ER KPI Cards ===== --}}
    <section class="qfe-kpi-grid" aria-label="ตัวชี้วัดหลักห้องฉุกเฉิน">
        <div class="qfe-kpi-card is-navy">
            <div class="qfe-kpi-top">
                <span class="qfe-kpi-label">จำนวนผู้มารับบริการ ER (Visit)</span>
                <span class="qfe-kpi-icon"><i class="fas fa-users"></i></span>
            </div>
            <div class="qfe-kpi-value qfe-num" id="qfeKpiVisits">—</div>
            <div class="qfe-kpi-sub" id="qfeKpiPatientsSub">ผู้ป่วยไม่ซ้ำ — คน</div>
            <div class="qfe-kpi-meta" id="qfeKpiVisitsMeta"></div>
        </div>

        <div class="qfe-kpi-card is-teal">
            <div class="qfe-kpi-top">
                <span class="qfe-kpi-label">คัดแยก Triage ≤ 4 นาที</span>
                <span class="qfe-kpi-icon"><i class="fas fa-user-nurse"></i></span>
            </div>
            <div class="qfe-kpi-value qfe-num" id="qfeKpiTriage">—</div>
            <div class="qfe-kpi-sub" id="qfeKpiTriageSub">เฉลี่ย — | มัธยฐาน — | ขาดบันทึก —</div>
            <div class="qfe-kpi-meta" id="qfeKpiTriageMeta"></div>
        </div>

        <div class="qfe-kpi-card is-red">
            <div class="qfe-kpi-top">
                <span class="qfe-kpi-label">รอพบแพทย์ (Door → Doctor)</span>
                <span class="qfe-kpi-icon"><i class="fas fa-user-md"></i></span>
            </div>
            <div class="qfe-kpi-value qfe-num" id="qfeKpiDoctor">—</div>
            <div class="qfe-kpi-sub" id="qfeKpiDoctorSub">มัธยฐาน — | P90 — | ≤ 20 น.: —</div>
            <div class="qfe-kpi-meta" id="qfeKpiDoctorMeta"></div>
        </div>

        <div class="qfe-kpi-card is-green">
            <div class="qfe-kpi-top">
                <span class="qfe-kpi-label">เวลารวม ER LOS ≤ 120 นาที</span>
                <span class="qfe-kpi-icon"><i class="fas fa-stopwatch"></i></span>
            </div>
            <div class="qfe-kpi-value qfe-num" id="qfeKpiLos">—</div>
            <div class="qfe-kpi-sub" id="qfeKpiLosSub">เฉลี่ย — | มัธยฐาน — | P90 —</div>
            <div class="qfe-kpi-meta" id="qfeKpiLosMeta"></div>
        </div>

        <div class="qfe-kpi-card is-amber">
            <div class="qfe-kpi-top">
                <span class="qfe-kpi-label">สังเกตอาการ Observe ≤ 4 ชม. (240 น.)</span>
                <span class="qfe-kpi-icon"><i class="fas fa-procedures"></i></span>
            </div>
            <div class="qfe-kpi-value qfe-num" id="qfeKpiObserve">—</div>
            <div class="qfe-kpi-sub" id="qfeKpiObserveSub">เคส Observe — ราย | เกิน 240 น.: — | ขาดเวลา —</div>
            <div class="qfe-kpi-meta" id="qfeKpiObserveMeta"></div>
        </div>

        <div class="qfe-kpi-card">
            <div class="qfe-kpi-top">
                <span class="qfe-kpi-label">ความครบถ้วนการบันทึกเวลา</span>
                <span class="qfe-kpi-icon"><i class="fas fa-clipboard-check"></i></span>
            </div>
            <div class="qfe-kpi-value qfe-num" id="qfeKpiComplete">—</div>
            <div class="qfe-kpi-sub" id="qfeKpiCompleteSub">ใช้ fallback OPD-ER — ราย</div>
            <div class="qfe-kpi-meta" id="qfeKpiCompleteMeta"></div>
        </div>
    </section>

    {{-- ===== 4. ESI 1-5 Benchmark Table + Chart + Rule-Based Insights ===== --}}
    <section class="qfe-card" aria-label="เปรียบเทียบระดับความรุนแรง ESI 1-5">
        <div class="qfe-card-header">
            <div class="qfe-card-title-wrap">
                <span class="qfe-card-icon is-red"><i class="fas fa-traffic-light"></i></span>
                <div>
                    <h3 class="qfe-card-title">เปรียบเทียบระดับความรุนแรง ESI 1–5 ตามเกณฑ์ ER อุ่นใจ ปีใหม่ 2570</h3>
                    <p class="qfe-card-sub">ระดับ 3 (เหลือง) ยึดเป้าใหม่ ≤ 20 นาที แสดงเทียบกับเกณฑ์ MOPH ED Triage เดิม (≤ 30 นาที)</p>
                </div>
            </div>
        </div>
        <div class="qfe-card-body">
            <div class="qfe-split-2">
                <div class="qfe-table-wrap">
                    <table class="qfe-table" id="qfeEsiTable">
                        <thead>
                            <tr>
                                <th>ระดับ ESI</th>
                                <th class="is-right">จำนวน</th>
                                <th class="is-right">สัดส่วน</th>
                                <th class="is-center">เป้าใหม่ (เทียบเดิม)</th>
                                <th class="is-right">ผ่านรอแพทย์</th>
                                <th class="is-right">รอแพทย์ Avg / Med / P90</th>
                                <th class="is-right">LOS ≤ 120 น.</th>
                                <th class="is-right">ขาดเวลา</th>
                                <th class="is-right">Admit / Refer</th>
                            </tr>
                        </thead>
                        <tbody id="qfeEsiTableBody">
                            <tr><td colspan="9" class="qfe-empty-row">กำลังโหลดตาราง ESI 1–5...</td></tr>
                        </tbody>
                    </table>
                </div>

                <div>
                    <div class="qfe-chart-box">
                        <canvas id="qfeEsiChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="qfe-insights-wrap">
                <h4 class="qfe-insights-title"><i class="fas fa-lightbulb" style="color:#d97706;"></i> บทวิเคราะห์คอขวดอัตโนมัติ (Rule-Based ER Insights)</h4>
                <div class="qfe-insights-list" id="qfeInsightsList">
                    <div class="qfe-insight-item is-info">
                        <div class="qfe-insight-body">ยังไม่มีผลวิเคราะห์ — กรุณารอข้อมูลโหลดเสร็จสิ้น</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== 5. Fast Track (Stroke / STEMI / Sepsis) ===== --}}
    <section class="qfe-card" aria-label="ตัวชี้วัด Fast Track">
        <div class="qfe-card-header">
            <div class="qfe-card-title-wrap">
                <span class="qfe-card-icon is-amber"><i class="fas fa-bolt"></i></span>
                <div>
                    <h3 class="qfe-card-title">Fast Track โรคเร่งด่วนวิกฤต (Stroke / STEMI / Sepsis)</h3>
                    <p class="qfe-card-sub">แสดงผลเฉพาะข้อมูลที่บันทึกเวลาจริงใน <code>er_regist</code> หากยังไม่พบการลงเวลาจะระบุอย่างตรงไปตรงมา</p>
                </div>
            </div>
        </div>
        <div class="qfe-card-body">
            <div class="qfe-ft-grid" id="qfeFastTrackGrid">
                <div class="qfe-ft-card is-stroke">
                    <div class="qfe-ft-empty"><i class="far fa-clock"></i> กำลังโหลดข้อมูล Fast Track...</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== 6. Interactive ER Mind-Map (SVG) ===== --}}
    <section class="qfe-card" aria-label="แผนผังเส้นทางผู้ป่วยห้องฉุกเฉิน">
        <div class="qfe-card-header">
            <div class="qfe-card-title-wrap">
                <span class="qfe-card-icon is-teal"><i class="fas fa-project-diagram"></i></span>
                <div>
                    <h3 class="qfe-card-title">แผนผังเส้นทางห้องฉุกเฉิน (Interactive ER Mind-Map)</h3>
                    <p class="qfe-card-sub">คลิกที่จุดบริการเพื่อดูรายละเอียดเวลาเฉลี่ย มัธยฐาน P90 สัดส่วนผ่านเกณฑ์ และจำนวนขาดบันทึก</p>
                </div>
            </div>
        </div>
        <div class="qfe-card-body">
            <div class="qfe-mm-toolbar">
                <div class="qfe-seg-toggle" role="group" aria-label="เลือกค่าสถิติบน Mind-Map">
                    <button type="button" class="qfe-seg-toggle-btn is-active" data-qfe-mm-metric="mean">เฉลี่ย (Mean)</button>
                    <button type="button" class="qfe-seg-toggle-btn" data-qfe-mm-metric="median">มัธยฐาน (Median)</button>
                    <button type="button" class="qfe-seg-toggle-btn" data-qfe-mm-metric="p90">P90</button>
                </div>
                <div class="qfe-mm-legend">
                    <span><span class="qfe-dot qfe-dot-ok"></span> ผ่านเกณฑ์</span>
                    <span><span class="qfe-dot qfe-dot-warn"></span> เฝ้าระวัง</span>
                    <span><span class="qfe-dot qfe-dot-critical"></span> เกินเกณฑ์/คอขวด</span>
                    <span><span class="qfe-dot qfe-dot-neutral"></span> ข้อมูลอ้างอิง/ขาดเวลา</span>
                </div>
            </div>

            <div class="qfe-mm-canvas-wrap">
                <svg id="qfeMindmapSvg" class="qfe-mm-svg" viewBox="0 0 1180 420" role="img" aria-label="ER Mind-Map Flow"></svg>
            </div>

            <div class="qfe-mm-inspector" id="qfeMindmapInspector">
                <div>
                    <h4 class="qfe-mm-ins-title" id="qfeMmInsTitle">คลิกที่จุดใดจุดหนึ่งในแผนผังเพื่อดูรายละเอียด</h4>
                    <p class="qfe-mm-ins-sub" id="qfeMmInsSub">แสดงสถิติเวลาจริงตามตัวกรองที่เลือก พร้อมสถานะความครบถ้วนของข้อมูล</p>
                </div>
                <div class="qfe-mm-ins-metrics" id="qfeMmInsMetrics"></div>
            </div>
        </div>
    </section>

    {{-- ===== 7. Shift Comparison & 24-Hour Density Heatmap ===== --}}
    <section class="qfe-card" aria-label="เปรียบเทียบเวรและความหนาแน่น 24 ชั่วโมง">
        <div class="qfe-card-header">
            <div class="qfe-card-title-wrap">
                <span class="qfe-card-icon is-navy"><i class="fas fa-chart-area"></i></span>
                <div>
                    <h3 class="qfe-card-title">เปรียบเทียบภาระงาน 3 เวร (เช้า/บ่าย/ดึก) & ความหนาแน่นรายชั่วโมง 24 ชม.</h3>
                    <p class="qfe-card-sub">ช่วยระบุช่วงเวลาพีคเพื่อจัดอัตรากำลังแพทย์/พยาบาล ER และเปิดช่องทางด่วนเพิ่มเติม</p>
                </div>
            </div>
            <div class="qfe-seg-toggle" role="group" aria-label="เลือกค่าบน Heatmap">
                <button type="button" class="qfe-seg-toggle-btn is-active" data-qfe-hm-metric="count">จำนวนเคส</button>
                <button type="button" class="qfe-seg-toggle-btn" data-qfe-hm-metric="wait">รอพบแพทย์ Avg</button>
                <button type="button" class="qfe-seg-toggle-btn" data-qfe-hm-metric="los">ER LOS Avg</button>
            </div>
        </div>
        <div class="qfe-card-body">
            <div class="qfe-split-even">
                <div>
                    <div class="qfe-chart-box-sm">
                        <canvas id="qfeShiftChart"></canvas>
                    </div>
                </div>
                <div>
                    <div class="qfe-chart-box-sm">
                        <canvas id="qfeHourlyChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="qfe-hm-wrap" id="qfeHeatmapWrap">
                <div style="font-size:12.5px;color:#64748b;padding:12px;">กำลังโหลดตาราง Heatmap 24 ชั่วโมง...</div>
            </div>
            <div class="qfe-hm-legend">
                <span>น้อย</span>
                <span class="qfe-hm-scale"></span>
                <span>มาก / หนาแน่นสูง</span>
                <span id="qfePeakHourText" style="margin-left:10px;font-weight:700;color:#0f2a5f;"></span>
            </div>
        </div>
    </section>

    {{-- ===== 8. PDPA-Safe ER Visit Drill-Down Table ===== --}}
    <section class="qfe-card" id="qfeVisitsSection" aria-label="ตารางเจาะดูรายเคสห้องฉุกเฉิน">
        <div class="qfe-card-header">
            <div class="qfe-card-title-wrap">
                <span class="qfe-card-icon is-red"><i class="fas fa-list-alt"></i></span>
                <div>
                    <h3 class="qfe-card-title">ตารางเจาะดูรายเคสห้องฉุกเฉิน (PDPA-Safe Drill-Down)</h3>
                    <p class="qfe-card-sub">ไม่แสดง HN / CID / ชื่อผู้ป่วย / VN ดิบ ใช้รหัสอ้างอิงปกปิดและโทเค็นชั่วคราวอายุ 30 นาที</p>
                </div>
            </div>
        </div>
        <div class="qfe-card-body">
            <div class="qfe-drill-toolbar">
                <input type="search" id="qfeVisitsSearch" class="qfe-input qfe-drill-search" placeholder="ค้นหาคิว หรือรหัสอ้างอิง (เช่น 0213)...">
                <label class="qfe-drill-check" for="qfeOnlyOver120">
                    <input type="checkbox" id="qfeOnlyOver120">
                    <span>เฉพาะเกิน 120 น.</span>
                </label>
                <label class="qfe-drill-check is-missing-toggle" for="qfeMissingOnly">
                    <input type="checkbox" id="qfeMissingOnly">
                    <span>เฉพาะข้อมูลไม่ครบ</span>
                </label>
                <select id="qfeMissingField" class="qfe-select" style="width:auto;min-width:190px;" aria-label="กรองตามช่องข้อมูลที่ขาด">
                    <option value="all">ทุกช่องที่ขาด (ทั้งหมด)</option>
                    <option value="enter_er_time">ขาด: เวลาเข้า ER</option>
                    <option value="triage">ขาด: คัดแยก Triage</option>
                    <option value="doctor_tx_time">ขาด: เวลาพบแพทย์</option>
                    <option value="decision_dt">ขาด: เวลาตัดสินใจ</option>
                    <option value="finish_or_leave">ขาด: เวลาออก ER</option>
                    <option value="esi">ขาด: ระดับ ESI</option>
                    <option value="leave_status">ขาด: สถานะจำหน่าย</option>
                </select>
                <div style="display:flex;align-items:center;gap:6px;">
                    <label for="qfeMinWait" style="font-size:12px;font-weight:700;color:#475569;white-space:nowrap;">รอแพทย์ ≥</label>
                    <input type="number" min="0" max="720" id="qfeMinWait" class="qfe-input" style="width:86px;" placeholder="นาที">
                </div>
                <select id="qfeVisitsSort" class="qfe-select" style="width:auto;min-width:215px;">
                    <option value="total_desc">เรียง: เวลารวม ER LOS (มาก→น้อย)</option>
                    <option value="missing_desc">เรียง: ข้อมูลที่ขาด (มาก→น้อย)</option>
                    <option value="doctor_wait_desc">เรียง: รอพบแพทย์ (มาก→น้อย)</option>
                    <option value="arrival_desc">เรียง: เวลามา ER (ใหม่→เก่า)</option>
                    <option value="arrival_asc">เรียง: เวลามา ER (เก่า→ใหม่)</option>
                </select>
            </div>

            <div class="qfe-missing-bar" id="qfeMissingBar" aria-label="สรุปช่องข้อมูลที่ขาดเพื่อให้พยาบาลติดตาม"></div>

            <div class="qfe-table-wrap">
                <table class="qfe-table" id="qfeVisitsTable">
                    <thead>
                        <tr>
                            <th>วันที่</th>
                            <th class="is-center">คิว</th>
                            <th>รหัสอ้างอิง</th>
                            <th>เวลามา–ออก</th>
                            <th>ระดับ ESI</th>
                            <th>เวร</th>
                            <th>สถานะจำหน่าย</th>
                            <th class="is-right">Triage</th>
                            <th class="is-right">รอแพทย์</th>
                            <th class="is-right">รักษา</th>
                            <th class="is-right">จำหน่าย</th>
                            <th class="is-right">รวม (น.)</th>
                            <th>ข้อมูลที่ขาดใน HOSxP</th>
                            <th class="is-center">แหล่งเวลา</th>
                            <th class="is-center">ไทม์ไลน์</th>
                        </tr>
                    </thead>
                    <tbody id="qfeVisitsTableBody">
                        <tr><td colspan="15" class="qfe-empty-row">เปิดแท็บ ER เพื่อโหลดรายการเคส...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="qfe-pagination">
                <div id="qfeVisitsPageInfo">แสดง 0 รายการ</div>
                <div class="qfe-page-btns">
                    <button type="button" class="qfe-btn qfe-btn-ghost qfe-btn-sm" id="qfeVisitsPrevBtn" disabled>
                        <i class="fas fa-chevron-left"></i> ก่อนหน้า
                    </button>
                    <span id="qfeVisitsPageNum" style="font-weight:700;padding:0 8px;">หน้า 1 / 1</span>
                    <button type="button" class="qfe-btn qfe-btn-ghost qfe-btn-sm" id="qfeVisitsNextBtn" disabled>
                        ถัดไป <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== 9. Official Policy Sources Footer ===== --}}
    <section class="qfe-card" aria-label="แหล่งอ้างอิงนโยบายและเกณฑ์มาตรฐาน">
        <div class="qfe-card-header">
            <div class="qfe-card-title-wrap">
                <span class="qfe-card-icon is-teal"><i class="fas fa-book-medical"></i></span>
                <div>
                    <h3 class="qfe-card-title">แหล่งอ้างอิงนโยบายและเกณฑ์มาตรฐานทางการ</h3>
                    <p class="qfe-card-sub">กระทรวงสาธารณสุข กรมการแพทย์ สถาบันการแพทย์ฉุกเฉินแห่งชาติ (สพฉ.) และศูนย์ต่อต้านข่าวปลอม</p>
                </div>
            </div>
        </div>
        <div class="qfe-card-body">
            <div class="qfe-sources-grid" id="qfeSourcesGrid">
                <div class="qfe-source-card">
                    <div class="qfe-source-desc">กำลังโหลดรายการแหล่งอ้างอิง...</div>
                </div>
            </div>
        </div>
    </section>

    {{-- Floating Tooltip --}}
    <div class="qfe-tooltip" id="qfeTooltip" role="tooltip"></div>

    {{-- Visit Timeline Modal --}}
    <div class="qfe-modal-backdrop" id="qfeTimelineModal" role="dialog" aria-modal="true" aria-labelledby="qfeModalTitle">
        <div class="qfe-modal">
            <div class="qfe-modal-head">
                <div>
                    <h3 class="qfe-modal-title" id="qfeModalTitle">ไทม์ไลน์ผู้ป่วยห้องฉุกเฉิน</h3>
                    <p class="qfe-modal-sub" id="qfeModalSub">—</p>
                </div>
                <button type="button" class="qfe-modal-close" id="qfeModalCloseBtn" aria-label="ปิดหน้าต่าง">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="qfe-modal-body" id="qfeModalBody"></div>
        </div>
    </div>
</div>
