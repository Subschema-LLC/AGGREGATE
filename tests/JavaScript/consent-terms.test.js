'use strict';

// The built-in banner's terms acceptance: a website records that a signed-in
// visitor accepted its terms, and the banner allows the configured categories,
// keeps a receipt in the browser, tells Aggregate without identifiers and,
// when set up, posts the acceptance to GRANT.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {webcrypto} = require('node:crypto');

const source = fs.readFileSync(process.env.AGGREGATE_CONSENT_SOURCE || path.join(__dirname, '../../public/consent.js'), 'utf8');
const NAMES = ['cmp_ready', 'cmp_consent', 'cmp_change', 'cmp_optout'];
const siteKey = 'gsk_' + '0123456789abcdef'.repeat(2) + '01234567';
const intake = 'https://grant.example.test/intake/consent-records';

function target(object = {}) {
  const listeners = new Map();
  object.addEventListener = (name, callback) => {
    if (!listeners.has(name)) listeners.set(name, []);
    listeners.get(name).push(callback);
  };
  object.dispatchEvent = (event) => { for (const callback of listeners.get(event.type) || []) callback(event); };
  return object;
}

function run(options = {}) {
  const values = options.values || new Map();
  const nodes = [];
  const events = [];
  const emitted = [];
  const posts = [];
  const accepted = [];
  const storage = {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => { values.set(key, String(value)); },
    removeItem: (key) => { values.delete(key); }
  };
  const document = target({readyState: options.readyState || 'complete'});
  document.createElement = (tag) => {
    const node = target({tagName: tag.toUpperCase(), textContent: '', children: [], attributes: {}, hidden: false,
      style: {setProperty() {}}});
    node.setAttribute = (key, value) => { node.attributes[key] = String(value); };
    node.getAttribute = (key) => node.attributes[key] ?? null;
    node.appendChild = (child) => { node.children.push(child); return child; };
    node.removeChild = (child) => { node.children.splice(node.children.indexOf(child), 1); return child; };
    Object.defineProperty(node, 'firstChild', {get: () => node.children[0] || null});
    node.focus = () => { document.activeElement = node; };
    nodes.push(node);
    return node;
  };
  document.body = document.createElement('body');
  document.head = document.createElement('head');
  document.currentScript = {src: 'https://analytics.example.test/consent.js', nonce: ''};
  const window = target({localStorage: storage, sessionStorage: storage, dataLayer: [], crypto: webcrypto,
    navigator: {globalPrivacyControl: options.gpc === true}, location: {hash: ''},
    fetch: (url, init) => {
      posts.push({url, init, body: JSON.parse(init.body)});
      return Promise.resolve({status: options.status || 201});
    }});
  if (options.tracker !== false) {
    window.Aggregate = {emit: (event) => { emitted.push(JSON.parse(JSON.stringify(event))); return true; },
      setConsent() {}};
  }
  const context = vm.createContext({
    window, document, console, URL, Promise,
    CustomEvent: class { constructor(type, details) { this.type = type; Object.assign(this, details); } }
  });
  const configuration = JSON.stringify({namespace: 'Aggregate', name: 'Shop',
    categories: options.categories || ['analytics', 'marketing'], ...(options.config || {})});
  const configured = source.replace("var consentConfig = {namespace: 'Aggregate', name: 'Analytics'};", 'var consentConfig = ' + configuration + ';');
  for (const name of NAMES) document.addEventListener(name, () => events.push(name));
  document.addEventListener('aggregate:terms-accepted', (event) => accepted.push(event.detail));
  vm.runInContext(configured, context);
  const plain = (value) => JSON.parse(JSON.stringify(value));
  return {window, document, values, events, emitted, posts, accepted, nodes, plain,
    consent: window.AggregateConsent,
    panel: () => nodes.find((node) => node.id === 'ac-consent-panel')};
}
const on = {termsAcceptance: {}};
const withGrant = {termsAcceptance: {grant: {url: intake, siteKey}}};
const saved = (state) => new Map([['analytics_consent_v1:Aggregate', JSON.stringify(state)]]);

