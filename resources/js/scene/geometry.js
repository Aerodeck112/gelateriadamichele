// Geometrie procedurală pentru scena cornetului: vafă, manșon de hârtie, cupă, topping.
// Totul este generat din cod – fără modele sau texturi externe.
// Forma urmărește produsul real: cornet auriu-deschis cu relief pătrat, șervețel alb cu bandă
// închisă care se termină într-un vârf sub cornet, cupă pusă cu spatula (calotă netedă + „fustă” zdrențuită).
import { BufferAttribute, BufferGeometry, BoxGeometry, IcosahedronGeometry } from 'three';

/* ------------------------------------------------------------------ zgomot */

function hash3(x, y, z) {
    let h = Math.imul(x, 374761393) ^ Math.imul(y, 668265263) ^ Math.imul(z, 2147483647 - 1640531535);
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    h ^= h >>> 16;
    return (h >>> 0) / 4294967295;
}

const fade = (t) => t * t * (3 - 2 * t);
const lerp = (a, b, t) => a + (b - a) * t;
const clamp = (x, a, b) => (x < a ? a : x > b ? b : x);
const clamp01 = (x) => (x < 0 ? 0 : x > 1 ? 1 : x);
export const smoothstep = (a, b, x) => fade(clamp01((x - a) / (b - a)));

/** Zgomot de valoare în [0,1]. */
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

/** Zgomot fractal cu semn, aproximativ [-1,1]. */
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

/** Zgomot periodic pe cerc (theta în radiani), aproximativ [-1,1]. */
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

/** Diferența unghiulară (fracțiune de tur) adusă în [-0.5, 0.5). */
const wrapT = (t) => t - Math.floor(t + 0.5);

/* -------------------------------------------------------------- dimensiuni */

/**
 * Dimensiunile modelului, derivate din configurarea (deja validată) a scenei.
 * Unități de scenă: vârful vafei la y=0, buza în jurul lui y=height.
 */
export function makeDims(cfg = {}) {
    const height = 2.5 * (cfg.cone_height ?? 1);
    const topRadius = 0.68 * (cfg.cone_width ?? 1);
    const wall = 0.04;
    const half = Math.atan(topRadius / height);
    const size = cfg.scoop_size ?? 1;
    const density = cfg.waffle_density ?? 1;
    const sleeve = cfg.sleeve !== false;
    const sleeveFrac = cfg.sleeve_height ?? 0.55;
    // cupa se raportează la gura cornetului, ca să o acopere mereu
    const domeR = topRadius * 0.9 * size;
    const d = {
        height, topRadius, wall,
        sinA: Math.sin(half), cosA: Math.cos(half),
        pattern: cfg.waffle_pattern === 'romb' ? 1 : 0,
        // relief pătrat: coaste verticale (număr întreg, ca să se închidă pe circumferință) + inele orizontale
        cols: Math.max(8, Math.round(24 * density)),
        rowsPerUnit: density / 0.152,
        rhombPerUnit: density / 0.205,
        // manșonul de hârtie
        sleeve,
        sleeveExt: sleeve ? 0.36 * height : 0, // cât coboară vârful hârtiei sub vârful vafei
        sleeveBase: (sleeveFrac - 0.07) * height, // marginea de sus, în punctul cel mai jos
        sleeveRise: 0.2 * height, // cât urcă în plus colțul șervețelului
        // cupa
        size,
        domeR,
        domeUp: 0.26 * domeR, // centrul calotei deasupra originii cupei
        scoopY: height + 0.2 * domeR, // originea cupei (spațiul local al cupei)
        skirtR: topRadius * (1.12 + 0.1 * (size - 1)),
        scoops: cfg.scoops ?? 1,
    };
    d.scoopTop = d.domeUp + d.domeR * 1.03; // vârful calotei față de originea cupei
    d.scoopStep = d.domeR * 0.92; // distanța dintre cupele suprapuse
    return d;
}

/* ------------------------------------------------------------------- vafă */

/** Deplasarea pe înălțime a buzei: margine ușor neregulată, cu un mic prag la îmbinare. */
function rimOffset(t) {
    const th = t * Math.PI * 2;
    return 0.03 * ringNoise(th, 0.9, 3.1) + 0.018 * ringNoise(th, 2.6, 8.4) + 0.028 * t - 0.012;
}

