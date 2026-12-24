import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const core = require('../../public/js/hospital-flow-core.js');

let passed = 0;
function test(name, fn) {
  fn();
  passed++;
}

// Helper: 2026-12-21 HH:MM:SS in Asia/Bangkok (+07:00)
const ts = (hms) => Math.floor(new Date(`2026-12-21T${hms}+07:00`).getTime() / 1000);
const AT_1639 = ts('16:39:00');

const config = {
  reviewed: true,
  refresh_seconds: 30,
  exit_departments: ['046', '999'],
  admit_departments: ['045', '052'],
  satellite_departments: ['053'],
  backoffice_departments: ['039'],
  home_delivery_rx_departments: ['034'],
  targets: {
    screening: 45,
    doctor: 30,
    pharmacy: 15,
    lab: 60,
    xray: 45,
    finance: 15,
    hospital: 90,
  },
  zones: {
    registration: { name: 'เวชระเบียน', code: '006', capacity: 20, departments: ['006'], wing: 'top', group: 'opd', order: 1 },
    screening: { name: 'ซักประวัติ', code: '031', capacity: 30, departments: ['031', '024', '026', '027', '038', '041', '042', '040', '043'], wing: 'top', group: 'opd', order: 2 },
    doctor: { name: 'ห้องตรวจแพทย์', code: '009', capacity: 40, departments: ['009'], wing: 'top', group: 'opd', order: 3 },
    lab: { name: 'ห้องแล็บ', code: '001', capacity: 20, departments: ['001'], wing: 'top', group: 'support', order: 4 },
    xray: { name: 'ห้องรังสี (X-Ray)', code: '017', capacity: 15, departments: ['017'], wing: 'top', group: 'support', order: 5 },
    finance: { name: 'ห้องการเงิน', code: '007', capacity: 40, departments: ['007'], wing: 'top', group: 'opd', order: 6 },
    pharmacy: { name: 'ห้องยา', code: '010', capacity: 40, departments: ['010'], wing: 'top', group: 'opd', order: 7 },
    er: { name: 'ห้องฉุกเฉิน', code: '030', capacity: 12, departments: ['030'], wing: 'bottom', group: 'er', order: 8 },
    dental: { name: 'ห้องทันตกรรม', code: '011', capacity: 15, departments: ['011'], wing: 'bottom', group: 'onestop', order: 9 },
    thai_med: { name: 'แพทย์แผนไทย', code: '005', capacity: 12, departments: ['005'], wing: 'bottom', group: 'onestop', order: 10 },
    anc: { name: 'คลินิกฝากครรภ์ (ANC)', code: '029', capacity: 15, departments: ['029', '004', '019'], building: 'admin', wing: 'bottom', group: 'onestop', order: 9 },
    tb: { name: 'คลินิกวัณโรค (TB)', code: '028', capacity: 12, departments: ['028'], building: 'admin', wing: 'bottom', group: 'onestop', order: 11 },
    rehab: { name: 'กายภาพบำบัด', code: '016', capacity: 12, departments: ['016', '025'], building: 'rehab', wing: 'top', group: 'onestop', order: 13 },
    pp: { name: 'ส่งเสริมสุขภาพ', code: '012', capacity: 15, departments: ['012', '002'], building: 'anniversary', wing: 'bottom', group: 'onestop', order: 14 },
    psych: { name: 'คลินิกจิตเวช', code: '047', capacity: 12, departments: ['047'], building: 'anniversary', wing: 'bottom', group: 'onestop', order: 15 },
  },
};

const emptyCompletion = () => ({
  reg_done_at: null,
  screen_done_at: null,
  doctor_done_at: null,
  rx_entry_at: null,
  rx_check_at: null,
  dispensed_at: null,
  finance_done_at: null,
  rcpt_at: null,
  er_done_at: null,
  dental_done_at: null,
  thai_med_done_at: null,
  rehab_done_at: null,
  anc_done_at: null,
  pp_done_at: null,
  tb_done_at: null,
  psych_done_at: null,
  xray_done_at: null,
});

const makeVisit = (overrides = {}) => ({
  id: 'v-' + Math.random().toString(36).slice(2, 8),
  main_dep: '009',
  main_name: 'ห้องตรวจแพทย์',
  cur_dep: '031',
  cur_time: ts('16:00:00'),
  opened: ts('16:00:00'),
  queue_no: '10',
  admitted: false,
  er: false,
  er_enter_at: null,
  er_observe: false,
  er_finish_at: null,
  er_events: [],
  has_rx: false,
  home_delivery_rx: false,
  backoffice_touched: false,
  pttype_locked: false,
  rights_locked: false,
  locked_at: null,
  lab_orders: [],
  xray_orders: [],
  dental_times: null,
  service_time: { service1: null, service2: null, service3: null, service5: null, service6: null, service7: null, service9: null, service10: null },
  times: { service1: null, service2: null, service3: null, service5: null, service6: null, service7: null, service9: null, service10: null },
  service_spans: [],
  completion: emptyCompletion(),
  appearance: { sex: 'female', age_group: 'adult' },
  service_events: [],
  queues: [],
  time_issues: {},
  staff: null,
  ...overrides,
});

