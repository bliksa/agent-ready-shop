// Build what goes to the marketplaces, into release/:
//   release/wordpress/welcomat.<v>.zip        → WordPress.org (first submission, then SVN trunk)
//   release/wordpress/assets/                  → WordPress.org SVN /assets (icons, banners, screenshots)
//   release/pro/welcomat-pro.<v>.zip          → sold from the Welcomat site; never on WordPress.org
//   release/prestashop/welcomat.zip           → PrestaShop Addons (the file must be named after the module)
// Run: node scripts/build-release.mjs        (see MARKETPLACES.md for what to do with each)
import { readdirSync, mkdirSync, writeFileSync, copyFileSync, rmSync } from 'fs';
import { join } from 'path';
import { buildPackage, versionOf } from './packages.mjs';

const OUT = 'release';
rmSync(OUT, { recursive: true, force: true });
for (const d of ['wordpress/assets', 'pro', 'prestashop']) mkdirSync(join(OUT, d), { recursive: true });

const jobs = [
  ['free', `wordpress/welcomat.${versionOf('free')}.zip`],
  ['pro', `pro/welcomat-pro.${versionOf('pro')}.zip`],
  ['presta', 'prestashop/welcomat.zip'],
];
for (const [key, file] of jobs) {
  const buf = await buildPackage(key);
  writeFileSync(join(OUT, file), buf);
  console.log(`✓ ${OUT}/${file}  (${(buf.length / 1024).toFixed(0)} KB, version ${versionOf(key)})`);
}

// WordPress.org assets: icons, banners and screenshots (made by make-assets.mjs and from a real store).
const assets = readdirSync('wporg-assets').filter(f => /^(icon|banner|screenshot)-.*\.png$/.test(f));
for (const a of assets) copyFileSync(join('wporg-assets', a), join(OUT, 'wordpress/assets', a));
console.log(`✓ ${OUT}/wordpress/assets/  (${assets.join(', ')})`);