/** Factor radial al foii rulate: creștere lentă în spirală și un prag abrupt la îmbinare. */
function spiralFactor(t) {
    const edge = 0.975;
    const k = t < edge ? t / edge : 1 - smoothstep(0, 1, (t - edge) / (1 - edge));
    const th = t * Math.PI * 2;
    return 1 + 0.04 * k + 0.01 * Math.sin(2 * th + 1.0) + 0.006 * ringNoise(th, 1.7, 1.3);
}

/** Raza exterioară a vafei la fracțiunea de înălțime v (vârf ușor rotunjit). */
function coneRadius(d, v) {
    return d.topRadius * v + 0.03 * Math.sqrt(Math.min(1, v * 10)) * (1 - v);
}

/** Leagă normalele primei și ultimei coloane (coloana de îmbinare e dublată pentru coordonatele uv). */
function weldSeam(geo, cols, rings) {
    const n = geo.getAttribute('normal');
    for (let i = 0; i < rings; i++) {
        const a = i * cols, b = i * cols + cols - 1;
        let x = n.getX(a) + n.getX(b), y = n.getY(a) + n.getY(b), z = n.getZ(a) + n.getZ(b);
        const l = Math.hypot(x, y, z) || 1;
        x /= l; y /= l; z /= l;
        n.setXYZ(a, x, y, z);
        n.setXYZ(b, x, y, z);
    }
}

function gridIndex(cols, rings) {
    const index = new Uint32Array((rings - 1) * (cols - 1) * 6);
    let q = 0;
    for (let i = 0; i < rings - 1; i++) {
        for (let j = 0; j < cols - 1; j++) {
            const a = i * cols + j, b = a + 1, c = a + cols, e = c + 1;
            index[q++] = a; index[q++] = c; index[q++] = b;
            index[q++] = b; index[q++] = c; index[q++] = e;
        }
    }
    return index;
}

/**
 * Vafa: perete exterior neted (relieful pătrat se face în shader, din uv), îmbinarea foii rulate
 * (în spate, pe -Z), buză rotunjită și neregulată, plus un scurt perete interior.
 * uv = (fracțiune de tur, fracțiune de înălțime); pe buză / interior uv.y > 1 (fără relief).
 */
export function buildConeGeometry(d, { radial = 96, rows = 40 } = {}) {
    const cols = radial + 1;
    const rimSteps = 4;
    const innerRows = 5;
    const rings = rows + 1 + rimSteps + innerRows;
    const pos = new Float32Array(rings * cols * 3);
    const uv = new Float32Array(rings * cols * 2);
    const H = d.height;
    let ring = 0;
    const put = (j, x, y, z, u, v) => {
        const o = ring * cols + j;
        pos[o * 3] = x; pos[o * 3 + 1] = y; pos[o * 3 + 2] = z;
        uv[o * 2] = u; uv[o * 2 + 1] = v;
    };

    for (let i = 0; i <= rows; i++, ring++) {
        const v = i / rows;
        for (let j = 0; j < cols; j++) {
            const t = j / radial;
            const th = -Math.PI / 2 + t * Math.PI * 2; // îmbinarea pe -Z (spate); t=0.5 privește spre +Z
            const tw = j === radial ? 0 : t;
            const r = coneRadius(d, v) * spiralFactor(tw);
            const y = v * H + rimOffset(tw) * smoothstep(0.55, 1, v);
            put(j, Math.cos(th) * r, y, Math.sin(th) * r, t, v);
        }
    }

    // buza rulată (jumătate de tor) + peretele interior
    const T = d.wall;
    for (let k = 1; k <= rimSteps + innerRows; k++, ring++) {
        for (let j = 0; j < cols; j++) {
            const t = j / radial;
            const th = -Math.PI / 2 + t * Math.PI * 2;
            const tw = j === radial ? 0 : t;
            const rOuter = coneRadius(d, 1) * spiralFactor(tw);
            const yTop = H + rimOffset(tw);
            const wob = 1 + 0.25 * ringNoise(th, 3.3, 5.5); // grosime inegală a buzei
            let r, y;
            if (k <= rimSteps) {
                const a = (k / rimSteps) * Math.PI;
                r = rOuter - (T / 2) * wob + Math.cos(a) * (T / 2) * wob;
                y = yTop + Math.sin(a) * (T / 2) * 1.15 * wob;
            } else {
                const depth = ((k - rimSteps) / innerRows) * 0.5;
                r = (rOuter - T * wob) * (1 - depth / H);
                y = yTop - depth;
            }
            put(j, Math.cos(th) * r, y, Math.sin(th) * r, t, k <= rimSteps ? 2 : 3);
        }
    }

    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    geo.setAttribute('uv', new BufferAttribute(uv, 2));
    geo.setIndex(new BufferAttribute(gridIndex(cols, rings), 1));
    geo.computeVertexNormals();
    weldSeam(geo, cols, rings);
    geo.computeBoundingSphere();
    return geo;
}