// 1. 039 back-office ignored (does not put patient back in Finance)
test('039 back-office cur_dep and span ignored completely', () => {
  assert.equal(core.zoneFor('039', config), null);
  const v = makeVisit({
    id: 'v-039',
    opened: ts('09:00:00'),
    cur_dep: '039',
    cur_time: ts('16:35:00'),
    backoffice_touched: true,
    has_rx: true,
    completion: { ...emptyCompletion(), dispensed_at: ts('10:15:00') },
    service_spans: [
      { id: 1, dep: '039', zone: null, type_code: 'OPD-FINANCE', begin_at: ts('16:35:00'), end_at: null, effective_end_at: null, service_seconds: null, in_progress: true },
    ],
  });
  const s = core.state(v, AT_1639, { config, snapshotAt: AT_1639, replay: false });
  assert.equal(s.status, 'returned_home');
  assert.equal(s.zone, 'home');
  assert.equal(s.exit.time, ts('10:15:00'));
});

// 2. OPD-SCREEN in_progress vs completed -> doctor_wait with valid waitStart
test('OPD-SCREEN in_progress is in_service, then done transitions to doctor_wait with valid wait_start', () => {
  const v = makeVisit({
    id: 'v-screen',
    opened: ts('16:00:00'),
    cur_dep: '031',
    cur_time: ts('16:05:00'),
    service_spans: [
      { id: 10, dep: '031', zone: 'screening', type_code: 'OPD-SCREEN', begin_at: ts('16:05:00'), end_at: ts('16:10:00'), effective_end_at: ts('16:10:00'), service_seconds: 300, in_progress: false },
    ],
    completion: { ...emptyCompletion(), screen_done_at: ts('16:10:00') },
  });

  // During screening (16:07): in_service at screening
  const during = core.state(v, ts('16:07:00'), { config, snapshotAt: AT_1639, replay: true });
  assert.equal(during.zone, 'screening');
  assert.equal(during.status, 'in_service');
  assert.equal(during.wait, null);

  // After screening done (16:25): waiting at doctor with wait_start=16:10 (15m)
  const after = core.state(v, ts('16:25:00'), { config, snapshotAt: AT_1639, replay: false });
  assert.equal(after.zone, 'doctor');
  assert.equal(after.phase, 'doctor_wait');
  assert.equal(after.status, 'waiting');
  assert.equal(after.wait_start, ts('16:10:00'));
  assert.equal(after.wait, 15);
});

// 3. OPD-NEW-VISIT not trapped 90m in registration
test('OPD-NEW-VISIT moves out of registration promptly (not trapped 90m)', () => {
  const vDone = makeVisit({
    id: 'v-new-done',
    opened: ts('16:00:00'),
    cur_dep: '006',
    cur_time: ts('16:00:00'),
    service_spans: [
      { id: 1, dep: '006', zone: 'registration', type_code: 'OPD-NEW-VISIT', begin_at: ts('16:00:00'), end_at: ts('16:02:00'), effective_end_at: ts('16:02:00'), service_seconds: 120, in_progress: false },
    ],
    completion: { ...emptyCompletion(), reg_done_at: ts('16:02:00') },
  });
  const s5 = core.state(vDone, ts('16:05:00'), { config, snapshotAt: AT_1639 });
  assert.equal(s5.zone, 'screening');
  assert.equal(s5.phase, 'screen_wait');
  assert.equal(s5.wait_start, ts('16:02:00'));

  // Open/unclosed OPD-NEW-VISIT expires from registration after 15m cap
  const vOpen = makeVisit({
    id: 'v-new-open',
    opened: ts('16:00:00'),
    cur_dep: '006',
    cur_time: ts('16:00:00'),
    service_spans: [
      { id: 2, dep: '006', zone: 'registration', type_code: 'OPD-NEW-VISIT', begin_at: ts('16:00:00'), end_at: null, effective_end_at: null, service_seconds: null, in_progress: true },
    ],
  });
  const s10 = core.state(vOpen, ts('16:10:00'), { config, snapshotAt: AT_1639 });
  assert.equal(s10.zone, 'registration');
  assert.equal(s10.status, 'in_service');
  const s20 = core.state(vOpen, ts('16:20:00'), { config, snapshotAt: AT_1639 });
  assert.notEqual(s20.zone, 'registration');
});

// 4. ER >20m stays in ER (including when has_rx=true for ER meds!)
test('ER >20m stays in ER up to 180m/240m even with has_rx=true and never teleports to screening', () => {
  const vEr = makeVisit({
    id: 'v-er',
    main_dep: '030',
    cur_dep: '030',
    cur_time: ts('15:00:00'),
    opened: ts('15:00:00'),
    er: true,
    er_enter_at: ts('15:02:00'),
    er_observe: true,
    er_finish_at: null,
    er_events: [{ at: ts('15:02:00'), finish_at: null, observe: true }],
  });
  // At 16:39 (99m later): MUST remain in ER
  const s1 = core.state(vEr, AT_1639, { config, snapshotAt: AT_1639 });
  assert.equal(s1.zone, 'er');
  assert.equal(s1.status, 'in_service');
  assert.equal(s1.wait, null);

  // Active ER visit with ER meds ordered (has_rx=true, cur_dep not 030, er_finish_at=null) MUST STILL stay in ER!
  const vErRx = makeVisit({
    id: 'v-er-rx',
    main_dep: '030',
    cur_dep: '006',
    cur_time: null,
    opened: ts('15:30:00'),
    er: true,
    er_enter_at: ts('15:32:00'),
    has_rx: true,
    er_finish_at: null,
  });
  const s2 = core.state(vErRx, AT_1639, { config, snapshotAt: AT_1639 });
  assert.equal(s2.zone, 'er');
  assert.equal(s2.status, 'in_service');
});

