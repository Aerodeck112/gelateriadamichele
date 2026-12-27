// Site public: îmbunătățiri progresive. Tot conținutul este în HTML; nimic de aici nu condiționează accesul la el.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ---- Statistici: doar cu acord, fără date personale ---- */
const GA = document.body.dataset.ga4;
function track(name, label) {
  if (window.gtag && localStorage.getItem('consent') === 'da') window.gtag('event', name, label ? { eticheta: label } : {});
}
function loadGa() {
  if (!GA || window.gtag) return;
  window.dataLayer = window.dataLayer || [];
  window.gtag = function () { window.dataLayer.push(arguments); };
  window.gtag('js', new Date());
  window.gtag('config', GA, { anonymize_ip: true, allow_google_signals: false });
  const s = document.createElement('script');
  s.async = true; s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA);
  document.head.append(s);
}
if (GA) {
  const box = $('.consent');
  const state = localStorage.getItem('consent');
  if (state === 'da') loadGa(); else if (!state && box) box.hidden = false;
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-consent]');
    if (b) { localStorage.setItem('consent', b.dataset.consent); box.hidden = true; if (b.dataset.consent === 'da') loadGa(); }
    if (e.target.closest('[data-consent-open]')) box.hidden = false;
  });
}
document.addEventListener('click', (e) => {
  const t = e.target.closest('[data-track]');
  if (t) track(t.dataset.track, t.dataset.trackLabel);
});
const now = $('[data-track-now]');
if (now) { track(now.dataset.trackNow, now.dataset.trackLabel); now.focus(); }

/* ---- Selector de arome + scena 3D ---- */
const stage = $('.hero-stage');
if (stage) {
  const hero = stage.closest('[data-flavor-scope]') || stage;
  const radios = $$('input[name="aroma"]', stage);
  const nameEl = $('[data-flavor-name]', hero);
  const photo = $('.flavor-photo', stage);
  let scene = null;
  const flavors = radios.map((r) => JSON.parse(r.dataset.flavor));
  const apply = (f, user) => {
    hero.style.setProperty('--flavor', f.color);
    hero.style.setProperty('--flavor-accent', f.accent);
    if (nameEl && nameEl.textContent !== f.name) { nameEl.textContent = f.name; nameEl.style.animation = 'none'; void nameEl.offsetWidth; nameEl.style.animation = ''; }
    const ix = $('[data-flavor-index]', hero); if (ix) ix.textContent = String(flavors.indexOf(f) + 1).padStart(2, '0');
    const ghost = $('[data-flavor-ghost]', hero); if (ghost) ghost.textContent = f.name;
    if (photo && f.photo) { photo.src = f.photo; photo.alt = f.alt || f.name; photo.removeAttribute('srcset'); $$('source', photo.parentNode).forEach((s) => s.remove()); photo.hidden = false; }
    else if (photo) photo.hidden = !f.photo;
    if (scene) scene.setFlavor(f.slug);
    if (user) track('schimbare_aroma', f.slug);
  };
  radios.forEach((r, i) => r.addEventListener('change', () => { if (r.checked) { apply(flavors[i], true); const tr = r.closest('.flavor-track'), lb = r.parentNode; if (tr) tr.scrollTo({ left: lb.offsetLeft - (tr.clientWidth - lb.offsetWidth) / 2, behavior: reduced ? 'auto' : 'smooth' }); } }));
  // Swipe orizontal pe scenă: aroma următoare / anterioară. Gesturile verticale rămân pentru derulare.
  let sx = 0, sy = 0;
  const area = $('.stage-static', stage).parentNode;
  area.addEventListener('touchstart', (e) => { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, { passive: true });
  area.addEventListener('touchend', (e) => {
    if (e.target.closest('.flavor-picker') || !radios.length) return;
    const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
    if (Math.abs(dx) < 48 || Math.abs(dx) < Math.abs(dy) * 1.5) return;
    const i = radios.findIndex((r) => r.checked);
    const next = radios[(i + (dx < 0 ? 1 : -1) + radios.length) % radios.length];
    next.checked = true; next.dispatchEvent(new Event('change'));
  }, { passive: true });

  const cfg = JSON.parse(stage.dataset.scene || '{}');
  const conn = navigator.connection || {};
  const slow = conn.saveData || /(^|-)2g|3g/.test(conn.effectiveType || '');
  const canvas = $('.stage-canvas', stage);
  const start = async () => {
    if (!cfg.enabled || reduced || slow || !flavors.length || !canvas) return; // rămâne compoziția statică
    // Fără WebGL nu se mai descarcă scena deloc (și nu apar erori în consolă).
    const probe = document.createElement('canvas'); if (!(probe.getContext('webgl2') || probe.getContext('webgl'))) return;
    try {
      const { mountHeroScene } = await import('./scene/hero-scene.js');
      canvas.hidden = false;
      const lowPower = innerWidth <= 480 || (navigator.hardwareConcurrency || 4) <= 4 || (navigator.deviceMemory || 4) < 4;
      const fallback = () => { canvas.hidden = true; stage.classList.remove('scene-on'); scene = null; };
      scene = await mountHeroScene(canvas, { flavors, initial: (flavors[radios.findIndex((r) => r.checked)] || flavors[0]).slug, reducedMotion: false, lowPower, config: cfg.config, onContextLost: fallback });
      stage.classList.add('scene-on');
      let raf = 0;
      addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(() => { raf = 0; if (scene) { const r = hero.getBoundingClientRect(); if (hero.classList.contains('journey-on')) { scene.setScroll(parseFloat(hero.style.getPropertyValue('--p')) || 0); return; } scene.setScroll(Math.max(0, Math.min(1, (innerHeight - r.top) / (innerHeight + r.height)))); } }); }, { passive: true });
      if (matchMedia('(pointer: fine)').matches) hero.addEventListener('pointermove', (e) => { const r = hero.getBoundingClientRect(); if (scene) scene.setPointer(((e.clientX - r.left) / r.width) * 2 - 1, ((e.clientY - r.top) / r.height) * 2 - 1); }, { passive: true });
    } catch (err) { canvas.hidden = true; stage.classList.remove('scene-on'); }
  };
  // Scena se încarcă după primul cadru și după ce browserul e liber.
  // și numai când secțiunea se apropie de ecran.
  const idle = window.requestIdleCallback || ((f) => setTimeout(f, 600));
  const whenNear = () => {
    if (!('IntersectionObserver' in window)) return idle(start);
    const io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io.disconnect(); idle(start); } }, { rootMargin: '300px' });
    io.observe(stage);
  };
  if (document.readyState === 'complete') whenNear(); else addEventListener('load', whenNear, { once: true });
}

