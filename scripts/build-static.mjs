// Build the plain-hosting version of the website: static frontend + PHP endpoints
// + the plugin zip, ready to upload (FTP) into any directory of a PHP host.
//   node scripts/build-static.mjs [folder-name]     → site/<folder-name>/ and site/<folder-name>.zip
//
// SITE_URL is the public address the folder will be served from (no trailing
// slash). It is stamped into the plugin zips (WELCOMAT_SERVICE_URL: audit, badge, verify and
// update links) and into the page's canonical / social tags.
//   SITE_URL=https://shop.example/welcomat node scripts/build-static.mjs
import JSZip from 'jszip';
import { execSync } from 'child_process';
import { readdirSync, readFileSync, writeFileSync, copyFileSync, rmSync } from 'fs';
import { join, posix } from 'path';
import { DEFAULT_SITE_URL, buildPackage, versionOf } from './packages.mjs';

const name = process.argv[2] || 'welcomat';
const out = join('site', name);
const siteUrl = (process.env.SITE_URL || DEFAULT_SITE_URL).replace(/\/+$/, '');
if (!/^https:\/\/[a-z0-9.-]+(\/[A-Za-z0-9._~\/-]*)?$/.test(siteUrl)) {
  console.error(`SITE_URL must be an https:// URL without query or trailing slash, got: ${siteUrl}`);
  process.exit(1);
}
rmSync('site', { recursive: true, force: true });

// 1. Frontend with relative asset paths, talking to the PHP files next to it.
execSync(`npx vite build --base=./ --outDir ${out} --emptyOutDir`, { stdio: 'inherit', env: { ...process.env, VITE_STATIC: '1', VITE_SITE_URL: siteUrl, VITE_PLUGIN_VERSION: `${versionOf('free')}-${versionOf('pro')}-${versionOf('presta')}` } });

// 2. PHP endpoints (audit, badge, verify).
// Files only: a local test run of the PHP leaves its cache in static/data/, which is not part of the site.
for (const f of readdirSync('static', { withFileTypes: true })) if (f.isFile()) copyFileSync(join('static', f.name), join(out, f.name));

// 3. Downloads: the free plugin, the Pro add-on (its updater fetches it from here; it does
// nothing without a license key) and the PrestaShop module. The free plugin keeps the file
// name agent-ready-shop.zip that the site and older links use.
writeFileSync(join(out, 'agent-ready-shop.zip'), await buildPackage('free', siteUrl));
writeFileSync(join(out, 'welcomat-pro.zip'), await buildPackage('pro', siteUrl));
writeFileSync(join(out, 'welcomat-prestashop.zip'), await buildPackage('presta', siteUrl));

// 3b. The versions the update endpoint (api.php?action=update) announces.
writeFileSync(join(out, 'versions.php'), `<?php\n// Written by scripts/build-static.mjs from the plugins' headers.\nconst ARS_PLUGIN_VERSIONS = array( 'welcomat' => '${versionOf('free')}', 'welcomat-pro' => '${versionOf('pro')}', 'welcomat-prestashop' => '${versionOf('presta')}' );\n`);

// 4. One archive of the whole folder for easy upload.
function addDir(zip, dir, base) {
  for (const e of readdirSync(dir, { withFileTypes: true })) {
    if (e.name === '.DS_Store') continue;
    const rel = posix.join(base, e.name);
    if (e.isDirectory()) addDir(zip, join(dir, e.name), rel);
    else zip.file(rel, readFileSync(join(dir, e.name)));
  }
}
const site = new JSZip();
addDir(site, out, name);
writeFileSync(join('site', `${name}.zip`), await site.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' }));

console.log(`\n✓ ${out}/  — upload this folder so it is served at ${siteUrl}/`);
console.log(`✓ the bundled plugins point at ${siteUrl}`);
console.log(`✓ site/${name}.zip — the same folder as one archive`);
