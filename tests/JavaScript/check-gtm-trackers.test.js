'use strict';

// CHECK by Subschema: micro-consent-dropins/tools/gtm-trackers.cjs, which turns a
// GTM container export into tracker rows. The fixtures are made up: a sample
// container (GTM-SAMPLE1) and a small vendor list, no client data.

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const tool = require('../../micro-consent-dropins/tools/gtm-trackers.cjs');

const fixtures = path.join(__dirname, 'fixtures');
const exportFile = path.join(fixtures, 'check-gtm-export.json');
const vendorFile = path.join(fixtures, 'check-vendors.json');
const realVendorFile = path.join(__dirname, '../../micro-consent-dropins/vendors.json');
const exported = () => JSON.parse(fs.readFileSync(exportFile, 'utf8'));

function run(args) {
  let stdout = '', stderr = '';
  const code = tool.main(args, {stdout: {write: text => { stdout += text; }}, stderr: {write: text => { stderr += text; }}, stdin: 0});
  return {code, stdout, stderr};
}

function build(options) {
  return tool.buildRows(tool.readContainer(exported()), tool.loadVendors(vendorFile), options);
}

function rowsOf(result) {
  return result.rows.map(row => row.name + '|' + row.category);
}

test('matches tag types, Google tag IDs, constants, HTML and custom template code', () => {
  const result = build();
  assert.equal(result.checkTag, 'CHECK by Subschema');
  assert.deepEqual(result.categories, ['analytics', 'functional', 'marketing']);
  assert.deepEqual(rowsOf(result), [
    'Google Tag Manager|necessary',
    'Google Analytics 4|analytics',
    'Microsoft Clarity|analytics',
    'Google Ads|marketing',
    'Google Analytics 4|marketing',
    'LinkedIn Insight Tag|marketing',
    'Microsoft Advertising|marketing',
    'TikTok Pixel|marketing'
  ]);
  const ads = result.rows.find(row => row.name === 'Google Ads');
  assert.deepEqual(ads.tags, ['Google tag - Ads', 'Conversion Linker']);
});

test('keeps the rows already typed in the CHECK tag and does not add them again', () => {
  const result = build();
  assert.deepEqual(result.kept, [{name: 'Meta Pixel', category: 'marketing'}]);
  assert.ok(!result.rows.some(row => row.name === 'Meta Pixel'));
});

test('lists what it cannot match for review instead of guessing', () => {
  const review = build().review.map(item => item.tag + ': ' + item.reason);
  assert.deepEqual(review, [
    'TikTok + Pinterest: matched pinterest-tag by Custom HTML code, which is not in the vendor list',
    'dataLayer helper: Custom HTML with no known script or pixel address',
    'Mystery vendor: custom template Mystery loads no known script or pixel address',
    'GT tag: Google tag ID GT-ABCDEF is not a G-, AW- or DC- ID',
    'Runs Bing first: Custom HTML with no known script or pixel address'
  ]);
});

test('skips paused tags and tags with no trigger, but not tags run by a sequence', () => {
  const result = build();
  assert.deepEqual(result.skipped, [
    {tag: 'Hotjar', reason: 'paused'},
    {tag: 'Old unused tag', reason: 'no firing trigger'}
  ]);
  assert.ok(result.rows.some(row => row.tags.includes('Sequenced Bing')));
});

test('reads template code only, not field help that names other vendors', () => {
  const container = tool.readContainer(exported());
  const clarity = container.tags.find(tag => tag.name === 'Clarity');
  assert.deepEqual(tool.matchTag(clarity, container).vendors, ['microsoft-clarity']);
});

test('a tag\'s consent settings set its category, strictest type first', () => {
  assert.equal(tool.consentCategory({consentSettings: {consentStatus: 'needed', consentType: {type: 'list', list: [
    {type: 'template', value: 'analytics_storage'}, {type: 'template', value: 'ad_user_data'}]}}}), 'marketing');
  assert.equal(tool.consentCategory({consentSettings: {consentStatus: 'notNeeded'}}), null);
  assert.equal(tool.consentCategory({}), null);
});

