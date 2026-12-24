#!/usr/bin/env node
'use strict';

// SPDX-License-Identifier: AGPL-3.0-only
//
// Checks micro-consent-dropins/vendors.json, CHECK by Subschema's built-in
// tracker vendors, and copies it into the block of js/consent-ui.js that holds
// the banner's copy, so the drop-in stays one file with nothing to fetch. Does
// the same for tracker-rules.json, the addresses and cookie names the tracker
// check recognises vendors by, and js/tracker-check.js. Then copies the tracker
// check's switch from js/consent-ui.js into public/consent.js, and the vendors
// into ConsentTrackerVendors.php, so CHECK and Aggregate's hosted banner know
// the same vendors and turn the same check on the same way.
//
// Usage: node scripts/sync-check-vendors.cjs [--check]
//   --check  change nothing; exit 1 when a list breaks a rule or a script's
//            copy differs from it (the tests run this)

const fs = require('node:fs');
const path = require('node:path');

const SOURCE_DIR = 'micro-consent-dropins';
const BEGIN = '  // BEGIN built-in vendors: generated from vendors.json by scripts/sync-check-vendors.cjs. Edit vendors.json, not this block.';
const END = '  // END built-in vendors';
const RULES_BEGIN = '  // BEGIN tracker rules: generated from tracker-rules.json by scripts/sync-check-vendors.cjs. Edit tracker-rules.json, not this block.';
const RULES_END = '  // END tracker rules';
const SWITCH_BEGIN = '  // BEGIN tracker check switch';
const SWITCH_END = '  // END tracker check switch';
const HOSTED_BANNER = 'public/consent.js';
const HOSTED_VENDORS = 'src/Entities/ConsentManager/ConsentTrackerVendors.php';
const RULE_KEYS = ['id', 'name', 'hosts', 'cookies', 'storage', 'cookiesFrom'];
// A host (or * for any host, or a host ending in .* for country domains), an
// optional path start and one optional parameter start.
const ADDRESS = /^(\*(?=\/)|[a-z0-9-]+(\.[a-z0-9-]+)*\.([a-z0-9-]+|\*))(\/[A-Za-z0-9._~\/-]*)?(\?[a-z]+=[A-Za-z0-9-]+)?$/;
const ID = /^[a-z0-9][a-z0-9-]{0,63}$/;
const CATEGORY = /^[a-z][a-z0-9_-]{0,31}$/;
const KEYS = ['id', 'name', 'provider', 'category', 'policyUrl', 'policyKind', 'checked'];
const RESERVED = ['none', 'gpc', 'constructor', 'prototype', '__proto__'];

function bytes(text) { return Buffer.byteLength(text, 'utf8'); }

// The rules the banner applies to a trackers row, so a vendor can never fill
// in a value the banner would reject.
function validate(list) {
  const problems = [];
  if (!list || typeof list !== 'object' || Array.isArray(list)) return ['vendors.json must hold an object'];
  if (list.version !== 1) problems.push('version must be 1');
  if (!Array.isArray(list.vendors) || list.vendors.length === 0) return problems.concat('vendors must be a non-empty list');
  const seen = new Set();
  list.vendors.forEach((vendor, index) => {
    const at = 'vendors[' + index + ']';
    if (!vendor || typeof vendor !== 'object' || Array.isArray(vendor)) { problems.push(at + ' must be an object'); return; }
    const extra = Object.keys(vendor).filter((key) => !KEYS.includes(key));
    if (extra.length) problems.push(at + ' has unknown keys: ' + extra.join(', '));
    const missing = KEYS.filter((key) => typeof vendor[key] !== 'string' || vendor[key].trim() === '');
    if (missing.length) { problems.push(at + ' needs ' + missing.join(', ')); return; }
    if (!ID.test(vendor.id)) problems.push(at + ' id must be 1 to 64 of a-z, 0-9 and -, starting with a letter or digit');
    if (seen.has(vendor.id)) problems.push(at + ' id ' + vendor.id + ' is used twice');
    seen.add(vendor.id);
    for (const key of ['name', 'provider']) {
      if (bytes(vendor[key]) > 120 || /[\u0000-\u001f\u007f-\u009f]/.test(vendor[key])) problems.push(at + ' ' + key + ' must be plain text up to 120 bytes');
    }
    if (!CATEGORY.test(vendor.category) || RESERVED.includes(vendor.category)) problems.push(at + ' category must be a lowercase category name');
    let url = null;
    try { url = new URL(vendor.policyUrl); } catch (error) { /* reported below */ }
    if (!url || url.protocol !== 'https:' || url.username || url.password || /\s/.test(vendor.policyUrl) || bytes(vendor.policyUrl) > 2048) {
      problems.push(at + ' policyUrl must be an https:// address');
    } else if (url.search) {
      problems.push(at + ' policyUrl must not carry a query string');
    }
    if (!['cookies', 'privacy'].includes(vendor.policyKind)) problems.push(at + ' policyKind must be cookies or privacy');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(vendor.checked)) problems.push(at + ' checked must be a YYYY-MM-DD date');
  });
  return problems;
}

