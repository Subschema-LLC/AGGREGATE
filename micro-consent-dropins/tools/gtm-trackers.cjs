#!/usr/bin/env node
'use strict';

// SPDX-License-Identifier: AGPL-3.0-only
// CHECK by Subschema is not legal advice and does not guarantee compliance with
// any law; see ../DISCLAIMER.md.
//
// Fills CHECK's tracker list from a Google Tag Manager container export.
//
// A GTM tag template can't read the other tags in its container, so this runs
// outside GTM, on the JSON from Admin > Export Container. It matches each tag
// to a vendor in CHECK's vendor list by its tag type, its Google tag ID, or the
// script and pixel addresses in its code, and writes one tracker row per vendor.
// It never guesses: a tag it can't match, or whose category isn't one of the
// banner's categories, is listed for review and left out of the rows. It reads
// local files only and sends nothing anywhere.
//
// Usage:
//   node micro-consent-dropins/tools/gtm-trackers.cjs <export.json> [options]
//
//   --format text        a readable report (default)
//   --format page        only the rows, as JSON for SubschemaCheckConfig.trackers
//   --format json        rows, review list and skipped tags as JSON
//   --write-container F  write a copy of the export to F with the CHECK tag's
//                        "Trackers the site runs" table filled, for
//                        Admin > Import Container > Merge
//   --check-tag NAME     the CHECK tag to fill, when the container has several
//   --vendors F          the vendor list to match against (default: ../vendors.json)
//   --category A=B       write category B where a tag or vendor says A, for a
//                        site whose categories have other names (repeatable)
//   --no-gtm             leave out the Google Tag Manager row itself
//
// Rows already in the CHECK tag's table win: a vendor with the same name there
// keeps the row as typed, so the table still adds to and overrides this list.

const fs = require('node:fs');
const path = require('node:path');

const DEFAULT_VENDORS = path.join(__dirname, '..', 'vendors.json');
const DEFAULT_CATEGORIES = ['analytics', 'functional', 'marketing'];
const MAX_ROWS = 100;
const CATEGORY_PATTERN = /^[a-z][a-z0-9_-]{0,31}$/;

// GTM's built-in tag types, by the id the export stores in tag.type.
const TAG_TYPES = {
  gaawc: 'google-analytics', // GA4 configuration (older)
  gaawe: 'google-analytics', // GA4 event
  ua: 'google-analytics', // Universal Analytics (retired, still in old containers)
  awct: 'google-ads', // Google Ads conversion tracking
  sp: 'google-ads', // Google Ads remarketing
  awcc: 'google-ads', // Google Ads calls from website conversion
  awud: 'google-ads', // Google Ads user-provided data event
  gclidw: 'google-ads', // Conversion Linker (sets the _gcl_ ad click cookies)
  flc: 'google-floodlight', // Floodlight counter
  fls: 'google-floodlight', // Floodlight sales
  opt: 'google-optimize',
  baut: 'microsoft-advertising', // Microsoft Advertising Universal Event Tracking
  bzi: 'linkedin-insight-tag',
  hjtc: 'hotjar',
  pntr: 'pinterest-tag',
  twitter_website_tag: 'x-pixel',
  cegg: 'crazy-egg',
  mf: 'mouseflow',
  qcm: 'quantcast'
};

// The Google tag (googtag) is matched by its tag ID's prefix.
const GOOGLE_TAG_IDS = [
  [/^G-/i, 'google-analytics'],
  [/^AW-/i, 'google-ads'],
  [/^DC-/i, 'google-floodlight']
];