// 5. 017 X-ray routed to xray (NOT lab)
test('017 X-ray orders and department route to xray zone (not lab)', () => {
  assert.equal(core.zoneFor('017', config), 'xray');
  assert.equal(core.zoneFor('001', config), 'lab');

  const vXrayWait = makeVisit({
    id: 'v-xray-wait',
    opened: ts('16:00:00'),
    cur_dep: '017',
    cur_time: ts('16:20:00'),
    xray_orders: [{ order_at: ts('16:20:00'), begin_at: null, report_at: null }],
  });
  const sw = core.state(vXrayWait, ts('16:30:00'), { config, snapshotAt: AT_1639 });
  assert.equal(sw.zone, 'xray');
  assert.equal(sw.phase, 'xray_wait');
  assert.equal(sw.wait, 10);

  const vXraySvc = makeVisit({
    id: 'v-xray-svc',
    opened: ts('16:00:00'),
    cur_dep: '017',
    cur_time: ts('16:20:00'),
    xray_orders: [{ order_at: ts('16:20:00'), begin_at: ts('16:28:00'), report_at: null }],
  });
  const ss = core.state(vXraySvc, ts('16:35:00'), { config, snapshotAt: AT_1639 });
  assert.equal(ss.zone, 'xray');
  assert.equal(ss.status, 'in_service');
});

// 6. One-Stop clinics (005 thai_med, 016 rehab, 012 pp, 029 anc, 028 tb, 047 psych, 011 dental)
test('One-Stop clinics 005/016/012/029/028/047/011 route to own zones and exit cleanly without leaking to doctor/finance', () => {
  const cases = [
    ['005', 'thai_med', 'thai_med_done_at', { service6: ts('16:10:00') }],
    ['016', 'rehab', 'rehab_done_at', { service9: ts('16:10:00') }],
    ['012', 'pp', 'pp_done_at', {}],
    ['029', 'anc', 'anc_done_at', {}],
    ['028', 'tb', 'tb_done_at', {}],
    ['047', 'psych', 'psych_done_at', {}],
    ['011', 'dental', 'dental_done_at', { service10: ts('16:10:00') }],
  ];
  for (const [dep, expectedZone, doneKey, extraTimes] of cases) {
    // Active waiting in own zone
    const vActive = makeVisit({
      id: `v-os-${dep}`,
      main_dep: dep,
      cur_dep: dep,
      cur_time: ts('16:25:00'),
      opened: ts('16:20:00'),
    });
    const sa = core.state(vActive, ts('16:35:00'), { config, snapshotAt: AT_1639 });
    assert.equal(sa.zone, expectedZone, `dep ${dep} routes to ${expectedZone}`);
    assert.equal(sa.status, 'waiting');

    // Completed One-Stop (with service6 on 005!) -> exits cleanly after 3m, NOT sent to finance_wait
    const vDone = makeVisit({
      id: `v-os-done-${dep}`,
      main_dep: dep,
      cur_dep: dep,
      cur_time: ts('16:00:00'),
      opened: ts('16:00:00'),
      times: { ...makeVisit().times, ...extraTimes },
      service_time: { ...makeVisit().service_time, ...extraTimes },
      completion: { ...emptyCompletion(), [doneKey]: ts('16:10:00') },
    });
    const sd = core.state(vDone, ts('16:15:00'), { config, snapshotAt: AT_1639 });
    assert.equal(sd.status, 'returned_home', `dep ${dep} exits after 3m`);
    assert.equal(sd.exit.time, ts('16:10:00'));
  }
});

// 7. service5=Rx Entry 010, service6=Finance 007, dispensed_at -> returned_home even with late Finance edit
test('dispensed_at returns home even with late Finance edit; service5 routes to pharmacy_wait', () => {
  const vPharmWait = makeVisit({
    id: 'v-rx-wait',
    opened: ts('16:00:00'),
    cur_dep: '010',
    cur_time: ts('16:20:00'),
    has_rx: true,
    times: { ...makeVisit().times, service5: ts('16:20:00'), service6: ts('16:18:00') },
    service_time: { ...makeVisit().service_time, service5: ts('16:20:00'), service6: ts('16:18:00') },
    completion: { ...emptyCompletion(), doctor_done_at: ts('16:15:00'), finance_done_at: ts('16:18:00'), rx_entry_at: ts('16:20:00') },
  });
  const spw = core.state(vPharmWait, ts('16:30:00'), { config, snapshotAt: AT_1639 });
  assert.equal(spw.zone, 'pharmacy');
  assert.equal(spw.phase, 'pharmacy_wait');
  assert.equal(spw.wait, 10);

  // Dispensed at 10:00 + late Finance edit at 16:30 -> MUST still be returned_home at 10:00!
  const vDisp = makeVisit({
    id: 'v-disp-late-fin',
    opened: ts('09:00:00'),
    cur_dep: '007',
    cur_time: ts('16:30:00'),
    has_rx: true,
    completion: { ...emptyCompletion(), dispensed_at: ts('10:00:00'), finance_done_at: ts('16:30:00') },
  });
  const sd = core.state(vDisp, AT_1639, { config, snapshotAt: AT_1639 });
  assert.equal(sd.status, 'returned_home');
  assert.equal(sd.exit.time, ts('10:00:00'));
});