// What the banner needs: name, default category and policy link, by id.
function block(list) {
  const lines = list.vendors.map((vendor, index) => '    ' + JSON.stringify(vendor.id) + ': '
    + JSON.stringify({name: vendor.name, category: vendor.category, policyUrl: vendor.policyUrl})
    + (index === list.vendors.length - 1 ? '' : ','));
  return [BEGIN, '  var builtInVendors = {', ...lines, '  };', END].join('\n');
}

// tracker-rules.json: every built-in vendor has a rule under the same id and
// name, and no rule reaches so far that it would hide an unlisted tracker.
function validateRules(rules, vendors) {
  if (!rules || typeof rules !== 'object' || Array.isArray(rules)) return ['tracker-rules.json must hold an object'];
  const problems = [];
  if (rules.version !== 1) problems.push('tracker-rules.json version must be 1');
  if (!Array.isArray(rules.vendors)) return problems.concat('tracker-rules.json vendors must be a list');
  const seen = new Set();
  rules.vendors.forEach((rule, index) => {
    const at = 'tracker-rules.json vendors[' + index + ']' + (rule && rule.id ? ' (' + rule.id + ')' : '');
    if (!rule || typeof rule !== 'object' || Object.keys(rule).sort().join() !== [...RULE_KEYS].sort().join()) { problems.push(at + ' needs exactly ' + RULE_KEYS.join(', ')); return; }
    if (!ID.test(rule.id) || seen.has(rule.id)) problems.push(at + ' needs an id of its own');
    seen.add(rule.id);
    if (typeof rule.name !== 'string' || !rule.name.trim()) problems.push(at + ' needs a name');
    if (!Array.isArray(rule.hosts) || !rule.hosts.length || rule.hosts.some((host) => !ADDRESS.test(host))) problems.push(at + ' has an address that is not host/path?name=start');
    for (const key of ['cookies', 'storage']) {
      if (!Array.isArray(rule[key]) || rule[key].some((name) => typeof name !== 'string' || /\s/.test(name) || name.replace(/\*/g, '').length < 3)) problems.push(at + ' ' + key + ' need at least three fixed characters each');
    }
    if (!['vendor', 'unverified'].includes(rule.cookiesFrom)) problems.push(at + ' cookiesFrom must be vendor or unverified');
  });
  vendors.forEach((vendor) => {
    const rule = rules.vendors.find((item) => item && item.id === vendor.id);
    if (!rule || rule.name !== vendor.name) problems.push('tracker-rules.json needs a rule for ' + vendor.id + ' named ' + vendor.name);
  });
  return problems;
}

