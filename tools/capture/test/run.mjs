// Teste de integrare pe site-ul local de test. Rulare: node --test test/run.mjs
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { loadChromium, readJson, sha256, wpOriginalCandidates } from '../lib/util.mjs';
import { Net, parseRobots, robotsAllows, looksLikeChallenge } from '../lib/net.mjs';
import { sniff, integrityProblem } from '../lib/imagemeta.mjs';
import { flagText } from '../lib/flags.mjs';
import { buildAssets, SPEC_SIZES } from './fixture/assets.mjs';
import { startFixture } from './fixture/server.mjs';

const ROOT = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const OUT = path.join(ROOT, 'test', 'output');
const UP = '/wp-content/uploads';
let assets, site;

function run(script, args) {
  return new Promise((resolve) => {
    const child = spawn(process.execPath, [path.join(ROOT, script), ...args], { cwd: ROOT });
    let stdout = '', stderr = '';
    child.stdout.on('data', (d) => { stdout += d; }); child.stderr.on('data', (d) => { stderr += d; });
    child.on('close', (code) => resolve({ code, stdout, stderr }));
  });
}
const captureArgs = (f, out, extra = []) => ['--start', f.alt + '/', '--start', f.base + '/', '--out', out, '--rate-ms', '10', '--backoff-ms', '30', '--quiet', ...extra];
const logEvents = (out) => fs.readFileSync(path.join(out, 'capture.log.jsonl'), 'utf8').trim().split('\n').map((l) => JSON.parse(l));

before(async () => {
  fs.rmSync(OUT, { recursive: true, force: true });
  const browser = await (await loadChromium()).launch();
  assets = await buildAssets(browser);
  await browser.close();
  site = await startFixture({ assets });
});
after(async () => { await site?.close(); });

test('unități: tipuri după magic bytes, dimensiuni, robots, challenge, semnalări', async () => {
  for (const [name, type] of [[`${UP}/2024/05/gelato.jpg`, 'jpeg'], [`${UP}/hero-bg.png`, 'png'], [`${UP}/galerie-bg.webp`, 'webp'], ['/pixel.gif', 'gif'], ['/logo.svg', 'svg'], ['/meniu.pdf', 'pdf']]) {
    const s = sniff(assets.get(name).body);
    assert.equal(s.type, type, name);
    const want = SPEC_SIZES[name] ?? { '/pixel.gif': [1, 1], '/logo.svg': [120, 40] }[name];
    if (want) assert.deepEqual([s.width, s.height], want, `dimensiuni ${name}`);
    assert.equal(integrityProblem(assets.get(name).body, type), null, name);
  }
  assert.match(integrityProblem(assets.get(`${UP}/corupt.png`).body, 'png'), /PNG/);
  assert.equal(sniff(Buffer.from('<!doctype html><title>x</title>')).type, 'html');
  assert.equal(sniff(Buffer.from('text oarecare')), null);

  const robots = parseRobots('User-agent: *\nDisallow: /privat/\nDisallow: /*.php$\nAllow: /privat/public/\n\nUser-agent: AltBot\nDisallow: /\nSitemap: http://x/s.xml');
  assert.equal(robotsAllows(robots.rules, '/privat/x'), false);
  assert.equal(robotsAllows(robots.rules, '/privat/public/a'), true);
  assert.equal(robotsAllows(robots.rules, '/a/b.php'), false);
  assert.equal(robotsAllows(robots.rules, '/a/b.php?x=1'), true);
  assert.equal(robotsAllows(robots.rules, '/'), true);
  assert.deepEqual(robots.sitemaps, ['http://x/s.xml']);
  assert.equal(robotsAllows(parseRobots('User-agent: GelateriaArchiver\nDisallow: /\n\nUser-agent: *\nDisallow:').rules, '/x'), false);

  assert.equal(looksLikeChallenge(fs.readFileSync(path.join(ROOT, 'test/fixture/site/challenge.html'))), true);
  assert.equal(looksLikeChallenge(fs.readFileSync(path.join(ROOT, 'test/fixture/site/index.html'))), false);
  assert.deepEqual(wpOriginalCandidates('http://x/a/foto-300x200.jpg'), ['http://x/a/foto.jpg']);
  assert.deepEqual(wpOriginalCandidates('http://x/a/foto-scaled.jpg'), ['http://x/a/foto.jpg']);
  assert.deepEqual(wpOriginalCandidates('http://x/a/foto.jpg'), []);
  assert.ok(flagText('Scrie la info@website.com').length);
  assert.ok(flagText('Lorem ipsum dolor').length);
  assert.ok(flagText('This is the best place for you and your family to have fun').length);
  assert.equal(flagText('Preparăm zilnic înghețată din lapte proaspăt și fructe de sezon.').length, 0);

  const net = new Net({ rateMs: 120 }); const t0 = Date.now();
  await net.throttle('a'); await net.throttle('a'); await net.throttle('b'); await net.throttle('a');
  const dt = Date.now() - t0;
  assert.ok(dt >= 230 && dt < 600, `limita de ritm per gazdă: ${dt} ms`);
});

