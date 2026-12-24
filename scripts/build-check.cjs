#!/usr/bin/env node
'use strict';

// SPDX-License-Identifier: AGPL-3.0-only
//
// Builds CHECK by Subschema (the drop-in in micro-consent-dropins/) as its own package,
// separate from Aggregate's releases:
//
//   <out>/dist/        subschema-check.js and subschema-check.min.js (CSS inlined,
//                      one file to host), subschema-check-trackers(.min).js
//                      (the tracker check, loaded only when a tester turns it
//                      on), gtm-consent-mode(.min).js, and a .sha256 file
//                      beside each script
//   <out>/package/     the npm package, ready for `npm pack` / `npm publish`
//   <out>/subschema-check-<version>.zip and .zip.sha256
//                      the manual download attached to the GitHub release
//   <out>/SHA256SUMS   every file above, for anyone checking a download
//
// A release build gets its version from the release workflow (--version),
// which picks it with scripts/check-release-version.cjs; nobody bumps it by
// hand. Without --version the build uses the version in
// micro-consent-dropins/release/package.json, which is only the first release's
// version and a placeholder for local builds. Releases are tagged
// consent-v<version>, so Aggregate's own release workflow (vYYYY.MM.NN tags)
// and its update checker never pick them up.
//
// Usage: node scripts/build-check.cjs [--out DIR] [--version X.Y.Z] [--expect-tag consent-vX.Y.Z] [--no-minify]
//   --version    the version to build, written into the package's package.json
//   --expect-tag fail unless the tag is consent-v<the version being built>
//   --no-minify  skip subschema-check.min.js (for a quick local check without
//                the pinned Terser installed); release builds never pass it.

const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const zlib = require('node:zlib');
const {createRequire} = require('node:module');

const SOURCE_DIR = 'micro-consent-dropins';
const RELEASE_DIR = path.join(SOURCE_DIR, 'release');
const TAG_PREFIX = 'consent-v';
// The core declares this exactly once; the single-file build fills it with the
// stylesheet so the script no longer loads ../css/consent-ui.css beside itself.
const STYLE_DECLARATION = '  var microConsentStyles = null;';
// The core declares where the tracker check is; the build fills in the name and
// hash of the file built with it, so a banner runs only its own release's check.
const TRACKER_CHECK_DECLARATION = "  var trackerCheckFile = {name: 'tracker-check.js', integrity: ''};";
const SEMVER = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-[0-9A-Za-z.-]+)?$/;
// A fixed timestamp keeps the zip byte-for-byte the same for the same input.
const ZIP_DATE = {time: 0, date: (2020 - 1980) << 9 | 1 << 5 | 1};

function sha256(content) {
  return crypto.createHash('sha256').update(content).digest('hex');
}

function integrity(content) {
  return 'sha256-' + crypto.createHash('sha256').update(content).digest('base64');
}

function readPackageManifest(projectDir) {
  const manifest = JSON.parse(fs.readFileSync(path.join(projectDir, RELEASE_DIR, 'package.json'), 'utf8'));
  if (typeof manifest.name !== 'string' || !/^(@[a-z0-9-~][a-z0-9-._~]*\/)?[a-z0-9-~][a-z0-9-._~]*$/.test(manifest.name)) {
    throw new Error('micro-consent-dropins/release/package.json needs a valid npm "name".');
  }
  if (typeof manifest.version !== 'string' || !SEMVER.test(manifest.version)) {
    throw new Error('micro-consent-dropins/release/package.json needs a semver "version" such as 1.0.0.');
  }
  return manifest;
}

// Loads the Terser version pinned in the root package.json, as build-js.cjs does.
function terserMinify(projectDir) {
  const projectPackagePath = path.join(projectDir, 'package.json');
  const version = JSON.parse(fs.readFileSync(projectPackagePath, 'utf8')).devDependencies?.terser;
  let terser;
  try {
    const packagePath = createRequire(projectPackagePath).resolve('terser/package.json');
    if (JSON.parse(fs.readFileSync(packagePath, 'utf8')).version !== version) throw new Error('version');
    terser = require(path.dirname(packagePath));
  } catch (error) {
    throw new Error('Terser ' + version + ' is required. Run npm ci --ignore-scripts first, or pass --no-minify for a local check.');
  }
  return {
    version,
    minify: async function (source) {
      // `/*!` comments (the license header) are kept by Terser's default.
      const result = await terser.minify(source, {compress: true, mangle: true, ecma: 2018, format: {comments: /^!/}});
      if (typeof result.code !== 'string' || !result.code) throw new Error('Terser returned no code.');
      return result.code + '\n';
    }
  };
}

