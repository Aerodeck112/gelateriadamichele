// Scena cornetului – „De la laborator la cornet”.
// Un cornet procedural, modelat după produsul real (vafă aurie cu relief pătrat, șervețel alb cu bandă
// închisă, o cupă generoasă pusă cu spatula), desenat la cerere cu three.js.
//
//   const scene = await mountHeroScene(canvas, { flavors, initial, reducedMotion, lowPower, config, onContextLost });
//   scene.setFlavor('fistic'); scene.setScroll(0.4); scene.setPointer(0.2, -0.1);
//
// `config` vine din setările „scena” (vezi Site::DEFAULTS) – toate cheile sunt opționale și limitate aici.
// Respinge cu un Error având `code === 'NO_WEBGL'` când nu se poate crea un context WebGL.
import {
    BackSide,
    BoxGeometry,
    Color,
    DirectionalLight,
    Euler,
    Group,
    InstancedMesh,
    Matrix4,
    Mesh,
    MeshBasicMaterial,
    NeutralToneMapping,
    PCFShadowMap,
    PerspectiveCamera,
    PlaneGeometry,
    PMREMGenerator,
    Quaternion,
    Scene,
    SRGBColorSpace,
    Vector3,
    WebGLRenderer,
} from 'three';
import { buildConeGeometry, buildScoopGeometry, buildSleeveGeometry, buildToppingAnchors, buildToppingGeometry, makeDims } from './geometry.js';
import {
    createConeMaterial,
    createGroundMaterial,
    createScoopMaterial,
    createSleeveMaterial,
    createToppingMaterial,
    flavorParams,
} from './materials.js';

const ENTRY_MS = 880;
const FLAVOR_MS = 450;

const TOPPINGS = {
    alune: { colors: ['#c99a62', '#a9743e', '#e3c290', '#8a5a2c'], scale: [0.054, 0.044, 0.05], count: 30 },
    fistic: { colors: ['#9bb052', '#b9c86c', '#74863c', '#7d5a5f'], scale: [0.05, 0.032, 0.04], count: 30 },
    ciocolata: { colors: ['#3b2216', '#4d2e1d', '#2b1710'], scale: [0.09, 0.02, 0.045], count: 26 },
    fructe: { colors: ['#b8223f', '#cf3a52', '#96182f', '#d9566a'], scale: [0.052, 0.03, 0.046], count: 20 },
};

const easeOutCubic = (t) => 1 - Math.pow(1 - t, 3);
const easeInOut = (t) => t * t * (3 - 2 * t);
const clamp = (x, a, b) => (x < a ? a : x > b ? b : x);

const HEX = /^#[0-9a-f]{6}$/i;
const num = (v, def, a, b) => {
    const n = typeof v === 'string' ? parseFloat(v.replace(',', '.')) : Number(v);
    return Number.isFinite(n) ? clamp(n, a, b) : def;
};
const bool = (v, def) => (v === undefined || v === null || v === '' ? def : !(v === false || v === 0 || v === '0' || v === 'false'));
const hex = (v, def) => (typeof v === 'string' && HEX.test(v.trim()) ? v.trim() : def);

/** Configurarea scenei, cu valori implicite și limite sănătoase (orice vine greșit din setări e ignorat). */
export function normalizeConfig(c) {
    c = c && typeof c === 'object' ? c : {};
    return {
        cone_color: hex(c.cone_color, '#d9a866'),
        cone_height: num(c.cone_height, 1, 0.7, 1.4),
        cone_width: num(c.cone_width, 1, 0.7, 1.4),
        waffle_density: num(c.waffle_density, 1, 0.5, 2),
        waffle_pattern: c.waffle_pattern === 'romb' ? 'romb' : 'patrat',
        scoop_size: num(c.scoop_size, 1, 0.75, 1.35),
        scoops: Math.round(num(c.scoops, 1, 1, 3)),
        sleeve: bool(c.sleeve, true),
        sleeve_height: num(c.sleeve_height, 0.55, 0.3, 0.75),
        sleeve_color: hex(c.sleeve_color, '#f8f6f1'),
        sleeve_band_color: hex(c.sleeve_band_color, '#1f1b1a'),
    };
}

function noWebGL(cause) {
    const err = new Error('WebGL is not available');
    err.code = 'NO_WEBGL';
    if (cause) err.cause = cause;
    return err;
}

