#!/usr/bin/env node
// Pachet public de conținut curățat (pentru importul în aplicația Laravel): content.json + media/ + checksums.json.
// Exclude: resturile de șablon semnalate, HTML-ul brut, capturile de ecran, fișierele corupte / lipsă.
import fs from 'node:fs';
import path from 'node:path';
import { parseArgs } from 'node:util';
import { readJson, sha256, writeJson } from './lib/util.mjs';
import { flagText } from './lib/flags.mjs';

const { values } = parseArgs({ options: { out: { type: 'string' }, package: { type: 'string' } } });
if (!values.out || !values.package) { console.error('Utilizare: node export-content.mjs --out <director captură> --package <director pachet>'); process.exit(1); }
const out = path.resolve(values.out), pkg = path.resolve(values.package);
for (const f of ['pages.json', 'media.json']) if (!fs.existsSync(path.join(out, f))) { console.error(`Lipsește ${f} în ${out}. Rulați mai întâi capture.mjs până la capăt.`); process.exit(1); }
if (fs.existsSync(pkg) && fs.readdirSync(pkg).length) { console.error(`Directorul pachetului ${pkg} nu este gol. Alegeți un director nou.`); process.exit(1); }

const capture = readJson(path.join(out, 'pages.json')), manifest = readJson(path.join(out, 'media.json'));
const files = new Map(manifest.items.filter((m) => m.sha256).map((m) => [m.sha256, m]));
const excluded = [], usedMedia = new Map();
const exclude = (page, kind, ref, text, flags) => excluded.push({ page, kind, ref, text: String(text ?? '').slice(0, 300), reasons: flags.map((f) => f.reason) });
const mediaOk = (id) => { const f = files.get(id); return f && f.result === 'ok' && !f.flags.length; };
const useMedia = (id) => { const f = files.get(id); usedMedia.set(id, f); return id; };

const pages = [];
for (const p of capture.pages.filter((x) => x.status === 'ok')) {
  const u = new URL(p.url);
  const clean = (where, text) => { const fl = p.flags.filter((f) => f.where === where); if (fl.length) { exclude(p.url, 'meta', where, text, fl); return null; } return text ?? null; };
  const blocks = [];
  for (const b of p.blocks) {
    if (b.flags.length) { exclude(p.url, b.type, `bloc ${b.order}`, b.text ?? b.items?.join(' • ') ?? b.alt, b.flags); continue; }
    const base = { id: `${p.slug}-b${b.order}`, order: blocks.length, type: b.type, region: b.region, section: b.section ?? null, hidden: b.visible === false, mobileOnly: b.viewport === 'mobile' };
    if (b.type === 'heading') blocks.push({ ...base, level: b.level, text: b.text });
    else if (b.type === 'list') blocks.push({ ...base, ordered: b.ordered, items: b.items });
    else if (b.type === 'button') blocks.push({ ...base, text: b.text, href: b.href });
    else if (b.type === 'image') {
      const slot = p.media.find((m) => m.order === b.mediaOrder);
      if (!b.media || !mediaOk(b.media)) { if (b.media && files.get(b.media)?.flags.length) exclude(p.url, 'image', `media ${b.media}`, files.get(b.media).sources[0].url, files.get(b.media).flags); continue; }
      blocks.push({ ...base, mediaId: useMedia(b.media), alt: b.alt ?? null, caption: slot?.caption ?? null, credit: slot?.credit ?? null });
    } else blocks.push({ ...base, type: 'paragraph', text: b.text });
  }
  const media = [];
  for (const m of p.media) {
    if (!m.best) continue;
    if (!mediaOk(m.best)) { const f = files.get(m.best); if (f?.flags.length) exclude(p.url, 'media', `slot ${m.order}`, f.sources[0].url, f.flags); continue; }
    media.push({ mediaId: useMedia(m.best), order: m.order, usage: m.kind, alt: m.alt, caption: m.caption, credit: m.credit });
  }
  const hard = (v) => flagText(typeof v === 'string' ? v : JSON.stringify(v)).filter((f) => f.rule !== 'text-engleza');
  const keep = (kind, ref, v) => { const fl = hard(v); if (fl.length) exclude(p.url, kind, ref, typeof v === 'string' ? v : JSON.stringify(v), fl); return !fl.length; };
  const og = Object.fromEntries(Object.entries(p.meta.openGraph).filter(([k, v]) => keep('meta', k, v ?? '')));
  const jsonLd = p.meta.jsonLd.filter((j, i) => keep('json-ld', `bloc ${i}`, j));
  pages.push({ id: p.slug, sourceUrl: p.url, path: u.pathname + u.search, lang: p.meta.lang ?? null,
    title: clean('titlu', p.meta.title), metaDescription: clean('meta description', p.meta.description), canonical: p.meta.canonical ?? null, openGraph: og, jsonLd,
    blocks, media,
    forms: p.forms.map((f) => ({ id: f.id, method: f.method, fields: f.fields.filter((x) => x.type !== 'hidden').map((x) => ({ tag: x.tag, type: x.type, name: x.name, label: hard(x.label ?? '').length ? null : x.label, required: x.required, options: x.options })) })) });
}
// Media doar din biblioteca WordPress (nefolosită pe pagini) – inclusă, marcată ca atare.
for (const m of files.values()) if (!usedMedia.has(m.sha256) && m.result === 'ok' && !m.flags.length && m.references.every((r) => r.source === 'wp-api')) usedMedia.set(m.sha256, m);

