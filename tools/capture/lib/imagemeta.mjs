// Tip real după „magic bytes" + dimensiuni citite direct din antetele PNG/JPEG/GIF/WebP/SVG/ICO/BMP.
import zlib from 'node:zlib';
const T = (type, mime, ext, width = null, height = null) => ({ type, mime, ext, width, height });
const ascii = (b, s, e) => b.toString('latin1', s, e);

function jpegSize(b) {
  let i = 2;
  while (i + 9 < b.length) {
    if (b[i] !== 0xff) { i++; continue; }
    const m = b[i + 1];
    if (m === 0xff) { i++; continue; }
    if ((m >= 0xd0 && m <= 0xd9) || m === 0x01) { i += 2; continue; }
    if (m >= 0xc0 && m <= 0xcf && m !== 0xc4 && m !== 0xc8 && m !== 0xcc) return [b.readUInt16BE(i + 7), b.readUInt16BE(i + 5)];
    i += 2 + b.readUInt16BE(i + 2);
  }
  return [null, null];
}

function webpSize(b) {
  const chunk = ascii(b, 12, 16);
  if (chunk === 'VP8 ' && b.length >= 30) return [b.readUInt16LE(26) & 0x3fff, b.readUInt16LE(28) & 0x3fff];
  if (chunk === 'VP8L' && b.length >= 25) { const n = b.readUInt32LE(21); return [(n & 0x3fff) + 1, ((n >>> 14) & 0x3fff) + 1]; }
  if (chunk === 'VP8X' && b.length >= 30) return [b.readUIntLE(24, 3) + 1, b.readUIntLE(27, 3) + 1];
  return [null, null];
}

function svgSize(text) {
  const tag = (text.match(/<svg\b[^>]*>/i) || [''])[0];
  const num = (name) => { const m = tag.match(new RegExp(`\\s${name}\\s*=\\s*["']\\s*([\\d.]+)(px)?\\s*["']`, 'i')); return m ? Math.round(parseFloat(m[1])) : null; };
  let w = num('width'), h = num('height');
  const vb = tag.match(/\sviewBox\s*=\s*["']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i);
  if (vb) { w ??= Math.round(parseFloat(vb[1])); h ??= Math.round(parseFloat(vb[2])); }
  return [w, h];
}

/** @returns {{type,mime,ext,width,height}|null} null = tip necunoscut */
export function sniff(b) {
  if (!b || b.length < 4) return null;
  if (b[0] === 0xff && b[1] === 0xd8 && b[2] === 0xff) return T('jpeg', 'image/jpeg', 'jpg', ...jpegSize(b));
  if (b.length >= 24 && b.readUInt32BE(0) === 0x89504e47 && b.readUInt32BE(4) === 0x0d0a1a0a) return T('png', 'image/png', 'png', b.readUInt32BE(16), b.readUInt32BE(20));
  if (/^GIF8[79]a/.test(ascii(b, 0, 6)) && b.length >= 10) return T('gif', 'image/gif', 'gif', b.readUInt16LE(6), b.readUInt16LE(8));
  if (ascii(b, 0, 4) === 'RIFF' && ascii(b, 8, 12) === 'WEBP') return T('webp', 'image/webp', 'webp', ...webpSize(b));
  if (ascii(b, 0, 5) === '%PDF-') return T('pdf', 'application/pdf', 'pdf');
  if (ascii(b, 4, 8) === 'ftyp') {
    const brand = ascii(b, 8, 12);
    if (/^avi[fs]/.test(brand)) return T('avif', 'image/avif', 'avif');
    if (/^(hei[cx]|mif1)/.test(brand)) return T('heic', 'image/heic', 'heic');
    if (brand.startsWith('qt')) return T('mov', 'video/quicktime', 'mov');
    return T('mp4', 'video/mp4', 'mp4');
  }
  if (b.readUInt32BE(0) === 0x1a45dfa3) return T('webm', 'video/webm', 'webm');
  if (b.readUInt32BE(0) === 0x00000100 && b.length >= 8) return T('ico', 'image/x-icon', 'ico', b[6] || 256, b[7] || 256);
  if (ascii(b, 0, 2) === 'BM' && b.length >= 26) return T('bmp', 'image/bmp', 'bmp', b.readInt32LE(18), Math.abs(b.readInt32LE(22)));
  if (ascii(b, 0, 3) === 'ID3' || (b[0] === 0xff && (b[1] & 0xe0) === 0xe0)) return T('mp3', 'audio/mpeg', 'mp3');
  if (b.readUInt32BE(0) === 0x504b0304) return T('zip', 'application/zip', 'zip'); // inclusiv docx/xlsx
  if (ascii(b, 0, 4) === 'OggS') return T('ogg', 'audio/ogg', 'ogg');
  const head = b.toString('utf8', 0, Math.min(b.length, 4096)).replace(/^\uFEFF/, '').trimStart();
  if (/^<!doctype html|^<html/i.test(head)) return T('html', 'text/html', 'html');
  if (head.startsWith('<') && /<svg\b/i.test(head)) return T('svg', 'image/svg+xml', 'svg', ...svgSize(head));
  return null;
}

export const DECODABLE = new Set(['jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp']);
export const MEDIA_TYPES = new Set([...DECODABLE, 'heic', 'pdf', 'mp4', 'mov', 'webm', 'mp3', 'ogg', 'zip']);

/** Verificare structurală (pe lângă decodarea în browser): întoarce motivul dacă fișierul e trunchiat / stricat, altfel null. */
export function integrityProblem(b, type) {
  if (type === 'png') {
    let i = 8, sawEnd = false;
    while (i + 12 <= b.length) {
      const len = b.readUInt32BE(i), end = i + 12 + len;
      if (end > b.length) return 'PNG trunchiat (bloc incomplet)';
      if (zlib.crc32(b.subarray(i + 4, i + 8 + len)) !== b.readUInt32BE(i + 8 + len)) return 'PNG stricat (CRC greșit)';
      if (ascii(b, i + 4, i + 8) === 'IEND') { sawEnd = true; break; }
      i = end;
    }
    return sawEnd ? null : 'PNG trunchiat (lipsește IEND)';
  }
  if (type === 'jpeg') return b.lastIndexOf(Buffer.from([0xff, 0xd9])) >= Math.max(2, b.length - 4096) ? null : 'JPEG trunchiat (lipsește marcajul de sfârșit)';
  if (type === 'gif') return b.subarray(-16).includes(0x3b) ? null : 'GIF trunchiat';
  if (type === 'webp') return b.readUInt32LE(4) + 8 <= b.length + 1 ? null : 'WebP trunchiat';
  if (type === 'pdf') return b.subarray(-2048).includes('%%EOF') ? null : 'PDF trunchiat (lipsește %%EOF)';
  return null;
}
