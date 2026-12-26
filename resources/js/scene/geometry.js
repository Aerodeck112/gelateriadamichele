// Procedural geometry for the hero scene: waffle cone, gelato scoop, topping layout.
// Everything is generated in code – no external models or textures.
import { BufferAttribute, BufferGeometry, BoxGeometry, Color, IcosahedronGeometry } from 'three';

/* ------------------------------------------------------------------ noise */

function hash3(x, y, z) {
    let h = Math.imul(x, 374761393) ^ Math.imul(y, 668265263) ^ Math.imul(z, 2147483647 - 1640531535);
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    h ^= h >>> 16;
    return (h >>> 0) / 4294967295;
}

const fade = (t) => t * t * (3 - 2 * t);
const lerp = (a, b, t) => a + (b - a) * t;
const clamp01 = (x) => (x < 0 ? 0 : x > 1 ? 1 : x);
export const smoothstep = (a, b, x) => fade(clamp01((x - a) / (b - a)));

/** Value noise in [0,1]. */
export function noise3(x, y, z) {
    const xi = Math.floor(x), yi = Math.floor(y), zi = Math.floor(z);
    const u = fade(x - xi), v = fade(y - yi), w = fade(z - zi);
    return lerp(
        lerp(
            lerp(hash3(xi, yi, zi), hash3(xi + 1, yi, zi), u),
            lerp(hash3(xi, yi + 1, zi), hash3(xi + 1, yi + 1, zi), u),
            v,
        ),
        lerp(
            lerp(hash3(xi, yi, zi + 1), hash3(xi + 1, yi, zi + 1), u),
            lerp(hash3(xi, yi + 1, zi + 1), hash3(xi + 1, yi + 1, zi + 1), u),
            v,
        ),
        w,
    );
}

/** Signed fractal noise, roughly [-1,1]. */
function fbm(x, y, z, octaves = 3) {
    let amp = 0.5, sum = 0, norm = 0;
    for (let i = 0; i < octaves; i++) {
        sum += amp * (noise3(x, y, z) * 2 - 1);
        norm += amp;
        x = x * 2.03 + 17.1; y = y * 2.03 + 5.7; z = z * 2.03 + 9.3;
        amp *= 0.5;
    }
    return sum / norm;
}

/** Periodic noise on a circle (theta in radians), roughly [-1,1]. */
function ringNoise(theta, freq, seed) {
    return fbm(Math.cos(theta) * freq + seed, Math.sin(theta) * freq - seed, seed * 0.37, 2);
}

export function mulberry32(seed) {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6d2b79f5) | 0;
        let t = Math.imul(a ^ (a >>> 15), 1 | a);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/* ------------------------------------------------------------------- cone */

export const CONE = {
    height: 2.3,
    topRadius: 0.72,
    wall: 0.045,
};

const CONE_HALF_ANGLE = Math.atan(CONE.topRadius / CONE.height);
const SIN_A = Math.sin(CONE_HALF_ANGLE);
const COS_A = Math.cos(CONE_HALF_ANGLE);

/** Waffle relief height (0 = pocket, 1 = ridge crest) for ring fraction t∈[0,1) and height fraction v. */
function waffleRelief(t, v) {
    // Unroll the cone into its flat sector so the grid is straight on the "sheet" it was rolled from.
    const s = (v * CONE.height) / COS_A;
    const phi = (t - 0.5) * Math.PI * 2 * SIN_A;
    const x = s * Math.sin(phi);
    const y = s * Math.cos(phi);
    const cell = 0.205;
    const a = (x * 0.92 + y * 0.55) / cell;
    const b = (x * 0.92 - y * 0.55) / cell;
    const fa = a - Math.floor(a), fb = b - Math.floor(b);
    const dl = Math.min(Math.min(fa, 1 - fa), Math.min(fb, 1 - fb));
    return 1 - smoothstep(0.035, 0.21, dl);
}

