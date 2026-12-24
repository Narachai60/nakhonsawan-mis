(function (root, factory) {
 const core = factory();
 if (typeof module === 'object' && module.exports) module.exports = core;
 else root.HospitalFlowCore = core;
})(typeof window !== 'undefined' ? window : globalThis, function () {
 'use strict';

 const DEFAULT_EXIT_DEPS = ['046', '999'];
 const DEFAULT_ADMIT_DEPS = ['045', '052'];
 const DEFAULT_BACKOFFICE_DEPS = ['039'];
 const DEFAULT_HOME_DELIVERY_DEPS = ['034'];
 const ONESTOP_ZONES = new Set(['dental', 'anc', 'tb', 'thai_med', 'rehab', 'pp', 'psych']);
 const MAX_INTERVAL_MINUTES = 480;

 const labels = {
  registration: 'ลงทะเบียน',
  registration_service: 'กำลังลงทะเบียน',
  screen_wait: 'รอซักประวัติ',
  screening: 'กำลังซักประวัติ',
  doctor_wait: 'รอพบแพทย์',
  doctor: 'กำลังพบแพทย์',
  lab_wait: 'รอเจาะเลือด/แล็บ',
  lab: 'กำลังตรวจแล็บ',
  xray_wait: 'รอเอกซเรย์',
  xray: 'กำลังเอกซเรย์',
  finance_wait: 'รอการเงิน/ชำระเงิน',
  finance: 'กำลังดำเนินการการเงิน',
  finance_done: 'ปิดการเงินเสร็จ · กำลังออกจากจุดบริการ',
  pharmacy_wait: 'รอรับยา',
  pharmacy: 'กำลังจัด/จ่ายยา',
  er_wait: 'รอตรวจฉุกเฉิน',
  er: 'อยู่ห้องฉุกเฉิน',
  dental_wait: 'รอทำฟัน',
  dental: 'กำลังรับบริการทันตกรรม',
  thai_med_wait: 'รอแพทย์แผนไทย',
  thai_med: 'กำลังรับบริการแพทย์แผนไทย',
  rehab_wait: 'รอกายภาพบำบัด',
  rehab: 'กำลังทำกายภาพบำบัด',
  anc_wait: 'รอฝากครรภ์ (ANC)',
  anc: 'กำลังรับบริการฝากครรภ์ (ANC)',
  tb_wait: 'รอคลินิกวัณโรค (TB)',
  tb: 'กำลังรับบริการคลินิกวัณโรค (TB)',
  pp_wait: 'รอส่งเสริมสุขภาพ',
  pp: 'กำลังรับบริการส่งเสริมสุขภาพ',
  psych_wait: 'รอคลินิกจิตเวช',
  psych: 'กำลังรับบริการจิตเวช',
  admitted: 'รับไว้เป็นผู้ป่วยใน (IPD)',
  home: 'กลับบ้านแล้ว',
 };

 const known = (value, at) => Number.isFinite(value) && value <= at;
 const minute = (start, end) =>
  Number.isFinite(start) && Number.isFinite(end) && end >= start ? (end - start) / 60 : null;

 function median(values) {
  if (!values.length) return null;
  const a = [...values].sort((x, y) => x - y);
  const i = Math.floor(a.length / 2);
  return a.length % 2 ? a[i] : (a[i - 1] + a[i]) / 2;
 }

 function stats(values) {
  const a = values.filter(Number.isFinite).sort((x, y) => x - y);
  if (!a.length) return { count: 0, mean: null, median: null, p90: null };
  const p = (a.length - 1) * 0.9;
  const lo = Math.floor(p);
  const hi = Math.ceil(p);
  return {
   count: a.length,
   mean: a.reduce((sum, n) => sum + n, 0) / a.length,
   median: median(a),
   p90: a[lo] + (a[hi] - a[lo]) * (p - lo),
  };
 }

 function configLists(config) {
  const exitDeps = Array.isArray(config?.exit_departments) ? config.exit_departments : DEFAULT_EXIT_DEPS;
  const admitDeps = Array.isArray(config?.admit_departments) ? config.admit_departments : DEFAULT_ADMIT_DEPS;
  const backofficeDeps = Array.isArray(config?.backoffice_departments) ? config.backoffice_departments : DEFAULT_BACKOFFICE_DEPS;
  const homeDeliveryDeps = Array.isArray(config?.home_delivery_rx_departments) ? config.home_delivery_rx_departments : DEFAULT_HOME_DELIVERY_DEPS;
  return { exitDeps, admitDeps, backofficeDeps, homeDeliveryDeps };
 }

 function zoneFor(code, config) {
  if (!code || !config?.zones) return null;
  const dep = String(code).trim();
  const { exitDeps, admitDeps, backofficeDeps, homeDeliveryDeps } = configLists(config);
  if (exitDeps.includes(dep) || backofficeDeps.includes(dep) || homeDeliveryDeps.includes(dep)) {
   return null;
  }
  return (
   Object.keys(config.zones).find((k) => {
    const z = config.zones[k];
    return (Array.isArray(z.departments) && z.departments.includes(dep)) || z.code === dep;
   }) || null
  );
 }

 function normalizeLabOrders(v) {
  const raw = Array.isArray(v.lab_orders) ? v.lab_orders : Array.isArray(v.labs) ? v.labs : [];
  return raw.map((l) => ({
   order_at: Number.isFinite(l.order_at) ? l.order_at : Number.isFinite(l.order) ? l.order : null,
   receive_at: Number.isFinite(l.receive_at) ? l.receive_at : Number.isFinite(l.receive) ? l.receive : null,
   report_at: Number.isFinite(l.report_at) ? l.report_at : Number.isFinite(l.report) ? l.report : null,
   pre_ordered: Boolean(l.pre_ordered),
   items: l.items != null ? l.items : l.item_count != null ? l.item_count : null,
  }));
 }

 function normalizeXrayOrders(v) {
  const raw = Array.isArray(v.xray_orders) ? v.xray_orders : [];
  return raw.map((x) => ({
   order_at: Number.isFinite(x.order_at) ? x.order_at : null,
   begin_at: Number.isFinite(x.begin_at) ? x.begin_at : null,
   report_at: Number.isFinite(x.report_at) ? x.report_at : null,
  }));
 }

 function normalizeServiceTime(v, at) {
  const raw = v.service_time || v.times || {};
  const slots = ['service1', 'service2', 'service3', 'service5', 'service6', 'service7', 'service9', 'service10'];
  const out = {};
  for (const key of slots) {
   out[key] = known(raw[key], at) ? raw[key] : null;
  }
  return out;
 }

 function normalizeSpans(v, at, config) {
  const { backofficeDeps, homeDeliveryDeps, exitDeps } = configLists(config);
  const raw = Array.isArray(v.service_spans) ? v.service_spans : [];
  const spans = [];
  for (const s of raw) {
   if (!known(s.begin_at, at)) continue;
   const dep = s.dep ? String(s.dep).trim() : '';
   if (dep && (backofficeDeps.includes(dep) || homeDeliveryDeps.includes(dep) || exitDeps.includes(dep))) {
    continue;
   }
   const resolvedZone =
    s.zone && config?.zones?.[s.zone] && !backofficeDeps.includes(dep) && !homeDeliveryDeps.includes(dep)
     ? s.zone
     : zoneFor(dep, config);
   if (!resolvedZone) continue;
   const effEnd = Number.isFinite(s.effective_end_at)
    ? s.effective_end_at
    : Number.isFinite(s.end_at)
    ? s.end_at
    : null;
   spans.push({
    id: s.id ?? null,
    dep: dep || config.zones[resolvedZone]?.code || '',
    zone: resolvedZone,
    type_code: s.type_code ? String(s.type_code).toUpperCase() : '',
    begin_at: s.begin_at,
    end_at: Number.isFinite(s.end_at) ? s.end_at : null,
    effective_end_at: effEnd,
    service_seconds: Number.isFinite(s.service_seconds) ? s.service_seconds : null,
    in_progress: Boolean(s.in_progress) || effEnd === null,
   });
  }
  spans.sort((a, b) => a.begin_at - b.begin_at || (a.id ?? 0) - (b.id ?? 0));
  return spans;
 }

 function extractErInfo(v, at, spans, config) {
  const comp = v.completion || {};
  const erRaw = Array.isArray(v.er) ? v.er : Array.isArray(v.er_events) ? v.er_events : [];
  const erArray = erRaw.filter((e) => known(e.at, at));
  const mainZone = zoneFor(v.main_dep, config);
  const curZone = zoneFor(v.cur_dep, config);
  const erSpans = spans.filter((s) => s.zone === 'er');
  const isEr =
   v.er === true ||
   erArray.length > 0 ||
   mainZone === 'er' ||
   curZone === 'er' ||
   erSpans.length > 0;

  let enterAt = null;
  if (erArray.length) enterAt = Math.min(...erArray.map((e) => e.at));
  else if (known(v.er_enter_at, at)) enterAt = v.er_enter_at;
  else if (erSpans.length) enterAt = erSpans[0].begin_at;
  else if (isEr && known(v.opened, at)) enterAt = v.opened;

  const finishCandidates = [];
  if (known(comp.er_done_at, at)) finishCandidates.push(comp.er_done_at);
  if (known(v.er_finish_at, at)) finishCandidates.push(v.er_finish_at);
  for (const e of erArray) {
   if (known(e.finish_at, at)) finishCandidates.push(e.finish_at);
  }
  const finishAt = finishCandidates.length ? Math.max(...finishCandidates) : null;
  const observe = Boolean(v.er_observe) || erArray.some((e) => Boolean(e.observe));
  return { isEr, enterAt, finishAt, observe };
 }

 function parseStateArgs(arg3, arg4, arg5) {
  if (
   arg3 &&
   typeof arg3 === 'object' &&
   ('config' in arg3 || 'zones' in arg3 || 'snapshotAt' in arg3 || 'snapshot_at' in arg3)
  ) {
   const config = arg3.config || (arg3.zones ? { zones: arg3.zones } : { zones: {} });
   const snapshotAt = Number.isFinite(arg3.snapshotAt)
    ? arg3.snapshotAt
    : Number.isFinite(arg3.snapshot_at)
    ? arg3.snapshot_at
    : null;
   const replay = Boolean(arg3.replay);
   return { config, snapshotAt, replay };
  }
  const snapshotAt = Number.isFinite(arg3) ? arg3 : null;
  const config = arg4 || { zones: {} };
  const replay = Boolean(arg5);
  return { config, snapshotAt, replay };
 }

 function zoneTimeoutMinutes(zone, erObserve) {
  if (zone === 'er') return erObserve ? 240 : 180;
  if (zone === 'registration') return 15;
  if (zone === 'finance') return 20;
  if (zone === 'pharmacy') return 30;
  if (ONESTOP_ZONES.has(zone)) return 30;
  if (zone === 'xray') return 45;
  if (zone === 'lab') return 60;
  return 90;
 }

 function waitPhaseFor(zone) {
  if (zone === 'registration') return 'registration';
  if (zone === 'screening') return 'screen_wait';
  return zone + '_wait';
 }

 function servicePhaseFor(zone) {
  if (zone === 'registration') return 'registration_service';
  return zone;
 }

 function state(v, at, arg3, arg4, arg5) {
  if (!v || !known(v.opened, at)) return null;
  const { config, snapshotAt, replay } = parseStateArgs(arg3, arg4, arg5);
  const zonesConfig = config?.zones || {};
  const { exitDeps, admitDeps, backofficeDeps, homeDeliveryDeps } = configLists(config);

  const hasComp = Boolean(v.completion && typeof v.completion === 'object');
  const comp = hasComp ? v.completion : {};
  const st = normalizeServiceTime(v, at);
  const spans = normalizeSpans(v, at, config);
  const labs = normalizeLabOrders(v);
  const xrays = normalizeXrayOrders(v);

  const curDep = v.cur_dep ? String(v.cur_dep).trim() : '';
  const isExitCur = exitDeps.includes(curDep);
  const isBackofficeCur = backofficeDeps.includes(curDep);
  const isHomeDeliveryCur = homeDeliveryDeps.includes(curDep);
  const currentTime = !isBackofficeCur && !isHomeDeliveryCur && known(v.cur_time, at) ? v.cur_time : null;
  const curZone =
   !isBackofficeCur && !isHomeDeliveryCur && !isExitCur && currentTime !== null
    ? zoneFor(curDep, config)
    : null;
  const mainZone = zoneFor(v.main_dep, config);

  const regDoneAt = known(comp.reg_done_at, at)
   ? comp.reg_done_at
   : spans.filter((s) => s.zone === 'registration' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const screenDoneAt = known(comp.screen_done_at, at)
   ? comp.screen_done_at
   : known(comp.screen_at, at)
   ? comp.screen_at
   : spans.filter((s) => s.zone === 'screening' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const doctorDoneAt = known(comp.doctor_done_at, at)
   ? comp.doctor_done_at
   : spans.filter((s) => s.zone === 'doctor' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? (!hasComp ? st.service2 : null);
  const rxEntryAt = known(comp.rx_entry_at, at)
   ? comp.rx_entry_at
   : spans.filter((s) => s.zone === 'pharmacy' && (s.type_code === 'OPD-RX-ENTRY' || s.type_code === 'OPD-RX-CHECK'))[0]
      ?.begin_at ?? st.service5;
  const rxCheckAt = known(comp.rx_check_at, at) ? comp.rx_check_at : null;
  const dispensedAt = known(comp.dispensed_at, at)
   ? comp.dispensed_at
   : spans.filter((s) => s.zone === 'pharmacy' && s.type_code === 'OPD-RX-DISPENSE' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? st.service7;
  const rcptAt = known(comp.rcpt_at, at) ? comp.rcpt_at : null;
  const rawFinanceDoneAt = known(comp.finance_done_at, at)
   ? comp.finance_done_at
   : rcptAt ??
     spans.filter((s) => s.zone === 'finance' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ??
     (!hasComp ? st.service6 : null);
  // Ignore post-dispense back-office Finance clearing from extending clinical activity
  const financeDoneAt =
   dispensedAt !== null && rawFinanceDoneAt !== null && rawFinanceDoneAt > dispensedAt
    ? null
    : rawFinanceDoneAt;

  const dentalBegin = known(v.dental_times?.begin_at, at) ? v.dental_times.begin_at : null;
  const dentalEnd = known(v.dental_times?.end_at, at) ? v.dental_times.end_at : null;
  const dentalDoneAt = known(comp.dental_done_at, at)
   ? comp.dental_done_at
   : dentalEnd ??
     spans.filter((s) => s.zone === 'dental' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ??
     (!hasComp ? st.service10 : null);
  const thaiMedDoneAt = known(comp.thai_med_done_at, at)
   ? comp.thai_med_done_at
   : spans.filter((s) => s.zone === 'thai_med' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const rehabDoneAt = known(comp.rehab_done_at, at)
   ? comp.rehab_done_at
   : spans.filter((s) => s.zone === 'rehab' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? (!hasComp ? st.service9 : null);
  const ancDoneAt = known(comp.anc_done_at, at)
   ? comp.anc_done_at
   : spans.filter((s) => s.zone === 'anc' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const ppDoneAt = known(comp.pp_done_at, at)
   ? comp.pp_done_at
   : spans.filter((s) => s.zone === 'pp' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const tbDoneAt = known(comp.tb_done_at, at)
   ? comp.tb_done_at
   : spans.filter((s) => s.zone === 'tb' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const psychDoneAt = known(comp.psych_done_at, at)
   ? comp.psych_done_at
   : spans.filter((s) => s.zone === 'psych' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const xrayDoneAt = known(comp.xray_done_at, at)
   ? comp.xray_done_at
   : xrays.map((x) => x.report_at).filter((t) => known(t, at)).at(-1) ??
     spans.filter((s) => s.zone === 'xray' && !s.in_progress && known(s.effective_end_at, at)).at(-1)
      ?.effective_end_at ?? null;
  const otherClinicDoneAt = known(comp.other_clinic_done_at, at) ? comp.other_clinic_done_at : null;

  const erInfo = extractErInfo(v, at, spans, config);
  const homeDeliveryRx = Boolean(v.home_delivery_rx) || isHomeDeliveryCur;
  const hasExplicitPharmacyEvidence =
   rxEntryAt !== null ||
   rxCheckAt !== null ||
   dispensedAt !== null ||
   st.service5 !== null ||
   st.service7 !== null ||
   curZone === 'pharmacy';
  const hasRx = Boolean(v.has_rx) || hasExplicitPharmacyEvidence;
  const needsPhysicalPharmacy = hasRx && !homeDeliveryRx;
  const needsPendingPhysicalRx = needsPhysicalPharmacy && dispensedAt === null;
  // For ER & One-Stop clinics (where rx_operator may log in-clinic injections/local anesthetics),
  // require explicit 010 Pharmacy evidence before routing patient into the Pharmacy room.
  const needsPharmacyAfterErOrOneStop = !homeDeliveryRx && hasExplicitPharmacyEvidence && dispensedAt === null;

  // Clinical activity timestamps up to `at` (strictly excluding back-office 039 and home-delivery 034)
  const activityTimes = [
   v.opened,
   regDoneAt,
   screenDoneAt,
   doctorDoneAt,
   rxEntryAt,
   rxCheckAt,
   dispensedAt,
   financeDoneAt,
   rcptAt,
   erInfo.enterAt,
   erInfo.finishAt,
   dentalBegin,
   dentalEnd,
   dentalDoneAt,
   thaiMedDoneAt,
   rehabDoneAt,
   ancDoneAt,
   ppDoneAt,
   tbDoneAt,
   psychDoneAt,
   xrayDoneAt,
   otherClinicDoneAt,
   currentTime,
   !hasComp ? st.service1 : null,
   !hasComp ? st.service2 : null,
   !hasComp ? st.service3 : null,
   st.service5,
   !hasComp ? st.service6 : null,
   st.service7,
   !hasComp ? st.service9 : null,
   !hasComp ? st.service10 : null,
  ];
  for (const s of spans) {
   activityTimes.push(s.begin_at);
   if (!s.in_progress && known(s.effective_end_at, at)) activityTimes.push(s.effective_end_at);
  }
  for (const l of labs) {
   if (l.pre_ordered && !known(l.receive_at, at)) continue;
   if (known(l.order_at, at)) activityTimes.push(l.order_at);
   if (known(l.receive_at, at)) activityTimes.push(l.receive_at);
   if (known(l.report_at, at)) activityTimes.push(l.report_at);
  }
  for (const x of xrays) {
   if (known(x.order_at, at)) activityTimes.push(x.order_at);
   if (known(x.begin_at, at)) activityTimes.push(x.begin_at);
   if (known(x.report_at, at)) activityTimes.push(x.report_at);
  }
  const queues = (v.queues || []).filter((q) => {
   const qz = zoneFor(q.department_code, config);
   return qz && known(q.queued_at, at);
  });
  for (const q of queues) {
   activityTimes.push(q.queued_at);
   if (known(q.accepted_at, at)) activityTimes.push(q.accepted_at);
   if (known(q.finished_at, at)) activityTimes.push(q.finished_at);
  }
  const last = Math.max(...activityTimes.filter((n) => Number.isFinite(n) && n <= at));

  const done = (reason, confidence, exitTime, kind = 'home') => ({
   id: v.id,
   source: v,
   zone: kind === 'admitted' ? 'admitted' : 'home',
   phase: kind === 'admitted' ? 'admitted' : 'home',
   status: kind === 'admitted' ? 'admitted' : 'returned_home',
   label: kind === 'admitted' ? labels.admitted : labels.home,
   basis: reason,
   queue_no: v.queue_no ?? null,
   wait: null,
   wait_start: null,
   exit: { reason, confidence, time: exitTime, kind },
   last,
  });

  // Identify currently active service_span (begin_at <= at and still running at `at`)
  const completionTimestamps = [
   screenDoneAt,
   doctorDoneAt,
   rxEntryAt,
   dispensedAt,
   financeDoneAt,
   erInfo.finishAt,
   dentalDoneAt,
   thaiMedDoneAt,
   rehabDoneAt,
   ancDoneAt,
   ppDoneAt,
   tbDoneAt,
   psychDoneAt,
   xrayDoneAt,
   otherClinicDoneAt,
  ].filter(Number.isFinite);

  let activeSpan = null;
  for (let i = spans.length - 1; i >= 0; i--) {
   const sp = spans[i];
   if (sp.begin_at > at) continue;
   if (!sp.in_progress && sp.effective_end_at !== null) {
    // Active ONLY while inside [begin_at, effective_end_at] (and strictly when duration > 0 or exact instant)
    if (at <= sp.effective_end_at && (sp.effective_end_at > sp.begin_at || at === sp.begin_at)) {
     activeSpan = sp;
     break;
    }
    continue;
   }
   // In-progress span (no end time recorded yet): active unless superseded by a later span/completion or past max cap
   const laterSpanExists = spans.some((other) => other.begin_at > sp.begin_at && other.begin_at <= at);
   const laterCompletionExists = completionTimestamps.some((ct) => ct > sp.begin_at && ct <= at);
   const maxSpanSec = (sp.zone === 'registration' ? 15 : sp.zone === 'er' ? 180 : 90) * 60;
   if (!laterSpanExists && !laterCompletionExists && at - sp.begin_at <= maxSpanSec) {
    activeSpan = sp;
    break;
   }
  }

  // 0. LIVE GROUND-TRUTH MODE (HOSxP XE v4 ovst.ovstost + ovst.cur_dep):
  // Verified from Maewong Hospital live DB (11:30 AM, 24 Dec 2026):
  //   00 = รอผลตรวจ (active)
  //   62 = ตรวจรักษาที่แผนก (active, in_service)
  //   63 = ตรวจรักษาที่ห้อง ER (active, in_service)
  //   64 = รอตรวจ (active, waiting — e.g. 41 patients in 009 ห้องตรวจ!)
  //   98 = รอรับยา (active, waiting at pharmacy — even if cur_dep still shows 009!)
  //   95 = รับยาแล้ว (exited)
  //   99 = ตรวจแล้ว (exited)
  // Explicit ovstost_name keywords take precedence if a hospital remaps numeric codes.
  const ovstost = v.ovstost != null && String(v.ovstost).trim() !== '' ? String(v.ovstost).trim() : null;
  const ovstostName = v.ovstost_name ? String(v.ovstost_name).trim() : '';
  const ovstostLower = ovstostName.toLowerCase();
  const isLiveSnapshot = !replay && (snapshotAt === null || at >= snapshotAt);
  if (isLiveSnapshot && ovstost !== null) {
   const ACTIVE_OVSTOST_CODES = new Set(['00', '62', '63', '64', '98']);
   const nameSaysDone =
    /ตรวจแล้ว|รับยาแล้ว|กลับบ้าน|จำหน่าย|ส่งต่อ|เสียชีวิต|ปฏิเสธ|ยกเลิก|หนี|รับไว้|admit|refer/.test(ovstostLower);
   const nameSaysActive =
    /รอตรวจ|รอผล|รอรับยา|กำลังตรวจ|ตรวจรักษาที่|รอพบ|รอชำระ|รอทำ|สังเกตอาการ|observe/.test(ovstostLower);
   const isActiveOvstost = nameSaysDone
    ? false
    : nameSaysActive
     ? true
     : ACTIVE_OVSTOST_CODES.has(ovstost);

   if (!isActiveOvstost) {
    const reason = ovstostName
     ? ovstostName + ' (ovstost ' + ovstost + ')'
     : 'จำหน่ายแล้ว (ovstost ' + ovstost + ')';
    const exitTime =
     [dispensedAt, financeDoneAt, erInfo.finishAt, doctorDoneAt, dentalDoneAt, ancDoneAt, tbDoneAt, thaiMedDoneAt, rehabDoneAt, ppDoneAt, psychDoneAt, otherClinicDoneAt, currentTime, last]
      .filter(Number.isFinite)
      .sort((a, b) => a - b)
      .at(-1) ?? last;
    return done(reason, 'confirmed', exitTime, v.admitted ? 'admitted' : 'home');
   }
   if (v.admitted) {
    return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'confirmed', currentTime ?? last, 'admitted');
   }
   if (isExitCur) {
    return done('ส่งกลับบ้าน', 'confirmed', currentTime ?? last, 'home');
   }

   const isWaitingRx = ovstost === '98' || ovstostLower.includes('รอรับยา');
   const effectiveLiveZone = isWaitingRx && zonesConfig.pharmacy
    ? 'pharmacy'
    : (!isBackofficeCur && !isHomeDeliveryCur && curZone && zonesConfig[curZone] ? curZone : null);

   if (effectiveLiveZone) {
    const curQueue = queues
     .filter((q) => zoneFor(q.department_code, config) === effectiveLiveZone && !['F', 'C', 'D', 'X'].includes(String(q.status || '').toUpperCase()) && !known(q.finished_at, at))
     .at(-1);
    const inServiceByOvstost = ovstost === '62' || ovstost === '63' || ovstostLower.includes('ตรวจรักษาที่') || ovstostLower.includes('กำลังตรวจ');
    const inServiceNow = isWaitingRx
     ? false
     : inServiceByOvstost ||
       (activeSpan && activeSpan.zone === effectiveLiveZone) ||
       Boolean(curQueue && known(curQueue.accepted_at, at)) ||
       (effectiveLiveZone === 'dental' && dentalBegin !== null && dentalEnd === null);
    const liveStatus = inServiceNow ? 'in_service' : 'waiting';
    const livePhase = inServiceNow ? servicePhaseFor(effectiveLiveZone) : waitPhaseFor(effectiveLiveZone);
    const liveWaitStart = effectiveLiveZone === 'er' || liveStatus !== 'waiting' ? null : (currentTime ?? v.opened);
    const liveWaitMin = liveWaitStart !== null ? minute(liveWaitStart, at) : null;
    const liveLabel = ovstostName
     ? ovstostName + ' (ovstost ' + ovstost + ')'
     : (labels[livePhase] || (zonesConfig[effectiveLiveZone]?.name || effectiveLiveZone));
    return {
     id: v.id,
     source: v,
     zone: effectiveLiveZone,
     phase: livePhase,
     status: liveStatus,
     label: liveLabel,
     basis: isWaitingRx ? 'ovst.ovstost=98' : 'ovst.cur_dep',
     queue_no: effectiveLiveZone === 'er' ? null : v.queue_no ?? null,
     wait: liveWaitMin,
     wait_start: liveWaitStart,
     exit: null,
     last,
    };
   }
  }

  // 1. Explicit exit department (046 / 999)
  if (isExitCur && (known(v.cur_time, at) || (v.cur_time == null && (snapshotAt === null || at >= snapshotAt)))) {
   if (v.admitted) return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'confirmed', known(v.cur_time, at) ? v.cur_time : last, 'admitted');
   return done('ส่งกลับบ้าน', 'confirmed', known(v.cur_time, at) ? v.cur_time : last, 'home');
  }

  // 2. Admitted to IPD (show in OPD/ER while actively receiving care; once past last OPD/ER step or cur_dep=045 -> admitted)
  if (v.admitted) {
   const admitAt = known(v.admitted_at, at) ? v.admitted_at : null;
   if (admitAt !== null) {
    return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'confirmed', admitAt, 'admitted');
   }
   if (admitDeps.includes(curDep) && (known(v.cur_time, at) || (v.cur_time == null && (snapshotAt === null || at >= snapshotAt)))) {
    return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'confirmed', known(v.cur_time, at) ? v.cur_time : last, 'admitted');
   }
   if (!activeSpan) {
    if (erInfo.finishAt !== null) {
     return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'confirmed', erInfo.finishAt, 'admitted');
    }
    if (!erInfo.isEr && (doctorDoneAt !== null || financeDoneAt !== null || dispensedAt !== null)) {
     const doneT = [dispensedAt, financeDoneAt, doctorDoneAt].filter(Number.isFinite).sort((a, b) => a - b).at(-1);
     return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'confirmed', doneT, 'admitted');
    }
   }
  }

  // 3. Dispensed medicine -> confirmed returned home (ignore post-dispense Finance / 039 edits!)
  if (dispensedAt !== null) {
   const activePayAfterDispense =
    !isBackofficeCur &&
    curZone === 'finance' &&
    financeDoneAt === null &&
    currentTime !== null &&
    currentTime >= dispensedAt &&
    at - dispensedAt < 180;
   if (!activePayAfterDispense) {
    return done('จ่ายยาเสร็จแล้ว', 'confirmed', dispensedAt, 'home');
   }
  }

  // 4. Home delivery Rx (034): exit cleanly once clinical/finance step finishes
  if (homeDeliveryRx) {
   const clinicalEnd = [financeDoneAt, doctorDoneAt, dentalDoneAt, ancDoneAt, tbDoneAt, thaiMedDoneAt, rehabDoneAt, ppDoneAt, psychDoneAt, erInfo.finishAt]
    .filter(Number.isFinite)
    .sort((a, b) => a - b)
    .at(-1);
   if (clinicalEnd != null && at - clinicalEnd >= 180) {
    return done('ส่งยากลับบ้าน (034)', 'confirmed', clinicalEnd, 'home');
   }
  }

  // 5. Finance completed with NO pending physical Rx -> exit after 180s
  if (financeDoneAt !== null && !needsPendingPhysicalRx) {
   if (at - financeDoneAt >= 180) {
    return done('ชำระเงิน/ปิดการเงินเสร็จ', 'confirmed', financeDoneAt, 'home');
   }
  }

  // 6. Rights locked (unified Live & Replay — no snapshot look-ahead cheat!)
  const rightsLocked =
   Boolean(v.rights_locked) || v.pttype_locked === true || Number.isFinite(v.pttype_locked);
  const lockedAt = Number.isFinite(v.locked_at)
   ? v.locked_at
   : Number.isFinite(v.pttype_locked)
   ? v.pttype_locked
   : null;
  if (rightsLocked) {
   if (lockedAt !== null && lockedAt <= at) {
    const bulk = lockedAt - last > 3600;
    const exitTime = bulk ? last + 600 : lockedAt;
    if (exitTime <= at) {
     return done(bulk ? 'ปิดสิทธิเป็นชุด' : 'ปิดสิทธิครบทุกสิทธิ', bulk ? 'estimated' : 'confirmed', exitTime, 'home');
    }
   } else if (lockedAt === null && at - last >= 600) {
    return done('ปิดสิทธิครบทุกสิทธิ', 'estimated', last + 600, 'home');
   }
  }

  // 7. ER finished -> exit after 180s (unless admitted or explicitly queued at physical 010 Pharmacy)
  if (erInfo.isEr && erInfo.finishAt !== null && !needsPharmacyAfterErOrOneStop) {
   if (at - erInfo.finishAt >= 180) {
    return done('เสร็จสิ้นบริการฉุกเฉิน', 'confirmed', erInfo.finishAt, 'home');
   }
  }

  // 8. One-Stop clinic completed (005 thai_med, 011 dental, 016 rehab, 029 anc, 028 tb, 012 pp, 047 psych)
  const oneStopDoneMap = {
   dental: dentalDoneAt,
   anc: ancDoneAt,
   tb: tbDoneAt,
   thai_med: thaiMedDoneAt,
   rehab: rehabDoneAt,
   pp: ppDoneAt,
   psych: psychDoneAt,
  };
  const oneStopDoneAt = Object.values(oneStopDoneMap).filter(Number.isFinite).sort((a, b) => a - b).at(-1) ?? null;
  if (
   oneStopDoneAt !== null &&
   !activeSpan &&
   !needsPharmacyAfterErOrOneStop &&
   !(curZone === 'finance' && financeDoneAt === null && currentTime !== null && currentTime >= oneStopDoneAt) &&
   doctorDoneAt === null &&
   !erInfo.isEr
  ) {
   if (at - oneStopDoneAt >= 180) {
    return done('เสร็จสิ้นบริการคลินิก', 'confirmed', oneStopDoneAt, 'home');
   }
  }

  // 8b. Unmapped specialty/counseling clinic (e.g. 021 Counseling, 037 Health Checkup) completed with no Rx/Doctor/Finance pending
  if (
   otherClinicDoneAt !== null &&
   !activeSpan &&
   !needsPharmacyAfterErOrOneStop &&
   doctorDoneAt === null &&
   !erInfo.isEr &&
   !(curZone === 'finance' && financeDoneAt === null && currentTime !== null && currentTime >= otherClinicDoneAt)
  ) {
   if (at - otherClinicDoneAt >= 180) {
    return done('เสร็จสิ้นบริการคลินิกเฉพาะทาง', 'confirmed', otherClinicDoneAt, 'home');
   }
  }

  // --- Determine current physical zone, status ('waiting' | 'in_service' | 'exiting'), and wait_start ---
  let zone = null;
  let phase = null;
  let status = 'waiting';
  let waitStart = null;
  let basis = null;
  let customLabel = null;

  // Check active X-ray / Lab / Dental orders
  const activeXrayInService = xrays.find(
   (x) => known(x.begin_at, at) && !known(x.report_at, at) && at - x.begin_at <= 1800
  );
  const activeXrayWait = xrays.find(
   (x) => known(x.order_at, at) && !known(x.begin_at, at) && !known(x.report_at, at) && at - x.order_at <= 2700
  );
  const pendingLabs = labs.filter(
   (l) => !l.pre_ordered && known(l.order_at, at) && !known(l.receive_at, at) && !known(l.report_at, at) && at - l.order_at <= 3600
  );
  const activeDentalTime = dentalBegin !== null && dentalEnd === null && at - dentalBegin <= 5400;

  if (activeSpan && zonesConfig[activeSpan.zone]) {
   // Patient is currently inside an active ovst_service_time service span
   zone = activeSpan.zone;
   phase = servicePhaseFor(zone);
   status = 'in_service';
   waitStart = null;
   basis = 'ovst_service_time';
  } else if (
   erInfo.isEr &&
   !(
    needsPharmacyAfterErOrOneStop &&
    (erInfo.finishAt !== null ||
     rxEntryAt !== null ||
     rxCheckAt !== null ||
     financeDoneAt !== null ||
     curZone === 'pharmacy')
   )
  ) {
   // ER stays in ER until er_done_at / er_finish_at / admitted / dispensed / 180m idle (NEVER falls through to screening!)
   if (activeXrayInService && zonesConfig.xray) {
    zone = 'xray';
    phase = 'xray';
    status = 'in_service';
    waitStart = null;
    basis = 'xray_head';
   } else {
    zone = 'er';
    phase = 'er';
    status = 'in_service';
    waitStart = null;
    basis = 'er_regist';
   }
  } else if (activeXrayInService && zonesConfig.xray) {
   zone = 'xray';
   phase = 'xray';
   status = 'in_service';
   waitStart = null;
   basis = 'xray_head';
  } else if (activeDentalTime && zonesConfig.dental) {
   zone = 'dental';
   phase = 'dental';
   status = 'in_service';
   waitStart = null;
   basis = 'dtmain';
  } else if (
   pendingLabs.length &&
   zonesConfig.lab &&
   doctorDoneAt === null &&
   rxEntryAt === null &&
   financeDoneAt === null &&
   dispensedAt === null
  ) {
   zone = 'lab';
   phase = 'lab_wait';
   status = 'waiting';
   waitStart = Math.min(...pendingLabs.map((l) => l.order_at));
   basis = 'lab_head';
  } else if (
   activeXrayWait &&
   zonesConfig.xray &&
   doctorDoneAt === null &&
   rxEntryAt === null &&
   financeDoneAt === null &&
   dispensedAt === null
  ) {
   zone = 'xray';
   phase = 'xray_wait';
   status = 'waiting';
   waitStart = activeXrayWait.order_at;
   basis = 'xray_head';
  } else if (financeDoneAt !== null && !needsPendingPhysicalRx && zonesConfig.finance) {
   // Within 180s grace after Finance completion
   zone = 'finance';
   phase = 'finance_done';
   status = 'exiting';
   waitStart = null;
   basis = 'finance_done';
   customLabel = labels.finance_done;
  } else if (
   (needsPendingPhysicalRx && (doctorDoneAt !== null || rxEntryAt !== null || rxCheckAt !== null || financeDoneAt !== null || curZone === 'pharmacy')) ||
   (needsPharmacyAfterErOrOneStop && (erInfo.finishAt !== null || oneStopDoneAt !== null))
  ) {
   // Waiting for Pharmacy dispense (unless explicitly waiting at Finance before Rx)
   const waitingFinanceFirst =
    curZone === 'finance' &&
    financeDoneAt === null &&
    rxEntryAt === null &&
    rxCheckAt === null &&
    currentTime !== null &&
    (doctorDoneAt === null || currentTime >= doctorDoneAt);
   if (waitingFinanceFirst && zonesConfig.finance) {
    zone = 'finance';
    phase = 'finance_wait';
    status = 'waiting';
    waitStart = currentTime ?? doctorDoneAt ?? v.opened;
    basis = 'cur_dep';
   } else if (zonesConfig.pharmacy) {
    zone = 'pharmacy';
    phase = 'pharmacy_wait';
    status = 'waiting';
    waitStart = rxEntryAt ?? rxCheckAt ?? financeDoneAt ?? doctorDoneAt ?? erInfo.finishAt ?? oneStopDoneAt ?? currentTime ?? v.opened;
    basis = rxEntryAt !== null ? 'ovst_service_time' : 'completion';
   }
  } else if (doctorDoneAt !== null) {
   // Doctor finished, no pending Rx: only hold in Finance if explicitly sent to 007 Finance,
   // otherwise allow 5-minute exit window (UC/free visits with no Rx often leave without stopping at cashier).
   if (curZone === 'finance' && zonesConfig.finance) {
    zone = 'finance';
    phase = 'finance_wait';
    status = 'waiting';
    waitStart = currentTime !== null && currentTime >= doctorDoneAt ? currentTime : doctorDoneAt;
    basis = 'cur_dep';
   } else if (at - doctorDoneAt >= 300) {
    return done('เสร็จสิ้นหลังพบแพทย์ (ไม่มียา)', 'estimated', doctorDoneAt, 'home');
   } else {
    zone = zonesConfig.finance ? 'finance' : 'doctor';
    phase = 'finance_done';
    status = 'exiting';
    waitStart = null;
    basis = 'completion';
   }
  } else if (oneStopDoneAt !== null && !needsPharmacyAfterErOrOneStop) {
   // Within 180s grace after One-Stop clinic completion
   const doneZone = Object.entries(oneStopDoneMap).find(([, t]) => t === oneStopDoneAt)?.[0] || mainZone || 'screening';
   zone = zonesConfig[doneZone] ? doneZone : 'screening';
   phase = servicePhaseFor(zone);
   status = 'exiting';
   waitStart = null;
   basis = 'completion';
  } else if (otherClinicDoneAt !== null && !needsPharmacyAfterErOrOneStop) {
   // Unmapped specialty/counseling clinic (e.g. 021/037/050) finished -> never inflate screening/doctor
   return done('เสร็จสิ้นบริการคลินิกเฉพาะทาง', 'confirmed', otherClinicDoneAt, 'home');
  } else if (screenDoneAt !== null) {
   // Screening completed -> transition directly to Doctor wait (or One-Stop clinic wait / X-ray wait)
   if (ONESTOP_ZONES.has(curZone) && zonesConfig[curZone]) {
    zone = curZone;
   } else if (ONESTOP_ZONES.has(mainZone) && zonesConfig[mainZone]) {
    zone = mainZone;
   } else if (curZone === 'xray' && xrayDoneAt === null && zonesConfig.xray) {
    zone = 'xray';
   } else {
    zone = zonesConfig.doctor ? 'doctor' : 'screening';
   }
   phase = waitPhaseFor(zone);
   status = 'waiting';
   waitStart = screenDoneAt;
   basis = 'completion';
  } else if (ONESTOP_ZONES.has(curZone) && zonesConfig[curZone]) {
   zone = curZone;
   phase = waitPhaseFor(zone);
   status = 'waiting';
   waitStart = regDoneAt ?? currentTime ?? v.opened;
   basis = 'cur_dep';
  } else if (ONESTOP_ZONES.has(mainZone) && zonesConfig[mainZone]) {
   zone = mainZone;
   phase = waitPhaseFor(zone);
   status = 'waiting';
   waitStart = regDoneAt ?? v.opened;
   basis = 'main_dep';
  } else if (curZone && curZone !== 'registration' && zonesConfig[curZone]) {
   zone = curZone;
   phase = waitPhaseFor(zone);
   status = 'waiting';
   waitStart = currentTime ?? regDoneAt ?? v.opened;
   basis = 'cur_dep';
  } else if (regDoneAt !== null) {
   zone = zonesConfig.screening ? 'screening' : 'registration';
   phase = waitPhaseFor(zone);
   status = 'waiting';
   waitStart = regDoneAt;
   basis = 'completion';
  } else if (at - v.opened <= 300 && zonesConfig.registration) {
   zone = 'registration';
   phase = 'registration';
   status = 'waiting';
   waitStart = v.opened;
   basis = 'ovst';
  } else {
   zone = zonesConfig.screening ? 'screening' : Object.keys(zonesConfig)[0] || 'screening';
   phase = waitPhaseFor(zone);
   status = 'waiting';
   waitStart = v.opened;
   basis = 'ovst';
  }

  // Causal opd_dep_queue check (only if strictly newer than ALL milestones, not already finished/cancelled, & not in activeSpan)
  if (!activeSpan && queues.length) {
   const latestQ = queues.at(-1);
   const qStatus = String(latestQ.status || '').toUpperCase();
   const qIsClosed = ['F', 'C', 'D', 'X'].includes(qStatus) || known(latestQ.finished_at, at);
   const qZone = zoneFor(latestQ.department_code, config);
   const qAt = Math.max(latestQ.queued_at, known(latestQ.accepted_at, at) ? latestQ.accepted_at : 0);
   const milestoneAt = Math.max(
    v.opened,
    regDoneAt ?? 0,
    screenDoneAt ?? 0,
    doctorDoneAt ?? 0,
    rxEntryAt ?? 0,
    rxCheckAt ?? 0,
    dispensedAt ?? 0,
    financeDoneAt ?? 0,
    rcptAt ?? 0,
    erInfo.finishAt ?? 0,
    xrayDoneAt ?? 0,
    oneStopDoneAt ?? 0,
    otherClinicDoneAt ?? 0
   );
   if (!qIsClosed && qZone && zonesConfig[qZone] && qAt > milestoneAt) {
    zone = qZone;
    basis = 'opd_dep_queue';
    if (known(latestQ.accepted_at, at)) {
     phase = servicePhaseFor(qZone);
     status = 'in_service';
     waitStart = null;
    } else {
     phase = waitPhaseFor(qZone);
     status = 'waiting';
     waitStart = latestQ.queued_at;
    }
   }
  }

  // Idle timeout check
  const timeoutMin = zoneTimeoutMinutes(zone, erInfo.observe);
  if (at - last > timeoutMin * 60) {
   if (v.admitted) {
    return done('รับไว้เป็นผู้ป่วยใน (IPD)', 'estimated', last + timeoutMin * 60, 'admitted');
   }
   return done('ไม่มีความเคลื่อนไหวเกินกำหนด', 'estimated', last + timeoutMin * 60, 'home');
  }

  const isER = zone === 'er';
  const waitMin = isER || status !== 'waiting' ? null : minute(waitStart, at);
  return {
   id: v.id,
   source: v,
   zone,
   phase,
   status,
   label: customLabel || labels[phase] || (zonesConfig[zone]?.name || zone),
   basis,
   queue_no: isER ? null : v.queue_no ?? null,
   wait: waitMin,
   wait_start: isER || status !== 'waiting' ? null : waitStart,
   exit: null,
   last,
  };
 }

 function hasCompletedZone(v, zoneId, at, config) {
  const hasComp = Boolean(v.completion && typeof v.completion === 'object');
  const comp = hasComp ? v.completion : {};
  const st = normalizeServiceTime(v, at);
  const spans = normalizeSpans(v, at, config);
  const hasDoneSpan = spans.some((s) => s.zone === zoneId && !s.in_progress && known(s.effective_end_at, at));
  if (hasDoneSpan) return true;

  switch (zoneId) {
   case 'registration':
    return known(comp.reg_done_at, at) || (known(v.opened, at) && at - v.opened > 300);
   case 'screening':
    return known(comp.screen_done_at, at) || known(comp.screen_at, at) || (!hasComp && st.service1 !== null);
   case 'doctor':
    return known(comp.doctor_done_at, at) || (!hasComp && st.service2 !== null);
   case 'lab':
    return normalizeLabOrders(v).some((l) => known(l.receive_at, at) || known(l.report_at, at));
   case 'xray':
    return known(comp.xray_done_at, at) || normalizeXrayOrders(v).some((x) => known(x.report_at, at));
   case 'finance':
    return known(comp.finance_done_at, at) || known(comp.rcpt_at, at) || (!hasComp && st.service6 !== null);
   case 'pharmacy':
    return known(comp.dispensed_at, at) || st.service7 !== null;
   case 'er':
    return known(comp.er_done_at, at) || known(v.er_finish_at, at);
   case 'dental':
    return known(comp.dental_done_at, at) || known(v.dental_times?.end_at, at) || (!hasComp && st.service10 !== null);
   case 'thai_med':
    return known(comp.thai_med_done_at, at);
   case 'rehab':
    return known(comp.rehab_done_at, at) || (!hasComp && st.service9 !== null);
   case 'anc':
    return known(comp.anc_done_at, at);
   case 'pp':
    return known(comp.pp_done_at, at);
   case 'tb':
    return known(comp.tb_done_at, at);
   case 'psych':
    return known(comp.psych_done_at, at);
   default:
    return false;
  }
 }

 const density = (ratio) =>
  ratio < 0.45
   ? { level: 'low', label: 'คล่องตัว' }
   : ratio < 0.8
   ? { level: 'medium', label: 'ปานกลาง' }
   : { level: 'critical', label: 'แน่น' };

 function zoneDensity(ratio, medianWaitMin, waitingCount, targetMin, zoneId) {
  const capScore = ratio >= 0.8 ? 2 : ratio >= 0.45 ? 1 : 0;
  let waitScore = 0;
  if (zoneId !== 'er' && Number.isFinite(medianWaitMin) && waitingCount >= 2) {
   const target = Number.isFinite(targetMin) ? targetMin : 30;
   if (medianWaitMin > target) waitScore = 2;
   else if (medianWaitMin >= target * 0.7) waitScore = 1;
  }
  const score = Math.max(capScore, waitScore);
  if (score >= 2) return { level: 'critical', label: 'แน่น', accent: '#dc5b56', score };
  if (score === 1) return { level: 'medium', label: 'ปานกลาง', accent: '#c58a06', score };
  return { level: 'low', label: 'คล่องตัว', accent: '#279b89', score };
 }

 function computeFlows(states, at, config) {
  const counts = new Map();
  const zonesConfig = config?.zones || {};
  const addEdge = (from, to) => {
   if (!from || !to || from === to) return;
   if (!zonesConfig[from] || !zonesConfig[to]) return;
   const key = from + '->' + to;
   const prev = counts.get(key);
   if (prev) prev.count += 1;
   else counts.set(key, { from, to, fromCode: zonesConfig[from].code, toCode: zonesConfig[to].code, count: 1 });
  };

  for (const s of states) {
   const v = s.source;
   const spans = normalizeSpans(v, at, config);
   const seq = [];
   const pushZone = (z) => {
    if (z && zonesConfig[z] && seq.at(-1) !== z) seq.push(z);
   };
   if (zonesConfig.registration && known(v.opened, at)) pushZone('registration');
   for (const sp of spans) pushZone(sp.zone);
   if (!s.exit && s.zone && zonesConfig[s.zone]) pushZone(s.zone);
   for (let i = 0; i < seq.length - 1; i++) {
    addEdge(seq[i], seq[i + 1]);
   }
  }
  return [...counts.values()].sort((a, b) => b.count - a.count);
 }

 function snapshot(data, at = data.snapshot_at, filter = {}, replay = false) {
  const snapAt = Number.isFinite(data.snapshot_at) ? data.snapshot_at : at;
  at = Math.min(at, snapAt);
  const config = data.config || { zones: data.zones || {}, targets: {} };
  const zonesMap = config.zones || data.zones || {};
  const includes = (v) =>
   (!filter.department || v.main_dep === filter.department) &&
   (!filter.staff || (v.staff && Array.isArray(v.staff[filter.role]) && v.staff[filter.role].includes(filter.staff)));

  const filteredVisits = (data.visits || []).filter(includes);
  const states = filteredVisits.map((v) => state(v, at, { config, snapshotAt: snapAt, replay })).filter(Boolean);
  // Only patients physically present in a service point (waiting or in_service) count in room occupancy.
  // Visits in `status === 'exiting'` have already finished service and are leaving the building (not rendered in-room).
  const active = states.filter((s) => !s.exit && s.status !== 'exiting');
  const exitingStates = states.filter((s) => !s.exit && s.status === 'exiting');
  const admittedStates = states.filter((s) => s.exit?.kind === 'admitted');
  const returnedStates = states.filter((s) => s.exit && s.exit.kind !== 'admitted');

  const zones = Object.entries(zonesMap).map(([id, c], order) => {
   const people = active.filter((s) => s.zone === id);
   const waitingPeople = people.filter((s) => s.status === 'waiting');
   const inServicePeople = people.filter((s) => s.status === 'in_service');
   const waits = waitingPeople.map((s) => s.wait).filter(Number.isFinite);
   const waitStats = stats(waits);
   const completedToday = filteredVisits.reduce((n, v) => (known(v.opened, at) && hasCompletedZone(v, id, at, config) ? n + 1 : n), 0);
   const cap = Math.max(1, Number(c.capacity) || 1);
   const ratio = people.length / cap;
   const targetMin = config.targets?.[id] ?? null;
   const zd = zoneDensity(ratio, waitStats.median, waitingPeople.length, targetMin, id);

   let labPending = null;
   let labPendingItems = null;
   if (id === 'lab') {
    const pendingOrders = active.flatMap((s) =>
     normalizeLabOrders(s.source).filter(
      (l) => (!l.pre_ordered || known(l.receive_at, at)) && known(l.order_at, at) && !known(l.report_at, at)
     )
    );
    labPending = pendingOrders.length;
    labPendingItems =
     pendingOrders.length && pendingOrders.every((l) => l.items !== null)
      ? pendingOrders.reduce((n, l) => n + l.items, 0)
      : null;
   }

   return {
    id,
    order: c.order ?? order,
    ...c,
    count: people.length,
    active: people.length,
    waiting: waitingPeople.length,
    in_service: inServicePeople.length,
    completed_today: completedToday,
    median_wait: waitStats.median,
    median_wait_min: waitStats.median,
    p90_wait_min: waitStats.p90,
    wait_sample_count: waitStats.count,
    ratio,
    density_level: zd.level,
    level: zd.level,
    label: zd.label,
    accent_color: zd.accent,
    severity_score: zd.score,
    lab_pending: labPending,
    lab_pending_items: labPendingItems,
    visits: people,
   };
  });

  const nonER = zones.filter((z) => z.id !== 'er');
  const capacity = nonER.reduce((n, z) => n + (Number(z.capacity) || 0), 0);
  const count = nonER.reduce((n, z) => n + z.count, 0);
  const overallRatio = capacity ? count / capacity : 0;

  // Identify real bottleneck zone (never diluted by empty rooms!)
  const occupiedNonER = nonER.filter((z) => z.count > 0);
  const bottleneckZone = occupiedNonER.length
   ? [...occupiedNonER].sort(
      (a, b) =>
       b.severity_score - a.severity_score ||
       b.ratio - a.ratio ||
       (b.median_wait_min ?? -1) - (a.median_wait_min ?? -1) ||
       b.count - a.count
     )[0]
   : null;

  const activeWaits = active.map((s) => s.wait).filter(Number.isFinite);
  const activeWaitStats = stats(activeWaits);
  const flows = computeFlows(states, at, config);

  const pcuCount = (data.pcu || []).filter(
   (v) => v.opened <= at && (!filter.department || v.main_dep === filter.department)
  ).length;
  const hasSatArray = Array.isArray(data.satellite) && data.satellite.length > 0;
  const satArrayCount = (data.satellite || []).filter(
   (v) => v.opened <= at && (!filter.department || v.main_dep === filter.department)
  ).length;
  const satRphstCount = Number(data.cohorts?.satellite_rphst ?? data.excluded_counts?.satellite_rphst ?? 0);
  const satelliteCount = hasSatArray ? satArrayCount : filter.department ? 0 : satRphstCount;

  return {
   at,
   states,
   zones,
   flows,
   active: active.length,
   waiting_count: active.filter((s) => s.status === 'waiting').length,
   in_service_count: active.filter((s) => s.status === 'in_service').length,
   exiting_count: exitingStates.length,
   returned: returnedStates.length + exitingStates.length,
   admitted: admittedStates.length,
   estimated: states.filter((s) => s.exit?.confidence === 'estimated').length,
   median_wait: activeWaitStats.median,
   p90_wait: activeWaitStats.p90,
   ratio: overallRatio,
   density: bottleneckZone
    ? { level: bottleneckZone.level, label: bottleneckZone.label }
    : density(overallRatio),
   bottleneck: bottleneckZone
    ? {
       id: bottleneckZone.id,
       code: bottleneckZone.code,
       name: bottleneckZone.name,
       count: bottleneckZone.count,
       capacity: bottleneckZone.capacity,
       ratio: bottleneckZone.ratio,
       level: bottleneckZone.level,
       label: bottleneckZone.label,
       median_wait_min: bottleneckZone.median_wait_min,
      }
    : null,
   pcu: pcuCount,
   satellite: satelliteCount,
   cohorts: {
    satellite_rphst: satRphstCount,
    admitted_today: Number(data.cohorts?.admitted_today ?? admittedStates.length),
    home_delivery_rx: Number(data.cohorts?.home_delivery_rx ?? filteredVisits.filter((v) => v.home_delivery_rx).length),
   },
  };
 }

 function intervals(v, config = null) {
  const result = [];
  const missing = [];
  const hasComp = Boolean(v.completion && typeof v.completion === 'object');
  const comp = hasComp ? v.completion : {};
  const st = v.service_time || v.times || {};
  const spans = Array.isArray(v.service_spans)
   ? [...v.service_spans].filter((s) => Number.isFinite(s.begin_at)).sort((a, b) => a.begin_at - b.begin_at)
   : [];

  const firstSpan = (zone) => spans.find((s) => s.zone === zone || (config && zoneFor(s.dep, config) === zone));
  const lastDoneSpan = (zone) =>
   spans
    .filter((s) => (s.zone === zone || (config && zoneFor(s.dep, config) === zone)) && !s.in_progress && Number.isFinite(s.effective_end_at))
    .at(-1);

  const add = (type, start, end) => {
   if (Number.isFinite(start) && Number.isFinite(end) && end >= start) {
    const mins = (end - start) / 60;
    if (mins <= MAX_INTERVAL_MINUTES) result.push({ type, start, end, minutes: mins });
   } else if (Number.isFinite(start) && !Number.isFinite(end)) {
    missing.push(type);
   }
  };

  // 1. Wait for screening (opened / reg_done -> screening begin)
  const regEnd = comp.reg_done_at ?? lastDoneSpan('registration')?.effective_end_at ?? v.opened;
  const screenSpan = firstSpan('screening');
  const screenStart = screenSpan?.begin_at ?? (!hasComp ? st.service1 : null) ?? comp.screen_done_at ?? comp.screen_at ?? null;
  const screenEnd = comp.screen_done_at ?? lastDoneSpan('screening')?.effective_end_at ?? comp.screen_at ?? (!hasComp ? st.service1 : null) ?? null;
  if (Number.isFinite(v.opened)) add('screening', regEnd, screenStart);
  if (screenSpan && !screenSpan.in_progress && Number.isFinite(screenSpan.effective_end_at)) {
   add('screening_service', screenSpan.begin_at, screenSpan.effective_end_at);
  }

  // 2. Wait for doctor (screen_done -> doctor begin)
  const docSpan = firstSpan('doctor');
  const docStart = docSpan?.begin_at ?? (!hasComp ? st.service2 : null) ?? comp.doctor_done_at ?? null;
  const docEnd = comp.doctor_done_at ?? lastDoneSpan('doctor')?.effective_end_at ?? (!hasComp ? st.service2 : null) ?? null;
  if (Number.isFinite(screenEnd)) add('doctor', screenEnd, docStart);
  if (docSpan && !docSpan.in_progress && Number.isFinite(docSpan.effective_end_at)) {
   add('doctor_service', docSpan.begin_at, docSpan.effective_end_at);
  }

  // 3. Finance wait (doctor_done -> finance begin / rcpt / service6)
  const finSpan = firstSpan('finance');
  const finStart = finSpan?.begin_at ?? comp.finance_done_at ?? comp.rcpt_at ?? (!hasComp ? st.service6 : null) ?? null;
  const finEnd = comp.finance_done_at ?? comp.rcpt_at ?? lastDoneSpan('finance')?.effective_end_at ?? (!hasComp ? st.service6 : null) ?? null;
  if (Number.isFinite(docEnd) && Number.isFinite(finStart) && finStart >= docEnd) {
   add('finance', docEnd, finStart);
  }

  // 4. Handoff (doctor_done -> rx_entry / service5 / pharmacy span)
  const rxSpan = firstSpan('pharmacy');
  const rxEntry = comp.rx_entry_at ?? rxSpan?.begin_at ?? st.service5 ?? null;
  const dispensed = comp.dispensed_at ?? st.service7 ?? null;
  if (Number.isFinite(docEnd) && (v.has_rx || Number.isFinite(rxEntry) || Number.isFinite(dispensed))) {
   add('handoff', docEnd, rxEntry ?? finEnd);
  }

  // 5. Pharmacy wait (rx_entry / finance_done -> dispensed / service7)
  const pharmWaitStart = rxEntry ?? (v.has_rx ? (finEnd ?? docEnd) : null);
  if (Number.isFinite(pharmWaitStart) && !v.home_delivery_rx) {
   add('pharmacy', pharmWaitStart, dispensed);
  }

  // 6. Lab specimen wait (non-pre-ordered order -> receive)
  for (const l of normalizeLabOrders(v)) {
   if (l.pre_ordered && !Number.isFinite(l.receive_at)) continue;
   if (!l.pre_ordered) add('lab', l.order_at, l.receive_at);
  }

  // 7. X-Ray wait (order -> begin / report)
  for (const x of normalizeXrayOrders(v)) {
   add('xray', x.order_at, x.begin_at ?? x.report_at);
  }

  return { result, missing };
 }

 function report(data, filter = {}) {
  const snapshotData = snapshot(data, data.snapshot_at, filter, false);
  const config = data.config || { zones: data.zones || {}, targets: {} };
  const rows = [];

  for (const s of snapshotData.states) {
   const v = s.source;
   const mainZone = zoneFor(v.main_dep, config);
   const curZone = zoneFor(v.cur_dep, config);
   const isEr = v.er === true || (Array.isArray(v.er) && v.er.length > 0) || mainZone === 'er';
   const isDental = mainZone === 'dental' || curZone === 'dental';
   if (isEr || isDental) continue;

   const { result, missing } = intervals(v, config);
   const summary = {};
   for (const type of ['screening', 'doctor', 'finance', 'pharmacy', 'handoff', 'lab', 'xray']) {
    const list = result.filter((r) => r.type === type);
    summary[type] = list.length ? list.reduce((n, r) => n + r.minutes, 0) : null;
   }
   const waitTypes = new Set(['screening', 'doctor', 'finance', 'pharmacy', 'handoff', 'lab', 'xray']);
   const waitResults = result.filter((r) => waitTypes.has(r.type));
   const total = waitResults.length ? waitResults.reduce((n, r) => n + r.minutes, 0) : null;
   const hospital =
    s.exit && s.exit.confidence !== 'estimated' && s.exit.kind !== 'admitted'
     ? minute(v.opened, s.exit.time)
     : null;

   rows.push({
    id: v.id,
    main_dep: v.main_dep,
    main_name: v.main_name || data.departments?.[v.main_dep] || v.main_dep,
    staff: v.staff || {},
    ...summary,
    total,
    hospital: hospital !== null && hospital <= MAX_INTERVAL_MINUTES ? hospital : null,
    incomplete: missing.length > 0,
    missing,
    estimated_exit: s.exit?.confidence === 'estimated',
   });
  }

  const summarize = (list) => {
   const out = {
    visits: list.length,
    incomplete: list.filter((r) => r.incomplete).length,
    estimated_exit: list.filter((r) => r.estimated_exit).length,
   };
   const targets = config.targets || {};
   for (const type of ['screening', 'doctor', 'finance', 'pharmacy', 'handoff', 'lab', 'xray', 'total', 'hospital']) {
    const values = list.map((r) => r[type]).filter(Number.isFinite);
    const target = targets[type];
    out[type] = {
     ...stats(values),
     target: target ?? null,
     over_percent: target != null && values.length ? (100 * values.filter((n) => n > target).length) / values.length : null,
    };
   }
   return out;
  };

  const departments = [...new Set(rows.map((r) => r.main_dep))].map((code) => ({
   code,
   name: rows.find((r) => r.main_dep === code).main_name,
   ...summarize(rows.filter((r) => r.main_dep === code)),
  }));

  const staff = {};
  for (const role of ['doctor', 'nurse', 'pharmacist']) {
   const codes = [...new Set(rows.flatMap((r) => (Array.isArray(r.staff?.[role]) ? r.staff[role] : [])))].sort();
   staff[role] = codes.map((code) => ({
    code,
    ...summarize(rows.filter((r) => Array.isArray(r.staff?.[role]) && r.staff[role].includes(code))),
   }));
  }

  return { summary: summarize(rows), departments, staff };
 }

 function journey(v, at, config, current) {
  const zonesConfig = config?.zones || {};
  const zoneName = (z) => zonesConfig[z]?.name || labels[z] || z;
  const zoneCode = (z) => zonesConfig[z]?.code || '';
  const history = [];

  if (known(v.opened, at)) {
   history.push({
    at: v.opened,
    zone: 'registration',
    department_code: zoneCode('registration') || '006',
    department_name: zoneName('registration'),
    kind: 'opened',
    label: 'เปิดบัตร',
    source: 'ovst',
    complete: true,
   });
  }

  // Real ovst_service_time spans (never double-prefixed!)
  const spans = normalizeSpans(v, at, config);
  for (const sp of spans) {
   const dName = zoneName(sp.zone);
   const tag = sp.type_code ? ' (' + sp.type_code + ')' : '';
   history.push({
    at: sp.begin_at,
    zone: sp.zone,
    department_code: sp.dep,
    department_name: dName,
    kind: 'span_begin',
    label: 'เริ่มบริการ' + tag,
    source: 'ovst_service_time',
    complete: false,
   });
   if (!sp.in_progress && known(sp.effective_end_at, at)) {
    history.push({
     at: sp.effective_end_at,
     zone: sp.zone,
     department_code: sp.dep,
     department_name: dName,
     kind: 'span_end',
     label: 'จบบริการ' + tag,
     source: 'ovst_service_time',
     complete: true,
    });
   }
  }

  // Real Maewong service_time slots (only real active slots, gated by dep-aware completion when present!)
  const hasComp = Boolean(v.completion && typeof v.completion === 'object');
  const comp = hasComp ? v.completion : {};
  const st = normalizeServiceTime(v, at);
  const slotMeta = [
   ['service1', 'screening', 'บันทึกซักประวัติ', true, 'screen_done_at'],
   ['service2', 'doctor', 'บันทึกพบแพทย์', true, 'doctor_done_at'],
   ['service5', 'pharmacy', 'คีย์ใบสั่งยา', false, null],
   ['service6', 'finance', 'บันทึกการเงิน', true, 'finance_done_at'],
   ['service7', 'pharmacy', 'จ่ายยาเสร็จ', true, null],
   ['service9', 'rehab', 'บันทึกกายภาพบำบัด', true, 'rehab_done_at'],
   ['service10', 'dental', 'บันทึกทันตกรรม', true, 'dental_done_at'],
  ];
  for (const [field, zone, label, complete, compKey] of slotMeta) {
   if (st[field] !== null && zonesConfig[zone]) {
    if (hasComp && compKey && comp[compKey] !== st[field]) continue;
    history.push({
     at: st[field],
     zone,
     department_code: zoneCode(zone),
     department_name: zoneName(zone),
     kind: 'service',
     label,
     source: 'service_time.' + field,
     complete,
    });
   }
  }

  // Receipt / Finance completion
  if (known(comp.rcpt_at, at) && zonesConfig.finance) {
   history.push({
    at: comp.rcpt_at,
    zone: 'finance',
    department_code: zoneCode('finance'),
    department_name: zoneName('finance'),
    kind: 'receipt',
    label: 'ออกใบเสร็จการเงิน',
    source: 'rcpt_print',
    complete: true,
   });
  }

  // Lab orders
  for (const lab of normalizeLabOrders(v)) {
   if (lab.pre_ordered && !known(lab.receive_at, at) && !known(lab.report_at, at)) continue;
   for (const [field, label, complete] of [
    ['order_at', 'สั่งแล็บ', false],
    ['receive_at', 'รับสิ่งส่งตรวจ', true],
    ['report_at', 'รายงานผลแล็บ', true],
   ]) {
    if (known(lab[field], at)) {
     history.push({
      at: lab[field],
      zone: 'lab',
      department_code: zoneCode('lab') || '001',
      department_name: zoneName('lab'),
      kind: 'lab',
      label,
      source: 'lab_head',
      complete,
     });
    }
   }
  }

  // X-Ray orders
  for (const x of normalizeXrayOrders(v)) {
   for (const [field, label, complete] of [
    ['order_at', 'สั่งเอกซเรย์', false],
    ['begin_at', 'เริ่มถ่ายเอกซเรย์', false],
    ['report_at', 'รายงานผลเอกซเรย์', true],
   ]) {
    if (known(x[field], at)) {
     history.push({
      at: x[field],
      zone: 'xray',
      department_code: zoneCode('xray') || '017',
      department_name: zoneName('xray'),
      kind: 'xray',
      label,
      source: 'xray_head',
      complete,
     });
    }
   }
  }

  // Dental times (dtmain)
  if (v.dental_times) {
   if (known(v.dental_times.begin_at, at)) {
    history.push({
     at: v.dental_times.begin_at,
     zone: 'dental',
     department_code: zoneCode('dental') || '011',
     department_name: zoneName('dental'),
     kind: 'dental',
     label: 'เริ่มทำฟัน',
     source: 'dtmain',
     complete: false,
    });
   }
   if (known(v.dental_times.end_at, at)) {
    history.push({
     at: v.dental_times.end_at,
     zone: 'dental',
     department_code: zoneCode('dental') || '011',
     department_name: zoneName('dental'),
     kind: 'dental',
     label: 'ทำฟันเสร็จ',
     source: 'dtmain',
     complete: true,
    });
   }
  }

  // ER events
  const erInfo = extractErInfo(v, at, spans, config);
  if (erInfo.isEr && known(erInfo.enterAt, at)) {
   history.push({
    at: erInfo.enterAt,
    zone: 'er',
    department_code: zoneCode('er') || '030',
    department_name: zoneName('er'),
    kind: 'er',
    label: 'เข้าห้องฉุกเฉิน',
    source: 'er_regist',
    complete: false,
   });
  }
  if (erInfo.isEr && known(erInfo.finishAt, at)) {
   history.push({
    at: erInfo.finishAt,
    zone: 'er',
    department_code: zoneCode('er') || '030',
    department_name: zoneName('er'),
    kind: 'er',
    label: 'เสร็จสิ้นบริการฉุกเฉิน',
    source: 'er_regist',
    complete: true,
   });
  }

  // Queues
  for (const q of v.queues || []) {
   const qz = zoneFor(q.department_code, config);
   if (!qz) continue;
   for (const [key, kind, label, complete] of [
    ['queued_at', 'queued', 'เข้าคิว', false],
    ['accepted_at', 'accepted', 'เริ่มบริการตามคิว', false],
    ['finished_at', 'finished', 'จบบริการตามคิว', true],
   ]) {
    if (known(q[key], at)) {
     history.push({
      at: q[key],
      zone: qz,
      department_code: q.department_code,
      department_name: q.department_name || zoneName(qz),
      kind,
      label,
      source: 'opd_dep_queue',
      complete,
     });
    }
   }
  }

  // Exit / Admit
  if (current?.exit && known(current.exit.time, at)) {
   const isAdmit = current.exit.kind === 'admitted';
   history.push({
    at: current.exit.time,
    zone: isAdmit ? 'admitted' : 'home',
    department_code: isAdmit ? '045' : '046',
    department_name: isAdmit ? 'ผู้ป่วยใน (IPD)' : 'กลับบ้าน',
    kind: isAdmit ? 'admitted' : 'home',
    label: isAdmit
     ? 'รับไว้เป็นผู้ป่วยใน (IPD)'
     : current.exit.confidence === 'estimated'
     ? 'เวลาออกโดยประมาณ'
     : current.exit.reason || 'กลับบ้าน',
    source: current.exit.reason || 'exit',
    complete: current.exit.confidence !== 'estimated',
   });
  }

  history.sort((a, b) => a.at - b.at);
  const unique = history.filter(
   (e, i, list) =>
    !list
     .slice(0, i)
     .some((p) => p.at === e.at && p.zone === e.zone && p.label === e.label && p.source === e.source)
  );

  // Build dynamic clinical steps matching this patient's actual clinical path
  const visitedZones = new Set(unique.map((e) => e.zone));
  if (current?.zone) visitedZones.add(current.zone);
  const mainZone = zoneFor(v.main_dep, config);
  const stepKeys = [];
  const addStep = (z, lbl) => {
   if (!stepKeys.some(([k]) => k === z)) stepKeys.push([z, lbl]);
  };

  addStep('registration', 'ลงทะเบียน');

  if (erInfo.isEr) {
   addStep('er', 'ฉุกเฉิน');
   if (visitedZones.has('lab')) addStep('lab', 'แล็บ');
   if (visitedZones.has('xray')) addStep('xray', 'เอกซเรย์');
   if (visitedZones.has('finance')) addStep('finance', 'การเงิน');
   if (v.has_rx || visitedZones.has('pharmacy')) addStep('pharmacy', 'รับยา');
  } else if (ONESTOP_ZONES.has(mainZone) && !visitedZones.has('doctor')) {
   if (visitedZones.has('screening')) addStep('screening', 'ซักประวัติ');
   addStep(mainZone, zoneName(mainZone));
   if (visitedZones.has('lab')) addStep('lab', 'แล็บ');
   if (visitedZones.has('xray')) addStep('xray', 'เอกซเรย์');
   if (visitedZones.has('finance') || !v.has_rx) addStep('finance', 'การเงิน');
   if (v.has_rx || visitedZones.has('pharmacy')) addStep('pharmacy', 'รับยา');
  } else {
   addStep('screening', 'ซักประวัติ');
   if (visitedZones.has('lab')) addStep('lab', 'แล็บ');
   if (visitedZones.has('xray')) addStep('xray', 'เอกซเรย์');
   addStep('doctor', 'พบแพทย์');
   for (const oz of ONESTOP_ZONES) {
    if (visitedZones.has(oz)) addStep(oz, zoneName(oz));
   }
   if (zonesConfig.finance && (visitedZones.has('finance') || !v.has_rx || current?.zone === 'finance')) {
    addStep('finance', 'การเงิน');
   }
   if (zonesConfig.pharmacy && (v.has_rx || visitedZones.has('pharmacy') || current?.zone === 'pharmacy')) {
    addStep('pharmacy', 'รับยา');
   }
  }

  if (v.admitted || current?.exit?.kind === 'admitted') {
   addStep('admitted', 'Admit IPD');
  } else {
   addStep('home', 'กลับบ้าน');
  }

  const steps = stepKeys.map(([zone, label]) => {
   const records = unique.filter((e) => e.zone === zone);
   const first = records[0];
   const isCurrent = current?.zone === zone && !current?.exit;
   const isTerminalCurrent = current?.exit && current.zone === zone;
   const isComplete =
    records.some((e) => e.complete) ||
    (zone === 'admitted' && current?.exit?.kind === 'admitted') ||
    (zone === 'home' && current?.exit && current.exit.kind !== 'admitted' && current.exit.confidence !== 'estimated') ||
    (zone !== 'home' && zone !== 'admitted' && hasCompletedZone(v, zone, at, config));

   return {
    zone,
    label,
    at: first?.at ?? null,
    note: first?.label || 'ยังไม่พบเวลาในช่วงนี้',
    complete: Boolean(isComplete),
    current: Boolean(isCurrent || isTerminalCurrent),
   };
  });

  const notes = [];
  if (v.home_delivery_rx) notes.push('รับยาทางไปรษณีย์/ส่งยากลับบ้าน (034) จึงไม่แสดงคิวรอหน้าห้องยา');
  if (v.backoffice_touched) notes.push('มีรายการตรวจสอบสิทธิ/งานประกันหลังบ้าน (039) ซึ่งแยกออกจากการคำนวณคิวหน้าห้องการเงิน');
  const issues = Object.values(v.time_issues || {});
  if (issues.includes('department_mismatch')) {
   notes.push('บางคอลัมน์ระบุห้องต่างจากขั้นตอนที่ตั้งไว้ จึงใช้ข้อมูลจาก ovst_service_time เป็นหลัก');
  }

  const path = [];
  for (const e of unique) {
   const key = e.zone || e.department_code || e.department_name;
   if (path.at(-1)?.key !== key) path.push({ ...e, key });
  }

  return { steps, history: unique, path, notes };
 }

 return { state, snapshot, report, intervals, stats, density, labels, journey, zoneFor };
});
