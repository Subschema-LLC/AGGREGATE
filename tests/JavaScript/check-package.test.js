'use strict';

// The CHECK by Subschema release package: scripts/build-check.cjs and the
// client-side fetch script in micro-consent-dropins/release/.

const assert = require('node:assert/strict');
const childProcess = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {promisify} = require('node:util');
const vm = require('node:vm');
const zlib = require('node:zlib');
const {build, crc32, TAG_PREFIX, STYLE_DECLARATION} = require('../../scripts/build-check.cjs');
const {nextVersion, npmVersions} = require('../../scripts/check-release-version.cjs');

const projectDir = path.resolve(__dirname, '../..');
const manifest = require('../../micro-consent-dropins/release/package.json');
const fetchScript = path.join(projectDir, 'micro-consent-dropins/release/fetch-subschema-check.sh');
const execFile = promisify(childProcess.execFile);
const sha256 = content => crypto.createHash('sha256').update(content).digest('hex');

function temporary(t, prefix) {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), prefix));
  t.after(() => fs.rmSync(directory, {recursive: true, force: true}));
  return directory;
}

function terserInstalled() {
  try {
    const pinned = require('../../package.json').devDependencies.terser;
    return require(require.resolve('terser/package.json', {paths: [projectDir]})).version === pinned;
  } catch (error) {
    return false;
  }
}

function hasTool(name) {
  return childProcess.spawnSync('sh', ['-c', 'command -v ' + name], {stdio: 'ignore'}).status === 0;
}

// Reads every entry of a zip by its central directory and checks each CRC.
function readZip(buffer) {
  const end = buffer.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  assert.ok(end >= 0, 'zip has an end of central directory record');
  const count = buffer.readUInt16LE(end + 10);
  let offset = buffer.readUInt32LE(end + 16);
  const entries = new Map();
  for (let i = 0; i < count; i++) {
    assert.equal(buffer.readUInt32LE(offset), 0x02014b50);
    const crc = buffer.readUInt32LE(offset + 16), compressedSize = buffer.readUInt32LE(offset + 20);
    const nameLength = buffer.readUInt16LE(offset + 28), extraLength = buffer.readUInt16LE(offset + 30), commentLength = buffer.readUInt16LE(offset + 32);
    const local = buffer.readUInt32LE(offset + 42);
    const name = buffer.toString('utf8', offset + 46, offset + 46 + nameLength);
    const dataStart = local + 30 + buffer.readUInt16LE(local + 26) + buffer.readUInt16LE(local + 28);
    const data = zlib.inflateRawSync(buffer.subarray(dataStart, dataStart + compressedSize));
    assert.equal(crc32(data), crc, 'CRC of ' + name);
    entries.set(name, data);
    offset += 46 + nameLength + extraLength + commentLength;
  }
  return entries;
}

// Runs a built banner with a document that has no body yet, which is enough
// to start it and read its state without rendering.
// The banner's global: SubschemaCheck once the drop-in is renamed, MicroConsent before.
function api(window) {
  return window.SubschemaCheck || window.MicroConsent;
}

function runBanner(source) {
  const listeners = [];
  const window = {navigator: {}, addEventListener: () => {}, dispatchEvent: () => true, setTimeout: () => 0, clearTimeout: () => {}};
  window.localStorage = {getItem: () => null, setItem: () => {}, removeItem: () => {}};
  window.sessionStorage = window.localStorage;
  window.location = {origin: 'https://site.example', pathname: '/', search: '', protocol: 'https:'};
  window.document = {readyState: 'loading', body: null, head: null, currentScript: {src: 'https://site.example/assets/subschema-check.min.js', dataset: {}},
    addEventListener: (type, fn) => listeners.push([type, fn]), dispatchEvent: () => true, getElementsByTagName: () => [], querySelectorAll: () => [], createElement: () => ({})};
  window.window = window;
  window.CustomEvent = function (type, init) { this.type = type; this.detail = init && init.detail; };
  window.Event = window.CustomEvent;
  window.URL = URL;
  vm.runInNewContext(source, window);
  return window;
}