test('the method refuses when terms acceptance is not configured, and the receipt reads null', async () => {
  for (const termsAcceptance of [undefined, null, true, [], {categories: 'analytics'}]) {
    const app = run({config: termsAcceptance === undefined ? {} : {termsAcceptance}});
    await assert.rejects(app.consent.recordTermsAcceptance({termsVersion: '2026-12'}), /not turned on/);
    assert.equal(app.consent.getTermsReceipt(), null);
    assert.equal(app.values.has('analytics_consent_v1:Aggregate'), false);
  }
});

test('accepting the terms allows analytics by default, saves the choice and a receipt, and tells Aggregate without IDs', async () => {
  const app = run({config: on});
  const receipt = await app.consent.recordTermsAcceptance({termsVersion: '2026-12'});
  assert.match(receipt.receiptId, /^[0-9a-f]{32}$/);
  assert.equal(receipt.termsVersion, '2026-12');
  assert.equal(Number.isNaN(Date.parse(receipt.acceptedAt)), false);
  assert.deepEqual(app.plain(receipt.categories), ['analytics']);
  assert.deepEqual(app.plain(receipt.withheld), []);
  assert.deepEqual(app.plain(receipt.sent), {aggregate: 'sent', grant: 'off'});
  assert.deepEqual(app.plain(app.consent.getState()), {analytics: true, marketing: false});
  assert.deepEqual(JSON.parse(app.values.get('analytics_consent_v1:Aggregate')), {analytics: true, marketing: false});
  assert.deepEqual(app.plain(app.consent.getTermsReceipt()), app.plain(receipt));
  assert.equal(app.window.AggregateCMP.state.source, 'terms');
  assert.deepEqual(app.events, ['cmp_ready', 'cmp_consent']);
  assert.deepEqual(app.emitted, [{eventName: 'terms_accepted', anonymous: true,
    customData: {terms_version: '2026-12', terms_categories: 'analytics'}}]);
  assert.equal(JSON.stringify(app.emitted).includes(receipt.receiptId), false, 'Aggregate gets no receipt ID');
  assert.deepEqual(app.accepted.map(app.plain), [app.plain(receipt)]);
  assert.equal(app.panel().hidden, true, 'the banner closes as after any choice');
  assert.notEqual(app.document.activeElement?.id, 'ac-consent-preferences', 'a closed banner does not take focus');
});

test('the same terms version is recorded once; a new version records again', async () => {
  const app = run({config: on});
  const first = await app.consent.recordTermsAcceptance({termsVersion: 'v1'});
  app.consent.setConsent({analytics: false, marketing: false});
  const repeat = await app.consent.recordTermsAcceptance({termsVersion: 'v1'});
  assert.equal(repeat.repeated, true);
  assert.equal(repeat.receiptId, first.receiptId);
  assert.deepEqual(app.plain(app.consent.getState()), {analytics: false, marketing: false}, 'a later choice stands');
  assert.equal(app.emitted.length, 1);
  const next = await app.consent.recordTermsAcceptance({termsVersion: 'v2'});
  assert.notEqual(next.receiptId, first.receiptId);
  assert.equal(app.plain(app.consent.getState()).analytics, true);
  assert.equal(app.emitted.length, 2);
});

test('the allowed categories can be configured, and a call can name fewer, never others', async () => {
  const app = run({categories: ['analytics', 'functional', 'marketing'],
    config: {termsAcceptance: {categories: ['analytics', 'functional', 'missing']}},
    values: saved({analytics: false, functional: false, marketing: true})});
  await assert.rejects(app.consent.recordTermsAcceptance({termsVersion: 'v1', categories: ['marketing']}),
    /only categories that accepting the terms allows: analytics, functional/);
  const receipt = await app.consent.recordTermsAcceptance({termsVersion: 'v1', categories: ['functional']});
  assert.deepEqual(app.plain(receipt.categories), ['functional']);
  assert.deepEqual(app.plain(app.consent.getState()), {analytics: false, functional: true, marketing: true},
    'categories outside the acceptance keep their saved choice');
});

