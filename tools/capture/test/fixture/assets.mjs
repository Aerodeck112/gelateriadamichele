// Generează imaginile de test (JPEG/PNG/WebP reale) cu un canvas din Chromium; restul sunt construite manual.
const UP = '/wp-content/uploads';
const SPECS = [
  [`${UP}/2024/05/gelato.jpg`, 1200, 800, 'image/jpeg'], [`${UP}/2024/05/gelato-300x200.jpg`, 300, 200, 'image/jpeg'], [`${UP}/2024/05/gelato-768x512.jpg`, 768, 512, 'image/jpeg'],
  [`${UP}/2024/05/vitrina.jpg`, 1000, 750, 'image/jpeg'], [`${UP}/2024/05/vitrina-300x225.jpg`, 300, 225, 'image/jpeg'],
  [`${UP}/hero-bg.png`, 800, 400, 'image/png'], [`${UP}/galerie-bg.webp`, 640, 360, 'image/webp'],
  [`${UP}/cornet.webp`, 600, 600, 'image/webp'], [`${UP}/cornet.jpg`, 400, 400, 'image/jpeg'],
  [`${UP}/lightbox-thumb.jpg`, 200, 150, 'image/jpeg'], [`${UP}/lightbox-full.jpg`, 1600, 1200, 'image/jpeg'],
  [`${UP}/slide-1.jpg`, 500, 300, 'image/jpeg'], [`${UP}/slide-2.jpg`, 500, 300, 'image/jpeg'],
  [`${UP}/poster.jpg`, 640, 360, 'image/jpeg'], [`${UP}/flaky.png`, 120, 80, 'image/png'], [`${UP}/doar-api.png`, 320, 240, 'image/png'],
  [`${UP}/demo-placeholder.jpg`, 300, 300, 'image/jpeg'], ['/favicon.png', 32, 32, 'image/png'],
];

export async function buildAssets(browser) {
  const page = await browser.newPage();
  const urls = await page.evaluate((specs) => specs.map(([name, w, h, mime], i) => {
    const c = Object.assign(document.createElement('canvas'), { width: w, height: h }), g = c.getContext('2d');
    const grad = g.createLinearGradient(0, 0, w, h);
    grad.addColorStop(0, `hsl(${i * 37 % 360} 70% 60%)`); grad.addColorStop(1, `hsl(${(i * 37 + 120) % 360} 70% 30%)`);
    g.fillStyle = grad; g.fillRect(0, 0, w, h);
    g.fillStyle = '#fff'; g.font = `${Math.max(10, Math.floor(h / 8))}px sans-serif`; g.fillText(name.split('/').pop(), 4, h / 2);
    return c.toDataURL(mime, 0.8);
  }), SPECS);
  await page.close();
  const assets = new Map();
  SPECS.forEach(([name, , , mime], i) => {
    const [head, data] = urls[i].split(',');
    if (!head.includes(mime)) throw new Error(`Chromium nu a putut genera ${mime} pentru ${name}`);
    assets.set(name, { type: mime, body: Buffer.from(data, 'base64') });
  });
  // același conținut sub alt URL (deduplicare), declarat greșit ca PNG de server
  assets.set(`${UP}/duplicat.jpg`, { type: 'image/png', body: assets.get(`${UP}/2024/05/gelato.jpg`).body });
  // antet PNG valid + date stricate → nu se poate decoda
  assets.set(`${UP}/corupt.png`, { type: 'image/png', body: Buffer.concat([assets.get(`${UP}/hero-bg.png`).body.subarray(0, 60), Buffer.alloc(600, 0x41)]) });
  assets.set('/pixel.gif', { type: 'image/gif', body: Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64') });
  assets.set('/logo.svg', { type: 'image/svg+xml', body: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40" viewBox="0 0 120 40"><rect width="120" height="40" fill="#f6c"/><text x="8" y="26" font-size="16">Da Michele</text></svg>') });
  assets.set('/meniu.pdf', { type: 'application/pdf', body: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n') });
  assets.set('/wp-content/themes/demo/style.css', { type: 'text/css', body: Buffer.from(`body{font-family:sans-serif;margin:0;padding:0 16px}nav a{margin-right:12px}
.hero{background-image:url(${UP}/hero-bg.png);background-size:cover;min-height:220px;padding:24px;color:#fff}
.banner{min-height:120px}.btn{display:inline-block;padding:8px 16px;background:#c2185b;color:#fff}
#lb{position:fixed;inset:0;background:rgba(0,0,0,.8)}#lb img{max-width:90%;max-height:90%}
@media (max-width:600px){nav a{display:block}}`) });
  return assets;
}
export const SPEC_SIZES = Object.fromEntries(SPECS.map(([n, w, h]) => [n, [w, h]]));
