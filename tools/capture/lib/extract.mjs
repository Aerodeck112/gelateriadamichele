// Funcții executate ÎN pagină (page.evaluate) – trebuie să fie autonome, fără referințe externe.

/** Extrage metadate, blocuri de text în ordinea secțiunilor, linkuri, butoane, formulare (doar câmpuri), embed-uri și sloturi media. */
export function extractInPage() {
  const abs = (u) => { if (u == null || u === '') return null; try { return new URL(u, document.baseURI).href; } catch { return null; } };
  const clean = (s) => (s || '').replace(/\s+/g, ' ').trim();
  const visible = (el) => !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
  const textOf = (el) => clean(visible(el) ? el.innerText : el.textContent);
  const describe = (el) => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/).slice(0, 3).join('.') : '');
  const regionOf = (el) => { const r = el.closest('header,nav,main,footer,aside'); return r ? r.tagName.toLowerCase() : 'body'; };
  const sectionOf = (el) => { const s = el.closest('section,article,[role="tabpanel"]'); return s ? describe(s) : null; };
  const isImgUrl = (v) => /\.(jpe?g|png|gif|webp|avif|svg|bmp|ico)([?#]|$)/i.test(v || '');
  const isButtonLike = (el) => el.tagName === 'BUTTON' || el.getAttribute('role') === 'button'
    || (el.tagName === 'A' && /(^|[\s_-])(btn|button|cta)([\s_-]|$)/i.test(typeof el.className === 'string' ? el.className : ''));
  const parseSrcset = (s) => [...(s || '').matchAll(/(\S+)(?:\s+(\d+(?:\.\d+)?)([wx]))?\s*,?\s*/g)]
    .map((m) => ({ url: m[1].replace(/,+$/, ''), w: m[3] === 'w' ? parseInt(m[2], 10) : null })).filter((c) => c.url);

  // ---------- metadate ----------
  const metaContent = (sel) => document.querySelector(sel)?.getAttribute('content') ?? null;
  const openGraph = {};
  document.querySelectorAll('meta[property^="og:"], meta[name^="twitter:"]').forEach((m) => { openGraph[m.getAttribute('property') || m.getAttribute('name')] = m.getAttribute('content'); });
  const meta = {
    title: document.title || null,
    description: metaContent('meta[name="description" i]'),
    canonical: abs(document.querySelector('link[rel~="canonical" i]')?.getAttribute('href')) ,
    lang: document.documentElement.getAttribute('lang'),
    generator: [...document.querySelectorAll('meta[name="generator" i]')].map((m) => m.getAttribute('content')),
    robots: metaContent('meta[name="robots" i]'),
    openGraph,
    jsonLd: [...document.querySelectorAll('script[type="application/ld+json"]')].map((s) => { try { return JSON.parse(s.textContent); } catch { return { _raw: s.textContent }; } }),
  };

  // ---------- media (sloturi în ordinea din document) ----------
  const slots = []; const slotOfImg = new Map();
  const captionOf = (el) => {
    const fig = el.closest('figure, .wp-caption, .gallery-item');
    const caption = clean(fig?.querySelector('figcaption, .wp-caption-text, .gallery-caption')?.textContent) || null;
    let credit = clean(fig?.querySelector('[class*="credit" i]')?.textContent) || el.getAttribute('data-credit') || null;
    if (!credit && caption) { const m = caption.match(/(?:foto|photo|credit|©)\s*:?\s*(.+)$/i); if (m) credit = m[1]; }
    return { caption, credit };
  };
  const addSlot = (el, kind, cands, extra = {}) => {
    const seen = new Map();
    for (const c of cands) {
      if (!c.url || c.url.startsWith('data:') || c.url.startsWith('blob:')) continue;
      const url = abs(c.url)?.split('#')[0];
      if (!url || !/^https?:/.test(url)) continue;
      const prev = seen.get(url);
      if (!prev) seen.set(url, { url, via: c.via, w: c.w ?? null });
      else { if (!prev.via.split('+').includes(c.via)) prev.via += '+' + c.via; prev.w ??= c.w ?? null; }
    }
    const candidates = [...seen.values()];
    if (!candidates.length && !extra.inlineSvg) return null;
    const slot = { order: slots.length, kind, selector: describe(el), region: regionOf(el), alt: null, caption: null, credit: null, ...extra, candidates };
    slots.push(slot); return slot;
  };
  const bgUrls = (el, pseudo) => {
    const v = getComputedStyle(el, pseudo).backgroundImage;
    return v && v !== 'none' ? [...v.matchAll(/url\((["']?)(.*?)\1\)/g)].map((m) => ({ url: m[2], via: 'background-image' + (pseudo || '') })) : [];
  };
  for (const el of document.querySelectorAll('*')) {
    const tag = el.tagName.toUpperCase();
    if (tag === 'IMG') {
      const c = [{ url: el.getAttribute('src'), via: 'src' }];
      parseSrcset(el.getAttribute('srcset')).forEach((s) => c.push({ ...s, via: 'srcset' }));
      for (const at of el.attributes) {
        if (!at.name.startsWith('data-')) continue;
        if (at.name.includes('srcset')) parseSrcset(at.value).forEach((s) => c.push({ ...s, via: at.name }));
        else if (isImgUrl(at.value) && !/\s/.test(at.value.trim())) c.push({ url: at.value.trim(), via: at.name });
      }
      el.closest('picture')?.querySelectorAll('source').forEach((s) => parseSrcset(s.getAttribute('srcset') || s.getAttribute('data-srcset')).forEach((x) => c.push({ ...x, via: 'picture-source' })));
      const link = el.closest('a[href]');
      if (link && isImgUrl(link.getAttribute('href'))) c.push({ url: link.getAttribute('href'), via: 'link-full' });
      c.push({ url: el.currentSrc, via: 'currentSrc' });
      const slot = addSlot(el, 'img', c, { alt: el.getAttribute('alt'), title: el.getAttribute('title'), ...captionOf(el), rendered: { w: el.naturalWidth, h: el.naturalHeight } });
      if (slot) slotOfImg.set(el, slot.order);
    } else if (tag === 'VIDEO' || tag === 'AUDIO') {
      const c = [{ url: el.getAttribute('src'), via: 'src' }];
      el.querySelectorAll('source').forEach((s) => c.push({ url: s.getAttribute('src') || s.getAttribute('data-src'), via: 'source' }));
      addSlot(el, tag.toLowerCase(), c, captionOf(el));
      if (el.getAttribute('poster')) addSlot(el, 'video-poster', [{ url: el.getAttribute('poster'), via: 'poster' }]);
    } else if (tag === 'SVG' && !el.parentElement?.closest('svg') && slots.filter((s) => s.kind === 'inline-svg').length < 200) {
      const xml = new XMLSerializer().serializeToString(el);
      if (xml.length < 500_000 && !(el.children.length === 1 && el.firstElementChild.tagName.toLowerCase() === 'use')) addSlot(el, 'inline-svg', [], { inlineSvg: xml, alt: el.getAttribute('aria-label') || clean(el.querySelector('title')?.textContent) || null });
    } else if (tag === 'A' && el.hasAttribute('href')) {
      const href = el.getAttribute('href');
      if (/\.pdf([?#]|$)/i.test(href)) addSlot(el, 'pdf-link', [{ url: href, via: 'href' }], { alt: clean(el.textContent) });
      else if (isImgUrl(href) && !el.querySelector('img')) addSlot(el, 'image-link', [{ url: href, via: 'href' }], { alt: clean(el.textContent) });
    } else if (tag === 'LINK' && /(^|\s)(icon|apple-touch-icon|mask-icon)(\s|$)/i.test(el.getAttribute('rel') || '')) {
      addSlot(el, 'icon', [{ url: el.getAttribute('href'), via: 'link-' + el.getAttribute('rel') }]);
    } else if (tag === 'META' && /^(og:image(:secure_url)?|twitter:image)$/i.test(el.getAttribute('property') || el.getAttribute('name') || '')) {
      addSlot(el, 'meta-image', [{ url: el.getAttribute('content'), via: el.getAttribute('property') || el.getAttribute('name') }]);
    } else if (tag === 'OBJECT' || tag === 'EMBED') {
      const u = el.getAttribute('data') || el.getAttribute('src');
      if (isImgUrl(u) || /\.pdf([?#]|$)/i.test(u || '')) addSlot(el, 'object', [{ url: u, via: 'data' }]);
    }
    if (el.closest('head') || tag === 'SCRIPT' || tag === 'STYLE') continue;
    const bg = [...bgUrls(el), ...bgUrls(el, '::before'), ...bgUrls(el, '::after')];
    if (bg.length) addSlot(el, 'css-background', bg, { alt: el.getAttribute('aria-label') });
  }

  // ---------- text în ordinea secțiunilor ----------
  const blocks = [];
  const SKIP = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'SVG', 'IFRAME', 'SELECT', 'TEXTAREA', 'INPUT', 'OPTION', 'CANVAS', 'VIDEO', 'AUDIO', 'OBJECT', 'EMBED', 'MAP']);
  const TEXT = new Set(['P', 'BLOCKQUOTE', 'FIGCAPTION', 'ADDRESS', 'DT', 'DD', 'PRE', 'CAPTION', 'TD', 'TH', 'SUMMARY', 'LABEL', 'LEGEND']);
  const INLINE = new Set(['A', 'SPAN', 'STRONG', 'EM', 'B', 'I', 'U', 'SMALL', 'BR', 'MARK', 'SUB', 'SUP', 'ABBR', 'CITE', 'CODE', 'TIME', 'Q', 'S', 'FONT', 'WBR', 'BDI', 'DEL', 'INS']);
  const BLOCKY = 'p,div,ul,ol,h1,h2,h3,h4,h5,h6,table,img,figure,section,article,button,form,picture';
  const push = (el, b) => blocks.push({ order: blocks.length, region: regionOf(el), section: sectionOf(el), visible: visible(el), ...b });
  const walk = (el) => {
    const tag = el.tagName.toUpperCase();
    if (SKIP.has(tag)) return;
    if (/^H[1-6]$/.test(tag)) { const t = textOf(el); if (t) push(el, { type: 'heading', level: Number(tag[1]), text: t }); return; }
    if (tag === 'IMG') { if (slotOfImg.has(el)) push(el, { type: 'image', mediaOrder: slotOfImg.get(el), alt: el.getAttribute('alt') }); return; }
    if (isButtonLike(el)) { const t = textOf(el) || el.getAttribute('aria-label'); if (t) push(el, { type: 'button', text: clean(t), href: tag === 'A' ? abs(el.getAttribute('href')) : null }); return; }
    if ((tag === 'UL' || tag === 'OL') && !el.querySelector('p,div,h1,h2,h3,h4,h5,h6,img,figure,table')) {
      const items = [...el.children].filter((c) => c.tagName === 'LI').map(textOf).filter(Boolean);
      if (items.length) push(el, { type: 'list', ordered: tag === 'OL', items });
      return;
    }
    if (TEXT.has(tag) && !el.querySelector(BLOCKY)) { const t = textOf(el); if (t) push(el, { type: 'paragraph', tag: tag.toLowerCase(), text: t }); return; }
    let buf = '';
    const flush = () => { const t = clean(buf); buf = ''; if (t) push(el, { type: 'text', tag: tag.toLowerCase(), text: t }); };
    for (const n of el.childNodes) {
      if (n.nodeType === 3) buf += n.nodeValue;
      else if (n.nodeType === 1) {
        if (INLINE.has(n.tagName) && !isButtonLike(n) && !n.querySelector(BLOCKY)) buf += (n.previousSibling?.nodeType === 1 ? ' ' : '') + (n.tagName === 'BR' ? ' ' : (visible(n) ? n.innerText : n.textContent));
        else { flush(); walk(n); }
      }
    }
    flush();
  };
  if (document.body) walk(document.body);

  // ---------- linkuri, butoane, formulare ----------
  const links = [...document.querySelectorAll('a[href]')].map((a) => ({
    href: abs(a.getAttribute('href')), rawHref: a.getAttribute('href'),
    text: textOf(a) || a.getAttribute('aria-label') || a.querySelector('img')?.getAttribute('alt') || '',
    rel: a.getAttribute('rel'), target: a.getAttribute('target'), region: regionOf(a),
  }));
  const buttons = [...document.querySelectorAll('button, [role="button"], input[type="button"], input[type="submit"], input[type="reset"], a[class*="btn" i], a[class*="button" i]')].map((b) => ({
    tag: b.tagName.toLowerCase(), type: b.getAttribute('type'), text: textOf(b) || b.getAttribute('value') || b.getAttribute('aria-label') || '',
    href: b.tagName === 'A' ? abs(b.getAttribute('href')) : null, inForm: !!b.closest('form'), region: regionOf(b),
  }));
  const labelFor = (f) => clean((f.id && document.querySelector(`label[for="${CSS.escape(f.id)}"]`)?.textContent) || f.closest('label')?.textContent || f.getAttribute('aria-label') || '');
  const forms = [...document.querySelectorAll('form')].map((f) => ({
    id: f.id || null, name: f.getAttribute('name'), action: abs(f.getAttribute('action') || ''), method: (f.getAttribute('method') || 'get').toLowerCase(), region: regionOf(f),
    fields: [...f.querySelectorAll('input, select, textarea, button')].map((x) => ({
      tag: x.tagName.toLowerCase(), type: x.getAttribute('type'), name: x.getAttribute('name'), id: x.id || null, label: labelFor(x) || (x.tagName === 'BUTTON' ? clean(x.textContent) : ''),
      placeholder: x.getAttribute('placeholder'), required: x.hasAttribute('required'),
      options: x.tagName === 'SELECT' ? [...x.options].map((o) => clean(o.textContent)) : undefined,
    })), // fără valori: nu salvăm tokenuri / nonce din câmpurile ascunse
  }));

  // ---------- embed-uri și resurse externe ----------
  const embeds = [];
  document.querySelectorAll('iframe').forEach((f) => embeds.push({ kind: 'iframe', url: abs(f.getAttribute('src') || f.getAttribute('data-src') || ''), title: f.getAttribute('title'), width: f.getAttribute('width'), height: f.getAttribute('height') }));
  document.querySelectorAll('script[src]').forEach((s) => embeds.push({ kind: 'script', url: abs(s.getAttribute('src')) }));
  document.querySelectorAll('link[rel~="stylesheet" i][href], link[rel~="preconnect" i][href], link[rel~="dns-prefetch" i][href]').forEach((l) => embeds.push({ kind: 'link-' + l.getAttribute('rel').toLowerCase(), url: abs(l.getAttribute('href')) }));
  document.querySelectorAll('object[data], embed[src]').forEach((o) => embeds.push({ kind: o.tagName.toLowerCase(), url: abs(o.getAttribute('data') || o.getAttribute('src')) }));

  return { url: location.href, meta, blocks, links, buttons, forms, embeds, slots, scrollHeight: document.documentElement.scrollHeight };
}

/** URL-urile imaginilor prezente acum în DOM (folosit după clicuri pe slidere / lightbox). */
export function harvestImagesInPage() {
  const out = new Set();
  const add = (u) => { try { const a = new URL(u, document.baseURI); if (/^https?:$/.test(a.protocol)) { a.hash = ''; out.add(a.href); } } catch { /* ignorat */ } };
  document.querySelectorAll('img').forEach((i) => { if (i.currentSrc) add(i.currentSrc); if (i.getAttribute('src')) add(i.getAttribute('src')); });
  document.querySelectorAll('[style*="background"]').forEach((el) => { for (const m of el.style.backgroundImage.matchAll(/url\((["']?)(.*?)\1\)/g)) if (!m[2].startsWith('data:')) add(m[2]); });
  return [...out];
}

/** Derulează până jos pentru a declanșa lazy-loading, apoi revine sus. */
export async function scrollInPage() {
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  const step = Math.max(200, Math.floor(innerHeight * 0.8));
  for (let y = 0, guard = 0; y < document.documentElement.scrollHeight && guard < 300; y += step, guard++) { scrollTo(0, y); await wait(100); }
  scrollTo(0, document.documentElement.scrollHeight); await wait(250);
  await Promise.race([wait(5000), Promise.all([...document.images].filter((i) => !i.complete).map((i) => new Promise((r) => { i.addEventListener('load', r); i.addEventListener('error', r); })))]);
  scrollTo(0, 0); await wait(100);
}
