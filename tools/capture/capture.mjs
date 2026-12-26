#!/usr/bin/env node
// Arhivarea unui site public: descoperire, captură pagini (HTML inițial + randat, capturi de ecran), media, rapoarte.
import fs from 'node:fs';
import path from 'node:path';
import { parseArgs } from 'node:util';
import { EXIT, UA, createLogger, loadChromium, looksLikeAsset, normalizeUrl, readJson, sha256, slugFor, writeJson } from './lib/util.mjs';
import { Net, looksLikeChallenge } from './lib/net.mjs';
import { sniff } from './lib/imagemeta.mjs';
import { detectPlatform, discoverSitemaps, fetchWpApi } from './lib/discover.mjs';
import { renderPage } from './lib/render.mjs';
import { checkDecoding, downloadMedia } from './lib/media.mjs';
import { buildOutputs } from './lib/outputs.mjs';

const HELP = `Utilizare:
  node capture.mjs --start <url> [--start <url2>] --out <director> [opțiuni]

Opțiuni:
  --start <url>        URL de pornire (se poate repeta; ex. varianta cu și fără www)
  --out <director>     directorul de ieșire (în afara Git și a rădăcinii web publice!)
  --resume             continuă o captură întreruptă din state.json
  --rate-ms <ms>       pauză minimă între cereri către aceeași gazdă (implicit 1500)
  --retries <n>        reîncercări la erori de rețea / 429 / 5xx (implicit 3)
  --max-pages <n>      procesează cel mult n pagini în această rulare, apoi se oprește (se continuă cu --resume)
  --allow-host <gazdă> gazdă suplimentară permisă pentru pagini și media (se poate repeta; ex. un CDN propriu)
  --finalize           generează media și rapoartele chiar dacă au rămas pagini în coadă
  --backoff-ms <ms>    baza pentru backoff exponențial (implicit 2000)
  --quiet              fără mesaje de progres
Coduri de ieșire: 0 = complet, 1 = eroare, 2 = blocat de verificarea anti-bot, 3 = incomplet (rulați cu --resume).`;

const BLOCKED_MESSAGE = (urls) => `
EROARE: site-ul a răspuns cu pagina de verificare anti-bot a găzduirii („One moment, please...") în loc de conținut.
URL-uri blocate: ${urls.join(', ')}
Unealta NU ocolește această verificare și nu a salvat pagina de verificare drept conținut.
Ce puteți face:
  1. rulați unealta din altă rețea (de exemplu de pe calculatorul propriu, cu o conexiune obișnuită, nu dintr-un centru de date);
  2. cereți furnizorului de găzduire să treacă adresa IP a acestui calculator pe lista albă (whitelist);
  3. apoi reluați cu aceeași comandă plus --resume.`;

const SKIP_URL = /\/(wp-admin|wp-login\.php|xmlrpc\.php|wp-json|cdn-cgi)(\/|$|\?)|\/feed\/?$|[?&](replytocom|add-to-cart|share|s)=/i;
const RETRY_ON_RESUME = new Set(['blocked_challenge', 'error', 'render_error']);

function parseCli() {
  let values;
  try {
    ({ values } = parseArgs({ options: {
      start: { type: 'string', multiple: true }, out: { type: 'string' }, resume: { type: 'boolean' }, finalize: { type: 'boolean' }, quiet: { type: 'boolean' }, help: { type: 'boolean', short: 'h' },
      'rate-ms': { type: 'string' }, retries: { type: 'string' }, 'max-pages': { type: 'string' }, 'backoff-ms': { type: 'string' }, 'allow-host': { type: 'string', multiple: true },
    } }));
  } catch (e) { fail(`Argumente invalide: ${e.message}\n\n${HELP}`); }
  if (values.help) { console.log(HELP); process.exit(EXIT.OK); }
  const num = (name, def) => { if (values[name] == null) return def; const n = Number(values[name]); if (!Number.isFinite(n) || n < 0) fail(`Valoare invalidă pentru --${name}: ${values[name]}`); return n; };
  if (!values.out) fail(`Lipsește --out.\n\n${HELP}`);
  return { starts: values.start ?? [], out: path.resolve(values.out), resume: !!values.resume, finalize: !!values.finalize, quiet: !!values.quiet,
    rateMs: num('rate-ms', 1500), retries: num('retries', 3), maxPages: num('max-pages', 0), backoffMs: num('backoff-ms', 2000), allowHosts: values['allow-host'] ?? [] };
}
function fail(msg, code = EXIT.ERROR) { console.error(msg); process.exit(code); }

