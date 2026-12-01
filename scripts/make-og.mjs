// Render the share image (public/og.png, 1200×630) from the logo outlines and the hero still.
// Needs Playwright with Chromium (it is not a dependency of this project):
//   node scripts/make-og.mjs
// Run it after the logo changes (scripts/build-logo.py) or when the claim on the page changes,
// then raise the ?v= on og.png in index.html: the host and social networks cache the image by address.
import { createRequire } from 'module';
import { readFileSync, writeFileSync, rmSync } from 'fs';
import { resolve } from 'path';
import { pathToFileURL } from 'url';

const ts = readFileSync('src/logo.ts', 'utf8');
const list = key => [...ts.match(new RegExp(`${key}: \\[(.*?)\\]`, 's'))[1].matchAll(/'([^']+)'/g)].map(m => m[1]);
const num = key => Number(ts.match(new RegExp(`\\b${key}: ([\\d.]+)`))[1]);
const [v, check, word] = [list('v'), list('check'), ts.match(/word: '([^']+)'/)[1]];
const [over, width] = [num('over'), num('width')];
const INK = '#f7f4ee', CLAY = '#d97757';
const logo = `<svg viewBox="0 ${-over} ${width} ${100 + over}" height="74">${v.map(d => `<path d="${d}" fill="${INK}"/>`).join('')}${check.map(d => `<path d="${d}" fill="${CLAY}"/>`).join('')}<path d="${word}" fill="${INK}"/></svg>`;

const html = `<!doctype html><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@900&family=IBM+Plex+Mono:wght@500&display=swap">
<style>
  html, body { margin: 0; }
  body { width: 1200px; height: 630px; position: relative; overflow: hidden; background: #000; color: ${INK}; }
  .photo { position: absolute; inset: 0 0 0 430px; background: url("${pathToFileURL(resolve('src/assets/claudia-chrome.webp'))}") 62% 26% / cover; }
  .scrim { position: absolute; inset: 0; background: linear-gradient(90deg, #000 0%, #000 37%, rgba(0,0,0,.72) 54%, rgba(0,0,0,.16) 78%, rgba(0,0,0,0) 100%), linear-gradient(180deg, rgba(0,0,0,.45), transparent 26%, transparent 74%, rgba(0,0,0,.6)); }
  .in { position: absolute; inset: 0; padding: 62px 64px 54px; display: flex; flex-direction: column; justify-content: space-between; align-items: flex-start; }
  /* Two lines, never a word on its own: the break is fixed. */
  h1 { margin: 0; font: 900 100px/0.9 "Barlow Condensed", sans-serif; text-transform: uppercase; letter-spacing: -0.012em; white-space: nowrap; }
  p { margin: 0; font: 500 17px/1.5 "IBM Plex Mono", monospace; letter-spacing: 0.14em; text-transform: uppercase; color: #b4b8be; }
  p b { font-weight: 500; color: ${CLAY}; }
</style>
<div class="photo"></div><div class="scrim"></div>
<div class="in">${logo}<h1>Can bots buy<br>from your store?</h1><p>Free live audit <b>/</b> WordPress plugin <b>/</b> Agent Ready certificate</p></div>`;

const tmp = resolve('scripts/.og.html');
writeFileSync(tmp, html);
const { chromium } = createRequire(import.meta.url)('playwright');
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });
await page.goto(pathToFileURL(tmp).href);
await page.evaluate(() => document.fonts.ready);
await page.waitForTimeout(400);
await page.screenshot({ path: 'public/og.png' });
await browser.close();
rmSync(tmp);
console.log('✓ public/og.png');