/** Height offset of the rim: uneven hand-rolled edge, rising towards the overlap seam. */
function rimOffset(t) {
    const th = t * Math.PI * 2;
    return 0.04 * ringNoise(th, 0.9, 3.1) + 0.022 * ringNoise(th, 2.6, 8.4) + 0.05 * t - 0.02;
}

/** Radial factor of the rolled sheet: slow spiral growth with a steep step back at the seam. */
function spiralFactor(t) {
    const edge = 0.975;
    const k = t < edge ? t / edge : 1 - smoothstep(0, 1, (t - edge) / (1 - edge));
    const th = t * Math.PI * 2;
    return 1 + 0.05 * k + 0.012 * Math.sin(2 * th + 1.0) + 0.006 * ringNoise(th, 1.7, 1.3);
}

/** Outer radius of the (un-embossed) cone at height fraction v. */
function coneRadius(v) {
    return CONE.topRadius * v + 0.03 * Math.sqrt(Math.min(1, v * 10)) * (1 - v);
}

/**
 * Waffle cone with real embossed relief, rolled-sheet seam (placed at the back, -Z),
 * irregular rounded rim and a short inner wall. Tip at y=0, rim around y=CONE.height.
 */
export function buildConeGeometry({ radial = 220, rows = 150 } = {}) {
    const N = radial;
    const rimSteps = 4;
    const innerRows = 6;
    const ringCount = rows + 1 + rimSteps + innerRows;
    const pos = new Float32Array(ringCount * N * 3);
    const col = new Float32Array(ringCount * N * 3);

    const cPocket = new Color('#dca667');
    const cRidge = new Color('#a9682f');
    const cToast = new Color('#8f4e1f');
    const cInner = new Color('#d9a05c');
    const tmp = new Color();

    let ring = 0;
    const put = (j, x, y, z, c) => {
        const o = (ring * N + j) * 3;
        pos[o] = x; pos[o + 1] = y; pos[o + 2] = z;
        col[o] = c.r; col[o + 1] = c.g; col[o + 2] = c.b;
    };

    const relAmp = 0.03;

    // Outer wall
    for (let i = 0; i <= rows; i++, ring++) {
        const v = i / rows;
        for (let j = 0; j < N; j++) {
            const t = j / N;
            const th = -Math.PI / 2 + t * Math.PI * 2; // seam at -Z (back), t=0.5 faces +Z
            const reliefFade = smoothstep(0.02, 0.1, v);
            const h = waffleRelief(t, v) * reliefFade;
            const lift = smoothstep(0.55, 1, v);
            const r = coneRadius(v) * spiralFactor(t) + h * relAmp * COS_A;
            const y = v * CONE.height + rimOffset(t) * lift - h * relAmp * SIN_A;
            const x = Math.cos(th) * r, z = Math.sin(th) * r;

            // baked colour: golden pockets, browner ridges, uneven toasting, darker edge
            const mott = fbm(x * 2.1 + 4, y * 2.1, z * 2.1 - 2, 3);
            tmp.copy(cPocket).lerp(cRidge, clamp01(h * 0.8 + mott * 0.35));
            tmp.lerp(cToast, clamp01(0.5 * smoothstep(0.93, 1, v) + 0.3 * smoothstep(0.12, 0, v) + Math.max(0, mott - 0.25) * 0.9));
            put(j, x, y, z, tmp);
        }
    }

    // Rolled lip (half torus) + inner wall
    const T = CONE.wall;
    for (let k = 1; k <= rimSteps + innerRows; k++, ring++) {
        for (let j = 0; j < N; j++) {
            const t = j / N;
            const th = -Math.PI / 2 + t * Math.PI * 2;
            const rOuter = coneRadius(1) * spiralFactor(t);
            const yTop = CONE.height + rimOffset(t);
            const wob = 1 + 0.25 * ringNoise(th, 3.3, 5.5); // uneven lip thickness
            let r, y;
            if (k <= rimSteps) {
                const a = (k / rimSteps) * Math.PI;
                r = rOuter - (T / 2) * wob + Math.cos(a) * (T / 2) * wob;
                y = yTop + Math.sin(a) * (T / 2) * 1.15 * wob;
            } else {
                const d = (k - rimSteps) / innerRows; // 0..1 going down inside
                const depth = d * 0.55;
                r = (rOuter - T * wob) * (1 - depth / CONE.height);
                y = yTop - depth;
            }
            const x = Math.cos(th) * r, z = Math.sin(th) * r;
            const mott = fbm(x * 2.1 + 4, y * 2.1, z * 2.1 - 2, 2);
            tmp.copy(k <= rimSteps ? cRidge : cInner).lerp(cToast, clamp01(0.35 + mott * 0.4) * (k <= rimSteps ? 1 : 0.4));
            put(j, x, y, z, tmp);
        }
    }

    const quads = (ringCount - 1) * N;
    const index = new Uint32Array(quads * 6);
    let q = 0;
    for (let i = 0; i < ringCount - 1; i++) {
        for (let j = 0; j < N; j++) {
            const a = i * N + j, b = i * N + ((j + 1) % N);
            const c = (i + 1) * N + j, d = (i + 1) * N + ((j + 1) % N);
            index[q++] = a; index[q++] = c; index[q++] = b;
            index[q++] = b; index[q++] = c; index[q++] = d;
        }
    }

    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    geo.setAttribute('color', new BufferAttribute(col, 3));
    geo.setIndex(new BufferAttribute(index, 1));
    geo.computeVertexNormals();
    geo.computeBoundingSphere();
    return geo;
}

