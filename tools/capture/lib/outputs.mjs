// Fișierele de ieșire: pages.json, media.json, redirects.csv, missing.csv, third-party.json, report.html.
import fs from 'node:fs';
import path from 'node:path';
import { esc, readJson, toCsv, writeAtomic, writeJson, UA } from './util.mjs';
import { allSlots, plannedUrls, resolveMedia } from './media.mjs';
import { flagText, flagMediaUrl, blockText, REVIEW_LABEL } from './flags.mjs';

const UNMAPPED = 'nemapat';
const KNOWN_SERVICES = [[/google\.[a-z.]+\/maps|maps\.google|maps\.googleapis/i, 'Google Maps'], [/googletagmanager|google-analytics|analytics\.google/i, 'Google Analytics / Tag Manager'], [/fonts\.(googleapis|gstatic)/i, 'Google Fonts'], [/youtube|youtu\.be|ytimg/i, 'YouTube'], [/facebook|fbcdn|connect\.facebook/i, 'Facebook'], [/instagram/i, 'Instagram'], [/vimeo/i, 'Vimeo'], [/recaptcha|gstatic\.com\/recaptcha/i, 'reCAPTCHA'], [/cloudflare/i, 'Cloudflare'], [/jsdelivr|unpkg|cdnjs/i, 'CDN public de biblioteci'], [/tiktok/i, 'TikTok'], [/tripadvisor/i, 'TripAdvisor']];
const area = (f) => (f.width && f.height ? f.width * f.height : 0);

