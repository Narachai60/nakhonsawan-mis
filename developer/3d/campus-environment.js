import * as THREE from 'three';

const DEFAULT_TAG_META = {
    'mf-exit-marker': { layer: 'exit', priority: 0 },
    'mf-room-marker': { layer: 'room', priority: 1 },
    'mf-bed-marker': { layer: 'bed', priority: 2 },
    'mf-building-tag': { layer: 'building', priority: 3 },
    'mf-gate-tag': { layer: 'gate', priority: 4 },
    'mf-landmark-tag': { layer: 'landmark', priority: 5 },
};

/**
 * Helper describing marker overlap priority and zoom visibility rules
 * so clinical room markers and exit portals are never occluded by campus labels.
 */
export function createCampusMarkerHelper(options = {}) {
    const landmarkMinZoom = options.landmarkMinZoom ?? 0.72;
    const landmarkMaxZoom = options.landmarkMaxZoom ?? 2.35;
    const gateMinZoom = options.gateMinZoom ?? 0.6;
    const bedMinZoom = options.bedMinZoom ?? 1.8;

    return {
        classify(sign) {
            const cls = sign?.element?.className || '';
            if (sign?.isExit || cls.includes('mf-exit-marker')) return DEFAULT_TAG_META['mf-exit-marker'];
            if (sign?.bed || cls.includes('mf-bed-marker')) return DEFAULT_TAG_META['mf-bed-marker'];
            if (sign?.isBuildingTag || cls.includes('mf-building-tag')) return DEFAULT_TAG_META['mf-building-tag'];
            if (sign?.isGateTag || cls.includes('mf-gate-tag')) return DEFAULT_TAG_META['mf-gate-tag'];
            if (sign?.isLandmarkTag || cls.includes('mf-landmark-tag')) return DEFAULT_TAG_META['mf-landmark-tag'];
            return DEFAULT_TAG_META['mf-room-marker'];
        },
        shouldShow(sign, zoom = 1) {
            const cls = sign?.element?.className || '';
            if (sign?.isExit || cls.includes('mf-exit-marker')) return true;
            if (sign?.bed || cls.includes('mf-bed-marker')) return zoom >= bedMinZoom;
            if (sign?.isLandmarkTag || cls.includes('mf-landmark-tag')) {
                return zoom >= landmarkMinZoom && zoom <= landmarkMaxZoom;
            }
            if (sign?.isGateTag || cls.includes('mf-gate-tag')) return zoom >= gateMinZoom;
            return true;
        },
        canHideOnCollision(sign) {
            const cls = sign?.element?.className || '';
            return Boolean(
                sign?.bed ||
                sign?.isLandmarkTag ||
                cls.includes('mf-bed-marker') ||
                cls.includes('mf-landmark-tag')
            );
        },
    };
}

