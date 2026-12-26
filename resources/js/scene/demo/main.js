// Standalone harness for the hero scene (not part of the Laravel/Vite app build).
import { mountHeroScene } from '../hero-scene.js';

const flavors = [
    { slug: 'fistic', name: 'Fistic', color: '#a9b877', accent: '#7d8f47', texture: 'bucati', topping: 'fistic' },
    { slug: 'capsuni', name: 'Căpșuni', color: '#eb8fa0', accent: '#c9405f', texture: 'neted', topping: 'fructe' },
    { slug: 'caramel-sarat', name: 'Caramel sărat', color: '#e2b274', accent: '#9a531b', texture: 'striat', topping: null },
    { slug: 'ciocolata-alune', name: 'Ciocolată cu alune', color: '#6b422b', accent: '#c59a63', texture: 'bucati', topping: 'alune' },
];

const qs = new URLSearchParams(location.search);
// ?cfg={...} – configurarea scenei, ca JSON (pentru verificări)
let config = null;
try { config = JSON.parse(qs.get('cfg') || 'null'); } catch (e) { config = null; }
const canvas = document.getElementById('scene');
const status = document.getElementById('status');
const bar = document.getElementById('flavors');
if (qs.has('clean')) document.body.classList.add('clean');

const log = { contextLost: 0, error: null };
window.__demo = { log, flavors, scene: null, ready: false };

function mark(slug) {
    bar.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.slug === slug)));
}

try {
    const t0 = performance.now();
    const scene = await mountHeroScene(canvas, {
        flavors,
        initial: qs.get('flavor') || 'fistic',
        reducedMotion: qs.has('rm') || (!qs.has('motion') && matchMedia('(prefers-reduced-motion: reduce)').matches),
        lowPower: qs.has('lp'),
        config,
        onContextLost: () => { log.contextLost++; status.textContent = 'context WebGL pierdut'; },
    });
    window.__demo.scene = scene;
    const tMounted = performance.now();
    (function watch() {
        if (scene.isRunning()) requestAnimationFrame(watch);
        else window.__demo.entrySettledMs = Math.round(performance.now() - tMounted);
    })();
    window.__demo.mountMs = Math.round(performance.now() - t0);
    status.textContent = `montat în ${window.__demo.mountMs} ms`;

    for (const f of flavors) {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = f.name;
        b.dataset.slug = f.slug;
        b.addEventListener('click', () => { scene.setFlavor(f.slug); mark(f.slug); });
        bar.append(b, ' ');
    }
    mark(qs.get('flavor') || 'fistic');

    const slider = document.getElementById('scroll');
    slider.addEventListener('input', () => scene.setScroll(Number(slider.value)));
    if (qs.has('scroll')) { slider.value = qs.get('scroll'); scene.setScroll(Number(slider.value)); }

    window.addEventListener('pointermove', (e) => {
        if (e.pointerType === 'touch') return;
        scene.setPointer((e.clientX / innerWidth) * 2 - 1, (e.clientY / innerHeight) * 2 - 1);
    }, { passive: true });
    window.addEventListener('resize', () => scene.resize());
} catch (err) {
    log.error = { code: err.code || null, message: String(err.message || err) };
    canvas.style.display = 'none';
    document.getElementById('fallback').style.display = 'block';
    status.textContent = `eroare: ${err.code || err.message}`;
}
window.__demo.ready = true;