/* ------------------------------------------------------------------ scoop */

export const SCOOP = {
    radius: 0.84,
    /** scoop centre above the cone tip */
    centerY: CONE.height + 0.42,
};

const CREASES = 5; // number of big spatula folds spiralling to the top

/**
 * Scoop surface for a unit direction (dx,dy,dz), in scoop-local space (origin = scoop centre).
 * Writes [x, y, z, cavity] into out.
 */
export function scoopSurface(dx, dy, dz, out) {
    const lon = Math.atan2(dz, dx);
    const u = Math.asin(Math.max(-1, Math.min(1, dy))) / Math.PI + 0.5; // 0 bottom .. 1 top
    const poleFade = Math.pow(Math.sin(u * Math.PI), 0.8) * (1 - 0.85 * smoothstep(0.76, 0.96, u));

    // soft irregular lumps – it was shaped by hand, not by a mould
    const lump = fbm(dx * 1.25 + 3.7, dy * 1.25 + 1.1, dz * 1.25 - 2.3, 3);
    let r = SCOOP.radius * (1 + 0.075 * lump);

    // big spatula folds: rounded lobes separated by sharp creases, swirling upwards
    const warp = fbm(dx * 0.9 - 5.1, dy * 0.9 + 2.2, dz * 0.9 + 7.7, 2);
    const k = (CREASES / 2) * lon + 5.2 * u + 1.5 * warp;
    const fold = Math.pow(Math.abs(Math.sin(k)), 0.55);
    r += 0.085 * poleFade * (fold - 0.62);
    // secondary drag marks of the spatula edge
    const drag = Math.sin(4 * k + 2.4 * lump);
    r += 0.02 * poleFade * drag;

    // slightly pulled-up, off-centre peak
    const peak = smoothstep(0.72, 1, u);
    r *= 1 + 0.1 * peak;

    let x = dx * r + 0.07 * peak;
    let y = dy * r * 0.94;
    let z = dz * r - 0.03 * peak;

    // foot / skirt: the scoop is pressed onto the cone, bulging over the rim in uneven lobes
    const lobe = ringNoise(lon, 1.6, 12.9);
    const rimY = CONE.height - SCOOP.centerY; // rim height in scoop space
    const floor = rimY + 0.02 + 0.06 * lobe;
    const soft = 0.07;
    const e = (y - floor) / soft;
    const yy = floor + soft * (e > 12 ? e : Math.log1p(Math.exp(e))); // smooth max(y, floor)
    const g = (yy - floor - 0.1) / 0.13;
    const bulge = 1 + 0.1 * Math.exp(-g * g) * (0.45 + 0.95 * lobe);
    x *= bulge; z *= bulge; y = yy;

    out[0] = x; out[1] = y; out[2] = z;
    out[3] = clamp01((1 - fold) * poleFade * 1.25 + 0.25 * Math.max(0, -drag) * poleFade);
    return out;
}

