#!/usr/bin/env node
'use strict';

// SPDX-License-Identifier: AGPL-3.0-only
//
// Checks micro-consent-dropins/vendors.json, CHECK by Subschema's built-in
// tracker vendors, and copies it into the block of js/consent-ui.js that holds
// the banner's copy, so the drop-in stays one file with nothing to fetch.
//
// Usage: node scripts/sync-check-vendors.cjs [--check]
//   --check  change nothing; exit 1 when the list breaks a rule or the
//            banner's copy differs from vendors.json (the tests run this)

const fs = require('node:fs');
const path = require('node:path');

const SOURCE_DIR = 'micro-consent-dropins';
const BEGIN = '  // BEGIN built-in vendors: generated from vendors.json by scripts/sync-check-vendors.cjs. Edit vendors.json, not this block.';
const END = '  // END built-in vendors';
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

function sync({projectDir = path.resolve(__dirname, '..'), check = false} = {}) {
  const listPath = path.join(projectDir, SOURCE_DIR, 'vendors.json');
  const corePath = path.join(projectDir, SOURCE_DIR, 'js', 'consent-ui.js');
  const list = JSON.parse(fs.readFileSync(listPath, 'utf8'));
  const problems = validate(list);
  if (problems.length) return {ok: false, problems};
  const core = fs.readFileSync(corePath, 'utf8');
  const start = core.indexOf(BEGIN), end = core.indexOf(END);
  if (start === -1 || end === -1 || end < start || core.indexOf(BEGIN, start + 1) !== -1) {
    return {ok: false, problems: ['js/consent-ui.js must hold the built-in vendors block exactly once']};
  }
  const updated = core.slice(0, start) + block(list) + core.slice(end + END.length);
  if (updated === core) return {ok: true, changed: false, problems: []};
  if (check) return {ok: false, problems: ['js/consent-ui.js holds an older copy of vendors.json; run node scripts/sync-check-vendors.cjs']};
  fs.writeFileSync(corePath, updated);
  return {ok: true, changed: true, problems: []};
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
    console.log(result.changed ? 'Copied vendors.json into js/consent-ui.js.' : 'js/consent-ui.js already matches vendors.json.');
  }
}

module.exports = {sync, validate, block, BEGIN, END};