const opts = parseCli();
const statePath = path.join(opts.out, 'state.json');
let state;
if (fs.existsSync(statePath)) {
  if (!opts.resume) fail(`În ${opts.out} există deja o captură (state.json). Folosiți --resume pentru a continua sau alegeți alt director --out.`);
  state = readJson(statePath);
  for (const h of opts.allowHosts) if (!state.hosts.includes(h)) state.hosts.push(h);
  for (const [url, rec] of Object.entries(state.pages)) {
    if (RETRY_ON_RESUME.has(rec.status)) { rec.status = 'pending'; delete rec.error; if (!state.queue.includes(url)) state.queue.push(url); }
  }
  if (state.starts.some((s) => state.pages[s]?.status === 'pending')) state.steps.starts = false;
} else {
  const starts = [...new Set(opts.starts.map((s) => normalizeUrl(s)))];
  if (!starts.length || starts.includes(null)) fail(`Este nevoie de cel puțin un --start cu URL http(s) valid.\n\n${HELP}`);
  state = { version: 1, createdAt: new Date().toISOString(), userAgent: UA, starts, hosts: [...new Set([...starts.map((s) => new URL(s).host), ...opts.allowHosts])],
    steps: { starts: false, discovery: false }, queue: [], pages: {}, robots: {}, sitemaps: [], platform: null, wpApi: null, wpMedia: [], media: {}, files: {} };
}
fs.mkdirSync(opts.out, { recursive: true });
const log = createLogger(path.join(opts.out, 'capture.log.jsonl'), { quiet: opts.quiet });
const save = () => { state.updatedAt = new Date().toISOString(); writeJson(statePath, state); };
const net = new Net({ rateMs: opts.rateMs, retries: opts.retries, backoffMs: opts.backoffMs, log });
const inScope = (u) => { try { return state.hosts.includes(new URL(u).host); } catch { return false; } };
let browser = null;
const getBrowser = async () => (browser ??= await (await loadChromium()).launch());
const shutdown = async (code) => { save(); await browser?.close().catch(() => {}); process.exit(code); };
process.on('SIGINT', () => { log('warn', 'interrupted', {}, '\nÎntrerupt. Starea a fost salvată; continuați cu --resume.'); shutdown(EXIT.INCOMPLETE); });

function enqueue(raw, from) {
  const url = normalizeUrl(raw);
  if (!url || !inScope(url) || SKIP_URL.test(url) || looksLikeAsset(url)) return;
  if (!state.pages[url]) { state.pages[url] = { status: 'pending', from: [] }; state.queue.push(url); }
  const rec = state.pages[url];
  if (from && from !== url && rec.from.length < 5 && !rec.from.includes(from)) rec.from.push(from);
}