const _p0 = [0, 0, 0, 0], _p1 = [0, 0, 0, 0], _p2 = [0, 0, 0, 0];

/** Position + outward normal of the scoop surface for a direction. */
export function scoopSample(dx, dy, dz, out) {
    const eps = 0.012;
    // tangent basis
    let ax = 0, ay = 1, az = 0;
    if (Math.abs(dy) > 0.9) { ax = 1; ay = 0; }
    let t1x = ay * dz - az * dy, t1y = az * dx - ax * dz, t1z = ax * dy - ay * dx;
    const l1 = Math.hypot(t1x, t1y, t1z); t1x /= l1; t1y /= l1; t1z /= l1;
    const t2x = dy * t1z - dz * t1y, t2y = dz * t1x - dx * t1z, t2z = dx * t1y - dy * t1x;

    scoopSurface(dx, dy, dz, _p0);
    let ex = dx + eps * t1x, ey = dy + eps * t1y, ez = dz + eps * t1z, l = Math.hypot(ex, ey, ez);
    scoopSurface(ex / l, ey / l, ez / l, _p1);
    ex = dx + eps * t2x; ey = dy + eps * t2y; ez = dz + eps * t2z; l = Math.hypot(ex, ey, ez);
    scoopSurface(ex / l, ey / l, ez / l, _p2);

    const ux = _p1[0] - _p0[0], uy = _p1[1] - _p0[1], uz = _p1[2] - _p0[2];
    const vx = _p2[0] - _p0[0], vy = _p2[1] - _p0[1], vz = _p2[2] - _p0[2];
    let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
    let nl = Math.hypot(nx, ny, nz) || 1;
    // t1 × t2 = d for this basis, so the cross product already points outwards; keep a guard anyway
    if (nx * dx + ny * dy + nz * dz < 0 && dy > -0.5) nl = -nl;
    out.px = _p0[0]; out.py = _p0[1]; out.pz = _p0[2]; out.cav = _p0[3];
    out.nx = nx / nl; out.ny = ny / nl; out.nz = nz / nl;
    return out;
}

/** Displaced cube-sphere: even tessellation, no pole pinching. */
export function buildScoopGeometry({ segments = 56 } = {}) {
    const box = new BoxGeometry(1, 1, 1, segments, segments, segments);
    const src = box.getAttribute('position');
    const count = src.count;
    const pos = new Float32Array(count * 3);
    const nor = new Float32Array(count * 3);
    const cav = new Float32Array(count);
    const s = {};
    for (let i = 0; i < count; i++) {
        let x = src.getX(i), y = src.getY(i), z = src.getZ(i);
        const l = Math.hypot(x, y, z);
        x /= l; y /= l; z /= l;
        scoopSample(x, y, z, s);
        pos[i * 3] = s.px; pos[i * 3 + 1] = s.py; pos[i * 3 + 2] = s.pz;
        nor[i * 3] = s.nx; nor[i * 3 + 1] = s.ny; nor[i * 3 + 2] = s.nz;
        cav[i] = s.cav;
    }
    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    geo.setAttribute('normal', new BufferAttribute(nor, 3));
    geo.setAttribute('aCav', new BufferAttribute(cav, 1));
    geo.setIndex(box.getIndex());
    box.dispose();
    geo.computeBoundingSphere();
    return geo;
}