/** Small procedural studio (soft boxes) baked into a PMREM environment for image-based lighting. */
function buildEnvironment(renderer) {
    const env = new Scene();
    const geo = new BoxGeometry(1, 1, 1);
    const mats = [];
    const add = (color, intensity, px, py, pz, sx, sy, sz) => {
        const m = new MeshBasicMaterial({ color, side: BackSide });
        m.color.multiplyScalar(intensity);
        mats.push(m);
        const mesh = new Mesh(geo, m);
        mesh.position.set(px, py, pz);
        mesh.scale.set(sx, sy, sz);
        env.add(mesh);
    };
    add('#f3e9da', 0.55, 0, 0, 0, 30, 30, 30); // warm room
    const panel = (color, intensity, px, py, pz, sx, sy, sz) => {
        const m = new MeshBasicMaterial({ color });
        m.color.multiplyScalar(intensity);
        mats.push(m);
        const mesh = new Mesh(geo, m);
        mesh.position.set(px, py, pz);
        mesh.scale.set(sx, sy, sz);
        env.add(mesh);
    };
    panel('#fff4e4', 9, -11, 5, 4, 0.5, 9, 9); // key soft box (left)
    panel('#ffffff', 5, 0, 13, 0, 10, 0.5, 10); // top
    panel('#e8f0ff', 2.2, 12, 1, 3, 0.5, 7, 7); // cool fill (right)
    panel('#ffe9cf', 5, 6, 5, -12, 6, 6, 0.5); // rim from behind
    panel('#6b4a30', 0.35, 0, -12, 0, 30, 0.5, 30); // dark warm floor

    const pmrem = new PMREMGenerator(renderer);
    const target = pmrem.fromScene(env, 0.035, 0.1, 100);
    pmrem.dispose();
    geo.dispose();
    mats.forEach((m) => m.dispose());
    return target;
}

