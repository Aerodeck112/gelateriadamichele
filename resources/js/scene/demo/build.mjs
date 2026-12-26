// Bundles the standalone scene demo (outside the Laravel/Vite app build).
//   node resources/js/scene/demo/build.mjs [outDir]
import { build } from 'vite';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readdirSync, readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const here = dirname(fileURLToPath(import.meta.url));
const outDir = resolve(process.argv[2] || '/tmp/claude-0/s/383238380492/scratchpad/scene-demo');

await build({
    configFile: false,
    root: here,
    base: './',
    logLevel: 'warn',
    build: { outDir, emptyOutDir: true, target: 'es2022', modulePreload: false },
});

for (const f of readdirSync(resolve(outDir, 'assets'))) {
    const buf = readFileSync(resolve(outDir, 'assets', f));
    console.log(`${f}  ${(buf.length / 1024).toFixed(1)} kB  gzip ${(gzipSync(buf, { level: 9 }).length / 1024).toFixed(1)} kB`);
}
console.log(`built → ${outDir}`);