/* ---------------------------------------------------------------- manșon */

const SLEEVE_CORNER = 0.4; // poziția pe tur a colțului de sus al șervețelului (față-stânga)

/** Profilul marginii de sus: un colț ascuțit care coboară lent în jurul cornetului (hârtie înfășurată). */
function sleeveSaw(t) {
    const x = t - SLEEVE_CORNER - Math.floor(t - SLEEVE_CORNER); // 0 la colț, crește în sensul înfășurării
    const s = x < 0.72 ? 1 - x / 0.72 : (x - 0.72) / 0.28;
    return Math.pow(s, 1.25);
}

/**
 * Manșonul (șervețelul) de hârtie: un con puțin mai ascuțit decât vafa, care o îmbracă în partea
 * de jos și se termină într-un vârf sub ea. uv = (fracțiune de tur, poziție pe înălțime: 0 la vârf,
 * 1 la marginea de sus în punctul ei cel mai jos) – banda închisă se desenează în shader.
 */
export function buildSleeveGeometry(d, { radial = 72, rows = 36 } = {}) {
    const cols = radial + 1;
    const rings = rows + 1;
    const pos = new Float32Array(rings * cols * 3);
    const uv = new Float32Array(rings * cols * 2);
    const H = d.height, ext = d.sleeveExt;
    const gap = 0.014;
    const span = d.sleeveBase + ext;
    // panta conului de hârtie: tangent la vafă în jurul marginii de sus
    const slope = (coneRadius(d, d.sleeveBase / H) + gap + 0.01) / span;

    for (let i = 0; i < rings; i++) {
        const w = i / rows;
        for (let j = 0; j < cols; j++) {
            const t = j / radial;
            const tw = j === radial ? 0 : t;
            const th = -Math.PI / 2 + t * Math.PI * 2;
            const saw = sleeveSaw(tw);
            const top = d.sleeveBase + d.sleeveRise * saw + 0.012 * ringNoise(th, 5.1, 2.2);
            const y = -ext + (top + ext) * w;
            // hârtia stă pe vafă sus și se desprinde de ea spre vârf
            const lin = slope * (y + ext);
            const hugGap = gap + 0.035 * smoothstep(0.6, 1, w) * saw; // colțul stă puțin depărtat
            const hug = y > 0 ? coneRadius(d, Math.min(1, y / H)) * spiralFactor(tw) + hugGap : 0;
            const k = 0.02;
            let r = 0.5 * (lin + hug + Math.sqrt((lin - hug) * (lin - hug) + k * k)); // max neted
            // suprapunerea foii: un mic prag radial care pleacă din colț
            const x0 = tw - SLEEVE_CORNER - Math.floor(tw - SLEEVE_CORNER);
            r *= 1 + 0.03 * (1 - x0) * smoothstep(0, 0.02, x0);
            // cute moi; spre vârf hârtia e răsucită și ușor turtită
            const low = 1 - smoothstep(0, 0.55, w);
            r *= 1 + 0.02 * ringNoise(th + y * 0.8, 2.3, 6.6) + low * (0.16 * Math.sin(3 * th + y * 3.2) + 0.08 * ringNoise(th, 2.9, 9.1));
            r = Math.max(r, 0.004);
            const bend = 0.11 * d.topRadius * low * low; // vârful se apleacă puțin
            put(i, j, Math.cos(th) * r + bend, y, Math.sin(th) * r - 0.4 * bend, t, (y + ext) / span);
        }
    }
    function put(i, j, x, y, z, u, v) {
        const o = i * cols + j;
        pos[o * 3] = x; pos[o * 3 + 1] = y; pos[o * 3 + 2] = z;
        uv[o * 2] = u; uv[o * 2 + 1] = v;
    }

    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    geo.setAttribute('uv', new BufferAttribute(uv, 2));
    geo.setIndex(new BufferAttribute(gridIndex(cols, rings), 1));
    geo.computeVertexNormals();
    weldSeam(geo, cols, rings);
    geo.computeBoundingSphere();
    return geo;
}

