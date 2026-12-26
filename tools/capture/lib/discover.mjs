// Descoperire: sitemap-uri (inclusiv index și wp-sitemap.xml), detecția platformei, API-ul REST public WordPress.
import zlib from 'node:zlib';
import path from 'node:path';
import { normalizeUrl, writeAtomic } from './util.mjs';
import { looksLikeChallenge } from './net.mjs';

const SITEMAP_PATHS = ['/sitemap.xml', '/sitemap_index.xml', '/wp-sitemap.xml'];
const xmlDecode = (s) => s.replace(/<!\[CDATA\[(.*?)\]\]>/gs, '$1').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;|&apos;/g, "'").trim();

/** Parcurge sitemap-urile; întoarce { urls: [...], sitemaps: [{url,status,kind,count}] }. */
export async function discoverSitemaps(net, origins, robotsSitemaps, inScope, log) {
  const queue = [...new Set([...robotsSitemaps, ...origins.flatMap((o) => SITEMAP_PATHS.map((p) => o + p))].map((u) => normalizeUrl(u)).filter(Boolean))];
  const seen = new Set(), urls = new Set(), sitemaps = [];
  while (queue.length && seen.size < 200) {
    const sm = queue.shift();
    if (seen.has(sm) || !inScope(sm)) continue;
    seen.add(sm);
    if (!(await net.allowed(sm))) { sitemaps.push({ url: sm, status: null, kind: 'robots_disallowed', count: 0 }); continue; }
    const r = await net.fetchChain(sm, { allow: inScope });
    let body = r.body;
    if (body.length > 2 && body[0] === 0x1f && body[1] === 0x8b) { try { body = zlib.gunzipSync(body); } catch { /* lăsăm brut */ } }
    const xml = body.toString('utf8');
    const entry = { url: sm, status: r.status, kind: 'invalid', count: 0 };
    if (r.status === 200 && looksLikeChallenge(body)) entry.kind = 'blocked_challenge';
    else if (r.status === 200 && /<(sitemapindex|urlset)\b/i.test(xml)) {
      const locs = [...xml.matchAll(/<loc>\s*([\s\S]*?)\s*<\/loc>/gi)].map((m) => normalizeUrl(xmlDecode(m[1]))).filter(Boolean);
      entry.count = locs.length;
      if (/<sitemapindex\b/i.test(xml)) { entry.kind = 'index'; queue.push(...locs); }
      else { entry.kind = 'urlset'; locs.filter(inScope).forEach((u) => urls.add(u)); }
    } else if (r.status !== 200) entry.kind = 'absent';
    sitemaps.push(entry);
    log('info', 'sitemap', entry);
  }
  return { urls: [...urls], sitemaps };
}

/** Indicii de platformă din HTML-ul inițial + sondarea /wp-json/. */
export async function detectPlatform(net, origin, html, inScope) {
  const signals = [];
  if (/\/wp-content\//.test(html)) signals.push('căi /wp-content/');
  if (/\/wp-includes\//.test(html)) signals.push('căi /wp-includes/');
  if (/rel=["']https:\/\/api\.w\.org\/["']/.test(html)) signals.push('link api.w.org');
  const others = [['Wix', /static\.wixstatic\.com|wix-code/i], ['Squarespace', /squarespace\.com|static1\.squarespace/i], ['Shopify', /cdn\.shopify\.com/i], ['Joomla', /\/media\/jui\/|com_content/i], ['Drupal', /\/sites\/default\/files\//i], ['Webflow', /assets\.website-files\.com|webflow/i]]
    .filter(([, re]) => re.test(html)).map(([n]) => n);
  let wpApi = null;
  const url = origin + '/wp-json/';
  if (await net.allowed(url)) {
    const r = await net.fetchChain(url, { allow: inScope });
    if (r.status === 200 && !looksLikeChallenge(r.body)) {
      try { const j = JSON.parse(r.body.toString('utf8')); if (Array.isArray(j.namespaces)) { wpApi = { root: r.finalUrl, name: j.name ?? null, namespaces: j.namespaces }; signals.push('/wp-json/ răspunde'); } } catch { /* nu e JSON */ }
    }
  }
  const name = signals.length ? 'WordPress' : (others[0] ?? 'necunoscută');
  return { name, signals, otherHints: others, wpApi, generator: [] };
}

/** Paginează API-ul REST public și salvează JSON-ul brut. Întoarce { summary, links, media }. */
export async function fetchWpApi(net, apiRoot, outDir, inScope, log) {
  const types = ['pages', 'posts', 'categories', 'tags', 'types', 'media'];
  const summary = {}, links = [], media = [];
  const host = new URL(apiRoot).host.replace(/[^a-z0-9.-]/gi, '_');
  for (const type of types) {
    const info = summary[type] = { pagesFetched: 0, items: 0, totalPages: null, status: null, files: [] };
    for (let page = 1; page <= 500; page++) {
      const url = `${apiRoot.replace(/\/$/, '')}/wp/v2/${type}?per_page=100&page=${page}`;
      if (!(await net.allowed(url))) { info.status = 'robots_disallowed'; break; }
      const r = await net.fetchChain(url, { allow: inScope });
      info.status = r.status;
      if (r.status !== 200 || looksLikeChallenge(r.body)) { if (looksLikeChallenge(r.body)) info.status = 'blocked_challenge'; break; }
      let json; try { json = JSON.parse(r.body.toString('utf8')); } catch { info.status = 'json_invalid'; break; }
      const file = path.join('wp-api', host, `${type}-page-${page}.json`);
      writeAtomic(path.join(outDir, file), r.body); // JSON brut, exact cum a fost primit
      info.files.push(file); info.pagesFetched++;
      const items = Array.isArray(json) ? json : [];
      info.items += Array.isArray(json) ? items.length : Object.keys(json).length;
      for (const it of items) {
        if (it.link && (type === 'pages' || type === 'posts' || type === 'categories' || type === 'tags')) links.push(it.link);
        if (type === 'media' && it.source_url) media.push({ url: it.source_url, alt: it.alt_text || null, caption: stripTags(it.caption?.rendered), title: stripTags(it.title?.rendered), wpId: it.id ?? null, postId: it.post ?? null });
      }
      info.totalPages = Number(r.headers['x-wp-totalpages']) || null;
      if (!Array.isArray(json) || !items.length || !info.totalPages || page >= info.totalPages) break;
    }
    log('info', 'wp_api', { type, ...info });
  }
  return { summary, links, media };
}

const stripTags = (s) => (s ? String(s).replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim() || null : null);
