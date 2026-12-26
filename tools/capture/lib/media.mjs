// Media: alegerea candidaților, descărcare, deduplicare fizică după SHA-256, verificarea decodării.
import fs from 'node:fs';
import path from 'node:path';
import { sha256, wpOriginalCandidates, readJson } from './util.mjs';
import { looksLikeChallenge } from './net.mjs';
import { sniff, integrityProblem, DECODABLE, MEDIA_TYPES } from './imagemeta.mjs';
import { verifyDecode } from './render.mjs';

/** URL-urile de descărcat pentru un slot: cea mai lată variantă srcset, tot ce nu are lățime declarată, plus originalele WordPress deduse. */
export function plannedUrls(slot) {
  if (slot.inlineSvg) return [{ url: 'inline-svg:' + sha256(slot.inlineSvg), via: 'inline-svg' }];
  const maxW = Math.max(0, ...slot.candidates.map((c) => c.w || 0));
  const out = new Map();
  for (const c of slot.candidates) if (!c.w || c.w === maxW) out.set(c.url, { url: c.url, via: c.via });
  for (const c of slot.candidates) {
    for (const o of wpOriginalCandidates(c.url)) if (!out.has(o)) out.set(o, { url: o, via: 'wp-original', speculative: !slot.candidates.some((x) => x.url === o) });
  }
  return [...out.values()];
}

/** Toate sloturile cunoscute: din paginile capturate + biblioteca media din API-ul WordPress. */
export function allSlots(out, state) {
  const list = [];
  for (const [url, rec] of Object.entries(state.pages)) {
    if (rec.status !== 'ok' || !rec.slug) continue;
    for (const slot of readJson(path.join(out, 'pages', rec.slug, 'page.json')).slots) list.push({ page: url, slot });
  }
  (state.wpMedia || []).forEach((m, i) => list.push({ page: null, slot: { order: i, kind: 'wp-api', alt: m.alt, caption: m.caption, credit: null, title: m.title, candidates: [{ url: m.url, via: 'wp-json' }] } }));
  (state.assetLinks || []).forEach((a, i) => list.push({ page: a.from.find((f) => /^https?:/.test(f)) ?? null, slot: { order: 10000 + i, kind: 'file-link', alt: null, caption: null, credit: null, candidates: [{ url: a.url, via: 'link / sitemap' }] } }));
  return list;
}

function store(out, state, buf, kind) {
  const hash = sha256(buf);
  const rel = path.posix.join('originals', hash.slice(0, 2), `${hash}.${kind.ext}`);
  const file = path.join(out, rel);
  if (!fs.existsSync(file)) {
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file + '.part', buf);
    fs.renameSync(file + '.part', file);
    fs.chmodSync(file, 0o444); // doar citire
  }
  state.files[hash] ??= { sha256: hash, path: rel, type: kind.type, mime: kind.mime, ext: kind.ext, width: kind.width, height: kind.height, bytes: buf.length, integrity: integrityProblem(buf, kind.type), decode: null };
  return hash;
}

async function fetchOne(url, { out, state, net, mediaScope }) {
  if (!mediaScope(url)) return { result: 'refused', reason: 'gazdă în afara listei permise (adăugați --allow-host dacă aveți dreptul)' };
  if (!(await net.allowed(url))) return { result: 'refused', reason: 'interzis de robots.txt (sau robots.txt indisponibil)' };
  const r = await net.fetchChain(url, { allow: mediaScope });
  const base = { httpStatus: r.status, contentType: r.headers['content-type'] ?? null, finalUrl: r.finalUrl, chain: r.chain.length > 1 ? r.chain : undefined };
  if (r.error) return { ...base, result: 'missing', reason: 'eroare de rețea: ' + r.error, transient: true };
  if (r.externalRedirect) return { ...base, result: 'refused', reason: 'redirecționare către o gazdă nepermisă' };
  if (looksLikeChallenge(r.body)) return { ...base, result: 'refused', reason: 'blocked_challenge (verificare anti-bot)', transient: true };
  if (r.status === 401 || r.status === 403) return { ...base, result: 'refused', reason: 'acces refuzat de server' };
  if (r.status >= 400 || r.status < 200) return { ...base, result: 'missing', reason: 'HTTP ' + r.status, transient: r.status >= 500 || r.status === 429 };
  if (!r.body.length) return { ...base, result: 'corrupt', reason: 'fișier gol (0 octeți)' };
  const kind = sniff(r.body);
  if (!kind || !MEDIA_TYPES.has(kind.type)) return { ...base, result: 'corrupt', reason: `conținutul nu este un fișier media recunoscut (${kind?.type ?? 'tip necunoscut'})` };
  return { ...base, result: 'ok', sha256: store(out, state, r.body, kind) };
}

