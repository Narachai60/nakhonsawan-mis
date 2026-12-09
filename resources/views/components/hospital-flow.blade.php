<section class="hf-shell" id="hospitalFlow" data-url="{{ route('dashboard.flow-data') }}" data-details-url="{{ route('dashboard.visit-details', ['visitId'=>'__VISIT__']) }}" aria-label="ผังผู้รับบริการสามมิติ">
 <header class="hf-header">
  <div class="hf-brand"><span class="hf-cross" aria-hidden="true">✚</span><div><h3>โรงพยาบาลแม่วงก์</h3><p id="hfConfig">ผู้ป่วยนอก (OPD) · กำลังอ่านการตั้งค่าโซน</p></div></div>
  <label class="hf-sr" for="hfDepartment">แผนกที่ลงทะเบียน</label><select id="hfDepartment"><option value="">ทุกแผนกที่นับเข้า</option></select>
  <button type="button" id="hfMode">◀ ย้อนดูวันนี้ (Replay)</button>
  <button type="button" id="hfMethodToggle" aria-expanded="false">วิธีคำนวณ</button>
  <div class="hf-clock"><strong id="hfClock">—</strong><span id="hfDate"></span></div>
 </header>
 <div class="hf-summary" aria-label="สรุปผัง">
  <div><span>OPD ที่ยังอยู่ใน รพ.</span><strong id="hfActive">—</strong><small>Visit</small></div>
  <div><span>รอเฉลี่ย <small>(มัธยฐาน)</small></span><strong id="hfWait">—</strong><small>นาที</small></div>
  <div><span>ความหนาแน่น</span><strong id="hfDensity">—</strong><small id="hfDensityLabel"></small></div>
  <div><span>กลับบ้านแล้ววันนี้</span><strong id="hfReturned">—</strong><small>Visit</small></div>
  <div><span>ผู้ป่วยใน รพ.</span><strong id="hfInpatients">—</strong><small>ราย</small></div>
  <div><span>HOME WARD</span><strong id="hfHomeWard">—</strong><small>ราย</small></div>
  <p class="hf-secondary">PCU <b id="hfPCU">—</b> · รพ.สต. <b id="hfSatellite">—</b><br><span id="hfEstimated"></span></p>
 </div>
 <div class="hf-load-status" role="status"><span id="hfStatus">กำลังอ่านข้อมูลล่าสุด…</span><button id="hfRetry" type="button" hidden>ลองใหม่</button></div>
 <div id="hfReplay" class="hf-replay" hidden>
  <div class="hf-replay-toolbar"><button id="hfPlay" type="button">▶ เล่น Replay</button><label>ความเร็ว <select id="hfSpeed"><option value="60">1 นาที/วินาที</option><option value="300">5 นาที/วินาที</option><option value="900">15 นาที/วินาที</option></select></label><strong id="hfReplayClock">—</strong></div>
  <input id="hfTimeline" type="range" aria-label="เวลา Replay" step="30">
  <div class="hf-staff-filters"><label>กรองรหัส <select id="hfRole"><option value="doctor">แพทย์</option><option value="nurse">ผู้คัดกรอง</option><option value="pharmacist">ผู้ปฏิบัติงานห้องยา</option></select></label><select id="hfStaff" aria-label="รหัสผู้ปฏิบัติงาน"><option value="">ทุกรหัส</option></select><button id="hfReportToggle" type="button" aria-expanded="false">รายงานเวลารอ</button></div>
 </div>
 <div class="hf-workspace">
  <div class="hf-viewport">
   <div id="hfStage" class="mf-3d-stage"></div>
   <nav class="hf-map-controls" aria-label="ควบคุมผัง"><button type="button" id="hfZoomIn" aria-label="ขยายผัง">＋</button><button type="button" id="hfZoomOut" aria-label="ย่อผัง">−</button><button type="button" id="hfFit" aria-label="ดูทั้งผัง">⌂</button><button type="button" id="hfMotion" aria-label="พักการเดิน" aria-pressed="false">Ⅱ</button></nav>
   <p class="hf-map-hint">คลิกคนเพื่อดูขั้นตอน · ลากเพื่อเลื่อนผัง · กางนิ้วเพื่อซูม</p>
   <div id="hfMapError" class="hf-load-status" hidden>อุปกรณ์นี้แสดงภาพ 3D ไม่ได้ ยังเลือกดู Visit และจุดบริการได้ด้านล่าง</div>
  </div>
  <aside class="hf-zones"><h4>จุดบริการ <span>OPD</span></h4><div id="hfZones"></div><section class="hf-ward-section"><h4>หอผู้ป่วยใน <span>IPD</span></h4><p id="hfWardStatus" class="hf-ward-note">กำลังอ่านทะเบียนเตียง…</p><div id="hfWardZones"></div><p class="hf-ward-note">เตียงหลัก 1–24 / 01–24 และ P, C · เตียงแทรก T แสดงแยกห้อง · HOME WARD แสดงยอดแยก ไม่เป็นผู้ป่วยในผังโรงพยาบาล · ไม่รวมเตียงรอรับ · สีเขียว = ไม่พบผู้ป่วยผูกเตียง, ฟ้า = มีผู้ป่วย, เทา = ข้อมูลขัดแย้ง</p></section></aside>
 </div>
 <p class="hf-avatar-legend" id="hfAvatarLegend">ตัวละครแยกเพศและช่วงวัยตามทะเบียน · ลักษณะเป็นภาพแทน ไม่ใช่รูปลักษณ์จริง</p>
 <div class="hf-pick"><label for="hfPicker">เลือก Visit</label><select id="hfPicker"><option value="">คลิกคนในผัง หรือเลือกเลขคิว</option></select></div>
 <article class="hf-patient" id="hfWardPatient" hidden aria-labelledby="hfWardPatientTitle"><header><span class="hf-queue">IPD</span><div><h4 id="hfWardPatientTitle" tabindex="-1"></h4><p id="hfWardPatientBed"></p><p id="hfWardPatientAppearance"></p></div><button id="hfWardClose" type="button" aria-label="ปิดรายละเอียดผู้ป่วยใน">✕</button></header><p id="hfWardPatientTime"></p><div class="hf-patient-footer"><strong id="hfWardPatientState"></strong><button id="hfWardFollow" type="button">ติดตามตัวละคร</button></div><p class="hf-ward-note">ตำแหน่งตามเตียงที่บันทึกในระบบ · ไม่แสดงชื่อ HN หรือ AN</p></article>
 <article class="hf-patient" id="hfPatient" hidden aria-labelledby="hfPatientTitle">
  <header><span id="hfQueueBadge" class="hf-queue"></span><div><h4 id="hfPatientTitle" tabindex="-1"></h4><p id="hfPatientTime"></p><p class="hf-avatar-badge" id="hfPatientAppearance"></p></div><span class="hf-status-pill" id="hfPatientStatus"></span><button type="button" id="hfClose" aria-label="ปิดรายละเอียด">✕</button></header>
  <p class="hf-flow-heading">เส้นทางตามเวลาที่บันทึกจริง</p><div class="hf-journey-path" id="hfJourneyPath"></div>
  <p class="hf-flow-note" id="hfFlowNote" hidden></p>
  <p class="hf-flow-heading">สรุปหลักฐานแต่ละขั้น · การไม่พบเวลาไม่ได้ยืนยันว่าข้ามบริการ</p>
  <ol class="hf-steps" id="hfSteps"></ol><div class="hf-patient-footer"><strong id="hfPatientWait"></strong><span id="hfExitReason"></span><button type="button" id="hfFollow">ติดตามตัวละคร</button></div>
  <details id="hfHistory"><summary>ดูหลักฐานเวลารายจุดบริการ</summary><ol class="hf-history" id="hfHistoryRows"></ol></details>
  <details id="hfClinical"><summary>เพศ อายุ และข้อมูลคัดกรอง</summary><p id="hfClinicalText">เลือก Visit เพื่อโหลดข้อมูล</p><dl id="hfVitals"></dl><button type="button" id="hfClinicalRetry" hidden>ลองใหม่</button></details>
 </article>
 <section id="hfReport" class="hf-report" hidden aria-label="รายงานเวลารอ">
  <header><h4>รายงานจากเวลาที่บันทึกวันนี้</h4><button type="button" id="hfPrint">พิมพ์รายงาน</button></header>
  <p id="hfReportScope"></p><div id="hfReportStats" class="hf-report-stats"></div><p id="hfReportMissing"></p>
  <div class="hf-table-scroll" tabindex="0"><table><thead><tr><th>แผนก / รหัสผู้ปฏิบัติงาน</th><th>Visit</th><th>รอซักประวัติ</th><th>รอพบแพทย์</th><th>รอรับยา</th><th>รอรวม เฉลี่ย</th><th>มัธยฐาน</th><th>P90</th><th>ข้อมูลไม่ครบ</th></tr></thead><tbody id="hfReportRows"></tbody></table></div>
  <p class="hf-note">หน่วย: นาที · — คือไม่มีตัวอย่างที่เวลาครบ · ไม่นับช่วงที่จุดจบหายหรือใช้เวลาออกประมาณเป็นจุดจบ · ไม่แยกเวลารอ ER/ห้องฟัน · รอรวมเป็นผลรวมช่วงรอแต่ละบริการ รวมแล็บ แม้มีเวลาทับซ้อนกัน จึงอาจต่างจากเวลาที่อยู่ในโรงพยาบาล</p>
 </section>
 <details id="hfMethod" class="hf-method"><summary>วิธีคำนวณและข้อจำกัดของข้อมูล</summary>
  <p>ผู้ป่วยในนับจาก ipt หอ 01 ที่ยังไม่จำหน่ายและอยู่เตียงหลักหรือเตียงแทรก T · HOME WARD นับจากหอ 04 แยกต่างหาก · ไม่รวมเตียงรอรับ · ตำแหน่งใช้ ipt_bed_stat ล่าสุดเรียง adm_date และ ipt_bed_stat_id · ภาพเตียงตามทะเบียนไม่ได้ยืนยันความพร้อมเปิดรับผู้ป่วย · ข้อมูลหอผู้ป่วยในแสดงเฉพาะปัจจุบัน</p><p>อ่านอย่างเดียวจาก PostgreSQL ของ HOSxP · ไม่แก้ข้อมูลต้นทาง · หน้าสาธารณะไม่มี HN ชื่อ หรือ CID · เวลาทั้งหมดอิงบันทึกใน HOSxP ไม่ใช่เวลานั่งรอจริงที่จับด้วยนาฬิกา</p>
  <p>เส้นทางจริงอ่าน service1–service20 พร้อมรหัสห้อง และประวัติ opd_dep_queue เรียงตามเวลา การไม่พบเวลาไม่ได้แปลว่าข้ามบริการ และแล็บไม่ใช่ขั้นตอนบังคับของทุก Visit ถ้ารหัสห้องขัดกับชื่อขั้นตอน จะใช้เป็นบันทึกจุดบริการโดยไม่เดาว่าเป็นเวลาเริ่ม/เสร็จ</p>
  <ul><li>นับ OPD pt_subtype = 0 ไม่รวม AN ที่ไม่ว่าง และ main_dep 600–607 · PCU แยกจากความหนาแน่น</li><li>กลับบ้าน: ส่ง 999 → ปิดสิทธิครบทุกสิทธิ → จ่ายยาเสร็จ → ไม่มีความเคลื่อนไหวเกินกำหนด (ประมาณ)</li><li>หน้าสด: รอเฉลี่ยคือมัธยฐานของผู้ที่กำลังรอ · ความหนาแน่นไม่รวม ER: ต่ำกว่า 45% ว่าง, 45–น้อยกว่า 80% ปานกลาง, ตั้งแต่ 80% แน่น</li><li>แล็บรอรับสิ่งส่งตรวจไม่เกิน 60 นาที · ER แสดง 20 นาที หรือสังเกตอาการ 180 นาที โดยไม่แสดงคิวและเวลารอ</li><li>หมดความเคลื่อนไหว: ห้องยา/การเงิน 60 นาที, อื่น ๆ 120 นาที, ER สังเกตอาการ 240 นาที หรือ ER ทั่วไป 60 นาที</li><li>Replay ปิดสิทธิช้ากว่ากิจกรรมสุดท้ายเกิน 60 นาที ใช้กิจกรรมสุดท้าย + 10 นาที และระบุว่าเป็นเวลาประมาณ</li><li>รายงานใช้เฉพาะช่วงรอที่มีจุดเริ่ม/จบ รอรวมคือผลรวมทุกช่วง รวมแพทย์เสร็จ→ห้องยารับ และแล็บ แม้มีเวลาทับซ้อนกัน · P90 ใช้การแทรกค่าระหว่างลำดับ</li><li>เป้า: ซักประวัติ 45, พบแพทย์ 30, รับยา 15, อยู่โรงพยาบาล 90 นาที · สัดส่วนเกินเป้าใช้เฉพาะตัวอย่างที่เวลาครบ</li><li>ลำดับเวลาที่ย้อนกลับถูกตัดทิ้ง ไม่มีการเลื่อนเวลาไปวันถัดไป · ไม่มีเวลามาถึงหน้าห้องบัตร จึงใช้เวลาเปิด Visit</li><li>รหัสห้องยาใช้ pay_staff และใช้ login เมื่อไม่มีรหัสผู้จ่าย ไม่ได้ยืนยันวิชาชีพของผู้บันทึก · Visit หนึ่งอาจปรากฏในหลายรหัสผู้ปฏิบัติงาน จึงไม่ควรรวมยอดระหว่างรหัสซ้ำ</li></ul>
 </details>
</section>