test('Global Privacy Control withholds marketing only, as in CHECK, and still keeps the receipt', async () => {
  const app = run({gpc: true, config: {termsAcceptance: {categories: ['analytics', 'marketing']}}});
  const receipt = await app.consent.recordTermsAcceptance({termsVersion: 'v1'});
  assert.deepEqual(app.plain(receipt.categories), ['analytics']);
  assert.deepEqual(app.plain(receipt.withheld), ['marketing']);
  assert.deepEqual(app.plain(app.consent.getState()), {analytics: true, marketing: false});
  assert.equal(app.emitted[0].customData.terms_categories, 'analytics');
});

test('with GRANT set up and an email, the acceptance is posted to the consent records intake', async () => {
  const app = run({config: withGrant});
  const receipt = await app.consent.recordTermsAcceptance({termsVersion: 'v1', email: 'pat@example.test'});
  assert.equal(app.posts.length, 1);
  assert.equal(app.posts[0].url, intake);
  assert.equal(app.posts[0].init.method, 'POST');
  assert.equal(app.posts[0].init.credentials, 'omit');
  assert.deepEqual(app.posts[0].body, {site_key: siteKey, kind: 'terms_accepted', email: 'pat@example.test',
    terms_version: 'v1', categories: ['analytics'], receipt_id: receipt.receiptId, accepted_at: receipt.acceptedAt});
  assert.equal(receipt.sent.grant, 'sent');
  assert.equal(app.plain(app.consent.getTermsReceipt()).email, undefined, 'the browser receipt keeps no email');
  const noEmail = run({config: withGrant});
  assert.equal((await noEmail.consent.recordTermsAcceptance({termsVersion: 'v1'})).sent.grant, 'no_email');
  assert.equal(noEmail.posts.length, 0);
  const failing = run({config: withGrant, status: 500});
  assert.equal((await failing.consent.recordTermsAcceptance({termsVersion: 'v1', email: 'pat@example.test'})).sent.grant, 'failed');
  const badKey = run({config: {termsAcceptance: {grant: {url: intake, siteKey: 'nope'}}}});
  assert.equal((await badKey.consent.recordTermsAcceptance({termsVersion: 'v1', email: 'pat@example.test'})).sent.grant, 'off');
});

test('bad versions and emails are refused before anything changes', async () => {
  const app = run({config: on});
  for (const termsVersion of [undefined, '', ' v1', 'v 1', 'x'.repeat(65), 12]) {
    await assert.rejects(app.consent.recordTermsAcceptance({termsVersion}), {name: "TypeError"});
  }
  for (const email of ['pat', 'a b@example.test', 7]) {
    await assert.rejects(app.consent.recordTermsAcceptance({termsVersion: "v1", email}), {name: "TypeError"});
  }
  assert.equal(app.consent.getTermsReceipt(), null);
  assert.deepEqual(app.events, ['cmp_ready']);
});

test('without the tracker the event waits for page load, or reads unavailable once loaded', async () => {
  const waiting = run({config: on, tracker: false, readyState: 'loading'});
  assert.equal((await waiting.consent.recordTermsAcceptance({termsVersion: 'v1'})).sent.aggregate, 'queued');
  const sent = [];
  waiting.window.Aggregate = {emit: (event) => { sent.push(event.eventName); return true; }};
  waiting.window.dispatchEvent({type: 'load'});
  assert.deepEqual(sent, ['terms_accepted']);
  const missing = run({config: on, tracker: false});
  assert.equal((await missing.consent.recordTermsAcceptance({termsVersion: 'v1'})).sent.aggregate, 'unavailable');
});