/** Procesează un URL: robots → fetch simplu (lanț de redirecționări) → HTML inițial → redare mobil + desktop → page.json. */
async function processPage(url) {
  let rec = state.pages[url], target = url;
  const done = (r, status, extra = {}) => { Object.assign(r, { status, ...extra }); log(status === 'ok' ? 'info' : 'warn', 'page_done', { url: target, status, httpStatus: r.httpStatus ?? null, finalUrl: r.finalUrl }, `  [${status}] ${target}`); return status; };
  const robots = await net.robotsFor(new URL(url).origin);
  state.robots[new URL(url).origin] = { status: robots.status, rules: robots.rules, sitemaps: robots.sitemaps, blocked: robots.blocked, unavailable: robots.unavailable };
  if (robots.blocked && !state.starts.includes(url)) return done(rec, 'blocked_challenge', { note: 'robots.txt a primit pagina de verificare anti-bot' });
  if (!robots.blocked && !(await net.allowed(url))) return done(rec, 'robots_disallowed', { note: robots.unavailable ? 'robots.txt indisponibil (eroare server) – nu accesăm nimic' : 'interzis de robots.txt' });

  const r = await net.fetchChain(url, { allow: inScope });
  Object.assign(rec, { chain: r.chain, httpStatus: r.status, finalUrl: r.finalUrl });
  if (r.error) return done(rec, 'error', { error: r.error });
  if (r.externalRedirect) return done(rec, 'redirect_external');
  if (looksLikeChallenge(r.body)) return done(rec, 'blocked_challenge');
  if (r.finalUrl !== url) {
    done(rec, 'redirected');
    target = r.finalUrl;
    const existing = state.pages[target];
    if (existing && existing.status !== 'pending') { existing.redirectedFrom = [...new Set([...(existing.redirectedFrom ?? []), url])]; return 'redirected'; }
    rec = state.pages[target] ??= { status: 'pending', from: [] };
    Object.assign(rec, { chain: r.chain.slice(-1), httpStatus: r.status, finalUrl: target, redirectedFrom: [...new Set([...(rec.redirectedFrom ?? []), url])] });
    if (!rec.from.includes(url)) rec.from.push(url);
    if (!(await net.allowed(target))) return done(rec, 'robots_disallowed', { note: 'interzis de robots.txt' });
  }
  if (r.status >= 400) return done(rec, 'http_error');
  const kind = sniff(r.body);
  if ((kind && kind.type !== 'html') || (!kind && !/html|xml/i.test(r.headers['content-type'] ?? 'text/html'))) {
    (state.assetLinks ??= []).push({ url: target, from: rec.from });
    return done(rec, 'asset', { note: 'fișier, nu pagină HTML: ' + (kind?.type ?? r.headers['content-type']) });
  }

  rec.slug = slugFor(target);
  const dir = path.join(opts.out, 'pages', rec.slug);
  fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(dir, 'initial.html'), r.body); // octeții exacți primiți de la server
  const b = await getBrowser(), renders = {};
  for (const vp of ['mobile', 'desktop']) {
    await net.throttle(new URL(target).host);
    renders[vp] = await renderPage(b, target, vp, dir);
    if (renders[vp].blocked) return done(rec, 'blocked_challenge', { note: `pagina randată (${vp}) este pagina de verificare anti-bot` });
  }
  const main = renders.desktop.ok ? renders.desktop : renders.mobile.ok ? renders.mobile : null;
  if (!main) return done(rec, 'render_error', { error: [...renders.mobile.errors, ...renders.desktop.errors].join(' | ') });
  const data = main.data, rel = (f) => (f ? path.relative(opts.out, f).split(path.sep).join('/') : null);

  // Reunim ce diferă pe celălalt viewport: texte, linkuri și media care apar doar pe mobil.
  const secondary = main === renders.desktop && renders.mobile.ok ? renders.mobile.data : null;
  const blocks = data.blocks.map((x) => ({ ...x, viewport: main.viewport }));
  const slots = data.slots.map((s) => ({ ...s, viewport: main.viewport }));
  const links = [...data.links];
  if (secondary) {
    const texts = new Set(data.blocks.map((x) => JSON.stringify([x.type, x.text ?? x.items ?? x.alt])));
    for (const x of secondary.blocks) if (x.type !== 'image' && !texts.has(JSON.stringify([x.type, x.text ?? x.items ?? x.alt]))) blocks.push({ ...x, order: blocks.length, viewport: 'mobile' });
    const known = new Set(slots.flatMap((s) => [...s.candidates.map((c) => c.url), s.inlineSvg ?? '']));
    for (const s of secondary.slots) if (s.inlineSvg ? !known.has(s.inlineSvg) : s.candidates.some((c) => !known.has(c.url))) slots.push({ ...s, order: slots.length, viewport: 'mobile' });
    const hrefs = new Set(links.map((l) => l.href));
    for (const l of secondary.links) if (!hrefs.has(l.href)) links.push({ ...l, viewport: 'mobile' });
  }
  const known = new Set(slots.flatMap((s) => s.candidates.map((c) => c.url)));
  for (const u of new Set([...(renders.desktop.interactionImages ?? []), ...(renders.mobile.interactionImages ?? [])])) {
    if (!known.has(u)) { known.add(u); slots.push({ order: slots.length, kind: 'interaction', viewport: null, selector: null, region: null, alt: null, caption: null, credit: null, candidates: [{ url: u, via: 'clic (slider / lightbox / tab)', w: null }] }); }
  }
  for (const l of links) { // documente legate (zip, docx...) care nu sunt deja sloturi
    const u = normalizeUrl(l.href ?? '');
    if (u && inScope(u) && looksLikeAsset(u) && !known.has(u)) { known.add(u); slots.push({ order: slots.length, kind: 'file-link', viewport: null, selector: null, region: l.region, alt: l.text, caption: null, credit: null, candidates: [{ url: u, via: 'href', w: null }] }); }
  }
  const vpInfo = Object.fromEntries(Object.entries(renders).map(([k, v]) => [k, { ok: v.ok, httpStatus: v.httpStatus ?? null, clicks: v.clicks ?? 0, blockedNonGetRequests: v.blockedRequests, errors: v.errors, scrollHeight: v.data?.scrollHeight ?? null }]));
  writeJson(path.join(dir, 'page.json'), { url: target, slug: rec.slug, capturedAt: new Date().toISOString(), httpStatus: r.status, initialHtmlSha256: sha256(r.body),
    files: { initialHtml: rel(path.join(dir, 'initial.html')), renderedHtml: { mobile: rel(renders.mobile.html), desktop: rel(renders.desktop.html) }, screenshots: { mobile: rel(renders.mobile.screenshot), desktop: rel(renders.desktop.screenshot) } },
    viewports: vpInfo, meta: data.meta, blocks, links, buttons: data.buttons, forms: data.forms, embeds: data.embeds, slots });
  if (state.platform && !state.platform.generator?.length && data.meta.generator.length) state.platform.generator = data.meta.generator;
  for (const l of links) if (l.href) enqueue(l.href, target);
  if (data.meta.canonical) enqueue(data.meta.canonical, target);
  return done(rec, 'ok');
}