let full; // rezultatul capturii complete, refolosit de testele următoare
test('captură completă', { timeout: 300_000 }, async (t) => {
  const out = path.join(OUT, 'full');
  const r = await run('capture.mjs', captureArgs(site, out));
  assert.equal(r.code, 0, r.stdout + r.stderr);
  const pagesDoc = readJson(path.join(out, 'pages.json')), mediaDoc = readJson(path.join(out, 'media.json'));
  const page = (p, host = site.base) => pagesDoc.pages.find((x) => x.url === host + p);
  const media = (p) => mediaDoc.items.find((m) => m.sources.some((s) => s.url === site.base + p));
  full = { out, pagesDoc, mediaDoc };
  t.diagnostic(`pagini: ${JSON.stringify(pagesDoc.counts)} · media: ${JSON.stringify(mediaDoc.counts)}`);

  await t.test('pagini, redirecționări, robots, sitemap, API WordPress', () => {
    for (const p of ['/', '/locatii/', '/galerie/', '/contact/', '/ascuns/', '/despre/']) assert.equal(page(p)?.status, 'ok', p);
    assert.deepEqual(pagesDoc.counts, { ok: 6, redirected: 2, http_error: 1, robots_disallowed: 1 });
    assert.equal(page('/', site.alt).status, 'redirected');
    assert.deepEqual(page('/', site.alt).redirectChain.map((c) => c.status), [301, 200]);
    assert.equal(page('/vechi/').finalUrl, site.base + '/locatii/');
    assert.equal(page('/vechi/').redirectChain[0].status, 301);
    assert.deepEqual([page('/lipsa/').status, page('/lipsa/').httpStatus], ['http_error', 404]);
    assert.equal(page('/privat/').status, 'robots_disallowed');
    assert.equal(site.stats.hits['/privat/'] ?? 0, 0, '/privat/ nu trebuie cerut niciodată');
    assert.ok(page('/ascuns/').discoveredFrom.includes('sitemap'));
    assert.ok(page('/despre/').discoveredFrom.includes('wp-json'));
    assert.equal(pagesDoc.platform.name, 'WordPress');
    assert.match(pagesDoc.platform.generator[0], /WordPress 6\.5/);
    assert.deepEqual(pagesDoc.sitemaps.filter((s) => s.count).map((s) => s.kind).sort(), ['index', 'urlset']);
    assert.deepEqual([pagesDoc.wpApi.pages.pagesFetched, pagesDoc.wpApi.pages.items, pagesDoc.wpApi.media.pagesFetched, pagesDoc.wpApi.media.items], [3, 5, 2, 3]);
    const apiDir = path.join(out, 'wp-api', `127.0.0.1_${site.port}`);
    assert.equal(readJson(path.join(apiDir, 'pages-page-3.json')).length, 1);
    for (const f of ['posts-page-1.json', 'categories-page-1.json', 'tags-page-1.json', 'types-page-1.json', 'media-page-2.json']) assert.ok(fs.existsSync(path.join(apiDir, f)), f);
    assert.ok(site.stats.requests.every((q) => /GelateriaArchiver\/1\.0/.test(q.ua)), 'UA onest la toate cererile');
  });

  await t.test('niciun formular trimis', () => {
    assert.equal(site.stats.nonGet, 0);
    assert.equal(site.stats.hits['/trimite'] ?? 0, 0);
    const form = page('/contact/').forms[0];
    assert.deepEqual(form.fields.map((f) => f.name), ['nume', 'email', 'subiect', 'mesaj', '_nonce', null]);
    assert.ok(!JSON.stringify(pagesDoc).includes('secret-care-nu-trebuie-salvat'), 'valorile câmpurilor ascunse nu se extrag');
  });

  await t.test('fișiere per pagină: HTML inițial, HTML randat, capturi de ecran', () => {
    for (const p of pagesDoc.pages.filter((x) => x.status === 'ok')) {
      assert.equal(sha256(fs.readFileSync(path.join(out, p.files.initialHtml))), p.initialHtmlSha256);
      for (const [vp, width] of [['mobile', 390], ['desktop', 1440]]) {
        assert.ok(fs.statSync(path.join(out, p.files.renderedHtml[vp])).size > 50);
        const shot = sniff(fs.readFileSync(path.join(out, p.files.screenshots[vp])));
        assert.ok(shot.type === 'png' && shot.width >= width, `${p.url} ${vp}`); // pagina poate fi mai lată decât viewportul
        if (p.url.endsWith('/contact/')) assert.equal(shot.width, width, `${p.url} ${vp}`);
      }
    }
    const g = page('/galerie/');
    assert.ok(sniff(fs.readFileSync(path.join(out, g.files.screenshots.desktop))).height > 1800, 'captură pe toată pagina');
    assert.match(fs.readFileSync(path.join(out, g.files.renderedHtml.desktop), 'utf8'), /class="lazy" src="\/wp-content\/uploads\/2024\/05\/vitrina-300x225\.jpg"/, 'lazy-load declanșat prin derulare');
    assert.match(fs.readFileSync(path.join(out, g.files.initialHtml), 'utf8'), /class="lazy" src="\/pixel\.gif"/);
  });

  await t.test('text în ordinea secțiunilor, metadate, linkuri, butoane', () => {
    const home = page('/');
    const texts = home.blocks.map((b) => b.text ?? (b.items ? b.items.join('|') : `[img ${b.alt}]`));
    const idx = (s) => texts.findIndex((x) => x.includes(s));
    assert.ok(idx('Gelato artizanal') < idx('Povestea noastră') && idx('Povestea noastră') < idx('Fistic de Bronte|Stracciatella') && idx('Fistic') < idx('Toate drepturile'), texts.join(' / '));
    assert.equal(home.blocks.find((b) => b.type === 'heading').level, 1);
    assert.ok(home.blocks.some((b) => b.text === 'Lămâie, mango și zmeură, fără lapte.' && b.visible === false), 'textul din tab-ul ascuns este extras');
    assert.equal(home.meta.title, 'Gelateria Da Michele — înghețată artizanală');
    assert.match(home.meta.description, /Înghețată artizanală/);
    assert.equal(home.meta.canonical, site.base + '/');
    assert.equal(home.meta.openGraph['og:title'], 'Gelateria Da Michele');
    assert.equal(home.meta.jsonLd[0]['@type'], 'IceCreamShop');
    assert.ok(home.links.some((l) => l.href === site.base + '/locatii/' && l.region === 'nav'));
    assert.ok(home.buttons.some((b) => b.text === 'Vezi locațiile'));
    assert.ok(home.viewports.desktop.clicks >= 2, 'clic pe tab-uri');
    assert.ok(home.blocks.some((b) => b.flags.some((f) => f.rule === 'lorem-ipsum')));
    const contact = page('/contact/');
    assert.ok(contact.blocks.some((b) => /info@website\.com/.test(b.text ?? '') && b.flags.length));
    assert.ok(contact.blocks.some((b) => /Your content goes here/.test(b.text ?? '') && b.flags.length));
    assert.ok(contact.flags.some((f) => f.where === 'link e-mail'));
    assert.equal(contact.meta.canonical, null);
  });

  await t.test('media: surse, deduplicare, original WordPress, rezultate', () => {
    const orig = media(`${UP}/2024/05/gelato.jpg`);
    assert.deepEqual([orig.result, orig.type, orig.width, orig.height], ['ok', 'jpeg', 1200, 800]);
    assert.ok(orig.sources.some((s) => s.url.endsWith('/duplicat.jpg')), 'două URL-uri, un singur fișier');
    assert.equal(sha256(fs.readFileSync(path.join(out, orig.path))), orig.sha256);
    assert.equal(orig.path, `originals/${orig.sha256.slice(0, 2)}/${orig.sha256}.jpg`);
    assert.equal(fs.statSync(path.join(out, orig.path)).mode & 0o222, 0, 'doar-citire');
    const homeSlot = page('/').media.find((m) => m.alt === 'Vitrina cu gelato');
    assert.equal(homeSlot.best, orig.sha256, 'se alege originalul, nu miniatura -300x200');
    assert.ok(orig.references.some((r) => r.page === site.base + '/' && r.alt === 'Vitrina cu gelato' && r.selected && r.via === 'wp-original'));
    assert.ok(orig.references.some((r) => r.source === 'wp-api'));

    const g = page('/galerie/');
    const bySlot = (alt) => g.media.find((m) => m.alt === alt);
    assert.equal(bySlot('Gelato în vitrină').best, orig.sha256);
    assert.ok(bySlot('Gelato în vitrină').files.some((f) => f.via.includes('srcset') && f.url.endsWith('gelato-768x512.jpg')));
    assert.equal(bySlot('Cornet cu două cupe').best, media(`${UP}/cornet.webp`).sha256, 'picture/source: cea mai mare variantă');
    assert.deepEqual([media(`${UP}/cornet.webp`).type, media(`${UP}/cornet.webp`).width], ['webp', 600]);
    const lb = bySlot('Cupa casei');
    assert.equal(lb.best, media(`${UP}/lightbox-full.jpg`).sha256);
    assert.deepEqual([lb.caption, lb.credit], ['Cupa casei, servită cu frișcă. Foto: Ana Popescu', 'Ana Popescu']);
    assert.equal(bySlot('Vitrina, încărcată leneș').best, media(`${UP}/2024/05/vitrina.jpg`).sha256, 'data-src + original WordPress');
    assert.ok(bySlot('Vitrina, încărcată leneș').files.some((f) => f.via.includes('data-src')));
    assert.ok(g.media.some((m) => m.kind === 'css-background' && m.best === media(`${UP}/galerie-bg.webp`).sha256));
    assert.ok(page('/').media.some((m) => m.kind === 'css-background' && m.best === media(`${UP}/hero-bg.png`).sha256));
    assert.ok(g.media.some((m) => m.kind === 'interaction' && m.best === media(`${UP}/slide-2.jpg`).sha256), 'imagine apărută doar după clic pe slider');
    assert.equal(media(`${UP}/corupt.png`).result, 'corrupt');
    assert.equal(bySlot('Imagine stricată').best, null);
    assert.deepEqual([media(`${UP}/lipsa.jpg`).result, media(`${UP}/lipsa.jpg`).sources[0].httpStatus], ['missing', 404]);
    assert.equal(mediaDoc.items.find((m) => m.sources[0].url === 'http://cdn.example.invalid/foto.jpg').result, 'refused');
    assert.equal(media(`${UP}/flaky.png`).result, 'ok', 'reîncercare după 503');
    assert.ok(logEvents(out).some((e) => e.event === 'retry' && e.url.endsWith('/flaky.png') && e.status === 503));
    assert.ok(media(`${UP}/doar-api.png`).references.every((r) => r.source === 'wp-api'));
    assert.equal(media('/meniu.pdf').type, 'pdf');
    assert.equal(media('/logo.svg').type, 'svg');
    assert.ok(mediaDoc.items.some((m) => m.type === 'svg' && m.sources[0].url.startsWith('inline-svg:')), 'SVG inline');
    assert.ok(page('/').media.some((m) => m.kind === 'icon' && m.best === media('/favicon.png').sha256));
    assert.ok(page('/locatii/').media.some((m) => m.kind === 'video-poster' && m.best === media(`${UP}/poster.jpg`).sha256));
    assert.equal(media(`${UP}/clip.mp4`).result, 'missing');
    assert.ok(media(`${UP}/demo-placeholder.jpg`).flags.length);
    assert.ok(mediaDoc.items.filter((m) => m.result === 'ok' && m.mime.startsWith('image/')).every((m) => m.decode?.ok && m.width > 0 && m.height > 0));
    assert.deepEqual(mediaDoc.counts, { files: 22, ok: 21, corrupt: 1, missing: 2, refused: 1 });
  });

  await t.test('redirects.csv, missing.csv, third-party.json, report.html', () => {
    const redirects = fs.readFileSync(path.join(out, 'redirects.csv'), 'utf8');
    assert.match(redirects, new RegExp(`${site.base}/vechi/,/vechi/,/locatii/,redirecționare 301,301,redirected`));
    assert.match(redirects, new RegExp(`${site.base}/contact/,/contact/,/contact/,păstrează aceeași cale,200,ok`));
    const missing = fs.readFileSync(path.join(out, 'missing.csv'), 'utf8');
    for (const s of ['/lipsa/,http_error,404', 'lipsa.jpg,missing,404', 'corupt.png,corrupt', 'cdn.example.invalid/foto.jpg,refused', '/privat/,robots_disallowed']) assert.ok(missing.includes(s), s);
    assert.equal(missing.trim().split('\n').length, 7, missing);
    const third = readJson(path.join(out, 'third-party.json')).hosts;
    assert.deepEqual(third.map((h) => h.host), ['cdn.example.invalid', 'maps.example.invalid']);
    assert.ok(third[1].kinds.includes('iframe') && third[0].kinds.includes('script'));
    const report = fs.readFileSync(path.join(out, 'report.html'), 'utf8');
    for (const s of ['destinație nouă', 'nemapat', 'de revizuit — nu se publică automat', 'info@website.com', 'Lorem ipsum', 'screenshot-mobile.png', 'screenshot-desktop.png', 'Povestea noastră']) assert.ok(report.includes(s), s);
  });
});