/* ------------------------------------------------------------------- cupă */

const TAIL_LON = 0.95; // direcția „cozii” de înghețată trase de spatulă (față-dreapta)

/**
 * Suprafața cupei pentru o direcție unitară (dx,dy,dz), în spațiul local al cupei
 * (originea = puțin deasupra buzei cornetului). Scrie [x, y, z, cavitate, zdrențuire] în out.
 *
 * Trei zone: calota netedă (bila lăsată de spatulă), „fusta” – gulerul de înghețată împins peste
 * buza cornetului, pe alocuri neted, pe alocuri fărâmicios – și partea de dedesubt, care intră în cornet.
 */
export function scoopSurface(d, dx, dy, dz, out) {
    const lon = Math.atan2(dz, dx);
    const u = Math.asin(clamp(dy, -1, 1)) / Math.PI + 0.5; // 0 jos .. 1 sus
    const cosEl = Math.sqrt(Math.max(0, 1 - dy * dy));
    const R = d.domeR, hd = d.domeUp;

    // calota: sferă cu centrul deasupra originii, cu denivelări blânde
    const lump = fbm(dx * 1.3 + 3.7, dy * 1.3 + 1.1, dz * 1.3 - 2.3, 3);
    const Rd = R * (1 + 0.05 * lump);
    let r = hd * dy + Math.sqrt(Math.max(0.0001, Rd * Rd - hd * hd * (1 - dy * dy)));
    // câteva urme late de spatulă, puțin adânci, care urcă în spirală
    const warp = fbm(dx * 0.9 - 5.1, dy * 0.9 + 2.2, dz * 0.9 + 7.7, 2);
    const poleFade = Math.pow(Math.sin(u * Math.PI), 0.8) * (1 - 0.85 * smoothstep(0.8, 0.97, u));
    const k = lon + 5.2 * u + 1.8 * warp;
    const fold = Math.pow(Math.abs(Math.sin(k)), 0.5);
    r += 0.05 * R * poleFade * (fold - 0.62);
    // o adâncitură lăsată de lingură, lângă vârf
    const dent = Math.exp(-(((dx + 0.28) ** 2 + (dz - 0.3) ** 2 + (dy - 0.86) ** 2) / 0.05));
    r -= 0.05 * R * dent;
    const dome = r;

    // fusta: guler aproximativ cilindric, cu lobi inegali și o „coadă” mai lungă
    const lobe = ringNoise(lon, 1.35, 12.9);
    const lobe2 = ringNoise(lon, 3.4, 5.3);
    const tailD = wrapT((lon - TAIL_LON) / (Math.PI * 2)) * Math.PI * 2;
    const tail = Math.exp(-(tailD * tailD) / 0.16);
    const rag = smoothstep(-0.42, 0.12, ringNoise(lon, 1.1, 31.7) + 0.5 * tail); // 0 = guler neted, 1 = fărâmicios
    // firimituri: bulgări mari + granulație, întinse orizontal (gelato rupt de spatulă)
    const crumb = 0.45 * fbm(dx * 4.2 + 1.3, dy * 9 - 4.1, dz * 4.2 + 2.2, 2)
        + 0.35 * fbm(dx * 9 + 1.3, dy * 15 - 4.1, dz * 9 + 2.2, 2)
        + 0.2 * fbm(dx * 21 - 7, dy * 26 + 3, dz * 21 + 11, 2);
    const reach = d.skirtR * (1.02 + 0.19 * lobe + 0.07 * lobe2 + 0.2 * tail);
    const skirt = reach / Math.max(cosEl, 0.7);
    const topDy = 0.27 + 0.22 * lobe + 0.1 * lobe2 + 0.08 * tail + 0.07 * rag * crumb;
    const mUp = 1 - smoothstep(topDy - 0.17 - 0.22 * (1 - rag), topDy + 0.04, dy); // gulerul neted se pierde lin în calotă
    if (skirt > r) r += (skirt - r) * mUp;
    r += mUp * rag * 0.15 * R * crumb;

    // marginea de jos a fustei: atârnă puțin peste buză; dedesubt suprafața intră în cornet
    const edgeDy = -0.22 - 0.06 * lobe + 0.09 * rag * fbm(dx * 7 + 9, 0.5, dz * 7 - 4, 2) + 0.06 * rag * crumb + 0.04 * tail;
    const under = smoothstep(edgeDy, edgeDy - 0.055, dy);
    const inR = (d.topRadius - d.wall) * 0.88;
    const rIn = Math.min(inR / Math.max(cosEl, 0.05), (d.scoopY - d.height + 0.2) / Math.max(-dy, 0.001));
    r = lerp(r, rIn, under);

    const zone = mUp * (1 - under);
    // calota stă puțin într-o parte, ca o bilă așezată de mână
    const lean = smoothstep(-0.1, 0.9, dy) * R;
    out[0] = dx * r + 0.09 * lean;
    out[1] = dy * r;
    out[2] = dz * r - 0.04 * lean;
    // cavitate: urmele de spatulă + cuta dintre calotă și fustă
    const crease = Math.max(0, 1 - Math.abs(dy - topDy) / 0.09) * clamp01((skirt - dome) / (0.12 * R));
    out[3] = clamp01((1 - fold) * poleFade * 0.7 + 0.7 * dent + 0.55 * crease + 0.5 * under);
    out[4] = clamp01(zone * rag * 1.15);
    return out;
}

