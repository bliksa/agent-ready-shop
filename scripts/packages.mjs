// The three distributable packages, built the same way for the website (build-static.mjs)
// and for the marketplaces (build-release.mjs):
//   welcomat      the free WordPress plugin (WordPress.org)
//   welcomat-pro  the paid add-on (sold and updated from the Welcomat site)
//   welcomat      the PrestaShop module (PrestaShop Addons; the folder name PrestaShop expects)
// Each zip holds one folder named after the plugin, as both platforms require.
import JSZip from 'jszip';
import { readdirSync, readFileSync } from 'fs';
import { join, posix } from 'path';

export const DEFAULT_SITE_URL = 'https://www.godot.sk/welcomat';

export const PACKAGES = {
  free: { src: 'plugin/welcomat', folder: 'welcomat', main: 'welcomat.php' },
  pro: { src: 'plugin/welcomat-pro', folder: 'welcomat-pro', main: 'welcomat-pro.php' },
  presta: { src: 'plugin/prestashop/welcomat', folder: 'welcomat', main: 'welcomat.php' },
};

/** The version in a plugin's main file ("Version:" header, or const VERSION for PrestaShop). */
export function versionOf(key) {
  const p = PACKAGES[key];
  const text = readFileSync(join(p.src, p.main), 'utf8');
  return (text.match(/Version:\s*([0-9.]+)/) || text.match(/const VERSION = '([0-9.]+)'/) || [])[1] || '0.0.0';
}

function addDir(zip, dir, base, transform) {
  for (const e of readdirSync(dir, { withFileTypes: true })) {
    // Dot files (.DS_Store, editor files) are never shipped; WordPress.org rejects hidden files.
    if (e.name.startsWith('.')) continue;
    const rel = posix.join(base, e.name);
    if (e.isDirectory()) addDir(zip, join(dir, e.name), rel, transform);
    else zip.file(rel, transform(rel, readFileSync(join(dir, e.name))));
  }
}

/**
 * Zip one package. siteUrl replaces the default Welcomat address in PHP and text files, so a
 * copy of the site hosted elsewhere hands out plugins that point at itself.
 */
export async function buildPackage(key, siteUrl = DEFAULT_SITE_URL) {
  const p = PACKAGES[key];
  const host = DEFAULT_SITE_URL.replace('https://', '');
  const zip = new JSZip();
  addDir(zip, p.src, p.folder, (rel, buf) => {
    if (siteUrl === DEFAULT_SITE_URL || !/\.(php|txt|md)$/.test(rel)) return buf;
    return Buffer.from(buf.toString('utf8').split(DEFAULT_SITE_URL).join(siteUrl).split(host).join(siteUrl.replace('https://', '')));
  });
  return zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });
}