function makeMeadowFadeTexture(innerHex = '#dde8dc', outerHex = '#e4edf0') {
    if (typeof document === 'undefined') return null;
    const size = 256;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const c = canvas.getContext('2d');
    if (!c) return null;

    c.fillStyle = outerHex;
    c.fillRect(0, 0, size, size);

    const g = c.createRadialGradient(size / 2, size / 2, size * 0.14, size / 2, size / 2, size * 0.49);
    g.addColorStop(0, innerHex);
    g.addColorStop(0.68, innerHex);
    g.addColorStop(0.9, '#e0eae5');
    g.addColorStop(1, outerHex);
    c.fillStyle = g;
    c.fillRect(0, 0, size, size);

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeArrowFlatGeometry() {
    const shape = new THREE.Shape();
    // Tip at -Y so after rotateX(-Math.PI/2) it points toward +Z (matching Math.atan2(dx, dz))
    shape.moveTo(0, -0.95);
    shape.lineTo(0.68, 0.05);
    shape.lineTo(0.28, 0.05);
    shape.lineTo(0.28, 0.95);
    shape.lineTo(-0.28, 0.95);
    shape.lineTo(-0.28, 0.05);
    shape.lineTo(-0.68, 0.05);
    shape.closePath();
    const geom = new THREE.ShapeGeometry(shape);
    geom.rotateX(-Math.PI / 2);
    return geom;
}

function makePitchedRoofGeometry(width, depth, height, axis = 'x') {
    const geom = new THREE.CylinderGeometry(0.01, 0.7071, 1, 4, 1);
    geom.rotateY(Math.PI / 4);
    geom.translate(0, 0.5, 0);
    if (axis === 'x') {
        geom.scale(width, height, depth);
    } else {
        geom.scale(depth, height, width);
    }
    return geom;
}

function makeGableRoofGeometry(width, depth, ridgeHeight) {
    // Ridge along Z axis (width = X span, depth = Z length)
    const shape = new THREE.Shape();
    shape.moveTo(-width / 2, 0);
    shape.lineTo(0, ridgeHeight);
    shape.lineTo(width / 2, 0);
    shape.closePath();
    const geom = new THREE.ExtrudeGeometry(shape, { depth, bevelEnabled: false });
    geom.translate(0, 0, -depth / 2);
    return geom;
}

function makeBarrelVaultGeometry(radius, length) {
    const shape = new THREE.Shape();
    shape.absarc(0, 0, radius, 0, Math.PI, false);
    shape.lineTo(-radius, 0);
    const geom = new THREE.ExtrudeGeometry(shape, { depth: length, bevelEnabled: false, curveSegments: 10 });
    geom.translate(0, 0, -length / 2);
    return geom;
}

function createInstanceCollector(parent, geometry, material, { castShadow = false, receiveShadow = false } = {}) {
    const items = [];
    const dummy = new THREE.Object3D();
    const tmpColor = new THREE.Color();

    return {
        add(x, y, z, sx = 1, sy = 1, sz = 1, color = null, rx = 0, ry = 0, rz = 0) {
            items.push({ x, y, z, sx, sy, sz, color, rx, ry, rz });
        },
        build() {
            if (!items.length) return null;
            const inst = new THREE.InstancedMesh(geometry, material, items.length);
            inst.castShadow = castShadow;
            inst.receiveShadow = receiveShadow;
            let hasColor = false;
            for (let i = 0; i < items.length; i++) {
                const it = items[i];
                dummy.position.set(it.x, it.y, it.z);
                dummy.rotation.set(it.rx, it.ry, it.rz);
                dummy.scale.set(it.sx, it.sy, it.sz);
                dummy.updateMatrix();
                inst.setMatrixAt(i, dummy.matrix);
                if (it.color) {
                    tmpColor.set(it.color);
                    inst.setColorAt(i, tmpColor);
                    hasColor = true;
                }
            }
            inst.instanceMatrix.needsUpdate = true;
            if (hasColor && inst.instanceColor) inst.instanceColor.needsUpdate = true;
            inst.computeBoundingSphere();
            parent.add(inst);
            return inst;
        },
    };
}

function rectDims(rect) {
    if (!rect) return null;
    const minX = rect.minX;
    const maxX = rect.maxX;
    const minZ = rect.minZ;
    const maxZ = rect.maxZ;
    const bw = rect.bw ?? (maxX - minX);
    const bd = rect.bd ?? (maxZ - minZ);
    const cx = rect.cx ?? (minX + maxX) / 2;
    const cz = rect.cz ?? (minZ + maxZ) / 2;
    const wingZ = rect.wingZ ?? cz;
    return { minX, maxX, minZ, maxZ, bw, bd, cx, cz, wingZ };
}

/**
 * Builds the Maewong Hospital 3D campus environment around the 5 interactive clinical buildings.
 * Coordinates match visit-hospital.js and align with public/campus-tour/data.js + reference.png.
 */
export function buildCampusEnvironment(ctx = {}) {
    const group = ctx.group;
    if (!group) {
        return {
            minX: -30, maxX: 30, minZ: -20, maxZ: 20,
            campusMinX: -20, campusMaxX: 20, campusMinZ: -15, campusMaxZ: 15,
            exitPoints: [], entrancePoints: [], walkwayGraph: { nodes: {}, edges: [] },
            dispose() {},
        };
    }

    const customGeometries = [];
    const customMaterials = [];
    const customTextures = [];
    const instancedMeshes = [];
    const createdGroups = [];

    const trackGeom = g => { customGeometries.push(g); return g; };
    const trackMat = m => { customMaterials.push(m); return m; };
    const trackTex = t => { if (t) customTextures.push(t); return t; };
    const trackInst = m => { if (m) instancedMeshes.push(m); return m; };

    const envRoot = new THREE.Group();
    envRoot.name = 'maewong-campus-environment';
    group.add(envRoot);
    createdGroups.push(envRoot);

    const sharedBox = ctx.box || trackGeom(new THREE.BoxGeometry(1, 1, 1));
    const sharedSphere = ctx.sphere || trackGeom(new THREE.SphereGeometry(1, 12, 10));
    const cylGeom = trackGeom(new THREE.CylinderGeometry(1, 1, 1, 10));
    const discGeom = trackGeom(new THREE.CylinderGeometry(1, 1, 1, 14));
    const arrowGeom = trackGeom(makeArrowFlatGeometry());
    const outerPlaneGeom = trackGeom(new THREE.PlaneGeometry(1, 1));
    outerPlaneGeom.rotateX(-Math.PI / 2);

    const boxAt = ctx.boxAt || ((parent, color, x, y, z, w, h, d) => {
        const mat = trackMat(new THREE.MeshLambertMaterial({ color }));
        const m = new THREE.Mesh(sharedBox, mat);
        m.position.set(x, y, z);
        m.scale.set(w, h, d);
        m.castShadow = true;
        m.receiveShadow = true;
        parent.add(m);
        return m;
    });

    const addTag = (text, x, y, z, cssClass, accent, title = '') => {
        if (typeof ctx.addTag === 'function') {
            ctx.addTag(text, x, y, z, cssClass, accent, title || text);
        }
    };

    // Instanced materials (vertexColors false; white base multiplies instanceColor cleanly)
    const matFlatLambert = trackMat(new THREE.MeshLambertMaterial({ color: '#ffffff' }));
    const matSoftLambert = trackMat(new THREE.MeshLambertMaterial({ color: '#ffffff' }));
    const matMarkBasic = trackMat(new THREE.MeshBasicMaterial({ color: '#ffffff', toneMapped: false }));
    const matGlassRoof = trackMat(new THREE.MeshLambertMaterial({
        color: '#d4e8e6',
        transparent: true,
        opacity: 0.34,
        depthWrite: false,
        side: THREE.DoubleSide,
    }));
    const matCanopyAccent = trackMat(new THREE.MeshLambertMaterial({
        color: '#cfe3e0',
        transparent: true,
        opacity: 0.58,
        depthWrite: false,
        side: THREE.DoubleSide,
    }));
    const matWaterMain = trackMat(new THREE.MeshLambertMaterial({
        color: '#6caebf',
        transparent: true,
        opacity: 0.92,
    }));
    const matWaterShallow = trackMat(new THREE.MeshLambertMaterial({
        color: '#8bc3ce',
        transparent: true,
        opacity: 0.82,
    }));
    const matSupportRoof = trackMat(new THREE.MeshLambertMaterial({
        color: '#bcc9cb',
        transparent: true,
        opacity: 0.92,
    }));
    const matSupportWall = trackMat(new THREE.MeshLambertMaterial({
        color: '#e6ecef',
        transparent: true,
        opacity: 0.92,
    }));

    // Reusable batched collectors
    const boxesStatic = createInstanceCollector(envRoot, sharedBox, matFlatLambert, { castShadow: false, receiveShadow: true });
    const boxesSolid = createInstanceCollector(envRoot, sharedBox, matFlatLambert, { castShadow: true, receiveShadow: true });
    const markings = createInstanceCollector(envRoot, sharedBox, matMarkBasic, { castShadow: false, receiveShadow: false });
    const arrows = createInstanceCollector(envRoot, arrowGeom, matMarkBasic, { castShadow: false, receiveShadow: false });
    const spheres = createInstanceCollector(envRoot, sharedSphere, matSoftLambert, { castShadow: true, receiveShadow: true });
    const spheresFlat = createInstanceCollector(envRoot, sharedSphere, matSoftLambert, { castShadow: false, receiveShadow: true });
    const trunks = createInstanceCollector(envRoot, cylGeom, matSoftLambert, { castShadow: true, receiveShadow: true });
    const discs = createInstanceCollector(envRoot, discGeom, matSoftLambert, { castShadow: false, receiveShadow: true });
    const glassRoofs = createInstanceCollector(envRoot, sharedBox, matGlassRoof, { castShadow: false, receiveShadow: false });

    const flatRect = (x, y, z, w, h, d, color) => boxesStatic.add(x, y, z, w, h, d, color);
    const solidRect = (x, y, z, w, h, d, color, ry = 0) => boxesSolid.add(x, y, z, w, h, d, color, 0, ry, 0);
    const markRect = (x, y, z, w, d, color, ry = 0) => markings.add(x, y, z, w, 0.012, d, color, 0, ry, 0);
    const addArrow = (x, y, z, scale, color, yaw = 0) => arrows.add(x, y, z, scale, 1, scale, color, 0, yaw, 0);

    const addTree = (x, z, scale = 1, variant = 0) => {
        const trunkH = 1.65 * scale;
        trunks.add(x, trunkH / 2 - 0.04, z, 0.16 * scale, trunkH, 0.16 * scale, '#8a6c4f');
        const mainColors = ['#589d76', '#67ab7f', '#4e916f', '#72b07d'];
        const topColors = ['#77bc8c', '#86c596', '#6aad82', '#8dc488'];
        const c1 = mainColors[variant % mainColors.length];
        const c2 = topColors[variant % topColors.length];
        spheres.add(x, trunkH + 0.92 * scale, z, 1.32 * scale, 1.02 * scale, 1.26 * scale, c1);
        spheres.add(x - 0.36 * scale, trunkH + 1.36 * scale, z + 0.2 * scale, 0.85 * scale, 0.72 * scale, 0.82 * scale, c2);
        spheres.add(x + 0.42 * scale, trunkH + 1.12 * scale, z - 0.22 * scale, 0.72 * scale, 0.6 * scale, 0.72 * scale, c1);
    };

    const addShrub = (x, z, scale = 1, withFlower = false) => {
        spheresFlat.add(x, 0.28 * scale, z, 0.62 * scale, 0.42 * scale, 0.56 * scale, '#5fa37a');
        spheresFlat.add(x + 0.3 * scale, 0.22 * scale, z + 0.15 * scale, 0.42 * scale, 0.32 * scale, 0.4 * scale, '#76b586');
        if (withFlower) {
            spheresFlat.add(x - 0.12 * scale, 0.5 * scale, z + 0.12 * scale, 0.14 * scale, 0.1 * scale, 0.14 * scale, '#f0cc5c');
            spheresFlat.add(x + 0.2 * scale, 0.42 * scale, z - 0.1 * scale, 0.12 * scale, 0.09 * scale, 0.12 * scale, '#ec9a74');
        }
    };

    const addHedgeRun = (x1, z1, x2, z2, height = 0.58, width = 0.72, flowered = false) => {
        const dx = x2 - x1;
        const dz = z2 - z1;
        const len = Math.hypot(dx, dz);
        if (len < 0.4) return;
        const ry = Math.atan2(dx, dz);
        solidRect((x1 + x2) / 2, height / 2, (z1 + z2) / 2, width, height, len, '#589c74', ry);
        if (flowered) {
            const count = Math.max(1, Math.floor(len / 1.4));
            for (let i = 0; i < count; i++) {
                const t = (i + 0.5) / count;
                const fx = x1 + dx * t + (i % 2 === 0 ? 0.12 : -0.12);
                const fz = z1 + dz * t;
                spheresFlat.add(fx, height + 0.06, fz, 0.16, 0.1, 0.16, i % 3 === 0 ? '#f2cf62' : '#73b784');
            }
        }
    };

    const addLamp = (x, z) => {
        trunks.add(x, 2.05, z, 0.08, 4.1, 0.08, '#4e6363');
        solidRect(x, 0.14, z, 0.34, 0.28, 0.34, '#cfd9d7');
        markings.add(x, 4.18, z, 0.36, 0.18, 0.36, '#fff4cf');
        solidRect(x, 4.32, z, 0.48, 0.08, 0.48, '#445858');
    };

    const addBench = (x, z, ry = 0) => {
        const cos = Math.cos(ry);
        const sin = Math.sin(ry);
        const off = (lx, lz) => [x + lx * cos + lz * sin, z - lx * sin + lz * cos];
        solidRect(x, 0.4, z, 1.8, 0.1, 0.54, '#c09367', ry);
        const [bx, bz] = off(0, -0.22);
        solidRect(bx, 0.72, bz, 1.8, 0.28, 0.08, '#b5865a', ry);
        for (const lx of [-0.68, 0.68]) {
            const [legX, legZ] = off(lx, 0);
            solidRect(legX, 0.2, legZ, 0.12, 0.4, 0.46, '#506466', ry);
        }
    };

    const addPowerPole = (x, z) => {
        solidRect(x, 3.6, z, 0.24, 7.2, 0.24, '#a6aeb0');
        solidRect(x, 6.75, z, 0.16, 0.14, 1.9, '#8c9698');
        solidRect(x, 6.9, z - 0.78, 0.14, 0.2, 0.14, '#d8dee0');
        solidRect(x, 6.9, z + 0.78, 0.14, 0.2, 0.14, '#d8dee0');
    };

    const addParkedCar = (x, z, color = '#e9eef0', ry = 0) => {
        const cos = Math.cos(ry);
        const sin = Math.sin(ry);
        const off = (lx, lz) => [x + lx * cos + lz * sin, z - lx * sin + lz * cos];
        // Body
        solidRect(x, 0.58, z, 1.95, 0.72, 4.05, color, ry);
        // Cabin
        const [cx, cz] = off(0, -0.2);
        solidRect(cx, 1.18, cz, 1.66, 0.58, 2.1, '#d8e4ea', ry);
        // Roof cap
        solidRect(cx, 1.48, cz, 1.62, 0.08, 1.92, color, ry);
        // Wheels
        for (const wx of [-0.95, 0.95]) {
            for (const wz of [-1.25, 1.25]) {
                const [px, pz] = off(wx, wz);
                solidRect(px, 0.28, pz, 0.24, 0.52, 0.62, '#3d4c4d', ry);
            }
        }
    };

    const addAmbulance = (x, z, ry = 0) => {
        const cos = Math.cos(ry);
        const sin = Math.sin(ry);
        const off = (lx, lz) => [x + lx * cos + lz * sin, z - lx * sin + lz * cos];
        // Chassis & van body
        solidRect(x, 0.92, z, 2.15, 1.46, 4.9, '#f7fafb', ry);
        // Front cab windshield hint
        const [cabX, cabZ] = off(0, 1.85);
        solidRect(cabX, 1.2, cabZ, 1.92, 0.58, 0.9, '#628fa3', ry);
        // Red & teal side stripe
        solidRect(x, 0.76, z - 0.1, 2.19, 0.18, 4.2, '#d84e50', ry);
        solidRect(x, 0.58, z - 0.1, 2.19, 0.12, 4.2, '#24948a', ry);
        // Roof red cross & beacon bar
        const [crossX, crossZ] = off(0, -0.5);
        markRect(crossX, 1.67, crossZ, 0.85, 0.26, '#d84e50', ry);
        markRect(crossX, 1.67, crossZ, 0.26, 0.85, '#d84e50', ry);
        const [barX, barZ] = off(0, 1.45);
        solidRect(barX, 1.76, barZ, 1.28, 0.16, 0.3, '#2d8bd8', ry);
        // Wheels
        for (const wx of [-1.05, 1.05]) {
            for (const wz of [-1.5, 1.5]) {
                const [px, pz] = off(wx, wz);
                solidRect(px, 0.32, pz, 0.26, 0.6, 0.7, '#354344', ry);
            }
        }
    };

    const addZebraCrosswalk = (cx, cz, width, length, acrossAxis = 'z') => {
        // acrossAxis='z': pedestrians walk along Z, road runs along X
        if (acrossAxis === 'z') {
            const stripeCount = Math.max(4, Math.floor(width / 0.95));
            const step = width / stripeCount;
            for (let i = 0; i < stripeCount; i++) {
                const sx = cx - width / 2 + step * (i + 0.5);
                markRect(sx, -0.002, cz, step * 0.54, length, '#f3f7f5');
            }
        } else {
            const stripeCount = Math.max(4, Math.floor(length / 0.95));
            const step = length / stripeCount;
            for (let i = 0; i < stripeCount; i++) {
                const sz = cz - length / 2 + step * (i + 0.5);
                markRect(cx, -0.002, sz, width, step * 0.54, '#f3f7f5');
            }
        }
    };

    const addDashedLine = (x1, z1, x2, z2, dashLen = 2.4, gapLen = 2.0, thickness = 0.16, color = '#eef3f1', y = -0.008) => {
        const dx = x2 - x1;
        const dz = z2 - z1;
        const total = Math.hypot(dx, dz);
        if (total < 0.5) return;
        const ry = Math.atan2(dx, dz);
        const step = dashLen + gapLen;
        for (let d = 0; d < total; d += step) {
            const seg = Math.min(dashLen, total - d);
            const mid = d + seg / 2;
            markRect(x1 + (dx / total) * mid, y, z1 + (dz / total) * mid, thickness, seg, color, ry);
        }
    };

    const addCoveredWalkway = (x1, z1, x2, z2, width = 3.8, accent = '#2e9188', roofHeight = 2.65, openRoadCenter = false) => {
        const dx = x2 - x1;
        const dz = z2 - z1;
        const len = Math.hypot(dx, dz);
        if (len < 0.6) return;
        const cx = (x1 + x2) / 2;
        const cz = (z1 + z2) / 2;
        const alongX = Math.abs(dx) >= Math.abs(dz);
        const wX = alongX ? len : width;
        const wZ = alongX ? width : len;

        // Clean tiled floor slab
        flatRect(cx, 0.014, cz, wX, 0.036, wZ, '#f1f6f3');
        // Subtle center guide strip
        markRect(cx, 0.036, cz, alongX ? len - 0.4 : 0.24, alongX ? 0.24 : len - 0.4, '#c4ded7');
        // Edge trim borders
        if (alongX) {
            flatRect(cx, 0.02, cz - wZ / 2 + 0.1, wX, 0.04, 0.2, '#d9e3df');
            flatRect(cx, 0.02, cz + wZ / 2 - 0.1, wX, 0.04, 0.2, '#d9e3df');
        } else {
            flatRect(cx - wX / 2 + 0.1, 0.02, cz, 0.2, 0.04, wZ, '#d9e3df');
            flatRect(cx + wX / 2 - 0.1, 0.02, cz, 0.2, 0.04, wZ, '#d9e3df');
        }

        if (openRoadCenter) return;

        // Support pillars spaced nicely along both sides
        const span = len;
        const bayCount = Math.max(1, Math.round(span / 4.2));
        for (let i = 0; i <= bayCount; i++) {
            const t = i / bayCount;
            const px = x1 + dx * t;
            const pz = z1 + dz * t;
            for (const side of [-1, 1]) {
                if (alongX) {
                    solidRect(px, roofHeight / 2, pz + side * (width / 2 - 0.16), 0.14, roofHeight, 0.14, '#f4f8f7');
                } else {
                    solidRect(px + side * (width / 2 - 0.16), roofHeight / 2, pz, 0.14, roofHeight, 0.14, '#f4f8f7');
                }
            }
            // Cross purlin rafter
            if (alongX) {
                solidRect(px, roofHeight + 0.02, cz, 0.1, 0.1, width + 0.16, '#dbe6e4');
            } else {
                solidRect(cx, roofHeight + 0.02, pz, width + 0.16, 0.1, 0.1, '#dbe6e4');
            }
        }
        // Edge fascia beams
        if (alongX) {
            solidRect(cx, roofHeight + 0.04, cz - width / 2, len + 0.2, 0.14, 0.12, accent);
            solidRect(cx, roofHeight + 0.04, cz + width / 2, len + 0.2, 0.14, 0.12, accent);
        } else {
            solidRect(cx - width / 2, roofHeight + 0.04, cz, 0.12, 0.14, len + 0.2, accent);
            solidRect(cx + width / 2, roofHeight + 0.04, cz, 0.12, 0.14, len + 0.2, accent);
        }
        // Semi-translucent canopy roof so patients stay clearly visible beneath
        glassRoofs.add(cx, roofHeight + 0.1, cz, wX + 0.18, 0.05, wZ + 0.18, '#d4e8e6');
    };

    const addDoorCanopy = (x, z, side = 'west', color = '#289789', isExit = false) => {
        const horiz = side === 'west' || side === 'east';
        const nx = side === 'west' ? -1 : side === 'east' ? 1 : 0;
        const nz = side === 'north' ? -1 : side === 'south' ? 1 : 0;
        const canopyW = horiz ? 2.1 : 4.2;
        const canopyD = horiz ? 4.2 : 2.1;
        const cx = x + nx * 1.05;
        const cz = z + nz * 1.05;

        // Awning fascia + semi-transparent overhang
        solidRect(cx, 2.52, cz, canopyW + 0.12, 0.14, canopyD + 0.12, isExit ? '#b8743c' : color);
        glassRoofs.add(cx, 2.58, cz, canopyW, 0.04, canopyD, '#d7ebe8');
        // Pair of slender awning posts
        for (const s of [-1.85, 1.85]) {
            const px = x + nx * 1.85 + (horiz ? 0 : s);
            const pz = z + nz * 1.85 + (horiz ? s : 0);
            solidRect(px, 1.25, pz, 0.12, 2.5, 0.12, '#f2f7f6');
        }
        // Welcome doormat strip
        const matX = x + nx * 0.72;
        const matZ = z + nz * 0.72;
        markRect(matX, 0.056, matZ, horiz ? 1.15 : 2.75, horiz ? 2.75 : 1.15, isExit ? '#d9a466' : '#359c8b');
        // Subtle directional chevron at door threshold
        const yaw = side === 'west' ? Math.PI / 2 : side === 'east' ? -Math.PI / 2 : side === 'north' ? 0 : Math.PI;
        const arrowYaw = isExit ? yaw + Math.PI : yaw;
        addArrow(x + nx * 2.1, 0.042, z + nz * 2.1, 0.52, isExit ? '#b8743c' : '#218779', arrowYaw);
    };

    const addSupportBuilding = (label, cx, cz, w, d, h, roofHex) => {
        const sub = new THREE.Group();
        envRoot.add(sub);
        // Subtle foundation
        solidRect(cx, 0.03, cz, w + 0.6, 0.14, d + 0.6, '#d3dcde');
        const body = new THREE.Mesh(sharedBox, matSupportWall);
        body.position.set(cx, h / 2 + 0.08, cz);
        body.scale.set(w, h, d);
        body.castShadow = true;
        body.receiveShadow = true;
        sub.add(body);
        // Roof with slight eaves overhang
        const roofGeom = trackGeom(makeGableRoofGeometry(d + 0.9, w + 0.9, 1.25));
        roofGeom.rotateY(Math.PI / 2);
        const roofMat = roofHex === '#bcc9cb' ? matSupportRoof : trackMat(new THREE.MeshLambertMaterial({ color: roofHex, transparent: true, opacity: 0.92 }));
        const roof = new THREE.Mesh(roofGeom, roofMat);
        roof.position.set(cx, h + 0.08, cz);
        roof.castShadow = true;
        roof.receiveShadow = true;
        sub.add(roof);
        // Subtle window band
        markRect(cx, h * 0.62 + 0.08, cz + d / 2 + 0.02, w * 0.68, 0.1, '#a9bcc2');
        addTag(label, cx, h + 1.8, cz, 'mf-landmark-tag', '#627478', `${label} (อาคารสนับสนุน)`);
    };

    // --- 1. Resolve Building Coordinates safely ---
    const rectsRaw = ctx.rects || {};
    const admin = rectDims(rectsRaw.admin);
    const ipd = rectDims(rectsRaw.ipd);
    const thai = rectDims(rectsRaw.thai);
    const rehab = rectDims(rectsRaw.rehab);
    const anniv = rectDims(rectsRaw.anniversary);

    const activeRects = [admin, ipd, thai, rehab, anniv].filter(Boolean);
    const fallbackBounds = ctx.bounds || { minX: -45, maxX: 45, minZ: -20, maxZ: 20, centerX: 0, centerZ: 0 };

    const coreMinX = activeRects.length ? Math.min(...activeRects.map(r => r.minX)) : fallbackBounds.minX;
    const coreMaxX = activeRects.length ? Math.max(...activeRects.map(r => r.maxX)) : fallbackBounds.maxX;
    const coreMinZ = activeRects.length ? Math.min(...activeRects.map(r => r.minZ)) : fallbackBounds.minZ;
    const coreMaxZ = activeRects.length ? Math.max(...activeRects.map(r => r.maxZ)) : fallbackBounds.maxZ;

    const midMinZ = (admin || ipd) ? Math.min(...[admin, ipd].filter(Boolean).map(r => r.minZ)) : coreMinZ;
    const midMaxZ = (admin || ipd) ? Math.max(...[admin, ipd].filter(Boolean).map(r => r.maxZ)) : coreMaxZ;
    const northBottomZ = (thai || rehab) ? Math.max(...[thai, rehab].filter(Boolean).map(r => r.maxZ)) : midMinZ - 11.5;
    const northRoadZ = (northBottomZ + midMinZ) / 2;
    const southTopZ = anniv ? anniv.minZ : midMaxZ + 11.5;
    const southRoadZ = (midMaxZ + southTopZ) / 2;

    const campusPad = Math.max(4, Number(ctx.campusPad || 6));

    // --- 2. Campus & Outer Highway Footprint ---
    const frontApronW = 24;
    const fenceMinX = coreMinX - frontApronW - 2.2;
    const eastServiceLaneX = (ipd ? ipd.maxX : coreMaxX) + 5.2;
    const supportZoneW = 19.5;
    const fenceMaxX = eastServiceLaneX + supportZoneW;
    const fenceMinZ = Math.min(coreMinZ, northRoadZ - 19) - campusPad;
    const fenceMaxZ = Math.max(coreMaxZ, southRoadZ + 21) + campusPad;

    const highwayCenterX = fenceMinX - 8.6;
    const highwayWidth = 10.6;
    const outerMinX = highwayCenterX - 18;
    const outerMaxX = fenceMaxX + 16;
    const outerMinZ = fenceMinZ - 14;
    const outerMaxZ = fenceMaxZ + 14;
    const outerCx = (outerMinX + outerMaxX) / 2;
    const outerCz = (outerMinZ + outerMaxZ) / 2;
    const outerW = outerMaxX - outerMinX;
    const outerD = outerMaxZ - outerMinZ;

    // --- 3. Seamless Outer Meadow Backdrop (blends into #e4edf0 scene background) ---
    const fadeTex = trackTex(makeMeadowFadeTexture('#dde8dc', '#e4edf0'));
    const fadeMatParams = {
        color: fadeTex ? '#ffffff' : '#dde8dc',
        depthWrite: false,
    };
    if (fadeTex) fadeMatParams.map = fadeTex;
    const fadeMat = trackMat(new THREE.MeshBasicMaterial(fadeMatParams));
    const outerGround = new THREE.Mesh(outerPlaneGeom, fadeMat);
    outerGround.position.set(outerCx, -0.11, outerCz);
    outerGround.scale.set(outerW + 78, 1, outerD + 72);
    outerGround.renderOrder = -2;
    envRoot.add(outerGround);

    // Subtle neighboring agricultural field stripes (Maewong district atmosphere)
    const fieldColors = ['#d7e4d3', '#cfdccc', '#dae6d6'];
    for (let i = 0; i < 4; i++) {
        flatRect(fenceMaxX + 10 + i * 3.8, -0.095, outerCz, 3.2, 0.015, outerD * 0.72, fieldColors[i % fieldColors.length]);
    }
    for (let i = 0; i < 3; i++) {
        flatRect(highwayCenterX - 12 - i * 3.6, -0.095, outerCz, 3.0, 0.015, outerD * 0.68, fieldColors[(i + 1) % fieldColors.length]);
    }
    for (let i = 0; i < 5; i++) {
        const fz = fenceMaxZ + 6 + i * 2.5;
        flatRect((coreMinX + coreMaxX) / 2 + 12, -0.095, fz, Math.min(85, outerW * 0.55), 0.015, 2.0, fieldColors[i % fieldColors.length]);
    }

    // Main inside-fence hospital grass base
    const campusW = fenceMaxX - fenceMinX;
    const campusD = fenceMaxZ - fenceMinZ;
    const campusCx = (fenceMinX + fenceMaxX) / 2;
    const campusCz = (fenceMinZ + fenceMaxZ) / 2;
    flatRect(campusCx, -0.11, campusCz, campusW, 0.04, campusD, '#d9e7d6');

    // --- 4. Highway 3504 (ถนนหน้าโรงพยาบาล, running N-S along West edge) ---
    const hwyLen = outerD + 16;
    // Roadside concrete shoulders / sidewalk
    flatRect(highwayCenterX, -0.06, outerCz, highwayWidth + 4.4, 0.03, hwyLen, '#cfd9d5');
    // Asphalt road surface
    flatRect(highwayCenterX, -0.045, outerCz, highwayWidth, 0.03, hwyLen, '#6e7d79');
    // Solid white edge lines
    markRect(highwayCenterX - highwayWidth / 2 + 0.55, -0.025, outerCz, 0.16, hwyLen - 2, '#e4ebe8');
    markRect(highwayCenterX + highwayWidth / 2 - 0.55, -0.025, outerCz, 0.16, hwyLen - 2, '#e4ebe8');
    // Warm cream dashed center lane line
    addDashedLine(highwayCenterX, outerMinZ - 6, highwayCenterX, outerMaxZ + 6, 3.2, 2.8, 0.2, '#f0e5bc', -0.022);
    // Gate curb cut apron connecting Highway 3504 into hospital Main Gate
    const gateZ = northRoadZ;
    const gateHalfOpen = 4.6;
    flatRect(fenceMinX - 1.7, -0.042, gateZ, 7.6, 0.035, gateHalfOpen * 2 + 1.2, '#82918d');
    // Zebra crosswalk right across the hospital entrance driveway (pedestrians along Highway 3504 sidewalk)
    addZebraCrosswalk(fenceMinX - 2.6, gateZ, 2.6, gateHalfOpen * 2 - 1.0, 'x');
    // Roadside utility/power poles on opposite (west) side of Highway 3504
    for (let z = fenceMinZ + 4; z <= fenceMaxZ - 4; z += 24) {
        addPowerPole(highwayCenterX - highwayWidth / 2 - 3.6, z);
    }
    // Opposite roadside trees & shrubs
    for (let z = fenceMinZ - 2, i = 0; z <= fenceMaxZ + 4; z += 13, i++) {
        addTree(highwayCenterX - highwayWidth / 2 - 6.8 - (i % 2) * 2.2, z, 0.95 + (i % 3) * 0.16, i);
        addShrub(highwayCenterX - highwayWidth / 2 - 4.4, z + 4.5, 0.85, false);
    }
    addTag('ทล. 3504', highwayCenterX, 0.65, admin ? admin.cz : campusCz, 'mf-landmark-tag is-road', '#5f706c', 'ทางหลวงหมายเลข 3504 (ถนนหน้าโรงพยาบาลแม่วงก์)');

    // --- 4b. Animated Traffic on Highway 3504 (Thai left-hand lanes: -Z on west, +Z on east) ---
    const trafficCars = [];
    const trafficMinZ = outerMinZ - 8;
    const trafficMaxZ = outerMaxZ + 8;
    const trafficSpanZ = Math.max(40, trafficMaxZ - trafficMinZ);
    const trafficMatCache = new Map();
    const getTrafficMat = (color) => {
        if (!trafficMatCache.has(color)) {
            trafficMatCache.set(color, trackMat(new THREE.MeshLambertMaterial({ color })));
        }
        return trafficMatCache.get(color);
    };
    const addTrafficVehicle = (cfg) => {
        const g = new THREE.Group();
        const isAmb = cfg.kind === 'ambulance';
        const isSuv = cfg.kind === 'suv';
        const bodyLen = isAmb ? 4.8 : (isSuv ? 4.4 : 4.0);
        const bodyW = isAmb ? 2.1 : 1.9;
        const bodyH = isAmb ? 1.42 : (isSuv ? 0.88 : 0.72);
        const bodyY = isAmb ? 0.9 : (isSuv ? 0.66 : 0.56);

        const mkPart = (w, h, d, color, px, py, pz) => {
            const m = new THREE.Mesh(sharedBox, getTrafficMat(color));
            m.scale.set(w, h, d);
            m.position.set(px, py, pz);
            m.castShadow = false;
            m.receiveShadow = false;
            g.add(m);
            return m;
        };

        // Main body
        mkPart(bodyW, bodyH, bodyLen, cfg.color, 0, bodyY, 0);
        if (isAmb) {
            // Windshield + red/teal stripes + roof cross & blue beacon
            mkPart(1.86, 0.56, 0.88, '#628fa3', 0, 1.18, 1.82);
            mkPart(bodyW + 0.05, 0.16, 4.1, '#dc2626', 0, 0.74, -0.08);
            mkPart(bodyW + 0.05, 0.11, 4.1, '#0f766e', 0, 0.56, -0.08);
            mkPart(0.84, 0.04, 0.24, '#dc2626', 0, 1.63, -0.45);
            mkPart(0.24, 0.04, 0.84, '#dc2626', 0, 1.63, -0.45);
            mkPart(1.22, 0.16, 0.28, '#2563eb', 0, 1.72, 1.4);
        } else {
            // Cabin glass & roof cap
            const cabLen = isSuv ? 2.55 : 2.05;
            const cabH = isSuv ? 0.64 : 0.56;
            const cabY = bodyY + bodyH / 2 + cabH / 2 - 0.04;
            const cabZ = isSuv ? -0.25 : -0.18;
            mkPart(bodyW - 0.28, cabH, cabLen, '#b8ced8', 0, cabY, cabZ);
            mkPart(bodyW - 0.32, 0.08, cabLen - 0.18, cfg.color, 0, cabY + cabH / 2 + 0.02, cabZ);
        }
        // Headlights (+Z front) and taillights (-Z rear)
        const hlY = isAmb ? 0.62 : 0.5;
        mkPart(0.38, 0.14, 0.08, '#fef3c7', -0.62, hlY, bodyLen / 2 + 0.02);
        mkPart(0.38, 0.14, 0.08, '#fef3c7', 0.62, hlY, bodyLen / 2 + 0.02);
        mkPart(0.38, 0.14, 0.08, '#ef4444', -0.62, hlY, -bodyLen / 2 - 0.02);
        mkPart(0.38, 0.14, 0.08, '#ef4444', 0.62, hlY, -bodyLen / 2 - 0.02);
        // 4 wheels
        const wzOff = bodyLen * 0.31;
        const wxOff = bodyW * 0.49;
        for (const wx of [-wxOff, wxOff]) {
            for (const wz of [-wzOff, wzOff]) {
                mkPart(0.24, 0.52, 0.64, '#334155', wx, 0.26, wz);
            }
        }

        const dir = cfg.dir >= 0 ? 1 : -1;
        const laneX = highwayCenterX + (dir > 0 ? 2.65 : -2.65);
        const startZ = trafficMinZ + (cfg.offset * trafficSpanZ);
        g.position.set(laneX, -0.02, startZ);
        g.rotation.y = dir > 0 ? 0 : Math.PI;
        envRoot.add(g);
        createdGroups.push(g);
        trafficCars.push({ group: g, dir, speed: cfg.speed, z: startZ });
    };

    const trafficDefs = [
        // Southbound (+Z, east lane — Thai left-hand traffic)
        { kind: 'sedan', color: '#f8fafc', dir: 1, speed: 7.8, offset: 0.10 },
        { kind: 'ambulance', color: '#ffffff', dir: 1, speed: 9.2, offset: 0.44 },
        { kind: 'suv', color: '#5fa39d', dir: 1, speed: 8.1, offset: 0.78 },
        // Northbound (-Z, west lane — Thai left-hand traffic)
        { kind: 'sedan', color: '#cbd5e1', dir: -1, speed: 8.4, offset: 0.22 },
        { kind: 'suv', color: '#e6d5b8', dir: -1, speed: 7.6, offset: 0.56 },
        { kind: 'sedan', color: '#7aa6c2', dir: -1, speed: 8.9, offset: 0.88 },
    ];
    trafficDefs.forEach(addTrafficVehicle);

    const updateTraffic = (dt) => {
        if (!dt || !trafficCars.length) return;
        const safeDt = Math.min(Math.max(dt, 0), 0.1);
        for (const car of trafficCars) {
            car.z += car.dir * car.speed * safeDt;
            if (car.dir > 0 && car.z > trafficMaxZ) {
                car.z = trafficMinZ - 4;
            } else if (car.dir < 0 && car.z < trafficMinZ) {
                car.z = trafficMaxZ + 4;
            }
            car.group.position.z = car.z;
        }
    };

    // --- 5. Perimeter Fence / Wall with pillars & clear Gate openings ---
    const addFenceSegment = (x1, z1, x2, z2) => {
        const dx = x2 - x1;
        const dz = z2 - z1;
        const len = Math.hypot(dx, dz);
        if (len < 0.8) return;
        const cx = (x1 + x2) / 2;
        const cz = (z1 + z2) / 2;
        const ry = Math.atan2(dx, dz);
        // Low cream wall
        solidRect(cx, 0.25, cz, 0.34, 0.66, len, '#ecefe9', ry);
        // Subtle dark-sage top rail bar
        solidRect(cx, 0.82, cz, 0.1, 0.08, len, '#6c877f', ry);
        // Pillars every ~10m
        const pillars = Math.max(1, Math.round(len / 10));
        for (let i = 0; i <= pillars; i++) {
            const t = i / pillars;
            const px = x1 + dx * t;
            const pz = z1 + dz * t;
            solidRect(px, 0.52, pz, 0.54, 1.18, 0.54, '#e3e8e2');
            solidRect(px, 1.14, pz, 0.66, 0.1, 0.66, '#cbd5cf');
        }
    };

    // West fence (Highway 3504 frontage) split by Main Entrance/Exit Gate
    addFenceSegment(fenceMinX, fenceMinZ, fenceMinX, gateZ - gateHalfOpen);
    addFenceSegment(fenceMinX, gateZ + gateHalfOpen, fenceMinX, fenceMaxZ);
    // North & South fences
    addFenceSegment(fenceMinX, fenceMinZ, fenceMaxX, fenceMinZ);
    addFenceSegment(fenceMinX, fenceMaxZ, fenceMaxX, fenceMaxZ);
    // East fence split by subtle back service gate aligned with northRoadZ
    addFenceSegment(fenceMaxX, fenceMinZ, fenceMaxX, gateZ - 3.0);
    addFenceSegment(fenceMaxX, gateZ + 3.0, fenceMaxX, fenceMaxZ);

    // Tall gate pillars framing Main Gate
    for (const side of [-1, 1]) {
        const pz = gateZ + side * gateHalfOpen;
        solidRect(fenceMinX, 1.05, pz, 0.85, 2.25, 0.85, '#f2f4ef');
        solidRect(fenceMinX, 2.22, pz, 1.05, 0.2, 1.05, '#c46c41');
        markings.add(fenceMinX, 2.42, pz, 0.3, 0.2, 0.3, '#fff4cf');
    }

    // --- 6. Internal Paved Road Network ---
    const frontLaneX = coreMinX - 8.2;
    const roadW = 5.4;

    // 6a. North E-W Main Access Road (Main Gate -> between Thai/Rehab and Admin/IPD -> East service lane)
    const northRoadLen = eastServiceLaneX - fenceMinX + 2.4;
    const northRoadCx = (fenceMinX + eastServiceLaneX + 2.4) / 2;
    flatRect(northRoadCx, -0.04, northRoadZ, northRoadLen, 0.032, roadW + 0.9, '#d8e1dc');
    flatRect(northRoadCx, -0.03, northRoadZ, northRoadLen, 0.03, roadW, '#98a7a3');
    addDashedLine(fenceMinX + 5.5, northRoadZ, eastServiceLaneX, northRoadZ, 2.2, 2.0, 0.14, '#eff4f2', -0.01);

    // 6b. Front Apron N-S Spine Road (northRoad -> admin porch drop-off -> southRoad & south parking)
    const frontRoadMinZ = northRoadZ - roadW / 2;
    const frontRoadMaxZ = (anniv ? southRoadZ + 14 : midMaxZ + 10);
    const frontRoadLen = frontRoadMaxZ - frontRoadMinZ;
    const frontRoadCz = (frontRoadMinZ + frontRoadMaxZ) / 2;
    flatRect(frontLaneX, -0.04, frontRoadCz, roadW + 0.8, 0.032, frontRoadLen, '#d8e1dc');
    flatRect(frontLaneX, -0.03, frontRoadCz, roadW, 0.03, frontRoadLen, '#98a7a3');
    addDashedLine(frontLaneX, northRoadZ + 3, frontLaneX, frontRoadMaxZ - 1.5, 2.2, 2.0, 0.14, '#eff4f2', -0.01);

    // 6c. South E-W Lane (frontLane -> between Admin/IPD and Anniv/Pond -> East service lane)
    const southRoadLen = eastServiceLaneX - frontLaneX + 2.4;
    const southRoadCx = (frontLaneX + eastServiceLaneX + 2.4) / 2;
    flatRect(southRoadCx, -0.04, southRoadZ, southRoadLen, 0.032, roadW - 0.3, '#d8e1dc');
    flatRect(southRoadCx, -0.03, southRoadZ, southRoadLen, 0.03, roadW - 0.9, '#98a7a3');
    addDashedLine(frontLaneX + 2, southRoadZ, eastServiceLaneX, southRoadZ, 2.2, 2.0, 0.12, '#eff4f2', -0.01);

    // 6d. East Service Lane (northRoad -> IPD east / support buildings -> southRoad)
    const eastRoadMinZ = northRoadZ - 2.6;
    const eastRoadMaxZ = southRoadZ + 2.6;
    const eastRoadLen = eastRoadMaxZ - eastRoadMinZ;
    const eastRoadCz = (eastRoadMinZ + eastRoadMaxZ) / 2;
    flatRect(eastServiceLaneX, -0.04, eastRoadCz, 5.2, 0.032, eastRoadLen, '#d8e1dc');
    flatRect(eastServiceLaneX, -0.03, eastRoadCz, 4.4, 0.03, eastRoadLen, '#9eaead');
    // Connection spur out east service gate
    flatRect((eastServiceLaneX + fenceMaxX) / 2 + 1, -0.03, gateZ, fenceMaxX - eastServiceLaneX + 3, 0.03, 4.4, '#9eaead');

    // --- 7. Main Gate Median, Guardhouse (ป้อมยาม), Boom Barriers & Directional Arrows ---
    const inLaneZ = gateZ + 1.8;
    const outLaneZ = gateZ - 1.8;
    // Central raised median splitter island
    solidRect(fenceMinX + 2.0, 0.08, gateZ, 5.2, 0.24, 0.72, '#e2e9e5');
    markRect(fenceMinX + 2.0, 0.21, gateZ, 4.8, 0.18, '#d9b54e');
    // Boom barrier arms (raised angle hint on IN lane, closed/angled low on guardhouse side)
    solidRect(fenceMinX + 1.2, 0.56, gateZ, 0.28, 1.0, 0.28, '#e07a3d');
    solidRect(fenceMinX + 1.2, 0.96, inLaneZ - 0.15, 0.08, 0.08, 2.7, '#f7f9f8');
    solidRect(fenceMinX + 1.2, 0.96, inLaneZ - 0.55, 0.1, 0.1, 0.65, '#d9534f');
    solidRect(fenceMinX + 1.2, 0.96, outLaneZ + 0.15, 0.08, 0.08, 2.7, '#f7f9f8');
    solidRect(fenceMinX + 1.2, 0.96, outLaneZ + 0.55, 0.1, 0.1, 0.65, '#2b9a8a');

    // Ground directional IN/OUT arrows
    addArrow(fenceMinX + 2.6, -0.008, inLaneZ, 0.85, '#1f9c88', Math.PI / 2); // pointing EAST (+X) IN
    addArrow(fenceMinX + 7.2, -0.008, inLaneZ, 0.75, '#1f9c88', Math.PI / 2);
    addArrow(fenceMinX + 2.6, -0.008, outLaneZ, 0.85, '#d98f3f', -Math.PI / 2); // pointing WEST (-X) OUT
    addArrow(fenceMinX + 7.2, -0.008, outLaneZ, 0.75, '#d98f3f', -Math.PI / 2);

    // Front apron directional arrows (turn south into drop-off)
    addArrow(frontLaneX + 1.1, -0.008, northRoadZ + 6.5, 0.68, '#1f9c88', 0);
    addArrow(frontLaneX - 1.1, -0.008, southRoadZ - 5.5, 0.68, '#d98f3f', Math.PI);

    // Gate compact pills
    addTag('→ ทางเข้า', fenceMinX - 0.3, 1.9, inLaneZ, 'mf-gate-tag is-entry', '#1e8a7a', 'ประตูทางเข้าหลัก · ถนน 3504');
    addTag('← ทางออก', fenceMinX - 0.3, 1.9, outLaneZ, 'mf-gate-tag is-exit', '#b06b2e', 'ประตูทางออกหลัก · ถนน 3504');

    // Guardhouse (ป้อมยาม) north of main gate driveway, safely clear of thaiRect
    const guardX = Math.min(coreMinX - 5.2, fenceMinX + 6.8);
    const guardZ = gateZ - 4.7;
    solidRect(guardX, 0.08, guardZ, 3.6, 0.16, 2.9, '#d6dedb');
    solidRect(guardX, 1.22, guardZ, 3.0, 2.2, 2.3, '#f6f5ee');
    // Wraparound guardhouse windows
    markRect(guardX, 1.5, guardZ + 1.16, 2.4, 0.08, '#668fa0');
    solidRect(guardX - 1.52, 1.5, guardZ, 0.06, 0.82, 1.65, '#668fa0');
    solidRect(guardX + 1.52, 1.5, guardZ, 0.06, 0.82, 1.65, '#668fa0');
    // Terracotta pitched roof echoing real guardhouse
    const guardRoofGeom = trackGeom(makePitchedRoofGeometry(4.1, 3.4, 1.05, 'x'));
    const guardRoofMat = trackMat(new THREE.MeshLambertMaterial({ color: '#c46c43' }));
    const guardRoof = new THREE.Mesh(guardRoofGeom, guardRoofMat);
    guardRoof.position.set(guardX, 2.3, guardZ);
    guardRoof.castShadow = true;
    guardRoof.receiveShadow = true;
    envRoot.add(guardRoof);
    addTag('ป้อมยาม', guardX, 3.65, guardZ, 'mf-landmark-tag', '#a86442', 'ป้อมยามรักษาความปลอดภัย ประตูหลัก');

    // Entrance bus/visitor shelter just south of gate (from campus-tour/data.js 'entrance-shelter')
    const shX = fenceMinX + 3.8;
    const shZ = gateZ + 6.8;
    flatRect(shX, 0.015, shZ, 3.4, 0.06, 4.4, '#dde5e1');
    for (const sx of [-1.4, 1.4]) {
        for (const sz of [-1.8, 1.8]) {
            solidRect(shX + sx, 1.1, shZ + sz, 0.12, 2.2, 0.12, '#eef3f2');
        }
    }
    solidRect(shX, 2.26, shZ, 3.8, 0.14, 4.8, '#b8c8cc');
    addBench(shX + 0.5, shZ, Math.PI / 2);

    // --- 8. Parking Lots (Front, Central + Covered Shelter, South) & Ambulance ---
    // 8a. ลานจอดรถหน้าตึกอำนวยการ (Front West Apron)
    const frontLotMinX = fenceMinX + 1.8;
    const frontLotMaxX = frontLaneX - 3.3;
    const frontLotW = Math.max(8, frontLotMaxX - frontLotMinX);
    const frontLotCx = (frontLotMinX + frontLotMaxX) / 2;
    const frontLotMinZ = northRoadZ + 11.0;
    const frontLotMaxZ = midMaxZ + 1.0;
    const frontLotD = Math.max(10, frontLotMaxZ - frontLotMinZ);
    const frontLotCz = (frontLotMinZ + frontLotMaxZ) / 2;

    flatRect(frontLotCx, -0.025, frontLotCz, frontLotW, 0.032, frontLotD, '#b7c2be');
    // Border curb
    flatRect(frontLotMinX - 0.15, 0.01, frontLotCz, 0.3, 0.08, frontLotD + 0.3, '#d7e0dc');
    // Painted perpendicular parking stalls along west edge of front lot
    const frontStalls = Math.max(3, Math.floor((frontLotD - 2.0) / 3.1));
    for (let i = 0; i <= frontStalls; i++) {
        const sz = frontLotMinZ + 1.0 + i * ((frontLotD - 2.0) / frontStalls);
        markRect(frontLotCx + 0.4, -0.005, sz, Math.min(5.2, frontLotW - 1.2), 0.12, '#f2f6f4');
    }
    // Wheelchair/accessible priority bay near front entrance
    if (frontStalls >= 3) {
        const wBayZ = frontLotMinZ + 1.0 + 0.5 * ((frontLotD - 2.0) / frontStalls);
        markRect(frontLotCx + 0.6, -0.006, wBayZ, Math.min(4.6, frontLotW - 1.8), 2.35, '#4b93bf');
        markRect(frontLotCx + 0.6, -0.003, wBayZ, 0.85, 0.85, '#f4f8fa');
    }
    // Clean low-poly parked cars
    const carColors = ['#eef2f3', '#b8cdd9', '#d9d5cc', '#c7d6cd'];
    if (frontStalls >= 4) {
        addParkedCar(frontLotCx + 0.4, frontLotMinZ + 1.0 + 1.5 * ((frontLotD - 2.0) / frontStalls), carColors[0], Math.PI / 2);
        addParkedCar(frontLotCx + 0.4, frontLotMinZ + 1.0 + 2.5 * ((frontLotD - 2.0) / frontStalls), carColors[1], Math.PI / 2);
        if (frontStalls >= 6) {
            addParkedCar(frontLotCx + 0.4, frontLotMinZ + 1.0 + 4.5 * ((frontLotD - 2.0) / frontStalls), carColors[2], Math.PI / 2);
        }
    }
    // Ambulance (รถพยาบาลฉุกเฉิน) near the ER side / south-west of front apron drop-off
    if (admin) {
        addAmbulance(frontLaneX + 1.0, admin.maxZ - 4.2, 0);
    }
    addTag('ลานจอดรถหน้าตึก', frontLotCx, 0.65, frontLotCz, 'mf-landmark-tag', '#5d767c', 'ลานจอดรถหน้าตึกอำนวยการ');

    // 8b. ลานจอดรถด้านล่าง (South Parking Lot west of ตึกแอมพาส 40ปี)
    const southLotMinZ = southRoadZ + 2.8;
    const southLotMaxZ = Math.min(fenceMaxZ - 2.5, (anniv ? anniv.maxZ : southRoadZ + 19) - 1.0);
    const southLotD = southLotMaxZ - southLotMinZ;
    if (southLotD >= 8) {
        const southLotMinX = fenceMinX + 2.2;
        const southLotCz = (southLotMinZ + southLotMaxZ) / 2;
        const southLotW = Math.max(10, frontLaneX + 1.5 - southLotMinX);
        const southLotCx = southLotMinX + southLotW / 2;
        flatRect(southLotCx, -0.025, southLotCz, southLotW, 0.032, southLotD, '#b7c2be');
        const southStalls = Math.max(2, Math.floor((southLotD - 1.6) / 3.2));
        for (let i = 0; i <= southStalls; i++) {
            const sz = southLotMinZ + 0.8 + i * ((southLotD - 1.6) / southStalls);
            markRect(southLotMinX + 3.2, -0.005, sz, 4.8, 0.12, '#f2f6f4');
        }
        // Covered motorcycle/staff parking bay along west side (matches data.js 'parking-south')
        const msW = 4.6;
        const msD = Math.min(southLotD - 1.8, 12.0);
        const msX = fenceMinX + 4.8;
        for (const px of [-msW / 2 + 0.25, msW / 2 - 0.25]) {
            for (const pz of [-msD / 2 + 0.4, 0, msD / 2 - 0.4]) {
                solidRect(msX + px, 1.15, southLotCz + pz, 0.14, 2.3, 0.14, '#e6eceb');
            }
        }
        solidRect(msX, 2.35, southLotCz, msW + 0.4, 0.16, msD + 0.4, '#c7d3d5');
        if (southStalls >= 3) {
            addParkedCar(southLotCx + 2.2, southLotMinZ + 0.8 + 1.5 * ((southLotD - 1.6) / southStalls), carColors[3], Math.PI / 2);
        }
        addTag('ลานจอดรถล่าง', southLotCx, 0.65, southLotCz, 'mf-landmark-tag', '#5d767c', 'ลานจอดรถด้านล่าง ใกล้ตึกแอมพาส 40ปี');
    }

    // 8c. ลานจอดรถกลาง + โรงจอดรถมีหลังคา + ห้อง พขร (North-East of Rehab / North of Admin-IPD road)
    const eastOfNorthBuildings = Math.max(rehab ? rehab.maxX : -Infinity, thai ? thai.maxX : -Infinity);
    const northLotStartX = Number.isFinite(eastOfNorthBuildings) ? eastOfNorthBuildings + 5.5 : (coreMinX + 10);
    const northLotEndX = (ipd ? ipd.maxX : coreMaxX) - 2.0;
    const northLotW = northLotEndX - northLotStartX;
    const northLotMinZ = fenceMinZ + 3.0;
    const northLotMaxZ = northRoadZ - 3.6;
    const northLotD = northLotMaxZ - northLotMinZ;

    if (northLotW >= 18 && northLotD >= 12) {
        const midLotCx = northLotStartX + Math.min(38, northLotW * 0.56) / 2;
        const midLotW = Math.min(38, northLotW * 0.56);
        const midLotCz = (northLotMinZ + 4.5 + northLotMaxZ) / 2;
        const midLotD = Math.max(10, northLotMaxZ - (northLotMinZ + 4.5));
        flatRect(midLotCx, -0.025, midLotCz, midLotW, 0.032, midLotD, '#b7c2be');
        // Painted bays
        const midCols = Math.max(3, Math.floor((midLotW - 2.4) / 3.0));
        for (let i = 0; i <= midCols; i++) {
            const sx = midLotCx - midLotW / 2 + 1.2 + i * ((midLotW - 2.4) / midCols);
            markRect(sx, -0.005, midLotCz - midLotD / 4 + 0.4, 0.12, 4.6, '#f2f6f4');
            markRect(sx, -0.005, midLotCz + midLotD / 4 - 0.4, 0.12, 4.6, '#f2f6f4');
        }
        // Covered parking shelter (โรงจอดรถมีหลังคา — two neat stone/silver bays from data.js)
        const shW = Math.max(12, midLotW - 4.0);
        const shD = 4.6;
        const shBayZ = northLotMinZ + 8.0;
        if (shBayZ + shD < northLotMaxZ - 1.5) {
            const postsX = Math.max(2, Math.round(shW / 6.5));
            for (let i = 0; i <= postsX; i++) {
                const px = midLotCx - shW / 2 + i * (shW / postsX);
                for (const side of [-1, 1]) {
                    solidRect(px, 1.28, shBayZ + side * (shD / 2 - 0.2), 0.16, 2.56, 0.16, '#dbe3e2');
                }
            }
            solidRect(midLotCx, 2.6, shBayZ, shW + 0.5, 0.16, shD + 0.5, '#c6cfcc');
            solidRect(midLotCx, 2.74, shBayZ, shW + 0.1, 0.12, 0.4, '#aeb8b6');
            addTag('โรงจอดรถ', midLotCx, 3.3, shBayZ, 'mf-landmark-tag', '#627270', 'โรงจอดรถมีหลังคา');
        }
        // A couple of parked cars in central lot
        addParkedCar(midLotCx - midLotW / 4, midLotCz + midLotD / 4 - 0.4, carColors[1], 0);
        addParkedCar(midLotCx + midLotW / 4 - 1.2, midLotCz + midLotD / 4 - 0.4, carColors[0], 0);
        addTag('ลานจอดรถกลาง', midLotCx, 0.65, northLotMaxZ - 1.2, 'mf-landmark-tag', '#5d767c', 'ลานจอดรถกลาง');

        // ห้อง พขร (Driver's room) subtle support silhouette north of covered parking
        if (northLotD >= 19) {
            addSupportBuilding('ห้อง พขร', midLotCx - midLotW * 0.22, northLotMinZ + 2.2, 8.8, 3.6, 2.4, '#c6cec9');
        }
    }

    // --- 9. Support Building Silhouettes East of IPD (คลังยา, จ่ายกลาง, โรงครัว) ---
    const supX = eastServiceLaneX + 10.6;
    const supW = 11.4;
    addSupportBuilding('คลังยา', supX, midMinZ + 3.5, supW, 8.2, 3.0, '#c6d1d3');
    addSupportBuilding('จ่ายกลาง', supX, (midMinZ + midMaxZ) / 2 + 1.0, supW, 8.4, 3.1, '#c0cbce');
    addSupportBuilding('โรงครัว', supX, midMaxZ - 1.5, supW, 8.6, 2.9, '#b1bfc4');

    // Subtle residential/zone divider curb east of support buildings (inspired by reference.png blue divider)
    markRect(fenceMaxX - 1.2, -0.02, campusCz, 0.35, campusD - 4, '#8db9cf');

    // --- 10. Maewong Admin Front Porch Canopy (echoing real admin-front.jpg!) ---
    if (admin) {
        const porchX = admin.minX - 2.3;
        const porchZ = admin.wingZ;
        // Concrete landing apron between drop-off lane and admin west door
        flatRect(admin.minX - 2.75, 0.014, admin.cz, 5.5, 0.04, admin.bd + 0.4, '#ebf0ee');
        // Low white planter wall with lush green-and-yellow flowering hedge (iconic in admin-front.jpg!)
        solidRect(admin.minX - 4.75, 0.26, admin.wingZ - 6.8, 0.9, 0.52, 8.2, '#f5f8f7');
        solidRect(admin.minX - 4.75, 0.26, admin.wingZ + 6.8, 0.9, 0.52, 8.2, '#f5f8f7');
        addHedgeRun(admin.minX - 4.75, admin.wingZ - 10.6, admin.minX - 4.75, admin.wingZ - 3.0, 0.68, 0.72, true);
        addHedgeRun(admin.minX - 4.75, admin.wingZ + 3.0, admin.minX - 4.75, admin.wingZ + 10.6, 0.68, 0.72, true);
        // White porch columns
        for (const cz of [-4.4, -2.0, 2.0, 4.4]) {
            solidRect(admin.minX - 4.3, 1.45, porchZ + cz, 0.34, 2.9, 0.34, '#f7faf9');
        }
        // Peach-cream lintel fascia board matching admin-front.jpg!
        solidRect(admin.minX - 4.15, 2.86, porchZ, 0.52, 0.85, 9.6, '#edd0be');
        // Flat wing awning fascia flanking the central gable
        for (const side of [-1, 1]) {
            solidRect(admin.minX - 2.85, 2.68, porchZ + side * 8.1, 3.2, 0.38, 6.2, '#f4f7f6');
            // Iconic curved silver barrel-vault canopies on left & right wings
            const vaultGeom = trackGeom(makeBarrelVaultGeometry(1.75, 3.4));
            vaultGeom.rotateY(Math.PI / 2);
            const vault = new THREE.Mesh(vaultGeom, matCanopyAccent);
            vault.position.set(admin.minX - 2.85, 2.75, porchZ + side * 12.6);
            envRoot.add(vault);
            // White rib arches flanking vault
            solidRect(admin.minX - 4.5, 1.4, porchZ + side * 11.2, 0.16, 2.8, 0.16, '#f4f8f7');
            solidRect(admin.minX - 4.5, 1.4, porchZ + side * 14.0, 0.16, 2.8, 0.16, '#f4f8f7');
        }
        // Warm terracotta-orange hipped gable roof on central porch (Maewong Hospital signature!)
        const gableGeom = trackGeom(makeGableRoofGeometry(10.6, 5.4, 2.15));
        gableGeom.rotateY(Math.PI / 2);
        const gableMat = trackMat(new THREE.MeshLambertMaterial({ color: '#d87846' }));
        const gable = new THREE.Mesh(gableGeom, gableMat);
        gable.position.set(porchX, 3.22, porchZ);
        gable.castShadow = true;
        gable.receiveShadow = true;
        envRoot.add(gable);
        // Roof ridge trim
        solidRect(porchX, 5.36, porchZ, 5.5, 0.16, 0.24, '#be5e30');

        // Front walkway + zebra crosswalk from front parking apron -> admin porch
        const walkZ = admin.wingZ;
        addZebraCrosswalk(frontLaneX, walkZ, roadW - 0.6, 3.2, 'x');
        flatRect((frontLotMaxX + frontLaneX - 2.7) / 2, 0.012, walkZ, 3.8, 0.03, 3.4, '#eef3f0');
        addArrow(frontLaneX - 3.6, 0.036, walkZ, 0.55, '#218779', Math.PI / 2);

        // Iconic Flagpole (เสาธง) on the landscaped north-west front lawn corner (clear of barrel vault & road)
        const flagX = admin.minX - 3.2;
        const flagZ = admin.minZ - 1.3;
        flatRect(flagX, 0.03, flagZ, 3.6, 0.12, 3.6, '#e3ebe4');
        solidRect(flagX, 0.24, flagZ, 1.4, 0.34, 1.4, '#f0f4f2');
        trunks.add(flagX, 4.45, flagZ, 0.085, 8.6, 0.085, '#f2f6f5');
        spheres.add(flagX, 8.85, flagZ, 0.16, 0.16, 0.16, '#d9b54e');
        // Thai national tricolor flag (red-white-blue-white-red)
        const fz = flagZ + 0.02;
        const fx = flagX + 0.92;
        solidRect(fx, 8.42, fz, 1.72, 0.18, 0.04, '#b82d38');
        solidRect(fx, 8.24, fz, 1.72, 0.18, 0.04, '#f5f8f9');
        solidRect(fx, 7.97, fz, 1.72, 0.36, 0.04, '#243a73');
        solidRect(fx, 7.70, fz, 1.72, 0.18, 0.04, '#f5f8f9');
        solidRect(fx, 7.52, fz, 1.72, 0.18, 0.04, '#b82d38');

        // Admin west IN door mat + east exit canopy (only add full awning when no covered IPD bridge occupies it)
        addDoorCanopy(admin.minX, admin.wingZ, 'west', '#289789', false);
        if (!ipd) {
            addDoorCanopy(admin.maxX, admin.wingZ, 'east', '#289789', true);
        } else {
            markRect(admin.maxX - 0.7, 0.056, admin.wingZ, 1.15, 2.75, '#359c8b');
            addArrow(admin.maxX + 1.2, 0.042, admin.wingZ, 0.48, '#289789', Math.PI / 2);
        }
    }

    // --- 11. Connected Covered Walkways & Crossings Across All 5 Buildings ---
    const walkwayNodes = {};
    const walkwayEdges = [];
    const setNode = (id, x, z, type = 'junction') => { walkwayNodes[id] = { x, z, type }; };

    setNode('main_gate_in', fenceMinX, inLaneZ, 'gate');
    setNode('main_gate_out', fenceMinX, outLaneZ, 'gate');
    setNode('north_road_west', frontLaneX, northRoadZ, 'road');
    setNode('north_road_east', eastServiceLaneX, northRoadZ, 'road');
    setNode('south_road_west', frontLaneX, southRoadZ, 'road');
    setNode('south_road_east', eastServiceLaneX, southRoadZ, 'road');
    walkwayEdges.push(['main_gate_in', 'north_road_west', 'road']);
    walkwayEdges.push(['north_road_west', 'main_gate_out', 'road']);
    walkwayEdges.push(['north_road_west', 'south_road_west', 'road']);
    walkwayEdges.push(['north_road_west', 'north_road_east', 'road']);
    walkwayEdges.push(['south_road_west', 'south_road_east', 'road']);
    walkwayEdges.push(['north_road_east', 'south_road_east', 'road']);

    if (admin) {
        setNode('admin_west', admin.minX, admin.wingZ, 'door');
        setNode('admin_east', admin.maxX, admin.wingZ, 'door');
        walkwayEdges.push(['north_road_west', 'admin_west', 'covered']);
        walkwayEdges.push(['admin_west', 'admin_east', 'covered']);
    }

    // Courtyard & covered bridge: Admin <-> IPD
    if (admin && ipd) {
        const lawnCx = (admin.maxX + ipd.minX) / 2;
        const lawnMinZ = Math.min(admin.minZ, ipd.minZ);
        const lawnMaxZ = Math.max(admin.maxZ, ipd.maxZ);
        const lawnD = lawnMaxZ - lawnMinZ;
        flatRect(lawnCx, -0.04, (lawnMinZ + lawnMaxZ) / 2, ipd.minX - admin.maxX, 0.08, lawnD, '#d4e7d6');
        addCoveredWalkway(admin.maxX, admin.wingZ, ipd.minX, ipd.wingZ, 4.0, '#2e8e94', 2.68);
        markRect(ipd.minX + 0.72, 0.056, ipd.wingZ, 1.15, 2.75, '#4b84ad');
        addDoorCanopy(ipd.maxX, ipd.wingZ, 'east', '#4b84ad', true);
        // Landscaped courtyard beds & benches
        addHedgeRun(lawnCx - 2.6, -4.4, lawnCx + 2.6, -4.4, 0.52, 0.65, true);
        addHedgeRun(lawnCx - 2.6, 4.4, lawnCx + 2.6, 4.4, 0.52, 0.65, true);
        addBench(lawnCx - 1.8, -6.2, 0);
        addBench(lawnCx + 1.8, 6.2, Math.PI);
        addTree(lawnCx, lawnMinZ + 3.2, 1.05, 1);
        addTree(lawnCx, lawnMaxZ - 3.2, 1.05, 2);
        // Connecting courtyard north/south sidewalks to north/south internal roads
        flatRect(lawnCx, 0.012, (lawnMinZ + northRoadZ + roadW / 2) / 2, 2.8, 0.03, Math.max(1, lawnMinZ - (northRoadZ + roadW / 2) + 0.5), '#eef3ef');
        flatRect(lawnCx, 0.012, (lawnMaxZ + southRoadZ - roadW / 2) / 2, 2.8, 0.03, Math.max(1, (southRoadZ - roadW / 2) - lawnMaxZ + 0.5), '#eef3ef');

        setNode('ipd_west', ipd.minX, ipd.wingZ, 'door');
        setNode('ipd_east', ipd.maxX, ipd.wingZ, 'door');
        walkwayEdges.push(['admin_east', 'ipd_west', 'covered']);
        walkwayEdges.push(['ipd_west', 'ipd_east', 'covered']);
        walkwayEdges.push(['ipd_east', 'north_road_east', 'footpath']);
    } else if (ipd) {
        addDoorCanopy(ipd.minX, ipd.wingZ, 'west', '#4b84ad', false);
        addDoorCanopy(ipd.maxX, ipd.wingZ, 'east', '#4b84ad', true);
        setNode('ipd_west', ipd.minX, ipd.wingZ, 'door');
        setNode('ipd_east', ipd.maxX, ipd.wingZ, 'door');
    }

    // North side covered footpath + zebra crosswalks: Admin <-> Thai & Rehab
    if (thai) {
        const doorX = thai.cx;
        addDoorCanopy(doorX, thai.maxZ, 'south', '#b56845', false);
        // Sidewalk apron along south face of Thai Med
        flatRect(thai.cx, 0.012, thai.maxZ + 1.4, thai.bw, 0.03, 2.8, '#f0f4f1');
        // Crosswalk across north internal road connecting directly to Admin north edge
        addZebraCrosswalk(doorX, northRoadZ, 3.4, roadW - 0.5, 'z');
        if (admin && doorX >= admin.minX && doorX <= admin.maxX) {
            flatRect(doorX, 0.012, (admin.minZ + northRoadZ + roadW / 2) / 2, 3.4, 0.03, Math.max(1.2, admin.minZ - (northRoadZ + roadW / 2) + 0.4), '#eef3ef');
            addCoveredWalkway(doorX, thai.maxZ + 0.4, doorX, thai.maxZ + 2.8, 3.4, '#b56845', 2.55);
            addCoveredWalkway(doorX, northRoadZ + roadW / 2 + 0.2, doorX, admin.minZ, 3.4, '#289789', 2.55);
        }
        setNode('thai_south', doorX, thai.maxZ, 'door');
        walkwayEdges.push(['thai_south', 'north_road_west', 'crosswalk']);
    }

    if (rehab) {
        const doorX = rehab.cx;
        addDoorCanopy(doorX, rehab.maxZ, 'south', '#c07b42', false);
        flatRect(rehab.cx, 0.012, rehab.maxZ + 1.4, rehab.bw, 0.03, 2.8, '#f0f4f1');
        addZebraCrosswalk(doorX, northRoadZ, 3.4, roadW - 0.5, 'z');
        if (admin && doorX >= admin.minX && doorX <= admin.maxX) {
            flatRect(doorX, 0.012, (admin.minZ + northRoadZ + roadW / 2) / 2, 3.4, 0.03, Math.max(1.2, admin.minZ - (northRoadZ + roadW / 2) + 0.4), '#eef3ef');
            addCoveredWalkway(doorX, rehab.maxZ + 0.4, doorX, rehab.maxZ + 2.8, 3.4, '#c07b42', 2.55);
            addCoveredWalkway(doorX, northRoadZ + roadW / 2 + 0.2, doorX, admin.minZ, 3.4, '#289789', 2.55);
        }
        // Covered/paved link between Thai Med and Rehab
        if (thai) {
            addCoveredWalkway(thai.maxX, thai.wingZ, rehab.minX, rehab.wingZ, 3.2, '#b8764c', 2.5);
            walkwayEdges.push(['thai_south', 'rehab_south', 'covered']);
        }
        // Footpath from central parking shelter to Rehab
        if (northLotW >= 18) {
            flatRect(rehab.maxX + 2.8, 0.012, rehab.maxZ + 1.4, 5.8, 0.03, 2.6, '#eef3ef');
        }
        setNode('rehab_south', doorX, rehab.maxZ, 'door');
        walkwayEdges.push(['rehab_south', 'north_road_west', 'crosswalk']);
    }

    // South side covered walkway + crosswalk: Admin <-> ตึกแอมพาส 40ปี
    if (anniv) {
        addDoorCanopy(anniv.cx, anniv.minZ, 'north', '#4b8f62', false);
        addDoorCanopy(anniv.minX, anniv.wingZ, 'west', '#4b8f62', false);
        // Sidewalk connecting south parking lot to Anniversary west entrance
        flatRect((frontLaneX + anniv.minX) / 2, 0.012, anniv.wingZ, Math.max(2.6, anniv.minX - frontLaneX + 1.2), 0.03, 3.2, '#eef3ef');
        addZebraCrosswalk(frontLaneX, anniv.wingZ, roadW - 0.6, 2.8, 'x');
        if (admin) {
            const linkX = Math.max(admin.minX + 3, Math.min(admin.maxX - 3, anniv.cx));
            addCoveredWalkway(linkX, admin.maxZ, linkX, southRoadZ - roadW / 2 + 0.1, 3.8, '#4b8f62', 2.55);
            addZebraCrosswalk(linkX, southRoadZ, 3.8, roadW - 1.1, 'z');
            addCoveredWalkway(linkX, southRoadZ + roadW / 2 - 0.1, linkX, anniv.minZ, 3.8, '#4b8f62', 2.55);
            addArrow(linkX, 0.036, (admin.maxZ + southRoadZ - roadW / 2) / 2, 0.45, '#4b8f62', 0);
            setNode('anniv_north', linkX, anniv.minZ, 'door');
            walkwayEdges.push(['admin_west', 'anniv_north', 'covered']);
        } else {
            setNode('anniv_north', anniv.cx, anniv.minZ, 'door');
        }
        walkwayEdges.push(['south_road_west', 'anniv_north', 'crosswalk']);
    }

    // Room-level subtle doorway threshold mat strips along internal corridors (if rooms provided)
    if (Array.isArray(ctx.rooms)) {
        for (const room of ctx.rooms) {
            if (!room || room.x == null || room.wingZ == null || room.side == null) continue;
            const ch = Number(ctx.corridorHalf || 3.8);
            const matZ = room.wingZ + room.side * (ch - 0.18);
            markRect(room.x, 0.064, matZ, 2.4, 0.48, room.isAdmit ? '#7ca8c7' : '#8ac6be');
        }
    }

    // --- 12. Scenic Pond (สระน้ำ) at Bottom-Right (matches reference.png!) ---
    let pondBounds = null;
    if (ipd || admin || anniv) {
        const pondLeft = anniv ? Math.max(anniv.maxX + 8.5, (ipd ? ipd.minX - 10 : admin.maxX - 18)) : (ipd ? ipd.minX : coreMaxX - 30);
        const pondRight = (ipd ? ipd.maxX - 2.0 : coreMaxX - 2.0);
        const pondW = Math.min(46, Math.max(18, pondRight - pondLeft));
        const pondCx = (pondLeft + Math.min(pondLeft + pondW, pondRight)) / 2;
        const pondD = 12.8;
        const pondZ = southRoadZ + 4.4 + pondD / 2;
        pondBounds = { minX: pondCx - pondW / 2, maxX: pondCx + pondW / 2, minZ: pondZ - pondD / 2, maxZ: pondZ + pondD / 2, cx: pondCx, cz: pondZ };

        // Outer landscaped pond lawn terrace
        flatRect(pondCx, -0.05, pondZ, pondW + 9.2, 0.08, pondD + 7.6, '#c7dfc6');
        // Perimeter paved walking loop around all 4 sides of the pond
        const loopPad = 2.6;
        flatRect(pondCx, 0.008, pondZ - pondD / 2 - loopPad / 2, pondW + loopPad * 2 + 1.4, 0.03, loopPad, '#e8ede9');
        flatRect(pondCx, 0.008, pondZ + pondD / 2 + loopPad / 2, pondW + loopPad * 2 + 1.4, 0.03, loopPad, '#e8ede9');
        flatRect(pondCx - pondW / 2 - loopPad / 2, 0.008, pondZ, loopPad, 0.03, pondD + 0.4, '#e8ede9');
        flatRect(pondCx + pondW / 2 + loopPad / 2, 0.008, pondZ, loopPad, 0.03, pondD + 0.4, '#e8ede9');
        // Connect pond walking loop north to south road
        flatRect(pondCx - pondW * 0.25, 0.008, southRoadZ + 2.6, 3.0, 0.03, 3.2, '#e8ede9');
        // Connect west of pond to ตึกแอมพาส 40ปี lawn area
        if (anniv) {
            flatRect((anniv.maxX + pondBounds.minX - loopPad) / 2, 0.008, pondZ - pondD * 0.35, Math.max(2, pondBounds.minX - loopPad - anniv.maxX + 1.2), 0.03, 2.6, '#e8ede9');
        }

        // Terraced stone/concrete bank curb
        solidRect(pondCx, 0.04, pondZ - pondD / 2 - 0.35, pondW + 1.4, 0.22, 0.72, '#c8d4cf');
        solidRect(pondCx, 0.04, pondZ + pondD / 2 + 0.35, pondW + 1.4, 0.22, 0.72, '#c8d4cf');
        solidRect(pondCx - pondW / 2 - 0.35, 0.04, pondZ, 0.72, 0.22, pondD, '#c8d4cf');
        solidRect(pondCx + pondW / 2 + 0.35, 0.04, pondZ, 0.72, 0.22, pondD, '#c8d4cf');

        // Layered water surface (shallow rim + deep center)
        const shallowWater = new THREE.Mesh(sharedBox, matWaterShallow);
        shallowWater.position.set(pondCx, 0.006, pondZ);
        shallowWater.scale.set(pondW, 0.02, pondD);
        envRoot.add(shallowWater);
        const deepWater = new THREE.Mesh(sharedBox, matWaterMain);
        deepWater.position.set(pondCx, 0.016, pondZ);
        deepWater.scale.set(pondW - 2.4, 0.02, pondD - 2.4);
        envRoot.add(deepWater);

        // Wooden viewing deck projecting slightly over west/north pond edge
        const deckX = pondCx - pondW * 0.24;
        const deckZ = pondZ - pondD / 2 + 1.2;
        solidRect(deckX, 0.14, deckZ, 5.6, 0.12, 3.6, '#bf966a');
        for (let p = -2.4; p <= 2.4; p += 0.8) {
            markRect(deckX + p, 0.205, deckZ, 0.06, 3.5, '#8c6946');
        }
        // Deck low safety rail
        solidRect(deckX, 0.65, deckZ + 1.68, 5.6, 0.08, 0.1, '#7d5f41');
        for (const rx of [-2.65, 0, 2.65]) {
            solidRect(deckX + rx, 0.42, deckZ + 1.68, 0.12, 0.56, 0.12, '#7d5f41');
        }
        // Lily pads & tiny lotus dots
        const lilyCoords = [
            [pondCx + 1.5, pondZ - 1.4, 0.55], [pondCx + 2.7, pondZ - 0.8, 0.42],
            [pondCx + 0.9, pondZ + 1.8, 0.5], [pondCx + 4.2, pondZ + 1.2, 0.6],
            [pondCx - 3.6, pondZ + 2.2, 0.48], [pondCx - 1.8, pondZ + 2.8, 0.4],
            [pondCx + 6.0, pondZ - 1.6, 0.52],
        ];
        lilyCoords.forEach(([lx, lz, lr], idx) => {
            discs.add(lx, 0.036, lz, lr, 0.03, lr, idx % 2 === 0 ? '#5c9f72' : '#6db07e');
            if (idx % 3 === 0) {
                spheresFlat.add(lx, 0.07, lz, 0.14, 0.09, 0.14, idx % 2 === 0 ? '#f0a7b8' : '#faf2de');
            }
        });
        // Corner pond rocks
        spheresFlat.add(pondCx - pondW / 2 + 1.1, 0.14, pondZ + pondD / 2 - 0.9, 0.95, 0.35, 0.72, '#9ba8a5');
        spheresFlat.add(pondCx + pondW / 2 - 1.2, 0.16, pondZ - pondD / 2 + 0.8, 1.1, 0.4, 0.8, '#a7b3b0');

        // Benches & shade trees framing the pond (outer edge of paved loop so walkway stays clear)
        addBench(pondCx + pondW * 0.2, pondZ - pondD / 2 - 2.1, 0);
        addBench(pondCx - pondW * 0.15, pondZ + pondD / 2 + 2.1, Math.PI);
        addTree(pondCx - pondW / 2 - 3.2, pondZ - pondD / 2 - 1.2, 1.15, 0);
        addTree(pondCx - pondW / 2 - 3.0, pondZ + pondD / 2 + 1.0, 1.0, 2);
        addTree(pondCx + pondW / 2 + 3.2, pondZ - pondD / 2 + 0.5, 1.25, 1);
        addTree(pondCx + pondW / 2 + 3.0, pondZ + pondD / 2 + 1.2, 1.05, 3);
        addShrub(pondCx + pondW * 0.34, pondZ - pondD / 2 - 1.6, 0.9, true);
        addShrub(pondCx - pondW * 0.35, pondZ + pondD / 2 + 1.5, 0.95, true);

        addTag('สระน้ำ', pondCx, 0.85, pondZ, 'mf-landmark-tag is-water', '#3d889c', 'สระน้ำและสวนพักผ่อนโรงพยาบาล');
    }

    // --- 13. Street Lamps & Perimeter Landscaping ---
    const lampSpots = [
        [fenceMinX + 2.5, gateZ - 3.8],
        [fenceMinX + 2.5, gateZ + 3.8],
        [frontLaneX + 3.2, northRoadZ - 3.3],
        [frontLaneX - 3.2, (northRoadZ + southRoadZ) / 2],
        [frontLaneX - 3.2, southRoadZ - 2.8],
        [northRoadCx - 12, northRoadZ - 3.3],
        [northRoadCx + 14, northRoadZ - 3.3],
        [eastServiceLaneX + 3.0, northRoadZ + 3.2],
        [eastServiceLaneX + 3.0, southRoadZ - 3.0],
        [(frontLaneX + eastServiceLaneX) / 2, southRoadZ + 3.0],
    ];
    lampSpots.forEach(([lx, lz]) => addLamp(lx, lz));

    // Perimeter shade trees (kept strictly outside building walls & roads!)
    const treeRing = [
        [fenceMinX + 2.8, fenceMinZ + 3.2, 1.15],
        [fenceMinX + 10.5, fenceMinZ + 3.0, 1.0],
        [fenceMinX + 2.6, northRoadZ + 11.4, 0.92],
        [fenceMinX + 2.8, fenceMaxZ - 3.4, 1.1],
        [fenceMaxX - 3.4, fenceMinZ + 4.0, 1.15],
        [fenceMaxX - 3.2, fenceMinZ + 18.0, 1.05],
        [fenceMaxX - 3.2, fenceMaxZ - 14.0, 1.1],
        [fenceMaxX - 3.4, fenceMaxZ - 3.6, 1.2],
    ];
    treeRing.forEach(([tx, tz, sc], idx) => addTree(tx, tz, sc, idx));

    // Trees between/behind Thai & Rehab buildings along north fence
    if (thai && rehab) {
        addTree((thai.maxX + rehab.minX) / 2, thai.minZ + 3.2, 0.95, 2);
        addShrub((thai.maxX + rehab.minX) / 2, northRoadZ - 4.2, 0.9, true);
    }
    if (thai) addTree(thai.minX - 2.6, thai.cz, 1.0, 1);
    if (anniv) {
        addTree(anniv.maxX + 3.8, anniv.cz + 4.2, 1.05, 0);
        addShrub(anniv.maxX + 3.2, anniv.minZ + 2.2, 0.85, true);
    }

    // Subtle green lawn shrubs along front hospital fence
    for (let z = fenceMinZ + 6; z < gateZ - 6; z += 5.5) addShrub(fenceMinX + 1.2, z, 0.85, false);
    for (let z = gateZ + 10; z < fenceMaxZ - 5; z += 7.5) addShrub(fenceMinX + 1.2, z, 0.8, z % 2 === 0);

    // Build all batched InstancedMeshes in a minimal number of draw calls
    trackInst(boxesStatic.build());
    trackInst(boxesSolid.build());
    trackInst(markings.build());
    trackInst(arrows.build());
    trackInst(spheres.build());
    trackInst(spheresFlat.build());
    trackInst(trunks.build());
    trackInst(discs.build());
    trackInst(glassRoofs.build());

    // Build exit/entrance lists for routing
    const exitPoints = [
        { id: 'main_gate_out', x: fenceMinX - 1.5, z: outLaneZ, label: 'ประตูทางออก (ถนน 3504)' },
    ];
    if (admin) {
        exitPoints.push({ id: 'admin_east_exit', x: admin.maxX + 1.6, z: admin.wingZ, label: 'ทางออกตึกอำนวยการ' });
    }
    if (ipd) {
        exitPoints.push({ id: 'ipd_east_exit', x: eastServiceLaneX, z: ipd.wingZ, label: 'ทางออกฝั่งตะวันออก' });
    }

    const entrancePoints = [
        { id: 'main_gate_in', x: fenceMinX, z: inLaneZ, label: 'ประตูทางเข้า (ถนน 3504)' },
    ];
    if (admin) entrancePoints.push({ id: 'admin_front', x: admin.minX, z: admin.wingZ, building: 'admin' });
    if (ipd) entrancePoints.push({ id: 'ipd_west', x: ipd.minX, z: ipd.wingZ, building: 'ipd' });
    if (thai) entrancePoints.push({ id: 'thai_south', x: thai.cx, z: thai.maxZ, building: 'thai' });
    if (rehab) entrancePoints.push({ id: 'rehab_south', x: rehab.cx, z: rehab.maxZ, building: 'rehab' });
    if (anniv) entrancePoints.push({ id: 'anniv_north', x: anniv.cx, z: anniv.minZ, building: 'anniversary' });

    let disposed = false;
    const dispose = () => {
        if (disposed) return;
        disposed = true;
        instancedMeshes.forEach(m => {
            m.parent?.remove(m);
            m.dispose?.();
        });
        instancedMeshes.length = 0;
        createdGroups.forEach(g => {
            g.parent?.remove(g);
            g.clear();
        });
        createdGroups.length = 0;
        customGeometries.forEach(g => g.dispose?.());
        customGeometries.length = 0;
        customMaterials.forEach(m => m.dispose?.());
        customMaterials.length = 0;
        customTextures.forEach(t => t.dispose?.());
        customTextures.length = 0;
    };

    return {
        minX: outerMinX,
        maxX: outerMaxX,
        minZ: outerMinZ,
        maxZ: outerMaxZ,
        campusMinX: coreMinX,
        campusMaxX: coreMaxX,
        campusMinZ: coreMinZ,
        campusMaxZ: coreMaxZ,
        fenceMinX,
        fenceMaxX,
        fenceMinZ,
        fenceMaxZ,
        exitPoints,
        entrancePoints,
        walkwayGraph: {
            nodes: walkwayNodes,
            edges: walkwayEdges,
            northRoadZ,
            southRoadZ,
            frontLaneX,
            eastLaneX: eastServiceLaneX,
            courtyardBridgeX: (admin && ipd) ? (admin.maxX + ipd.minX) / 2 : null,
            courtyardBridgeZ: (admin && ipd) ? admin.wingZ : 0,
            gateIn: { x: fenceMinX, z: inLaneZ },
            gateOut: { x: fenceMinX, z: outLaneZ },
            pondBounds,
        },
        dispose,
        hasTraffic: trafficCars.length > 0,
        trafficCount: trafficCars.length,
        updateTraffic,
    };
}
