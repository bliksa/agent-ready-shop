// Build the WordPress.org plugin assets (icon + banner) at the required PNG sizes.
// The icon is the favicon; the banner is composed here from the logo outlines (src/logo.ts) and
// the hero still, so neither keeps a second copy of the logo.  Requires `sharp`.
// Run after the logo changes:  node scripts/make-assets.mjs
import sharp from 'sharp';
import { readFileSync, mkdirSync } from 'fs';

const OUT = 'wporg-assets';
mkdirSync(OUT, { recursive: true });

const ts = readFileSync('src/logo.ts', 'utf8');
const list = key => [...ts.match(new RegExp(`${key}: \\[(.*?)\\]`, 's'))[1].matchAll(/'([^']+)'/g)].map(m => m[1]);
const num = key => Number(ts.match(new RegExp(`\\b${key}: ([\\d.]+)`))[1]);
const INK = '#f7f4ee', CLAY = '#d97757';
const paths = (ds, fill) => ds.map(d => `<path d="${d}" fill="${fill}"/>`).join('');
const logo = paths(list('v'), INK) + paths(list('check'), CLAY) + paths([ts.match(/word: '([^']+)'/)[1]], INK);

// Banner, 1544×500: the logo on black, the hero still fading in from the right.
const scale = 640 / num('width');                      // the logo is 640px wide
const top = (500 - (100 + num('over')) * scale) / 2;   // vertically centred, overshoot included
const photo = await sharp('src/assets/claudia-chrome.webp').resize(900, 504).jpeg({ quality: 88 }).toBuffer();
const banner = Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 1544 500" width="1544" height="500">
  <defs><linearGradient id="scrim" x1="0" y1="0" x2="1" y2="0">
    <stop offset="0" stop-color="#000"/><stop offset="0.46" stop-color="#000"/>
    <stop offset="0.62" stop-color="#000" stop-opacity="0.7"/><stop offset="0.84" stop-color="#000" stop-opacity="0.12"/><stop offset="1" stop-color="#000" stop-opacity="0"/>
  </linearGradient></defs>
  <rect width="1544" height="500" fill="#000"/>
  <image xlink:href="data:image/jpeg;base64,${photo.toString('base64')}" x="660" y="-2" width="900" height="504"/>
  <rect width="1544" height="500" fill="url(#scrim)"/>
  <g transform="translate(96 ${top + num('over') * scale}) scale(${scale})">${logo}</g>
</svg>`);

const icon = readFileSync('public/favicon.svg');
const jobs = [
  [icon, 128, 128, 'icon-128x128.png'],
  [icon, 256, 256, 'icon-256x256.png'],
  [banner, 772, 250, 'banner-772x250.png'],
  [banner, 1544, 500, 'banner-1544x500.png'],
];

for (const [buf, w, h, name] of jobs) {
  await sharp(buf, { density: 300 }).resize(w, h).png().toFile(`${OUT}/${name}`);
  console.log(`✓ ${name} (${w}x${h})`);
}
console.log('\nWordPress.org assets ready in wporg-assets/. Add screenshot-1..5.png captured from a real store, then commit these to the plugin SVN /assets directory.');