export async function mountHeroScene(
    canvas,
    { flavors = [], initial, reducedMotion = false, lowPower = false, config, onContextLost } = {},
) {
    if (!canvas || typeof canvas.getContext !== 'function') throw noWebGL();
    if (typeof window === 'undefined' || !window.WebGL2RenderingContext) throw noWebGL();

    let renderer;
    try {
        renderer = new WebGLRenderer({
            canvas,
            alpha: true,
            antialias: true,
            premultipliedAlpha: true,
            powerPreference: lowPower ? 'low-power' : 'high-performance',
        });
    } catch (e) {
        throw noWebGL(e);
    }
    if (!renderer.getContext() || renderer.getContext().isContextLost()) {
        renderer.dispose();
        throw noWebGL();
    }

    await null; // let the caller's microtasks run before the (synchronous) scene build

    renderer.setClearColor(0x000000, 0);
    renderer.outputColorSpace = SRGBColorSpace;
    renderer.toneMapping = NeutralToneMapping;
    renderer.toneMappingExposure = 1.0;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = PCFShadowMap;

    /* ---------------------------------------------------------------- scene */
    const scene = new Scene();
    let envTarget = buildEnvironment(renderer);
    scene.environment = envTarget.texture;
    scene.environmentIntensity = 0.62;

    const cfg = normalizeConfig(config);
    const D = makeDims(cfg);
    // Modelul stă cu punctul cel mai de jos (vârful hârtiei sau al vafei) pe sol, la y=0.
    const baseY = D.sleeveExt;
    const scoopY0 = baseY + D.scoopY; // originea primei cupe
    const totalH = scoopY0 + (D.scoops - 1) * D.scoopStep + D.scoopTop * (D.scoops > 1 ? 0.9 : 1);
    const halfW = Math.max(D.skirtR * 1.3, D.topRadius) + 0.1 * totalH + 0.08;
    const PIVOT_Y = totalH * 0.45;

    const camera = new PerspectiveCamera(26, 1, 0.5, 60);
    const lookAt = new Vector3(0.05, totalH * 0.5 - 0.04, 0);

    // Side studio lighting: key from the left, soft cool fill from the right, subtle warm rim from behind.
    const key = new DirectionalLight(0xfff1dc, 2.5);
    key.position.set(-3.6, 7.4, 4.4);
    key.target.position.set(0, 1.4, 0);
    key.castShadow = true;
    const shadowSize = lowPower ? 512 : 1024;
    key.shadow.mapSize.set(shadowSize, shadowSize);
    key.shadow.camera.left = -3.2;
    key.shadow.camera.right = 3.2;
    key.shadow.camera.top = 4.6;
    key.shadow.camera.bottom = -5.6;
    key.shadow.camera.near = 1;
    key.shadow.camera.far = 22;
    key.shadow.bias = -0.0006;
    key.shadow.normalBias = 0.025;
    key.shadow.radius = lowPower ? 4 : 6;
    const fill = new DirectionalLight(0xe4ecff, 0.38);
    fill.position.set(5, 2.5, 4);
    const rim = new DirectionalLight(0xffe2bd, 0.95);
    rim.position.set(3.5, 4.5, -6);
    scene.add(key, key.target, fill, rim);

    const stage = new Group(); // translated by scroll / pointer
    const pivot = new Group(); // tilt
    const spinner = new Group(); // spin around the cone's own axis
    pivot.position.y = PIVOT_Y;
    spinner.position.y = -PIVOT_Y;
    pivot.add(spinner);
    stage.add(pivot);
    scene.add(stage);

    const model = new Group(); // vafă + manșon + cupe, ridicate cu baseY
    model.position.y = baseY;
    spinner.add(model);

    const coneGeo = buildConeGeometry(D, lowPower ? { radial: 64, rows: 28 } : { radial: 112, rows: 44 });
    const coneMat = createConeMaterial(D, cfg.cone_color);
    const cone = new Mesh(coneGeo, coneMat);
    cone.castShadow = true;
    cone.receiveShadow = true;
    model.add(cone);

    let sleeveGeo = null, sleeveMat = null;
    if (D.sleeve) {
        sleeveGeo = buildSleeveGeometry(D, lowPower ? { radial: 48, rows: 24 } : { radial: 80, rows: 40 });
        sleeveMat = createSleeveMaterial(cfg.sleeve_color, cfg.sleeve_band_color);
        const sleeve = new Mesh(sleeveGeo, sleeveMat);
        sleeve.castShadow = true;
        sleeve.receiveShadow = true;
        model.add(sleeve);
    }

    const flavorBySlug = new Map(flavors.map((f) => [f.slug, f]));
    const firstFlavor = flavorBySlug.get(initial) || flavors[0] || { slug: '', color: '#f3e7cf', accent: '#e7d6b4', texture: 'neted', topping: null };

    // Cupele: aceeași geometrie, suprapuse; cele de sus sunt puțin mai mici și rotite, ca să nu pară copii.
    const scoopGeo = buildScoopGeometry(D, { segments: lowPower ? 30 : 60 });
    const scoopMat = createScoopMaterial(flavorParams(firstFlavor));
    const U = scoopMat.userData.uniforms;
    const scoopGroup = new Group(); // toate cupele: animația de intrare se aplică aici
    scoopGroup.position.y = scoopY0;
    spinner.add(scoopGroup);
    let topScoop = null;
    for (let i = 0; i < D.scoops; i++) {
        const g = new Group();
        const k = i === 0 ? 1 : 0.9 - 0.04 * (i - 1);
        g.position.set(i ? 0.05 * D.domeR * (i % 2 ? 1 : -1) : 0, i * D.scoopStep, i ? 0.03 * D.domeR : 0);
        g.rotation.y = i * 2.3;
        g.scale.setScalar(k);
        const mesh = new Mesh(scoopGeo, scoopMat);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        g.add(mesh);
        scoopGroup.add(g);
        topScoop = g;
    }

    // Toppings: one small instanced mesh, re-laid out per flavour.
    const maxToppings = lowPower ? 18 : 30;
    const anchors = buildToppingAnchors(D, maxToppings, 11);
    const toppingGeo = buildToppingGeometry();
    const toppingMat = createToppingMaterial();
    const toppings = new InstancedMesh(toppingGeo, toppingMat, Math.max(1, anchors.length));
    toppings.castShadow = true;
    toppings.receiveShadow = true;
    toppings.frustumCulled = false;
    toppings.visible = false;
    topScoop.add(toppings);

    const groundGeo = new PlaneGeometry(7, 7);
    const groundMat = createGroundMaterial();
    const ground = new Mesh(groundGeo, groundMat);
    ground.rotation.x = -Math.PI / 2;
    ground.position.y = -0.07;
    ground.receiveShadow = true;
    ground.renderOrder = -1;
    stage.add(ground);

    /* ------------------------------------------------------------- toppings */
    const _m = new Matrix4(), _q = new Quaternion(), _q2 = new Quaternion();
    const _p = new Vector3(), _s = new Vector3(), _n = new Vector3(), _up = new Vector3(0, 1, 0);
    const _e = new Euler(), _c = new Color();
    let toppingKind = null;
    const toppingSize = 0.62 * (D.domeR / 0.61);

    function layoutToppings(kind, scale) {
        const def = TOPPINGS[kind];
        if (!def || scale <= 0.001 || !anchors.length) {
            toppings.visible = false;
            return;
        }
        const n = Math.min(anchors.length, lowPower ? Math.ceil(def.count * 0.6) : def.count);
        for (let i = 0; i < n; i++) {
            const a = anchors[i];
            _n.set(a.nx, a.ny, a.nz);
            _q.setFromUnitVectors(_up, _n);
            _q2.setFromEuler(_e.set(a.tilt, a.spin, a.tilt * 0.6));
            _q.multiply(_q2);
            _s.set(def.scale[0], def.scale[1], def.scale[2]).multiplyScalar(a.size * scale * toppingSize);
            _p.set(a.px, a.py, a.pz).addScaledVector(_n, def.scale[1] * a.size * toppingSize * 0.35);
            toppings.setMatrixAt(i, _m.compose(_p, _q, _s));
            toppings.setColorAt(i, _c.set(def.colors[Math.floor(a.pick * def.colors.length) % def.colors.length]));
        }
        toppings.count = n;
        toppings.instanceMatrix.needsUpdate = true;
        if (toppings.instanceColor) toppings.instanceColor.needsUpdate = true;
        toppings.visible = true;
    }

    /* ---------------------------------------------------------------- state */
    let destroyed = false;
    let contextLost = false;
    let inView = true;
    let rafId = 0;
    let lastTime = 0;
    let pendingFrame = false;
    let frames = 0;

    let currentSlug = firstFlavor.slug;
    let entryT = reducedMotion ? ENTRY_MS : 0;
    let flavorT = FLAVOR_MS; // finished
    let prevTopping = null;
    let nextTopping = firstFlavor.topping || null;
    let toppingSwapped = true;
    toppingKind = nextTopping;
    layoutToppings(toppingKind, 1);

    let scrollTarget = 0, scrollCur = 0;
    let ptrTX = 0, ptrTY = 0, ptrX = 0, ptrY = 0;

    const _tip = new Vector3();

    function applyPose() {
        const p = scrollCur;
        const e = easeInOut(p);
        spinner.rotation.y = -0.35 + e * 1.15 + ptrX * 0.24;
        pivot.rotation.z = -0.13 - e * 0.09;
        pivot.rotation.x = 0.05 + e * 0.3 - ptrY * 0.09;
        pivot.rotation.y = ptrX * 0.05;
        stage.position.set(ptrX * 0.05 - e * 0.06, -e * 0.42 + ptrY * -0.03, 0);

        // entry: scoop drops in, squashes a little on contact, cone gives slightly
        let lift = 0, squash = 0;
        if (entryT < ENTRY_MS) {
            const drop = clamp(entryT / 540, 0, 1);
            lift = 0.46 * (1 - easeOutCubic(drop));
            const s = clamp((entryT - 430) / (ENTRY_MS - 430), 0, 1);
            squash = Math.sin(Math.PI * Math.pow(s, 0.6)) * (1 - s) * 1.35;
        }
        const sy = 1 - 0.075 * squash;
        const sxz = 1 + 0.04 * squash;
        scoopGroup.scale.set(sxz, sy, sxz);
        scoopGroup.position.y = scoopY0 + lift - (D.scoopY - D.height) * (1 - sy);
        pivot.position.y = PIVOT_Y - 0.035 * squash;

        // keep the contact shadow under the cone tip
        _tip.set(0, -PIVOT_Y, 0).applyEuler(pivot.rotation).add(pivot.position);
        ground.position.x = _tip.x;
        ground.position.z = _tip.z;
        groundMat.userData.uAlpha.value = 1 - 0.9 * e; // the shadow dissolves as the cone leaves with the scroll
    }

    function applyFlavor() {
        const t = clamp(flavorT / FLAVOR_MS, 0, 1);
        U.uMix.value = easeInOut(t);
        if (prevTopping !== nextTopping) {
            if (t < 0.4 && prevTopping) {
                layoutToppings(prevTopping, 1 - easeInOut(t / 0.4));
            } else {
                toppingSwapped = true;
                toppingKind = nextTopping;
                layoutToppings(nextTopping, prevTopping ? easeOutCubic((t - 0.4) / 0.6) : easeOutCubic(t));
            }
        }
        if (t >= 1) {
            U.uColA.value.copy(U.uColB.value);
            U.uAccA.value.copy(U.uAccB.value);
            U.uTexA.value.copy(U.uTexB.value);
            U.uMix.value = 0;
            prevTopping = nextTopping;
            toppingSwapped = true;
        }
    }

    /* ----------------------------------------------------------------- loop */
    const canRun = () => !destroyed && !contextLost && inView && !document.hidden;

    function frame(now) {
        rafId = 0;
        if (!canRun() || renderer.getContext().isContextLost()) {
            pendingFrame = true;
            return;
        }
        const dt = clamp(now - lastTime, 0, 250); // wall-clock based: slow devices drop frames, not time
        lastTime = now;
        let active = false;

        if (entryT < ENTRY_MS) {
            // a compile/upload hitch must not swallow the settle animation: advance by at most ~4 frames
            entryT = Math.min(ENTRY_MS, entryT + Math.min(dt, 64));
            active = active || entryT < ENTRY_MS;
        }
        if (flavorT < FLAVOR_MS) {
            flavorT = Math.min(FLAVOR_MS, flavorT + dt);
            applyFlavor();
            active = active || flavorT < FLAVOR_MS;
        }
        if (reducedMotion) {
            scrollCur = scrollTarget;
        } else {
            const k = 1 - Math.exp(-dt / 110);
            scrollCur += (scrollTarget - scrollCur) * k;
            ptrX += (ptrTX - ptrX) * k;
            ptrY += (ptrTY - ptrY) * k;
            if (Math.abs(scrollTarget - scrollCur) < 0.0008) scrollCur = scrollTarget; else active = true;
            if (Math.abs(ptrTX - ptrX) < 0.002) ptrX = ptrTX; else active = true;
            if (Math.abs(ptrTY - ptrY) < 0.002) ptrY = ptrTY; else active = true;
        }

        applyPose();
        renderer.render(scene, camera);
        frames++;
        pendingFrame = false;
        if (active) rafId = requestAnimationFrame(frame);
    }

    function invalidate() {
        if (destroyed) return;
        pendingFrame = true;
        if (rafId || !canRun()) return;
        lastTime = performance.now();
        rafId = requestAnimationFrame(frame);
    }

    function stopLoop() {
        if (rafId) cancelAnimationFrame(rafId);
        rafId = 0;
    }

    const animating = () =>
        entryT < ENTRY_MS || flavorT < FLAVOR_MS || scrollCur !== scrollTarget || ptrX !== ptrTX || ptrY !== ptrTY;

    function resumeIfNeeded() {
        if (canRun() && (pendingFrame || animating())) invalidate();
    }

    /* --------------------------------------------------------------- sizing */
    function resize() {
        if (destroyed) return;
        const w = Math.max(1, Math.round(canvas.clientWidth || canvas.width || 1));
        const h = Math.max(1, Math.round(canvas.clientHeight || canvas.height || 1));
        const small = Math.min(window.innerWidth || w, w) <= 480 || window.innerWidth <= 480;
        const cap = lowPower || small ? 1.5 : 2;
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, cap));
        renderer.setSize(w, h, false);
        const aspect = w / h;
        camera.aspect = aspect;
        const tanHalf = Math.tan((camera.fov * Math.PI) / 360);
        const dist = Math.max((totalH * 0.5 + 0.22) / tanHalf, halfW / (tanHalf * aspect));
        const elev = 0.2; // radians above the horizon – shows the top of the scoop and the ground shadow
        camera.position.set(lookAt.x + 0.0, lookAt.y + Math.sin(elev) * dist, Math.cos(elev) * dist);
        camera.lookAt(lookAt);
        camera.updateProjectionMatrix();
        // fade the cast shadow before it reaches the canvas edge
        groundMat.userData.uFade.value = clamp(dist * tanHalf * aspect - 0.15, 1.1, 3.1);
        invalidate();
    }

    /* --------------------------------------------------------------- events */
    function onLost(ev) {
        ev.preventDefault();
        contextLost = true;
        stopLoop();
        if (typeof onContextLost === 'function') onContextLost();
    }
    function onRestored() {
        if (destroyed) return;
        contextLost = false;
        // render-target contents are gone: rebuild the baked environment
        try {
            envTarget.dispose();
            envTarget = buildEnvironment(renderer);
            scene.environment = envTarget.texture;
        } catch (e) { /* keep direct lighting only */ }
        key.shadow.needsUpdate = true;
        invalidate();
    }
    function onVisibility() {
        if (document.hidden) stopLoop();
        else resumeIfNeeded();
    }
    canvas.addEventListener('webglcontextlost', onLost, false);
    canvas.addEventListener('webglcontextrestored', onRestored, false);
    document.addEventListener('visibilitychange', onVisibility, false);

    let io = null;
    if ('IntersectionObserver' in window) {
        io = new IntersectionObserver((entries) => {
            inView = entries[entries.length - 1].isIntersecting;
            if (inView) resumeIfNeeded();
            else stopLoop();
        }, { rootMargin: '64px' });
        io.observe(canvas);
    }
    let ro = null;
    let roFirst = true;
    if ('ResizeObserver' in window) {
        ro = new ResizeObserver(() => {
            if (roFirst) { roFirst = false; return; }
            resize();
        });
        ro.observe(canvas);
    }

    /* ---------------------------------------------------------- first frame */
    applyPose();
    resize();
    stopLoop();
    try {
        // wait for shader programs (KHR_parallel_shader_compile) so the first frames do not hitch
        await Promise.race([renderer.compileAsync(scene, camera), new Promise((r) => setTimeout(r, 2500))]);
    } catch (e) { /* fall through to a synchronous compile */ }
    if (renderer.getContext().isContextLost()) contextLost = true;
    renderer.render(scene, camera); // synchronous first frame so the caller can reveal the canvas
    frames++;
    pendingFrame = false;
    stopLoop(); // the frame queued by resize() is redundant now
    if (animating()) invalidate();

    /* ------------------------------------------------------------------ API */
    return {
        setFlavor(slug) {
            if (destroyed) return false;
            const f = flavorBySlug.get(slug);
            if (!f) return false;
            if (slug === currentSlug) return true;
            currentSlug = slug;
            const next = flavorParams(f);
            // freeze whatever is on screen now as the "from" state
            const m = U.uMix.value;
            if (m > 0) {
                U.uColA.value.lerp(U.uColB.value, m);
                U.uAccA.value.lerp(U.uAccB.value, m);
                U.uTexA.value.lerp(U.uTexB.value, m);
            }
            U.uColB.value.copy(next.color);
            U.uAccB.value.copy(next.accent);
            U.uTexB.value.copy(next.tex);
            prevTopping = toppingKind && toppings.visible ? toppingKind : null;
            nextTopping = f.topping && TOPPINGS[f.topping] ? f.topping : null;
            toppingSwapped = prevTopping === nextTopping;
            flavorT = reducedMotion ? FLAVOR_MS : 0;
            applyFlavor();
            invalidate();
            return true;
        },
        /** progress 0..1 of the hero scroll-out */
        setScroll(progress) {
            if (destroyed) return;
            const v = clamp(Number(progress) || 0, 0, 1);
            if (v === scrollTarget) return;
            scrollTarget = v;
            invalidate();
        },
        /** pointer position normalised to -1..1 (0,0 = centre of the hero; +y = down) */
        setPointer(xNorm, yNorm) {
            if (destroyed || reducedMotion) return;
            const x = clamp(Number(xNorm) || 0, -1, 1), y = clamp(Number(yNorm) || 0, -1, 1);
            if (x === ptrTX && y === ptrTY) return;
            ptrTX = x;
            ptrTY = y;
            invalidate();
        },
        resize,
        /** true while a rAF frame is scheduled */
        isRunning: () => rafId !== 0,
        /** number of frames rendered so far (diagnostics) */
        frameCount: () => frames,
        destroy() {
            if (destroyed) return;
            destroyed = true;
            stopLoop();
            canvas.removeEventListener('webglcontextlost', onLost, false);
            canvas.removeEventListener('webglcontextrestored', onRestored, false);
            document.removeEventListener('visibilitychange', onVisibility, false);
            if (io) io.disconnect();
            if (ro) ro.disconnect();
            scene.environment = null;
            envTarget.dispose();
            if (key.shadow.map) key.shadow.map.dispose();
            key.dispose();
            fill.dispose();
            rim.dispose();
            toppings.dispose();
            [coneGeo, sleeveGeo, scoopGeo, toppingGeo, groundGeo].forEach((g) => g && g.dispose());
            [coneMat, sleeveMat, scoopMat, toppingMat, groundMat].forEach((m) => m && m.dispose());
            renderer.renderLists.dispose();
            renderer.dispose();
        },
    };
}