test('a Google tag whose ID is a non-constant variable goes to review', () => {
  const container = tool.readContainer({containerVersion: {tag: [], variable: [{name: 'Lookup', type: 'smm', parameter: []}]}});
  const match = tool.matchTag({type: 'googtag', parameter: [{type: 'template', key: 'tagId', value: '{{Lookup}}'}]}, container);
  assert.deepEqual(match.vendors, []);
  assert.match(match.reason, /variable this script can't read/);
});

test('categories the banner does not have go to review unless mapped', () => {
  const data = exported();
  const check = data.containerVersion.tag.find(tag => tag.name === 'CHECK by Subschema');
  check.parameter.find(item => item.key === 'categories').value = 'analytics, advertising';
  const vendors = tool.loadVendors(vendorFile);
  const plain = tool.buildRows(tool.readContainer(data), vendors);
  assert.ok(!plain.rows.some(row => row.category === 'marketing'));
  assert.ok(plain.review.some(item => /category marketing is not one of this banner's categories/.test(item.reason)));
  const mapped = tool.buildRows(tool.readContainer(data), vendors, {categoryMap: {marketing: 'advertising'}});
  assert.ok(mapped.rows.some(row => row.name === 'Google Ads' && row.category === 'advertising'));
  assert.ok(!mapped.review.some(item => /not one of this banner's categories/.test(item.reason)));
});

test('--no-gtm leaves out the container itself', () => {
  assert.ok(!rowsOf(build({includeGtm: false})).includes('Google Tag Manager|necessary'));
});

test('caps the rows at what the banner takes, counting kept rows', () => {
  const data = exported();
  const check = data.containerVersion.tag.find(tag => tag.name === 'CHECK by Subschema');
  const table = check.parameter.find(item => item.key === 'trackers');
  for (let i = 0; i < 95; i++) {
    table.list.push({type: 'map', map: [{type: 'template', key: 'name', value: 'Typed ' + i}, {type: 'template', key: 'category', value: 'functional'}]});
  }
  const result = tool.buildRows(tool.readContainer(data), tool.loadVendors(vendorFile));
  assert.equal(result.kept.length + result.rows.length, 100);
  assert.equal(result.review.filter(item => /at most 100/.test(item.reason)).length, 4);
});

test('--format page prints vendor rows the banner accepts', () => {
  const out = run([exportFile, '--format', 'page']);
  assert.equal(out.code, 0, out.stderr);
  const rows = JSON.parse(out.stdout);
  assert.deepEqual(rows.slice(0, 2), [{vendor: 'google-tag-manager'}, {vendor: 'google-analytics'}]);
  assert.ok(rows.some(row => row.vendor === 'google-analytics' && row.category === 'marketing'),
    'a category other than the vendor\'s default is written out');

  // The banner's own validator, with its built-in copy of the vendor list,
  // takes them as the trackers setting.
  const source = fs.readFileSync(path.join(__dirname, '../../micro-consent-dropins/js/consent-ui.js'), 'utf8');
  const between = (from, to) => {
    const start = source.indexOf(from);
    assert.notEqual(start, -1, from + ' is in consent-ui.js');
    return source.slice(start, source.indexOf(to, start) + to.length);
  };
  const fn = name => between('  function ' + name + '(', '\n  }\n');
  const sandbox = {rows};
  vm.runInNewContext([
    'var why = "";',
    'function fail(reason) { why = reason; return false; }',
    'var absent = {};',
    'function record(value) { return value !== null && typeof value === "object" && !Array.isArray(value); }',
    'function names(value) { return Object.keys(value); }',
    'function own(value, key) { return Object.prototype.hasOwnProperty.call(value, key) ? value[key] : absent; }',
    between('  var reserved = ', ';\n'),
    between('  var builtInVendors = ', '// END built-in vendors'),
    between('  var trackerKeys = ', ';\n'),
    fn('boundedText'), fn('policyUrl'), fn('builtInVendor'), fn('validTrackers'),
    'result = validTrackers(rows) ? "ok" : why;',
    'known = rows.every(function (row) { return builtInVendor(row.vendor) !== null; });'
  ].join('\n'), sandbox);
  assert.equal(sandbox.result, 'ok');
  assert.equal(sandbox.known, true, 'every vendor id is one the banner knows');
});

test('every vendor the matching rules name is in vendors.json, or is known to be missing', () => {
  const listed = tool.loadVendors(realVendorFile);
  const named = new Set(Object.values(tool.TAG_TYPES).concat(tool.CODE_SIGNATURES.map(([, id]) => id)));
  const missing = [...named].filter(id => !listed.has(id)).sort();
  // These are matched but not yet in the vendor list, so their tags go to
  // "Needs you". Adding one to vendors.json moves it out of this list.
  assert.deepEqual(missing, ['amplitude', 'crazy-egg', 'criteo', 'google-floodlight', 'google-optimize', 'heap', 'hotjar',
    'intercom', 'klaviyo', 'matomo', 'mixpanel', 'mouseflow', 'outbrain', 'plausible', 'quantcast', 'reddit-pixel', 'segment', 'taboola']);
});

test('without a vendor column, rows give the vendor\'s name and category', () => {
  assert.deepEqual(tool.trackerRows(build().rows, ['name', 'category']).slice(0, 2),
    [{name: 'Google Tag Manager', category: 'necessary'}, {name: 'Google Analytics 4', category: 'analytics'}]);
});

test('--format json reports rows, review and skipped tags', () => {
  const out = run([exportFile, '--vendors', vendorFile, '--format', 'json']);
  assert.equal(out.code, 0, out.stderr);
  const data = JSON.parse(out.stdout);
  assert.equal(data.checkTag, 'CHECK by Subschema');
  assert.equal(data.trackers.length, 8);
  assert.equal(data.review.length, 5);
  assert.deepEqual(data.templateColumns, ['name', 'category']);
  assert.equal(data.skipped.length, 2);
});

test('the text report names what needs a person', () => {
  const out = run([exportFile, '--vendors', vendorFile]);
  assert.equal(out.code, 0, out.stderr);
  assert.match(out.stdout, /CHECK tag: CHECK by Subschema in GTM-SAMPLE1/);
  assert.match(out.stdout, /Needs you: not added/);
  assert.match(out.stdout, /Scripts the site loads outside GTM are not in the export/);
});

test('--write-container fills only the CHECK tag\'s table, kept rows first', t => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'check-gtm-'));
  t.after(() => fs.rmSync(dir, {recursive: true, force: true}));
  const target = path.join(dir, 'filled.json');
  const out = run([exportFile, '--vendors', vendorFile, '--format', 'page', '--write-container', target]);
  assert.equal(out.code, 0, out.stderr);
  assert.match(out.stderr, /Import Container > Merge/);
  const before = exported(), after = JSON.parse(fs.readFileSync(target, 'utf8'));
  const changed = after.containerVersion.tag.filter((tag, i) => JSON.stringify(tag) !== JSON.stringify(before.containerVersion.tag[i]));
  assert.deepEqual(changed.map(tag => tag.name), ['CHECK by Subschema']);
  const table = changed[0].parameter.find(item => item.key === 'trackers');
  const rows = table.list.map(item => Object.fromEntries(item.map.map(entry => [entry.key, entry.value])));
  assert.deepEqual(rows[0], {name: 'Meta Pixel', category: 'marketing'});
  assert.deepEqual(rows[1], {name: 'Google Tag Manager', category: 'necessary'});
  assert.equal(rows.length, 9);
  assert.ok(table.list.every(item => item.type === 'map' && item.map.every(entry => entry.type === 'template')));
});

test('--write-container uses the vendor column when the CHECK template has one', () => {
  const data = exported();
  const template = data.containerVersion.customTemplate.find(item => item.templateId === '10');
  const fields = [{type: 'GROUP', name: 'declarationGroup', subParams: [{type: 'SIMPLE_TABLE', name: 'trackers',
    simpleTableColumns: [{name: 'vendor'}, {name: 'name'}, {name: 'category'}, {name: 'url'}]}]}];
  template.templateData = template.templateData.replace(/___TEMPLATE_PARAMETERS___\n[^\n]*\n/, '___TEMPLATE_PARAMETERS___\n' + JSON.stringify(fields) + '\n');
  const check = data.containerVersion.tag.find(tag => tag.name === 'CHECK by Subschema');
  check.parameter.find(item => item.key === 'trackers').list.push({type: 'map', map: [
    {type: 'template', key: 'vendor', value: 'none'}, {type: 'template', key: 'name', value: 'Chat widget'},
    {type: 'template', key: 'category', value: 'functional'}, {type: 'template', key: 'url', value: ''}]});
  const result = tool.buildRows(tool.readContainer(data), tool.loadVendors(vendorFile));
  assert.deepEqual(result.columns, ['vendor', 'name', 'category', 'url']);
  assert.ok(result.kept.every(row => row.vendor !== 'none'), '"none" is no vendor id');
  const filled = tool.fillContainer(data, result);
  const table = filled.containerVersion.tag.find(tag => tag.name === 'CHECK by Subschema').parameter.find(item => item.key === 'trackers');
  const rows = table.list.map(item => Object.fromEntries(item.map.map(entry => [entry.key, entry.value])));
  assert.deepEqual(rows[0], {name: 'Meta Pixel', category: 'marketing'}, 'a typed row is written back as it was');
  assert.deepEqual(rows[1], {vendor: 'none', name: 'Chat widget', category: 'functional', url: ''}, 'a "none" vendor row is kept as typed');
  assert.deepEqual(rows[2], {vendor: 'google-tag-manager', name: '', category: '', url: ''}, 'blank name, category and link use the vendor\'s');
  assert.ok(rows.some(row => row.vendor === 'google-analytics' && row.category === 'marketing'), 'a category other than the vendor\'s is typed');
  assert.ok(rows.some(row => row.vendor === 'google-analytics' && row.category === ''));
});

test('a typed row with a vendor id keeps that vendor out of the new rows', () => {
  const data = exported();
  const check = data.containerVersion.tag.find(tag => tag.name === 'CHECK by Subschema');
  check.parameter.find(item => item.key === 'trackers').list.push({type: 'map', map: [
    {type: 'template', key: 'vendor', value: 'google-ads'}, {type: 'template', key: 'name', value: ''}, {type: 'template', key: 'category', value: ''}]});
  const result = tool.buildRows(tool.readContainer(data), tool.loadVendors(vendorFile));
  assert.ok(!result.rows.some(row => row.vendor === 'google-ads'));
  assert.deepEqual(result.kept[1], {vendor: 'google-ads'});
});

test('--write-container needs exactly one CHECK tag', () => {
  const data = exported();
  data.containerVersion.tag.push({...data.containerVersion.tag[0], tagId: '99', name: 'CHECK copy'});
  const result = tool.buildRows(tool.readContainer(data), tool.loadVendors(vendorFile));
  assert.equal(result.checkTag, null);
  assert.throws(() => tool.fillContainer(data, result), /more than one CHECK by Subschema tag/);
  const named = tool.buildRows(tool.readContainer(data), tool.loadVendors(vendorFile), {checkTag: 'CHECK copy'});
  assert.equal(named.checkTag, 'CHECK copy');
});

test('rejects files that are not container exports and bad options', () => {
  assert.throws(() => tool.readContainer({hello: 'world'}), /not a GTM container export/);
  assert.equal(run([]).code, 2);
  assert.equal(run([exportFile, '--format', 'csv']).code, 2);
  assert.equal(run([exportFile, '--category', 'Bad']).code, 2);
  assert.equal(run([vendorFile, '--vendors', vendorFile]).code, 1);
  assert.equal(run([exportFile, '--vendors', exportFile]).code, 1);
});

test('accepts a Tag Manager API containerVersion as well as an export', () => {
  const version = exported().containerVersion;
  const container = tool.readContainer(version);
  assert.equal(container.publicId, 'GTM-SAMPLE1');
  assert.equal(container.tags.length, version.tag.length);
});
