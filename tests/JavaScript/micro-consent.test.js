'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const base = path.join(__dirname, '../..');
const core = fs.readFileSync(process.env.MICRO_CONSENT_SOURCE || path.join(base, 'micro-consent-dropins/js/consent-ui.js'), 'utf8');
const aggregate = fs.readFileSync(path.join(base, 'micro-consent-dropins/js/aggregate-consent.js'), 'utf8');
const google = fs.readFileSync(path.join(base, 'micro-consent-dropins/js/gtm-consent-mode.js'), 'utf8');
const tracker = fs.readFileSync(path.join(base, 'public/aggregate.js'), 'utf8');
const tagManager = fs.readFileSync(path.join(base, 'public/tag-manager.js'), 'utf8');
const clean = value => JSON.parse(JSON.stringify(value));

function target(object = {}) {
  const listeners = new Map();
  object.addEventListener = (name, fn) => { if (!listeners.has(name)) listeners.set(name, []); listeners.get(name).push(fn); };
  object.dispatchEvent = event => {
    event.preventDefault ||= function () { this.defaultPrevented = true; };
    for (const listener of [...(listeners.get(event.type) || [])]) listener(event);
    return !event.defaultPrevented;
  };
  return object;
}

function runtime(options = {}) {
  const all = [], requests = [], operations = [], timers = new Map(), session = options.session || new Map(), cookies = new Map();
  const clock = {now: 1800000000000};
  let timerId = 0;
  const shared = options.shared || {values: new Map(), tabs: [], queue: []};
  const window = target({navigator: {globalPrivacyControl: options.gpc === true, userAgent: 'Test browser'}});
  const document = target({readyState: options.readyState || 'complete', referrer: ''});
  function node(tag) {
    const properties = {};
    const value = target({tagName: tag.toUpperCase(), children: [], attributes: {}, style: {properties, setProperty: (name, entry) => { properties[name] = entry; }, removeProperty: name => { delete properties[name]; }}, hidden: false, disabled: false, checked: false, value: '', tabIndex: 0, textContent: ''});
    value.appendChild = child => { value.children.push(child); child.parentElement = value; return child; };
    value.removeChild = child => { const at = value.children.indexOf(child); assert.notEqual(at, -1); value.children.splice(at, 1); child.parentElement = null; return child; };
    Object.defineProperty(value, 'lastChild', {get: () => value.children.at(-1) || null});
    value.contains = other => { for (let current = other; current; current = current.parentElement) if (current === value) return true; return false; };
    value.setAttribute = (name, entry) => { value.attributes[name] = String(entry); if (name === 'open') value.open = true; };
    value.getAttribute = name => Object.prototype.hasOwnProperty.call(value.attributes, name) ? value.attributes[name] : null;
    value.removeAttribute = name => { delete value.attributes[name]; if (name === 'open') value.open = false; };
    value.focus = () => { document.activeElement = value; };
    value.closest = selector => { assert.equal(selector, '[hidden]'); for (let current = value; current; current = current.parentElement) if (current.hidden) return current; return null; };
    value.querySelectorAll = () => { const found = []; function visit(current) { for (const child of current.children) { if (['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'A'].includes(child.tagName)) found.push(child); visit(child); } } visit(value); return found; };
    if (tag === 'dialog') { value.showModal = () => { value.open = true; }; value.close = () => { value.open = false; }; }
    Object.defineProperty(value, 'innerHTML', {set() { assert.fail('Standalone UI must render operator text through textContent'); }});
    all.push(value);
    return value;
  }
  document.createElement = node;
  document.head = node('head'); document.body = node('body');
  const scriptAttributes = options.mode === undefined ? {} : {[options.modeAttribute || 'data-subschema-check-mode']: options.mode};
  document.currentScript = {src: 'https://site.example/assets/js/consent-ui.js', nonce: 'test-nonce', dataset: {namespace: options.namespace || 'Aggregate'}, getAttribute: name => Object.prototype.hasOwnProperty.call(scriptAttributes, name) ? scriptAttributes[name] : null};
  document.getElementsByTagName = tag => all.filter(entry => entry.tagName === tag.toUpperCase());
  Object.defineProperty(document, 'cookie', {
    get: () => [...cookies].map(([key, value]) => key + '=' + value).join('; '),
    set(value) { const [key, entry] = value.split(';')[0].split('='); if (/max-age=0(?:;|$)/i.test(value)) cookies.delete(key); else cookies.set(key, entry); }
  });
  window.setTimeout = (fn, delay) => { const id = ++timerId; timers.set(id, {fn, delay}); return id; };
  window.clearTimeout = id => timers.delete(id);
  const tab = {window}; shared.tabs.push(tab);
  const storage = {
    getItem(key) { if (options.readBlocked) throw Error('Blocked'); return shared.values.get(key) ?? null; },
    setItem(key, value) {
      operations.push(['set', key, String(value)]);
      if (options.writeBlocked) throw Error('Blocked');
      const old = shared.values.get(key) ?? null; shared.values.set(key, String(value));
      if (old !== String(value)) for (const peer of shared.tabs) if (peer !== tab) shared.queue.push({peer, event: {type: 'storage', key, newValue: String(value)}});
    },
    removeItem(key) {
      operations.push(['remove', key]);
      if (options.removeBlocked) throw Error('Blocked');
      if (shared.values.delete(key)) for (const peer of shared.tabs) if (peer !== tab) shared.queue.push({peer, event: {type: 'storage', key, newValue: null}});
    }
  };
  window.localStorage = storage;
  const sessionStorage = {getItem: key => session.get(key) ?? null, setItem: (key, value) => session.set(key, String(value)), removeItem: key => session.delete(key)};
  window.sessionStorage = sessionStorage;
  window.location = {origin: 'https://site.example', pathname: '/private-context', search: '?email=not-to-be-sent@example.test', protocol: 'https:'};
  window.fetch = (url, request) => {
    requests.push({url, ...request, payload: typeof request.body === 'string' ? JSON.parse(request.body) : Object.fromEntries(request.body.entries())});
    return options.fetch ? options.fetch(url, request) : Promise.resolve({ok: true});
  };
  if (Object.prototype.hasOwnProperty.call(options, 'config')) window[options.configName || 'SubschemaCheckConfig'] = options.config;
  if (options.existingCmp) window.AggregateConsent = options.existingCmp;
  if (options.queue) window.subschemaCheckQueue = options.queue;
  if (options.oldQueue) window.microConsentQueue = options.oldQueue;
  const logs = [];
  window.console = {warn: message => logs.push(['warn', message]), error: message => logs.push(['error', message]), log: () => {}};
  if (options.trackerConfig) window[options.namespace || 'Aggregate'] = {endpoint: 'https://analytics.example/api/receive', websiteToken: 'public-token'};
  const context = vm.createContext({
    window, document, URL, navigator: window.navigator, location: window.location,
    localStorage: storage, sessionStorage, screen: {width: 1280},
    self: {crypto: {randomUUID: () => '00000000-0000-4000-8000-000000000001'}},
    setTimeout: window.setTimeout, clearTimeout: window.clearTimeout, fetch: window.fetch,
    Date: class extends Date { static now() { return clock.now; } },
    CustomEvent: class { constructor(type, options) { this.type = type; Object.assign(this, options); } },
    FormData: class { constructor() { this.data = new Map(); } append(key, value) { this.data.set(key, value); } entries() { return this.data.entries(); } },
    console
  });
  const run = source => vm.runInContext(source, context);
  const app = {
    window, document, all, requests, operations, timers, clock, shared, session, cookies, run, logs,
    // Nodes still on the page (rebuilt banners leave their old nodes in all).
    live: predicate => { const found = []; (function visit(current) { for (const child of current.children) { if (predicate(child)) found.push(child); visit(child); } })(document.body); return found; },
    shown: text => app.live(node => node.textContent === text)[0],
    fire(delay) { for (const [id, timer] of [...timers]) if (delay === undefined || timer.delay === delay) { timers.delete(id); timer.fn(); } },
    byId: id => all.find(entry => entry.id === id), text: text => all.find(entry => entry.textContent === text),
    load: () => run(core), bridge: () => run(aggregate), google: () => run(google), loadTracker: () => run(tracker),
    loadTags: tags => run(tagManager.replace('var tagManagerConfig = {enabled: false, tags: []};', 'var tagManagerConfig = ' + JSON.stringify({enabled: true, tags}) + ';')),
    state: () => clean(window.MicroConsent.getState()),
    drain() { let count = 0; while (shared.queue.length && count++ < 200) { const next = shared.queue.shift(); next.peer.window.dispatchEvent(next.event); } assert.equal(shared.queue.length, 0, 'Storage events must drain without rewriting old preferences'); return count; }
  };
  if (options.load !== false) app.load();
  return app;
}

function saved(changes = {}) {
  return JSON.stringify({revision: '1', savedAt: 1800000000000, choices: {analytics: true, functional: false, marketing: true}, doNotSell: false, ...changes});
}

test('standalone defaults deny, render equal buttons and make no submissions or Aggregate globals', () => {
  const app = runtime();
  assert.deepEqual(app.state(), {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false});
  assert.equal(app.requests.length, 0);
  for (const key of ['Aggregate', 'AggregateConsent', 'AggregateTags', 'gtag', 'dataLayer']) assert.equal(app.window[key], undefined);
  assert.equal(app.byId('mc-request-form'), undefined);
  assert.equal(app.text('Reject optional categories').className, app.text('Accept optional categories').className);
  const style = app.all.find(node => node.tagName === 'LINK');
  assert.equal(style.href, 'https://site.example/assets/css/consent-ui.css');
  assert.equal(style.nonce, 'test-nonce'); assert.equal(style.referrerPolicy, 'no-referrer');
  assert.equal(app.operations.length, 0);
  const count = app.all.length; app.load(); assert.equal(app.all.length, count, 'Repeated loads do not duplicate the UI');
});

test('strict own booleans, storage metadata, withdrawal ordering, and subscriber isolation', () => {
  const app = runtime(); const changes = [];
  app.window.MicroConsent.subscribe(() => { throw Error('Subscriber failure'); });
  const unsubscribe = app.window.MicroConsent.subscribe(state => { changes.push({state: clean(state), writesBeforeNotification: app.operations.length}); });
  app.window.MicroConsent.setConsent({analytics: true, marketing: 'true', functional: 1});
  assert.deepEqual(app.state(), {analytics: true, functional: false, marketing: false, doNotSell: false, gpc: false});
  app.window.MicroConsent.setConsent(Object.create({analytics: true}));
  assert.equal(app.state().analytics, false);
  unsubscribe(); app.window.MicroConsent.setConsent({get analytics() { throw Error('Do not invoke getter'); }});
  assert.equal(changes.length, 2);
  assert.deepEqual(changes.map(change => change.writesBeforeNotification), [0, 1], 'Each notification precedes that choice’s storage write');
  const record = JSON.parse(app.shared.values.get('check_consent_v1'));
  assert.deepEqual(Object.keys(record).sort(), ['choices', 'doNotSell', 'revision', 'savedAt']);
  assert.equal(record.savedAt, app.clock.now);
  assert.equal(app.requests.length, 0);
});

test('legacy, malformed, expired, future, revised and incomplete choices cannot grant consent', () => {
  for (const value of ['true', '{broken', saved({revision: 'old'}), saved({savedAt: 1}), saved({savedAt: 1800000000001}), saved({choices: {analytics: true}}), saved({choices: {analytics: 'true', functional: false, marketing: false}})]) {
    const shared = {values: new Map([['check_consent_v1', value], ['privacy_prefs', '{"analytics":true}']]), tabs: [], queue: []};
    const app = runtime({shared}); assert.equal(app.state().analytics, false, value); assert.equal(app.requests.length, 0);
    assert.equal(shared.values.get('privacy_prefs'), '{"analytics":true}');
  }
  const shared = {values: new Map([['check_consent_v1', saved()]]), tabs: [], queue: []};
  assert.equal(runtime({shared}).state().analytics, true);
  assert.equal(runtime({shared, writeBlocked: true}).state().analytics, false);
});

test('choices under the old micro_consent_v2 key are not carried over and are removed, unless that key is in use', () => {
  const old = () => new Map([['micro_consent_v2', saved()], ['micro_consent_v2:region', 'eu'], ['other', 'kept']]);
  const shared = {values: old(), tabs: [], queue: []};
  const session = new Map([['micro_consent_v2:dismissed', '1']]);
  const app = runtime({shared, session});
  assert.equal(app.state().analytics, false, 'the visitor chooses again');
  assert.deepEqual([...shared.values.keys()], ['other'], 'old records removed, nothing else');
  assert.equal(session.size, 0);
  app.window.MicroConsent.setConsent({analytics: true});
  assert.ok(shared.values.has('check_consent_v1'), 'new choices go under check_consent_v1');

  const kept = {values: old(), tabs: [], queue: []};
  const keptSession = new Map([['micro_consent_v2:dismissed', '1']]);
  const legacy = runtime({config: {storageKey: 'micro_consent_v2'}, shared: kept, session: keptSession});
  assert.equal(legacy.state().analytics, true, 'a site that keeps the old key keeps its visitors’ choices');
  assert.deepEqual([...kept.values.keys()].sort(), ['micro_consent_v2', 'micro_consent_v2:region', 'other']);
  assert.equal(keptSession.size, 1);
  assert.deepEqual(legacy.operations.filter(entry => entry[0] === 'remove').map(entry => entry[1]), ['micro_consent_v2:probe'],
    'only the writability probe is removed; the key in use is never deleted');

  const custom = {values: old(), tabs: [], queue: []};
  runtime({config: {storageKey: 'my_site_consent'}, shared: custom});
  assert.equal(custom.values.size, 3, 'a custom key leaves other records alone');

  const server = {values: new Map([['micro_consent_v2:site-1', saved()], ['micro_consent_v2:site-2', saved()]]), tabs: [], queue: []};
  runtime({config: {storageKey: 'check_consent_v1:site-1'}, shared: server});
  assert.deepEqual([...server.values.keys()], ['micro_consent_v2:site-2'], 'a per-site key removes only its own old record');
});

test('invalid static configuration fails closed including trailing-newline endpoint and category', () => {
  for (const config of [null, [], {respectGpc: 'false'}, {consentLifetimeDays: 0}, {categories: ['analytics', 'constructor']}, {categories: ['analytics', 'marketing\n']}, {formspreeEndpoint: 'https://formspree.io/f/abc\n'}, {formspreeEndpoint: 'https://formspree.io.evil.test/f/abc'}, {formspreeEndpoint: 'https://formspree.io/f/abc?secret=value'}, {privacyPolicyUrl: 'javascript:alert(1)'}, {get categories() { throw Error('Do not read getter'); }}]) {
    const app = runtime({config}); app.window.MicroConsent.setConsent({analytics: true, marketing: true});
    assert.equal(app.state().analytics, false); assert.equal(app.byId('mc-request-form'), undefined); assert.equal(app.requests.length, 0);
  }
});

test('GPC and separate visitor opt-out suppress marketing without granting analytics', () => {
  const app = runtime({gpc: true});
  assert.equal(app.state().doNotSell, true); assert.equal(app.state().analytics, false);
  app.window.MicroConsent.setConsent({analytics: true, marketing: true, doNotSell: false});
  assert.equal(app.state().analytics, true); assert.equal(app.state().marketing, false); assert.equal(app.state().gpc, true);
  assert.equal(app.byId('mc-category-marketing').disabled, true); assert.equal(app.byId('mc-do-not-sell').disabled, true);
  const manual = runtime(); manual.window.MicroConsent.setConsent({analytics: true, marketing: true, doNotSell: true});
  manual.window.MicroConsent.setConsent({analytics: true, marketing: true});
  assert.equal(manual.state().doNotSell, true); assert.equal(manual.state().marketing, false);
  manual.window.MicroConsent.setConsent({marketing: true, doNotSell: false}); assert.equal(manual.state().marketing, true);
});

test('queued cross-tab grants never resurrect a newer withdrawal or loop on preference writes', () => {
  const shared = {values: new Map(), tabs: [], queue: []};
  const first = runtime({shared}), second = runtime({shared}); const received = [];
  second.window.MicroConsent.subscribe(state => received.push(state.analytics));
  first.window.MicroConsent.setConsent({analytics: true});
  first.window.MicroConsent.setConsent({analytics: false});
  first.drain();
  assert.ok(received.length >= 2); assert.ok(received.every(value => value === false));
  assert.equal(second.state().analytics, false);
  assert.equal([...first.operations, ...second.operations].filter(entry => entry[0] === 'set' && entry[1] === 'check_consent_v1').length, 2);
});

test('expiry autonomously withdraws real tracker and tag grants across capped timer intervals', () => {
  const app = runtime({trackerConfig: true}); app.bridge(); app.loadTracker();
  const fired = []; app.window.Library = {record: () => fired.push('event')};
  app.loadTags([{id: 'event', type: 'call', method: 'Library.record', args: [], consent: 'analytics', trigger: {type: 'document_event', event: 'action'}}]);
  app.window.MicroConsent.setConsent({analytics: true});
  app.document.dispatchEvent({type: 'action'}); assert.equal(fired.length, 1);
  assert.equal(app.window.Aggregate.consent, true);
  let segments = 0;
  while (app.timers.size) {
    const [id, timer] = app.timers.entries().next().value;
    // The actual tracker also schedules its initial page view at zero delay.
    if (timer.delay === 0) { app.timers.delete(id); timer.fn(); continue; }
    assert.ok(timer.delay > 0 && timer.delay <= 2147483647); app.timers.delete(id); app.clock.now += timer.delay; timer.fn();
    assert.ok(++segments < 12, 'Long-lived consent must eventually expire');
  }
  assert.ok(segments > 1); assert.equal(app.window.Aggregate.consent, false);
  app.document.dispatchEvent({type: 'action'}); assert.equal(fired.length, 1);
  app.window.Aggregate.emit('after_expiry');
  assert.equal(app.requests.at(-1).payload.consentState, 'denied');
  assert.equal([...app.shared.values.keys()].some(key => /visitor/i.test(key)), false);
  assert.equal(app.session.size, 0); assert.equal(app.cookies.size, 0);
});

test('Aggregate bridge supports either CMP order and actual tag manager before/after bridge', () => {
  for (const order of ['bridge-first', 'cmp-first', 'tags-first']) {
    const app = runtime({load: false, trackerConfig: true}); const fired = []; app.window.Library = {record: () => fired.push('event')};
    const tags = [{id: 'event', type: 'call', method: 'Library.record', args: [], consent: 'analytics', trigger: {type: 'document_event', event: 'action'}}];
    if (order === 'tags-first') app.loadTags(tags);
    if (order === 'bridge-first') { app.bridge(); app.load(); } else { app.load(); app.bridge(); }
    if (order !== 'tags-first') app.loadTags(tags);
    app.loadTracker(); app.document.dispatchEvent({type: 'action'}); assert.equal(fired.length, 0);
    app.window.MicroConsent.setConsent({analytics: true}); app.document.dispatchEvent({type: 'action'}); assert.equal(fired.length, 1);
    app.window.Aggregate.emit('accepted'); assert.equal(app.requests.at(-1).payload.consentState, 'granted');
    app.window.MicroConsent.setConsent({}); app.document.dispatchEvent({type: 'action'}); assert.equal(fired.length, 1);
    app.window.Aggregate.emit('withdrawn'); assert.equal(app.requests.at(-1).payload.consentState, 'denied');
  }
  const existing = {getState: () => ({analytics: false})}; const app = runtime({existingCmp: existing}); app.bridge();
  assert.equal(app.window.AggregateConsent, existing); assert.equal(app.window.Aggregate, undefined);
});

test('Google adapter synchronously denies before initialization, updates only strict grants, and loads no script', () => {
  for (const before of [true, false]) {
    const app = runtime({load: false, gpc: true});
    if (before) app.google(); else app.load();
    if (before) app.load(); else app.google();
    // gtag() commands; the banner's own change events are plain objects in between.
    const commands = () => Array.from(app.window.dataLayer).filter(entry => !entry.event).map(entry => Array.from(entry));
    assert.equal(commands()[0][1], 'default'); assert.ok(Object.values(commands()[0][2]).every(value => value === 'denied'));
    app.window.MicroConsent.setConsent({analytics: true, marketing: true});
    assert.deepEqual(clean(commands().at(-1)[2]), {analytics_storage: 'granted', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied'});
    // The consent update comes before the event, so tags it triggers see the new state.
    // check_consent_ready when the adapter made the dataLayer after the banner started.
    const last = clean(app.window.dataLayer.at(-1));
    assert.equal(last.event, before ? 'check_consent_update' : 'check_consent_ready');
    assert.deepEqual(last.check_consent, {analytics: true, functional: false, marketing: false, doNotSell: true, gpc: true});
    app.window.MicroConsent.setConsent({analytics: 'true', marketing: 'true'});
    assert.ok(Object.values(commands().at(-1)[2]).every(value => value === 'denied'));
    assert.equal(app.all.some(node => node.tagName === 'SCRIPT'), false); assert.equal(app.requests.length, 0);
  }
});

test('keyboard controls preserve focus, expose labelled inputs, and close without granting', () => {
  const app = runtime({config: {name: '<img src=x>', formspreeEndpoint: 'https://formspree.io/f/abc'}});
  app.text('Privacy choices').focus(); app.window.MicroConsent.open();
  assert.equal(app.document.activeElement, app.byId('mc-dialog-title'));
  app.byId('mc-preferences').children.find(node => node.className === 'mc-links').children.find(node => node.textContent === 'Make a privacy request').dispatchEvent({type: 'click'});
  assert.equal(app.document.activeElement, app.byId('mc-requests-title')); assert.equal(app.byId('mc-preferences').hidden, true);
  assert.equal(app.byId('mc-dialog-title').hidden, true); assert.equal(app.byId('mc-dialog').attributes['aria-labelledby'], 'mc-requests-title');
  app.byId('mc-dialog').dispatchEvent({type: 'keydown', key: 'Escape'});
  assert.equal(app.document.activeElement, app.byId('mc-banner-title'), 'the button that had focus is hidden while the banner shows'); assert.equal(app.state().analytics, false);
  for (const input of app.all.filter(node => ['INPUT', 'SELECT', 'TEXTAREA'].includes(node.tagName))) assert.ok(app.all.some(label => label.tagName === 'LABEL' && label.htmlFor === input.id));
  assert.equal(app.all.some(node => node.tagName === 'IMG'), false);
});

test('Formspree receives only explicitly submitted fields, with omitted credentials and referrer', async () => {
  let resolve; const pending = new Promise(done => { resolve = done; });
  const app = runtime({config: {formspreeEndpoint: 'https://formspree.io/f/abc', privacyPolicyUrl: 'https://site.example/privacy'}, fetch: () => pending});
  app.window.MicroConsent.openRequests(); assert.equal(app.requests.length, 0);
  app.byId('mc-request-email').value = 'person@example.test'; app.byId('mc-request-request_type').value = 'delete'; app.byId('mc-request-message').value = 'Please review this request.';
  app.byId('mc-request-form').dispatchEvent({type: 'submit'}); app.byId('mc-request-form').dispatchEvent({type: 'submit'});
  assert.equal(app.requests.length, 1);
  assert.deepEqual(app.requests[0].payload, {email: 'person@example.test', request_type: 'delete', message: 'Please review this request.'});
  assert.equal(app.requests[0].credentials, 'omit'); assert.equal(app.requests[0].referrerPolicy, 'no-referrer');
  assert.equal(app.shared.values.size, 0); assert.equal(app.text('Submit privacy request').disabled, true);
  resolve({ok: true}); await new Promise(setImmediate);
  assert.match(app.byId('mc-request-status').textContent, /submission does not erase stored data/);
  assert.equal(app.byId('mc-request-email').value, ''); assert.equal(app.text('Submit privacy request').disabled, false);
});

test('invalid and failed Formspree submissions retain user input and never alter consent', async () => {
  const app = runtime({config: {formspreeEndpoint: 'https://formspree.io/f/abc'}, fetch: () => Promise.reject(Error('private server response'))});
  app.byId('mc-request-form').dispatchEvent({type: 'submit'}); assert.equal(app.requests.length, 0);
  app.byId('mc-request-email').value = 'person@example.test'; app.byId('mc-request-message').value = 'x'.repeat(2001);
  app.byId('mc-request-form').dispatchEvent({type: 'submit'}); assert.equal(app.requests.length, 0);
  app.byId('mc-request-message').value = 'Request text'; app.byId('mc-request-form').dispatchEvent({type: 'submit'});
  await new Promise(setImmediate);
  assert.equal(app.byId('mc-request-email').value, 'person@example.test');
  assert.match(app.byId('mc-request-status').textContent, /could not be submitted/);
  assert.doesNotMatch(app.byId('mc-request-status').textContent, /private server response/);
  assert.equal(app.state().analytics, false); assert.equal(app.text('Submit privacy request').disabled, false);
});

const grantKey = 'gsk_' + '0123456789abcdef0123456789abcdef01234567';
const grantConfig = (extra = {}) => ({grantUrl: 'https://privacy.example/grant/', grantSiteKey: grantKey, ...extra});
const grantForm = app => {
  app.byId('mc-request-email').value = ' person@example.test '; app.byId('mc-request-request_type').value = 'opt-out';
  app.byId('mc-request-message').value = ' Please stop. '; app.byId('mc-request-form').dispatchEvent({type: 'submit'});
};

test('GRANT receives the exact intake request: JSON with the site key, opt_out, no cookies, origin-only referrer', async () => {
  let resolve; const pending = new Promise(done => { resolve = done; });
  const app = runtime({config: grantConfig({privacyPolicyUrl: 'https://site.example/privacy'}), fetch: () => pending});
  assert.equal(app.all.some(node => node.className === 'mc-error'), false);
  app.window.MicroConsent.openRequests(); assert.equal(app.requests.length, 0, 'opening the form sends nothing');
  assert.equal(app.byId('mc-request-form').action, undefined, 'the form has no native fallback address');
  grantForm(app); app.byId('mc-request-form').dispatchEvent({type: 'submit'});
  assert.equal(app.requests.length, 1);
  const request = app.requests[0];
  assert.equal(request.url, 'https://privacy.example/grant/intake/privacy-requests');
  assert.deepEqual(Object.keys(request.payload), ['site_key', 'kind', 'email', 'name', 'details', 'website']);
  assert.deepEqual(request.payload, {site_key: grantKey, kind: 'opt_out', email: 'person@example.test', name: '', details: 'Please stop.', website: ''});
  assert.equal(typeof request.body, 'string');
  assert.deepEqual(clean(request.headers), {'Content-Type': 'application/json'});
  for (const [key, value] of Object.entries({method: 'POST', mode: 'cors', credentials: 'omit', cache: 'no-store', referrerPolicy: 'strict-origin'})) assert.equal(request[key], value, key);
  assert.doesNotMatch(request.body, /private-context|not-to-be-sent|micro_consent/);
  assert.equal(app.text('Submit privacy request').disabled, true);
  assert.equal(app.byId('mc-request-status').textContent, 'Sending your request to this website’s GRANT install…');
  resolve({status: 202, ok: true}); await new Promise(setImmediate);
  assert.match(app.byId('mc-request-status').textContent, /^Check your email: this website’s GRANT install sent you a link to confirm/);
  assert.equal(app.byId('mc-request-email').value, ''); assert.equal(app.byId('mc-request-message').value, '');
  assert.equal(app.text('Submit privacy request').disabled, false);
  assert.equal(app.operations.length, 0); assert.equal(app.session.size, 0); assert.equal(app.cookies.size, 0);
  assert.equal(app.window.dataLayer, undefined); assert.equal(app.state().analytics, false);
  for (const kind of ['access', 'delete', 'correct']) {
    const each = runtime({config: grantConfig()});
    each.byId('mc-request-email').value = 'person@example.test'; each.byId('mc-request-request_type').value = kind;
    each.byId('mc-request-form').dispatchEvent({type: 'submit'});
    assert.equal(each.requests[0].payload.kind, kind);
  }
});

test('GRANT 422 shows its explanation as plain text; other answers and network errors keep the entries', async () => {
  const answers = [
    [() => Promise.resolve({status: 422, json: () => Promise.resolve({error: '  <b>This website is not allowed</b> ' + 'x'.repeat(1200)})}), /^<b>This website is not allowed<\/b> x+$/],
    [() => Promise.resolve({status: 422, json: () => Promise.resolve({error: ''})}), /could not be submitted/],
    [() => Promise.resolve({status: 422, json: () => Promise.reject(Error('not json'))}), /could not be submitted/],
    [() => Promise.resolve({status: 200, ok: true}), /could not be submitted/],
    [() => Promise.resolve({status: 201, ok: true}), /could not be submitted/],
    [() => Promise.resolve({status: 500, ok: false, json: () => Promise.resolve({error: 'private server detail'})}), /could not be submitted/],
    [() => Promise.reject(Error('private network detail')), /could not be submitted/],
    [() => { throw Error('private synchronous detail'); }, /could not be submitted/]
  ];
  for (const [fetch, expected] of answers) {
    const app = runtime({config: grantConfig(), fetch});
    grantForm(app); await new Promise(setImmediate); await new Promise(setImmediate);
    const shownText = app.byId('mc-request-status').textContent;
    assert.match(shownText, expected); assert.ok(shownText.length <= 1000);
    assert.doesNotMatch(shownText, /private/);
    assert.equal(app.byId('mc-request-email').value, ' person@example.test ');
    assert.equal(app.byId('mc-request-message').value, ' Please stop. ');
    assert.equal(app.text('Submit privacy request').disabled, false);
    assert.equal(app.all.some(node => node.tagName === 'B'), false);
    assert.equal(app.state().analytics, false); assert.equal(app.operations.length, 0);
  }
});

test('GRANT form has a labelled honeypot people never reach, sent as website', () => {
  const app = runtime({config: grantConfig()});
  const trap = app.byId('mc-request-website');
  assert.equal(trap.name, 'website'); assert.equal(trap.tabIndex, -1); assert.equal(trap.autocomplete, 'off');
  assert.equal(trap.parentElement.className, 'mc-request-trap'); assert.equal(trap.parentElement.getAttribute('aria-hidden'), 'true');
  assert.ok(app.all.some(node => node.tagName === 'LABEL' && node.htmlFor === trap.id));
  app.window.MicroConsent.openRequests();
  assert.equal(app.byId('mc-dialog').querySelectorAll().filter(node => node.tabIndex !== -1).includes(trap), false);
  trap.value = 'https://spam.example'; grantForm(app);
  assert.equal(app.requests[0].payload.website, 'https://spam.example');
  const formspree = runtime({config: {formspreeEndpoint: 'https://formspree.io/f/abc'}});
  assert.equal(formspree.byId('mc-request-website'), undefined, 'the Formspree form is unchanged');
});

test('each provider shows only its own wording, and region and banner overrides still apply', () => {
  const formspreeLines = /Formspree/;
  const grant = runtime({config: grantConfig()});
  grant.window.MicroConsent.openRequests();
  const disclosure = grant.byId('mc-request-disclosure').textContent;
  assert.match(disclosure, /to this website’s GRANT install/); assert.match(disclosure, /emails you a link to confirm/);
  assert.match(disclosure, /No visitor identifier or page address is added/);
  assert.equal(grant.all.some(node => formspreeLines.test(node.textContent)), false, 'Formspree is never named for GRANT');
  const formspree = runtime({config: {formspreeEndpoint: 'https://formspree.io/f/abc'}});
  assert.match(formspree.byId('mc-request-disclosure').textContent, /^Submitting this form sends your email address, request type, and optional message to Formspree/);
  assert.equal(formspree.all.some(node => /GRANT/.test(node.textContent)), false);

  // A Formspree override never shows for GRANT; GRANT's own overrides do, per region too.
  const regions = [{id: 'eu', name: 'Europe', text: {requestGrantDisclosure: 'EU: GRANT for this website receives your request.'}}, {id: 'us', name: 'United States', default: true}];
  const overridden = runtime({config: grantConfig({text: {requestDisclosure: 'Sent to Formspree.', requestGrantSending: 'Sending to GRANT.'}, regions, defaultRegion: 'eu'})});
  assert.equal(overridden.all.some(node => node.className === 'mc-error'), false);
  assert.equal(overridden.byId('mc-request-disclosure').textContent, 'EU: GRANT for this website receives your request.');
  grantForm(overridden); assert.equal(overridden.byId('mc-request-status').textContent, 'Sending to GRANT.');
  const us = runtime({config: grantConfig({regions, defaultRegion: 'us'})});
  assert.match(us.byId('mc-request-disclosure').textContent, /^Submitting this form sends your email address, request type, and optional message to this website’s GRANT install/);
});

test('GRANT settings fail closed when malformed, half set, or beside Formspree', () => {
  for (const config of [
    grantConfig({grantUrl: 'http://privacy.example'}), grantConfig({grantUrl: 'https://privacy.example/?site=1'}), grantConfig({grantUrl: 'https://privacy.example/#x'}),
    grantConfig({grantUrl: 'https://user:pass@privacy.example'}), grantConfig({grantUrl: 'https://privacy.example/\n'}), grantConfig({grantUrl: 'privacy.example'}),
    grantConfig({grantSiteKey: 'gsk_short'}), grantConfig({grantSiteKey: grantKey.toUpperCase()}), grantConfig({grantSiteKey: grantKey + '\n'}), grantConfig({grantSiteKey: 7}),
    {grantUrl: 'https://privacy.example'}, {grantSiteKey: grantKey}, grantConfig({formspreeEndpoint: 'https://formspree.io/f/abc'})
  ]) {
    const app = runtime({config}); app.window.MicroConsent.setConsent({analytics: true});
    assert.equal(app.state().analytics, false, JSON.stringify(config));
    assert.ok(app.all.some(node => node.className === 'mc-error'));
    assert.equal(app.byId('mc-request-form'), undefined); assert.equal(app.byId('mc-requests'), undefined); assert.equal(app.requests.length, 0);
  }
  const off = runtime({config: {grantUrl: '', grantSiteKey: '', formspreeEndpoint: ''}});
  assert.equal(off.all.some(node => node.className === 'mc-error'), false); assert.equal(off.byId('mc-request-form'), undefined);
});

const configFile = fs.readFileSync(path.join(base, 'micro-consent-dropins/consent-config.js'), 'utf8');
function configFrom(source) {
  const sandbox = {window: {}};
  vm.runInNewContext(source, sandbox);
  return clean(sandbox.window.SubschemaCheckConfig);
}
const shown = app => app.all.filter(node => node.textContent && node.tagName !== 'STYLE').map(node => node.tagName + ':' + node.textContent);
const buttonsIn = (app, parent) => parent.children.filter(node => node.tagName === 'DIV' && node.className === 'mc-actions')[0].children.map(node => node.textContent);

test('the shipped config file is valid, and uncommenting every option reproduces the defaults exactly', () => {
  const shipped = configFrom(configFile);
  assert.deepEqual(Object.keys(shipped), ['name', 'privacyPolicyUrl', 'formspreeEndpoint', 'grantUrl', 'grantSiteKey', 'categories', 'respectGpc', 'consentLifetimeDays', 'revision', 'storageKey', 'aggregateNamespace', 'text', 'theme', 'buttons']);
  const plain = runtime({config: shipped});
  assert.equal(plain.all.some(node => node.className === 'mc-error'), false);
  assert.equal(plain.text('Example website: privacy choices').tagName, 'H2');

  const everything = configFrom(configFile.replace(/^(\s*)\/\/ (\w+: .*)$/gm, '$1$2'));
  assert.ok(Object.keys(everything.text).length >= 42, 'every wording key is listed in the file');
  assert.deepEqual(Object.keys(everything.theme).length, 7);
  assert.deepEqual(everything.buttons, {show: ['reject', 'accept', 'manage'], reopen: 'bottom-left'});
  const explicit = runtime({config: everything});
  assert.equal(explicit.all.some(node => node.className === 'mc-error'), false);
  assert.deepEqual(shown(explicit), shown(plain), 'listed values equal the built-in defaults');
  const root = explicit.all.find(node => node.className === 'mc-root');
  assert.equal(root.style.properties['--mc-button-text'], '#202124');
  assert.equal(root.style.properties['--mc-background'], '#FFFFFF');
});

test('configured wording, colors, button order and reopen position are applied as plain text and CSS variables', () => {
  const app = runtime({config: {
    name: 'Shop', consentLifetimeDays: 30, categories: ['analytics', 'ad-tools'], formspreeEndpoint: 'https://formspree.io/f/abc123',
    text: {title: 'Cookies at {name}', description: '<b>Not markup</b>', details: [], accept: 'Yes', reject: 'No', manage: 'Choose', save: 'Keep',
      reopen: 'Cookies', storageNotice: 'Kept {days} days.', categories: {'ad-tools': 'Advertising'}, requestAccess: 'See my data'},
    theme: {background: '#102030', text: '#fff', accent: '#9CC8FF', buttonBackground: '#FFFFFF', buttonText: '#102030', buttonBorder: '#FFFFFF'},
    buttons: {show: ['manage', 'accept', 'reject'], reopen: 'bottom-right'}
  }});
  assert.equal(app.all.some(node => node.className === 'mc-error'), false);
  const banner = app.all.find(node => node.className === 'mc-banner');
  assert.deepEqual(banner.children.filter(node => node.tagName === 'P').map(node => node.textContent), ['<b>Not markup</b>']);
  assert.equal(banner.children[0].className, 'mc-close', 'the close button comes first');
  assert.equal(banner.children[1].textContent, 'Cookies at Shop');
  assert.deepEqual(buttonsIn(app, banner), ['Choose', 'Yes', 'No']);
  assert.deepEqual(buttonsIn(app, app.byId('mc-preferences')), ['Keep', 'Yes', 'No'], 'manage becomes save in the dialog');
  assert.ok(app.text('Kept 30 days.'));
  assert.ok(app.text('Advertising'));
  assert.ok(app.text('Analytics (enhanced details when connected to the analytics tracker)'));
  assert.ok(app.text('See my data'));
  const opener = app.all.find(node => String(node.className).includes('mc-open'));
  assert.equal(opener.className, 'mc-button mc-open mc-open--right');
  assert.equal(opener.textContent, 'Cookies');
  assert.deepEqual(app.all.find(node => node.className === 'mc-root').style.properties, {
    '--mc-background': '#102030', '--mc-text': '#FFFFFF', '--mc-accent': '#9CC8FF', '--mc-button-background': '#FFFFFF', '--mc-button-text': '#102030', '--mc-button-border': '#FFFFFF'
  });

  const minimal = runtime({config: {buttons: {show: ['reject', 'accept'], reopen: 'hidden'}}});
  assert.deepEqual(buttonsIn(minimal, minimal.all.find(node => node.className === 'mc-banner')), ['Reject optional categories', 'Accept optional categories']);
  assert.deepEqual(buttonsIn(minimal, minimal.byId('mc-preferences')), ['Reject optional categories', 'Accept optional categories', 'Save selected choices']);
  assert.equal(minimal.all.find(node => String(node.className).includes('mc-open')).hidden, true);
  minimal.window.MicroConsent.open();
  assert.equal(minimal.byId('mc-dialog').open, true, 'the API still opens preferences');
});

test('colors that fail are left out with a warning, and the rest of the settings still apply', () => {
  for (const theme of [{accent: 'red'}, {shadow: '#000000'}, {text: '#999999'}, {buttonBorder: '#FFFFFF'}, {background: '#000; display:none'}, ['#000000']]) {
    const app = runtime({config: {name: 'Shop', theme}});
    assert.equal(app.all.some(node => node.className === 'mc-error'), false, JSON.stringify(theme));
    assert.equal(app.live(node => node.id === 'mc-banner-title')[0].textContent, 'Shop: privacy choices');
    assert.equal(app.all.find(node => node.className === 'mc-root').style.properties['--mc-background'], undefined, 'no partial theme');
    const warning = app.logs.find(entry => entry[0] === 'warn');
    assert.match(warning[1], /^CHECK by Subschema: window\.SubschemaCheckConfig: Left out the theme colors because .*; the banner uses its default colors\.$/);
    app.window.MicroConsent.setConsent({analytics: true});
    assert.equal(app.state().analytics, true, 'the choice still saves');
  }
  // From GTM, the rest of the tag's settings replace the page config; only the colors stay at their defaults.
  const gtm = runtime({mode: 'gtm', config: {name: 'Page Site'}});
  gtm.window.subschemaCheckQueue.push(gtmConfig({theme: {background: '#102030', text: '#14202F'}}));
  assert.equal(gtm.live(node => node.id === 'mc-banner-title')[0].textContent, 'GTM Site: privacy choices');
  assert.match(gtm.logs.find(entry => entry[0] === 'warn')[1], /GTM config: Left out the theme colors because text on background has 1(\.\d)?:1 contrast; it needs 4\.5:1/);
  assert.equal(gtm.logs.some(entry => entry[0] === 'error'), false);
});

test('invalid wording or buttons fail closed like any other invalid setting', () => {
  for (const config of [
    {text: {footer: 'x'}}, {text: {accept: ''}}, {text: {accept: 'Line\nbreak'}}, {text: {accept: 'é'.repeat(61)}}, {text: {description: 'x'.repeat(1001)}},
    {text: {details: ['a', 'b', 'c', 'd', 'e']}}, {text: {details: 'one'}}, {text: {categories: {Analytics: 'x'}}}, {text: {categories: {none: 'x'}}}, {text: ['x']},
    {buttons: {show: ['accept', 'manage']}}, {buttons: {show: ['reject']}}, {buttons: {show: ['reject', 'reject', 'accept']}}, {buttons: {show: ['reject', 'save']}},
    {buttons: {reopen: 'top'}}, {buttons: {other: true}}, {buttons: ['reject']}
  ]) {
    const app = runtime({config});
    assert.ok(app.all.some(node => node.className === 'mc-error'), JSON.stringify(config));
    app.text('Accept optional categories') && assert.equal(app.text('Accept optional categories').disabled, true);
    app.window.MicroConsent.setConsent({analytics: true});
    assert.equal(app.state().analytics, false, JSON.stringify(config));
  }
});

test('multiple regions render region selector, switch wording and handle implicit vs explicit consent', () => {
  const regions = [
    {
      id: 'eu',
      name: 'Europe',
      consentType: 'explicit',
      default: true,
      text: {title: 'EU Cookies', description: 'Under GDPR, cookies start denied.', accept: 'Accept EU'}
    },
    {
      id: 'us',
      name: 'United States',
      consentType: 'implicit',
      default: false,
      text: {title: 'US Cookies', description: 'Notice of tracking.', accept: 'Got it US', reject: 'Opt out US'}
    }
  ];

  const app = runtime({config: {name: 'Test Store', regions}});
  const select = app.all.find(node => node.id === 'mc-region-select');
  assert.ok(select, 'Region select dropdown rendered');
  assert.equal(select.children.length, 2);
  assert.equal(app.window.MicroConsent.getRegion(), 'eu');

  const banner = app.all.find(node => node.className === 'mc-banner');
  assert.equal(banner.children.find(node => node.tagName === 'H2').textContent, 'EU Cookies');
  assert.equal(app.state().analytics, false, 'Explicit mode starts denied');

  // Switch to US (implicit mode)
  select.value = 'us';
  select.dispatchEvent({type: 'change'});
  assert.equal(app.window.MicroConsent.getRegion(), 'us');
  assert.equal(banner.children.find(node => node.tagName === 'H2').textContent, 'US Cookies');
  assert.equal(app.state().analytics, true, 'Implicit mode starts granted');

  // Opt out in US mode
  const optOutBtn = app.text('Opt out US');
  assert.ok(optOutBtn);
  optOutBtn.dispatchEvent({type: 'click'});
  assert.equal(app.state().analytics, false, 'Opting out in implicit mode withdraws consent');
});

const closeOf = app => app.all.find(node => node.className === 'mc-close');
const bannerOf = app => app.all.find(node => node.className === 'mc-banner');
const region = consentType => ({regions: [{id: 'here', name: 'Here', consentType, default: true}]});

test('without regions the standalone close button rejects every optional category and saves that choice', () => {
  const app = runtime();
  const close = closeOf(app);
  assert.equal(close.tagName, 'BUTTON');
  assert.equal(close.type, 'button');
  assert.equal(close.textContent, '×');
  assert.equal(close.attributes['aria-label'], 'Reject optional categories and close');
  assert.equal(close.title, 'Reject optional categories and close');
  close.dispatchEvent({type: 'click'});
  assert.equal(bannerOf(app).hidden, true);
  assert.deepEqual(app.state(), {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false});
  const record = JSON.parse(app.shared.values.get('check_consent_v1'));
  assert.deepEqual(record.choices, {analytics: false, functional: false, marketing: false});
  assert.equal(app.session.size, 0);
  assert.equal(bannerOf(runtime({shared: app.shared})).hidden, true, 'the rejection is remembered');
});

test('standalone explicit_us and implicit_us closes hide the banner for the tab session without saving', () => {
  for (const [type, analytics] of [['explicit_us', false], ['implicit_us', true], ['implicit', true]]) {
    const app = runtime({config: region(type)});
    assert.equal(closeOf(app).attributes['aria-label'], 'Close this notice', type);
    assert.equal(app.state().analytics, analytics, type);
    closeOf(app).dispatchEvent({type: 'click'});
    assert.equal(bannerOf(app).hidden, true, type);
    assert.equal(app.state().analytics, analytics, type + ' keeps its default consent');
    assert.equal(app.shared.values.has('check_consent_v1'), false, type + ' saves no choice');
    assert.deepEqual([...app.session], [['check_consent_v1:dismissed', '1']]);
    assert.equal(app.document.activeElement, app.all.find(node => String(node.className).includes('mc-open')));
    app.window.dispatchEvent({type: 'focus'});
    assert.equal(bannerOf(app).hidden, true, type + ' stays hidden when the state is rendered again');

    const sameTab = runtime({config: region(type), session: app.session});
    assert.equal(bannerOf(sameTab).hidden, true, type + ' stays closed in the same tab');
    sameTab.window.MicroConsent.open();
    assert.equal(sameTab.byId('mc-dialog').open, true, 'preferences still open');
    assert.equal(bannerOf(runtime({config: region(type)})).hidden, false, type + ' returns in a new tab session');
  }
});

test('a standalone US-style dismissal does not hide an EU-style banner', () => {
  const regions = [
    {id: 'us', name: 'United States', consentType: 'explicit_us', default: true},
    {id: 'eu', name: 'Europe', consentType: 'explicit_eu', text: {dismissReject: 'Reject and close (EU)'}}
  ];
  const app = runtime({config: {regions}});
  closeOf(app).dispatchEvent({type: 'click'});
  assert.equal(bannerOf(app).hidden, true);
  app.window.MicroConsent.setRegion('eu');
  assert.equal(closeOf(app).attributes['aria-label'], 'Reject and close (EU)');
  const reloaded = runtime({config: {regions}, shared: {values: app.shared.values, tabs: [], queue: []}, session: app.session});
  assert.equal(reloaded.window.MicroConsent.getRegion(), 'eu');
  assert.equal(bannerOf(reloaded).hidden, false);
});

test('standalone regions accept the three consent types and the older names, and reject others', () => {
  for (const type of ['implicit_us', 'explicit_us', 'explicit_eu', 'explicit', 'implicit']) {
    assert.equal(runtime({config: region(type)}).all.some(node => node.className === 'mc-error'), false, type);
  }
  for (const type of ['eu', 'opt_in', '', true]) {
    assert.equal(runtime({config: region(type)}).all.some(node => node.className === 'mc-error'), true, String(type));
  }
});

test('standalone banner-wide consent type, close button and default-on categories', () => {
  const implicit = runtime({config: {consentType: 'implicit_us', defaultGranted: ['analytics', 'functional']}});
  assert.equal(implicit.all.some(node => node.className === 'mc-error'), false);
  assert.deepEqual(implicit.state(), {analytics: true, functional: true, marketing: false, doNotSell: false, gpc: false});
  assert.equal(closeOf(implicit).attributes['aria-label'], 'Close this notice');

  const hidden = runtime({config: {closeButton: 'hidden'}});
  assert.equal(closeOf(hidden).hidden, true);
  closeOf(hidden).dispatchEvent({type: 'click'});
  assert.equal(bannerOf(hidden).hidden, false);
  assert.equal(hidden.shared.values.size, 0);

  const regional = runtime({config: {closeButton: 'dismiss', regions: [
    {id: 'us', name: 'United States', consentType: 'implicit_us', default: true, closeButton: 'reject'},
    {id: 'eu', name: 'Europe', consentType: 'explicit_eu'}
  ]}});
  assert.equal(closeOf(regional).attributes['aria-label'], 'Reject optional categories and close');
  regional.window.MicroConsent.setRegion('eu');
  assert.equal(closeOf(regional).attributes['aria-label'], 'Close this notice', 'a region without a setting uses the banner setting');
});

test('standalone default-on categories respect GPC and never apply to explicit regions', () => {
  const gpc = runtime({gpc: true, config: {consentType: 'implicit_us', defaultGranted: ['analytics', 'marketing']}});
  assert.deepEqual(gpc.state(), {analytics: false, functional: false, marketing: false, doNotSell: true, gpc: true});
  const ignored = runtime({gpc: true, config: {consentType: 'implicit_us', respectGpc: false}});
  assert.equal(ignored.state().analytics, true);

  // The server rejects default grants on explicit regions; a hand-edited copy fails closed.
  const invalid = runtime({config: {regions: [{id: 'eu', name: 'Europe', consentType: 'explicit_eu', defaultGranted: ['analytics']}]}});
  assert.equal(invalid.all.some(node => node.className === 'mc-error'), true);
  assert.equal(invalid.state().analytics, false);
  for (const config of [{consentType: 'opt_out'}, {closeButton: 'x'}, {defaultGranted: 'analytics'}, {defaultGranted: ['none']}, {defaultRegion: 'Bad Id'}]) {
    const app = runtime({config});
    assert.equal(app.all.some(node => node.className === 'mc-error'), true, JSON.stringify(config));
  }
});

test('standalone defaultRegion picks the starting region', () => {
  const app = runtime({config: {defaultRegion: 'eu', regions: [{id: 'us', name: 'United States', consentType: 'explicit_us'}, {id: 'eu', name: 'Europe'}]}});
  assert.equal(app.window.MicroConsent.getRegion(), 'eu');
});

function waitingTag(attributes, text = '', nonce = '') {
  const list = Object.entries(attributes).map(([name, value]) => ({name, value}));
  return {attributes: list, text, nonce,
    getAttribute: name => { const entry = list.find(item => item.name === name); return entry ? entry.value : null; },
    hasAttribute: name => list.some(item => item.name === name)};
}
function pageWith(document, nodes) {
  const parent = {children: nodes.slice(), inserted: [], replaceChild(next, old) {
    const index = this.children.indexOf(old); if (index === -1) throw Error('Not a child');
    this.children[index] = next; next.parentNode = this; old.parentNode = null; this.inserted.push(next); return old;
  }};
  for (const node of nodes) node.parentNode = parent;
  document.querySelectorAll = selector => {
    assert.equal(selector, 'script[type="text/plain"][data-consent-tag]');
    return parent.children.filter(node => node.getAttribute('type') === 'text/plain' && node.getAttribute('data-consent-tag') !== null);
  };
  return parent;
}
const otherTags = [{id: 'meta-pixel', name: 'Meta Pixel', category: 'marketing'}, {id: 'chat', name: 'Support chat', category: 'functional'}];

test('both layouts hide the reopen button until the banner closes, as the built-in banner does', () => {
  const card = runtime({config: {}});
  assert.equal(card.all.find(node => node.tagName === 'SECTION').className, 'mc-banner');
  const cardOpener = card.all.find(node => /mc-open/.test(node.className));
  assert.equal(cardOpener.className, 'mc-button mc-open', 'bottom-left by default');
  assert.equal(cardOpener.hidden, true);
  card.text('Reject optional categories').dispatchEvent({type: 'click'});
  assert.equal(cardOpener.hidden, false);
  const bar = runtime({config: {layout: 'bar'}});
  const banner = bar.all.find(node => node.tagName === 'SECTION');
  const opener = bar.all.find(node => /mc-open/.test(node.className));
  assert.equal(banner.className, 'mc-banner mc-banner--bar');
  assert.equal(opener.hidden, true);
  bar.text('Reject optional categories').dispatchEvent({type: 'click'});
  assert.equal(banner.hidden, true); assert.equal(opener.hidden, false);
  const hidden = runtime({config: {layout: 'bar', buttons: {reopen: 'hidden'}}});
  hidden.text('Reject optional categories').dispatchEvent({type: 'click'});
  assert.equal(hidden.all.find(node => /mc-open/.test(node.className)).hidden, true);
  const invalid = runtime({config: {layout: 'side'}});
  assert.ok(invalid.all.some(node => node.className === 'mc-error'));
});

test('standalone other tags are named in the preferences, and must use listed categories', () => {
  const app = runtime({config: {externalTags: otherTags}});
  assert.equal(app.text('Includes: Meta Pixel').className, 'mc-category-tags');
  assert.equal(app.text('Includes: Support chat').className, 'mc-category-tags');
  const custom = runtime({config: {externalTags: otherTags, text: {categoryTags: 'Tags: {tags}'}}});
  assert.ok(custom.text('Tags: Meta Pixel'));
  for (const config of [
    {externalTags: [{id: 'x', name: 'X', category: 'social'}]},
    {externalTags: [{id: 'x', name: 'X', category: 'marketing'}, {id: 'x', name: 'Y', category: 'marketing'}]},
    {externalTags: [{id: 'x', name: 'X', category: 'marketing', src: 'https://evil.example'}]},
    {externalTags: [{id: 'x', name: 'X', category: 'none'}]},
    {externalTags: otherTags, text: {categoryTags: 'No list'}}
  ]) {
    const broken = runtime({config});
    assert.ok(broken.all.some(node => node.className === 'mc-error'), JSON.stringify(config));
    assert.equal(broken.all.some(node => node.className === 'mc-category-tags'), false);
  }
});

test('standalone waiting tags start only once their category is allowed, in order, never under GPC for marketing', () => {
  const loader = waitingTag({type: 'text/plain', 'data-consent-tag': 'meta-pixel', src: 'https://connect.example/fbevents.js'}, '', 'page-nonce');
  const init = waitingTag({type: 'text/plain', 'data-consent-tag': 'meta-pixel'}, "fbq('init', '1');", 'page-nonce');
  const chat = waitingTag({type: 'text/plain', 'data-consent-tag': 'chat', src: 'https://chat.example/c.js', async: ''});
  const app = runtime({load: false, config: {externalTags: otherTags}});
  const page = pageWith(app.document, [loader, init, chat]);
  app.load();
  assert.deepEqual(page.inserted, []);
  app.window.MicroConsent.setConsent({functional: 'true', marketing: 1});
  assert.deepEqual(page.inserted, []);
  app.window.MicroConsent.setConsent({marketing: true});
  assert.equal(page.inserted.length, 1);
  assert.deepEqual(page.inserted[0].attributes, {src: 'https://connect.example/fbevents.js'});
  assert.equal(page.inserted[0].nonce, 'page-nonce');
  page.inserted[0].dispatchEvent({type: 'load'});
  assert.equal(page.inserted[1].text, "fbq('init', '1');");
  app.window.MicroConsent.setConsent({marketing: true, functional: true});
  assert.equal(page.inserted.length, 3);
  app.window.dispatchEvent({type: 'focus'});
  assert.equal(page.inserted.length, 3, 'each tag runs once');

  const gpc = runtime({load: false, gpc: true, config: {externalTags: otherTags}});
  const gpcPage = pageWith(gpc.document, [waitingTag({type: 'text/plain', 'data-consent-tag': 'meta-pixel', src: 'https://connect.example/a.js', async: ''})]);
  gpc.load();
  gpc.window.MicroConsent.setConsent({marketing: true});
  assert.deepEqual(gpcPage.inserted, [], 'GPC keeps marketing denied');

  const invalid = runtime({load: false, config: {externalTags: otherTags, layout: 'side'}});
  const invalidPage = pageWith(invalid.document, [waitingTag({type: 'text/plain', 'data-consent-tag': 'chat', src: 'https://chat.example/c.js', async: ''})]);
  invalid.load();
  invalid.window.MicroConsent.setConsent({functional: true});
  assert.deepEqual(invalidPage.inserted, [], 'invalid settings start nothing');
});

test('standalone pushes the ready event once and deduplicated changes to an existing dataLayer, and creates none', () => {
  const app = runtime({load: false, config: {}});
  app.window.dataLayer = [];
  app.load();
  const denied = {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false};
  const deniedMode = {analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
    functionality_storage: 'denied', personalization_storage: 'denied', security_storage: 'granted'};
  const pageViewId = app.window.dataLayer[0].check_consent_page_view_id;
  assert.deepEqual(clean(app.window.dataLayer), [
    {event: 'check_consent_ready', check_consent: denied, check_consent_mode: deniedMode, check_consent_page_view_id: pageViewId}
  ]);
  app.window.dispatchEvent({type: 'focus'});
  app.window.dispatchEvent({type: 'load'});
  assert.equal(app.window.dataLayer.length, 1, 'an unchanged state and a later load push nothing');
  app.window.MicroConsent.setConsent({analytics: true});
  assert.deepEqual(app.window.dataLayer.slice(1).map(entry => entry.event), ['check_consent_update']);
  assert.equal(clean(app.window.dataLayer.at(-1)).check_consent.analytics, true);
  app.window.MicroConsent.setConsent({analytics: false});
  app.window.MicroConsent.setConsent({analytics: true});
  assert.ok(app.window.dataLayer.every(entry => /^check_consent_(ready|update)$/.test(entry.event)), 'only check_consent events, never micro_consent_update');
  assert.equal(runtime().window.dataLayer, undefined);
});

test('check_consent_update carries the previous state, the reason and newly_granted only the first time a category is granted', () => {
  const app = runtime({load: false, config: {}});
  app.window.dataLayer = [];
  app.load();
  const updates = () => clean(app.window.dataLayer).filter(entry => entry.event === 'check_consent_update');
  const api = app.window.SubschemaCheck;
  api.setConsent({analytics: true});
  let last = updates().at(-1);
  assert.deepEqual(last.check_consent_newly_granted, {analytics: true, functional: false, marketing: false});
  assert.equal(last.check_consent_previous.analytics, false);
  assert.equal(last.check_consent.analytics, true);
  assert.equal(last.check_consent_reason, 'choice');
  assert.equal(last.check_consent_mode.analytics_storage, 'granted');
  api.setConsent({analytics: false});
  last = updates().at(-1);
  assert.deepEqual(last.check_consent_newly_granted, {analytics: false, functional: false, marketing: false});
  assert.equal(last.check_consent_previous.analytics, true);
  api.setConsent({analytics: true, marketing: true});
  last = updates().at(-1);
  assert.deepEqual(last.check_consent_newly_granted, {analytics: false, functional: false, marketing: true}, 'analytics was granted before on this page');
  assert.equal(last.check_consent_mode.ad_storage, 'granted');
  api.setConsent({analytics: true, marketing: true});
  assert.equal(updates().length, 3, 'saving the same choices again pushes nothing');
  assert.equal(clean(app.window.dataLayer).filter(entry => entry.event === 'check_consent_ready').length, 1);
  const pageViews = clean(app.window.dataLayer).filter(entry =>
    (entry.event === 'check_consent_ready' && entry.check_consent.analytics === true)
    || (entry.event === 'check_consent_update' && entry.check_consent_newly_granted.analytics === true));
  assert.equal(pageViews.length, 1, 'the recommended triggers fire one page view');
});

test('a grant in the ready event is never flagged as newly granted, after an ad consent change or a withdrawal and second grant', () => {
  const shared = {values: new Map([['check_consent_v1', saved({choices: {analytics: true, functional: false, marketing: false}})]]), tabs: [], queue: []};
  const app = runtime({load: false, shared, config: {}});
  app.window.dataLayer = [];
  app.load();
  const ready = clean(app.window.dataLayer)[0];
  assert.equal(ready.event, 'check_consent_ready');
  assert.equal(ready.check_consent.analytics, true);
  app.window.SubschemaCheck.setConsent({analytics: true, marketing: true});
  app.window.SubschemaCheck.setConsent({analytics: false});
  app.window.SubschemaCheck.setConsent({analytics: true});
  const updates = clean(app.window.dataLayer).filter(entry => entry.event === 'check_consent_update');
  assert.deepEqual(updates.map(entry => entry.check_consent_newly_granted.analytics), [false, false, false],
    'an ad consent change, a withdrawal and a second grant never flag analytics');
  assert.equal(updates[0].check_consent_newly_granted.marketing, true);
  const pageViews = clean(app.window.dataLayer).filter(entry =>
    (entry.event === 'check_consent_ready' && entry.check_consent.analytics === true)
    || (entry.event === 'check_consent_update' && entry.check_consent_newly_granted.analytics === true));
  assert.equal(pageViews.length, 1);
});

test('every consent event from one page load carries the same random page view ID, new on each load and never stored', () => {
  const load = () => {
    const app = runtime({load: false, config: {}});
    app.window.dataLayer = [];
    app.load();
    app.window.SubschemaCheck.setConsent({analytics: true});
    app.window.SubschemaCheck.setConsent({analytics: true, marketing: true});
    return app;
  };
  const first = load();
  const ids = clean(first.window.dataLayer).filter(entry => /^check_consent_/.test(entry.event)).map(entry => entry.check_consent_page_view_id);
  assert.equal(ids.length, 3);
  assert.match(ids[0], /^[0-9a-f]{32}$/);
  assert.deepEqual(new Set(ids).size, 1, 'one ID for the ready event and every update');
  assert.notEqual(clean(load().window.dataLayer)[0].check_consent_page_view_id, ids[0], 'a new ID on the next load');
  assert.equal([...first.shared.values.values(), ...first.session.values()].some(value => String(value).includes(ids[0])), false, 'never stored');
  assert.equal([...first.cookies.values()].some(value => String(value).includes(ids[0])), false);
  const random = runtime({load: false, config: {}});
  random.window.dataLayer = [];
  random.window.crypto = {getRandomValues: bytes => { bytes.fill(171); return bytes; }};
  random.load();
  assert.equal(random.window.dataLayer[0].check_consent_page_view_id, 'ab'.repeat(16), 'uses the browser random source when it has one');
});

test('a dataLayer made after the banner starts still gets check_consent_ready once', () => {
  const app = runtime({config: {}});
  assert.equal(app.window.dataLayer, undefined);
  app.window.dataLayer = [];
  app.window.dispatchEvent({type: 'load'});
  app.window.dispatchEvent({type: 'load'});
  assert.deepEqual(clean(app.window.dataLayer).map(entry => entry.event), ['check_consent_ready']);
});

test('a GTM config that changes the state after the fallback is an update with reason config, not a second ready', () => {
  const shared = {values: new Map([['check_consent_v1', saved()]]), tabs: [], queue: []};
  const app = runtime({mode: 'gtm', load: false, shared, config: {gtmWaitMs: 750}});
  app.window.dataLayer = [];
  app.load();
  app.fire(750);
  app.window.subschemaCheckQueue.push(['config', {name: 'GTM Site', revision: '2'}, {source: 'gtm'}]);
  const events = clean(app.window.dataLayer).filter(entry => /^check_consent_/.test(entry.event));
  assert.deepEqual(events.map(entry => entry.event), ['check_consent_ready', 'check_consent_update']);
  assert.equal(events[1].check_consent_reason, 'config');
  assert.equal(events[1].check_consent.analytics, false);
});

const gtmConfig = (extra = {}) => ['config', {name: 'GTM Site', ...extra}, {source: 'gtm'}];
const roots = app => app.live(node => node.className === 'mc-root');
const titleOf = app => app.live(node => node.id === 'mc-banner-title')[0]?.textContent;

test('without the mode attribute the banner starts at once; an unknown mode warns and does the same', () => {
  const plain = runtime({config: {name: 'Page Site'}});
  assert.equal(roots(plain).length, 1); assert.equal(plain.timers.size, 0); assert.deepEqual(plain.logs, []);
  const odd = runtime({mode: 'GTM', config: {name: 'Page Site'}});
  assert.equal(roots(odd).length, 1);
  assert.match(odd.logs[0][1], /^CHECK by Subschema: Unknown data-subschema-check-mode "GTM"; running standalone/);
  const older = runtime({mode: 'gtm', modeAttribute: 'data-micro-consent-mode', config: {}});
  assert.equal(roots(older).length, 0, 'the older attribute spelling still waits for GTM');
  assert.equal(older.window.SubschemaCheck, older.window.MicroConsent, 'MicroConsent stays as the older API name');
});

test('GTM mode paints and grants nothing until the template config arrives, then starts with it', () => {
  const app = runtime({mode: 'gtm', load: false}); app.window.dataLayer = []; app.load();
  assert.equal(roots(app).length, 0); assert.equal(app.window.dataLayer.length, 0);
  assert.deepEqual(app.state(), {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false});
  app.window.MicroConsent.setConsent({analytics: true});
  assert.equal(app.state().analytics, false); assert.equal(app.operations.length, 0);
  assert.deepEqual([...app.timers.values()].map(timer => timer.delay), [5000]);
  app.fire(5000);
  assert.match(app.logs.at(-1)[1], /Still waiting for the GTM template config/);
  app.window.subschemaCheckQueue.push(gtmConfig());
  assert.equal(roots(app).length, 1); assert.equal(titleOf(app), 'GTM Site: privacy choices');
  assert.deepEqual(app.window.dataLayer.map(entry => entry.event), ['check_consent_ready'], 'connected tools hear once, when the banner starts');
  app.window.MicroConsent.setConsent({analytics: true}); assert.equal(app.state().analytics, true);
});

test('GTM mode falls back to the page config after gtmWaitMs, and GTM still wins in place afterwards', () => {
  const app = runtime({mode: 'gtm', config: {name: 'Page Site', gtmWaitMs: 750}});
  assert.equal(roots(app).length, 0);
  assert.deepEqual([...app.timers.values()].map(timer => timer.delay), [750]);
  app.fire(750);
  assert.equal(roots(app).length, 1); assert.equal(titleOf(app), 'Page Site: privacy choices');
  app.window.subschemaCheckQueue.push(gtmConfig());
  assert.equal(roots(app).length, 1, 'never a second banner');
  assert.equal(titleOf(app), 'GTM Site: privacy choices');
  assert.equal(app.all.filter(node => node.className === 'mc-root').length, 1, 'the same root is reused');
  const quick = runtime({mode: 'gtm', config: {}});
  assert.deepEqual([...quick.timers.values()].map(timer => timer.delay), [2000]);
  quick.window.subschemaCheckQueue.push(gtmConfig());
  assert.equal(quick.timers.size, 0, 'the fallback is cancelled once GTM answers');
  assert.equal(titleOf(quick), 'GTM Site: privacy choices');
});

test('a GTM config queued before load wins over the page config, which is never painted', () => {
  const app = runtime({queue: [gtmConfig()], config: {name: 'Page Site'}});
  assert.equal(titleOf(app), 'GTM Site: privacy choices');
  assert.equal(app.all.some(node => /Page Site/.test(node.textContent)), false);
  assert.match(app.logs[0][1], /add it so the banner waits for GTM/);
  const gtm = runtime({mode: 'gtm', queue: [gtmConfig()], config: {name: 'Page Site'}});
  assert.equal(titleOf(gtm), 'GTM Site: privacy choices'); assert.equal(gtm.timers.size, 0); assert.deepEqual(gtm.logs, []);
});

test('switching to the GTM config keeps a matching saved choice and withdraws what it no longer allows', () => {
  const app = runtime({config: {name: 'Page Site'}}); const seen = [];
  app.window.MicroConsent.setConsent({analytics: true, functional: true, marketing: true});
  app.window.MicroConsent.subscribe(state => seen.push(clean(state)));
  app.window.subschemaCheckQueue.push(gtmConfig({categories: ['analytics', 'marketing']}));
  assert.deepEqual(app.state(), {analytics: true, marketing: true, doNotSell: false, gpc: false});
  assert.deepEqual(seen, [{analytics: true, marketing: true, doNotSell: false, gpc: false}], 'one update, without the category GTM left out');
  assert.equal(app.live(node => node.className === 'mc-banner')[0].hidden, true, 'a saved choice keeps the banner closed');
  const revised = runtime({config: {}});
  revised.window.MicroConsent.setConsent({analytics: true});
  revised.window.subschemaCheckQueue.push(gtmConfig({revision: '2'}));
  assert.equal(revised.state().analytics, false, 'a new revision asks again');
  assert.equal(revised.live(node => node.className === 'mc-banner')[0].hidden, false);
});

test('a GTM config that arrives while the preferences are open waits until they close', () => {
  const app = runtime({config: {name: 'Page Site'}});
  app.window.MicroConsent.open(); const dialog = app.live(node => node.id === 'mc-dialog')[0];
  app.window.subschemaCheckQueue.push(gtmConfig());
  assert.equal(titleOf(app), 'Page Site: privacy choices'); assert.equal(app.live(node => node.id === 'mc-dialog')[0], dialog);
  dialog.dispatchEvent({type: 'keydown', key: 'Escape'});
  assert.equal(titleOf(app), 'GTM Site: privacy choices'); assert.equal(roots(app).length, 1);
});

test('second, invalid and unmarked config commands are ignored with a console message', () => {
  const app = runtime({config: {name: 'Page Site'}});
  app.window.subschemaCheckQueue.push(['config', {name: 'Unmarked'}]);
  assert.equal(titleOf(app), 'Page Site: privacy choices'); assert.match(app.logs.at(-1)[1], /without \{source: "gtm"\}/);
  app.window.subschemaCheckQueue.push(gtmConfig({respectGpc: 'yes'}));
  assert.equal(titleOf(app), 'Page Site: privacy choices'); assert.equal(app.logs.at(-1)[0], 'error');
  app.window.subschemaCheckQueue.push(gtmConfig(), gtmConfig({name: 'Later'}));
  assert.equal(titleOf(app), 'GTM Site: privacy choices'); assert.match(app.logs.at(-1)[1], /Ignored a second GTM config/);
  const waiting = runtime({mode: 'gtm', config: {name: 'Page Site'}});
  waiting.window.subschemaCheckQueue.push(gtmConfig({consentLifetimeDays: 0}));
  assert.equal(titleOf(waiting), 'Page Site: privacy choices', 'an invalid GTM config starts the page config now');
  assert.equal(waiting.timers.size, 0);
  const bare = runtime({mode: 'gtm'});
  bare.window.subschemaCheckQueue.push(gtmConfig({consentLifetimeDays: 0}));
  assert.ok(bare.live(node => node.className === 'mc-error').length, 'without a page config the denied error banner shows');
  bare.window.MicroConsent.setConsent({analytics: true}); assert.equal(bare.state().analytics, false);
});

test('the queue keeps its array, replays in order, then runs pushes at once', () => {
  const order = [], queue = [['onChange', state => order.push(['first', state.analytics])], ['alias', 'SiteConsent'], ['onChange', () => order.push(['second'])], 'junk'];
  const app = runtime({queue});
  assert.equal(app.window.subschemaCheckQueue, queue); assert.equal(queue.length, 0);
  assert.deepEqual(order, [['first', false], ['second']], 'subscribers queued before the start hear its first update once');
  const late = []; queue.push(['onChange', state => late.push(state.analytics)]);
  assert.deepEqual(late, [false], 'after the start, onChange is called at once');
  assert.equal(app.window.SiteConsent, app.window.MicroConsent);
  assert.match(app.logs.at(-1)[1], /not a command array/);
  app.window.MicroConsent.setConsent({analytics: true});
  assert.deepEqual(order.slice(2), [['first', true], ['second']]); assert.deepEqual(late, [false, true]);
  queue.push(['open']);
  assert.equal(app.live(node => node.id === 'mc-dialog')[0].open, true);
  queue.push(['launch']); assert.match(app.logs.at(-1)[1], /unknown command/);
});

test('alias never overwrites a global and accepts only plain identifiers', () => {
  const app = runtime({load: false}); app.window.Taken = 'page value'; app.load();
  const push = name => { const before = app.logs.length; app.window.subschemaCheckQueue.push(['alias', name]); return app.logs.slice(before); };
  assert.match(push('Taken')[0][1], /already exists/); assert.equal(app.window.Taken, 'page value');
  for (const name of ['1bad', 'class', 'a.b', 'x'.repeat(65), 7]) assert.match(push(name)[0][1], /not a usable global name/, String(name));
  assert.deepEqual(push('MicroConsent'), []);
  assert.deepEqual(push('Consent_1'), []); assert.equal(app.window.Consent_1, app.window.MicroConsent);
  assert.deepEqual(push('Consent_1'), [], 'repeating an alias is quiet');
});

const declaration = [
  {name: '_ga', provider: 'Google', category: 'analytics', purpose: 'Distinguishes visitors.', duration: '2 years'},
  {name: 'check_consent_v1', provider: 'This website', category: 'necessary', purpose: 'Keeps your privacy choices.', duration: '1 year'},
  {name: '<b>chat</b>', provider: 'Chat Co', category: 'functional', purpose: 'Keeps the chat open.', duration: 'Session'}
];

test('the cookie declaration is in the tracker list and fills declaration elements as text', () => {
  const app = runtime({load: false, config: {declaration}});
  const holder = app.document.createElement('div'); holder.appendChild(app.document.createElement('p'));
  const empty = app.document.createElement('div');
  app.document.querySelectorAll = selector => { assert.equal(selector, '[data-consent-declaration]'); return [holder]; };
  app.load();
  assert.equal(app.all.some(node => /^Cookies and storage: /.test(node.textContent)), false, 'no cookie list under the checkboxes');
  assert.ok(app.text('_ga (Google, 2 years): Distinguishes visitors.'));
  assert.ok(app.text('<b>chat</b> (Chat Co, Session): Keeps the chat open.'));
  assert.ok(app.text('check_consent_v1 (This website, 1 year): Keeps your privacy choices.'), 'necessary storage is listed without a choice');
  assert.equal(holder.children.length, 1);
  const wrap = holder.children[0]; assert.equal(wrap.className, 'mc-declaration-wrap'); assert.equal(wrap.attributes.role, 'region');
  const table = wrap.children[0];
  assert.equal(table.children[0].textContent, 'Cookies and similar storage');
  assert.deepEqual(table.children[1].children[0].children.map(cell => [cell.textContent, cell.attributes.scope]), [['Name', 'col'], ['Provider', 'col'], ['Category', 'col'], ['Purpose', 'col'], ['Duration', 'col']]);
  assert.deepEqual(table.children[2].children.map(row => row.children[0].textContent), ['check_consent_v1', '_ga', '<b>chat</b>'], 'necessary first, then category order');
  assert.equal(table.children[2].children[0].children[2].textContent, 'Necessary');
  assert.equal(empty.children.length, 0);
  app.window.subschemaCheckQueue.push(gtmConfig({declaration: declaration.slice(0, 1), text: {declarationCaption: 'Storage we use'}}));
  assert.equal(holder.children.length, 1); assert.equal(holder.children[0].children[0].children[0].textContent, 'Storage we use');
  assert.equal(holder.children[0].children[0].children[2].children.length, 1);
  app.window.MicroConsent.subscribe(() => {});
  const none = runtime({load: false, config: {}}); const untouched = none.document.createElement('div'); untouched.appendChild(none.document.createElement('p'));
  none.document.querySelectorAll = () => [untouched]; none.load();
  assert.equal(untouched.children.length, 1, 'no declaration leaves the element alone');
});

test('a malformed declaration fails closed like any other invalid setting', () => {
  const row = declaration[0];
  for (const config of [
    {declaration: {}},
    {declaration: [{...row, category: 'social'}]},
    {declaration: [{...row, category: 'none'}]},
    {declaration: [{...row, extra: 'x'}]},
    {declaration: [{name: '_ga', provider: 'Google', category: 'analytics', purpose: 'x'}]},
    {declaration: [{...row, name: 'x'.repeat(121)}]},
    {declaration: [{...row, purpose: 'x'.repeat(1001)}]},
    {declaration: Array(101).fill(row)},
    {declaration: [row], categories: ['marketing']},
    {gtmWaitMs: 30001},
    {gtmWaitMs: 1.5},
    {declaration: [row], text: {categoryCookies: 'No list'}}
  ]) {
    const app = runtime({config});
    assert.ok(app.all.some(node => node.className === 'mc-error'), JSON.stringify(config).slice(0, 80));
    assert.equal(app.all.some(node => node.className === 'mc-category-cookies'), false);
    app.window.MicroConsent.setConsent({analytics: true}); assert.equal(app.state().analytics, false);
  }
});

test('a config shaped like the GTM template sends, declaration included, starts without errors', () => {
  const config = {
    name: 'Site', respectGpc: true, categories: ['analytics', 'functional', 'marketing'], layout: 'bar',
    regions: [{id: 'gtm-implicit-us', name: 'Opt-out region', consentType: 'implicit_us', defaultGranted: ['analytics']}], defaultRegion: 'gtm-implicit-us',
    declaration: [{name: '_ga', provider: 'Google', category: 'analytics', purpose: 'Counts visits', duration: '2 years'}]
  };
  const calls = [];
  const app = runtime({mode: 'gtm', queue: [['onChange', state => calls.push(clean(state))], ['config', config, {source: 'gtm'}], ['alias', 'SiteConsent']]});
  assert.deepEqual(app.logs, []); assert.equal(app.live(node => node.className === 'mc-error').length, 0);
  assert.deepEqual(calls, [{analytics: true, functional: false, marketing: false, doNotSell: false, gpc: false}]);
  assert.ok(app.text('_ga (Google, 2 years): Counts visits'));
  assert.equal(app.window.SiteConsent, app.window.MicroConsent);
});

test('the older MicroConsent names still work beside the CHECK by Subschema names', () => {
  const older = runtime({configName: 'MicroConsentConfig', config: {name: 'Old Site'}});
  assert.equal(titleOf(older), 'Old Site: privacy choices'); assert.deepEqual(older.logs, []);
  assert.equal(older.window.microConsentQueue, older.window.subschemaCheckQueue, 'one queue under both names');
  older.window.microConsentQueue.push(gtmConfig());
  assert.equal(titleOf(older), 'GTM Site: privacy choices');
  const both = runtime({load: false, config: {name: 'New Site'}}); both.window.MicroConsentConfig = {name: 'Old Site'}; both.load();
  assert.equal(titleOf(both), 'New Site: privacy choices');
  assert.match(both.logs[0][1], /window.MicroConsentConfig is ignored/);
  const order = [];
  const queued = runtime({mode: 'gtm', queue: [['onChange', () => order.push('new')]], oldQueue: [['onChange', () => order.push('old')], gtmConfig()]});
  assert.equal(titleOf(queued), 'GTM Site: privacy choices'); assert.deepEqual(order, ['new', 'old']);
  assert.notEqual(queued.window.microConsentQueue, queued.window.subschemaCheckQueue);
  queued.window.subschemaCheckQueue.push(['onChange', () => order.push('later')]);
  queued.window.microConsentQueue.push(['open']);
  assert.deepEqual(order, ['new', 'old', 'later']); assert.equal(queued.live(node => node.id === 'mc-dialog')[0].open, true);
  // The bridge reads aggregateNamespace from the new name first: a reserved one stops it.
  const bridged = runtime({config: {aggregateNamespace: 'constructor'}}); bridged.bridge();
  assert.equal(bridged.window.AggregateConsent, undefined);
  const plain = runtime({config: {}}); plain.bridge(); assert.ok(plain.window.AggregateConsent);
});

test('an invalid GTM config logs each failing setting and the rule it broke, once', () => {
  const app = runtime({config: {name: 'Page Site'}});
  app.window.subschemaCheckQueue.push(gtmConfig({
    categories: ['functional'], storageKey: 5,
    grantUrl: 'https://grant.example/api', colour: 'red'
  }));
  const errors = app.logs.filter(entry => entry[0] === 'error');
  assert.equal(errors.length, 1, 'one message for the whole config');
  const message = errors[0][1];
  assert.match(message, /^CHECK by Subschema: Ignored the GTM config because these settings are not valid:/);
  assert.match(message, /"colour" is not a setting/);
  assert.match(message, /storageKey: must be plain text up to 191 bytes/);
  assert.match(message, /categories: .*include analytics/);
  assert.match(message, /grantUrl and grantSiteKey: set both or neither/);
  assert.match(message, /Check them in the CHECK by Subschema tag\.$/);
  assert.equal(titleOf(app), 'Page Site: privacy choices', 'the page config stays');
});

test('rows in tag and cookie lists are named by number with the category they used', () => {
  const app = runtime({config: {}});
  app.window.subschemaCheckQueue.push(gtmConfig({externalTags: [{id: 'chat', name: 'Chat', category: 'functional'}, {id: 'px', name: 'Pixel', category: 'social'}]}));
  const message = app.logs.filter(entry => entry[0] === 'error').at(-1)[1];
  assert.match(message, /externalTags: row 2/);
});

test('an invalid page config now says why in the console, and names the older global when that was used', () => {
  const app = runtime({config: {respectGpc: 'yes'}});
  assert.ok(app.all.some(node => node.className === 'mc-error'));
  const errors = app.logs.filter(entry => entry[0] === 'error');
  assert.equal(errors.length, 1);
  assert.match(errors[0][1], /window\.SubschemaCheckConfig is not valid, so every optional category stays denied: respectGpc: /);
  const older = runtime({configName: 'MicroConsentConfig', config: {consentLifetimeDays: 0}});
  assert.match(older.logs.filter(entry => entry[0] === 'error')[0][1], /window\.MicroConsentConfig is not valid.*consentLifetimeDays: /);
  const notObject = runtime({config: 'nope'});
  assert.match(notObject.logs.filter(entry => entry[0] === 'error')[0][1], /the settings must be an object/);
});

test('in GTM mode an invalid template config says what the banner does instead', () => {
  const fallback = runtime({mode: 'gtm', config: {name: 'Page Site'}});
  fallback.window.subschemaCheckQueue.push(gtmConfig({respectGpc: 'yes'}));
  assert.match(fallback.logs.at(-1)[1], /Using window\.SubschemaCheckConfig instead\./);
  const none = runtime({mode: 'gtm'});
  none.window.subschemaCheckQueue.push(gtmConfig({respectGpc: 'yes'}));
  assert.ok(none.logs.some(entry => /No window\.SubschemaCheckConfig to fall back on/.test(entry[1])));
  assert.ok(none.all.some(node => node.className === 'mc-error'));
});

test('with a settings error, the close button and Reject hide the banner for this browser session', () => {
  const app = runtime({config: {respectGpc: 'yes'}});
  const banner = app.live(node => node.className === 'mc-banner')[0];
  assert.equal(banner.hidden, false);
  app.live(node => node.className === 'mc-close')[0].dispatchEvent({type: 'click'});
  assert.equal(banner.hidden, true, 'the close button works in the error state');
  assert.deepEqual(app.state(), {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false});
  const again = runtime({config: {respectGpc: 'yes'}, session: app.session});
  assert.equal(again.live(node => node.className === 'mc-banner')[0].hidden, true, 'stays closed on the next page');
  const reject = runtime({config: {respectGpc: 'yes'}});
  reject.text('Reject optional categories').dispatchEvent({type: 'click'});
  assert.equal(reject.live(node => node.className === 'mc-banner')[0].hidden, true);
});

test('the privacy notice link sits in a footer row after the choice buttons, as in the built-in banner', () => {
  const app = runtime({config: {privacyPolicyUrl: 'https://site.example/privacy'}});
  const banner = app.live(node => node.className === 'mc-banner')[0];
  const names = banner.children.map(node => node.className);
  assert.ok(names.indexOf('mc-links') > names.indexOf('mc-actions'), 'the link comes after the buttons');
  const links = banner.children.find(node => node.className === 'mc-links');
  assert.equal(links.tagName, 'DIV'); assert.equal(links.children[0].tagName, 'A');
});

test('the stylesheet keeps the built-in banner look: same default colors, card corner and reopen pill', () => {
  const css = fs.readFileSync(path.join(base, 'micro-consent-dropins/css/consent-ui.css'), 'utf8');
  const builtin = fs.readFileSync(path.join(base, 'public/consent.css'), 'utf8');
  for (const [name, value] of [['background', '#FFFFFF'], ['text', '#202124'], ['accent', '#2459B8'], ['border', '#202124']]) {
    assert.match(css, new RegExp('--mc-' + name + ':\\s*' + value + ';'));
    assert.match(builtin, new RegExp('--ac-' + name + ':\\s*' + value), 'the built-in banner uses ' + value + ' for ' + name);
  }
  assert.match(css, /border-radius: 12px/); assert.match(css, /\.mc-button\.mc-open--right/);
  assert.doesNotMatch(css, /mc-open--left/);
});

// The tracker list, as in Aggregate's built-in banner: a dialog view grouped by
// category, reached from the banner footer, each category, page hooks and the API.
const listed = {
  categories: ['analytics', 'functional', 'marketing'],
  trackers: [{name: 'Google Analytics 4', category: 'analytics'}, {name: 'Error monitor', category: 'necessary'}, {name: 'Meta Pixel', category: 'marketing'}],
  externalTags: [{id: 'px', name: 'Meta Pixel', category: 'marketing'}],
  declaration: [{name: '_ga', provider: 'Google', category: 'analytics', purpose: 'Distinguishes visitors.', duration: '2 years'}]
};
// The list re-renders with each change, so look up nodes still on the page.
const current = (app, id) => app.live(node => node.id === id)[0];

test('the tracker list groups trackers, tags and cookies by category with whether each is allowed now', () => {
  const app = runtime({config: listed});
  assert.equal(current(app, 'mc-trackers-title').textContent, 'Trackers');
  assert.equal(app.byId('mc-trackers').hidden, true, 'preferences show first');
  const groups = app.byId('mc-trackers').children[2];
  const headings = groups.children.filter(node => node.tagName === 'H3').map(node => node.textContent + (node.children[0] ? node.children[0].textContent : ''));
  assert.deepEqual(headings, ['Runs without a consent choice', 'Analytics (enhanced details when connected to the analytics tracker) Not allowed now', 'Functional Not allowed now', 'Marketing Not allowed now']);
  const lists = groups.children.filter(node => node.tagName === 'UL').map(list => list.children.map(item => item.textContent));
  assert.deepEqual(lists, [['Error monitor'], ['Google Analytics 4'], ['_ga (Google, 2 years): Distinguishes visitors.'], ['Nothing is listed in this category.'], ['Meta Pixel']], 'the tag and the tracker named alike are listed once');
  app.window.SubschemaCheck.setConsent({analytics: true});
  assert.equal(current(app, 'mc-trackers-analytics').children[0].textContent, ' Allowed now');
  assert.equal(current(app, 'mc-trackers-marketing').children[0].textContent, ' Not allowed now');
  assert.equal(app.requests.length, 0, 'the list sends nothing');
});

test('each listed category links to its group in the tracker list, instead of listing cookies under the checkbox', () => {
  const app = runtime({config: listed});
  const more = app.live(node => /mc-category-more/.test(node.className));
  assert.deepEqual(more.map(node => node.attributes['aria-label']), [
    'Trackers and cookies: Analytics (enhanced details when connected to the analytics tracker)', 'Trackers and cookies: Marketing'
  ], 'functional lists nothing, so it has no link');
  assert.equal(more[0].parentElement.tagName, 'FIELDSET', 'outside the label, so not part of the checkbox name');
  assert.equal(app.all.some(node => /^Cookies and storage: /.test(node.textContent)), false);
  app.window.SubschemaCheck.open();
  more[1].dispatchEvent({type: 'click'});
  assert.equal(app.byId('mc-trackers').hidden, false); assert.equal(app.byId('mc-preferences').hidden, true);
  assert.equal(app.byId('mc-dialog').attributes['aria-labelledby'], 'mc-trackers-title');
  assert.equal(app.document.activeElement, current(app, 'mc-trackers-marketing'), 'focus goes to that category');
});

test('the banner footer opens the privacy request form and the tracker list, as in the built-in banner', () => {
  const app = runtime({config: {...listed, privacyPolicyUrl: 'https://site.example/privacy', formspreeEndpoint: 'https://formspree.io/f/abc123'}});
  const links = app.live(node => node.className === 'mc-banner')[0].children.find(node => node.className === 'mc-links');
  assert.deepEqual(links.children.map(node => node.tagName + ':' + node.textContent), ['A:Read this website’s privacy notice', 'BUTTON:Make a privacy request', 'BUTTON:Trackers on this website']);
  links.children[1].dispatchEvent({type: 'click'});
  assert.equal(app.byId('mc-dialog').open, true); assert.equal(app.byId('mc-requests').hidden, false);
  links.children[2].dispatchEvent({type: 'click'});
  assert.equal(app.byId('mc-trackers').hidden, false); assert.equal(app.byId('mc-requests').hidden, true);
  assert.equal(app.document.activeElement, current(app, 'mc-trackers-title'));
  const dialogLinks = app.byId('mc-preferences').children.find(node => node.className === 'mc-links');
  assert.deepEqual(dialogLinks.children.map(node => node.tagName + ':' + node.textContent), ['A:Read this website’s privacy notice', 'BUTTON:Make a privacy request', 'BUTTON:Trackers on this website'], 'the preferences footer opens them too');
  assert.equal(app.all.some(node => node.attributes && node.attributes.role === 'tablist'), false, 'no tabs at the top');
  const bare = runtime({config: {}});
  assert.equal(bare.live(node => node.className === 'mc-links').length, 0, 'nothing to link, no row');
  assert.equal(bare.byId('mc-trackers'), undefined);
});

test('each view has a Back button that returns to the preferences', () => {
  const app = runtime({config: {...listed, formspreeEndpoint: 'https://formspree.io/f/abc123', doNotSellLink: true}});
  for (const [id, open] of [['mc-requests', 'openPrivacyRequest'], ['mc-trackers', 'openTrackerList'], ['mc-california', 'openDoNotSell']]) {
    app.window.SubschemaCheck[open]();
    assert.equal(app.byId(id).hidden, false); assert.equal(app.byId('mc-preferences').hidden, true);
    const back = app.live(node => node.tagName === 'BUTTON' && node.textContent === 'Back to privacy choices').find(node => {
      for (let at = node; at; at = at.parentElement) if (at.id === id) return true;
      return false;
    });
    back.dispatchEvent({type: 'click'});
    assert.equal(app.byId('mc-preferences').hidden, false); assert.equal(app.byId(id).hidden, true);
    assert.equal(app.byId('mc-dialog-title').hidden, false); assert.equal(app.document.activeElement, app.byId('mc-dialog-title'));
    assert.equal(app.byId('mc-dialog').open, true, 'Back keeps the dialog open');
  }
  assert.equal(app.state().analytics, false); assert.equal(app.requests.length, 0);
});

test('page links, the page address, the API and the queue open the tracker list and the request form', () => {
  const linkTo = (attributes, href) => ({closest: selector => {
    for (const [name, value] of Object.entries(attributes)) if (selector.includes('[' + name + ']')) return {getAttribute: key => key === name ? value : null};
    return href && selector.includes('a[href="' + href + '"]') ? {getAttribute: () => null} : null;
  }});
  const app = runtime({config: {...listed, formspreeEndpoint: 'https://formspree.io/f/abc123'}});
  const click = target => { const event = {type: 'click', target}; app.document.dispatchEvent(event); return event; };
  assert.equal(click(linkTo({'data-subschema-check-tracker-list': 'analytics'})).defaultPrevented, true);
  assert.equal(app.byId('mc-trackers').hidden, false); assert.equal(app.document.activeElement, current(app, 'mc-trackers-analytics'));
  click(linkTo({'data-subschema-check-privacy-request': ''})); assert.equal(app.byId('mc-requests').hidden, false);
  click(linkTo({}, '#subschema-check-tracker-list')); assert.equal(app.byId('mc-trackers').hidden, false);
  assert.equal(click(linkTo({})).defaultPrevented, undefined, 'other links are left alone');
  app.window.location.hash = '#subschema-check-privacy-request'; app.window.dispatchEvent({type: 'hashchange'});
  assert.equal(app.byId('mc-requests').hidden, false);
  app.window.SubschemaCheck.openTrackerList('marketing'); assert.equal(app.document.activeElement, current(app, 'mc-trackers-marketing'));
  app.window.SubschemaCheck.openPrivacyRequest(); assert.equal(app.byId('mc-requests').hidden, false);
  app.window.subschemaCheckQueue.push(['open', 'trackers', 'functional']); assert.equal(app.document.activeElement, current(app, 'mc-trackers-functional'));
  app.window.subschemaCheckQueue.push(['open']); assert.equal(app.byId('mc-preferences').hidden, false);
  // A page address with the fragment opens the list once the banner starts.
  const early = runtime({load: false, config: listed}); early.window.location.hash = '#subschema-check-tracker-list'; early.load();
  assert.equal(early.byId('mc-dialog').open, true); assert.equal(early.byId('mc-trackers').hidden, false);
  // Without a list or a request provider, the hooks leave the links to do what they would.
  const bare = runtime({config: {}});
  const event = {type: 'click', target: linkTo({'data-subschema-check-tracker-list': ''})}; bare.document.dispatchEvent(event);
  assert.equal(event.defaultPrevented, undefined); assert.equal(bare.byId('mc-dialog').open, undefined);
  bare.window.SubschemaCheck.openTrackerList(); assert.equal(bare.byId('mc-preferences').hidden, false, 'falls back to preferences');
});

test('a malformed tracker list fails closed and names the row', () => {
  for (const [trackers, reason] of [
    [{}, /trackers: must be a list of up to 100 trackers/],
    [Array(101).fill({name: 'x', category: 'analytics'}), /up to 100/],
    [[{name: 'ok', category: 'analytics'}, {name: 'x', category: 'analytics', id: 'y'}], /trackers: row 2: takes only vendor, name, category and url/],
    [[{category: 'analytics'}], /row 1: needs a name, or a vendor/],
    [[{name: 'x'}], /row 1: needs a category/],
    [[{vendor: 'not-a-vendor', category: 'analytics'}], /row 1: vendor not-a-vendor is not a built-in vendor, so the row needs a name and a category/],
    [[{vendor: 'Google Analytics'}], /row 1: vendor must be a vendor id such as google-analytics/],
    [[{vendor: 'google-analytics', url: 'http://example.com/cookies'}], /row 1: url must be an https:\/\/ address/],
    [[{vendor: 'google-analytics', url: ''}], /row 1: url must be/],
    [[{vendor: 'meta-pixel'}], /trackers: row 1: category marketing \(vendor meta-pixel’s default; set category on the row to use another\) is not necessary or one of the categories \(analytics\)/],
    [[{name: '', category: 'analytics'}], /row 1: name must be plain text up to 120 bytes/],
    [[{name: 'x'.repeat(121), category: 'analytics'}], /row 1: name/],
    [[{name: 'x', category: 'Social'}], /row 1: category must be a lowercase category name/],
    [[{name: 'x', category: 'social'}], /trackers: row 1: category social is not necessary or one of the categories/]
  ]) {
    const app = runtime({config: {trackers, ...(trackers[0] && trackers[0].vendor === 'meta-pixel' ? {categories: ['analytics']} : {})}});
    assert.ok(app.all.some(node => node.className === 'mc-error'));
    assert.match(app.logs.find(entry => entry[0] === 'error')[1], reason);
    assert.equal(current(app, 'mc-trackers'), undefined, 'nothing is listed from invalid settings');
  }
});

// Built-in vendors: a row names one by id and gets its name, category and
// cookie policy link; what the row types wins.
const vendorRows = (app, category) => {
  const heading = current(app, 'mc-trackers-' + category);
  const groups = heading.parentElement.children;
  return groups[groups.indexOf(heading) + 1].children.map(item => ({
    text: item.textContent,
    link: item.children[0] ? {href: item.children[0].href, text: item.children[0].textContent, label: item.children[0].attributes['aria-label'],
      target: item.children[0].target, rel: item.children[0].rel} : null
  }));
};

test('a tracker row can name a built-in vendor and gets its name, category and cookie policy link', () => {
  const app = runtime({config: {trackers: [
    {vendor: 'google-analytics'},
    {vendor: 'google-tag-manager'},
    {vendor: 'meta-pixel', name: 'Facebook ads'},
    {vendor: 'hubspot', category: 'marketing'},
    {vendor: 'linkedin-insight-tag', url: 'https://www.example.com/our-cookies'},
    {name: 'Chat widget', category: 'functional', url: 'https://chat.example/cookies'},
    {name: 'Error monitor', category: 'necessary'}
  ]}});
  assert.equal(app.all.some(node => node.className === 'mc-error'), false);
  app.window.SubschemaCheck.openTrackerList();
  assert.deepEqual(vendorRows(app, 'necessary'), [
    {text: 'Google Tag Manager', link: {href: 'https://policies.google.com/privacy', text: 'Cookies and privacy',
      label: 'Google Tag Manager: Cookies and privacy', target: '_blank', rel: 'noopener noreferrer'}},
    {text: 'Error monitor', link: null}
  ]);
  assert.deepEqual(vendorRows(app, 'analytics').map(row => [row.text, row.link && row.link.href]), [
    ['Google Analytics', 'https://policies.google.com/technologies/cookies']
  ]);
  assert.deepEqual(vendorRows(app, 'functional').map(row => [row.text, row.link && row.link.href]), [
    ['Chat widget', 'https://chat.example/cookies']
  ]);
  assert.deepEqual(vendorRows(app, 'marketing').map(row => [row.text, row.link && row.link.href]), [
    ['Facebook ads', 'https://www.facebook.com/privacy/policies/cookies/'],
    ['HubSpot tracking code', 'https://knowledge.hubspot.com/privacy-and-consent/what-cookies-does-hubspot-set-in-a-visitor-s-browser'],
    ['LinkedIn Insight Tag', 'https://www.example.com/our-cookies']
  ], 'the row\'s own name, category and url win over the vendor\'s');
  assert.equal(app.requests.length, 0, 'the links are only links; nothing is fetched');
});

test('an unknown vendor id with its own name and category still lists, and the link text can be changed', () => {
  const app = runtime({config: {
    trackers: [{vendor: 'acme-pixel', name: 'Acme Pixel', category: 'marketing', url: 'https://acme.example/cookies'}, {vendor: 'x-pixel'}, {name: 'X Pixel', category: 'marketing', url: 'https://other.example/'}],
    text: {trackerListPolicy: 'Cookie policy'}
  }});
  assert.equal(app.all.some(node => node.className === 'mc-error'), false);
  app.window.SubschemaCheck.openTrackerList('marketing');
  assert.deepEqual(vendorRows(app, 'marketing').map(row => [row.text, row.link.href]), [
    ['Acme Pixel', 'https://acme.example/cookies'],
    ['X Pixel', 'https://help.x.com/en/rules-and-policies/x-cookies']
  ], 'a name listed twice keeps the first link');
});

test('vendors.json passes its rules and matches the banner copy', () => {
  const {sync, validate} = require('../../scripts/sync-check-vendors.cjs');
  assert.deepEqual(sync({check: true}).problems, []);
  const list = JSON.parse(fs.readFileSync(path.join(base, 'micro-consent-dropins/vendors.json'), 'utf8'));
  for (const vendor of list.vendors) assert.match(vendor.policyUrl, /^https:\/\//);
  assert.match(validate({version: 1, vendors: [list.vendors[0], list.vendors[0]]}).join(), /is used twice/);
  assert.match(validate({version: 1, vendors: [{...list.vendors[0], policyUrl: 'http://example.com'}]}).join(), /policyUrl must be an https/);
  assert.match(validate({version: 1, vendors: [{...list.vendors[0], policyUrl: 'https://example.com/?ref=x'}]}).join(), /query string/);
  assert.match(validate({version: 1, vendors: [{...list.vendors[0], extra: 'x'}]}).join(), /unknown keys: extra/);
  assert.match(validate({version: 1, vendors: [{...list.vendors[0], category: 'Ads'}]}).join(), /category must be/);
});

test('the region choice shows in the banner and the dialog with the detected region preselected', () => {
  const regions = [
    {id: 'gtm-explicit-eu', name: 'Europe, UK and similar', consentType: 'explicit_eu'},
    {id: 'gtm-implicit-us', name: 'United States', consentType: 'implicit_us', defaultGranted: ['analytics']},
    {id: 'gtm-explicit-us', name: 'US states with opt-in', consentType: 'explicit_us'}
  ];
  const app = runtime({mode: 'gtm', queue: [gtmConfig({regions, defaultRegion: 'gtm-implicit-us', text: {regionLabel: 'Where you are'}})]});
  const banner = app.byId('mc-region-select'), inDialog = app.byId('mc-dialog-region-select');
  assert.ok(app.byId('mc-preferences').contains(inDialog), 'the dialog has its own region choice');
  assert.equal(banner.children.find(node => node.selected).value, 'gtm-implicit-us');
  assert.equal(inDialog.children.find(node => node.selected).value, 'gtm-implicit-us');
  assert.ok(app.text('Where you are'));
  assert.equal(app.state().analytics, true, 'the detected opt-out region applies its default grant');
  assert.equal(app.shared.values.get('check_consent_v1:region'), undefined, 'a detected region is not saved');
  inDialog.value = 'gtm-explicit-eu'; inDialog.dispatchEvent({type: 'change'});
  assert.equal(app.window.SubschemaCheck.getRegion(), 'gtm-explicit-eu');
  assert.equal(app.state().analytics, false, 'a correction to an opt-in region withdraws the default grant');
  assert.equal(banner.value, 'gtm-explicit-eu', 'both choices agree');
  assert.equal(app.shared.values.get('check_consent_v1:region'), 'gtm-explicit-eu', 'the visitor’s own pick is kept');
  const next = runtime({mode: 'gtm', shared: app.shared, queue: [gtmConfig({regions, defaultRegion: 'gtm-implicit-us'})]});
  assert.equal(next.window.SubschemaCheck.getRegion(), 'gtm-explicit-eu', 'and wins over the location guess on later pages');
  const one = runtime({config: {regions: regions.slice(0, 1)}});
  assert.equal(one.byId('mc-region-select'), undefined); assert.equal(one.byId('mc-dialog-region-select'), undefined);
});

// The California view, as in Aggregate's built-in banner: a footer link opens
// it in the dialog, and its button opts out of sale and sharing.
// The panel under the view's title: filled or plain, whether its line has focus, and what it says.
function optOut(app) {
  const [icon, words] = app.byId('mc-california-state').children;
  assert.equal(icon.attributes['aria-hidden'], 'true');
  return {on: app.byId('mc-california-state').className === 'mc-opt-out mc-opt-out--on', focus: app.document.activeElement === words.children[0],
    lines: words.children.filter(node => !node.hidden).map(node => node.textContent)};
}
test('the California view stays out unless doNotSellLink is on', () => {
  const app = runtime({config: {privacyPolicyUrl: 'https://site.example/privacy'}});
  assert.equal(app.byId('mc-california'), undefined);
  assert.equal(app.all.some(node => node.textContent === 'Do Not Sell or Share My Personal Information'), false);
  app.window.SubschemaCheck.openDoNotSell(); assert.notEqual(app.byId('mc-dialog').open, true);
  const bad = runtime({config: {doNotSellLink: 'yes'}});
  assert.equal(bad.byId('mc-california'), undefined, 'a setting that is not true or false leaves it off');
});

test('the footer link opens the California view, and its button opts out of sale and sharing only', () => {
  const app = runtime({config: {doNotSellLink: true}});
  app.window.SubschemaCheck.setConsent({analytics: true, marketing: true});
  const links = app.live(node => /^mc-banner/.test(node.className))[0].children.find(node => node.className === 'mc-links');
  assert.deepEqual(links.children.map(node => node.textContent), ['Do Not Sell or Share My Personal Information'], 'the banner footer has it too');
  app.window.SubschemaCheck.open();
  const footer = app.byId('mc-preferences').children.find(node => node.className === 'mc-links');
  footer.children.find(node => node.textContent === 'Do Not Sell or Share My Personal Information').dispatchEvent({type: 'click'});
  const view = app.byId('mc-california');
  assert.equal(view.hidden, false); assert.equal(app.byId('mc-preferences').hidden, true);
  assert.equal(app.document.activeElement, app.byId('mc-california-title'));
  assert.equal(app.byId('mc-dialog').attributes['aria-labelledby'], 'mc-california-title');
  const lines = view.children.filter(node => node.tagName === 'P' && !node.hidden).map(node => node.textContent);
  assert.ok(lines.includes('Turned off when you opt out: Marketing'));
  assert.deepEqual(optOut(app), {on: false, focus: false, lines: ['You have not opted out in this browser.']});
  assert.equal(view.children.some(node => node.className === 'mc-links'), false, 'no request link without a provider');
  const button = view.children.find(node => node.className === 'mc-actions').children[0];
  button.dispatchEvent({type: 'click'});
  assert.deepEqual(app.state(), {analytics: true, functional: false, marketing: false, doNotSell: true, gpc: false});
  assert.equal(app.byId('mc-dialog').open, true, 'the view stays open and shows the result');
  const done = {on: true, focus: true, lines: ['You have opted out in this browser.', 'To undo this, go back to privacy choices, clear the opt-out box and save.']};
  assert.deepEqual(optOut(app), done); assert.equal(button.hidden, true, 'no button that would change nothing');
  const saved = JSON.parse(app.window.localStorage.getItem('check_consent_v1'));
  assert.equal(saved.doNotSell, true); assert.equal(saved.choices.analytics, true);
  app.window.SubschemaCheck.openDoNotSell();
  assert.deepEqual(optOut(app), {...done, focus: false});
  assert.equal(app.requests.length, 0, 'opting out sends no request');
  // The undo it describes: clear the box in the preferences and save.
  view.children.find(node => node.className === 'mc-actions').children[1].dispatchEvent({type: 'click'});
  app.byId('mc-do-not-sell').checked = false; app.byId('mc-category-marketing').checked = true;
  app.byId('mc-preferences').children.find(node => node.className === 'mc-actions').children.find(node => node.textContent === 'Save selected choices').dispatchEvent({type: 'click'});
  assert.equal(app.state().marketing, true);
  app.window.SubschemaCheck.openDoNotSell();
  assert.equal(optOut(app).on, false); assert.equal(button.hidden, false);
});

test('an opt-out that could not be saved says so instead of how to undo it', () => {
  const app = runtime({writeBlocked: true, config: {doNotSellLink: true}});
  app.window.SubschemaCheck.openDoNotSell();
  app.text('Opt out of selling and sharing').dispatchEvent({type: 'click'});
  assert.equal(optOut(app).on, true); assert.match(optOut(app).lines[1], /could not be saved/);
});

test('a view is wider, takes focus on its title and gives it back to the link that opened it', () => {
  const app = runtime({config: {doNotSellLink: true, formspreeEndpoint: 'https://formspree.io/f/abc123', trackers: [{vendor: 'meta-pixel'}]}});
  const dialog = app.byId('mc-dialog');
  app.window.SubschemaCheck.setConsent({});
  app.shown('Privacy choices').focus(); app.shown('Privacy choices').dispatchEvent({type: 'click'});
  assert.equal(dialog.className, 'mc-dialog');
  const footer = app.byId('mc-preferences').children.find(node => node.className === 'mc-links');
  for (const [text, id] of [['Make a privacy request', 'mc-requests'], ['Trackers on this website', 'mc-trackers'], ['Do Not Sell or Share My Personal Information', 'mc-california']]) {
    const link = footer.children.find(node => node.textContent === text);
    assert.ok(link, text); link.focus(); link.dispatchEvent({type: 'click'});
    assert.equal(dialog.className, 'mc-dialog mc-dialog--view'); assert.equal(app.document.activeElement, app.byId(id + '-title'));
    assert.equal(dialog.attributes['aria-describedby'], id === 'mc-california' ? 'mc-california-state' : undefined);
    app.byId(id).children.filter(node => node.className === 'mc-actions').at(-1).children.at(-1).dispatchEvent({type: 'click'});
    assert.equal(app.document.activeElement, link, 'Back returns to the link'); assert.equal(dialog.className, 'mc-dialog');
  }
  dialog.dispatchEvent({type: 'keydown', key: 'Escape'});
  assert.equal(app.document.activeElement, app.shown('Privacy choices'));
});

test('Shift+Tab from a view’s title or the opt-out line stays in the dialog', () => {
  const app = runtime({config: {doNotSellLink: true}});
  app.window.SubschemaCheck.openDoNotSell();
  const dialog = app.byId('mc-dialog'), buttons = app.byId('mc-california').children.find(node => node.className === 'mc-actions').children;
  buttons[0].compareDocumentPosition = other => other === app.byId('mc-california-title') ? 2 : 4;
  dialog.dispatchEvent({type: 'keydown', key: 'Tab', shiftKey: true});
  assert.equal(app.document.activeElement, app.shown('Close privacy settings'));
  dialog.dispatchEvent({type: 'keydown', key: 'Tab', shiftKey: false});
  assert.equal(app.document.activeElement, buttons[0]);
});

test('an invalid request says why on the field to fix, and clears that on the next try', () => {
  const app = runtime({config: {formspreeEndpoint: 'https://formspree.io/f/abc'}});
  const email = app.byId('mc-request-email'), message = app.byId('mc-request-message'), send = () => app.byId('mc-request-form').dispatchEvent({type: 'submit'});
  email.value = 'not an address'; send();
  assert.equal(app.document.activeElement, email); assert.equal(email.attributes['aria-invalid'], 'true');
  assert.equal(email.attributes['aria-describedby'], 'mc-request-status'); assert.match(app.byId('mc-request-status').textContent, /valid email address/);
  email.value = 'person@example.test'; message.value = 'x'.repeat(2001); send();
  assert.equal(email.attributes['aria-invalid'], undefined); assert.equal(message.attributes['aria-invalid'], 'true');
  message.value = 'Hello'; send();
  assert.equal(message.attributes['aria-invalid'], undefined); assert.equal(app.requests.length, 1);
});

test('the California view names Global Privacy Control and links to an opt-out request', () => {
  const app = runtime({gpc: true, config: {doNotSellLink: true, formspreeEndpoint: 'https://formspree.io/f/abc123', categories: ['analytics']}});
  app.window.SubschemaCheck.openDoNotSell();
  const view = app.byId('mc-california');
  const lines = view.children.filter(node => node.tagName === 'P' && !node.hidden).map(node => node.textContent);
  assert.ok(lines.includes('This website lists no optional category that it sells or shares. Opting out still records your choice in this browser.'));
  assert.deepEqual(optOut(app), {on: true, focus: false, lines: ['You have opted out in this browser.',
    'Your browser sends Global Privacy Control, which this website treats as a request to opt out in this browser. To undo it, turn the signal off in your browser.']});
  view.children.find(node => node.className === 'mc-links').children[0].dispatchEvent({type: 'click'});
  assert.equal(app.byId('mc-requests').hidden, false); assert.equal(app.byId('mc-request-request_type').value, 'opt-out');
});

test('page links, the page address, the API and the queue open the California view', () => {
  const app = runtime({config: {doNotSellLink: true}});
  const event = {type: 'click', target: {closest: selector => selector.includes('[data-subschema-check-do-not-sell]') ? {getAttribute: () => ''} : null}};
  app.document.dispatchEvent(event);
  assert.equal(event.defaultPrevented, true); assert.equal(app.byId('mc-california').hidden, false);
  app.window.subschemaCheckQueue.push(['open']); assert.equal(app.byId('mc-california').hidden, true);
  app.window.subschemaCheckQueue.push(['open', 'california']); assert.equal(app.byId('mc-california').hidden, false);
  app.window.SubschemaCheck.open(); app.window.location.hash = '#subschema-check-do-not-sell'; app.window.dispatchEvent({type: 'hashchange'});
  assert.equal(app.byId('mc-california').hidden, false);
  const wording = runtime({config: {doNotSellLink: true, text: {doNotSellCategories: 'Off: {categories}.', doNotSellLink: 'Your California choices'}}});
  wording.window.SubschemaCheck.openDoNotSell();
  assert.ok(wording.byId('mc-california').children.some(node => node.textContent === 'Off: Marketing.'));
  const broken = runtime({config: {text: {doNotSellCategories: 'Off.'}}});
  assert.equal(broken.byId('mc-california'), undefined);
  assert.ok(broken.all.some(node => /misconfigured/.test(node.textContent)), 'wording without {categories} fails closed');
});

// Terms acceptance: a website records that a signed-in visitor accepted its terms.
const termsCrypto = {getRandomValues: bytes => { for (let i = 0; i < bytes.length; i++) bytes[i] = (i * 37 + 11) % 256; return bytes; }};
function termsApp(extra = {}, options = {}) {
  const app = runtime({load: false, config: {termsAcceptance: {}, ...extra}, ...options});
  app.window.crypto = termsCrypto;
  app.accepted = [];
  app.document.addEventListener('subschema-check:terms-accepted', event => app.accepted.push(clean(event.detail)));
  app.load();
  return app;
}

test('terms acceptance is off unless configured, and its settings are checked', async () => {
  const off = runtime();
  await assert.rejects(off.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1'}), /not turned on/);
  assert.equal(off.window.SubschemaCheck.getTermsReceipt(), null);
  for (const [termsAcceptance, message] of [
    [true, 'termsAcceptance: must be false, or an object'],
    [{categories: []}, 'termsAcceptance: categories must be a list of 1 to 10'],
    [{other: 1}, 'termsAcceptance: takes only categories and sendToProvider'],
    [{sendToProvider: 'yes'}, 'termsAcceptance: sendToProvider must be true or false'],
    [{categories: ['ads']}, 'termsAcceptance: category ads is not one of the categories'],
    [{sendToProvider: true}, 'termsAcceptance: sendToProvider needs formspreeEndpoint']
  ]) {
    const app = runtime({config: {termsAcceptance}});
    assert.equal(app.logs.some(entry => entry[1].includes(message)), true, message + ' in ' + JSON.stringify(app.logs));
    await assert.rejects(app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1'}), /not turned on/);
  }
});

test('accepting the terms allows analytics, keeps the opt-out, saves a receipt and sends nothing without sendToProvider', async () => {
  const app = termsApp({formspreeEndpoint: 'https://formspree.io/f/abc123'});
  app.window.SubschemaCheck.setConsent({doNotSell: true});
  const receipt = await app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: '2026-12', email: 'pat@example.test'});
  assert.match(receipt.receiptId, /^[0-9a-f]{32}$/);
  assert.deepEqual(clean(receipt.categories), ['analytics']);
  assert.deepEqual(clean(receipt.withheld), []);
  assert.deepEqual(clean(receipt.sent), {aggregate: 'unavailable', provider: 'off'});
  assert.deepEqual(app.state(), {analytics: true, functional: false, marketing: false, doNotSell: true, gpc: false});
  assert.equal(JSON.parse(app.shared.values.get('check_consent_v1')).doNotSell, true, 'the visitor’s opt-out stays saved');
  assert.deepEqual(clean(app.window.SubschemaCheck.getTermsReceipt()), clean(receipt));
  assert.equal(app.requests.length, 0);
  assert.deepEqual(app.accepted, [clean(receipt)]);
  const repeat = await app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: '2026-12'});
  assert.equal(repeat.repeated, true);
  assert.equal(repeat.receiptId, receipt.receiptId);
  assert.equal(app.accepted.length, 1);
});

test('Global Privacy Control withholds marketing from terms acceptance', async () => {
  const app = termsApp({termsAcceptance: {categories: ['analytics', 'marketing']}}, {gpc: true});
  const receipt = await app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1'});
  assert.deepEqual(clean(receipt.categories), ['analytics']);
  assert.deepEqual(clean(receipt.withheld), ['marketing']);
  assert.equal(app.state().marketing, false);
  await assert.rejects(app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v2', categories: ['functional']}),
    /only categories that accepting the terms allows: analytics, marketing/);
  await assert.rejects(app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'bad version'}), {name: 'TypeError'});
  await assert.rejects(app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v2', email: 'nope'}), {name: 'TypeError'});
});

test('with sendToProvider the acceptance goes to Formspree as fields, or to GRANT as JSON', async () => {
  const formspree = termsApp({formspreeEndpoint: 'https://formspree.io/f/abc123', termsAcceptance: {sendToProvider: true}},
    {fetch: () => Promise.resolve({ok: true, status: 200})});
  const receipt = await formspree.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1', email: 'pat@example.test'});
  assert.equal(formspree.requests.length, 1);
  assert.equal(formspree.requests[0].url, 'https://formspree.io/f/abc123');
  assert.deepEqual(formspree.requests[0].payload, {_subject: 'Privacy choices: terms accepted', request_type: 'terms_accepted',
    email: 'pat@example.test', terms_version: 'v1', categories: 'analytics', receipt_id: receipt.receiptId, accepted_at: receipt.acceptedAt});
  assert.equal(receipt.sent.provider, 'sent');
  assert.equal(JSON.stringify(formspree.window.SubschemaCheck.getTermsReceipt()).includes('pat@example.test'), false, 'the browser receipt keeps no email');
  const grant = termsApp(grantConfig({termsAcceptance: {sendToProvider: true}}), {fetch: () => Promise.resolve({status: 201})});
  const granted = await grant.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1', email: 'pat@example.test'});
  assert.equal(grant.requests[0].url, 'https://privacy.example/grant/intake/consent-records');
  assert.equal(grant.requests[0].credentials, 'omit');
  assert.deepEqual(grant.requests[0].payload, {site_key: grantKey, kind: 'terms_accepted', email: 'pat@example.test',
    terms_version: 'v1', categories: ['analytics'], receipt_id: granted.receiptId, accepted_at: granted.acceptedAt});
  const noEmail = termsApp(grantConfig({termsAcceptance: {sendToProvider: true}}));
  assert.equal((await noEmail.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1'})).sent.provider, 'no_email');
  assert.equal(noEmail.requests.length, 0);
  const failing = termsApp(grantConfig({termsAcceptance: {sendToProvider: true}}), {fetch: () => Promise.resolve({status: 500})});
  assert.equal((await failing.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1', email: 'pat@example.test'})).sent.provider, 'failed');
});

test('the Aggregate tracker gets a terms_accepted event with no visitor or session ID', async () => {
  const app = termsApp({}, {trackerConfig: true});
  app.bridge(); app.loadTracker();
  const receipt = await app.window.SubschemaCheck.recordTermsAcceptance({termsVersion: 'v1'});
  assert.equal(receipt.sent.aggregate, 'sent');
  const event = app.requests.find(entry => entry.payload && entry.payload.eventName === 'terms_accepted');
  assert.ok(event, 'the event was sent');
  assert.equal(event.payload.consentState, 'denied');
  assert.equal(event.payload.visitorId ?? null, null);
  assert.equal(event.payload.sessionId ?? null, null);
  assert.equal(JSON.stringify(event.payload).includes(receipt.receiptId), false);
  assert.equal(app.window.Aggregate.consent, true, 'the visitor’s analytics grant reaches the tracker');
});