// The same three values as a PHP constant, for the hosted banner's settings.
function vendorsClass(list) {
  const text = (value) => "'" + value.replace(/[\\']/g, '\\$&') + "'";
  // Lines stay under 100 characters.
  const wrapped = (value) => value.length <= 75 ? text(value) : text(value.slice(0, 70)) + '\n                .' + text(value.slice(70));
  return ['<?php', '', 'declare(strict_types=1);', '', 'namespace App\\Entities\\ConsentManager;', '', '/**',
    ' * The tracker vendors a consent_manager.trackers row can name by ID. Generated',
    ' * from micro-consent-dropins/vendors.json, which CHECK by Subschema shares, by',
    ' * scripts/sync-check-vendors.cjs. Edit vendors.json, not this file.', ' */', 'final class ConsentTrackerVendors', '{',
    '    /** @var array<string, array{name: string, category: string, url: string}> */', '    public const VENDORS = [',
    ...list.vendors.flatMap((vendor) => ['        ' + text(vendor.id) + ' => [', '            \'name\' => ' + text(vendor.name) + ',',
      '            \'category\' => ' + text(vendor.category) + ',', '            \'url\' => ' + wrapped(vendor.policyUrl) + ',', '        ],']),
    '    ];', '}', ''].join('\n');
}

function rulesBlock(rules) {
  const lines = rules.vendors.map((rule, index) => '    ' + JSON.stringify(rule.id) + ': '
    + JSON.stringify({name: rule.name, hosts: rule.hosts, cookies: rule.cookies, storage: rule.storage})
    + (index === rules.vendors.length - 1 ? '' : ','));
  return [RULES_BEGIN, '  var vendorRules = {', ...lines, '  };', RULES_END].join('\n');
}

function sync({projectDir = path.resolve(__dirname, '..'), check = false} = {}) {
  const read = (name) => JSON.parse(fs.readFileSync(path.join(projectDir, SOURCE_DIR, name), 'utf8'));
  const list = read('vendors.json');
  let problems = validate(list);
  if (problems.length) return {ok: false, problems};
  const rules = read('tracker-rules.json');
  problems = validateRules(rules, list.vendors);
  if (problems.length) return {ok: false, problems};
  const copies = [
    {source: 'vendors.json', script: 'js/consent-ui.js', what: 'built-in vendors', begin: BEGIN, end: END, text: block(list)},
    {source: 'tracker-rules.json', script: 'js/tracker-check.js', what: 'tracker rules', begin: RULES_BEGIN, end: RULES_END, text: rulesBlock(rules)}
  ];
  const writes = [];
  for (const copy of copies) {
    const scriptPath = path.join(projectDir, SOURCE_DIR, copy.script);
    const script = fs.readFileSync(scriptPath, 'utf8');
    const start = script.indexOf(copy.begin), end = script.indexOf(copy.end);
    if (start === -1 || end === -1 || end < start || script.indexOf(copy.begin, start + 1) !== -1) {
      return {ok: false, problems: [copy.script + ' must hold the ' + copy.what + ' block exactly once']};
    }
    const updated = script.slice(0, start) + copy.text + script.slice(end + copy.end.length);
    if (updated === script) continue;
    if (check) problems.push(copy.script + ' holds an older copy of ' + copy.source + '; run node scripts/sync-check-vendors.cjs');
    writes.push([scriptPath, updated]);
  }
  const consentUi = path.join(projectDir, SOURCE_DIR, 'js/consent-ui.js'), hostedPath = path.join(projectDir, HOSTED_BANNER);
  const pending = writes.find(([scriptPath]) => scriptPath === consentUi);
  const between = (script) => {
    const start = script.indexOf(SWITCH_BEGIN), end = script.indexOf(SWITCH_END);
    return start === -1 || end < start || script.indexOf(SWITCH_BEGIN, start + 1) !== -1 ? null : {start, end: end + SWITCH_END.length};
  };
  const banner = pending ? pending[1] : fs.readFileSync(consentUi, 'utf8'), hosted = fs.readFileSync(hostedPath, 'utf8');
  const from = between(banner), to = between(hosted);
  if (!from || !to) return {ok: false, problems: ['js/consent-ui.js and ' + HOSTED_BANNER + ' must each hold the tracker check switch exactly once']};
  const synced = hosted.slice(0, to.start) + banner.slice(from.start, from.end) + hosted.slice(to.end);
  if (synced !== hosted) {
    if (check) problems.push(HOSTED_BANNER + ' holds an older copy of the tracker check switch; run node scripts/sync-check-vendors.cjs');
    writes.push([hostedPath, synced]);
  }
  const vendorsPath = path.join(projectDir, HOSTED_VENDORS), vendorsText = vendorsClass(list);
  if (!fs.existsSync(vendorsPath) || fs.readFileSync(vendorsPath, 'utf8') !== vendorsText) {
    if (check) problems.push(HOSTED_VENDORS + ' holds an older copy of vendors.json; run node scripts/sync-check-vendors.cjs');
    writes.push([vendorsPath, vendorsText]);
  }
  if (problems.length) return {ok: false, problems};
  writes.forEach(([scriptPath, updated]) => fs.writeFileSync(scriptPath, updated));
  return {ok: true, changed: writes.length > 0, problems: []};
}

if (require.main === module) {
  const args = process.argv.slice(2);
  if (args.some((arg) => arg !== '--check')) {
    console.error('Usage: node scripts/sync-check-vendors.cjs [--check]');
    process.exit(2);
  }
  const result = sync({check: args.includes('--check')});
  if (!result.ok) {
    result.problems.forEach((problem) => console.error(problem));
    process.exitCode = 1;
  } else {
    console.log(result.changed ? 'Copied the vendor lists and the tracker check switch into the scripts.' : 'The scripts already match.');
  }
}

module.exports = {sync, validate, block, BEGIN, END, validateRules, rulesBlock, RULES_BEGIN, RULES_END};