/* ---- Linia de spatulă: se desenează la derulare ---- */
const line = $('.spatula-line');
if (line && !reduced && 'IntersectionObserver' in window) {
  const band = line.parentNode; let on = false, raf = 0;
  line.style.setProperty('--draw', 0);
  const draw = () => { raf = 0; const r = band.getBoundingClientRect(); line.style.setProperty('--draw', Math.max(0, Math.min(1, (innerHeight - r.top) / (r.height + innerHeight * 0.4))).toFixed(3)); };
  new IntersectionObserver(([e]) => { on = e.isIntersecting; if (on) draw(); }).observe(band);
  addEventListener('scroll', () => { if (on && !raf) raf = requestAnimationFrame(draw); }, { passive: true });
}

/* ---- Taburi „Ce găsești azi?” ---- */
$$('[role=tablist]').forEach((list) => {
  const tabs = $$('[role=tab]', list);
  const select = (t) => tabs.forEach((x) => { const on = x === t; x.setAttribute('aria-selected', on); x.tabIndex = on ? 0 : -1; document.getElementById(x.getAttribute('aria-controls')).hidden = !on; });
  list.addEventListener('click', (e) => { const t = e.target.closest('[role=tab]'); if (t) select(t); });
  list.addEventListener('keydown', (e) => {
    const i = tabs.indexOf(document.activeElement); if (i < 0) return;
    const n = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
    if (n === undefined) return; e.preventDefault(); const t = tabs[(n + tabs.length) % tabs.length]; select(t); t.focus();
  });
});