// 8. finance_done_at with no Rx -> exiting during 0..179s, returned_home after 180s
test('finance_done_at with no Rx transitions to exiting (0..179s) then returned_home (>=180s)', () => {
  const vFin = makeVisit({
    id: 'v-fin-norx',
    opened: ts('16:00:00'),
    cur_dep: '007',
    cur_time: ts('16:25:00'),
    has_rx: false,
    completion: { ...emptyCompletion(), doctor_done_at: ts('16:20:00'), finance_done_at: ts('16:25:00') },
  });
  const grace = core.state(vFin, ts('16:27:00'), { config, snapshotAt: AT_1639 });
  assert.equal(grace.zone, 'finance');
  assert.equal(grace.status, 'exiting');
  assert.equal(grace.exit, null);

  // Snapshot MUST NOT count exiting visits as occupying Finance (prevents "การเงิน · 1" with 0 waiting / 0 in_service)
  const snapGrace = core.snapshot(
    { config, snapshot_at: ts('16:27:00'), visits: [vFin], pcu: [], satellite: [] },
    ts('16:27:00')
  );
  const finZone = snapGrace.zones.find((z) => z.id === 'finance');
  assert.equal(finZone.count, 0);
  assert.equal(finZone.waiting, 0);
  assert.equal(finZone.in_service, 0);
  assert.equal(snapGrace.active, 0);
  assert.equal(snapGrace.returned, 1);

  const gone = core.state(vFin, ts('16:28:00'), { config, snapshotAt: AT_1639 });
  assert.equal(gone.status, 'returned_home');
  assert.equal(gone.exit.time, ts('16:25:00'));
});

// 9. #hfReport returns non-zero real intervals from ovst_service_time / lab / xray / service5-7
test('report() & intervals() compute real non-zero intervals and exclude ER/dental', () => {
  const vFull = makeVisit({
    id: 'v-full',
    opened: ts('08:00:00'),
    cur_dep: '046',
    cur_time: ts('09:30:00'),
    has_rx: true,
    service_spans: [
      { id: 1, dep: '006', zone: 'registration', type_code: 'OPD-NEW-VISIT', begin_at: ts('08:00:00'), end_at: ts('08:02:00'), effective_end_at: ts('08:02:00'), service_seconds: 120, in_progress: false },
      { id: 2, dep: '031', zone: 'screening', type_code: 'OPD-SCREEN', begin_at: ts('08:12:00'), end_at: ts('08:17:00'), effective_end_at: ts('08:17:00'), service_seconds: 300, in_progress: false },
      { id: 3, dep: '009', zone: 'doctor', type_code: 'OPD-DOCTOR', begin_at: ts('08:42:00'), end_at: ts('08:52:00'), effective_end_at: ts('08:52:00'), service_seconds: 600, in_progress: false },
      { id: 4, dep: '007', zone: 'finance', type_code: 'OPD-FINANCE', begin_at: ts('08:57:00'), end_at: ts('09:00:00'), effective_end_at: ts('09:00:00'), service_seconds: 180, in_progress: false },
      { id: 5, dep: '010', zone: 'pharmacy', type_code: 'OPD-RX-ENTRY', begin_at: ts('09:02:00'), end_at: ts('09:04:00'), effective_end_at: ts('09:04:00'), service_seconds: 120, in_progress: false },
      { id: 6, dep: '010', zone: 'pharmacy', type_code: 'OPD-RX-DISPENSE', begin_at: ts('09:16:00'), end_at: ts('09:18:00'), effective_end_at: ts('09:18:00'), service_seconds: 120, in_progress: false },
    ],
    lab_orders: [{ order_at: ts('08:18:00'), receive_at: ts('08:28:00'), report_at: ts('08:40:00'), items: 4, pre_ordered: false }],
    xray_orders: [{ order_at: ts('08:20:00'), begin_at: ts('08:30:00'), report_at: ts('08:38:00') }],
    completion: {
      ...emptyCompletion(),
      reg_done_at: ts('08:02:00'),
      screen_done_at: ts('08:17:00'),
      doctor_done_at: ts('08:52:00'),
      finance_done_at: ts('09:00:00'),
      rx_entry_at: ts('09:04:00'),
      dispensed_at: ts('09:18:00'),
      xray_done_at: ts('08:38:00'),
    },
  });

  const payload = {
    visits: [vFull],
    pcu: [],
    satellite: [],
    cohorts: { satellite_rphst: 0, admitted_today: 0, home_delivery_rx: 0 },
    departments: { '009': 'ห้องตรวจแพทย์' },
    snapshot_at: AT_1639,
    date: '2026-12-21',
    config,
  };
  const rep = core.report(payload);
  assert.equal(rep.summary.visits, 1);
  assert.equal(rep.summary.screening.median, 10); // 08:02 -> 08:12
  assert.equal(rep.summary.doctor.median, 25);    // 08:17 -> 08:42
  assert.equal(rep.summary.finance.median, 5);    // 08:52 -> 08:57
  assert.equal(rep.summary.pharmacy.median, 14);  // 09:04 -> 09:18
  assert.equal(rep.summary.lab.median, 10);       // 08:18 -> 08:28
  assert.equal(rep.summary.xray.median, 10);      // 08:20 -> 08:30
  assert.ok(rep.summary.total.median > 0);
  assert.equal(rep.summary.hospital.median, 90);  // 08:00 -> 09:30 (confirmed cur_dep=046 exit)

  // Without cur_dep=046, dispensed_at (09:18) is the confirmed exit -> 78 min
  const vDispOnly = { ...vFull, id: 'v-disp-only', cur_dep: '010', cur_time: ts('09:18:00') };
  const rep2 = core.report({ ...payload, visits: [vDispOnly] });
  assert.equal(rep2.summary.hospital.median, 78);
});

