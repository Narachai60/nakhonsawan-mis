import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { pathToFileURL, fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const __dirname = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(__dirname, '../..');
const esbuild = require(path.join(repoRoot, 'developer/3d/node_modules/esbuild'));
const THREE = await import(pathToFileURL(path.join(repoRoot, 'developer/3d/node_modules/three/build/three.module.js')).href);

// --- Lightweight DOM & WebGL Mock (runs real Three.js math + VisitHospitalMap) ---
function createFakeClassList(el) {
  const set = new Set();
  const syncFromStr = () => {
    set.clear();
    for (const c of String(el._className || '').split(/\s+/).filter(Boolean)) set.add(c);
  };
  const syncToStr = () => { el._className = [...set].join(' '); };
  return {
    add(...names) { names.forEach(n => n && set.add(n)); syncToStr(); },
    remove(...names) { names.forEach(n => set.delete(n)); syncToStr(); },
    contains(name) { syncFromStr(); return set.has(name); },
    toggle(name, force) {
      syncFromStr();
      const on = force !== undefined ? Boolean(force) : !set.has(name);
      if (on) set.add(name); else set.delete(name);
      syncToStr();
      return on;
    },
  };
}

function createFakeElement(tag = 'div') {
  const el = {
    tagName: tag.toUpperCase(),
    _className: '',
    textContent: '',
    title: '',
    hidden: false,
    type: '',
    dataset: {},
    style: { setProperty(k, v) { this[k] = v; } },
    attributes: new Map(),
    listeners: new Map(),
    children: [],
    parentElement: null,
    clientWidth: 1280,
    clientHeight: 720,
    offsetWidth: 96,
    offsetHeight: 28,
    width: 0,
    height: 0,
    get className() { return this._className; },
    set className(v) { this._className = String(v || ''); },
    setAttribute(k, v) { this.attributes.set(k, String(v)); },
    getAttribute(k) { return this.attributes.get(k) ?? null; },
    addEventListener(type, fn) {
      if (!this.listeners.has(type)) this.listeners.set(type, []);
      this.listeners.get(type).push(fn);
    },
    removeEventListener(type, fn) {
      const list = this.listeners.get(type);
      if (!list) return;
      const i = list.indexOf(fn);
      if (i >= 0) list.splice(i, 1);
    },
    append(...nodes) {
      for (const n of nodes) {
        if (!n) continue;
        n.parentElement = this;
        this.children.push(n);
      }
    },
    appendChild(n) { this.append(n); return n; },
    replaceChildren(...nodes) {
      this.children.forEach(c => { c.parentElement = null; });
      this.children = [];
      this.append(...nodes);
    },
    remove() {
      if (this.parentElement) {
        const i = this.parentElement.children.indexOf(this);
        if (i >= 0) this.parentElement.children.splice(i, 1);
        this.parentElement = null;
      }
    },
    setPointerCapture() {},
    getBoundingClientRect() { return { left: 0, top: 0, width: this.clientWidth, height: this.clientHeight }; },
    getContext() {
      return {
        font: '',
        fillStyle: '',
        textAlign: '',
        fillRect() {},
        fillText() {},
        measureText: (t) => ({ width: String(t || '').length * 7 }),
        createRadialGradient: () => ({ addColorStop() {} }),
      };
    },
  };
  el.classList = createFakeClassList(el);
  return el;
}

class FakeWebGLRenderer {
  constructor() {
    this.domElement = createFakeElement('canvas');
    this.shadowMap = { enabled: false, type: 0 };
    this.capabilities = { getMaxAnisotropy: () => 4 };
    this.outputColorSpace = '';
    this.renderCount = 0;
    this.disposed = false;
  }
  setPixelRatio() {}
  setSize() {}
  render() { this.renderCount++; }
  forceContextLoss() {}
  dispose() { this.disposed = true; }
}

const fakeDoc = {
  hidden: false,
  createElement: (tag) => createFakeElement(tag),
  addEventListener() {},
  removeEventListener() {},
};
const fakeWin = {
  devicePixelRatio: 1,
  matchMedia: () => ({ matches: false, addEventListener() {}, removeEventListener() {} }),
  addEventListener() {},
  removeEventListener() {},
};
globalThis.document = fakeDoc;
globalThis.window = fakeWin;
globalThis.devicePixelRatio = 1;
globalThis.requestAnimationFrame = () => 1;
globalThis.cancelAnimationFrame = () => {};
globalThis.ResizeObserver = class { observe() {} disconnect() {} };
globalThis.IntersectionObserver = class { constructor(cb) { this.cb = cb; } observe() {} disconnect() {} };

// --- Bundle visit-hospital.js + campus-environment.js in a temp file with FakeWebGLRenderer ---
const threeShimPath = path.join(os.tmpdir(), `mis-three-shim-${process.pid}.mjs`);
const bundleTmpPath = path.join(os.tmpdir(), `mis-visit-bundle-${process.pid}.mjs`);
const realThreePath = path.join(repoRoot, 'developer/3d/node_modules/three/build/three.module.js').replace(/\\/g, '/');

fs.writeFileSync(
  threeShimPath,
  `export * from '${realThreePath}';\nexport const WebGLRenderer = globalThis.__FakeWebGLRenderer;\n`,
  'utf8'
);
globalThis.__FakeWebGLRenderer = FakeWebGLRenderer;

await esbuild.build({
  entryPoints: [path.join(repoRoot, 'developer/3d/visit-hospital.js')],
  bundle: true,
  format: 'esm',
  target: ['es2020'],
  outfile: bundleTmpPath,
  plugins: [
    {
      name: 'mock-webgl',
      setup(build) {
        build.onResolve({ filter: /^three$/ }, () => ({ path: threeShimPath }));
      },
    },
  ],
});

const { VisitHospitalMap } = await import(pathToFileURL(bundleTmpPath).href);
const campusMod = await import(pathToFileURL(path.join(repoRoot, 'developer/3d/campus-environment.js')).href);
const { buildCampusEnvironment, createCampusMarkerHelper } = campusMod;

try {
  let passed = 0;
  const failures = [];
  function test(name, fn) {
    try {
      fn();
      passed++;
      console.log(`  PASS: ${name}`);
    } catch (err) {
      failures.push({ name, err });
      console.error(`  FAIL: ${name}\n    -> ${err.message}`);
    }
  }

  // Helper: parse simple geometry checks
  function segIntersectsRect(a, b, r) {
    if (!r) return false;
    // Sample along segment plus endpoint checks (conservative check for pond avoidance)
    const steps = 20;
    for (let i = 0; i <= steps; i++) {
      const t = i / steps;
      const x = a.x + (b.x - a.x) * t;
      const z = a.z + (b.z - a.z) * t;
      if (x > r.minX + 0.1 && x < r.maxX - 0.1 && z > r.minZ + 0.1 && z < r.maxZ - 0.1) return true;
    }
    return false;
  }

  function makeFullRooms(overrides = {}) {
    const base = [
      { code: '006', zone: 'registration', name: 'เวชระเบียน', count: 3, waiting: 2, inService: 1, capacity: 20, building: 'admin', densityLevel: 'low' },
      { code: '031', zone: 'screening', name: 'ซักประวัติ', count: 4, waiting: 3, inService: 1, capacity: 30, building: 'admin', densityLevel: 'low' },
      { code: '009', zone: 'doctor', name: 'ห้องตรวจแพทย์', count: 6, waiting: 4, inService: 2, capacity: 40, building: 'admin', densityLevel: 'medium' },
      { code: '001', zone: 'lab', name: 'ห้องแล็บ', count: 2, waiting: 1, inService: 1, capacity: 20, building: 'admin', densityLevel: 'low' },
      { code: '017', zone: 'xray', name: 'ห้องรังสี (X-Ray)', count: 1, waiting: 1, inService: 0, capacity: 15, building: 'admin', densityLevel: 'low' },
      { code: '007', zone: 'finance', name: 'ห้องการเงิน', count: 2, waiting: 1, inService: 1, capacity: 40, building: 'admin', densityLevel: 'low' },
      { code: '010', zone: 'pharmacy', name: 'ห้องยา', count: 5, waiting: 3, inService: 2, capacity: 40, building: 'admin', densityLevel: 'medium' },
      { code: '030', zone: 'er', name: 'ห้องฉุกเฉิน', count: 2, waiting: 0, inService: 2, capacity: 12, building: 'admin', densityLevel: 'low' },
      { code: '005', zone: 'thai_med', name: 'แพทย์แผนไทย', count: 2, waiting: 1, inService: 1, capacity: 12, building: 'thai', densityLevel: 'low' },
      { code: '016', zone: 'rehab', name: 'กายภาพบำบัด', count: 2, waiting: 1, inService: 1, capacity: 12, building: 'rehab', densityLevel: 'low' },
      { code: '012', zone: 'pp', name: 'ส่งเสริมสุขภาพ', count: 2, waiting: 2, inService: 0, capacity: 15, building: 'anniversary', densityLevel: 'low' },
      { code: '047', zone: 'psych', name: 'คลินิกจิตเวช', count: 1, waiting: 1, inService: 0, capacity: 12, building: 'anniversary', densityLevel: 'low' },
      {
        code: 'IPD', zone: 'ward_IPD', name: 'หอผู้ป่วยใน (1-24)', kind: 'ward', isIpd: true, count: 2, occupied: 2, capacity: 4,
        beds: [
          { id: 'b1', label: '1', outside: false, occupancy: 'occupied' },
          { id: 'b2', label: '2', outside: false, occupancy: 'occupied' },
          { id: 'b3', label: '3', outside: false, occupancy: 'vacant' },
          { id: 'b4', label: '4', outside: false, occupancy: 'vacant' },
        ],
        densityLevel: 'medium',
      },
    ];
    return overrides.filter ? base.filter(overrides.filter) : base;
  }

  function makeFullVisits() {
    return [
      { id: 'v-001', roomCode: '006', zone: 'registration', status: 'waiting', appearance: { sex: 'female', age_group: 'adult' } },
      { id: 'v-002', roomCode: '006', zone: 'registration', status: 'in_service', appearance: { sex: 'male', age_group: 'adult' } },
      { id: 'v-003', roomCode: '031', zone: 'screening', status: 'waiting', appearance: { sex: 'female', age_group: 'senior' } },
      { id: 'v-004', roomCode: '009', zone: 'doctor', status: 'waiting', appearance: { sex: 'male', age_group: 'adult' } },
      { id: 'v-005', roomCode: '009', zone: 'doctor', status: 'waiting', appearance: { sex: 'female', age_group: 'adult' } },
      { id: 'v-006', roomCode: '009', zone: 'doctor', status: 'in_service', appearance: { sex: 'male', age_group: 'senior' } },
      { id: 'v-007', roomCode: '005', zone: 'thai_med', status: 'waiting', appearance: { sex: 'female', age_group: 'adult' } },
      { id: 'v-008', roomCode: '016', zone: 'rehab', status: 'waiting', appearance: { sex: 'male', age_group: 'senior' } },
      { id: 'v-009', roomCode: '012', zone: 'pp', status: 'waiting', appearance: { sex: 'female', age_group: 'child' } },
      { id: 'p-ipd1', roomCode: 'IPD', zone: 'ward_IPD', status: 'inpatient', bed_id: 'b1', bed_label: '1', appearance: { sex: 'male', age_group: 'senior' } },
      { id: 'p-ipd2', roomCode: 'IPD', zone: 'ward_IPD', status: 'inpatient', bed_id: 'b2', bed_label: '2', appearance: { sex: 'female', age_group: 'adult' } },
    ];
  }

  function createMap() {
    const host = createFakeElement('div');
    host.clientWidth = 1280;
    host.clientHeight = 720;
    const map = new VisitHospitalMap(host, { zoneMode: true, paused: false });
    return { map, host };
  }

  // --- TEST 1: Campus Environment details, tags, partial layouts, and zero-leak dispose() ---
  test('buildCampusEnvironment builds Highway 3504, gate, guardhouse, parking, pond, walkways, support buildings and disposes cleanly', () => {
    const group = new THREE.Group();
    const sharedBox = new THREE.BoxGeometry(1, 1, 1);
    const sharedSphere = new THREE.SphereGeometry(1, 8, 6);
    let sharedBoxDisposed = 0;
    let sharedSphereDisposed = 0;
    sharedBox.addEventListener('dispose', () => { sharedBoxDisposed++; });
    sharedSphere.addEventListener('dispose', () => { sharedSphereDisposed++; });

    const tags = [];
    const env = buildCampusEnvironment({
      group,
      box: sharedBox,
      sphere: sharedSphere,
      addTag: (text, x, y, z, cssClass, accent, title) => tags.push({ text, x, y, z, cssClass, accent, title }),
      rects: {
        admin: { cx: 0, bw: 60.8, bd: 36, minX: -30.4, maxX: 30.4, minZ: -18, maxZ: 18, cz: 0, wingZ: 0 },
        ipd: { cx: 64.6, bw: 48, bd: 36, minX: 40.6, maxX: 88.6, minZ: -18, maxZ: 18, cz: 0, wingZ: 0 },
        thai: { cx: -21.3, bw: 18.2, bd: 21, minX: -30.4, maxX: -12.2, minZ: -54.5, maxZ: -33.5, cz: -44, wingZ: -38.3 },
        rehab: { cx: 3.4, bw: 18.2, bd: 21, minX: -5.7, maxX: 12.5, minZ: -54.5, maxZ: -33.5, cz: -44, wingZ: -38.3 },
        anniversary: { cx: -14.2, bw: 32.4, bd: 21, minX: -30.4, maxX: 2.0, minZ: 33.5, maxZ: 54.5, cz: 44, wingZ: 38.3 },
      },
      rooms: [{ x: 0, wingZ: 0, side: -1, isAdmit: false }],
      bounds: { minX: -30.4, maxX: 88.6, minZ: -54.5, maxZ: 54.5, centerX: 29.1, centerZ: 0 },
      corridorHalf: 3.8,
      campusPad: 6,
    });

    const tagTexts = tags.map(t => t.text);
    for (const required of ['ทล. 3504', '→ ทางเข้า', '← ทางออก', 'ป้อมยาม', 'ลานจอดรถหน้าตึก', 'ลานจอดรถล่าง', 'ลานจอดรถกลาง', 'โรงจอดรถ', 'คลังยา', 'จ่ายกลาง', 'โรงครัว', 'ห้อง พขร', 'สระน้ำ']) {
      assert.ok(tagTexts.includes(required), `Missing required campus tag: ${required} (got: ${tagTexts.join(', ')})`);
    }
    assert.ok(env.walkwayGraph.pondBounds, 'pondBounds must be defined');
    assert.ok(env.walkwayGraph.gateIn && env.walkwayGraph.gateOut, 'gateIn/gateOut must be defined');
    assert.ok(env.walkwayGraph.courtyardBridgeX !== null, 'courtyardBridgeX must connect admin & ipd');
    assert.ok(env.exitPoints.some(p => p.id === 'main_gate_out'), 'main_gate_out exitPoint missing');
    assert.ok(env.entrancePoints.length >= 6, 'all 5 building entrances + main gate should be listed');

    // Verify dispose tracks every InstancedMesh, geometry, material, texture created
    const envRoot = group.children[0];
    assert.ok(envRoot, 'envRoot added to group');
    const disposedGeoms = new Set();
    const disposedMats = new Set();
    const disposedInsts = new Set();
    envRoot.traverse(obj => {
      if (obj.isInstancedMesh) {
        const orig = obj.dispose.bind(obj);
        obj.dispose = () => { disposedInsts.add(obj); orig(); };
      }
      if (obj.geometry && obj.geometry !== sharedBox && obj.geometry !== sharedSphere) {
        obj.geometry.addEventListener('dispose', () => disposedGeoms.add(obj.geometry));
      }
      if (obj.material) {
        obj.material.addEventListener('dispose', () => disposedMats.add(obj.material));
      }
    });
    const instCount = [...(envRoot.children || [])].filter(c => c.isInstancedMesh).length;
    assert.ok(instCount >= 8, `expected batched InstancedMeshes >= 8, got ${instCount}`);

    env.dispose();
    env.dispose(); // idempotent second call
    assert.equal(group.children.length, 0, 'envRoot removed from group on dispose');
    assert.equal(disposedInsts.size, instCount, 'all InstancedMeshes must be disposed');
    assert.ok(disposedGeoms.size > 0, 'custom geometries disposed');
    assert.ok(disposedMats.size > 0, 'custom materials disposed');
    assert.equal(sharedBoxDisposed, 0, 'must NOT dispose shared ctx.box');
    assert.equal(sharedSphereDisposed, 0, 'must NOT dispose shared ctx.sphere');

    // Partial / empty layout smoke
    for (const partial of [{ admin: { cx: 0, bw: 20, bd: 20, minX: -10, maxX: 10, minZ: -10, maxZ: 10, cz: 0, wingZ: 0 } }, {}]) {
      const g2 = new THREE.Group();
      const e2 = buildCampusEnvironment({ group: g2, rects: partial, bounds: { minX: -10, maxX: 10, minZ: -10, maxZ: 10 } });
      assert.ok(Number.isFinite(e2.minX) && Number.isFinite(e2.maxX));
      e2.dispose();
      assert.equal(g2.children.length, 0);
    }
  });

  // --- TEST 2: createCampusMarkerHelper priority & zoom visibility ---
  test('createCampusMarkerHelper never hides clinical rooms/exits/buildings/gates on collision', () => {
    const mh = createCampusMarkerHelper();
    const exit = { isExit: true, element: { className: 'mf-room-marker mf-gate-tag is-exit mf-exit-marker' } };
    const room = { element: { className: 'mf-room-marker' } };
    const bed = { bed: true, element: { className: 'mf-room-marker mf-bed-marker' } };
    const bldg = { isBuildingTag: true, element: { className: 'mf-building-tag' } };
    const gate = { isGateTag: true, element: { className: 'mf-gate-tag is-entry' } };
    const lm = { isLandmarkTag: true, element: { className: 'mf-landmark-tag' } };

    assert.equal(mh.classify(exit).priority, 0);
    assert.equal(mh.classify(room).priority, 1);
    assert.equal(mh.classify(bed).priority, 2);
    assert.equal(mh.classify(bldg).priority, 3);
    assert.equal(mh.classify(gate).priority, 4);
    assert.equal(mh.classify(lm).priority, 5);

    assert.equal(mh.canHideOnCollision(exit), false);
    assert.equal(mh.canHideOnCollision(room), false);
    assert.equal(mh.canHideOnCollision(bldg), false);
    assert.equal(mh.canHideOnCollision(gate), false);
    assert.equal(mh.canHideOnCollision(bed), true);
    assert.equal(mh.canHideOnCollision(lm), true);

    assert.equal(mh.shouldShow(room, 0.3), true);
    assert.equal(mh.shouldShow(exit, 0.3), true);
    assert.equal(mh.shouldShow(lm, 0.5), false);
    assert.equal(mh.shouldShow(lm, 1.0), true);
    assert.equal(mh.shouldShow(lm, 2.8), false);
    assert.equal(mh.shouldShow(bed, 1.2), false);
    assert.equal(mh.shouldShow(bed, 2.0), true);
  });

  // --- TEST 3: Full VisitHospitalMap integration, fit(), walkways/routing, and zero-leak rebuild/destroy ---
  test('VisitHospitalMap integrates campus, keeps buildings readable in fit(), routes without crossing pond', () => {
    const { map } = createMap();
    const rooms = makeFullRooms();
    const visits = makeFullVisits();
    map.update({ rooms, visits, flows: [], returnedCount: 12, compactLayout: true });

    assert.ok(map.campusEnv, 'campusEnv initialized');
    assert.ok(map.buildingRects.admin && map.buildingRects.ipd && map.buildingRects.thai && map.buildingRects.rehab && map.buildingRects.anniversary, 'all 5 buildingRects present');
    assert.ok(map.exitMarkers.length >= 1, 'clickable 046 exit marker present');
    assert.ok(map.exitMarkers[0].element.textContent.includes('12'), 'exit marker displays returnedCount=12');

    // Every room has doorway lintelMesh and threshold accentMesh
    for (const r of map.rooms) {
      assert.ok(r.lintelMesh, `room ${r.code} missing lintelMesh`);
      assert.ok(r.accentMesh, `room ${r.code} missing accentMesh`);
    }

    // fit() framing check: outer apron must NOT shrink buildings tiny
    const outerSpanX = map.campusEnv.maxX - map.campusEnv.minX;
    const frameSpanX = map.width;
    assert.ok(frameSpanX < outerSpanX * 0.85, `fit() width (${frameSpanX.toFixed(1)}) should frame campus tighter than full outer road/fields (${outerSpanX.toFixed(1)})`);
    const aspect = 1280 / 720;
    const visibleWorldW = 2 * map.span * aspect;
    const adminW = map.buildingRects.admin.bw;
    const adminScreenPx = (adminW / visibleWorldW) * 1280;
    assert.ok(adminScreenPx >= 260, `admin building should stay large & readable (>=260px wide at 1280x720), got ${adminScreenPx.toFixed(1)}px`);

    // Routing checks across all 5 buildings
    const wg = map.walkwayGraph;
    const pond = wg.pondBounds;
    const roomByCode = Object.fromEntries(map.rooms.map(r => [r.code, r]));
    const exitCases = ['006', 'IPD', '005', '016', '012'];
    for (const code of exitCases) {
      const rm = roomByCode[code];
      const start = new THREE.Vector3(rm.x, 0.1, rm.z);
      const pathPts = map.routeOutside(start, 0);
      assert.ok(pathPts.length >= 3, `routeOutside(${code}) should have multiple corridor/road waypoints`);
      const last = pathPts[pathPts.length - 1];
      assert.ok(Math.abs(last.x - (wg.gateOut.x - 1.6)) < 0.5, `routeOutside(${code}) must end at main gateOut X`);
      assert.ok(Math.abs(last.z - wg.gateOut.z) < 0.8, `routeOutside(${code}) must end at main gateOut Z`);
      for (let i = 0; i < pathPts.length - 1; i++) {
        assert.equal(segIntersectsRect(pathPts[i], pathPts[i + 1], pond), false, `routeOutside(${code}) must NOT cut through pond`);
      }
    }

    // Inter-building routes: thai->admin, rehab->admin, admin->ipd, thai->rehab, admin->anniversary, ipd->anniversary
    const pairs = [['005', '009'], ['016', '009'], ['009', 'IPD'], ['005', '016'], ['009', '012'], ['IPD', '012']];
    for (const [fromC, toC] of pairs) {
      const fromR = roomByCode[fromC];
      const toR = roomByCode[toC];
      const start = new THREE.Vector3(fromR.x, 0.1, fromR.z);
      const end = new THREE.Vector3(toR.x, 0.1, toR.z);
      const pts = map.routeToSlot(start, toR, end, 0);
      assert.ok(pts.length >= 4, `routeToSlot(${fromC}->${toC}) should route via corridors/bridges`);
      for (let i = 0; i < pts.length - 1; i++) {
        const dx = Math.abs(pts[i + 1].x - pts[i].x);
        const dz = Math.abs(pts[i + 1].z - pts[i].z);
        assert.ok(dx < 0.05 || dz < 0.05, `routeToSlot(${fromC}->${toC}) segment ${i} should be orthogonal (dx=${dx.toFixed(2)}, dz=${dz.toFixed(2)})`);
        assert.equal(segIntersectsRect(pts[i], pts[i + 1], pond), false, `routeToSlot(${fromC}->${toC}) must NOT cut through pond`);
      }
    }

    // Strict orthogonality check on routeOutside from ALL 5 buildings
    for (const code of ['006', 'IPD', '005', '016', '012']) {
      const rm = roomByCode[code];
      const pts = map.routeOutside(new THREE.Vector3(rm.x, 0.1, rm.z), 0);
      for (let i = 0; i < pts.length - 1; i++) {
        const dx = Math.abs(pts[i + 1].x - pts[i].x);
        const dz = Math.abs(pts[i + 1].z - pts[i].z);
        assert.ok(dx < 0.05 || dz < 0.05, `routeOutside(${code}) seg ${i} must be orthogonal (dx=${dx.toFixed(2)}, dz=${dz.toFixed(2)})`);
      }
    }

    // Rebuild 3 times and verify previous campusEnv.dispose() is called every time
    let envDisposed = 0;
    const origDispose = map.campusEnv.dispose;
    map.campusEnv.dispose = () => { envDisposed++; origDispose(); };
    map.update({ rooms: makeFullRooms({ filter: r => r.code !== '016' }), visits, compactLayout: true });
    assert.equal(envDisposed, 1, 'previous campusEnv must be disposed on rebuildStaticScene');

    const origDispose2 = map.campusEnv.dispose;
    map.campusEnv.dispose = () => { envDisposed++; origDispose2(); };
    map.destroy();
    assert.equal(envDisposed, 2, 'campusEnv must be disposed on destroy()');
  });

  // --- TEST 4: Avatar Re-Walk Stability (ALL reported root causes) ---
  test('Avatar stability: initial snap, identical poll = 0 walkers, 1 departure = remaining seated, layoutSignature change = 0 mass parade, activeOnly toggle = snap, zoom preserved, exiting cleanup', () => {
    const { map } = createMap();
    const rooms = makeFullRooms();
    const visits = makeFullVisits();

    // 1. Initial load: ALL actors placed directly seated/lying (0 walking!)
    map.update({ rooms, visits, compactLayout: true });
    assert.equal(map.actors.size, visits.length);
    for (const [id, actor] of map.actors) {
      assert.equal(actor.path, null, `initial load actor ${id} must start seated/lying without walking`);
    }
    const snapshotPos = new Map([...map.actors.entries()].map(([id, a]) => [id, { slot: a.slot, x: a.root.position.x, z: a.root.position.z }]));

    // 2. 30s update with identical visits (shuffled order!) -> 0 avatars start walking
    const shuffled = visits.slice().reverse();
    map.update({ rooms, visits: shuffled, compactLayout: true });
    for (const [id, actor] of map.actors) {
      assert.equal(actor.path, null, `identical poll actor ${id} must NOT restart walking`);
      const prev = snapshotPos.get(id);
      assert.equal(actor.slot, prev.slot, `actor ${id} slot must not shift`);
      assert.ok(Math.hypot(actor.root.position.x - prev.x, actor.root.position.z - prev.z) < 0.001, `actor ${id} must not move`);
    }

    // 3. 30s update where 1 visit leaves room 009 (v-004 -> returned_home) -> remaining seated actors stay seated
    const afterLeave = visits.map(v => v.id === 'v-004' ? { ...v, status: 'returned_home', roomCode: '046' } : v);
    map.update({ rooms, visits: afterLeave, compactLayout: true });
    assert.equal(map.actors.get('v-004')?.exiting, true, 'departing visit v-004 should start exiting');
    assert.ok(map.actors.get('v-004')?.path, 'departing visit v-004 should have exit path');
    for (const id of ['v-005', 'v-006', 'v-001', 'v-002', 'v-003', 'v-007', 'v-008', 'v-009', 'p-ipd1', 'p-ipd2']) {
      assert.equal(map.actors.get(id)?.path, null, `remaining actor ${id} must stay seated when neighbor leaves`);
    }

    // 4. User zooms/pans into custom view, then a NEW empty room (011 dental) becomes occupied -> layoutSignature changes!
    map.zoom(1.6);
    map.pan(25, -15);
    const savedZoom = map.camera.zoom;
    const savedTargetX = map.target.x;
    const savedTargetZ = map.target.z;
    assert.equal(map.viewMode, 'custom');

    const roomsWithNew = [
      ...rooms,
      { code: '011', zone: 'dental', name: 'ห้องทันตกรรม', count: 1, waiting: 1, inService: 0, capacity: 15, building: 'admin', densityLevel: 'low' },
    ];
    const visitsWithNew = [
      ...afterLeave.filter(v => v.id !== 'v-004'), // omit v-004 (was exiting pre-rebuild)
      { id: 'v-new-dental', roomCode: '011', zone: 'dental', status: 'waiting', appearance: { sex: 'female', age_group: 'adult' } },
    ];
    const prevSig = map.layoutSignature;
    map.update({ rooms: roomsWithNew, visits: visitsWithNew, compactLayout: true });
    assert.notEqual(map.layoutSignature, prevSig, 'layoutSignature should have changed when room 011 appeared');
    // Stale exiting actor must be expired cleanly on layout rebuild
    assert.equal(map.actors.has('v-004'), false, 'stale exiting actor must be removed on layoutChanged');
    // ALL existing actors in unchanged rooms must stay placed directly (NO walking parade!)
    for (const id of ['v-001', 'v-002', 'v-003', 'v-005', 'v-006', 'v-007', 'v-008', 'v-009', 'p-ipd1', 'p-ipd2']) {
      assert.equal(map.actors.get(id)?.path, null, `existing actor ${id} must NOT re-walk on layoutSignature change`);
    }
    // User zoom/pan must NOT be reset back to overview!
    assert.equal(map.viewMode, 'custom', 'layoutChanged must preserve custom viewMode');
    assert.equal(map.camera.zoom, savedZoom, 'layoutChanged must preserve user zoom');
    assert.ok(Math.abs(map.target.x - savedTargetX) < 0.001 && Math.abs(map.target.z - savedTargetZ) < 0.001, 'layoutChanged must preserve user pan target');

    // 5. Fallback seat reservation when serviceSlots (8) are full
    const fullSvcVisits = [];
    for (let i = 0; i < 10; i++) {
      fullSvcVisits.push({ id: `svc-${i}`, roomCode: '006', zone: 'registration', status: 'in_service', appearance: { sex: 'male', age_group: 'adult' } });
    }
    const baseRoomsSvc = [{ code: '006', zone: 'registration', name: 'เวชระเบียน', count: 10, waiting: 0, inService: 10, capacity: 20, building: 'admin', densityLevel: 'medium' }];
    const { map: svcMap } = createMap();
    svcMap.update({ rooms: baseRoomsSvc, visits: fullSvcVisits, compactLayout: true });
    const fbActor = svcMap.actors.get('svc-9');
    assert.equal(fbActor.slotType, 'seat', '10th in_service actor should fall back to seat');
    const fbSlot = fbActor.slot;
    // Add 1 waiting newcomer -> MUST NOT steal svc-9's seat
    svcMap.update({
      rooms: [{ ...baseRoomsSvc[0], count: 11, waiting: 1 }],
      visits: [...fullSvcVisits, { id: 'wait-new', roomCode: '006', zone: 'registration', status: 'waiting', appearance: { sex: 'female', age_group: 'adult' } }],
      compactLayout: true,
    });
    assert.equal(svcMap.actors.get('svc-9').slot, fbSlot, 'fallback in_service actor keeps reserved seat');
    assert.notEqual(svcMap.actors.get('wait-new').slot, fbSlot, 'newcomer must NOT steal fallback in_service actor seat');
    svcMap.destroy();

    // 6. toggling activeOnly passes visit.isInitial=true for all visits -> existing actors snap directly
    const toggleVisits = visitsWithNew.map(v => ({ ...v, isInitial: true }));
    map.update({ rooms: roomsWithNew, visits: toggleVisits, compactLayout: false });
    for (const [id, actor] of map.actors) {
      assert.equal(actor.path, null, `toggleActiveOnly actor ${id} must snap directly without walking`);
    }

    map.destroy();
  });

  // --- TEST 5: Draw() marker collision rules NEVER hide clinical room markers ---
  test('draw() collision keeps clinical room markers and exit portal visible while suppressing colliding landmarks', () => {
    const { map } = createMap();
    const rooms = makeFullRooms();
    const visits = makeFullVisits();
    map.update({ rooms, visits, compactLayout: true });

    // Force a landmark tag to sit at the exact same 3D coordinate as room '009' marker
    const roomSign = map.roomMarkers.get('009');
    assert.ok(roomSign, 'room 009 marker exists');
    const lm = map.addTag('ป้ายทดสอบชนกัน', roomSign.position.x, roomSign.position.y, roomSign.position.z, 'mf-landmark-tag', '#5d767c');
    map.draw();
    assert.equal(roomSign.element.hidden, false, 'clinical room marker must NEVER be hidden by landmark collision');
    assert.equal(lm.element.hidden, true, 'colliding landmark tag MUST be hidden');

    // Zoom out far (0.5): clinical rooms and exit stay visible, landmarks hide
    map.camera.zoom = 0.5;
    map.draw();
    assert.equal(roomSign.element.hidden, false, 'clinical room marker stays visible at zoom 0.5');
    assert.equal(map.exitMarkers[0].element.hidden, false, 'exit 046 marker stays visible at zoom 0.5');
    for (const s of map.htmlSigns.filter(x => x.isLandmarkTag)) {
      assert.equal(s.element.hidden, true, `landmark ${s.code} must hide at zoom 0.5`);
    }
    map.destroy();
  });

  // --- TEST 6: CSS pointer-events / z-index check on clickable 046 exit marker ---
  test('CSS keeps clickable 046 exit marker (.mf-room-marker.mf-gate-tag.is-exit.mf-exit-marker) clickable with z-index >= 4', () => {
    const css = fs.readFileSync(path.join(repoRoot, 'public/css/hospital-flow.css'), 'utf8');
    // Parse rules targeting .mf-gate-tag / .mf-exit-marker in cascade order
    const exitClasses = ['mf-room-marker', 'mf-gate-tag', 'is-exit', 'mf-exit-marker'];
    const ruleRegex = /([^{}]+)\{([^{}]+)\}/g;
    let pointerEvents = 'auto';
    let zIndex = 0;
    let match;
    while ((match = ruleRegex.exec(css)) !== null) {
      const selectorList = match[1].split(',').map(s => s.trim());
      const body = match[2];
      for (const sel of selectorList) {
        if (!sel.startsWith('.hf-shell ')) continue;
        const tail = sel.slice('.hf-shell '.length).trim();
        if (tail.includes(':') || tail.includes(' ')) continue;
        const requiredClasses = [...tail.matchAll(/\.([a-zA-Z0-9_-]+)/g)].map(m => m[1]);
        const tagReq = /^[a-z]+/i.exec(tail)?.[0]?.toLowerCase();
        if (tagReq && tagReq !== 'button') continue;
        if (requiredClasses.length && requiredClasses.every(c => exitClasses.includes(c))) {
          const pe = /pointer-events\s*:\s*([^;]+)/i.exec(body);
          if (pe) pointerEvents = pe[1].trim();
          const zi = /z-index\s*:\s*([^;]+)/i.exec(body);
          if (zi) zIndex = Number(zi[1].trim());
        }
      }
    }
    assert.equal(pointerEvents, 'auto', `Clickable 046 exit marker must have pointer-events: auto (effective: ${pointerEvents})`);
    assert.ok(zIndex >= 4, `Clickable 046 exit marker must have z-index >= 4 (effective: ${zIndex})`);
  });

  // --- TEST 7: hospital-flow.js frontend stability guards ---
  test('hospital-flow.js includes staleLive guard, replay-only backward clearMapActors, deterministic sort, newDay reset, throttled visibilitychange', () => {
    const js = fs.readFileSync(path.join(repoRoot, 'public/js/hospital-flow.js'), 'utf8');
    assert.match(js, /payload\.snapshot_at\s*<\s*data\.snapshot_at/, 'staleLive guard missing');
    assert.match(js, /if\s*\(mode\s*===\s*'replay'\s*&&\s*lastAt\s*!==\s*null\s*&&\s*at\s*<\s*lastAt\)\s*\{\s*clearMapActors\(\)/, 'backward scrub clearMapActors must be Replay-only and before visits build');
    assert.match(js, /visits\.sort\(\(a,\s*b\)\s*=>/, 'deterministic visit sort missing');
    assert.match(js, /if\s*\(newDay\)\s*\{[\s\S]*?lastAt\s*=\s*null;/, 'newDay must reset lastAt');
    assert.match(js, /visibilitychange[\s\S]*?lastLoadedAtMs/, 'visibilitychange reload must be throttled');
    const clearIdx = js.indexOf("mode === 'replay' && lastAt !== null && at < lastAt");
    const visitsIdx = js.indexOf('const visits = current.states.map');
    assert.ok(clearIdx > 0 && visitsIdx > clearIdx, 'clearMapActors must run BEFORE building visits array');
  });

  if (failures.length) {
    console.error(`\nFAILED: ${failures.length} failed, ${passed} passed.`);
    process.exitCode = 1;
  } else {
    console.log(`\nPASS: All ${passed} 3D campus environment & avatar stability tests passed.`);
  }
} finally {
  delete globalThis.__FakeWebGLRenderer;
  for (const p of [threeShimPath, bundleTmpPath]) {
    if (fs.existsSync(p)) fs.unlinkSync(p);
  }
}