// Addresses and calls in Custom HTML, Custom Image and custom template code.
// Each names a vendor's own script or pixel host, not just its name in a comment.
const CODE_SIGNATURES = [
  [/connect\.facebook\.net|\bfbq\s*\(/i, 'meta-pixel'],
  [/googletagmanager\.com\/gtag\/js\?id=G-|['"]config['"]\s*,\s*['"]G-[A-Z0-9]+|google-analytics\.com\/(?:analytics|ga)\.js/i, 'google-analytics'],
  [/googletagmanager\.com\/gtag\/js\?id=AW-|['"]config['"]\s*,\s*['"]AW-\d+|googleadservices\.com\/pagead\/conversion/i, 'google-ads'],
  [/fls\.doubleclick\.net|['"]config['"]\s*,\s*['"]DC-\d+/i, 'google-floodlight'],
  [/snap\.licdn\.com|px\.ads\.linkedin\.com|_linkedin_partner_id/i, 'linkedin-insight-tag'],
  [/analytics\.tiktok\.com|\bttq\.(?:load|track|page)\s*\(/i, 'tiktok-pixel'],
  [/\bclarity\.ms\b/i, 'microsoft-clarity'],
  [/bat\.bing\.com/i, 'microsoft-advertising'],
  [/static\.hotjar\.com|script\.hotjar\.com/i, 'hotjar'],
  [/s\.pinimg\.com\/ct\/|ct\.pinterest\.com|\bpintrk\s*\(/i, 'pinterest-tag'],
  [/static\.ads-twitter\.com|analytics\.twitter\.com|\btwq\s*\(/i, 'x-pixel'],
  [/sc-static\.net\/scevent|tr\.snapchat\.com|\bsnaptr\s*\(/i, 'snap-pixel'],
  [/redditstatic\.com\/ads|alb\.reddit\.com|\brdt\s*\(\s*['"](?:init|track)/i, 'reddit-pixel'],
  [/js\.hs-scripts\.com|js\.hs-analytics\.net|js\.hsforms\.net/i, 'hubspot'],
  [/cdn\.segment\.com/i, 'segment'],
  [/plausible\.io\/js\//i, 'plausible'],
  [/\/(?:matomo|piwik)\.js/i, 'matomo'],
  [/widget\.intercom\.io|js\.intercomcdn\.com/i, 'intercom'],
  [/youtube(?:-nocookie)?\.com\/(?:embed|iframe_api)/i, 'youtube'],
  [/static\.criteo\.net|\.criteo\.com\//i, 'criteo'],
  [/cdn\.taboola\.com/i, 'taboola'],
  [/amplify\.outbrain\.com/i, 'outbrain'],
  [/static\.klaviyo\.com/i, 'klaviyo'],
  [/cdn\.mxpnl\.com|mixpanel\.com\/libs/i, 'mixpanel'],
  [/cdn\.amplitude\.com/i, 'amplitude'],
  [/cdn\.heapanalytics\.com/i, 'heap'],
  [/script\.crazyegg\.com/i, 'crazy-egg'],
  [/cdn\.mouseflow\.com/i, 'mouseflow'],
  [/quantserve\.com/i, 'quantcast']
];

// Google Consent Mode types a tag can require (Consent Settings > Additional
// consent checks), and the CHECK category that grants each, as the CHECK
// template maps them. The strictest category a tag needs is where it's listed.
const CONSENT_TYPES = {
  ad_storage: 'marketing',
  ad_user_data: 'marketing',
  ad_personalization: 'marketing',
  analytics_storage: 'analytics',
  functionality_storage: 'functional',
  personalization_storage: 'functional',
  security_storage: 'necessary'
};
const STRICTNESS = ['necessary', 'functional', 'analytics', 'marketing'];

// --- the export -------------------------------------------------------------

// Accepts the file from Admin > Export Container, or a containerVersion object
// from the Tag Manager API (the same tag, variable and customTemplate lists).
function readContainer(input) {
  const data = typeof input === 'string' ? JSON.parse(input) : input;
  const version = data && typeof data === 'object' && data.containerVersion && typeof data.containerVersion === 'object'
    ? data.containerVersion : data;
  if (!version || typeof version !== 'object' || !('tag' in version || 'container' in version || 'variable' in version)) {
    throw new Error('This is not a GTM container export: expected containerVersion with a tag list (Admin > Export Container).');
  }
  if (version.tag !== undefined && !Array.isArray(version.tag)) throw new Error('The export\'s containerVersion.tag is not a list.');
  return {
    tags: version.tag || [],
    variables: Array.isArray(version.variable) ? version.variable : [],
    templates: Array.isArray(version.customTemplate) ? version.customTemplate : [],
    publicId: version.container && typeof version.container.publicId === 'string' ? version.container.publicId : ''
  };
}

// The value of a tag's parameter by key: a string for template parameters, the
// raw parameter for lists and maps.
function parameter(owner, key) {
  const list = owner && Array.isArray(owner.parameter) ? owner.parameter : [];
  const found = list.find(item => item && item.key === key);
  if (!found) return undefined;
  return found.type === 'list' || found.type === 'map' ? found : found.value;
}

// {{Name}} refers to a variable; a Constant variable gives its value.
function resolve(value, variables) {
  if (typeof value !== 'string') return value;
  const only = /^\{\{([^{}]+)\}\}$/.exec(value.trim());
  if (!only) return value.trim();
  const variable = variables.find(item => item && item.name === only[1]);
  if (variable && variable.type === 'c') {
    const constant = parameter(variable, 'value');
    if (typeof constant === 'string' && !/\{\{/.test(constant)) return constant.trim();
  }
  return null;
}

function mapEntries(item) {
  const entries = {};
  (item && Array.isArray(item.map) ? item.map : []).forEach(entry => {
    if (entry && typeof entry.key === 'string') entries[entry.key] = entry.value;
  });
  return entries;
}

function isCheckTemplate(template) {
  return !!template && typeof template.templateData === 'string'
    && /subschemaCheckQueue|microConsentQueue/.test(template.templateData);
}

// The template's sandboxed code, without its field help texts, which can name
// vendors the template doesn't load.
function templateCode(template) {
  const data = template && typeof template.templateData === 'string' ? template.templateData : '';
  const start = data.indexOf('___SANDBOXED_JS_FOR_WEB_TEMPLATE___');
  if (start === -1) return '';
  const end = data.indexOf('\n___', start + 10);
  return data.slice(start, end === -1 ? undefined : end);
}

function findTemplate(type, templates) {
  const match = /^cvt_(?:(\d+)_)?(\d+)$/.exec(type);
  if (!match) return null;
  return templates.find(template => String(template.templateId) === match[2]
    && (match[1] === undefined || String(template.containerId) === match[1])) || null;
}

// --- matching ---------------------------------------------------------------

function codeVendors(code) {
  const found = [];
  if (typeof code !== 'string' || !code) return found;
  CODE_SIGNATURES.forEach(([pattern, vendor]) => {
    if (pattern.test(code) && found.indexOf(vendor) === -1) found.push(vendor);
  });
  return found;
}

// The vendors a tag loads, or why it couldn't be told.
function matchTag(tag, container) {
  const type = typeof tag.type === 'string' ? tag.type : '';
  if (Object.prototype.hasOwnProperty.call(TAG_TYPES, type)) return {vendors: [TAG_TYPES[type]], how: 'tag type ' + type};
  if (type === 'googtag') {
    const raw = parameter(tag, 'tagId');
    const id = resolve(raw, container.variables);
    if (!id) return {vendors: [], reason: 'Google tag whose tag ID (' + (raw || 'empty') + ') is a variable this script can\'t read'};
    const found = GOOGLE_TAG_IDS.find(([pattern]) => pattern.test(id));
    return found ? {vendors: [found[1]], how: 'Google tag ID ' + id.replace(/^(\w+-).*/, '$1') + '…'}
      : {vendors: [], reason: 'Google tag ID ' + id + ' is not a G-, AW- or DC- ID'};
  }
  if (type === 'html' || type === 'img') {
    const code = type === 'html' ? parameter(tag, 'html') : parameter(tag, 'url');
    const vendors = codeVendors(code);
    return vendors.length ? {vendors, how: type === 'html' ? 'Custom HTML code' : 'Custom Image address'}
      : {vendors: [], reason: (type === 'html' ? 'Custom HTML' : 'Custom Image') + ' with no known script or pixel address'};
  }
  const template = findTemplate(type, container.templates);
  if (template) {
    const vendors = codeVendors(templateCode(template));
    const label = 'custom template ' + (template.name || type);
    return vendors.length ? {vendors, how: label}
      : {vendors: [], reason: label + ' loads no known script or pixel address'};
  }
  return {vendors: [], reason: 'tag type ' + (type || 'missing') + ' is not one this script knows'};
}

// The category a tag's own consent settings call for, or null when it has none.
function consentCategory(tag) {
  const settings = tag && tag.consentSettings;
  if (!settings || settings.consentStatus !== 'needed') return null;
  const types = settings.consentType && Array.isArray(settings.consentType.list) ? settings.consentType.list : [];
  let strictest = null;
  types.forEach(item => {
    const category = CONSENT_TYPES[item && item.value];
    if (category && (strictest === null || STRICTNESS.indexOf(category) > STRICTNESS.indexOf(strictest))) strictest = category;
  });
  return strictest;
}

// --- the vendor list --------------------------------------------------------

function loadVendors(file) {
  let list;
  try {
    list = JSON.parse(fs.readFileSync(file, 'utf8'));
  } catch (error) {
    throw new Error('Could not read the vendor list ' + file + ': ' + error.message);
  }
  if (list && !Array.isArray(list) && Array.isArray(list.vendors)) list = list.vendors;
  if (!Array.isArray(list)) throw new Error('The vendor list ' + file + ' is not a list of vendors.');
  const vendors = new Map();
  list.forEach(vendor => {
    if (vendor && typeof vendor.id === 'string' && typeof vendor.name === 'string') vendors.set(vendor.id, vendor);
  });
  return vendors;
}

// --- rows -------------------------------------------------------------------

function checkTags(container) {
  return container.tags.filter(tag => tag && typeof tag.type === 'string' && isCheckTemplate(findTemplate(tag.type, container.templates)));
}

// The rows already in the CHECK tag's "Trackers the site runs" table, with the
// export's own list items so a filled copy writes them back unchanged.
function tableRows(tag) {
  const table = parameter(tag, 'trackers');
  const list = table && Array.isArray(table.list) ? table.list : [];
  // The template's Vendor dropdown stores "none" for a row with no vendor.
  return list.map(item => ({item, values: mapEntries(item)}))
    .map(({item, values}) => ({item, values: values.vendor === 'none' ? Object.assign({}, values, {vendor: ''}) : values}))
    .filter(({values}) => ['vendor', 'name'].some(key => typeof values[key] === 'string' && values[key].trim()))
    .map(({item, values}) => {
      const row = {};
      ['vendor', 'name', 'category', 'url'].forEach(key => {
        if (typeof values[key] === 'string' && values[key].trim()) row[key] = values[key].trim();
      });
      Object.defineProperty(row, 'item', {value: item});
      return row;
    });
}

// The columns of the CHECK template's tracker table, read from the template's
// own field list in the export, so a filled copy uses only columns it has.
function tableColumns(tag, templates) {
  const template = tag ? findTemplate(tag.type, templates) : null;
  const data = template && typeof template.templateData === 'string' ? template.templateData : '';
  const start = data.indexOf('___TEMPLATE_PARAMETERS___');
  if (start !== -1) {
    const end = data.indexOf('\n___', start + 10);
    try {
      const fields = JSON.parse(data.slice(data.indexOf('\n', start), end === -1 ? undefined : end));
      const found = (function search(list) {
        for (const field of Array.isArray(list) ? list : []) {
          if (field && field.name === 'trackers' && Array.isArray(field.simpleTableColumns)) return field.simpleTableColumns.map(column => column.name);
          const inner = field && search(field.subParams);
          if (inner) return inner;
        }
        return null;
      })(fields);
      if (found) return found;
    } catch (error) {
      // An unreadable field list falls back to the columns every version has.
    }
  }
  return ['name', 'category'];
}

function siteCategories(tag) {
  const value = tag ? parameter(tag, 'categories') : undefined;
  if (typeof value !== 'string' || !value.trim()) return DEFAULT_CATEGORIES.slice();
  const list = value.split(',').map(item => item.trim()).filter(Boolean);
  return list.every(item => CATEGORY_PATTERN.test(item)) ? list : DEFAULT_CATEGORIES.slice();
}

// Tags that fire: not paused, with a firing trigger or run by another tag's
// setup or cleanup sequence.
function firingTags(tags) {
  const sequenced = new Set();
  tags.forEach(tag => ['setupTag', 'teardownTag'].forEach(key => {
    (Array.isArray(tag[key]) ? tag[key] : []).forEach(step => { if (step && step.tagName) sequenced.add(step.tagName); });
  }));
  const firing = [], skipped = [];
  tags.forEach(tag => {
    const name = typeof tag.name === 'string' ? tag.name : '(unnamed tag)';
    if (tag.paused === true) skipped.push({tag: name, reason: 'paused'});
    else if (!(Array.isArray(tag.firingTriggerId) && tag.firingTriggerId.length) && !sequenced.has(name)) {
      skipped.push({tag: name, reason: 'no firing trigger'});
    } else firing.push(tag);
  });
  return {firing, skipped};
}

/**
 * Builds the tracker rows for a container.
 *
 * @param {object} container  readContainer()'s result
 * @param {Map} vendors       loadVendors()'s result
 * @param {object} [options]  checkTag (name), categoryMap ({from: to}), includeGtm (default true)
 * @returns {{rows, kept, review, skipped, checkTag, categories}}
 */
function buildRows(container, vendors, options = {}) {
  const categoryMap = options.categoryMap || {};
  const checks = checkTags(container);
  let checkTag = null;
  if (options.checkTag) {
    checkTag = checks.find(tag => tag.name === options.checkTag) || null;
    if (!checkTag) throw new Error('No CHECK by Subschema tag named ' + options.checkTag + ' in this export.');
  } else if (checks.length === 1) {
    checkTag = checks[0];
  }
  const categories = siteCategories(checkTag);
  const allowed = ['necessary'].concat(categories);
  const kept = checkTag ? tableRows(checkTag) : [];
  const keptVendors = new Set(kept.filter(row => row.vendor).map(row => row.vendor));
  const keptNames = new Set(kept.filter(row => row.name).map(row => row.name.toLowerCase()));
  const review = [];
  const {firing, skipped} = firingTags(container.tags.filter(tag => checks.indexOf(tag) === -1));

  // "vendor id|category" -> the names of the tags that put it there. A vendor
  // whose tags need different categories is listed under each: a GA4 event
  // that also needs ad consent doesn't move the base GA4 tag out of analytics.
  const found = new Map();
  function add(vendorId, category, tagName) {
    const key = vendorId + '|' + category;
    const tags = found.get(key) || [];
    if (tags.indexOf(tagName) === -1) tags.push(tagName);
    found.set(key, tags);
  }

  if (options.includeGtm !== false && vendors.has('google-tag-manager')) {
    add('google-tag-manager', vendors.get('google-tag-manager').category, 'Google Tag Manager (the container itself)');
  }
  firing.forEach(tag => {
    const name = typeof tag.name === 'string' ? tag.name : '(unnamed tag)';
    const match = matchTag(tag, container);
    if (!match.vendors.length) {
      review.push({tag: name, type: tag.type || '', reason: match.reason});
      return;
    }
    const required = consentCategory(tag);
    match.vendors.forEach(vendorId => {
      const vendor = vendors.get(vendorId);
      if (!vendor) {
        review.push({tag: name, type: tag.type || '', reason: 'matched ' + vendorId + ' by ' + match.how + ', which is not in the vendor list'});
        return;
      }
      const category = required || vendor.category;
      if (typeof category !== 'string' || !category) {
        review.push({tag: name, type: tag.type || '', reason: vendor.name + ' has no category in the vendor list and the tag has no consent settings'});
        return;
      }
      add(vendorId, category, name);
    });
  });

  const rows = [];
  found.forEach((tags, key) => {
    const [vendorId, listed] = key.split('|');
    const vendor = vendors.get(vendorId);
    const category = Object.prototype.hasOwnProperty.call(categoryMap, listed) ? categoryMap[listed] : listed;
    if (keptVendors.has(vendorId) || keptNames.has(vendor.name.toLowerCase())) return;
    if (allowed.indexOf(category) === -1) {
      review.push({tag: tags.join(', '), vendor: vendor.name,
        reason: 'category ' + category + ' is not one of this banner\'s categories (' + allowed.join(', ') + '); map it with --category ' + category + '=<category>'});
      return;
    }
    if (rows.some(row => row.vendor === vendorId && row.category === category)) {
      rows.find(row => row.vendor === vendorId && row.category === category).tags.push(...tags);
      return;
    }
    rows.push({name: vendor.name, category, vendor: vendorId, vendorCategory: vendor.category, tags: tags.slice()});
  });
  rows.sort((a, b) => STRICTNESS.indexOf(a.category) - STRICTNESS.indexOf(b.category) || a.name.localeCompare(b.name));
  const room = Math.max(0, MAX_ROWS - kept.length);
  if (rows.length > room) {
    rows.splice(room).forEach(row => review.push({tag: row.tags.join(', '), vendor: row.name, reason: 'the banner takes at most ' + MAX_ROWS + ' trackers'}));
  }
  return {rows, kept, review, skipped, checkTag: checkTag ? checkTag.name : null, checkTags: checks.map(tag => tag.name), categories,
    columns: tableColumns(checkTag, container.templates)};
}

// Rows in the banner's trackers shape. By default a row names the built-in
// vendor and adds category only where it differs from the vendor's, so the
// banner fills in the name and the cookie policy link. With columns that lack
// vendor (CHECK template versions before the vendor list), rows give the
// vendor's name and category instead.
function trackerRows(rows, columns = ['vendor', 'name', 'category', 'url']) {
  const byVendor = columns.indexOf('vendor') !== -1;
  return rows.map(row => {
    if (!byVendor) return {name: row.name, category: row.category};
    const out = {vendor: row.vendor};
    if (row.category !== row.vendorCategory || columns.indexOf('category') === -1) out.category = row.category;
    return out;
  });
}

// A copy of the export with the CHECK tag's tracker table set to the rows
// already there followed by the new ones.
function fillContainer(exported, result) {
  if (!result.checkTag) {
    throw new Error(result.checkTags.length
      ? 'This export has more than one CHECK by Subschema tag (' + result.checkTags.join(', ') + '); name one with --check-tag.'
      : 'This export has no CHECK by Subschema tag to fill.');
  }
  const copy = JSON.parse(JSON.stringify(exported));
  const version = copy.containerVersion && typeof copy.containerVersion === 'object' ? copy.containerVersion : copy;
  const tag = version.tag.find(item => item && item.name === result.checkTag);
  // With a vendor column (template PR 7 and later), a new row names the
  // vendor and leaves name and url blank, so the banner uses the vendor's own;
  // category is typed only when it differs from the vendor's default. Without
  // one, the row gives the vendor's name and category, which that template
  // requires. Every column the table has gets a value, blank or not.
  const hasVendor = result.columns.indexOf('vendor') !== -1;
  const value = (row, column) => {
    if (!hasVendor) return column === 'name' ? row.name : column === 'category' ? row.category : '';
    if (column === 'vendor') return row.vendor;
    if (column === 'category') return row.category === row.vendorCategory ? '' : row.category;
    return '';
  };
  const added = result.rows.map(row => ({type: 'map', map: result.columns
    .map(column => ({type: 'template', key: column, value: value(row, column)}))}));
  const table = {
    type: 'list',
    key: 'trackers',
    list: result.kept.map(row => row.item).concat(added)
  };
  if (!Array.isArray(tag.parameter)) tag.parameter = [];
  const index = tag.parameter.findIndex(item => item && item.key === 'trackers');
  if (index === -1) tag.parameter.push(table); else tag.parameter[index] = table;
  return copy;
}

// --- output -----------------------------------------------------------------

function report(result, container) {
  const lines = [];
  const where = container.publicId ? ' in ' + container.publicId : '';
  lines.push(result.checkTag ? 'CHECK tag: ' + result.checkTag + where
    : result.checkTags.length ? 'CHECK tags: ' + result.checkTags.join(', ') + ' (name one with --check-tag)'
      : 'No CHECK by Subschema tag found' + where + '; categories assumed: ' + result.categories.join(', '));
  lines.push('');
  lines.push('Tracker rows (' + result.rows.length + '):');
  if (!result.rows.length) lines.push('  none');
  result.rows.forEach(row => {
    lines.push('  ' + row.name + ', ' + row.category + '   from: ' + row.tags.join('; '));
  });
  if (result.kept.length) {
    lines.push('');
    lines.push('Already in the CHECK tag\'s table, kept as typed (' + result.kept.length + '):');
    result.kept.forEach(row => lines.push('  ' + [row.name || row.vendor, row.category || '(vendor\'s category)'].join(', ')));
  }
  if (result.review.length) {
    lines.push('');
    lines.push('Needs you: not added, check these and add rows by hand (' + result.review.length + '):');
    result.review.forEach(item => lines.push('  ' + item.tag + (item.vendor ? ' (' + item.vendor + ')' : '') + (item.type ? ' [' + item.type + ']' : '') + ': ' + item.reason));
  }
  if (result.skipped.length) {
    lines.push('');
    lines.push('Skipped, these tags never fire (' + result.skipped.length + '):');
    result.skipped.forEach(item => lines.push('  ' + item.tag + ': ' + item.reason));
  }
  lines.push('');
  lines.push('Scripts the site loads outside GTM are not in the export; add them by hand.');
  return lines.join('\n') + '\n';
}

function parseArgs(argv) {
  const options = {format: 'text', categoryMap: {}, includeGtm: true, vendors: DEFAULT_VENDORS};
  const files = [];
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    const next = () => {
      if (i + 1 >= argv.length) throw new Error(arg + ' needs a value.');
      return argv[++i];
    };
    if (arg === '--format') options.format = next();
    else if (arg === '--write-container') options.writeContainer = next();
    else if (arg === '--check-tag') options.checkTag = next();
    else if (arg === '--vendors') options.vendors = next();
    else if (arg === '--no-gtm') options.includeGtm = false;
    else if (arg === '--category') {
      const pair = /^([a-z][a-z0-9_-]{0,31})=([a-z][a-z0-9_-]{0,31})$/.exec(next());
      if (!pair) throw new Error('--category takes from=to, such as marketing=advertising.');
      options.categoryMap[pair[1]] = pair[2];
    } else if (arg === '-h' || arg === '--help') options.help = true;
    else if (arg.startsWith('--')) throw new Error('Unknown option ' + arg + '.');
    else files.push(arg);
  }
  if (['text', 'page', 'json'].indexOf(options.format) === -1) throw new Error('--format must be text, page or json.');
  if (!options.help && files.length !== 1) throw new Error('Give one GTM container export file (or - for standard input).');
  options.file = files[0];
  return options;
}

function usage() {
  const text = fs.readFileSync(__filename, 'utf8');
  const start = text.indexOf('// Usage:');
  const end = text.indexOf('\n\n', start);
  return text.slice(start, end).replace(/^\/\/ ?/gm, '') + '\n';
}

function main(argv, io = {stdout: process.stdout, stderr: process.stderr, stdin: 0}) {
  let options;
  try {
    options = parseArgs(argv);
  } catch (error) {
    io.stderr.write(error.message + '\n\n' + usage());
    return 2;
  }
  if (options.help) {
    io.stdout.write(usage());
    return 0;
  }
  try {
    const raw = fs.readFileSync(options.file === '-' ? io.stdin : options.file, 'utf8');
    const exported = JSON.parse(raw);
    const container = readContainer(exported);
    const vendors = loadVendors(options.vendors);
    const result = buildRows(container, vendors, options);
    if (options.writeContainer) {
      fs.writeFileSync(options.writeContainer, JSON.stringify(fillContainer(exported, result), null, 2) + '\n');
    }
    if (options.format === 'page') io.stdout.write(JSON.stringify(trackerRows(result.rows), null, 2) + '\n');
    else if (options.format === 'json') {
      io.stdout.write(JSON.stringify({
        checkTag: result.checkTag, categories: result.categories, trackers: trackerRows(result.rows),
        matched: result.rows, kept: result.kept, templateColumns: result.columns, review: result.review, skipped: result.skipped
      }, null, 2) + '\n');
    } else io.stdout.write(report(result, container));
    if (options.writeContainer) {
      io.stderr.write('Wrote ' + options.writeContainer + ' with ' + (result.kept.length + result.rows.length)
        + ' tracker rows in ' + result.checkTag + '. Import it with Admin > Import Container > Merge into a new workspace, and check the changes GTM lists before you publish.\n');
    }
    return 0;
  } catch (error) {
    io.stderr.write(error.message + '\n');
    return 1;
  }
}

module.exports = {
  TAG_TYPES, CODE_SIGNATURES, CONSENT_TYPES,
  readContainer, matchTag, consentCategory, loadVendors, buildRows, trackerRows, fillContainer, report, parseArgs, main
};

if (require.main === module) process.exitCode = main(process.argv.slice(2));