function fill(template, values) {
  const filled = template.replace(/\{\{(\w+)\}\}/g, (match, key) => {
    if (!Object.prototype.hasOwnProperty.call(values, key)) throw new Error('Unknown placeholder in release README: ' + match);
    return values[key];
  });
  return filled;
}

function header(manifest) {
  return '/*! ' + manifest.name + ' ' + manifest.version + ' (CHECK by Subschema) | SPDX-License-Identifier: '
    + manifest.license + ' | https://github.com/Subschema-LLC/aggregate/tree/' + TAG_PREFIX + manifest.version + '/micro-consent-dropins'
    + ' | Not legal advice; no guarantee of compliance with any law: see DISCLAIMER.md */\n';
}

function singleFileSource(projectDir, manifest, dist, trackerCheckName) {
  const core = fs.readFileSync(path.join(projectDir, SOURCE_DIR, 'js', 'consent-ui.js'), 'utf8');
  const styles = fs.readFileSync(path.join(projectDir, SOURCE_DIR, 'css', 'consent-ui.css'), 'utf8');
  if (!styles.trim()) throw new Error('micro-consent-dropins/css/consent-ui.css is empty.');
  if (core.split(STYLE_DECLARATION).length !== 2) {
    throw new Error('consent-ui.js must declare "' + STYLE_DECLARATION.trim() + '" exactly once so the build can inline the stylesheet.');
  }
  if (core.split(TRACKER_CHECK_DECLARATION).length !== 2) {
    throw new Error('consent-ui.js must declare "' + TRACKER_CHECK_DECLARATION.trim() + '" exactly once so the build can name the tracker check file.');
  }
  // Functions as replacements, so a $ in either text stays as it is.
  return header(manifest) + core.replace(STYLE_DECLARATION, () => '  var microConsentStyles = ' + JSON.stringify(styles) + ';')
    .replace(TRACKER_CHECK_DECLARATION, () => '  var trackerCheckFile = ' + JSON.stringify({name: trackerCheckName, integrity: integrity(dist.get(trackerCheckName))}) + ';');
}

// --- zip (deflate, fixed timestamps, no external tools) ----------------------

const CRC_TABLE = (function () {
  const table = new Int32Array(256);
  for (let n = 0; n < 256; n++) {
    let c = n;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
    table[n] = c;
  }
  return table;
})();

function crc32(buffer) {
  let crc = -1;
  for (let i = 0; i < buffer.length; i++) crc = CRC_TABLE[(crc ^ buffer[i]) & 0xFF] ^ (crc >>> 8);
  return (crc ^ -1) >>> 0;
}

function zip(entries) {
  const locals = [], centrals = [];
  let offset = 0;
  for (const [name, content] of entries) {
    const data = Buffer.isBuffer(content) ? content : Buffer.from(content);
    const compressed = zlib.deflateRawSync(data, {level: 9});
    const fileName = Buffer.from(name, 'utf8');
    const crc = crc32(data);
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(20, 4); local.writeUInt16LE(0x0800, 6);
    local.writeUInt16LE(8, 8); local.writeUInt16LE(ZIP_DATE.time, 10); local.writeUInt16LE(ZIP_DATE.date, 12);
    local.writeUInt32LE(crc, 14); local.writeUInt32LE(compressed.length, 18); local.writeUInt32LE(data.length, 22);
    local.writeUInt16LE(fileName.length, 26); local.writeUInt16LE(0, 28);
    const central = Buffer.alloc(46);
    central.writeUInt32LE(0x02014b50, 0); central.writeUInt16LE(0x0314, 4); central.writeUInt16LE(20, 6);
    central.writeUInt16LE(0x0800, 8); central.writeUInt16LE(8, 10); central.writeUInt16LE(ZIP_DATE.time, 12);
    central.writeUInt16LE(ZIP_DATE.date, 14); central.writeUInt32LE(crc, 16); central.writeUInt32LE(compressed.length, 20);
    central.writeUInt32LE(data.length, 24); central.writeUInt16LE(fileName.length, 28);
    central.writeUInt32LE((0o100644 << 16) >>> 0, 38); central.writeUInt32LE(offset, 42);
    locals.push(local, fileName, compressed);
    centrals.push(central, fileName);
    offset += local.length + fileName.length + compressed.length;
  }
  const centralSize = centrals.reduce((size, part) => size + part.length, 0);
  const end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(entries.length, 8); end.writeUInt16LE(entries.length, 10);
  end.writeUInt32LE(centralSize, 12); end.writeUInt32LE(offset, 16);
  return Buffer.concat([...locals, ...centrals, end]);
}

// --- build -------------------------------------------------------------------