const _p0 = [0, 0, 0, 0, 0], _p1 = [0, 0, 0, 0, 0], _p2 = [0, 0, 0, 0, 0];

/** Poziția + normala spre exterior a suprafeței cupei pentru o direcție. */
export function scoopSample(d, dx, dy, dz, out) {
    const eps = 0.012;
    let ax = 0, ay = 1, az = 0;
    if (Math.abs(dy) > 0.9) { ax = 1; ay = 0; }
    let t1x = ay * dz - az * dy, t1y = az * dx - ax * dz, t1z = ax * dy - ay * dx;
    const l1 = Math.hypot(t1x, t1y, t1z); t1x /= l1; t1y /= l1; t1z /= l1;
    const t2x = dy * t1z - dz * t1y, t2y = dz * t1x - dx * t1z, t2z = dx * t1y - dy * t1x;

    scoopSurface(d, dx, dy, dz, _p0);
    let ex = dx + eps * t1x, ey = dy + eps * t1y, ez = dz + eps * t1z, l = Math.hypot(ex, ey, ez);
    scoopSurface(d, ex / l, ey / l, ez / l, _p1);
    ex = dx + eps * t2x; ey = dy + eps * t2y; ez = dz + eps * t2z; l = Math.hypot(ex, ey, ez);
    scoopSurface(d, ex / l, ey / l, ez / l, _p2);

    const ux = _p1[0] - _p0[0], uy = _p1[1] - _p0[1], uz = _p1[2] - _p0[2];
    const vx = _p2[0] - _p0[0], vy = _p2[1] - _p0[1], vz = _p2[2] - _p0[2];
    let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
    let nl = Math.hypot(nx, ny, nz) || 1;
    if (nx * dx + ny * dy + nz * dz < 0 && dy > 0.2) nl = -nl;
    out.px = _p0[0]; out.py = _p0[1]; out.pz = _p0[2]; out.cav = _p0[3]; out.rag = _p0[4];
    out.nx = nx / nl; out.ny = ny / nl; out.nz = nz / nl;
    return out;
}

