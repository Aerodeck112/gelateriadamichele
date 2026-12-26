// Redare cu Playwright: HTML randat, captură de ecran pe toată pagina, extragere, interacțiuni „best-effort".
import fs from 'node:fs';
import path from 'node:path';
import { UA } from './util.mjs';
import { looksLikeChallenge } from './net.mjs';
import { extractInPage, harvestImagesInPage, scrollInPage } from './extract.mjs';

export const VIEWPORTS = {
  mobile: { width: 390, height: 844, isMobile: true, hasTouch: true },
  desktop: { width: 1440, height: 900, isMobile: false, hasTouch: false },
};

// Elemente pe care se dă clic (niciodată în formulare, niciodată butoane de trimitere).
const CLICKABLE = {
  tabs: { limit: 30, repeat: 1, selector: '[role="tab"], [data-toggle="tab"], [data-bs-toggle="tab"], [data-toggle="collapse"], [data-bs-toggle="collapse"], .elementor-tab-title, .tab-title, .tabs-nav a, .accordion-button, details > summary' },
  sliders: { limit: 6, repeat: 8, selector: '.swiper-button-next, .slick-next, .owl-next, .flex-next, .splide__arrow--next, [data-slide="next"], [data-bs-slide="next"], [class*="slider" i] [class*="next" i], [class*="carousel" i] [class*="next" i], button[aria-label*="next" i], button[aria-label*="următor" i], button[aria-label*="urmator" i]' },
  lightbox: { limit: 40, repeat: 1, selector: '[data-lightbox], [data-fancybox], [data-elementor-open-lightbox="yes"], [data-rel^="lightbox"], [class*="lightbox" i]:not(body):not(html), a[href$=".jpg" i]:has(img), a[href$=".jpeg" i]:has(img), a[href$=".png" i]:has(img), a[href$=".webp" i]:has(img)' },
};

const safeClick = (el) => {
  if (el.closest('form') || el.matches('[type="submit"], [type="image"], [type="reset"], [download]')) return false;
  if (!(el.offsetWidth || el.offsetHeight || el.getClientRects().length)) return false;
  el.click(); return true;
};

async function interact(page, known) {
  const found = new Set(); let clicks = 0;
  const harvest = async () => { for (const u of await page.evaluate(harvestImagesInPage).catch(() => [])) if (!known.has(u)) found.add(u); };
  for (const [group, cfg] of Object.entries(CLICKABLE)) {
    const handles = (await page.$$(cfg.selector).catch(() => [])).slice(0, cfg.limit);
    for (const h of handles) {
      for (let i = 0; i < cfg.repeat; i++) {
        const done = await h.evaluate(safeClick).catch(() => false);
        if (!done) break;
        clicks++;
        await page.waitForTimeout(group === 'tabs' ? 120 : 250);
        await harvest();
        if (group === 'lightbox') { await page.keyboard.press('Escape').catch(() => {}); await page.waitForTimeout(80); }
      }
    }
  }
  return { clicks, images: [...found] };
}

/**
 * Redă o pagină într-un viewport. Nu trimite niciodată formulare: orice cerere care nu e GET/HEAD/OPTIONS este anulată,
 * evenimentul `submit` este blocat, iar navigările pornite după încărcare sunt anulate.
 */
export async function renderPage(browser, url, vpName, pageDir) {
  const vp = VIEWPORTS[vpName];
  const context = await browser.newContext({ viewport: { width: vp.width, height: vp.height }, isMobile: vp.isMobile, hasTouch: vp.hasTouch, deviceScaleFactor: 1, userAgent: UA, serviceWorkers: 'block', acceptDownloads: false });
  const result = { viewport: vpName, ok: false, blocked: false, blockedRequests: 0, errors: [] };
  try {
    await context.addInitScript(() => {
      addEventListener('submit', (e) => { e.preventDefault(); e.stopImmediatePropagation(); }, true);
      HTMLFormElement.prototype.submit = () => {}; HTMLFormElement.prototype.requestSubmit = () => {};
    });
    const page = await context.newPage();
    let locked = false;
    await context.route('**/*', (route) => {
      const req = route.request();
      if (!['GET', 'HEAD', 'OPTIONS'].includes(req.method())) { result.blockedRequests++; return route.abort('blockedbyclient'); }
      if (locked && req.isNavigationRequest() && req.frame() === page.mainFrame()) return route.abort('aborted');
      return route.continue();
    });
    page.on('dialog', (d) => d.dismiss().catch(() => {}));
    context.on('page', (p) => { if (p !== page) p.close().catch(() => {}); });

    const resp = await page.goto(url, { waitUntil: 'load', timeout: 60000 });
    locked = true;
    result.httpStatus = resp?.status() ?? null;
    result.finalUrl = page.url();
    await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
    if (looksLikeChallenge(Buffer.from(await page.content()))) { result.blocked = true; return result; }

    await page.evaluate(scrollInPage).catch((e) => result.errors.push('scroll: ' + e.message));
    await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});

    result.screenshot = path.join(pageDir, `screenshot-${vpName}.png`);
    await page.screenshot({ path: result.screenshot, fullPage: true, timeout: 60000 }).catch(async (e) => {
      result.errors.push('captură pe toată pagina eșuată, s-a salvat doar zona vizibilă: ' + e.message.split('\n')[0]);
      await page.screenshot({ path: result.screenshot });
    });
    result.html = path.join(pageDir, `rendered-${vpName}.html`);
    fs.writeFileSync(result.html, await page.content());
    result.data = await page.evaluate(extractInPage);

    const known = new Set(result.data.slots.flatMap((s) => s.candidates.map((c) => c.url)));
    const inter = await interact(page, known).catch((e) => { result.errors.push('interacțiuni: ' + e.message.split('\n')[0]); return { clicks: 0, images: [] }; });
    result.clicks = inter.clicks; result.interactionImages = inter.images;
    result.ok = true;
  } catch (e) {
    result.errors.push(e.message.split('\n')[0]);
  } finally {
    await context.close().catch(() => {});
  }
  return result;
}

/** Verifică decodarea imaginilor într-o pagină Chromium (naturalWidth > 0). `files` = [{ id, path, mime }]. */
export async function verifyDecode(browser, files) {
  const out = new Map();
  if (!files.length) return out;
  const context = await browser.newContext();
  const page = await context.newPage();
  const byId = new Map(files.map((f) => [f.id, f]));
  await page.route('**/*', (route) => {
    const u = new URL(route.request().url());
    const f = byId.get(u.pathname.slice(1));
    if (f) return route.fulfill({ path: f.path, contentType: f.mime });
    return route.fulfill({ status: u.pathname === '/' ? 200 : 404, contentType: 'text/html', body: '<!doctype html><title>decode</title>' });
  });
  await page.goto('http://decode.invalid/');
  for (const f of files) {
    const r = await page.evaluate(async (id) => {
      const img = new Image();
      img.src = '/' + id;
      try { await img.decode(); return { ok: true, w: img.naturalWidth, h: img.naturalHeight }; } catch { return { ok: false, w: 0, h: 0 }; }
    }, f.id).catch(() => ({ ok: false, w: 0, h: 0 }));
    out.set(f.id, f.mime === 'image/svg+xml' ? r : { ...r, ok: r.ok && r.w > 0 });
  }
  await context.close();
  return out;
}
