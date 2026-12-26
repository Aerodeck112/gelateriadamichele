// Server HTTP minimal pentru site-ul de test. Moduri: 'normal' și 'challenge' (orice URL → pagina de verificare anti-bot).
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const SITE = path.join(path.dirname(fileURLToPath(import.meta.url)), 'site');
const PAGES = { '/': 'index.html', '/locatii/': 'locatii.html', '/galerie/': 'galerie.html', '/contact/': 'contact.html', '/ascuns/': 'ascuns.html', '/despre/': 'despre.html', '/privat/': 'privat.html' };
const CHALLENGE = fs.readFileSync(path.join(SITE, 'challenge.html'));
const UP = '/wp-content/uploads';

export async function startFixture({ assets, mode = 'normal', port = 0 } = {}) {
  const stats = { hits: {}, nonGet: 0, requests: [] };
  const flakySeen = new Set();
  let base = '';
  const wp = () => ({
    pages: Object.keys(PAGES).filter((p) => p !== '/privat/' && p !== '/ascuns/').map((p, i) => ({ id: 10 + i, link: base + p, slug: p.replace(/\//g, '') || 'acasa', title: { rendered: PAGES[p] }, content: { rendered: `<p>Conținut ${p}</p>` } })),
    posts: [],
    categories: [{ id: 1, name: 'Necategorisit', slug: 'necategorisit', count: 0 }],
    tags: [],
    media: [
      { id: 101, source_url: base + `${UP}/2024/05/gelato.jpg`, alt_text: 'Vitrina cu gelato', caption: { rendered: '<p>Vitrina noastră</p>' }, title: { rendered: 'gelato' }, post: 10 },
      { id: 102, source_url: base + `${UP}/doar-api.png`, alt_text: 'Doar în bibliotecă', caption: { rendered: '' }, title: { rendered: 'doar-api' }, post: null },
      { id: 103, source_url: base + `${UP}/2024/05/vitrina.jpg`, alt_text: 'Vitrina', caption: { rendered: '' }, title: { rendered: 'vitrina' }, post: 12 },
    ],
  });
  const server = http.createServer((req, res) => {
    const host = req.headers.host ?? '';
    const u = new URL(req.url, 'http://' + host), p = u.pathname;
    stats.hits[p] = (stats.hits[p] || 0) + 1;
    stats.requests.push({ method: req.method, host, path: p, ua: req.headers['user-agent'] });
    const send = (status, type, body, headers = {}) => { res.writeHead(status, { 'content-type': type, ...headers }); res.end(req.method === 'HEAD' ? undefined : body); };
    const json = (status, obj, headers) => send(status, 'application/json; charset=utf-8', JSON.stringify(obj), headers);
    if (req.method !== 'GET' && req.method !== 'HEAD') { stats.nonGet++; return send(405, 'text/plain', 'nu'); }
    if (fixture.mode === 'challenge') return send(200, 'text/html; charset=utf-8', CHALLENGE, { 'cache-control': 'no-store' });
    if (host.startsWith('localhost')) return send(301, 'text/plain', '', { location: base + req.url }); // „www" → domeniul canonic
    if (PAGES[p]) return send(200, 'text/html; charset=utf-8', fs.readFileSync(path.join(SITE, PAGES[p]), 'utf8').replaceAll('{{BASE}}', base));
    if (p === '/vechi/') return send(301, 'text/plain', '', { location: '/locatii/' });
    if (p === '/robots.txt') return send(200, 'text/plain', `User-agent: *\nDisallow: /privat/\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nUser-agent: RăuBot\nDisallow: /\n\nSitemap: ${base}/sitemap.xml\n`);
    if (p === '/sitemap.xml') return send(200, 'application/xml', `<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>${base}/sitemap-pagini.xml</loc></sitemap></sitemapindex>`);
    if (p === '/sitemap-pagini.xml') return send(200, 'application/xml', `<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${['/', '/locatii/', '/ascuns/', '/privat/'].map((x) => `<url><loc>${base}${x}</loc></url>`).join('')}</urlset>`);
    if (p === '/wp-json/' || p === '/wp-json') return json(200, { name: 'Gelateria (fixture)', namespaces: ['wp/v2'] });
    const m = p.match(/^\/wp-json\/wp\/v2\/(\w+)$/);
    if (m) {
      if (m[1] === 'types') return json(200, { post: { slug: 'post', rest_base: 'posts' }, page: { slug: 'page', rest_base: 'pages' } });
      const all = wp()[m[1]];
      if (!all) return json(404, { code: 'rest_no_route' });
      const per = Math.min(Number(u.searchParams.get('per_page')) || 10, 2); // limită mică, ca să forțăm paginarea
      const page = Number(u.searchParams.get('page')) || 1, total = Math.ceil(all.length / per);
      if (page > Math.max(total, 1)) return json(400, { code: 'rest_post_invalid_page_number' });
      return json(200, all.slice((page - 1) * per, page * per), { 'x-wp-total': String(all.length), 'x-wp-totalpages': String(total) });
    }
    const a = assets.get(p);
    if (a) {
      if (p === `${UP}/flaky.png` && req.headers.accept === '*/*' && !flakySeen.has(p)) { flakySeen.add(p); return send(503, 'text/plain', 'temporar indisponibil'); }
      return send(200, a.type, a.body);
    }
    return send(404, 'text/html; charset=utf-8', '<!doctype html><title>404</title><h1>Pagina nu a fost găsită</h1>');
  });
  await new Promise((r) => server.listen(port, r));
  const actual = server.address().port;
  base = `http://127.0.0.1:${actual}`;
  const fixture = { mode, port: actual, base, alt: `http://localhost:${actual}`, stats, close: () => new Promise((r) => { server.closeAllConnections(); server.close(r); }) };
  return fixture;
}

// Rulare manuală: node test/fixture/server.mjs [port] [challenge]
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const { loadChromium } = await import('../../lib/util.mjs');
  const { buildAssets } = await import('./assets.mjs');
  const browser = await (await loadChromium()).launch();
  const assets = await buildAssets(browser); await browser.close();
  const f = await startFixture({ assets, port: Number(process.argv[2]) || 8099, mode: process.argv[3] === 'challenge' ? 'challenge' : 'normal' });
  console.log(`Site de test: ${f.base}/ (și ${f.alt}/ → 301), mod: ${f.mode}`);
}