/** Cub-sferă deplasată: teselare uniformă, fără ciupituri la poli. */
export function buildScoopGeometry(d, { segments = 56 } = {}) {
    const box = new BoxGeometry(1, 1, 1, segments, segments, segments);
    const src = box.getAttribute('position');
    const count = src.count;
    const pos = new Float32Array(count * 3);
    const nor = new Float32Array(count * 3);
    const cav = new Float32Array(count);
    const rag = new Float32Array(count);
    const s = {};
    for (let i = 0; i < count; i++) {
        let x = src.getX(i), y = src.getY(i), z = src.getZ(i);
        const l = Math.hypot(x, y, z);
        x /= l; y /= l; z /= l;
        scoopSample(d, x, y, z, s);
        pos[i * 3] = s.px; pos[i * 3 + 1] = s.py; pos[i * 3 + 2] = s.pz;
        nor[i * 3] = s.nx; nor[i * 3 + 1] = s.ny; nor[i * 3 + 2] = s.nz;
        cav[i] = s.cav;
        rag[i] = s.rag;
    }
    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    geo.setAttribute('normal', new BufferAttribute(nor, 3));
    geo.setAttribute('aCav', new BufferAttribute(cav, 1));
    geo.setAttribute('aRag', new BufferAttribute(rag, 1));
    geo.setIndex(box.getIndex());
    box.dispose();
    geo.computeBoundingSphere();
    return geo;
}

/**
 * Împrăștiere deterministă a punctelor de topping pe calota cupei (partea de sus, spre cameră).
 * Întoarce [{ px,py,pz, nx,ny,nz, spin, tilt, size, pick }]
 */
export function buildToppingAnchors(d, count, seed = 7) {
    const rnd = mulberry32(seed);
    const anchors = [];
    const s = {};
    const minDist = 0.1 * d.domeR;
    let guard = 0;
    while (anchors.length < count && guard++ < count * 40) {
        const y = 0.66 + 0.32 * Math.pow(rnd(), 0.75); // presărat pe creștet
        const lon = rnd() * Math.PI * 2;
        const rr = Math.sqrt(1 - y * y);
        const dx = Math.cos(lon) * rr, dz = Math.sin(lon) * rr;
        if (dz < -0.35 && rnd() < 0.7) continue; // mai puține în spate
        scoopSample(d, dx, y, dz, s);
        if (s.cav > 0.5 || s.rag > 0.2) continue; // nu în cute și nu pe fusta fărâmicioasă
        let ok = true;
        for (const a of anchors) {
            if (Math.hypot(a.px - s.px, a.py - s.py, a.pz - s.pz) < minDist) { ok = false; break; }
        }
        if (!ok) continue;
        anchors.push({
            px: s.px, py: s.py, pz: s.pz, nx: s.nx, ny: s.ny, nz: s.nz,
            spin: rnd() * Math.PI * 2, tilt: (rnd() - 0.5) * 0.9, size: 0.7 + rnd() * 0.6, pick: rnd(),
        });
    }
    return anchors;
}

/** Pietricică neregulată folosită pentru fiecare bucată de topping (scalată / colorată pe instanță). */
export function buildToppingGeometry() {
    const geo = new IcosahedronGeometry(1, 1);
    const pos = geo.getAttribute('position');
    const nor = geo.getAttribute('normal');
    for (let i = 0; i < pos.count; i++) {
        const x = pos.getX(i), y = pos.getY(i), z = pos.getZ(i);
        const k = 1 + 0.3 * fbm(x * 1.4 + 9.1, y * 1.4 - 3.3, z * 1.4 + 0.7, 2);
        pos.setXYZ(i, x * k, y * k, z * k);
        // normale moi: amestec între normala sferei și cea a feței – aspect tocat, nu de piatră șlefuită
        const fx = nor.getX(i), fy = nor.getY(i), fz = nor.getZ(i);
        const nx = x * 0.7 + fx * 0.3, ny = y * 0.7 + fy * 0.3, nz = z * 0.7 + fz * 0.3;
        const l = Math.hypot(nx, ny, nz);
        nor.setXYZ(i, nx / l, ny / l, nz / l);
    }
    geo.deleteAttribute('uv');
    return geo;
}
