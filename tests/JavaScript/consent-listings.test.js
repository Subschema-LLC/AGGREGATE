'use strict';

// Settings the built-in banner shares with CHECK: trackers and cookies the
// operator lists by hand, and when a saved choice is asked for again.
const assert = require('node:assert/strict');
const test = require('node:test');
const {run} = require('./support/hosted-banner.cjs');

const KEY = 'analytics_consent_v1:Aggregate';
const DAY = 86400000;
const trackers = [
  {vendor: 'meta-pixel', name: 'Meta Pixel', category: 'marketing', url: 'https://policy.example/meta'},
  {name: 'Load balancer', category: 'necessary'}, {name: 'Broken'}
];
const declaration = [
  {name: '_fbp', provider: 'Meta', category: 'marketing', purpose: 'Measures <b>ads</b>', duration: '90 days'},
  {name: 'lb', provider: 'Shop', category: 'necessary', purpose: 'Keeps the session', duration: 'Session'}
];
const texts = (node) => [node.textContent, ...node.children.flatMap(texts)].filter(Boolean);

test('listed trackers and cookies show in the tracker list under their category', () => {
  const app = run({config: {trackerList: {tags: []}, trackers, declaration}});
  app.window.AggregateConsent.openTrackerList();
  const groups = app.nodes.find((node) => node.className === 'ac-consent-tracker-groups').children;
  const marketing = groups.findIndex((node) => node.tagName === 'H3' && node.textContent === 'Marketing');
  assert.deepEqual(texts(groups[marketing + 1]), ['Meta Pixel', 'Cookies and privacy']);
  assert.equal(groups[marketing + 2].textContent, 'Cookies and storage');
  assert.deepEqual(texts(groups[marketing + 3]), ['_fbp (Meta, 90 days): Measures <b>ads</b>']);
  const policy = app.find('Cookies and privacy');
  assert.equal(policy.href, 'https://policy.example/meta');
  assert.equal(policy.rel, 'noopener noreferrer');
  assert.equal(policy.attributes['aria-label'], 'Meta Pixel: Cookies and privacy');
  assert.equal(groups[0].textContent, 'Runs without a consent choice');
  assert.ok(texts(groups[1]).includes('Load balancer'), 'necessary needs no choice');
  assert.equal(app.find('Broken'), undefined);
});

test('the declaration fills each marked element on the page with a table, as plain text', () => {
  const place = {children: ['old'], get firstChild() { return this.children[0]; }, removeChild() { this.children.shift(); }, appendChild(node) { this.children.push(node); }};
  run({config: {declaration}, page: {'[data-aggregate-cookie-declaration]': [place]}});
  assert.equal(place.children.length, 1);
  const [wrap] = place.children, table = wrap.children[0];
  assert.equal(wrap.attributes.role, 'region'); assert.equal(wrap.tabIndex, 0);
  assert.deepEqual(texts(table).slice(0, 6), ['Cookies and similar storage', 'Name', 'Provider', 'Category', 'Purpose', 'Duration']);
  assert.deepEqual(table.children[2].children.map((row) => texts(row)), [
    ['lb', 'Shop', 'Necessary', 'Keeps the session', 'Session'], ['_fbp', 'Meta', 'Marketing', 'Measures <b>ads</b>', '90 days']
  ]);
  const empty = {children: ['kept'], firstChild: 'kept'};
  run({page: {'[data-aggregate-cookie-declaration]': [empty]}});
  assert.deepEqual(empty.children, ['kept'], 'without rows the page keeps what it had');
});

test('a saved choice is asked for again after its days, or when the revision changes', () => {
  const choice = JSON.stringify({analytics: true, marketing: false});
  const visit = (config, record) => {
    const values = new Map([[KEY, choice]]);
    if (record) values.set(KEY + ':saved', JSON.stringify(record));
    const app = run({values, config});
    return {asked: !app.panel().hidden, analytics: app.window.AggregateConsent.getState().analytics, record: values.get(KEY + ':saved')};
  };
  const now = Date.now();
  assert.deepEqual(visit({}), {asked: false, analytics: true, record: undefined}, 'both settings are off by default');
  assert.equal(visit({consentLifetimeDays: 30}, {at: now - 29 * DAY, revision: null}).asked, false);
  const due = visit({consentLifetimeDays: 30}, {at: now - 30 * DAY, revision: null});
  assert.equal(due.asked, true); assert.equal(due.analytics, false); assert.equal(due.record, undefined);
  const undated = visit({consentLifetimeDays: 30});
  assert.equal(undated.asked, false, 'a choice from before the setting keeps its days from now');
  assert.ok(Math.abs(JSON.parse(undated.record).at - now) < 60000);
  assert.equal(visit({revision: '2'}, {at: now, revision: '2'}).asked, false);
  assert.equal(visit({revision: '2'}, {at: now, revision: '1'}).asked, true);
  assert.equal(visit({revision: '2'}).asked, true);
});