// 10. Live vs Replay parity + satellite single-counting + bottleneck KPI + flows + active-only lab_pending
test('Live vs Replay 100% parity, satellite single-count, bottleneck KPI, flows, and active-only lab_pending', () => {
  const vActiveLab = makeVisit({
    id: 'v-act-lab',
    opened: ts('16:00:00'),
    cur_dep: '031',
    cur_time: ts('16:10:00'),
    service_spans: [
      { id: 1, dep: '006', zone: 'registration', type_code: 'OPD-NEW-VISIT', begin_at: ts('16:00:00'), end_at: ts('16:02:00'), effective_end_at: ts('16:02:00'), service_seconds: 120, in_progress: false },
      { id: 2, dep: '031', zone: 'screening', type_code: 'OPD-SCREEN', begin_at: ts('16:05:00'), end_at: ts('16:10:00'), effective_end_at: ts('16:10:00'), service_seconds: 300, in_progress: false },
    ],
    completion: { ...emptyCompletion(), reg_done_at: ts('16:02:00'), screen_done_at: ts('16:10:00') },
    lab_orders: [{ order_at: ts('16:12:00'), receive_at: null, report_at: null, items: 5, pre_ordered: false }],
  });
  const vReturnedLab = makeVisit({
    id: 'v-ret-lab',
    opened: ts('08:00:00'),
    cur_dep: '046',
    cur_time: ts('09:00:00'),
    has_rx: true,
    completion: { ...emptyCompletion(), dispensed_at: ts('09:00:00') },
    // Unreported lab on a returned patient must NOT inflate active lab_pending!
    lab_orders: [{ order_at: ts('08:15:00'), receive_at: null, report_at: null, items: 99, pre_ordered: false }],
  });
  const vLocked = makeVisit({
    id: 'v-locked',
    opened: ts('15:00:00'),
    cur_dep: '009',
    cur_time: ts('15:15:00'),
    rights_locked: true,
    pttype_locked: true,
    locked_at: ts('15:40:00'),
  });

  const payload = {
    visits: [vActiveLab, vReturnedLab, vLocked],
    pcu: [{ opened: ts('09:00:00'), main_dep: '014' }],
    satellite: [
      { opened: ts('08:10:00'), main_dep: '053' },
      { opened: ts('10:00:00'), main_dep: '031' },
    ],
    excluded_counts: { satellite_rphst: 2, pcu: 1, satellite_legacy: 0 },
    cohorts: { satellite_rphst: 2, admitted_today: 0, home_delivery_rx: 0 },
    departments: { '009': 'ห้องตรวจแพทย์' },
    snapshot_at: AT_1639,
    date: '2026-12-21',
    config,
  };

  // Live vs Replay parity at identical timestamp (16:39)
  const snapLive = core.snapshot(payload, AT_1639, {}, false);
  const snapReplay = core.snapshot(payload, AT_1639, {}, true);
  assert.equal(snapLive.active, snapReplay.active);
  assert.equal(snapLive.returned, snapReplay.returned);
  assert.equal(snapLive.median_wait, snapReplay.median_wait);
  assert.equal(snapLive.satellite, snapReplay.satellite);
  assert.deepEqual(
    snapLive.states.map((s) => [s.id, s.zone, s.status, s.exit?.time ?? null]),
    snapReplay.states.map((s) => [s.id, s.zone, s.status, s.exit?.time ?? null])
  );

  // Satellite MUST NOT double-count (2 visits in data.satellite + satellite_rphst=2 -> total 2, NOT 4!)
  assert.equal(snapLive.satellite, 2, 'satellite count must be 2 (never double-counted to 4)');

  // Early Replay at 09:00 must only see satellite visits opened <= 09:00 (1 visit, NOT 3!)
  const snapEarly = core.snapshot(payload, ts('09:00:00'), {}, true);
  assert.equal(snapEarly.satellite, 1, 'Replay at 09:00 sees only 1 satellite visit opened <= 09:00');

  // Active-only lab_pending (only vActiveLab's 1 order / 5 items, NOT vReturnedLab's 99 items!)
  const labZone = snapLive.zones.find((z) => z.id === 'lab');
  assert.equal(labZone.lab_pending, 1);
  assert.equal(labZone.lab_pending_items, 5);

  // Bottleneck KPI identifies occupied zone and flows are computed
  assert.ok(snapLive.bottleneck !== null);
  assert.ok(snapLive.flows.some((f) => f.from === 'registration' && f.to === 'screening'));
});

