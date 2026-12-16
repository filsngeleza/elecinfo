// Génère les images de partage (Open Graph, 1200 × 630) à partir du logo et des couleurs de la charte.
// Usage : node scripts/make_og_images.js "$(pwd)"   (Playwright et les polices @fontsource doivent être installés)
const { chromium } = require('playwright');
const os = require('os');
const path = require('path');
const root = process.argv[2];
const texts = {
  fr: ["L'énergie qui fonctionne, de l'étude à la maintenance.", "Électricité · Énergie solaire · Informatique · Électronique", "Kinshasa, RD Congo"],
  en: ["Energy that works, from design to maintenance.", "Electrical · Solar energy · IT · Electronics", "Kinshasa, DR Congo"],
};
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 });
  for (const l of ['fr', 'en']) {
    const [h, sub, place] = texts[l];
    const html = `<!doctype html><html><head><style>
@font-face{font-family:Sora;font-weight:700;src:url('file://${root}/node_modules/@fontsource/sora/files/sora-latin-700-normal.woff2')}
@font-face{font-family:Inter;font-weight:500;src:url('file://${root}/node_modules/@fontsource/inter/files/inter-latin-500-normal.woff2')}
html,body{margin:0;width:1200px;height:630px;overflow:hidden}
body{background:linear-gradient(140deg,#0B5E33 -20%,#0C1E26 60%);position:relative;font-family:Inter;color:#fff}
.circ{position:absolute;inset:0;background:url('file://${root}/public/brand/motif-circuit-ligne.svg');background-size:520px auto;opacity:.5}
.arc{position:absolute;right:-160px;bottom:-330px;width:560px;height:560px;border-radius:50%;border:22px solid rgba(61,174,73,.25)}
.wrap{position:absolute;left:80px;top:80px;right:80px}
img{height:120px}
h1{font-family:Sora;font-weight:700;font-size:56px;line-height:1.12;margin:56px 0 0;max-width:900px}
p{font-size:26px;color:#A9B6BC;margin:22px 0 0}
.foot{position:absolute;left:80px;bottom:56px;font-size:24px;color:#B4CF2B;font-weight:500;letter-spacing:.02em}
.bar{display:inline-block;width:40px;height:4px;background:#B4CF2B;border-radius:2px;vertical-align:middle;margin-right:14px}
</style></head><body><div class="circ"></div><div class="arc"></div><div class="wrap">
<img src="file://${root}/public/brand/elecinfo_logo-principal-horizontal_fond-sombre.svg">
<h1>${h}</h1><p>${sub}</p></div><div class="foot"><span class="bar"></span>www.elecinfo.pro · ${place}</div></body></html>`;
    require('fs').writeFileSync(path.join(os.tmpdir(), 'og-'+l+'.html'), html); await p.goto('file://'+path.join(os.tmpdir(), 'og-'+l+'.html'), { waitUntil: 'networkidle' });
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({ path: path.join(root, `public/brand/elecinfo_partage_${l}_1200x630.jpg`), type: 'jpeg', quality: 88 });
  }
  await b.close();
})();