/* ---- Cea mai apropiată gelaterie: calcul local, doar la cerere ---- */
const nearest = $('[data-nearest]');
const cards = $$('.loc[data-lat]');
if (nearest && cards.length && 'geolocation' in navigator) {
  nearest.hidden = false;
  nearest.addEventListener('click', () => navigator.geolocation.getCurrentPosition((p) => {
    const rad = (d) => d * Math.PI / 180;
    let best = null;
    cards.forEach((c) => {
      const la = +c.dataset.lat, lo = +c.dataset.lng, dLa = rad(la - p.coords.latitude), dLo = rad(lo - p.coords.longitude);
      const a = Math.sin(dLa / 2) ** 2 + Math.cos(rad(p.coords.latitude)) * Math.cos(rad(la)) * Math.sin(dLo / 2) ** 2;
      const km = 6371 * 2 * Math.asin(Math.sqrt(a));
      const out = $('.loc-distance', c); out.hidden = false; out.textContent = 'La aproximativ ' + (km < 1 ? Math.round(km * 1000) + ' m' : km.toFixed(1).replace('.', ',') + ' km') + ' în linie dreaptă';
      c.classList.remove('nearest'); if (!best || km < best.km) best = { c, km };
    });
    best.c.classList.add('nearest'); best.c.scrollIntoView({ block: 'center', behavior: reduced ? 'auto' : 'smooth' });
  }, () => { nearest.insertAdjacentHTML('afterend', ' <span role="status">Nu am putut afla poziția. Alegeți gelateria din listă.</span>'); nearest.hidden = true; }, { maximumAge: 600000, timeout: 8000 }));
}

/* ---- Galerie: vizualizare mărită ---- */
const lb = $('.lightbox');
if (lb && lb.showModal) {
  const links = $$('[data-lightbox] a'); let i = 0;
  const show = (n) => { i = (n + links.length) % links.length; const a = links[i]; $('img', lb).src = a.href; $('img', lb).alt = $('img', a).alt; $('figcaption', lb).textContent = a.dataset.caption || ''; };
  links.forEach((a, n) => a.addEventListener('click', (e) => { e.preventDefault(); show(n); lb.showModal(); }));
  $('.lb-close', lb).onclick = () => lb.close(); $('.lb-prev', lb).onclick = () => show(i - 1); $('.lb-next', lb).onclick = () => show(i + 1);
  lb.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') show(i - 1); if (e.key === 'ArrowRight') show(i + 1); });
  lb.addEventListener('click', (e) => { if (e.target === lb) lb.close(); });
}

/* ---- Călătoria aromelor: secțiunea rămâne fixată, iar derularea schimbă aroma ---- */
const journey = $('[data-journey]');
if (journey && !reduced) {
  const jr = $$('input[name="aroma"]', journey), n = jr.length;
  if (n > 1) {
    journey.classList.add('journey-on');
    let cur = 0, raf = 0, driving = false;
    const span = () => Math.max(1, journey.offsetHeight - innerHeight);
    const tick = () => {
      raf = 0; const r = journey.getBoundingClientRect(); const p = Math.max(0, Math.min(0.9999, -r.top / span()));
      journey.style.setProperty('--p', p.toFixed(4));
      const i = Math.floor(p * n);
      if (i !== cur && r.top <= 0 && r.bottom >= innerHeight * 0.6) { cur = i; driving = true; jr[i].checked = true; jr[i].dispatchEvent(new Event('change')); driving = false; }
    };
    addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(tick); }, { passive: true });
    jr.forEach((r, i) => r.addEventListener('change', () => { if (driving || !r.checked) return; cur = i; scrollTo({ top: scrollY + journey.getBoundingClientRect().top + ((i + 0.5) / n) * span(), behavior: 'smooth' }); }));
  }
}

/* ---- Locații: pe ecrane late defilează orizontal cât timp pagina se derulează; pe telefon rămâne glisarea nativă ---- */
$$('[data-carousel]').forEach((c) => {
  const track = $('.slides', c), slides = $$('.slide', c), n = slides.length;
  const pinned = !reduced && n > 1 && matchMedia('(min-width: 900px)').matches;
  if (pinned) {
    c.classList.add('pin-on'); c.style.height = `calc(100vh + ${(n - 1) * 65}vh)`;
    let raf = 0;
    const span = () => Math.max(1, c.offsetHeight - innerHeight);
    const tick = () => {
      raf = 0; const p = Math.max(0, Math.min(1, -c.getBoundingClientRect().top / span()));
      track.style.transform = `translate3d(${(-p * (n - 1) * slides[0].offsetWidth).toFixed(1)}px,0,0)`;
      const k = Math.round(p * (n - 1)); slides.forEach((sl, i) => sl.classList.toggle('current', i === k));
    };
    tick(); addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(tick); }, { passive: true }); addEventListener('resize', tick);
    $$('[data-dir]', c).forEach((b) => { b.hidden = false; b.addEventListener('click', () => scrollBy({ top: Number(b.dataset.dir) * span() / (n - 1), behavior: 'smooth' })); });
  } else {
    $$('[data-dir]', c).forEach((b) => { b.hidden = false; b.addEventListener('click', () => track.scrollBy({ left: Number(b.dataset.dir) * track.clientWidth, behavior: reduced ? 'auto' : 'smooth' })); });
  }
});