// 11. Dynamic journey steps & truthful .complete
test('journey() builds dynamic clinical steps matching patient actual path', () => {
  const v = makeVisit({
    id: 'v-journey',
    opened: ts('16:00:00'),
    cur_dep: '009',
    cur_time: ts('16:15:00'),
    has_rx: false,
    service_spans: [
      { id: 1, dep: '006', zone: 'registration', type_code: 'OPD-NEW-VISIT', begin_at: ts('16:00:00'), end_at: ts('16:02:00'), effective_end_at: ts('16:02:00'), service_seconds: 120, in_progress: false },
      { id: 2, dep: '031', zone: 'screening', type_code: 'OPD-SCREEN', begin_at: ts('16:05:00'), end_at: ts('16:10:00'), effective_end_at: ts('16:10:00'), service_seconds: 300, in_progress: false },
    ],
    completion: { ...emptyCompletion(), reg_done_at: ts('16:02:00'), screen_done_at: ts('16:10:00') },
  });
  const st = core.state(v, ts('16:20:00'), { config, snapshotAt: AT_1639 });
  const j = core.journey(v, ts('16:20:00'), config, st);
  const stepZones = j.steps.map((s) => s.zone);
  assert.deepEqual(stepZones, ['registration', 'screening', 'doctor', 'finance', 'home']);
  assert.equal(j.steps.find((s) => s.zone === 'screening').complete, true);
  assert.equal(j.steps.find((s) => s.zone === 'doctor').current, true);
  assert.equal(j.steps.find((s) => s.zone === 'doctor').complete, false);
});

// 12. Forensic 100% accuracy guards
test('Forensic 100% accuracy: closed opd_dep_queue F/C ignored, 021 unmapped clinic never leaks to doctor, post-doctor no-Rx exits after 5m, ER in-clinic rx_operator does not push to pharmacy', () => {
  // 1. opd_dep_queue with tx_status='F' (finished) and null finished_at MUST NOT yank patient back into ER
  const vClosedQ = makeVisit({
    id: 'v-closed-q',
    opened: ts('15:00:00'),
    main_dep: '031',
    cur_dep: '031',
    completion: { ...emptyCompletion(), screen_done_at: ts('15:10:00') },
    queues: [{ department_code: '030', queued_at: ts('15:15:00'), accepted_at: null, finished_at: null, status: 'F' }],
  });
  const sq = core.state(vClosedQ, ts('15:20:00'), { config, snapshotAt: AT_1639 });
  assert.equal(sq.zone, 'doctor', 'Closed opd_dep_queue (status F) must NOT overwrite zone to ER');

  // 2. Unmapped clinic 021 (other_clinic_done_at) MUST NOT leak into doctor_wait or screening
  const v021 = makeVisit({
    id: 'v-021-counseling',
    opened: ts('15:00:00'),
    main_dep: '021',
    cur_dep: '021',
    completion: { ...emptyCompletion(), other_clinic_done_at: ts('15:20:00') },
  });
  const s021 = core.state(v021, ts('15:25:00'), { config, snapshotAt: AT_1639 });
  assert.equal(s021.status, 'returned_home', 'Completed 021 counseling clinic exits cleanly');

  // 3. Post-doctor with NO Rx and cur_dep != 007 MUST NOT sit in Finance for 20m (exits after 5m)
  const vDocNoRx = makeVisit({
    id: 'v-doc-norx',
    opened: ts('15:00:00'),
    main_dep: '031',
    cur_dep: '009',
    has_rx: false,
    completion: { ...emptyCompletion(), doctor_done_at: ts('15:30:00') },
  });
  const sDocNoRx = core.state(vDocNoRx, ts('15:36:00'), { config, snapshotAt: AT_1639 });
  assert.equal(sDocNoRx.status, 'returned_home', 'Doctor done with no Rx and not sent to 007 exits after 5m');

  // 4. ER finished with bare rx_operator (in-clinic injection, no 010 pharmacy entry/cur_dep) MUST NOT pile up in Pharmacy
  const vErInj = makeVisit({
    id: 'v-er-inj',
    opened: ts('15:00:00'),
    main_dep: '030',
    cur_dep: '030',
    er: true,
    er_finish_at: ts('15:40:00'),
    has_rx: true,
    completion: { ...emptyCompletion(), er_done_at: ts('15:40:00') },
  });
  const sErInj = core.state(vErInj, ts('15:45:00'), { config, snapshotAt: AT_1639 });
  assert.equal(sErInj.status, 'returned_home', 'ER finished with only in-clinic rx_operator does not falsely wait in Pharmacy');
});

