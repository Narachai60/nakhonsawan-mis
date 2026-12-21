<section class="hf-shell" id="hospitalFlow" data-url="{{ route('dashboard.flow-data') }}" data-details-url="{{ route('dashboard.visit-details', ['visitId'=>'__VISIT__']) }}" aria-label="ผังผู้รับบริการสามมิติ">
 <header class="hf-header">
  <div class="hf-brand"><span class="hf-cross" aria-hidden="true">✚</span><div><h3>โรงพยาบาลแม่วงก์</h3><p id="hfConfig">OPD · หอผู้ป่วยใน · HOME WARD · กำลังอ่านข้อมูลเรียลไทม์</p></div></div>
  <label class="hf-sr" for="hfDepartment">แผนกที่ลงทะเบียน</label><select id="hfDepartment"><option value="">ทุกแผนกที่นับเข้า</option></select>
  <button type="button" id="hfActiveOnly" class="hf-toggle-active is-on" aria-pressed="true" title="สลับระหว่างแสดงเฉพาะจุดบริการที่มีผู้ป่วยอยู่ขณะนี้ กับแสดงครบทุกห้อง">เฉพาะจุดที่มีคนอยู่</button>
  <button type="button" id="hfMode">◀ ย้อนดูวันนี้ (Replay)</button>
  <button type="button" id="hfReportToggle" aria-expanded="false">รายงานเวลารอ</button>
  <button type="button" id="hfMethodToggle" aria-expanded="false">วิธีคำนวณ</button>
  <div class="hf-clock"><strong id="hfClock">—</strong><span id="hfDate"></span></div>
 </header>
 <div class="hf-summary" aria-label="สรุปผัง">
  <div><span>OPD ที่ยังอยู่ใน รพ.</span><strong id="hfActive">—</strong><small id="hfActiveSub">Visit</small></div>
  <div title="ค่ามัธยฐานเวลารอของผู้ที่กำลังรออยู่ ณ ขณะนี้ (ไม่รวมห้องฉุกเฉิน)"><span>เวลารอมัธยฐาน</span><strong id="hfWait">—</strong><small id="hfWaitSub">นาที</small></div>
  <div id="hfDensityCard" class="hf-density-card" data-level="low" title="แสดงจุดบริการที่หนาแน่นหรือมีคอขวดสูงสุดในขณะนี้"><span>จุดคอขวดสูงสุด</span><strong id="hfDensity">—</strong><small id="hfDensityLabel">ทุกจุดคล่องตัว</small></div>
  <div><span>กลับบ้านแล้ววันนี้</span><strong id="hfReturned">—</strong><small>Visit</small></div>
  <div><span>ผู้ป่วยใน รพ.</span><strong id="hfInpatients">—</strong><small>ราย</small></div>
  <div><span>HOME WARD</span><strong id="hfHomeWard">—</strong><small>ราย</small></div>
  <p class="hf-secondary">PCU <b id="hfPCU">—</b> · รพ.สต. <b id="hfSatellite">—</b><br><span id="hfEstimated"></span></p>
 </div>
 <div class="hf-load-status" role="status"><span id="hfStatus">กำลังอ่านข้อมูลล่าสุด…</span><button id="hfRetry" type="button" hidden>ลองใหม่</button></div>
 <div id="hfReplay" class="hf-replay" hidden>
  <div class="hf-replay-toolbar"><button id="hfPlay" type="button">▶ เล่น Replay</button><label>ความเร็ว <select id="hfSpeed"><option value="60">1 นาที/วินาที</option><option value="300">5 นาที/วินาที</option><option value="900">15 นาที/วินาที</option></select></label><strong id="hfReplayClock">—</strong></div>
  <input id="hfTimeline" type="range" aria-label="เวลา Replay" step="30">
  <div id="hfStaffFilterWrap" class="hf-staff-filters" hidden><label>กรองรหัส <select id="hfRole"><option value="doctor">แพทย์</option><option value="nurse">ผู้คัดกรอง</option><option value="pharmacist">ผู้ปฏิบัติงานห้องยา</option></select></label><select id="hfStaff" aria-label="รหัสผู้ปฏิบัติงาน"><option value="">ทุกรหัส</option></select></div>
 </div>
 <div class="hf-workspace">
  <div class="hf-viewport">
   <div id="hfStage" class="mf-3d-stage"></div>
   <nav class="hf-map-controls" aria-label="ควบคุมผัง"><button type="button" id="hfZoomIn" aria-label="ขยายผัง">＋</button><button type="button" id="hfZoomOut" aria-label="ย่อผัง">−</button><button type="button" id="hfFit" aria-label="ดูทั้งผัง">⌂</button><button type="button" id="hfMotion" aria-label="พักการเดิน" aria-pressed="false">Ⅱ</button></nav>
   <p class="hf-map-hint">คลิกห้องหรือคนเพื่อดูรายละเอียด · ลากเพื่อเลื่อน · เลื่อนล้อเมาส์หรือกางนิ้วเพื่อซูม</p>
   <div id="hfMapError" class="hf-load-status" hidden>อุปกรณ์นี้แสดงภาพ 3D ไม่ได้ ยังเลือกดู Visit และจุดบริการได้ด้านล่าง</div>
  </div>
  <aside class="hf-zones"><h4>จุดบริการ <span>OPD</span></h4><div id="hfZones"></div><section class="hf-ward-section"><h4>หอผู้ป่วยใน <span>IPD</span></h4><p id="hfWardStatus" class="hf-ward-note">กำลังอ่านทะเบียนเตียง…</p><div id="hfWardZones"></div><p class="hf-ward-note">ตึกผู้ป่วยในแยก 5 ห้องจริง: หอผู้ป่วยใน (1–24) · ห้องพิเศษ (P) · ห้องควบคุมโรค (C) · เตียงแทรก (T) · HOME WARD (001–010) · สีเขียว = เตียงว่าง, ฟ้า = มีผู้ป่วย, เทา = ข้อมูลขัดแย้ง</p></section></aside>
 </div>
 <p class="hf-avatar-legend" id="hfAvatarLegend">ตัวละครแยกเพศและช่วงวัยตามทะเบียน · ลักษณะเป็นภาพแทน ไม่ใช่รูปลักษณ์จริง</p>
 <div class="hf-pick"><label for="hfPicker">เลือก Visit</label><select id="hfPicker"><option value="">คลิกคนในผัง หรือเลือกเลขคิว</option></select></div>
 <section class="hf-zone-detail" id="hfZoneDetail" hidden aria-labelledby="hfZoneDetailTitle">
  <header>
   <div><h4 id="hfZoneDetailTitle" tabindex="-1"></h4><p id="hfZoneDetailCap"></p></div>
   <span class="hf-zone-badge" id="hfZoneDetailBadge" data-level="low"></span>
   <button type="button" id="hfZoneDetailClose" aria-label="ปิดรายละเอียดจุดบริการ">✕</button>
  </header>
  <div class="hf-zone-detail-stats" id="hfZoneDetailStats"></div>
  <p class="hf-flow-heading">รายการผู้รับบริการในจุดนี้ขณะนี้ (ไม่แสดงชื่อหรือ HN)</p>
  <ul class="hf-zone-detail-list" id="hfZoneDetailList"></ul>
 </section>
 <article class="hf-patient" id="hfWardPatient" hidden aria-labelledby="hfWardPatientTitle"><header><span class="hf-queue">IPD</span><div><h4 id="hfWardPatientTitle" tabindex="-1"></h4><p id="hfWardPatientBed"></p><p id="hfWardPatientAppearance"></p></div><button id="hfWardClose" type="button" aria-label="ปิดรายละเอียดผู้ป่วยใน">✕</button></header><p id="hfWardPatientTime"></p><div class="hf-patient-footer"><strong id="hfWardPatientState"></strong><button id="hfWardFollow" type="button">ติดตามตัวละคร</button></div><p class="hf-ward-note">ตำแหน่งตามเตียงปัจจุบันในระบบ (iptadm.bedno) · ไม่แสดงชื่อ HN หรือ AN</p></article>
 <article class="hf-patient" id="hfPatient" hidden aria-labelledby="hfPatientTitle">
  <header><span id="hfQueueBadge" class="hf-queue"></span><div><h4 id="hfPatientTitle" tabindex="-1"></h4><p id="hfPatientTime"></p><p class="hf-avatar-badge" id="hfPatientAppearance"></p></div><span class="hf-status-pill" id="hfPatientStatus"></span><button type="button" id="hfClose" aria-label="ปิดรายละเอียด">✕</button></header>
  <p class="hf-flow-heading">เส้นทางตามเวลาที่บันทึกจริง</p><div class="hf-journey-path" id="hfJourneyPath"></div>
  <p class="hf-flow-note" id="hfFlowNote" hidden></p>
  <p class="hf-flow-heading">สรุปหลักฐานแต่ละขั้นตามเส้นทางจริงของเคสนี้</p>
  <ol class="hf-steps" id="hfSteps"></ol><div class="hf-patient-footer"><strong id="hfPatientWait"></strong><span id="hfExitReason"></span><button type="button" id="hfFollow">ติดตามตัวละคร</button></div>
  <details id="hfHistory"><summary>ดูหลักฐานเวลารายจุดบริการ</summary><ol class="hf-history" id="hfHistoryRows"></ol></details>
  <details id="hfClinical"><summary>เพศ อายุ และข้อมูลคัดกรอง</summary><p id="hfClinicalText">เลือก Visit เพื่อโหลดข้อมูล</p><dl id="hfVitals"></dl><button type="button" id="hfClinicalRetry" hidden>ลองใหม่</button></details>
 </article>
 <section id="hfReport" class="hf-report" hidden aria-label="รายงานเวลารอ">
  <header><h4>รายงานเวลารอจากบันทึกจริงวันนี้</h4><button type="button" id="hfPrint">พิมพ์รายงาน</button></header>
  <p id="hfReportScope"></p><div id="hfReportStats" class="hf-report-stats"></div><p id="hfReportMissing"></p>
  <div class="hf-table-scroll" tabindex="0"><table><thead><tr><th>แผนก</th><th>Visit</th><th>รอซักประวัติ (มัธยฐาน)</th><th>รอพบแพทย์ (มัธยฐาน)</th><th>รอรับยา (มัธยฐาน)</th><th>รอรวม เฉลี่ย</th><th>มัธยฐาน</th><th>P90</th><th>ข้อมูลไม่ครบ</th></tr></thead><tbody id="hfReportRows"></tbody></table></div>
  <p class="hf-note">หน่วย: นาที · — คือไม่มีตัวอย่างที่เวลาครบ · ไม่นับช่วงที่จุดจบหายหรือใช้เวลาออกประมาณเป็นจุดจบ · ไม่แยกเวลารอ ER/ห้องฟัน · คำนวณจาก ovst_service_time, lab_head, xray_head, rcpt_print และ service_time จริงของ รพ.แม่วงก์</p>
 </section>
 <details id="hfMethod" class="hf-method"><summary>วิธีคำนวณและข้อจำกัดของข้อมูล</summary>
  <p>อ่านข้อมูลแบบอ่านอย่างเดียวจากฐานข้อมูล HOSxP XE v4 (PostgreSQL) · ไม่แก้ไขข้อมูลต้นทาง · หน้าสาธารณะไม่ส่ง HN, ชื่อ-สกุล, CID, สัญญาณชีพรายบุคคล หรือรหัสเจ้าหน้าที่ (PDPA-safe)</p>
  <ul>
   <li><strong>แหล่งเวลารายจุดบริการ (HOSxP XE v4):</strong> ใช้ตาราง <code>ovst_service_time</code> (แยกช่วง <em>กำลังบริการ</em> ออกจาก <em>รอจุดถัดไป</em> และ <em>เสร็จแล้ว</em>) ร่วมกับ <code>lab_head</code> (ตัดใบสั่งเจาะเลือดล่วงหน้า <code>pre_ordered</code> ที่ยังไม่รับสิ่งส่งตรวจวันนี้), <code>xray_head</code> (ห้องเอกซเรย์ 017 แยกจากห้องแล็บ 001), <code>rcpt_print</code> (การเงิน 007), <code>dtmain</code> (ทันตกรรม 011), <code>er_regist</code> (ฉุกเฉิน 030) และช่องเวลาจริง <code>service1, 2, 3, 5 (คีย์ยา 010), 6 (การเงิน 007), 7 (จ่ายยา 010), 9 (กายภาพ 016), 10 (ฟัน 011)</code></li>
   <li><strong>12 จุดบริการจริงของ รพ.แม่วงก์:</strong> ปีกบน (OPD หลัก) ได้แก่ เวชระเบียน (006) → ซักประวัติ (031+) → ห้องตรวจแพทย์ (009) → ห้องแล็บ (001) → ห้องเอกซเรย์ (017) → ห้องการเงิน (007) → ห้องยา (010) → ทางออก · ปีกล่าง (ฉุกเฉินและ One-Stop) ได้แก่ ห้องฉุกเฉิน (030), ห้องฟัน (011), แพทย์แผนไทย (005), กายภาพบำบัด (016), ฝากครรภ์/ส่งเสริมฯ (012, 029)</li>
   <li><strong>การคัดแยกกลุ่มที่ไม่ใช่คิวหน้าห้อง OPD:</strong> แยก <code>053</code> / <code>spclty=31</code> (เจาะเลือด รพ.สต. / ประจำปี) ออกจากยอด OPD ปัจจุบัน · แยก <code>039</code> (งานประกัน/เคลมหลังบ้าน) ออกจากห้องการเงิน และแยก <code>034</code> (ส่งยากลับบ้าน) ออกจากคิวหน้าห้องยา เพื่อให้ผู้ป่วยที่กลับบ้านไปแล้วไม่ถูกดึงกลับมาค้างในห้อง</li>
   <li><strong>สถานะจบ Visit และ Admit IPD:</strong> ถือว่าจบบริการเมื่อส่งกลับบ้าน (<code>046</code>/<code>999</code>), จ่ายยาเสร็จ (<code>OPD-RX-DISPENSE</code>/<code>service7</code>), ปิดการเงินเสร็จโดยไม่มียารอรับ (หลัง 3 นาที), คลินิก One-Stop เสร็จสิ้น, หรือรับไว้เป็นผู้ป่วยใน (Admit IPD) · กรณีไม่มีความเคลื่อนไหวเกินกำหนด (เวชระเบียน 15 น., การเงิน 20 น., ห้องยา/One-Stop 30 น., X-Ray 45 น., แล็บ 60 น., OPD ทั่วไป 90 น., ER 180–240 น.) จึงประเมินว่าออกแล้ว</li>
   <li><strong>หอผู้ป่วยใน (IPD) และ HOME WARD:</strong> อ่านตำแหน่งเตียงปัจจุบันจาก <code>iptadm.bedno</code> เฉพาะหอผู้ป่วย <code>01</code> (fallback <code>ipt_bed_stat</code> หากว่าง) แยกเตียงหลัก 30 เตียง (1–24, P, C) ออกจากเตียงแทรก <code>T</code> และแยก <code>HOME WARD</code> (หอ 04) เป็นยอดต่างหาก · แสดงเฉพาะโหมดหน้าสด</li>
   <li><strong>เวลารอมัธยฐานและจุดคอขวดสูงสุด:</strong> ใช้ค่ามัธยฐานของผู้ที่กำลังรออยู่จริงในขณะนั้น (ไม่นับผู้ที่กำลังรับบริการและไม่นับ ER) · ตัวชี้วัดคอขวดประเมินจากทั้งอัตราครองที่นั่งและเวลารอเทียบเป้าหมายรายจุด (ซักประวัติ 45 น., พบแพทย์ 30 น., รับยา 15 น.) เพื่อไม่ให้ห้องว่างถ่วงกลบห้องที่กำลังแน่น</li>
   <li><strong>โหมดหน้าสด (Live) ยึดข้อมูลจริงจาก <code>ovst.ovstost</code> + <code>ovst.cur_dep</code> 100%:</strong> เคสที่ <code>ovst.ovstost = '00'</code> (กำลังรับบริการ) จะวางตรงตามจุดบริการปัจจุบัน <code>ovst.cur_dep</code> ตรงกับหน้าจอ HOSxP ของพยาบาลทุกจุด · เคสที่จำหน่าย/กลับบ้านแล้ว (<code>ovstost ≠ '00'</code> เช่น 99, 95, 97, 64, 62 หรือ <code>cur_dep = 046/999</code>) จะถูกตัดออกทันทีไม่ค้างในห้อง · ส่วนโหมด <strong>Replay ย้อนดูทั้งวัน</strong> จะจำลองเส้นทางย้อนหลังจาก <code>ovst_service_time</code></li>
  </ul>
 </details>
</section>