test('captură întreruptă cu --max-pages, apoi --resume', { timeout: 300_000 }, async (t) => {
  const out = path.join(OUT, 'resumed');
  const first = await run('capture.mjs', captureArgs(site, out, ['--max-pages', '3']));
  assert.equal(first.code, 3, first.stdout + first.stderr);
  assert.match(first.stderr, /INCOMPLETĂ.*--resume/s);
  const mid = readJson(path.join(out, 'state.json'));
  assert.ok(mid.queue.length > 0);
  assert.equal(Object.values(mid.pages).filter((p) => p.status === 'ok').length, 3);
  assert.ok(!fs.existsSync(path.join(out, 'pages.json')), 'fără rapoarte înainte de finalizare');

  const again = await run('capture.mjs', captureArgs(site, out));
  assert.equal(again.code, 1, 'fără --resume nu suprascriem o captură existentă');
  assert.match(again.stderr, /--resume/);

  const second = await run('capture.mjs', ['--out', out, '--resume', '--rate-ms', '10', '--backoff-ms', '30', '--quiet']);
  assert.equal(second.code, 0, second.stdout + second.stderr);
  const a = readJson(path.join(out, 'pages.json')), b = full.pagesDoc;
  assert.deepEqual(a.counts, b.counts);
  assert.deepEqual(a.pages.map((p) => [p.url, p.status]).sort(), b.pages.map((p) => [p.url, p.status]).sort());
  assert.deepEqual(readJson(path.join(out, 'media.json')).counts, full.mediaDoc.counts);
  const done = logEvents(out).filter((e) => e.event === 'page_done' && e.status === 'ok').map((e) => e.url);
  assert.equal(new Set(done).size, done.length, 'nicio pagină procesată de două ori');
  assert.equal(logEvents(out).filter((e) => e.event === 'run_start').length, 2);
  t.diagnostic(`reluare: ${done.length} pagini ok în total, din care 3 în prima rulare`);
});