async function safeProcess(url) {
  try { return await processPage(url); } catch (e) {
    Object.assign(state.pages[url], { status: 'error', error: e.message.split('\n')[0] });
    log('error', 'page_done', { url, status: 'error', error: e.stack }, `  [error] ${url}: ${e.message.split('\n')[0]}`);
    return 'error';
  }
}
const blockedUrls = () => Object.entries(state.pages).filter(([, r]) => r.status === 'blocked_challenge').map(([u]) => u);
async function exitBlocked() { log('error', 'blocked_challenge', { urls: blockedUrls() }, BLOCKED_MESSAGE(blockedUrls())); await shutdown(EXIT.BLOCKED); }

// ===================== rulare =====================
log('info', 'run_start', { starts: state.starts, resume: opts.resume, rateMs: opts.rateMs, retries: opts.retries, maxPages: opts.maxPages }, `Arhivare ${state.starts.join(', ')} → ${opts.out}${opts.resume ? ' (reluare)' : ''}`);
let processed = 0;
const budgetLeft = () => !opts.maxPages || processed < opts.maxPages;
state.starts.forEach((s) => enqueue(s, null));
save();

// 1. URL-urile de pornire (și robots.txt). Dacă sunt blocate de verificarea anti-bot, ne oprim imediat.
if (!state.steps.starts) {
  for (const s of state.starts) {
    if (state.pages[s].status !== 'pending') continue;
    await safeProcess(s); processed++;
    state.queue = state.queue.filter((u) => state.pages[u].status === 'pending');
    save();
  }
  const finalStatus = (u) => { const r = state.pages[u]; return r.status === 'redirected' && state.pages[r.finalUrl] ? state.pages[r.finalUrl].status : r.status; };
  if (state.starts.some((s) => finalStatus(s) === 'blocked_challenge') && !state.starts.some((s) => finalStatus(s) === 'ok')) await exitBlocked();
  if (!state.starts.some((s) => finalStatus(s) === 'ok')) {
    log('error', 'start_failed', { statuses: state.starts.map((s) => [s, finalStatus(s)]) }, `EROARE: niciun URL de pornire nu a putut fi capturat: ${state.starts.map((s) => `${s} → ${finalStatus(s)}`).join('; ')}`);
    await shutdown(EXIT.ERROR);
  }
  state.steps.starts = true; save();
}

