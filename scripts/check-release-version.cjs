#!/usr/bin/env node
'use strict';

// SPDX-License-Identifier: AGPL-3.0-only
//
// Chooses the next CHECK by Subschema version, the way scripts/release-version.py
// chooses Aggregate's: from what is already released, never from a number
// someone has to bump by hand. CHECK uses semver (npm needs it), so the choice
// is which part to raise:
//
//   node scripts/check-release-version.cjs next --bump patch [--npm-json JSON] [TAG_OR_VERSION...]
//
// Pass every consent-v* tag (or bare version) and, with --npm-json, the output
// of `npm view <name> versions --json`. The next version raises the highest
// stable one found: patch 0.1.0 -> 0.1.1, minor -> 0.2.0, major -> 1.0.0.
// Pre-release versions (1.0.0-beta.1) are ignored. With nothing released yet,
// the version in micro-consent-dropins/release/package.json is the first one.

const fs = require('node:fs');
const path = require('node:path');

const TAG_PREFIX = 'consent-v';
const STABLE = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/;
const BUMPS = ['patch', 'minor', 'major'];

function stableVersions(values) {
  const found = [];
  for (const value of values) {
    const version = String(value).trim().replace(/^refs\/tags\//, '').replace(new RegExp('^' + TAG_PREFIX), '');
    const match = STABLE.exec(version);
    if (match) found.push(match.slice(1, 4).map(Number));
  }
  return found;
}

function compare(a, b) {
  return a[0] - b[0] || a[1] - b[1] || a[2] - b[2];
}

// The next version after the highest stable one in `released`, or `first` when
// nothing stable has been released.
function nextVersion(released, bump = 'patch', first = null) {
  if (!BUMPS.includes(bump)) throw new Error('Bump must be patch, minor or major, not ' + bump + '.');
  const versions = stableVersions(released).sort(compare);
  if (versions.length === 0) {
    if (first === null || !STABLE.test(first)) throw new Error('Nothing is released yet and there is no first version to use.');
    return first;
  }
  const [major, minor, patch] = versions[versions.length - 1];
  if (bump === 'major') return (major + 1) + '.0.0';
  if (bump === 'minor') return major + '.' + (minor + 1) + '.0';
  return major + '.' + minor + '.' + (patch + 1);
}

// `npm view <name> versions --json` prints a string for one version and an
// array for several.
function npmVersions(json) {
  if (json === undefined || json.trim() === '') return [];
  const parsed = JSON.parse(json);
  if (typeof parsed === 'string') return [parsed];
  if (Array.isArray(parsed)) return parsed;
  throw new Error('Unexpected npm versions output.');
}

if (require.main === module) {
  const args = process.argv.slice(2);
  const usage = 'Usage: node scripts/check-release-version.cjs next --bump patch|minor|major [--npm-json JSON] [TAG_OR_VERSION...]';
  if (args[0] !== 'next') {
    console.error(usage);
    process.exit(2);
  }
  let bump = 'patch';
  let npmJson;
  const released = [];
  for (let i = 1; i < args.length; i++) {
    if (args[i] === '--bump' && args[i + 1] !== undefined) bump = args[++i];
    else if (args[i] === '--npm-json' && args[i + 1] !== undefined) npmJson = args[++i];
    else if (args[i].startsWith('--')) {
      console.error(usage);
      process.exit(2);
    } else released.push(args[i]);
  }
  try {
    const manifest = JSON.parse(fs.readFileSync(path.resolve(__dirname, '..', 'micro-consent-dropins', 'release', 'package.json'), 'utf8'));
    console.log(nextVersion([...released, ...npmVersions(npmJson)], bump, manifest.version));
  } catch (error) {
    console.error(error.message);
    process.exitCode = 1;
  }
}

module.exports = {nextVersion, npmVersions, stableVersions};