test('verify.mjs: integritate și detectarea modificărilor', async (t) => {
  const out = path.join(OUT, 'resumed');
  const good = await run('verify.mjs', ['--out', out]);
  assert.equal(good.code, 0, good.stdout + good.stderr);
  assert.match(good.stdout, /Verificate: 22 fișiere · în regulă: 22 · probleme: 0/);
  const item = readJson(path.join(out, 'media.json')).items.find((m) => m.type === 'jpeg');
  const file = path.join(out, item.path);
  fs.chmodSync(file, 0o644); fs.appendFileSync(file, 'x'); fs.chmodSync(file, 0o444);
  fs.writeFileSync(path.join(out, 'originals', 'intrus.bin'), 'x');
  const bad = await run('verify.mjs', ['--out', out, '--json']);
  assert.equal(bad.code, 1);
  const rep = JSON.parse(bad.stdout);
  assert.deepEqual(rep.problems.map((p) => p.problem).sort(), ['SHA-256 diferit', 'fișier în originals/ care nu apare în media.json']);
  assert.equal(rep.problems.find((p) => p.problem === 'SHA-256 diferit').path, item.path);
  t.diagnostic(good.stdout.trim().split('\n')[0]);
});

test('export-content.mjs: pachet public curățat', async (t) => {
  const pkg = path.join(OUT, 'package');
  const r = await run('export-content.mjs', ['--out', full.out, '--package', pkg]);
  assert.equal(r.code, 0, r.stdout + r.stderr);
  const raw = fs.readFileSync(path.join(pkg, 'content.json'), 'utf8'), content = JSON.parse(raw);
  assert.equal(content.schemaVersion, 1);
  assert.equal(content.pages.length, 6);
  for (const s of ['info@website.com', 'Lorem ipsum', 'Your content goes here', 'demo-placeholder', '<html', 'secret-care-nu-trebuie-salvat', '_nonce']) assert.ok(!raw.includes(s), `pachetul nu trebuie să conțină: ${s}`);
  const home = content.pages.find((p) => p.path === '/');
  assert.ok(home.blocks.some((b) => b.type === 'heading' && b.level === 1 && b.text.startsWith('Gelato artizanal')));
  assert.ok(home.blocks.some((b) => b.type === 'list' && b.items.length === 3));
  assert.deepEqual(home.blocks.map((b) => b.order), home.blocks.map((_, i) => i));
  const img = home.blocks.find((b) => b.type === 'image' && b.alt === 'Vitrina cu gelato');
  const m = content.media.find((x) => x.id === img.mediaId);
  assert.deepEqual([m.width, m.height, m.mime], [1200, 800, 'image/jpeg']);
  const checks = readJson(path.join(pkg, 'checksums.json'));
  const onDisk = fs.readdirSync(pkg, { recursive: true, withFileTypes: true }).filter((f) => f.isFile()).map((f) => path.relative(pkg, path.join(f.parentPath, f.name)).split(path.sep).join('/')).filter((f) => f !== 'checksums.json').sort();
  assert.deepEqual(Object.keys(checks.files).sort(), onDisk);
  for (const [f, sum] of Object.entries(checks.files)) assert.equal(sha256(fs.readFileSync(path.join(pkg, f))), sum, f);
  assert.ok(onDisk.every((f) => !/\.html?$/.test(f)), 'fără HTML brut în pachet');
  assert.equal(content.media.length, 15, 'doar cea mai bună variantă per imagine; fără fișierul corupt și fără imaginea demo');
  assert.ok(!content.media.some((x) => x.originalUrls.some((u) => /corupt|gelato-300x200|lightbox-thumb/.test(u))));
  assert.ok(content.media.every((x) => fs.existsSync(path.join(pkg, x.file))));
  assert.ok(content.media.some((x) => x.libraryOnly));
  const excluded = readJson(path.join(full.out, 'export-excluded.json')).items;
  assert.ok(excluded.length >= 4 && excluded.some((e) => /info@website\.com/.test(e.text)));
  t.diagnostic(r.stdout.trim().replace(/\n/g, ' | '));
});

