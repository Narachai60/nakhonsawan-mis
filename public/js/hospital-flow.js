(() => {
 'use strict';
 const root = document.getElementById('hospitalFlow');
 if (!root || root.dataset.ready) return;
 root.dataset.ready = '1';

 const core = window.HospitalFlowCore;
 const $ = (id) => document.getElementById(id);
 const set = (id, value) => {
  const el = $(id);
  if (el) el.textContent = value;
 };
 const number = (value) =>
  value == null || !Number.isFinite(Number(value))
   ? '—'
   : Number(value).toLocaleString('th-TH', { maximumFractionDigits: 1 });
 const intNum = (value) =>
  value == null || !Number.isFinite(Number(value))
   ? '—'
   : Math.round(Number(value)).toLocaleString('th-TH');
 const time = (value) =>
  value == null
   ? '—'
   : new Date(value * 1000).toLocaleTimeString('th-TH', {
      hour: '2-digit',
      minute: '2-digit',
      timeZone: 'Asia/Bangkok',
     });
 const avatarLabel = (profile) =>
  ({ male: 'ชาย', female: 'หญิง' }[profile?.sex] || 'ไม่ระบุเพศ') +
  ' · ' +
  ({ child: 'เด็ก', adult: 'วัยทำงาน', senior: 'ผู้สูงอายุ' }[profile?.age_group] || 'ไม่ระบุช่วงวัย');

 let data = null;
 let current = null;
 let map = null;
 let selected = null;
 let selectedZone = null;
 let mode = 'live';
 let request = null;
 let poll = null;
 let play = null;
 let paused = false;
 let activeOnly = true;
 let lastAt = null;
 let lastLoadedAtMs = 0;
 let isInitialRender = true;
 let clinicalRequest = null;
 let clinicalId = null;

 function refreshIntervalMs() {
  const sec = Number(data?.config?.refresh_seconds);
  return (Number.isFinite(sec) && sec >= 5 ? sec : 30) * 1000;
 }

 function hasStaffData(payload) {
  return Boolean(
   payload?.visits?.some(
    (v) => v.staff && Object.values(v.staff).some((arr) => Array.isArray(arr) && arr.length > 0)
   )
  );
 }

 function filters() {
  const staffWrap = $('hfStaffFilterWrap');
  const staffEnabled = mode === 'replay' && staffWrap && !staffWrap.hidden;
  return {
   department: $('hfDepartment')?.value || '',
   role: $('hfRole')?.value || 'doctor',
   staff: staffEnabled ? $('hfStaff')?.value || '' : '',
  };
 }

 function syncActiveOnlyButton(shownCount, totalCount) {
  const btn = $('hfActiveOnly');
  if (!btn) return;
  btn.setAttribute('aria-pressed', String(activeOnly));
  btn.classList.toggle('is-on', activeOnly);
  if (activeOnly) {
   btn.textContent =
    shownCount != null && totalCount != null
     ? 'เฉพาะจุดที่มีคน (' + shownCount + '/' + totalCount + ')'
     : 'เฉพาะจุดที่มีคนอยู่';
  } else {
   btn.textContent = totalCount != null ? 'แสดงครบทุกจุด (' + totalCount + ')' : 'แสดงครบทุกจุด';
  }
 }

 function toggleActiveOnly() {
  activeOnly = !activeOnly;
  isInitialRender = true;
  syncActiveOnlyButton();
  if (data) render(mode === 'live' ? data.snapshot_at : Number($('hfTimeline').value));
 }
 function stopPlay() {
  clearInterval(play);
  play = null;
  set('hfPlay', '▶ เล่น Replay');
 }

 function stopPoll() {
  clearTimeout(poll);
  poll = null;
 }

 function createMap() {
  const engine = window.MisDepartment3D || window.MISDepartments3D;
  if (!engine) {
   $('hfMapError').hidden = false;
   map = null;
   return;
  }
  try {
   map = engine.create($('hfStage'), {
    zoneMode: true,
    onSelect: (visit) => select(visit.id),
    onSelectZone: (zoneKey) => openZoneDetail(zoneKey, false),
    onFocus: (code) => syncZoneActive(code),
    onError: () => {
     $('hfMapError').hidden = false;
    },
   });
   map.setPaused?.(paused);
  } catch (error) {
   $('hfMapError').hidden = false;
   map = null;
  }
 }

 function clearMapActors() {
  isInitialRender = true;
  if (map && typeof map.clearActors === 'function') {
   map.clearActors();
  } else if (map) {
   map.destroy?.();
   map = null;
   createMap();
  }
 }

 function options() {
  const deptEl = $('hfDepartment');
  const prev = deptEl.value;
  const entries = Object.entries(data.departments || {}).filter(([code]) =>
   data.visits.some((v) => v.main_dep === code)
  );
  deptEl.replaceChildren(new Option('ทุกแผนกที่นับเข้า', ''));
  for (const [code, name] of entries) deptEl.add(new Option(name, code));
  deptEl.value = entries.some(([c]) => c === prev) ? prev : '';

  const staffVisible = mode === 'replay' && hasStaffData(data);
  const staffWrap = $('hfStaffFilterWrap');
  if (staffWrap) staffWrap.hidden = !staffVisible;
  if (staffVisible) staffOptions();
  else if ($('hfStaff')) $('hfStaff').value = '';
 }

 function staffOptions() {
  const selectEl = $('hfStaff');
  const roleEl = $('hfRole');
  if (!selectEl || !roleEl) return;
  const prev = selectEl.value;
  const role = roleEl.value;
  selectEl.replaceChildren(new Option('ทุกรหัส', ''));
  const codes = [
   ...new Set((data?.visits || []).flatMap((v) => (Array.isArray(v.staff?.[role]) ? v.staff[role] : []))),
  ].sort();
  codes.forEach((code) => selectEl.add(new Option(code, code)));
  selectEl.value = codes.includes(prev) ? prev : '';
 }

 async function load() {
  request?.abort();
  const controller = new AbortController();
  request = controller;
  stopPoll();
  $('hfRetry').hidden = true;
  set('hfStatus', data ? 'กำลังปรับข้อมูลล่าสุด…' : 'กำลังอ่านข้อมูลจาก HOSxP…');
  const timeout = setTimeout(() => controller.abort(), 60000);
  try {
   const url = new URL(root.dataset.url, location.href);
   url.searchParams.set('mode', mode);
   const response = await fetch(url, {
    cache: 'no-store',
    credentials: 'same-origin',
    signal: controller.signal,
    headers: { Accept: 'application/json' },
   });
   if (!response.ok || response.redirected) throw Error('load');
   const payload = await response.json();
   const zonesObj = payload?.config?.zones || payload?.zones;
   if (!payload.ok || !Array.isArray(payload.visits) || !zonesObj) throw Error('payload');
   if (request !== controller) return;
   if (!payload.config) payload.config = {};
   if (!payload.config.zones) payload.config.zones = zonesObj;

   const newDay = data && data.date !== payload.date;
   const staleLive =
    mode === 'live' &&
    data &&
    !newDay &&
    Number.isFinite(payload.snapshot_at) &&
    Number.isFinite(data.snapshot_at) &&
    payload.snapshot_at < data.snapshot_at;
   if (staleLive) {
    lastLoadedAtMs = Date.now();
    $('hfStatus').parentElement.classList.remove('is-error');
    const refreshSec = Math.round(refreshIntervalMs() / 1000);
    set(
     'hfStatus',
     'ข้อมูล ณ ' +
      time(data.snapshot_at) +
      ' · อัปเดตทุก ' +
      refreshSec +
      ' วินาที' +
      (data.warnings?.length ? ' · ' + data.warnings.join(' · ') : '') +
      (data.invalid_visit_count ? ' · ไม่มีเวลาเปิด Visit ' + data.invalid_visit_count + ' ราย' : '')
    );
    return;
   }
   data = payload;
   lastLoadedAtMs = Date.now();
   if (newDay) {
    selected = null;
    selectedZone = null;
    lastAt = null;
    clearMapActors();
   }
   options();

   // Remove permanent "รอตรวจสอบ" warning once reviewed === true
   $('hfConfig').textContent = data.config.reviewed
    ? 'OPD · หอผู้ป่วยใน · HOME WARD · ข้อมูลเรียลไทม์จาก HOSxP'
    : 'OPD · หอผู้ป่วยใน · HOME WARD · ผังโซนตั้งค่าอัตโนมัติ (รอตรวจสอบ)';

   const bands = data.config.avatar_age_bands;
   set(
    'hfAvatarLegend',
    'ตัวละครหญิง/ชาย · ' +
     (bands
      ? 'เด็ก ≤' +
        bands.child_max_age +
        ' ปี · วัยทำงาน ' +
        (bands.child_max_age + 1) +
        '–' +
        (bands.senior_min_age - 1) +
        ' ปี · ผู้สูงอายุ ' +
        bands.senior_min_age +
        ' ปีขึ้นไป'
      : 'แยกตามช่วงวัย') +
     ' · ข้อมูลไม่ครบแสดงไม่ระบุ · ลักษณะเป็นภาพแทน ไม่ใช่รูปลักษณ์จริง'
   );

   const openedTimes = data.visits.map((v) => v.opened).filter(Number.isFinite);
   $('hfTimeline').min = Math.min(data.snapshot_at, ...openedTimes);
   $('hfTimeline').max = data.snapshot_at;
   if (
    mode === 'live' ||
    !$('hfTimeline').value ||
    Number($('hfTimeline').value) < Number($('hfTimeline').min)
   ) {
    $('hfTimeline').value = data.snapshot_at;
   }

   render(mode === 'live' ? data.snapshot_at : Number($('hfTimeline').value));

   // Do NOT re-fetch loadClinical() every 30s poll for the same already-loaded visit
   if (mode === 'live' && selected && $('hfClinical').open && !clinicalRequest && clinicalId !== selected) {
    loadClinical();
   }

   $('hfStatus').parentElement.classList.remove('is-error');
   const refreshSec = Math.round(refreshIntervalMs() / 1000);
   set(
    'hfStatus',
    'ข้อมูล ณ ' +
     time(data.snapshot_at) +
     ' · ' +
     (mode === 'live' ? 'อัปเดตทุก ' + refreshSec + ' วินาที' : 'Replay จากเวลาที่บันทึกวันนี้') +
     (data.warnings?.length ? ' · ' + data.warnings.join(' · ') : '') +
     (data.invalid_visit_count ? ' · ไม่มีเวลาเปิด Visit ' + data.invalid_visit_count + ' ราย' : '')
   );
  } catch (error) {
   if (request === controller) {
    $('hfStatus').parentElement.classList.add('is-error');
    set(
     'hfStatus',
     data
      ? 'อัปเดตไม่สำเร็จ · กำลังแสดงข้อมูลเดิม ณ ' + time(data.snapshot_at)
      : 'ยังอ่านข้อมูลไม่ได้ กรุณาลองใหม่'
    );
    $('hfRetry').hidden = false;
   }
  } finally {
   clearTimeout(timeout);
   if (request === controller) {
    request = null;
    if (mode === 'live' && !document.hidden) poll = setTimeout(load, refreshIntervalMs());
   }
  }
 }

 function wardDensityLevel(ward) {
  const insideBeds = (ward.beds || []).filter((b) => !b.outside).length;
  const denom = Number(ward.occupancy_base_beds) || insideBeds || 1;
  const occ = Number(ward.occupied ?? ward.patients ?? 0);
  const ratio = occ / denom;
  if (ratio >= 0.9) return { level: 'critical', accent: '#dc5b56', ratio };
  if (ratio >= 0.75) return { level: 'medium', accent: '#c58a06', ratio };
  return { level: 'low', accent: '#279b89', ratio };
 }

 function syncZoneActive(activeCodeOrKey) {
  const buttons = root.querySelectorAll('.hf-zone');
  buttons.forEach((btn) => {
   const isMatch =
    Boolean(activeCodeOrKey) &&
    (btn.dataset.zone === activeCodeOrKey || btn.dataset.code === activeCodeOrKey);
   btn.classList.toggle('is-active', isMatch);
   btn.setAttribute('aria-pressed', String(isMatch));
  });
 }

 function closeZoneDetail() {
  selectedZone = null;
  const drawer = $('hfZoneDetail');
  if (drawer) drawer.hidden = true;
  syncZoneActive(null);
 }

 function openZoneDetail(zoneKey, focusCamera = true) {
  if (!data || !current) return;
  const opdZone = current.zones.find((z) => z.id === zoneKey || z.code === zoneKey);
  const wardZone =
   !opdZone && mode === 'live' && data.inpatient?.available
    ? (data.inpatient.wards || []).find(
       (w) => w.code === zoneKey || 'ward_' + w.code === zoneKey
      )
    : null;

  if (!opdZone && !wardZone) return;
  selectedZone = opdZone ? opdZone.id : 'ward_' + wardZone.code;
  syncZoneActive(opdZone ? opdZone.id : wardZone.code);
  renderZoneDetail();
  if (focusCamera) {
   map?.focus(opdZone ? opdZone.code : wardZone.code);
  }
  const drawer = $('hfZoneDetail');
  if (drawer) {
   drawer.hidden = false;
   $('hfZoneDetailTitle')?.focus({ preventScroll: true });
   drawer.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }
 }

 function renderZoneDetail() {
  const drawer = $('hfZoneDetail');
  if (!drawer || !selectedZone || !data || !current) return;

  const opdZone = current.zones.find((z) => z.id === selectedZone);
  const statsEl = $('hfZoneDetailStats');
  const listEl = $('hfZoneDetailList');
  const badgeEl = $('hfZoneDetailBadge');

  if (opdZone) {
   set('hfZoneDetailTitle', opdZone.name + ' (' + opdZone.code + ')');
   set(
    'hfZoneDetailCap',
    'กำลังใช้งาน ' + opdZone.count + '/' + opdZone.capacity + ' ที่นั่ง (' + Math.round(opdZone.ratio * 100) + '%)'
   );
   if (badgeEl) {
    badgeEl.textContent = opdZone.label;
    badgeEl.dataset.level = opdZone.density_level;
   }
   statsEl.replaceChildren();
   const metrics = [
    ['กำลังรอ', intNum(opdZone.waiting) + ' ราย'],
    ['กำลังบริการ', intNum(opdZone.in_service) + ' ราย'],
    ['เสร็จแล้ววันนี้', intNum(opdZone.completed_today) + ' ราย'],
    ['เวลารอมัธยฐาน', opdZone.id === 'er' ? 'ไม่แยกรอ ER' : number(opdZone.median_wait_min) + ' นาที'],
    ['เวลารอ P90', opdZone.id === 'er' ? '—' : number(opdZone.p90_wait_min) + ' นาที'],
   ];
   for (const [label, val] of metrics) {
    const box = document.createElement('div');
    const sp = document.createElement('span');
    const st = document.createElement('strong');
    sp.textContent = label;
    st.textContent = val;
    box.append(sp, st);
    statsEl.append(box);
   }

   listEl.replaceChildren();
   const people = opdZone.visits || [];
   if (!people.length) {
    const empty = document.createElement('li');
    empty.className = 'hf-zone-empty';
    empty.textContent = 'ขณะนี้ไม่มีผู้รับบริการค้างอยู่ในจุดนี้';
    listEl.append(empty);
   } else {
    people
     .slice()
     .sort((a, b) => (b.wait ?? -1) - (a.wait ?? -1))
     .forEach((s, idx) => {
      const li = document.createElement('li');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hf-zone-case';
      const ref = document.createElement('strong');
      // PDPA-safe masked reference only (queue number or anonymous index)
      ref.textContent = s.queue_no != null ? 'คิว ' + s.queue_no : 'เคส #' + (idx + 1);
      const pill = document.createElement('span');
      pill.className = 'hf-case-status is-' + s.status;
      pill.textContent =
       s.status === 'in_service' ? 'กำลังบริการ' : s.status === 'exiting' ? 'กำลังออก' : 'กำลังรอ';
      const meta = document.createElement('small');
      meta.textContent =
       s.wait != null
        ? 'รอ ' + intNum(s.wait) + ' น. · ' + avatarLabel(s.source.appearance)
        : s.label + ' · ' + avatarLabel(s.source.appearance);
      btn.append(ref, pill, meta);
      btn.addEventListener('click', () => select(s.id));
      li.append(btn);
      listEl.append(li);
     });
   }
   drawer.hidden = false;
   return;
  }

  // Ward Detail view
  if (selectedZone.startsWith('ward_') && mode === 'live' && data.inpatient?.available) {
   const wCode = selectedZone.slice(5);
   const ward = (data.inpatient.wards || []).find((w) => w.code === wCode);
   if (!ward) {
    closeZoneDetail();
    return;
   }
   const wd = wardDensityLevel(ward);
   const insideBeds = (ward.beds || []).filter((b) => !b.outside);
   const vacant = insideBeds.filter((b) => b.occupancy === 'vacant').length;
   set('hfZoneDetailTitle', ward.name);
   set(
    'hfZoneDetailCap',
    'มีผู้ป่วย ' + intNum(ward.occupied) + ' / ' + intNum(insideBeds.length) + ' เตียง (' + Math.round(wd.ratio * 100) + '%)'
   );
   if (badgeEl) {
    badgeEl.textContent = wd.level === 'critical' ? 'ใกล้เต็ม' : wd.level === 'medium' ? 'หนาแน่นปานกลาง' : 'ปกติ';
    badgeEl.dataset.level = wd.level;
   }
   statsEl.replaceChildren();
   for (const [label, val] of [
    ['เตียงทั้งหมด', intNum(insideBeds.length) + ' เตียง'],
    ['มีผู้ป่วย', intNum(ward.occupied) + ' เตียง'],
    ['เตียงว่าง', intNum(vacant) + ' เตียง'],
    ['รอรับนอกห้อง', intNum(ward.waiting_patients || 0) + ' ราย'],
   ]) {
    const box = document.createElement('div');
    const sp = document.createElement('span');
    const st = document.createElement('strong');
    sp.textContent = label;
    st.textContent = val;
    box.append(sp, st);
    statsEl.append(box);
   }
   listEl.replaceChildren();
   const patients = (data.inpatient.patients || []).filter((p) => p.ward_code === ward.code && p.bed_id);
   if (!patients.length) {
    const empty = document.createElement('li');
    empty.className = 'hf-zone-empty';
    empty.textContent = 'ยังไม่มีผู้ป่วยครองเตียงในห้องนี้';
    listEl.append(empty);
   } else {
    patients.forEach((p) => {
     const li = document.createElement('li');
     const btn = document.createElement('button');
     btn.type = 'button';
     btn.className = 'hf-zone-case';
     const ref = document.createElement('strong');
     ref.textContent = 'เตียง ' + p.bed_label;
     const pill = document.createElement('span');
     pill.className = 'hf-case-status is-in_service';
     pill.textContent = p.outside ? 'รอรับนอกห้อง' : 'ครองเตียง';
     const meta = document.createElement('small');
     meta.textContent = avatarLabel(p.appearance);
     btn.append(ref, pill, meta);
     btn.addEventListener('click', () => select(p.id));
     li.append(btn);
     listEl.append(li);
    });
   }
   drawer.hidden = false;
  } else {
   closeZoneDetail();
  }
 }

 function render(at) {
  if (!data) return;
  // Only clear actors on backward scrub in Replay (never on live poll clock/cache skew),
  // and do it BEFORE building `visits` so rebuilt actors receive `isInitial: true`.
  if (mode === 'replay' && lastAt !== null && at < lastAt) {
   clearMapActors();
  }
  lastAt = mode === 'live' && lastAt !== null ? Math.max(lastAt, at) : at;

  current = core.snapshot(data, at, filters(), mode === 'replay');

  set('hfActive', number(current.active));
  set(
   'hfActiveSub',
   'รอ ' + intNum(current.waiting_count) + ' · บริการ ' + intNum(current.in_service_count)
  );
  set('hfWait', number(current.median_wait));
  set(
   'hfWaitSub',
   current.p90_wait != null
    ? 'นาที · P90 ' + intNum(current.p90_wait) + ' น. (ผู้ที่กำลังรอ)'
    : 'นาที (ผู้ที่กำลังรอ)'
  );

  // Bottleneck-first density KPI (never hides a jammed zone behind diluted empty rooms)
  const bn = current.bottleneck;
  const densityCard = $('hfDensityCard');
  if (bn) {
   set('hfDensity', Math.round(bn.ratio * 100) + '%');
   set('hfDensityLabel', bn.name + ' · ' + bn.label);
   if (densityCard) densityCard.dataset.level = bn.level;
  } else {
   set('hfDensity', '0%');
   set('hfDensityLabel', 'ทุกจุดคล่องตัว');
   if (densityCard) densityCard.dataset.level = 'low';
  }

  set('hfReturned', number(current.returned));
  set('hfPCU', number(current.pcu));
  set('hfSatellite', number(current.satellite));

  const cohortParts = [];
  if (current.cohorts?.admitted_today) {
   cohortParts.push('Admit วันนี้ ' + intNum(current.cohorts.admitted_today));
  }
  if (current.cohorts?.home_delivery_rx) {
   cohortParts.push('ส่งยาบ้าน ' + intNum(current.cohorts.home_delivery_rx));
  }
  if (current.estimated) {
   cohortParts.push('ออกโดยประมาณ ' + intNum(current.estimated));
  }
  set('hfEstimated', cohortParts.join(' · ') || 'ข้อมูลยืนยันจากบันทึกบริการ');

  set('hfClock', time(at) + ' น.');
  set('hfReplayClock', time(at));
  set(
   'hfDate',
   new Date(at * 1000).toLocaleDateString('th-TH', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Asia/Bangkok',
   })
  );

  const items = current.zones.map((z, idx) => ({
   code: z.code,
   zone: z.id,
   name: z.name,
   label: z.name,
   count: z.count,
   waiting: z.waiting,
   inService: z.in_service,
   completedToday: z.completed_today,
   capacity: z.capacity,
   avg_wait_minutes: z.median_wait_min != null ? Math.round(z.median_wait_min) : null,
   medianWaitMin: z.median_wait_min != null ? Math.round(z.median_wait_min) : null,
   p90WaitMin: z.p90_wait_min != null ? Math.round(z.p90_wait_min) : null,
   densityLevel: z.density_level,
   accentColor: z.accent_color,
   building: z.building || 'admin',
   wing: z.wing || 'top',
   group: z.group || 'opd',
   order: z.order ?? idx,
   isIpd: false,
  }));

  const visits = current.states.map((s) => {
   const isExitedHome = Boolean(s.exit && s.exit.kind !== 'admitted');
   const isAdmitted = Boolean(s.exit && s.exit.kind === 'admitted');
   const zoneCfg = data.config.zones[s.zone];
   const visitStatus = isExitedHome
    ? 'returned_home'
    : isAdmitted
    ? 'admitted'
    : s.status === 'exiting'
    ? 'exiting'
    : s.status === 'in_service'
    ? 'in_service'
    : 'waiting';
   return {
    id: s.id,
    zone: s.zone,
    roomCode: isExitedHome ? '046' : isAdmitted ? '045' : zoneCfg?.code || '006',
    department_code: isExitedHome ? '046' : isAdmitted ? '045' : zoneCfg?.code || '006',
    department_name: isExitedHome ? 'กลับบ้าน' : isAdmitted ? 'ผู้ป่วยใน (IPD)' : zoneCfg?.name || s.zone,
    queue_no: s.queue_no,
    appearance: s.source.appearance,
    ageGroup: s.source.appearance?.age_group || 'unknown',
    sex: s.source.appearance?.sex || 'unknown',
    waitMin: s.wait != null ? Math.round(s.wait) : null,
    status: visitStatus,
    isInitial: isInitialRender,
   };
  });

  const inpatient = data.inpatient;
  set('hfInpatients', mode === 'live' && inpatient?.available ? number(inpatient.summary.patients) : '—');
  set('hfHomeWard', mode === 'live' && inpatient?.available ? number(inpatient.home_ward?.patients) : '—');
  $('hfWardZones').replaceChildren();

  if (mode === 'live' && inpatient?.available) {
   const summary = inpatient.summary;
   set(
    'hfWardStatus',
    'ผู้ป่วยใน รพ. ' +
     number(summary.patients) +
     ' ราย · เตียงหลัก ' +
     number(summary.beds) +
     ' เตียง (ใช้อยู่ ' +
     number(summary.occupied) +
     ') · เตียงแทรก T ' +
     number(summary.supplemental_beds) +
     ' เตียง (ใช้อยู่ ' +
     number(summary.supplemental_occupied) +
     ') · HOME WARD ' +
     number(inpatient.home_ward?.patients) +
     ' ราย' +
     (summary.unassigned ? ' · ยังระบุตำแหน่งเตียงตามเกณฑ์ไม่ได้ ' + number(summary.unassigned) + ' ราย' : '') +
     (inpatient.warnings?.length ? ' · ' + inpatient.warnings.join(' · ') : '')
   );
   for (const ward of inpatient.wards || []) {
    const wd = wardDensityLevel(ward);
    items.push({
     code: ward.code,
     zone: 'ward_' + ward.code,
     name: ward.name,
     label: ward.name,
     kind: 'ward',
     isIpd: true,
     wing: 'bottom',
     group: 'ipd',
     count: ward.patients,
     capacity: ward.beds.length,
     beds: ward.beds,
     bed_inventory: ward.beds,
     occupied: ward.occupied,
     waiting_patients: ward.waiting_patients || 0,
     avg_wait_minutes: null,
     medianWaitMin: null,
     densityLevel: wd.level,
     accentColor: wd.accent,
    });
    if (activeOnly && Number(ward.occupied || 0) <= 0 && Number(ward.patients || 0) <= 0 && selectedZone !== 'ward_' + ward.code) {
     continue;
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'hf-zone hf-ward-zone';
    button.dataset.zone = 'ward_' + ward.code;
    button.dataset.code = ward.code;
    button.setAttribute('aria-pressed', String(selectedZone === 'ward_' + ward.code));
    if (selectedZone === 'ward_' + ward.code) button.classList.add('is-active');
    const name = document.createElement('strong');
    const counts = document.createElement('small');
    name.textContent = ward.name;
    counts.textContent =
     'ในห้อง ' +
     ward.beds.filter((b) => !b.outside).length +
     ' เตียง · มีผู้ป่วย ' +
     number(ward.occupied) +
     ' เตียง' +
     (ward.waiting_points ? ' · รอรับนอกห้อง ' + number(ward.waiting_patients) + ' ราย' : '');
    button.append(name, counts);
    button.onclick = () => openZoneDetail('ward_' + ward.code, true);
    $('hfWardZones').append(button);
   }
   for (const patient of inpatient.patients || []) {
    if (patient.bed_id) {
     visits.push({
      ...patient,
      queue_no: null,
      status: 'inpatient',
      roomCode: patient.ward_code,
      department_code: patient.ward_code,
      isInitial: isInitialRender,
     });
    }
   }
   // Verified admission keeps its inpatient ward avatar instead of duplicating OPD avatar
   const inpatientIds = new Set((inpatient.patients || []).map((p) => p.id));
   for (let i = visits.length - 1; i >= 0; i--) {
    if (visits[i].status !== 'inpatient' && inpatientIds.has(visits[i].id)) visits.splice(i, 1);
   }
  } else {
   set(
    'hfWardStatus',
    mode === 'replay'
     ? 'หอผู้ป่วยในแสดงเฉพาะข้อมูลปัจจุบัน ไม่ใช้เตียงปัจจุบันแทนประวัติ Replay'
     : inpatient?.message || 'ยังไม่มีข้อมูลเตียงจากต้นทาง'
   );
  }

  // Deterministic order avoids slot/phase churn from unordered PostgreSQL rows
  visits.sort((a, b) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));

  // Filter 3D rooms to ONLY active/occupied points when activeOnly is ON
  let mapItems = items;
  if (activeOnly) {
   const occupiedRooms = items.filter((r) => {
    const hasPeople = r.isIpd ? Number(r.occupied || 0) > 0 || Number(r.count || 0) > 0 : Number(r.count || 0) > 0;
    const isSel = selectedZone && (r.zone === selectedZone || r.code === selectedZone);
    return hasPeople || isSel;
   });
   if (occupiedRooms.length > 0) {
    mapItems = occupiedRooms;
   } else {
    // Graceful fallback if hospital is completely empty (e.g. 06:00 Replay start)
    const coreFallback = items.filter((r) => ['registration', 'screening', 'doctor', 'pharmacy'].includes(r.zone));
    mapItems = coreFallback.length ? coreFallback : items.slice(0, 4);
   }
  }
  syncActiveOnlyButton(mapItems.length, items.length);

  if (!map && $('hfStage').childElementCount === 0) createMap();
  const replaySpeed =
   mode === 'replay' && play ? Math.max(1, Number($('hfSpeed')?.value || 60) / 60) : 1;
  map?.update({
   rooms: mapItems,
   visits,
   flows: current.flows,
   returnedCount: current.returned,
   replaySpeed,
   compactLayout: activeOnly,
  });
  isInitialRender = false;

  // Render OPD Zone sidebar pills with Waiting / In-Service / Completed Today + real bottleneck colors
  $('hfZones').replaceChildren();
  const visibleOpdZones = activeOnly
   ? current.zones.filter((z) => z.count > 0 || selectedZone === z.id)
   : current.zones;
  const hiddenOpdCount = current.zones.length - visibleOpdZones.length;

  if (!visibleOpdZones.length) {
   const emptyNote = document.createElement('p');
   emptyNote.className = 'hf-zones-empty';
   emptyNote.textContent = 'ขณะนี้ไม่มีผู้ป่วย OPD ค้างอยู่ตามจุดบริการ';
   $('hfZones').append(emptyNote);
  }

  for (const zone of visibleOpdZones) {
   const button = document.createElement('button');
   button.type = 'button';
   button.className = 'hf-zone';
   button.dataset.zone = zone.id;
   button.dataset.code = zone.code;
   const isSelected = selectedZone === zone.id;
   button.setAttribute('aria-pressed', String(isSelected));
   if (isSelected) button.classList.add('is-active');

   const line = document.createElement('span');
   const name = document.createElement('strong');
   const meta = document.createElement('small');
   name.textContent = zone.name;
   meta.textContent =
    zone.count +
    '/' +
    zone.capacity +
    (zone.id === 'er' ? '' : zone.median_wait_min != null ? ' · รอ ' + intNum(zone.median_wait_min) + ' น.' : '');
   line.append(name, meta);

   const sub = document.createElement('em');
   sub.className = 'hf-zone-breakdown';
   sub.textContent =
    'รอ ' + zone.waiting + ' · บริการ ' + zone.in_service + ' · เสร็จ ' + intNum(zone.completed_today);

   const meter = document.createElement('span');
   meter.className = 'hf-meter';
   const bar = document.createElement('i');
   meter.style.setProperty('--zone-color', zone.accent_color);
   meter.style.setProperty('--zone-pct', Math.min(100, Math.round(zone.ratio * 100)) + '%');
   meter.append(bar);

   button.append(line, sub, meter);

   if (zone.id === 'lab' && zone.lab_pending != null) {
    const extra = document.createElement('em');
    extra.textContent =
     zone.lab_pending_items != null
      ? 'รอผล ' + intNum(zone.lab_pending_items) + ' รายการ (' + zone.lab_pending + ' ใบสั่ง)'
      : 'รอผล ' + zone.lab_pending + ' ใบสั่ง (เคสที่ยังอยู่ รพ.)';
    button.append(extra);
   }
   button.addEventListener('click', () => openZoneDetail(zone.id, true));
   $('hfZones').append(button);
  }

  if (activeOnly && hiddenOpdCount > 0) {
   const showAllBtn = document.createElement('button');
   showAllBtn.type = 'button';
   showAllBtn.className = 'hf-zones-hidden-btn';
   showAllBtn.textContent = 'ซ่อน ' + hiddenOpdCount + ' จุดที่ว่างอยู่ · คลิกแสดงทุกห้อง';
   showAllBtn.onclick = toggleActiveOnly;
   $('hfZones').append(showAllBtn);
  }

  // Update visit picker (only physically present waiting/in_service visits)
  $('hfPicker').replaceChildren(new Option('คลิกคนในผัง หรือเลือกเลขคิว', ''));
  for (const s of current.states.filter((st) => !st.exit && st.status !== 'exiting')) {
   $('hfPicker').add(
    new Option(
     (s.queue_no !== null ? 'คิว ' + s.queue_no : 'ไม่แสดง/ไม่มีเลขคิว') +
      ' · ' +
      (data.config.zones[s.zone]?.name || s.zone),
     s.id
    )
   );
  }
  if (mode === 'live' && inpatient?.available) {
   for (const patient of (inpatient.patients || []).filter((p) => p.bed_id)) {
    $('hfPicker').add(new Option('เตียง ' + patient.bed_label + ' · ' + patient.ward_name, patient.id));
   }
  }

  if (selected && (inpatientPatient(selected) || current.states.some((s) => s.id === selected))) {
   showPatient();
   $('hfPicker').value = selected;
  } else if (selected) {
   closePatient();
  }

  if (selectedZone) renderZoneDetail();
  if (!$('hfReport').hidden) renderReport();
 }

 function select(id) {
  selected = id;
  showPatient(true);
  $('hfPicker').value = id;
  map?.highlightVisit?.(id, true);
 }

 function inpatientPatient(id) {
  return mode === 'live' ? data?.inpatient?.patients?.find((p) => p.id === id && p.bed_id) : null;
 }

 function closePatient() {
  selected = null;
  clinicalId = null;
  clinicalRequest?.abort();
  clinicalRequest = null;
  $('hfPatient').hidden = true;
  $('hfWardPatient').hidden = true;
  map?.highlightVisit?.(null, false);
  $('hfPicker').value = '';
 }

 function showPatient(focus = false) {
  const inpatient = inpatientPatient(selected);
  $('hfWardPatient').hidden = !inpatient;
  if (inpatient) {
   $('hfPatient').hidden = true;
   clinicalRequest?.abort();
   clinicalRequest = null;
   clinicalId = null;
   set('hfWardPatientTitle', inpatient.ward_name);
   set(
    'hfWardPatientBed',
    'เตียง ' + inpatient.bed_label + (inpatient.room_number ? ' · ห้อง ' + inpatient.room_number : '')
   );
   set('hfWardPatientAppearance', avatarLabel(inpatient.appearance));
   set('hfWardPatientState', inpatient.outside ? 'อยู่จุดรอรับนอกห้อง' : 'อยู่เตียงในหอผู้ป่วย');
   set(
    'hfWardPatientTime',
    inpatient.admitted_at
     ? 'รับไว้เมื่อ ' + new Date(inpatient.admitted_at * 1000).toLocaleString('th-TH', { timeZone: 'Asia/Bangkok' })
     : 'ไม่มีเวลารับไว้ที่ยืนยันได้'
   );
   map?.highlightVisit?.(selected);
   if (focus) {
    $('hfWardPatientTitle').focus({ preventScroll: true });
    $('hfWardPatient').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
   }
   return;
  }

  const s = current?.states.find((v) => v.id === selected);
  if (!s) return;
  const v = s.source;
  $('hfPatient').hidden = false;
  set('hfQueueBadge', s.queue_no !== null ? s.queue_no : '—');
  set(
   'hfPatientTitle',
   s.exit
    ? s.exit.kind === 'admitted'
      ? 'รับไว้เป็นผู้ป่วยใน (IPD)'
      : 'กลับบ้าน'
    : data.config.zones[s.zone]?.name || s.zone
  );
  set('hfPatientStatus', s.label);
  set('hfPatientAppearance', avatarLabel(v.appearance));
  const elapsed = s.exit ? s.exit.time : current.at;
  set(
   'hfPatientTime',
   'อยู่ใน รพ. ' +
    number(elapsed !== null ? (elapsed - v.opened) / 60 : null) +
    ' นาที · เปิดบัตร ' +
    time(v.opened)
  );
  set(
   'hfPatientWait',
   s.zone === 'er'
    ? 'ไม่แยกเวลารอห้องฉุกเฉิน'
    : s.wait !== null
    ? 'รอจากบันทึก ' + number(s.wait) + ' นาที'
    : s.status === 'in_service'
    ? 'กำลังรับบริการในจุดนี้'
    : 'ไม่มีช่วงรอที่กำลังนับ'
  );
  set(
   'hfExitReason',
   s.exit
    ? s.exit.reason +
      ' · ' +
      (s.exit.confidence === 'estimated' ? 'เวลาประมาณ ไม่นับเป็นเวลาจบในรายงาน' : 'มีหลักฐานในระบบ')
    : ''
  );

  const journey = core.journey(v, current.at, data.config, s);
  $('hfFlowNote').hidden = !journey.notes.length;
  set('hfFlowNote', journey.notes.join(' · '));

  $('hfJourneyPath').replaceChildren();
  for (const event of journey.path) {
   const chip = document.createElement('span');
   const name = document.createElement('strong');
   const clock = document.createElement('small');
   name.textContent = event.department_name;
   clock.textContent = time(event.at);
   chip.append(name, clock);
   $('hfJourneyPath').append(chip);
  }

  $('hfSteps').replaceChildren();
  $('hfSteps').style.setProperty('--hf-step-count', String(Math.max(1, journey.steps.length)));
  for (const step of journey.steps) {
   const item = document.createElement('li');
   item.textContent = step.label;
   const clock = document.createElement('span');
   const note = document.createElement('small');
   clock.textContent = time(step.at);
   note.textContent = step.note;
   if (step.current) {
    item.className = 'is-current';
    item.setAttribute('aria-current', 'step');
   } else if (step.complete) {
    item.className = 'is-done';
   } else if (step.at !== null) {
    item.className = 'is-recorded';
   }
   item.append(clock, note);
   $('hfSteps').append(item);
  }

  $('hfHistoryRows').replaceChildren();
  for (const event of journey.history) {
   const item = document.createElement('li');
   const clock = document.createElement('strong');
   const description = document.createElement('span');
   const source = document.createElement('small');
   clock.textContent = time(event.at);
   description.textContent = event.department_name + ' · ' + event.label;
   source.textContent = event.source;
   item.append(clock, description, source);
   $('hfHistoryRows').append(item);
  }

  map?.highlightVisit?.(selected);
  if (focus) {
   $('hfPatientTitle').focus({ preventScroll: true });
   $('hfPatient').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  $('hfClinical').hidden = mode === 'replay';
  if (clinicalId !== selected) {
   clinicalRequest?.abort();
   clinicalRequest = null;
   clinicalId = null;
   $('hfVitals').replaceChildren();
   set('hfClinicalText', 'เปิดส่วนนี้เพื่ออ่านค่าคัดกรองล่าสุดของ Visit');
   if ($('hfClinical').open && mode === 'live') loadClinical();
  }
 }

 async function loadClinical() {
  if (!selected || mode !== 'live' || inpatientPatient(selected)) return;
  if (clinicalId === selected) return;
  clinicalRequest?.abort();
  const id = selected;
  const controller = new AbortController();
  clinicalRequest = controller;
  set('hfClinicalText', 'กำลังอ่านค่าคัดกรอง…');
  $('hfClinicalRetry').hidden = true;
  const timeout = setTimeout(() => controller.abort(), 20000);
  try {
   const r = await fetch(root.dataset.detailsUrl.replace('__VISIT__', encodeURIComponent(id)), {
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    signal: controller.signal,
   });
   if (r.status === 401) {
    const authPayload = await r.json().catch(() => ({}));
    if (selected !== id || clinicalRequest !== controller) return;
    const textEl = $('hfClinicalText');
    if (textEl) {
     let safeHref = '/staff/login?next=%2Fdashboard';
     try {
      const u = new URL(String(authPayload.login_url || ''), window.location.origin);
      if ((u.protocol === 'https:' || u.protocol === 'http:') && u.origin === window.location.origin) {
       safeHref = u.pathname + u.search + u.hash;
      }
     } catch (_) {}
     const msg = document.createTextNode(
      (authPayload.message || 'กรุณาเข้าสู่ระบบเจ้าหน้าที่เพื่อดูข้อมูลรายบุคคล') + ' '
     );
     const link = document.createElement('a');
     link.href = safeHref;
     link.textContent = 'เข้าสู่ระบบเจ้าหน้าที่';
     link.style.cssText = 'color:#0f766e;font-weight:700;text-decoration:underline;';
     textEl.replaceChildren(msg, link);
    }
    $('hfClinicalRetry').hidden = true;
    return;
   }
   if (!r.ok) throw Error('details');
   const p = await r.json();
   if (!p.ok || p.id !== id) throw Error('details');
   if (selected !== id || clinicalRequest !== controller) return;
   // Lock clinicalId ONLY after successful response!
   clinicalId = id;
   const d = p.patient;
   $('hfVitals').replaceChildren();
   if (d.vital_status === 'redacted') {
    set(
     'hfClinicalText',
     'เพศ ' +
      (d.sex || 'ไม่ระบุ') +
      ' · กลุ่มอายุ ' +
      (d.age_group || 'ไม่ระบุ') +
      ' · ' +
      (d.bmi_note || 'สงวนข้อมูลสัญญาณชีพรายบุคคลตามนโยบาย PDPA')
    );
    return;
   }
   set(
    'hfClinicalText',
    'เพศ ' +
     d.sex +
     ' · อายุ ' +
     (d.age_years ?? '—') +
     ' ปี · ' +
     (d.vital_status === 'available' ? 'ค่าคัดกรองล่าสุดตามบันทึก' : 'ข้อมูลคัดกรองไม่ครบ') +
     ' · ' +
     d.bmi_note
   );
   for (const [key, label, unit] of [
    ['weight', 'น้ำหนัก', 'กก.'],
    ['height', 'ส่วนสูง', 'ซม.'],
    ['bmi', 'BMI', 'กก./ม²'],
    ['systolic', 'ความดันตัวบน', 'mmHg'],
    ['diastolic', 'ความดันตัวล่าง', 'mmHg'],
    ['pulse', 'ชีพจร', 'ครั้ง/นาที'],
    ['temperature', 'อุณหภูมิ', '°C'],
    ['respiratory_rate', 'หายใจ', 'ครั้ง/นาที'],
   ]) {
    const cell = document.createElement('div');
    const dt = document.createElement('dt');
    const dd = document.createElement('dd');
    dt.textContent = label;
    dd.textContent =
     number(d.vitals[key]) + ' ' + unit + (key === 'bmi' ? ' · ' + (d.bmi_level || 'ไม่แปลระดับ') : '');
    cell.append(dt, dd);
    $('hfVitals').append(cell);
   }
  } catch (error) {
   if (selected === id && clinicalRequest === controller) {
    set('hfClinicalText', 'ยังอ่านค่าคัดกรองไม่ได้');
    $('hfClinicalRetry').hidden = false;
   }
  } finally {
   clearTimeout(timeout);
   if (clinicalRequest === controller) clinicalRequest = null;
  }
 }

 function renderReport() {
  if (!data) return;
  const report = core.report(data, filters());
  const summary = report.summary;
  set(
   'hfReportScope',
   'วันที่ ' +
    data.date +
    ' · ' +
    ($('hfDepartment').selectedOptions[0]?.textContent || 'ทุกแผนก') +
    ' · ข้อมูลถึง ' +
    time(data.snapshot_at) +
    ' · รายงานทั้งวันจากบันทึกจริง (ovst_service_time / lab_head / xray_head / rcpt_print)'
  );
  set(
   'hfReportMissing',
   'ตัวอย่าง OPD ' +
    summary.visits +
    ' Visit · ไม่มีเวลาจบการรอ ' +
    summary.incomplete +
    ' Visit · เวลาออกเป็นการประมาณ ' +
    summary.estimated_exit +
    ' Visit (ไม่ใช้คำนวณระยะเวลาอยู่ รพ.)'
  );
  $('hfReportStats').replaceChildren();
  for (const [key, label] of [
   ['screening', 'รอซักประวัติ'],
   ['doctor', 'รอพบแพทย์'],
   ['pharmacy', 'รอรับยา'],
   ['hospital', 'อยู่ รพ.'],
  ]) {
   const stat = summary[key];
   const box = document.createElement('div');
   const heading = document.createElement('span');
   const value = document.createElement('strong');
   const note = document.createElement('small');
   heading.textContent = label;
   value.textContent = number(stat.median) + ' นาที';
   note.textContent =
    'เฉลี่ย ' +
    number(stat.mean) +
    ' น. · n=' +
    stat.count +
    (stat.target != null ? ' · เกิน ' + stat.target + ' น. ' + number(stat.over_percent) + '%' : '');
   box.append(heading, value, note);
   $('hfReportStats').append(box);
  }
  $('hfReportRows').replaceChildren();
  const append = (label, row) => {
   const tr = document.createElement('tr');
   [
    label,
    row.visits,
    number(row.screening.median),
    number(row.doctor.median),
    number(row.pharmacy.median),
    number(row.total.mean),
    number(row.total.median),
    number(row.total.p90),
    row.incomplete,
   ].forEach((value) => {
    const td = document.createElement('td');
    td.textContent = value;
    tr.append(td);
   });
   $('hfReportRows').append(tr);
  };
  append('รวมตามตัวกรอง', summary);
  report.departments.forEach((row) => append(row.name, row));
  const role = $('hfRole')?.value || 'doctor';
  if (Array.isArray(report.staff?.[role]) && report.staff[role].length) {
   const roleLabel = $('hfRole')?.selectedOptions[0]?.textContent || role;
   report.staff[role].forEach((row) => append(roleLabel + ' · ' + row.code, row));
  }
 }

 $('hfRetry').onclick = load;
 $('hfDepartment').onchange = () => {
  if (!data) return;
  selected = null;
  closePatient();
  clearMapActors();
  render(mode === 'live' ? data.snapshot_at : Number($('hfTimeline').value));
 };
 $('hfMode').onclick = async () => {
  stopPlay();
  stopPoll();
  request?.abort();
  mode = mode === 'live' ? 'replay' : 'live';
  set('hfMode', mode === 'live' ? '◀ ย้อนดูวันนี้ (Replay)' : '● กลับหน้าสด');
  $('hfReplay').hidden = mode === 'live';
  $('hfReport').hidden = true;
  $('hfReportToggle')?.setAttribute('aria-expanded', 'false');
  closePatient();
  closeZoneDetail();
  clearMapActors();
  lastAt = null;
  lastLoadedAtMs = 0;
  data = null;
  current = null;
  for (const id of ['hfActive', 'hfWait', 'hfDensity', 'hfReturned', 'hfPCU', 'hfSatellite', 'hfInpatients', 'hfHomeWard']) {
   set(id, '—');
  }
  $('hfZones').replaceChildren();
  $('hfWardZones').replaceChildren();
  set('hfWardStatus', 'กำลังอ่านข้อมูล…');
  $('hfPicker').replaceChildren(new Option('กำลังอ่าน Visit', ''));
  await load();
 };
 $('hfTimeline').oninput = () => {
  stopPlay();
  render(Number($('hfTimeline').value));
 };
 $('hfPlay').onclick = () => {
  if (play) {
   stopPlay();
   return;
  }
  if (!data) return;
  if (Number($('hfTimeline').value) >= data.snapshot_at) $('hfTimeline').value = $('hfTimeline').min;
  set('hfPlay', 'Ⅱ หยุด Replay');
  play = setInterval(() => {
   const next = Math.min(data.snapshot_at, Number($('hfTimeline').value) + Number($('hfSpeed').value));
   $('hfTimeline').value = next;
   render(next);
   if (next >= data.snapshot_at) stopPlay();
  }, 1000);
 };
 if ($('hfRole')) {
  $('hfRole').onchange = () => {
   staffOptions();
   if (data) render(Number($('hfTimeline').value));
  };
 }
 if ($('hfStaff')) {
  $('hfStaff').onchange = () => {
   closePatient();
   clearMapActors();
   if (data) render(Number($('hfTimeline').value));
  };
 }
 if ($('hfActiveOnly')) $('hfActiveOnly').onclick = toggleActiveOnly;
 $('hfReportToggle').onclick = () => {
  if (!data) return;
  $('hfReport').hidden = !$('hfReport').hidden;
  $('hfReportToggle').setAttribute('aria-expanded', String(!$('hfReport').hidden));
  if (!$('hfReport').hidden) {
   renderReport();
   $('hfReport').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }
 };
 $('hfMethodToggle').onclick = () => {
  $('hfMethod').open = !$('hfMethod').open;
  $('hfMethodToggle').setAttribute('aria-expanded', String($('hfMethod').open));
  if ($('hfMethod').open) $('hfMethod').scrollIntoView({ block: 'nearest' });
 };
 $('hfPrint').onclick = () => {
  document.getElementById('hfPrintRoot')?.remove();
  const copy = $('hfReport').cloneNode(true);
  copy.id = 'hfPrintRoot';
  copy.hidden = false;
  copy.querySelector('button')?.remove();
  document.body.append(copy);
  document.body.classList.add('hf-print');
  window.print();
 };
 window.addEventListener('afterprint', () => {
  document.body.classList.remove('hf-print');
  document.getElementById('hfPrintRoot')?.remove();
 });
 $('hfZoomIn').onclick = () => map?.zoom(1.25);
 $('hfZoomOut').onclick = () => map?.zoom(0.8);
 $('hfFit').onclick = () => {
  map?.fit();
  syncZoneActive(null);
 };
 $('hfMotion').onclick = () => {
  paused = !paused;
  map?.setPaused(paused);
  $('hfMotion').setAttribute('aria-pressed', String(paused));
  set('hfMotion', paused ? '▶' : 'Ⅱ');
 };
 $('hfPicker').onchange = () => {
  $('hfPicker').value ? select($('hfPicker').value) : closePatient();
 };
 $('hfClose').onclick = closePatient;
 $('hfFollow').onclick = () => map?.highlightVisit?.(selected, true);
 $('hfClinical').ontoggle = () => {
  if ($('hfClinical').open && clinicalId !== selected) loadClinical();
 };
 $('hfClinicalRetry').onclick = loadClinical;
 $('hfWardClose').onclick = closePatient;
 $('hfWardFollow').onclick = () => map?.highlightVisit?.(selected, true);
 if ($('hfZoneDetailClose')) $('hfZoneDetailClose').onclick = closeZoneDetail;

 document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
   if (selected) closePatient();
   else if (selectedZone) closeZoneDetail();
  }
 });

 document.addEventListener('visibilitychange', () => {
  if (document.hidden) {
   stopPoll();
   stopPlay();
  } else if (mode === 'live') {
   if (request) return;
   const elapsed = lastLoadedAtMs ? Date.now() - lastLoadedAtMs : Infinity;
   const interval = refreshIntervalMs();
   if (elapsed >= interval) {
    load();
   } else {
    stopPoll();
    poll = setTimeout(load, Math.max(1000, interval - elapsed));
   }
  }
 });
 window.addEventListener('pagehide', () => {
  stopPoll();
  stopPlay();
  request?.abort();
  clinicalRequest?.abort();
 });
 window.addEventListener('pageshow', (e) => {
  if (e.persisted && mode === 'live') load();
 });

 createMap();
 load();
})();