function escapeRegExp(text) {
  return text.replace(/[\\^$.*+?()[\]{}|/]/g, '\\$&');
}

test('the release build makes one self-contained file, the npm package, the zip and checksums', async (t) => {
  const out = temporary(t, 'check-release-');
  const result = await build({outDir: out, minify: false, report: () => {}});
  const version = manifest.version;
  assert.equal(result.manifest.version, version);

  const bundle = fs.readFileSync(path.join(out, 'dist/subschema-check.js'), 'utf8');
  assert.match(bundle.split('\n')[0], new RegExp('^/\\*! ' + escapeRegExp(manifest.name) + ' ' + escapeRegExp(version) + ' .*SPDX-License-Identifier: AGPL-3\\.0-only'));
  assert.match(bundle.split('\n')[0], /Not legal advice; no guarantee of compliance with any law: see DISCLAIMER\.md \*\/$/);
  assert.match(bundle, /CHECK by Subschema is not legal advice and does not guarantee compliance with any law; see DISCLAIMER\.md\./,
    'the core keeps its own notice line');
  const declaration = bundle.match(/^ {2}var microConsentStyles = (".*");$/m);
  assert.ok(declaration, 'the stylesheet is inlined into the declaration the core reads');
  assert.equal(JSON.parse(declaration[1]), fs.readFileSync(path.join(projectDir, 'micro-consent-dropins/css/consent-ui.css'), 'utf8'));
  assert.ok(!bundle.includes(STYLE_DECLARATION), 'no empty style declaration is left');

  const banner = runBanner(bundle);
  assert.equal(typeof api(banner), 'object');
  const state = api(banner).getState();
  assert.equal(state.analytics, false); assert.equal(state.marketing, false);

  for (const name of ['subschema-check.js', 'gtm-consent-mode.js']) {
    const content = fs.readFileSync(path.join(out, 'dist', name));
    assert.equal(fs.readFileSync(path.join(out, 'dist', name + '.sha256'), 'utf8'), sha256(content) + '  ' + name + '\n');
    assert.deepEqual(fs.readFileSync(path.join(out, 'package/dist', name)), content);
  }

  const packageJson = JSON.parse(fs.readFileSync(path.join(out, 'package/package.json'), 'utf8'));
  assert.equal(packageJson.name, manifest.name); assert.equal(packageJson.version, version);
  assert.equal(packageJson.license, 'AGPL-3.0-only');
  assert.ok(packageJson.files.includes('DISCLAIMER.md'), 'npm publishes DISCLAIMER.md');
  assert.deepEqual(fs.readFileSync(path.join(out, 'package/DISCLAIMER.md')),
    fs.readFileSync(path.join(projectDir, 'micro-consent-dropins/DISCLAIMER.md')));
  for (const file of ['README.md', 'LICENSE', 'DISCLAIMER.md', 'src/js/consent-ui.js', 'src/css/consent-ui.css', 'src/consent-config.js', 'src/vendors.json', 'tools/fetch-subschema-check.sh']) {
    assert.ok(fs.existsSync(path.join(out, 'package', file)), 'package has ' + file);
  }
  const readme = fs.readFileSync(path.join(out, 'package/README.md'), 'utf8');
  assert.doesNotMatch(readme, /\{\{/);
  assert.ok(readme.includes(manifest.name + '@' + version));
  assert.ok(readme.includes('sha256-' + crypto.createHash('sha256').update(bundle).digest('base64')));
  assert.ok(readme.includes('data-subschema-check-mode="gtm"'), 'README has the GTM snippet');
  // Copy-paste CDN tags: jsDelivr and unpkg, standalone and GTM mode, each pinned with integrity.
  const bundleSri = 'sha256-' + crypto.createHash('sha256').update(bundle).digest('base64');
  for (const base of ['https://cdn.jsdelivr.net/npm/', 'https://unpkg.com/']) {
    const src = base + manifest.name + '@' + version + '/dist/subschema-check.min.js';
    const tags = readme.split('<script src="' + src + '"').slice(1).map((rest) => rest.slice(0, rest.indexOf('</script>')));
    assert.equal(tags.length, 2, 'README has a standalone and a GTM tag for ' + base);
    for (const tag of tags) {
      assert.ok(tag.includes('integrity="' + bundleSri + '"'), 'CDN tag carries the integrity hash');
      assert.ok(tag.includes('crossorigin="anonymous"'), 'CDN tag sets crossorigin');
    }
    assert.equal(tags.filter((tag) => tag.includes('data-subschema-check-mode="gtm"')).length, 1, 'one CDN tag per host is in GTM mode');
  }
  const notes = fs.readFileSync(path.join(out, 'RELEASE_NOTES.md'), 'utf8');
  assert.ok(notes.includes('integrity="' + bundleSri + '" crossorigin="anonymous" referrerpolicy="no-referrer" async data-subschema-check-mode="gtm"'),
    'release notes have the GTM-mode tag with integrity');
  assert.ok(notes.includes('https://unpkg.com/' + manifest.name + '@' + version + '/dist/subschema-check.js'));

  const zipName = 'subschema-check-' + version + '.zip';
  const archive = fs.readFileSync(path.join(out, zipName));
  assert.equal(fs.readFileSync(path.join(out, zipName + '.sha256'), 'utf8'), sha256(archive) + '  ' + zipName + '\n');
  const entries = readZip(archive);
  const folder = 'subschema-check-' + version + '/';
  for (const file of ['subschema-check.js', 'subschema-check.js.sha256', 'LICENSE', 'DISCLAIMER.md', 'README.md', 'consent-config.js', 'consent.lock', 'fetch-subschema-check.sh']) {
    assert.ok(entries.has(folder + file), 'zip has ' + file);
  }
  assert.equal(entries.get(folder + 'subschema-check.js').toString('utf8'), bundle);
  assert.equal(entries.get(folder + 'consent.lock').toString('utf8'),
    'name=' + manifest.name + '\nversion=' + version + '\nfile=subschema-check.js\nsha256=' + sha256(bundle) + '\n');

  const sums = fs.readFileSync(path.join(out, 'SHA256SUMS'), 'utf8');
  assert.ok(sums.includes(sha256(bundle) + '  dist/subschema-check.js\n'));
  assert.ok(sums.includes(sha256(archive) + '  ' + zipName + '\n'));

  // The same input gives byte-identical output.
  const again = temporary(t, 'check-release-again-');
  await build({outDir: again, minify: false, report: () => {}});
  assert.deepEqual(fs.readFileSync(path.join(again, zipName)), archive);
});

test('a release tag must match the version being built', async (t) => {
  const out = temporary(t, 'check-tag-');
  await assert.rejects(build({outDir: out, minify: false, expectTag: TAG_PREFIX + '999.0.0', report: () => {}}), /does not match/);
  await build({outDir: out, minify: false, expectTag: TAG_PREFIX + manifest.version, report: () => {}});
});

test('a release build takes its version from the workflow, not package.json', async (t) => {
  const out = temporary(t, 'check-version-');
  await assert.rejects(build({outDir: out, minify: false, version: '1.2', report: () => {}}), /semver/);
  const result = await build({outDir: out, minify: false, version: '7.8.9', expectTag: TAG_PREFIX + '7.8.9', report: () => {}});
  assert.equal(result.manifest.version, '7.8.9');
  assert.equal(JSON.parse(fs.readFileSync(path.join(out, 'package/package.json'), 'utf8')).version, '7.8.9');
  assert.match(fs.readFileSync(path.join(out, 'dist/subschema-check.js'), 'utf8').split('\n')[0], / 7\.8\.9 \(CHECK by Subschema\)/);
  assert.ok(fs.existsSync(path.join(out, 'subschema-check-7.8.9.zip')));
  // The repository's package.json is left alone.
  assert.equal(JSON.parse(fs.readFileSync(path.join(projectDir, 'micro-consent-dropins/release/package.json'), 'utf8')).version, manifest.version);
});

test('the next version raises the highest released one', () => {
  const released = ['consent-v0.1.0', 'refs/tags/consent-v0.1.1', '0.1.1', 'consent-v0.10.0', '2.0.0-beta.1', 'v2026.12.01', 'not-a-version'];
  assert.equal(nextVersion(released, 'patch'), '0.10.1');
  assert.equal(nextVersion(released, 'minor'), '0.11.0');
  assert.equal(nextVersion(released, 'major'), '1.0.0');
  assert.equal(nextVersion(['0.9.9', '0.10.0'], 'patch'), '0.10.1');
  // Nothing released yet: the first version is the one in package.json.
  assert.equal(nextVersion([], 'patch', '0.1.0'), '0.1.0');
  assert.equal(nextVersion(['1.0.0-rc.1'], 'minor', '0.1.0'), '0.1.0');
  assert.throws(() => nextVersion(['0.1.0'], 'huge'), /patch, minor or major/);
  // npm prints a string for one version and an array for several.
  assert.deepEqual(npmVersions('"0.1.0"'), ['0.1.0']);
  assert.deepEqual(npmVersions('["0.1.0","0.1.1"]'), ['0.1.0', '0.1.1']);
  assert.deepEqual(npmVersions(''), []);
});

test('the version script prints the next version', async () => {
  const script = path.join(projectDir, 'scripts/check-release-version.cjs');
  const {stdout} = await execFile(process.execPath, [script, 'next', '--bump', 'minor', '--npm-json', '["0.1.0","0.1.3"]', 'consent-v0.1.0']);
  assert.equal(stdout.trim(), '0.2.0');
  await assert.rejects(execFile(process.execPath, [script, 'next', '--bump', 'sideways', 'consent-v0.1.0']), /patch, minor or major/);
});

test('the build stops when the core no longer declares the inlined stylesheet once', async (t) => {
  const fixture = temporary(t, 'check-fixture-');
  for (const relative of ['LICENSE', 'package.json', 'micro-consent-dropins']) {
    fs.cpSync(path.join(projectDir, relative), path.join(fixture, relative), {recursive: true});
  }
  const core = path.join(fixture, 'micro-consent-dropins/js/consent-ui.js');
  fs.writeFileSync(core, fs.readFileSync(core, 'utf8').replace(STYLE_DECLARATION, '  var microConsentStyles = undefined;'));
  await assert.rejects(build({projectDir: fixture, outDir: path.join(fixture, 'out'), minify: false, report: () => {}}), /exactly once/);
});

test('the minified release file keeps its license header and still starts', {skip: !terserInstalled() && 'the pinned Terser is not installed (npm ci --ignore-scripts)'}, async (t) => {
  const out = temporary(t, 'check-min-');
  await build({outDir: out, report: () => {}});
  const minified = fs.readFileSync(path.join(out, 'dist/subschema-check.min.js'), 'utf8');
  assert.match(minified, /^\/\*! @/);
  assert.match(minified, /SPDX-License-Identifier: AGPL-3\.0-only/);
  assert.match(minified, /no guarantee of compliance with any law: see DISCLAIMER\.md/);
  assert.ok(minified.length < fs.statSync(path.join(out, 'dist/subschema-check.js')).size);
  assert.equal(api(runBanner(minified)).getState().analytics, false);
  const minifiedSri = 'sha256-' + crypto.createHash('sha256').update(minified).digest('base64');
  const readme = fs.readFileSync(path.join(out, 'package/README.md'), 'utf8');
  assert.equal(readme.split('integrity="' + minifiedSri + '"').length - 1, 4, 'all four CDN tags carry the minified file\'s hash');
  const lock = readZip(fs.readFileSync(path.join(out, 'subschema-check-' + manifest.version + '.zip')))
    .get('subschema-check-' + manifest.version + '/consent.lock').toString('utf8');
  assert.match(lock, /^file=subschema-check\.min\.js$/m);
  assert.match(lock, new RegExp('^sha256=' + sha256(minified) + '$', 'm'));
});

test('the fetch script installs only a file that matches the lock and keeps the old copy when downloads fail',
  {skip: !['sh', 'curl', 'tar'].every(hasTool) && 'needs sh, curl and tar'}, async (t) => {
    const work = temporary(t, 'check-fetch-');
    const name = '@subschema-llc/check', version = '1.2.3', basename = 'check';
    const good = '/*! good */ window.SubschemaCheck = {};\n';
    const bad = '/*! changed */ window.SubschemaCheck = {};\n';
    fs.mkdirSync(path.join(work, 'tarball/package/dist'), {recursive: true});
    fs.writeFileSync(path.join(work, 'tarball/package/dist/subschema-check.min.js'), good);
    childProcess.execFileSync('tar', ['-czf', path.join(work, 'package.tgz'), '-C', path.join(work, 'tarball'), 'package']);
    const tarball = fs.readFileSync(path.join(work, 'package.tgz'));

    const routes = new Map();
    const hits = [];
    const server = http.createServer((request, response) => {
      hits.push(request.url);
      const body = routes.get(request.url);
      if (body === undefined) { response.writeHead(404); response.end(); return; }
      response.writeHead(200); response.end(body);
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    t.after(() => server.close());
    const base = 'http://127.0.0.1:' + server.address().port;
    const registryPath = '/registry/' + name + '/-/' + basename + '-' + version + '.tgz';
    const cdnPath = '/cdn/' + name + '@' + version + '/dist/subschema-check.min.js';

    const lock = path.join(work, 'consent.lock');
    fs.writeFileSync(lock, 'name=' + name + '\nversion=' + version + '\nfile=subschema-check.min.js\nsha256=' + sha256(good) + '\n');
    const dest = path.join(work, 'site/assets/subschema-check.min.js');
    const env = {PATH: process.env.PATH, HOME: work, NO_PROXY: '*', no_proxy: '*', SUBSCHEMA_CHECK_CURL_PROTO: '=http',
      SUBSCHEMA_CHECK_REGISTRY: base + '/registry', SUBSCHEMA_CHECK_CDN: base + '/cdn'};
    const run = async (extra = [], extraEnv = {}) => {
      try {
        const result = await execFile('sh', [fetchScript, '--lock', lock, '--dest', dest, ...extra], {env: {...env, ...extraEnv}});
        return {code: 0, stderr: result.stderr};
      } catch (error) {
        return {code: error.code, stderr: error.stderr};
      }
    };

    // From the npm registry tarball.
    routes.set(registryPath, tarball);
    let result = await run();
    assert.equal(result.code, 0, result.stderr);
    assert.equal(fs.readFileSync(dest, 'utf8'), good);
    assert.match(result.stderr, /from the npm registry/);

    // Already current: nothing is downloaded.
    hits.length = 0;
    result = await run();
    assert.equal(result.code, 0); assert.deepEqual(hits, []);

    // Registry down: jsDelivr's copy is used.
    fs.rmSync(dest);
    routes.delete(registryPath); routes.set(cdnPath, good);
    result = await run();
    assert.equal(result.code, 0, result.stderr);
    assert.match(result.stderr, /from jsDelivr/);

    // Every source gives a changed file: it is never written, the committed copy stays.
    fs.writeFileSync(dest, '/*! committed older copy */\n');
    routes.set(cdnPath, bad);
    routes.set('/mirror/' + version + '/subschema-check.min.js', bad);
    result = await run([], {SUBSCHEMA_CHECK_MIRROR: base + '/mirror'});
    assert.equal(result.code, 0);
    assert.match(result.stderr, /keeping the existing/);
    assert.equal(fs.readFileSync(dest, 'utf8'), '/*! committed older copy */\n');
    assert.ok(hits.includes('/mirror/' + version + '/subschema-check.min.js'));
    assert.equal((await run(['--strict'])).code, 1);

    // The optional mirror is the last source tried.
    routes.set('/mirror/' + version + '/subschema-check.min.js', good);
    result = await run([], {SUBSCHEMA_CHECK_MIRROR: base + '/mirror/'});
    assert.equal(result.code, 0, result.stderr);
    assert.match(result.stderr, /from the mirror/);

    // No copy to keep: the build fails.
    fs.rmSync(dest);
    routes.clear();
    assert.equal((await run()).code, 1);

    // A lock that could build a different URL or path is refused.
    fs.writeFileSync(lock, 'name=../evil\nversion=1.2.3\nsha256=' + sha256(good) + '\n');
    result = await run();
    assert.equal(result.code, 1); assert.match(result.stderr, /bad name/);
  });

test('the release workflow hands npm publish a file path, never a bare relative one', () => {
  // npm reads "release/x.tgz" as a GitHub owner/repo shorthand and tries to
  // clone it over SSH; that broke the first consent-v0.1.0 publish.
  const workflow = fs.readFileSync(path.join(projectDir, '.github/workflows/consent-release.yml'), 'utf8');
  const targets = [...workflow.matchAll(/npm publish "([^"]+)"/g)].map((match) => match[1]);
  assert.ok(targets.length >= 2, 'expected the dry run and the real publish');
  assert.match(workflow, /tarball="\.\/release\/\$TARBALL"/);
  for (const target of targets) {
    assert.ok(target.startsWith('./') || target.startsWith('$OUT/') || target === '$tarball', 'npm publish target ' + target);
  }
});

test('a manual run publishes only when "Publish to npm" is ticked, and picks its own version', () => {
  const workflow = fs.readFileSync(path.join(projectDir, '.github/workflows/consent-release.yml'), 'utf8');
  // The switch is off unless someone ticks it.
  assert.match(workflow, /workflow_dispatch:\n    inputs:\n      publish:\n(?:        .*\n)*?        type: boolean\n        default: false\n/);
  // One decision drives the build's tag check, the dry run and the publish job.
  assert.match(workflow, /RELEASE_TAG: \$\{\{ steps\.plan\.outputs\.release_tag \}\}/);
  assert.match(workflow, /name: Check the package would publish\n        if: \$\{\{ steps\.plan\.outputs\.release_tag == '' \}\}/);
  assert.match(workflow, /  publish:\n    if: \$\{\{ needs\.build\.outputs\.release_tag != '' \}\}/);
  // A ticked run refuses a version that is already tagged or on npm, and
  // tags before it publishes, so a refused tag leaves nothing on npm.
  assert.match(workflow, /PUBLISH_INPUT: \$\{\{ github\.event_name == 'workflow_dispatch' && inputs\.publish && 'true' \|\| 'false' \}\}/);
  // It picks the next version from the tags and npm, builds that version and
  // refuses a commit that is already released.
  assert.match(workflow, /      bump:\n(?:        .*\n)*?        type: choice\n        options: \[patch, minor, major\]\n        default: patch\n/);
  assert.match(workflow, /node scripts\/check-release-version\.cjs next --bump "\$BUMP"/);
  assert.match(workflow, /--version "\$RELEASE_VERSION" --expect-tag "\$RELEASE_TAG"/);
  assert.match(workflow, /title=Already released/);
  assert.doesNotMatch(workflow, /Bump the version in/);
  // A missing tag must read as missing: git/ref answers a 404 body, which an
  // earlier version read as an existing tag and stopped the 0.2.0 release.
  assert.doesNotMatch(workflow, /git\/ref\/tags\//);
  assert.match(workflow, /matching-refs\/tags\/\$RELEASE_TAG" \\\n\s+--jq '\.\[\] \| select\(\.ref == "refs\/tags\/" \+ env\.RELEASE_TAG\) \| \.object\.sha'/);
  // It publishes from the publishing branch in config/release.yaml (master),
  // like Aggregate's releases, or the default branch.
  assert.match(workflow, /config\/release\.yaml\)"\n\s+if \[ "\$GITHUB_REF" != "refs\/heads\/\$\{publishing_branch:-master\}" \] && \[ "\$GITHUB_REF" != "refs\/heads\/\$DEFAULT_BRANCH" \]/);
  // Publishing runs one at a time, so two runs never pick the same version.
  assert.match(workflow, /&& 'consent-release-publish' \|\|/);
  assert.ok(workflow.indexOf('name: Create the release tag (manual runs)') < workflow.indexOf('name: Publish to npm'));
});