test('pagina de verificare anti-bot: blocked_challenge și ieșire cu cod 2', { timeout: 120_000 }, async (t) => {
  const blocked = await startFixture({ assets, mode: 'challenge' });
  try {
    const out = path.join(OUT, 'blocked');
    const r = await run('capture.mjs', ['--start', blocked.base + '/', '--start', blocked.alt + '/', '--out', out, '--rate-ms', '10', '--quiet']);
    assert.equal(r.code, 2, r.stdout + r.stderr);
    assert.match(r.stderr, /verificare anti-bot/);
    assert.match(r.stderr, /altă rețea/);
    assert.match(r.stderr, /lista albă \(whitelist\)/);
    const state = readJson(path.join(out, 'state.json'));
    assert.deepEqual(Object.values(state.pages).map((p) => p.status), ['blocked_challenge', 'blocked_challenge']);
    assert.ok(!fs.existsSync(path.join(out, 'pages')), 'pagina de verificare nu se salvează drept conținut');
    assert.ok(!fs.existsSync(path.join(out, 'pages.json')));
    assert.ok(blocked.stats.requests.length <= 4, `cereri puține când suntem blocați: ${blocked.stats.requests.length}`);
    t.diagnostic(`cereri făcute în modul blocat: ${blocked.stats.requests.length}`);
  } finally { await blocked.close(); }
});