fs.mkdirSync(path.join(pkg, 'media'), { recursive: true });
const checksums = {}, media = [];
for (const [id, f] of usedMedia) {
  const rel = `media/${id}.${path.extname(f.path).slice(1)}`;
  fs.copyFileSync(path.join(out, f.path), path.join(pkg, rel));
  const actual = sha256(fs.readFileSync(path.join(pkg, rel)));
  if (actual !== id) { console.error(`EROARE: ${f.path} nu mai corespunde manifestului (rulați verify.mjs).`); process.exit(1); }
  checksums[rel] = actual;
  const ref = f.references.find((r) => r.alt) ?? f.references[0];
  media.push({ id, file: rel, mime: f.mime, type: f.type, width: f.width, height: f.height, bytes: f.bytes, sha256: id, originalUrls: f.sources.map((s) => s.url), alt: ref?.alt ?? null, caption: f.references.find((r) => r.caption)?.caption ?? null, credit: f.references.find((r) => r.credit)?.credit ?? null,
    usedOnPages: [...new Set(f.references.filter((r) => r.page).map((r) => r.page))], libraryOnly: f.references.every((r) => r.source === 'wp-api') });
}
const content = { schemaVersion: 1, generatedAt: new Date().toISOString(), source: { starts: capture.starts, capturedAt: capture.generatedAt, platform: capture.platform?.name ?? null },
  counts: { pages: pages.length, blocks: pages.reduce((n, p) => n + p.blocks.length, 0), media: media.length, excluded: excluded.length }, pages, media };
writeJson(path.join(pkg, 'content.json'), content);
checksums['content.json'] = sha256(fs.readFileSync(path.join(pkg, 'content.json')));
writeJson(path.join(pkg, 'checksums.json'), { algorithm: 'sha256', files: checksums });
writeJson(path.join(out, 'export-excluded.json'), { generatedAt: content.generatedAt, note: 'Elemente semnalate, excluse din pachetul public. De revizuit manual.', items: excluded });
console.log(`Pachet creat în ${pkg}: ${pages.length} pagini, ${content.counts.blocks} blocuri, ${media.length} fișiere media.`);
console.log(`Excluse (de revizuit — nu se publică automat): ${excluded.length} → ${path.join(out, 'export-excluded.json')}`);
