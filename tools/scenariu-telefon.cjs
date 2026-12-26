// Scenariul de telefon din specificație (§7): schimbă aroma, găsește Piața Teatrului, deschide traseul.
// Se repetă fără WebGL și cu mișcare redusă. Lățimi: 360, 390, 768, 1440, 1920.
const { chromium, devices } = require('playwright');
const base = 'http://127.0.0.1:8000';
const out = '/home/user/gelateriadamichele/docs/qa/capturi';
const log = [];
async function scenario(label, launch, ctxOpts) {
  const b = await chromium.launch(launch);
  const ctx = await b.newContext(ctxOpts);
  const p = await ctx.newPage(); const errs = [];
  p.on('pageerror', (e) => errs.push(String(e))); p.on('console', (m) => m.type() === 'error' && errs.push(m.text()));
  await p.goto(base + '/', { waitUntil: 'load' });
  const stage = p.locator('.hero-stage'); await stage.scrollIntoViewIfNeeded(); await p.waitForTimeout(3500);
  const scene = await p.evaluate(() => !!document.querySelector('.scene-on'));
  const before = await p.locator('[data-flavor-name]').textContent();
  const chip = p.locator('.flavor-chip', { hasText: 'Fistic' });
  await chip.scrollIntoViewIfNeeded(); await chip.click({ force: true }); await p.waitForTimeout(900);
  const after = await p.locator('[data-flavor-name]').textContent();
  const tint = await p.evaluate(() => getComputedStyle(document.querySelector('[data-flavor-scope]')).getPropertyValue('--flavor').trim());
  await p.screenshot({ path: `${out}/telefon-${label}-aroma.png` });
  // Găsește Piața Teatrului și traseul.
  const slide = p.locator('.slide', { hasText: 'Piața Teatrului' }); await slide.scrollIntoViewIfNeeded(); await p.waitForTimeout(500);
  const open = (await slide.locator('.open').textContent()).trim();
  const route = await slide.locator('a', { hasText: 'Deschide traseul' }).getAttribute('href');
  await p.screenshot({ path: `${out}/telefon-${label}-locatie.png` });
  await slide.locator('a', { hasText: 'Detalii' }).click(); await p.waitForLoadState('load');
  const h1 = (await p.locator('h1').textContent()).trim();
  const route2 = await p.locator('a', { hasText: 'Deschide traseul' }).first().getAttribute('href');
  const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  log.push({ label, scena3D: scene, aroma: `${before} → ${after}`, tenta: tint, program: open, traseu: route, paginaLocatie: h1, traseuPagina: route2 === route, depasireOrizontala: over, erori: errs });
  await b.close();
}
async function widths() {
  const b = await chromium.launch();
  for (const w of [360, 390, 768, 1440, 1920]) {
    const ctx = await b.newContext({ viewport: { width: w, height: w < 800 ? 800 : 1000 } });
    for (const path of ['/', '/locatii', '/arome', '/galerie', '/contact', '/evenimente', '/cum-producem', '/locatii/piata-teatrului']) {
      const p = await ctx.newPage(); await p.goto(base + path, { waitUntil: 'load' }); await p.waitForTimeout(400);
      const r = await p.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, h1: document.querySelectorAll('h1').length }));
      log.push({ latime: w, pagina: path, depasireOrizontala: r.over, h1: r.h1 });
      if (path === '/') await p.screenshot({ path: `${out}/acasa-${w}.png` });
      await p.close();
    }
    await ctx.close();
  }
  await b.close();
}
(async () => {
  const phone = { ...devices['Pixel 7'] };
  await scenario('webgl', {}, phone);
  await scenario('fara-webgl', { args: ['--disable-gpu', '--disable-3d-apis', '--disable-webgl'] }, phone);
  await scenario('miscare-redusa', {}, { ...phone, reducedMotion: 'reduce' });
  await widths();
  console.log(JSON.stringify(log, null, 1));
})();