/** Gelato filling the mouth of the cone under the scoop (scoop-local space), so no gap ever shows. */
export function buildPlugGeometry({ radial = 40, rings = 5 } = {}) {
    const rimY = CONE.height - SCOOP.centerY;
    const R = CONE.topRadius - CONE.wall * 1.1;
    const count = 1 + radial * rings;
    const pos = new Float32Array(count * 3);
    const cav = new Float32Array(count).fill(0.35);
    pos[1] = rimY + 0.02;
    for (let i = 1; i <= rings; i++) {
        const f = i / rings;
        for (let j = 0; j < radial; j++) {
            const th = (j / radial) * Math.PI * 2;
            const o = (1 + (i - 1) * radial + j) * 3;
            const r = R * f * (1 - 0.03 * f);
            pos[o] = Math.cos(th) * r;
            pos[o + 1] = rimY + 0.02 - 0.085 * f * f + 0.012 * ringNoise(th, 2.2, 4.4) * f;
            pos[o + 2] = Math.sin(th) * r;
        }
    }
    const idx = [];
    for (let j = 0; j < radial; j++) idx.push(0, 1 + ((j + 1) % radial), 1 + j);
    for (let i = 1; i < rings; i++) {
        for (let j = 0; j < radial; j++) {
            const a = 1 + (i - 1) * radial + j, b = 1 + (i - 1) * radial + ((j + 1) % radial);
            const c = a + radial, d = b + radial;
            idx.push(a, b, c, b, d, c);
        }
    }
    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    geo.setAttribute('aCav', new BufferAttribute(cav, 1));
    geo.setIndex(idx);
    geo.computeVertexNormals();
    return geo;
}

/**
 * Deterministic scatter of topping anchor points on the upper, camera-facing part of the scoop.
 * Returns [{ px,py,pz, nx,ny,nz, spin, tilt, size, pick }]
 */
export function buildToppingAnchors(count, seed = 7) {
    const rnd = mulberry32(seed);
    const anchors = [];
    const s = {};
    let guard = 0;
    while (anchors.length < count && guard++ < count * 40) {
        const y = 0.12 + 0.84 * Math.pow(rnd(), 0.8);
        const lon = rnd() * Math.PI * 2;
        const rr = Math.sqrt(1 - y * y);
        const dx = Math.cos(lon) * rr, dz = Math.sin(lon) * rr;
        if (dz < -0.35 && rnd() < 0.7) continue; // fewer on the back
        scoopSample(dx, y, dz, s);
        if (s.cav > 0.55) continue; // not deep inside the creases
        let ok = true;
        for (const a of anchors) {
            if (Math.hypot(a.px - s.px, a.py - s.py, a.pz - s.pz) < 0.13) { ok = false; break; }
        }
        if (!ok) continue;
        anchors.push({
            px: s.px, py: s.py, pz: s.pz, nx: s.nx, ny: s.ny, nz: s.nz,
            spin: rnd() * Math.PI * 2, tilt: (rnd() - 0.5) * 0.9, size: 0.7 + rnd() * 0.6, pick: rnd(),
        });
    }
    return anchors;
}

/** Small irregular pebble used for every topping piece (scaled / coloured per instance). */
export function buildToppingGeometry() {
    const geo = new IcosahedronGeometry(1, 1);
    const pos = geo.getAttribute('position');
    const nor = geo.getAttribute('normal');
    for (let i = 0; i < pos.count; i++) {
        const x = pos.getX(i), y = pos.getY(i), z = pos.getZ(i);
        const k = 1 + 0.3 * fbm(x * 1.4 + 9.1, y * 1.4 - 3.3, z * 1.4 + 0.7, 2);
        pos.setXYZ(i, x * k, y * k, z * k);
        // soft normals: a blend of the sphere normal and the facet normal keeps a chopped, not gem-like, look
        const fx = nor.getX(i), fy = nor.getY(i), fz = nor.getZ(i);
        const nx = x * 0.7 + fx * 0.3, ny = y * 0.7 + fy * 0.3, nz = z * 0.7 + fz * 0.3;
        const l = Math.hypot(nx, ny, nz);
        nor.setXYZ(i, nx / l, ny / l, nz / l);
    }
    geo.deleteAttribute('uv');
    return geo;
}
