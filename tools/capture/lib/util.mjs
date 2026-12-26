// Utilitare comune: hash, scriere atomică, CSV, jurnal JSONL, normalizare URL.
import { createHash } from 'node:crypto';
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

export const UA = 'GelateriaArchiver/1.0 (arhivare autorizata de operator)';
export const UA_TOKEN = 'gelateriaarchiver';
export const EXIT = { OK: 0, ERROR: 1, BLOCKED: 2, INCOMPLETE: 3 };

export const sha256 = (buf) => createHash('sha256').update(buf).digest('hex');
export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

export function writeAtomic(file, data) {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  const tmp = `${file}.tmp-${process.pid}`;
  fs.writeFileSync(tmp, data);
  fs.renameSync(tmp, file);
}
export const writeJson = (file, obj) => writeAtomic(file, JSON.stringify(obj, null, 2) + '\n');
export const readJson = (file) => JSON.parse(fs.readFileSync(file, 'utf8'));

export function toCsv(rows) {
  const cell = (v) => {
    let s = v == null ? '' : String(v);
    if (/^[=+\-@]/.test(s)) s = "'" + s; // protecție la formule în Excel
    return /[",\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
  };
  return rows.map((r) => r.map(cell).join(',')).join('\n') + '\n';
}

export function createLogger(file, { quiet = false } = {}) {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  return (level, event, data = {}, message = null) => {
    fs.appendFileSync(file, JSON.stringify({ ts: new Date().toISOString(), level, event, ...data }) + '\n');
    if (message && (!quiet || level !== 'info')) (level === 'error' || level === 'warn' ? console.error : console.log)(message);
  };
}

/** URL absolut http(s) fără fragment, sau null. */
export function normalizeUrl(raw, base) {
  try {
    const u = new URL(raw, base);
    if (u.protocol !== 'http:' && u.protocol !== 'https:') return null;
    u.hash = '';
    return u.href;
  } catch { return null; }
}

export function slugFor(url) {
  const u = new URL(url);
  const name = (u.host + u.pathname + u.search).replace(/[^a-zA-Z0-9.-]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 80);
  return `${name}__${sha256(url).slice(0, 8)}`;
}

const ASSET_EXT = /\.(jpe?g|png|gif|webp|avif|svg|bmp|ico|pdf|mp4|webm|mov|mp3|ogg|wav|zip|docx?|xlsx?)$/i;
export const looksLikeAsset = (url) => ASSET_EXT.test(new URL(url).pathname);

/** Variante „original" pentru miniaturi WordPress: foto-300x200.jpg → foto.jpg, foto-scaled.jpg → foto.jpg. */
export function wpOriginalCandidates(url) {
  const out = new Set();
  const u = new URL(url);
  const noSize = u.pathname.replace(/-\d{2,5}x\d{2,5}(\.[a-z0-9]+)$/i, '$1');
  if (noSize !== u.pathname) out.add(Object.assign(new URL(u), { pathname: noSize }).href);
  const noScaled = noSize.replace(/-scaled(\.[a-z0-9]+)$/i, '$1');
  if (noScaled !== noSize) out.add(Object.assign(new URL(u), { pathname: noScaled }).href);
  return [...out];
}

/** Playwright: instalare locală (operator) sau globală (NODE_PATH). */
export async function loadChromium() {
  try { return (await import('playwright')).chromium; } catch {
    try { return createRequire(import.meta.url)('playwright').chromium; } catch {
      throw new Error('Playwright nu este instalat. Rulați: npm install && npx playwright install chromium');
    }
  }
}