// 13. Maewong Hospital 18:24 exact live ovstost + cur_dep 100% ground-truth verification
test('Live mode matches ovst.ovstost + ovst.cur_dep 1-to-1 (only ovstost=00 stays active at cur_dep; 99/95/97/64/62 exit cleanly)', () => {
  const AT_1824 = ts('18:24:00');
  const visits = [
    // Active ER patients (ovstost = '00', cur_dep = '030') -> MUST stay in ER (even if opened 4h ago)
    makeVisit({ id: 'er-active-1', opened: ts('14:00:00'), main_dep: '030', cur_dep: '030', cur_time: ts('14:05:00'), ovstost: '00', er: true }),
    makeVisit({ id: 'er-active-2', opened: ts('17:50:00'), main_dep: '030', cur_dep: '030', cur_time: ts('17:55:00'), ovstost: '00', er: true }),
    // Discharged ER patients whose cur_dep stayed at 030 (ovstost = '64', '99') -> MUST exit!
    makeVisit({ id: 'er-done-64', opened: ts('16:00:00'), main_dep: '030', cur_dep: '030', cur_time: ts('16:10:00'), ovstost: '64', ovstost_name: 'ส่งต่อ', er: true }),
    makeVisit({ id: 'er-done-99', opened: ts('17:00:00'), main_dep: '030', cur_dep: '030', cur_time: ts('17:10:00'), ovstost: '99', ovstost_name: 'กลับบ้าน', er: true }),
    // Discharged Finance patients whose cur_dep stayed at 007 (ovstost = '99', '95') -> MUST exit!
    makeVisit({ id: 'fin-done-99', opened: ts('16:00:00'), main_dep: '031', cur_dep: '007', cur_time: ts('18:10:00'), ovstost: '99' }),
    makeVisit({ id: 'fin-done-95', opened: ts('16:30:00'), main_dep: '031', cur_dep: '007', cur_time: ts('18:15:00'), ovstost: '95' }),
    // Cancelled/no-show Registration patients whose cur_dep stayed at 006 (ovstost = '97') -> MUST exit!
    makeVisit({ id: 'reg-done-97', opened: ts('17:00:00'), main_dep: '006', cur_dep: '006', cur_time: ts('17:01:00'), ovstost: '97' }),
    // Home exit (cur_dep = '046', ovstost = '99') -> MUST exit!
    makeVisit({ id: 'home-46', opened: ts('10:00:00'), main_dep: '031', cur_dep: '046', cur_time: ts('11:00:00'), ovstost: '99' }),
    // Active OPD patient currently at Doctor room (ovstost = '00', cur_dep = '009') -> MUST show in Doctor!
    makeVisit({ id: 'doc-active', opened: ts('17:40:00'), main_dep: '031', cur_dep: '009', cur_time: ts('18:04:00'), ovstost: '00' }),
  ];

  const snap = core.snapshot(
    { config, snapshot_at: AT_1824, visits, pcu: [], satellite: [] },
    AT_1824,
    {},
    false
  );
  const countOf = (id) => snap.zones.find((z) => z.id === id)?.count ?? -1;
  assert.equal(countOf('er'), 2, 'ER count = 2 (only ovstost=00)');
  assert.equal(countOf('doctor'), 1, 'Doctor count = 1 (ovstost=00 at cur_dep=009)');
  assert.equal(countOf('finance'), 0, 'Finance count = 0 (ovstost 99/95 excluded)');
  assert.equal(countOf('registration'), 0, 'Registration count = 0 (ovstost 97 excluded)');
  assert.equal(snap.active, 3, 'Total active = 3');
  assert.equal(snap.returned, 6, 'Total returned = 6');

  const docState = snap.states.find((s) => s.id === 'doc-active');
  assert.equal(docState.basis, 'ovst.cur_dep');
  assert.equal(docState.wait, 20, 'Wait time in cur_dep = 18:24 - 18:04 = 20 min');
});