export function buildOutputs(out, state) {
  const hosts = new Set(state.hosts);
  const hostOf = (u) => { try { return new URL(u).host; } catch { return null; } };

  // ---------- media: rezolvarea sloturilor ----------
  const fileEntries = new Map(), failEntries = new Map(), slotsByPage = new Map();
  for (const { page, slot } of allSlots(out, state)) {
    const planned = plannedUrls(slot).map((c) => ({ ...c, res: resolveMedia(state, c.url) }));
    const okOnes = planned.filter((c) => c.res.result === 'ok');
    const best = okOnes.sort((a, b) => area(b.res.file) - area(a.res.file) || b.res.file.bytes - a.res.file.bytes)[0]?.res.sha256 ?? null;
    const ref = (c) => ({ page, source: slot.kind === 'wp-api' ? 'wp-api' : page ? 'pagină' : 'descoperire', viewport: slot.viewport ?? null, order: slot.order, kind: slot.kind, via: c.via, alt: slot.alt ?? null, caption: slot.caption ?? null, credit: slot.credit ?? null, selected: c.res.sha256 === best && c.res.result === 'ok' });
    for (const c of planned) {
      if (c.res.sha256) {
        const f = state.files[c.res.sha256];
        const e = fileEntries.get(f.sha256) ?? { id: f.sha256, sha256: f.sha256, path: f.path, type: f.type, mime: f.mime, width: f.width, height: f.height, bytes: f.bytes, result: c.res.result, reason: c.res.result === 'ok' ? null : c.res.reason, integrity: f.integrity ?? null, decode: f.decode, flags: [], sources: [], references: [] };
        if (!e.sources.some((s) => s.url === c.url)) { e.sources.push({ url: c.url, httpStatus: c.res.httpStatus ?? null, contentType: c.res.contentType ?? null, redirectChain: c.res.chain }); e.flags.push(...flagMediaUrl(c.url).filter((x) => !e.flags.some((y) => y.rule === x.rule))); }
        e.references.push(ref(c)); fileEntries.set(f.sha256, e);
      } else {
        const e = failEntries.get(c.url) ?? { id: null, sha256: null, path: null, type: null, result: c.res.result, reason: c.res.reason ?? null, speculative: !!c.res.speculative, sources: [{ url: c.url, httpStatus: c.res.httpStatus ?? null, contentType: c.res.contentType ?? null }], references: [] };
        e.references.push(ref(c)); failEntries.set(c.url, e);
      }
    }
    if (page) {
      if (!slotsByPage.has(page)) slotsByPage.set(page, []);
      slotsByPage.get(page).push({ order: slot.order, kind: slot.kind, viewport: slot.viewport ?? null, selector: slot.selector, region: slot.region, alt: slot.alt ?? null, title: slot.title ?? null, caption: slot.caption ?? null, credit: slot.credit ?? null, best,
        files: planned.map((c) => ({ url: c.url, via: c.via, result: c.res.result, sha256: c.res.sha256 ?? null, speculative: c.speculative || undefined })),
        skippedVariants: slot.candidates.filter((c) => !planned.some((p) => p.url === c.url)).map((c) => c.url) });
    }
  }
  const mediaItems = [...fileEntries.values(), ...failEntries.values()];
  const count = (arr, key) => arr.reduce((a, x) => { a[x[key]] = (a[x[key]] || 0) + 1; return a; }, {});
  writeJson(path.join(out, 'media.json'), { generatedAt: new Date().toISOString(), counts: { files: fileEntries.size, ...count(mediaItems.filter((m) => !m.speculative), 'result') }, items: mediaItems });

  // ---------- pagini ----------
  const pages = [];
  for (const [url, rec] of Object.entries(state.pages)) {
    const p = { url, status: rec.status, httpStatus: rec.httpStatus ?? null, finalUrl: rec.finalUrl ?? url, redirectChain: rec.chain ?? [], redirectedFrom: rec.redirectedFrom ?? [], discoveredFrom: rec.from ?? [], error: rec.error ?? null, note: rec.note ?? null };
    if (rec.status === 'ok') {
      const pj = readJson(path.join(out, 'pages', rec.slug, 'page.json'));
      const media = slotsByPage.get(url) ?? [];
      const blocks = pj.blocks.map((b) => {
        const nb = { ...b, flags: flagText(blockText(b)) };
        if (b.type === 'image') { nb.media = media.find((m) => m.order === b.mediaOrder)?.best ?? null; if (nb.media) nb.flags.push(...(fileEntries.get(nb.media)?.flags ?? [])); }
        return nb;
      });
      const flags = [];
      const check = (where, text) => flagText(text).forEach((f) => flags.push({ where, text: String(text).slice(0, 200), ...f }));
      check('titlu', pj.meta.title); check('meta description', pj.meta.description);
      pj.links.filter((l) => /^mailto:/i.test(l.rawHref || '')).forEach((l) => check('link e-mail', l.rawHref));
      pj.forms.forEach((f) => f.fields.forEach((x) => { check('câmp formular', x.placeholder); check('câmp formular', x.label); }));
      Object.assign(p, { slug: rec.slug, capturedAt: pj.capturedAt, files: pj.files, initialHtmlSha256: pj.initialHtmlSha256, viewports: pj.viewports, meta: pj.meta, flags, blocks, links: pj.links, buttons: pj.buttons, forms: pj.forms, embeds: pj.embeds, media });
    }
    pages.push(p);
  }
  writeJson(path.join(out, 'pages.json'), { generatedAt: new Date().toISOString(), tool: UA, starts: state.starts, hosts: state.hosts, platform: state.platform ?? null, robots: state.robots ?? {}, sitemaps: state.sitemaps ?? [], wpApi: state.wpApi ?? null, counts: count(pages, 'status'), pages });

  // ---------- redirects.csv ----------
  const rows = [['url_vechi', 'cale_veche', 'cale_noua_propusa', 'actiune_propusa', 'cod_http', 'stare_captura', 'url_final', 'lant_redirectionari']];
  for (const p of pages) {
    const pathOf = (u) => { const x = new URL(u); return x.pathname + x.search; };
    const proposed = p.status === 'redirect_external' ? '' : pathOf(p.finalUrl);
    const action = { ok: 'păstrează aceeași cale', asset: 'păstrează aceeași cale (fișier)', redirected: pathOf(p.url) === proposed ? 'păstrează aceeași cale (redirecționare de domeniu)' : 'redirecționare 301', redirect_external: 'de decis (redirecționare externă)' }[p.status] ?? 'de decis';
    rows.push([p.url, pathOf(p.url), proposed, action, p.redirectChain[0]?.status ?? p.httpStatus ?? '', p.status, p.finalUrl, p.redirectChain.map((c) => `${c.status} ${c.url}`).join(' → ')]);
  }
  writeAtomic(path.join(out, 'redirects.csv'), toCsv(rows));

  // ---------- missing.csv ----------
  const miss = [['tip', 'url', 'rezultat', 'cod_http', 'motiv', 'referit_din']];
  for (const p of pages) if (!['ok', 'redirected', 'asset'].includes(p.status)) miss.push(['pagină', p.url, p.status, p.httpStatus ?? '', p.error || p.note || '', p.discoveredFrom.join(' | ')]);
  for (const m of mediaItems) if (m.result !== 'ok' && !m.speculative) miss.push(['media', m.sources[0].url, m.result, m.sources[0].httpStatus ?? '', m.reason ?? '', [...new Set(m.references.map((r) => r.page ?? 'wp-api'))].join(' | ')]);
  writeAtomic(path.join(out, 'missing.csv'), toCsv(miss));

  // ---------- third-party.json ----------
  const third = new Map();
  const addThird = (url, kind, page) => {
    const host = hostOf(url); if (!host || hosts.has(host) || !/^https?:/.test(url)) return;
    const e = third.get(host) ?? { host, service: KNOWN_SERVICES.find(([re]) => re.test(url))?.[1] ?? null, kinds: [], urls: [], pages: [] };
    for (const [k, v] of [['kinds', kind], ['urls', url], ['pages', page]]) if (!e[k].includes(v)) e[k].push(v);
    third.set(host, e);
  };
  for (const p of pages) { (p.embeds ?? []).forEach((e) => e.url && addThird(e.url, e.kind, p.url)); (p.media ?? []).forEach((m) => m.files.forEach((f) => addThird(f.url, 'media-' + m.kind, p.url))); }
  writeJson(path.join(out, 'third-party.json'), { generatedAt: new Date().toISOString(), note: 'Resurse de la terți: inventariate, nu descărcate.', hosts: [...third.values()].sort((a, b) => a.host.localeCompare(b.host)) });

  writeAtomic(path.join(out, 'report.html'), renderReport(state, pages, fileEntries, mediaItems, [...third.values()]));
  return { pages: count(pages, 'status'), media: count(mediaItems.filter((m) => !m.speculative), 'result'), files: fileEntries.size, thirdParty: third.size };
}