async function build({projectDir = path.resolve(__dirname, '..'), outDir, version = null, expectTag = null, minify = true, report = console.log} = {}) {
  const manifest = readPackageManifest(projectDir);
  if (version !== null) {
    if (typeof version !== 'string' || !SEMVER.test(version)) throw new Error('--version needs a semver version such as 1.0.0, not ' + version + '.');
    manifest.version = version;
  }
  version = manifest.version;
  if (expectTag !== null && expectTag !== TAG_PREFIX + version) {
    throw new Error('Tag ' + expectTag + ' does not match the version being built, ' + version
      + '. Build it with --version ' + expectTag.replace(TAG_PREFIX, '') + '.');
  }
  outDir = path.resolve(outDir || path.join(projectDir, 'var', 'check-release'));
  fs.rmSync(outDir, {recursive: true, force: true});

  const minifier = minify ? terserMinify(projectDir) : null;
  const license = fs.readFileSync(path.join(projectDir, 'LICENSE'));
  // The no-compliance-guarantee notice ships beside the license everywhere.
  const disclaimer = fs.readFileSync(path.join(projectDir, SOURCE_DIR, 'DISCLAIMER.md'));
  const config = fs.readFileSync(path.join(projectDir, SOURCE_DIR, 'consent-config.js'));

  // dist: one self-contained banner file, plus the optional Google Consent Mode
  // adapter for sites that use gtag.js without GTM.
  const dist = new Map();
  const trackerCheck = header(manifest) + fs.readFileSync(path.join(projectDir, SOURCE_DIR, 'js', 'tracker-check.js'), 'utf8');
  dist.set('subschema-check-trackers.js', trackerCheck);
  const adapter = fs.readFileSync(path.join(projectDir, SOURCE_DIR, 'js', 'gtm-consent-mode.js'), 'utf8');
  dist.set('gtm-consent-mode.js', adapter);
  if (minifier) dist.set('subschema-check-trackers.min.js', await minifier.minify(trackerCheck));
  dist.set('subschema-check.js', singleFileSource(projectDir, manifest, dist, 'subschema-check-trackers.js'));
  if (minifier) {
    dist.set('subschema-check.min.js', await minifier.minify(singleFileSource(projectDir, manifest, dist, 'subschema-check-trackers.min.js')));
    dist.set('gtm-consent-mode.min.js', await minifier.minify(adapter));
  }
  for (const [name, content] of [...dist]) dist.set(name + '.sha256', sha256(content) + '  ' + name + '\n');
  const hosted = dist.get(minifier ? 'subschema-check.min.js' : 'subschema-check.js');
  const readme = fill(fs.readFileSync(path.join(projectDir, RELEASE_DIR, 'README.md'), 'utf8'), {
    version, name: manifest.name, basename: manifest.name.replace(/^@[^/]+\//, ''), sha256: sha256(hosted),
    sri: 'sha256-' + crypto.createHash('sha256').update(hosted).digest('base64')
  });

  const write = (relative, content) => {
    const target = path.join(outDir, relative);
    fs.mkdirSync(path.dirname(target), {recursive: true});
    fs.writeFileSync(target, content);
  };
  for (const [name, content] of dist) write(path.join('dist', name), content);

  // npm package: dist plus the readable sources, so a build can also host the
  // files separately exactly as the repository's README describes.
  const packageJson = {...manifest};
  delete packageJson.private;
  write('package/package.json', JSON.stringify(packageJson, null, 2) + '\n');
  write('package/README.md', readme);
  write('package/LICENSE', license);
  write('package/DISCLAIMER.md', disclaimer);
  for (const [name, content] of dist) write(path.join('package', 'dist', name), content);
  const fetchScript = fs.readFileSync(path.join(projectDir, RELEASE_DIR, 'fetch-subschema-check.sh'));
  write('package/tools/fetch-subschema-check.sh', fetchScript);
  // vendors.json: the built-in tracker vendors, for scripts that map tags to them.
  for (const relative of ['consent-config.js', 'vendors.json', 'tracker-rules.json', 'css/consent-ui.css', 'js/consent-ui.js', 'js/tracker-check.js', 'js/gtm-consent-mode.js', 'js/aggregate-consent.js']) {
    write(path.join('package', 'src', relative), fs.readFileSync(path.join(projectDir, SOURCE_DIR, relative)));
  }

  // zip for manual downloads: the file to host, its checksum, the license, the
  // no-compliance-guarantee notice, the README with both install snippets, and
  // an editable config.
  const folder = 'subschema-check-' + version + '/';
  const zipEntries = [];
  for (const name of ['subschema-check.min.js', 'subschema-check.js', 'subschema-check-trackers.min.js', 'subschema-check-trackers.js', 'gtm-consent-mode.min.js', 'gtm-consent-mode.js']) {
    if (dist.has(name)) zipEntries.push([folder + name, dist.get(name)], [folder + name + '.sha256', dist.get(name + '.sha256')]);
  }
  // consent.lock: what the fetch-subschema-check.sh example reads, pre-filled.
  const lockedFile = minifier ? 'subschema-check.min.js' : 'subschema-check.js';
  const lock = 'name=' + manifest.name + '\nversion=' + version + '\nfile=' + lockedFile + '\nsha256=' + sha256(dist.get(lockedFile)) + '\n';
  zipEntries.push([folder + 'consent-config.js', config], [folder + 'consent.lock', lock], [folder + 'fetch-subschema-check.sh', fetchScript],
    [folder + 'LICENSE', license], [folder + 'DISCLAIMER.md', disclaimer], [folder + 'README.md', readme]);
  const zipName = 'subschema-check-' + version + '.zip';
  const archive = zip(zipEntries);
  write(zipName, archive);
  write(zipName + '.sha256', sha256(archive) + '  ' + zipName + '\n');

  const sums = [...dist].filter(([name]) => !name.endsWith('.sha256')).map(([name, content]) => sha256(content) + '  dist/' + name)
    .concat([sha256(archive) + '  ' + zipName]).join('\n') + '\n';
  write('SHA256SUMS', sums);

  // Body of the GitHub release. The release workflow adds the npm tarball's
  // checksum once `npm pack` has made it.
  const hostedName = minifier ? 'subschema-check.min.js' : 'subschema-check.js';
  const sriOf = (name) => 'sha256-' + crypto.createHash('sha256').update(dist.get(name)).digest('base64');
  const sri = sriOf(hostedName);
  const cdnPath = manifest.name + '@' + version + '/dist/' + hostedName;
  const scriptTag = (base, attributes) => '<script src="' + base + cdnPath + '" integrity="' + sri
    + '" crossorigin="anonymous" referrerpolicy="no-referrer" ' + attributes + '></script>';
  const adapterName = minifier ? 'gtm-consent-mode.min.js' : 'gtm-consent-mode.js';
  write('RELEASE_NOTES.md', [
    'CHECK by Subschema ' + version + ', the drop-in consent banner, packaged on its own. This is not an Aggregate release.',
    '',
    '- **npm:** `npm install --save-exact ' + manifest.name + '@' + version + '`',
    '- **Hosted script:** `https://cdn.jsdelivr.net/npm/' + cdnPath + '` (also `https://unpkg.com/' + cdnPath + '`), integrity `' + sri + '`',
    '- **Manual download:** `' + zipName + '` below: the file, its checksum, the README with the standalone and GTM install snippets, the license, the no-compliance-guarantee notice and an editable config.',
    '',
    '### Script tags',
    '',
    'Standalone (load `consent-config.js` before it to change settings):',
    '',
    '```html',
    scriptTag('https://cdn.jsdelivr.net/npm/', 'defer'),
    '```',
    '',
    'Google Tag Manager mode (in `<head>`, beside the GTM snippet, with the CHECK GTM template):',
    '',
    '```html',
    scriptTag('https://cdn.jsdelivr.net/npm/', 'async data-subschema-check-mode="gtm"'),
    '```',
    '',
    'For unpkg, use `https://unpkg.com/' + cdnPath + '` with the same integrity value.',
    '',
    '| File | Integrity (SRI) |',
    '| --- | --- |',
    '| `dist/' + hostedName + '` | `' + sri + '` |',
    '| `dist/' + adapterName + '` | `' + sriOf(adapterName) + '` |',
    '',
    '| File | SHA-256 |',
    '| --- | --- |',
    ...sums.trim().split('\n').map((line) => { const [hash, file] = line.split(/ {2}/); return '| `' + file + '` | `' + hash + '` |'; }),
    ''
  ].join('\n'));

  report('Built ' + manifest.name + ' ' + version + (minifier ? ' with terser ' + minifier.version : ' (not minified)') + ' in ' + outDir);
  return {manifest, outDir, dist, zipName, zipEntries: zipEntries.map(([name]) => name)};
}

if (require.main === module) {
  const args = process.argv.slice(2);
  const options = {};
  for (let i = 0; i < args.length; i++) {
    if (args[i] === '--out' && args[i + 1]) options.outDir = args[++i];
    else if (args[i] === '--version' && args[i + 1]) options.version = args[++i];
    else if (args[i] === '--expect-tag' && args[i + 1]) options.expectTag = args[++i];
    else if (args[i] === '--no-minify') options.minify = false;
    else {
      console.error('Usage: node scripts/build-check.cjs [--out DIR] [--version X.Y.Z] [--expect-tag consent-vX.Y.Z] [--no-minify]');
      process.exit(2);
    }
  }
  build(options).catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
  });
}

module.exports = {build, crc32, sha256, zip, TAG_PREFIX, STYLE_DECLARATION, TRACKER_CHECK_DECLARATION};