// 14. Repeated 30s live polls keep zone/status stable (no flicker -> no unnecessary avatar re-walk)
test('Repeated 30s live polls with identical ovstost + cur_dep produce zero zone/status flicker', () => {
  const baseVisits = [
    makeVisit({ id: 'poll-er', opened: ts('14:00:00'), main_dep: '030', cur_dep: '030', cur_time: ts('14:05:00'), ovstost: '00', er: true }),
    makeVisit({ id: 'poll-doc', opened: ts('17:40:00'), main_dep: '031', cur_dep: '009', cur_time: ts('18:04:00'), ovstost: '00' }),
    makeVisit({ id: 'poll-rx', opened: ts('17:10:00'), main_dep: '031', cur_dep: '010', cur_time: ts('18:10:00'), ovstost: '00', has_rx: true }),
    makeVisit({ id: 'poll-done', opened: ts('16:00:00'), main_dep: '031', cur_dep: '046', cur_time: ts('16:40:00'), ovstost: '99' }),
  ];
  const snap1 = core.snapshot({ config, snapshot_at: ts('18:24:00'), visits: baseVisits, pcu: [], satellite: [] }, ts('18:24:00'), {}, false);
  const snap2 = core.snapshot({ config, snapshot_at: ts('18:24:30'), visits: baseVisits.slice().reverse(), pcu: [], satellite: [] }, ts('18:24:30'), {}, false);
  const mapOf = (s) => new Map(s.states.map((st) => [st.id, `${st.zone}:${st.status}:${st.exit?.kind ?? ''}`]));
  const m1 = mapOf(snap1);
  const m2 = mapOf(snap2);
  assert.equal(m1.size, m2.size);
  for (const [id, key] of m1) {
    assert.equal(m2.get(id), key, `Visit ${id} flickered across 30s poll: ${key} -> ${m2.get(id)}`);
  }
});

// 15. Maewong Hospital 11:30 AM real ovstost lookup verification (64=รอตรวจ, 62=ตรวจรักษาที่แผนก, 63=ER, 98=รอรับยา, 00=รอผลตรวจ, 95/99=exited)
test('Live mode honors real Maewong ovstost codes (64/62/63/98/00 active; 95/99 exited)', () => {
  const AT_1130 = ts('11:30:00');
  const visits = [
    makeVisit({ id: 'doc-wait-64', opened: ts('10:00:00'), main_dep: '031', cur_dep: '009', cur_time: ts('11:00:00'), ovstost: '64', ovstost_name: 'รอตรวจ' }),
    makeVisit({ id: 'doc-rx-98', opened: ts('10:00:00'), main_dep: '031', cur_dep: '009', cur_time: ts('11:10:00'), ovstost: '98', ovstost_name: 'รอรับยา' }),
    makeVisit({ id: 'rx-wait-98', opened: ts('10:00:00'), main_dep: '031', cur_dep: '010', cur_time: ts('11:15:00'), ovstost: '98', ovstost_name: 'รอรับยา' }),
    makeVisit({ id: 'er-wait-64', opened: ts('11:00:00'), main_dep: '030', cur_dep: '030', cur_time: ts('11:05:00'), ovstost: '64', ovstost_name: 'รอตรวจ', er: true }),
    makeVisit({ id: 'er-tx-63', opened: ts('10:30:00'), main_dep: '030', cur_dep: '030', cur_time: ts('10:40:00'), ovstost: '63', ovstost_name: 'ตรวจรักษาที่ห้อง ER', er: true }),
    makeVisit({ id: 'rehab-tx-62', opened: ts('10:30:00'), main_dep: '016', cur_dep: '016', cur_time: ts('10:45:00'), ovstost: '62', ovstost_name: 'ตรวจรักษาที่แผนก' }),
    makeVisit({ id: 'dm-lab-00', opened: ts('09:00:00'), main_dep: '038', cur_dep: '038', cur_time: ts('09:30:00'), ovstost: '00', ovstost_name: 'รอผลตรวจ' }),
    makeVisit({ id: 'fin-done-95', opened: ts('09:00:00'), main_dep: '031', cur_dep: '007', cur_time: ts('10:30:00'), ovstost: '95', ovstost_name: 'รับยาแล้ว' }),
    makeVisit({ id: 'home-done-99', opened: ts('09:00:00'), main_dep: '031', cur_dep: '046', cur_time: ts('10:30:00'), ovstost: '99', ovstost_name: 'ตรวจแล้ว' }),
  ];

  const snap = core.snapshot(
    { config, snapshot_at: AT_1130, visits, pcu: [], satellite: [] },
    AT_1130,
    {},
    false
  );
  const countOf = (id) => snap.zones.find((z) => z.id === id)?.count ?? -1;
  assert.equal(countOf('doctor'), 1, 'Doctor = 1 (ovstost 64 รอตรวจ)');
  assert.equal(countOf('pharmacy'), 2, 'Pharmacy = 2 (both ovstost 98 รอรับยา, including cur_dep=009)');
  assert.equal(countOf('er'), 2, 'ER = 2 (ovstost 64 + 63)');
  assert.equal(countOf('rehab'), 1, 'Rehab = 1 (ovstost 62)');
  assert.equal(countOf('screening'), 1, 'Screening/DM = 1 (ovstost 00)');
  assert.equal(countOf('finance'), 0, 'Finance = 0 (ovstost 95 exited)');
  assert.equal(snap.active, 7, 'Total active = 7');
  assert.equal(snap.returned, 2, 'Total returned = 2');

  assert.equal(snap.states.find((s) => s.id === 'er-tx-63').status, 'in_service', 'ovstost 63 = in_service');
  assert.equal(snap.states.find((s) => s.id === 'rehab-tx-62').status, 'in_service', 'ovstost 62 = in_service');
  assert.equal(snap.states.find((s) => s.id === 'doc-rx-98').zone, 'pharmacy', 'ovstost 98 at 009 routes to pharmacy');
});

console.log(`PASS: All ${passed} HospitalFlowCore regression test suites passed.`);