/* ---- Titluri care urcă, cifre care numără ---- */
if (!reduced && 'IntersectionObserver' in window) {
  const io2 = new IntersectionObserver((es) => es.forEach((e) => {
    if (!e.isIntersecting) return; io2.unobserve(e.target);
    if (e.target.matches('.facts strong')) {
      const end = parseInt(e.target.textContent, 10); if (!end) return; const t0 = performance.now(), from = end > 1000 ? end - 40 : 0;
      const step = (t) => { const k = Math.min(1, (t - t0) / 1400), ease = 1 - Math.pow(1 - k, 3); e.target.textContent = Math.round(from + (end - from) * ease); if (k < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    } else e.target.classList.add('in');
  }), { rootMargin: '0px 0px -10% 0px' });
  $$('main h2:not(.sr-only)').forEach((h) => { if (!h.closest('[data-reveal]')) { h.classList.add('rise'); io2.observe(h); } });
  $$('.facts strong').forEach((el) => io2.observe(el));
}

/* ---- Cursor propriu, doar cu mouse ---- */
if (!reduced && matchMedia('(hover: hover) and (pointer: fine)').matches) {
  const cur = document.createElement('div'); cur.className = 'cursor'; cur.setAttribute('aria-hidden', 'true'); document.body.append(cur);
  let x = 0, y = 0, tx = 0, ty = 0, raf = 0;
  const loop = () => { x += (tx - x) * 0.22; y += (ty - y) * 0.22; cur.style.transform = `translate3d(${x.toFixed(1)}px,${y.toFixed(1)}px,0)`; raf = Math.abs(tx - x) + Math.abs(ty - y) > 0.3 ? requestAnimationFrame(loop) : 0; };
  addEventListener('pointermove', (e) => {
    tx = e.clientX; ty = e.clientY; if (!cur.classList.contains('on')) { x = tx; y = ty; cur.classList.add('on'); }
    cur.classList.toggle('big', !!e.target.closest('a,button,label,summary,.gallery img')); if (!raf) raf = requestAnimationFrame(loop);
  }, { passive: true });
  document.addEventListener('pointerleave', () => cur.classList.remove('on'));
}

/* ---- Antet: fundal solid după ce pagina a fost derulată ---- */
const head = $('.site-header.over');
if (head) { const f = () => head.classList.toggle('stuck', scrollY > 40); f(); addEventListener('scroll', f, { passive: true }); }

/* ---- Apariții la derulare (conținutul rămâne vizibil fără JavaScript sau cu mișcare redusă) ---- */
// Paginile interioare: cardurile și fotografiile apar în cascadă.
if (!reduced) $$('.flavor-grid, .loc-grid, .gallery, .steps, .location-cols').forEach((g) => [...g.children].forEach((el, i) => {
  if (el.getBoundingClientRect().top < innerHeight * 0.9) return; // ce se vede deja la încărcare rămâne pe loc
  el.setAttribute('data-reveal', ''); el.style.transitionDelay = `${(i % 4) * 90}ms`;
}));
const reveals = $$('[data-reveal]');
if (reveals.length && !reduced && 'IntersectionObserver' in window) {
  const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }), { rootMargin: '0px 0px -12% 0px' });
  reveals.forEach((el) => io.observe(el));
} else reveals.forEach((el) => el.classList.add('in'));
/* ---- Primul cadru: fotografia se mișcă ușor mai lent decât pagina ---- */
const heroPhoto = $('.hero picture');
if (heroPhoto && !reduced) {
  let raf = 0;
  addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(() => { raf = 0; if (scrollY < innerHeight * 1.2) heroPhoto.style.transform = `translate3d(0,${(scrollY * 0.18).toFixed(1)}px,0)`; }); }, { passive: true });
}