// 2. Descoperire: sitemap-uri, platformă, API REST WordPress.
if (!state.steps.discovery) {
  if (!opts.quiet) console.log('Descoperire: robots.txt, sitemap-uri, platformă...');
  const origins = [...new Set(Object.keys(state.pages).filter((u) => state.pages[u].status === 'ok').map((u) => new URL(u).origin))];
  const robotsSitemaps = [];
  for (const o of origins) robotsSitemaps.push(...(await net.robotsFor(o)).sitemaps);
  const sm = await discoverSitemaps(net, origins, robotsSitemaps, inScope, log);
  state.sitemaps = sm.sitemaps;
  sm.urls.forEach((u) => enqueue(u, 'sitemap'));
  const firstOk = Object.entries(state.pages).find(([, r]) => r.status === 'ok');
  const html = fs.readFileSync(path.join(opts.out, 'pages', firstOk[1].slug, 'initial.html'), 'utf8');
  state.platform = await detectPlatform(net, new URL(firstOk[0]).origin, html, inScope);
  state.platform.generator = readJson(path.join(opts.out, 'pages', firstOk[1].slug, 'page.json')).meta.generator;
  if (state.platform.generator.some((g) => /wordpress/i.test(g)) && state.platform.name !== 'WordPress') { state.platform.name = 'WordPress'; state.platform.signals.push('meta generator'); }
  log('info', 'platform', state.platform, `Platformă: ${state.platform.name} (${[...state.platform.signals, ...state.platform.generator].join(', ') || 'fără indicii'})`);
  if (state.platform.wpApi) {
    const wp = await fetchWpApi(net, state.platform.wpApi.root, opts.out, inScope, log);
    state.wpApi = wp.summary; state.wpMedia = wp.media;
    wp.links.forEach((u) => enqueue(u, 'wp-json'));
  }
  state.steps.discovery = true; save();
}

// 3. Parcurgerea cozii de pagini.
let blockedStreak = 0;
while (state.queue.length && budgetLeft()) {
  const url = state.queue[0];
  if (state.pages[url].status === 'pending') {
    if (!opts.quiet) console.log(`Pagina ${Object.values(state.pages).filter((r) => r.status !== 'pending').length + 1}/${Object.keys(state.pages).length}: ${url}`);
    const status = await safeProcess(url); processed++;
    blockedStreak = status === 'blocked_challenge' ? blockedStreak + 1 : 0;
  }
  state.queue = state.queue.filter((u) => u !== url && state.pages[u].status === 'pending');
  save();
  if (blockedStreak >= 3) await exitBlocked(); // nu insistăm când găzduirea ne cere verificare
}
if (state.queue.length && !opts.finalize) {
  log('warn', 'incomplete', { remaining: state.queue.length }, `\nCaptură INCOMPLETĂ: au rămas ${state.queue.length} pagini în coadă (limita --max-pages). Continuați cu aceeași comandă plus --resume.`);
  await shutdown(EXIT.INCOMPLETE);
}

// 4. Media + verificarea decodării, 5. fișierele de ieșire.
if (!opts.quiet) console.log('Descărcare media...');
const mediaHosts = (u) => inScope(u);
await downloadMedia({ out: opts.out, state, net, mediaScope: mediaHosts, log, save, quiet: opts.quiet });
await checkDecoding({ out: opts.out, state, browser: await getBrowser(), log, save });
const summary = buildOutputs(opts.out, state);
state.completedAt = new Date().toISOString();
log('info', 'run_end', { summary, requests: net.requests }, `\nGata. Pagini: ${JSON.stringify(summary.pages)} · Media: ${JSON.stringify(summary.media)} (${summary.files} fișiere unice) · Terți: ${summary.thirdParty}\nRaport: ${path.join(opts.out, 'report.html')}`);
if (blockedUrls().length) await exitBlocked();
await shutdown(state.queue.length ? EXIT.INCOMPLETE : EXIT.OK);
