#!/usr/bin/env node
// Verifică integritatea: recalculează SHA-256 pentru fișierele din originals/ și compară cu media.json.
import fs from 'node:fs';
import path from 'node:path';
import { parseArgs } from 'node:util';
import { readJson, sha256 } from './lib/util.mjs';

const { values } = parseArgs({ options: { out: { type: 'string' }, json: { type: 'boolean' } } });
if (!values.out) { console.error('Utilizare: node verify.mjs --out <director> [--json]'); process.exit(1); }
const out = path.resolve(values.out);
const manifestPath = path.join(out, 'media.json');
if (!fs.existsSync(manifestPath)) { console.error(`Nu există ${manifestPath}. Rulați mai întâi capture.mjs până la capăt.`); process.exit(1); }

const items = readJson(manifestPath).items.filter((m) => m.path);
const problems = []; let ok = 0;
const expected = new Set();
for (const m of items) {
  expected.add(m.path);
  const file = path.join(out, m.path);
  if (!fs.existsSync(file)) { problems.push({ path: m.path, problem: 'lipsește de pe disc' }); continue; }
  const buf = fs.readFileSync(file), actual = sha256(buf);
  if (actual !== m.sha256) problems.push({ path: m.path, problem: 'SHA-256 diferit', expected: m.sha256, actual });
  else if (buf.length !== m.bytes) problems.push({ path: m.path, problem: 'dimensiune diferită', expected: m.bytes, actual: buf.length });
  else if (fs.statSync(file).mode & 0o222) problems.push({ path: m.path, problem: 'fișierul nu mai este doar-citire' });
  else ok++;
}
const root = path.join(out, 'originals');
if (fs.existsSync(root)) {
  for (const f of fs.readdirSync(root, { recursive: true, withFileTypes: true })) {
    if (!f.isFile()) continue;
    const rel = path.relative(out, path.join(f.parentPath, f.name)).split(path.sep).join('/');
    if (!expected.has(rel)) problems.push({ path: rel, problem: 'fișier în originals/ care nu apare în media.json' });
  }
}
if (values.json) console.log(JSON.stringify({ checked: items.length, ok, problems }, null, 2));
else {
  console.log(`Verificate: ${items.length} fișiere · în regulă: ${ok} · probleme: ${problems.length}`);
  for (const p of problems) console.log(`  PROBLEMĂ: ${p.path} — ${p.problem}${p.expected ? ` (așteptat ${p.expected}, găsit ${p.actual})` : ''}`);
  console.log(problems.length ? 'REZULTAT: arhiva NU corespunde manifestului.' : 'REZULTAT: toate fișierele corespund manifestului.');
}
process.exit(problems.length ? 1 : 0);