export async function downloadMedia(ctx) {
  const { out, state, log, save } = ctx;
  state.media ??= {}; state.files ??= {};
  const todo = new Map();
  for (const { slot } of allSlots(out, state)) {
    if (slot.inlineSvg) {
      const key = 'inline-svg:' + sha256(slot.inlineSvg);
      const buf = Buffer.from(slot.inlineSvg);
      const kind = sniff(buf) ?? { type: 'svg', mime: 'image/svg+xml', ext: 'svg', width: null, height: null };
      state.media[key] ??= { result: 'ok', sha256: store(out, state, buf, kind) };
      continue;
    }
    for (const c of plannedUrls(slot)) {
      const prev = state.media[c.url];
      if (prev && !prev.transient) { if (!c.speculative) delete prev.speculative; continue; }
      const cur = todo.get(c.url);
      todo.set(c.url, { speculative: (cur ? cur.speculative : true) && !!c.speculative });
    }
  }
  let n = 0;
  for (const [url, { speculative }] of todo) {
    let res;
    try { res = await fetchOne(url, ctx); } catch (e) { res = { result: 'missing', reason: 'eroare: ' + e.message, transient: true }; }
    if (speculative) res.speculative = true;
    state.media[url] = res;
    log(res.result === 'ok' || speculative ? 'info' : 'warn', 'media', { url, result: res.result, reason: res.reason, sha256: res.sha256, speculative: speculative || undefined });
    if (++n % 10 === 0) { save(); if (!ctx.quiet) console.log(`  media: ${n}/${todo.size}`); }
  }
  save();
  return { attempted: todo.size };
}

/** Decodare reală în Chromium; fișierele care nu se decodează devin „corrupt". */
export async function checkDecoding({ out, state, browser, log, save }) {
  const files = Object.values(state.files).filter((f) => DECODABLE.has(f.type) && !f.decode);
  const results = await verifyDecode(browser, files.map((f) => ({ id: f.sha256, path: path.resolve(out, f.path), mime: f.mime })));
  for (const f of files) {
    const r = results.get(f.sha256) ?? { ok: false, w: 0, h: 0 };
    f.decode = { ok: r.ok, naturalWidth: r.w, naturalHeight: r.h };
    if (r.ok && r.w > 0) { f.width ??= r.w; f.height ??= r.h; }
    if (!r.ok) log('warn', 'media_corrupt', { sha256: f.sha256, path: f.path });
  }
  save();
}

/** Rezultatul final pentru un URL de media. */
export function resolveMedia(state, url) {
  const m = state.media?.[url];
  if (!m) return { result: 'missing', reason: 'nedescărcat (captură incompletă)' };
  if (m.result !== 'ok') return m;
  const f = state.files[m.sha256];
  if (f.integrity) return { ...m, result: 'corrupt', reason: f.integrity, file: f };
  if (f.decode && !f.decode.ok) return { ...m, result: 'corrupt', reason: 'fișierul nu poate fi decodat ca imagine', file: f };
  return { ...m, file: f };
}