function renderReport(state, pages, fileEntries, mediaItems, third) {
  const flagCell = (flags) => (flags?.length ? `<span class="flag">${esc(REVIEW_LABEL)}</span><br><small>${esc(flags.map((f) => f.reason).join('; '))}</small>` : '');
  const mapCols = `<td class="map"></td><td class="state">${UNMAPPED}</td>`;
  const okPages = pages.filter((p) => p.status === 'ok');
  const other = pages.filter((p) => p.status !== 'ok');
  const section = (p, i) => {
    const textRows = p.blocks.filter((b) => b.type !== 'image').map((b) => `<tr class="${b.flags.length ? 'flagged' : ''}"><td>${b.order}</td><td>${esc(b.type)}${b.level ? ' h' + b.level : ''}${b.viewport === 'mobile' ? ' (doar mobil)' : ''}${b.visible === false ? ' (ascuns)' : ''}</td><td>${esc(b.region)}</td><td>${b.type === 'list' ? '<ul>' + b.items.map((x) => `<li>${esc(x)}</li>`).join('') + '</ul>' : esc(b.text)}</td><td>${flagCell(b.flags)}</td>${mapCols}</tr>`).join('\n');
    const photoRows = p.media.map((m) => {
      const f = m.best && fileEntries.get(m.best);
      const failed = m.files.filter((x) => x.result !== 'ok' && !x.speculative);
      const thumb = f && f.mime.startsWith('image/') ? `<a href="${esc(f.path)}"><img loading="lazy" src="${esc(f.path)}" alt=""></a>` : f ? `<a href="${esc(f.path)}">${esc(f.type)}</a>` : '—';
      return `<tr class="${f?.flags.length || !f ? 'flagged' : ''}"><td>${m.order}</td><td>${thumb}</td><td>${esc(m.kind)}${m.viewport === 'mobile' ? ' (doar mobil)' : ''}<br><small>${esc(m.selector ?? '')}</small></td><td>${f ? `${f.width ?? '?'}×${f.height ?? '?'}, ${f.bytes} octeți<br><small>${esc(f.sha256.slice(0, 16))}…</small>` : '<b>fără fișier valid</b>'}${failed.map((x) => `<br><small class="bad">${esc(x.result)}: ${esc(x.url)}</small>`).join('')}</td><td>${esc(m.alt ?? '')}</td><td>${esc(m.caption ?? '')}${m.credit ? `<br><small>credit: ${esc(m.credit)}</small>` : ''}</td><td>${flagCell(f?.flags)}</td>${mapCols}</tr>`;
    }).join('\n');
    const shots = ['mobile', 'desktop'].map((v) => (p.files.screenshots[v] ? `<figure><a href="${esc(p.files.screenshots[v])}"><img loading="lazy" src="${esc(p.files.screenshots[v])}" alt="captură ${v}"></a><figcaption>${v === 'mobile' ? 'mobil 390×844' : 'desktop 1440×900'}</figcaption></figure>` : '')).join('');
    return `<section id="p${i}"><h2>${esc(p.meta.title || p.url)}</h2>
<p><a href="${esc(p.url)}">${esc(p.url)}</a> — HTTP ${p.httpStatus}${p.redirectedFrom.length ? ` — redirecționat de la: ${p.redirectedFrom.map(esc).join(', ')}` : ''}</p>
<table class="meta"><tr><th>meta description</th><td>${esc(p.meta.description ?? '—')}</td></tr><tr><th>canonical</th><td>${esc(p.meta.canonical ?? '—')}</td></tr><tr><th>Open Graph</th><td>${esc(Object.entries(p.meta.openGraph).map(([k, v]) => `${k}=${v}`).join(' · ') || '—')}</td></tr><tr><th>JSON-LD</th><td>${p.meta.jsonLd.length} bloc(uri)</td></tr><tr><th>formulare</th><td>${p.forms.map((f) => esc(`${f.method.toUpperCase()} ${f.action} [${f.fields.map((x) => x.name || x.type || x.tag).join(', ')}]`)).join('<br>') || '—'}</td></tr></table>
${p.flags.length ? `<p class="flagbox"><span class="flag">${esc(REVIEW_LABEL)}</span> ${p.flags.map((f) => `${esc(f.where)}: „${esc(f.text)}" (${esc(f.reason)})`).join('; ')}</p>` : ''}
<div class="shots">${shots}</div>
<h3>Texte (${p.blocks.filter((b) => b.type !== 'image').length})</h3>
<table><tr><th>#</th><th>tip</th><th>zonă</th><th>text vechi</th><th>semnalări</th><th>destinație nouă</th><th>stare</th></tr>${textRows}</table>
<h3>Fotografii și fișiere (${p.media.length})</h3>
<table><tr><th>#</th><th>previzualizare</th><th>sursă</th><th>fișier</th><th>alt</th><th>legendă / credit</th><th>semnalări</th><th>destinație nouă</th><th>stare</th></tr>${photoRows}</table></section>`;
  };
  const orphan = mediaItems.filter((m) => m.sha256 && m.references.every((r) => !r.page));
  return `<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>Raport arhivare — ${esc(state.starts[0])}</title>
<style>body{font:14px/1.45 system-ui,sans-serif;margin:24px;color:#222}table{border-collapse:collapse;width:100%;margin:8px 0 24px}th,td{border:1px solid #ccc;padding:4px 8px;vertical-align:top;text-align:left}th{background:#f3f3f3}td img{max-width:160px;max-height:120px}.shots{display:flex;gap:16px;align-items:flex-start}.shots img{max-height:420px;border:1px solid #999}.flag{background:#c62828;color:#fff;padding:1px 6px;border-radius:3px;white-space:nowrap}.flagged{background:#fff3f3}.flagbox{background:#fff3f3;padding:8px}.state{color:#b26a00;font-weight:600}.map{min-width:140px}.bad{color:#c62828}section{border-top:3px solid #222;margin-top:32px}table.meta{width:auto}small{color:#555}</style></head><body>
<h1>Raport comparativ de arhivare</h1>
<p>Generat: ${new Date().toISOString()} · Start: ${state.starts.map(esc).join(', ')} · Platformă detectată: <b>${esc(state.platform?.name ?? 'necunoscută')}</b> ${esc((state.platform?.signals ?? []).join(', '))} ${esc((state.platform?.generator ?? []).join(', '))}</p>
<p>Coloanele <b>„destinație nouă"</b> și <b>„stare"</b> se completează la migrare; inițial totul este „${UNMAPPED}". Elementele marcate <span class="flag">${esc(REVIEW_LABEL)}</span> sunt excluse din pachetul de conținut.</p>
<h2>Pagini capturate (${okPages.length})</h2><ol>${okPages.map((p, i) => `<li><a href="#p${i}">${esc(p.url)}</a> — ${esc(p.meta.title ?? '')}</li>`).join('')}</ol>
<h2>Alte URL-uri (${other.length})</h2><table><tr><th>URL</th><th>stare</th><th>HTTP</th><th>URL final</th><th>destinație nouă</th><th>stare mapare</th></tr>${other.map((p) => `<tr><td>${esc(p.url)}</td><td>${esc(p.status)}</td><td>${p.httpStatus ?? ''}</td><td>${esc(p.finalUrl)}</td>${mapCols}</tr>`).join('')}</table>
<h2>Terți (${third.length})</h2><table><tr><th>gazdă</th><th>serviciu</th><th>tip</th><th>pagini</th></tr>${third.map((t) => `<tr><td>${esc(t.host)}</td><td>${esc(t.service ?? '')}</td><td>${esc(t.kinds.join(', '))}</td><td>${t.pages.length}</td></tr>`).join('')}</table>
${okPages.map(section).join('\n')}
<section><h2>Media doar din biblioteca WordPress (nefolosite pe pagini): ${orphan.length}</h2><table><tr><th>previzualizare</th><th>sursă</th><th>fișier</th><th>destinație nouă</th><th>stare</th></tr>${orphan.map((f) => `<tr><td>${f.mime.startsWith('image/') ? `<img loading="lazy" src="${esc(f.path)}" alt="">` : esc(f.type)}</td><td>${esc(f.sources[0].url)}</td><td>${f.width ?? '?'}×${f.height ?? '?'}</td>${mapCols}</tr>`).join('')}</table></section>
</body></html>\n`;
}
