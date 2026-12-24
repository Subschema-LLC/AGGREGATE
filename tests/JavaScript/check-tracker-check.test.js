'use strict';

// CHECK by Subschema's tracker check: the switch in consent-ui.js and the
// detection, matching and report in tracker-check.js, run together against a
// small stand-in for a browser page.

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
const {sync, validateRules} = require('../../scripts/sync-check-vendors.cjs');
const {build, TRACKER_CHECK_DECLARATION} = require('../../scripts/build-check.cjs');

const base = path.join(__dirname, '../..');
const drop = path.join(base, 'micro-consent-dropins');
const bannerSource = fs.readFileSync(path.join(drop, 'js/consent-ui.js'), 'utf8');
const checkSource = fs.readFileSync(path.join(drop, 'js/tracker-check.js'), 'utf8');
const rules = JSON.parse(fs.readFileSync(path.join(drop, 'tracker-rules.json'), 'utf8'));
const vendors = JSON.parse(fs.readFileSync(path.join(drop, 'vendors.json'), 'utf8')).vendors;

const FB = 'https://connect.facebook.net/en_US/fbevents.js';
const GA = 'https://www.googletagmanager.com/gtag/js?id=G-ABC123';
const ADS = 'https://www.googletagmanager.com/gtag/js?id=AW-999';

function page(options = {}) {
  const logs = [], loaded = [], timers = new Map(), listeners = {}, entries = [], observers = [];
  const session = options.session || new Map();
  let clock = 100, timerId = 0;
  const target = () => ({addEventListener() {}, removeEventListener() {}, dispatchEvent: () => true});

  class Storage {
    constructor(values) { Object.defineProperty(this, 'values', {value: values, enumerable: false}); for (const key of values.keys()) this.show(key); }
    show(key) { Object.defineProperty(this, key, {configurable: true, enumerable: true, get: () => this.values.get(key)}); }
    getItem(key) { return this.values.has(key) ? this.values.get(key) : null; }
    setItem(key, value) { this.values.set(key, String(value)); this.show(key); }
    removeItem(key) { this.values.delete(key); delete this[key]; }
  }
  const jar = new Map(Object.entries(options.cookies || {}));
  class Document {
    get cookie() { return [...jar].map(([name, value]) => name + '=' + value).join('; '); }
    set cookie(text) { const [name, value] = text.split(';')[0].split('='); if (/max-age=0/i.test(text)) jar.delete(name); else jar.set(name, value); }
  }
  const element = (tag) => {
    const node = {...target(), tagName: tag.toUpperCase(), attributes: {}, children: [], style: {setProperty() {}, removeProperty() {}}, hidden: false,
      appendChild(child) { node.children.push(child); child.parentNode = node; if (child.tagName === 'SCRIPT') loaded.push(child); return child; },
      removeChild() {}, setAttribute(name, value) { node.attributes[name] = String(value); if (name === 'src') node.src = value; }, getAttribute: (name) => node.attributes[name] ?? null,
      removeAttribute() {}, contains: () => false, focus() {}, querySelectorAll: () => [], showModal() {}, close() {}};
    return node;
  };
  const document = Object.assign(Object.create(Document.prototype), target(), {
    readyState: 'complete', createElement: element, head: element('head'), body: element('body'),
    querySelectorAll: () => [], querySelector: () => null, getElementById: () => null, getElementsByTagName: () => [],
    currentScript: {src: 'https://www.shop.example/js/consent-ui.js', getAttribute: (name) => name === 'data-subschema-check-mode' && options.mode ? options.mode : null}
  });
  const search = options.search === undefined ? '?check_trackers=demo-1' : options.search;
  const window = {
    document, Document, Storage, URL, console: {}, navigator: {}, innerWidth: 1200,
    location: {hostname: 'www.shop.example', pathname: '/pricing', search, hash: '', href: 'https://www.shop.example/pricing' + search, origin: 'https://www.shop.example', protocol: 'https:'},
    localStorage: new Storage(new Map(Object.entries(options.local || {}))), sessionStorage: new Storage(session),
    performance: {now: () => clock},
    setTimeout(fn, delay) { timers.set(++timerId, {fn, at: clock + (delay || 0)}); return timerId; }, clearTimeout: (id) => timers.delete(id),
    setInterval(fn, delay) { timers.set(++timerId, {fn, at: clock + delay, every: delay}); return timerId; },
    addEventListener(type, fn) { (listeners[type] ||= []).push(fn); }, removeEventListener() {}, dispatchEvent: () => true,
    CustomEvent: class { constructor(type, init) { this.type = type; Object.assign(this, init); } },
    PerformanceObserver: class {
      constructor(callback) { this.callback = callback; }
      observe(settings) {
        observers.push(this);
        assert.equal(JSON.stringify(settings), JSON.stringify({type: 'resource', buffered: true}));
        if (entries.length) this.callback({getEntries: () => entries.slice(0, 250)}, this, {droppedEntriesCount: Math.max(0, entries.length - 250)});
      }
    }
  };
  for (const level of ['log', 'info', 'warn', 'error']) window.console[level] = (...parts) => logs.push([level, ...parts]);
  window.window = window;
  if (options.config !== null) window.SubschemaCheckConfig = {trackerCheck: {value: 'demo-1'}, ...options.config};
  const context = vm.createContext(window);
  const app = {
    window, logs, loaded, session, jar, document, context,
    request(name, initiatorType = 'script', at = clock) {
      entries.push({name, initiatorType, startTime: at});
      for (const observer of observers) observer.callback({getEntries: () => entries.slice(-1)}, observer);
    },
    wait(time) {
      const until = clock + time;
      for (;;) {
        const next = [...timers].filter(([, timer]) => timer.at <= until).sort((a, b) => a[1].at - b[1].at)[0];
        if (!next) break;
        clock = Math.max(clock, next[1].at);
        if (next[1].every) next[1].at += next[1].every; else timers.delete(next[0]);
        next[1].fn();
      }
      clock = until;
    },
    run: (source, filename) => vm.runInContext(source, context, {filename: filename || 'https://www.shop.example/js/inline.js'}),
    start() { app.run(bannerSource, 'https://www.shop.example/js/consent-ui.js'); app.arrive(); return app; },
    // The checker file arrives, when the banner asked for it.
    arrive() { if (loaded.length) app.run(checkSource, loaded[0].src); },
    said: () => logs.map((entry) => entry.slice(1).join(' ')),
    report() { app.wait(4000); const all = logs.filter((entry) => entry[0] === 'log' && String(entry[2]).startsWith('CHECK tracker check')); return all.length ? all[all.length - 1][2] : null; },
    gtm(command, value) { window.subschemaCheckQueue.push([command, value, {source: 'gtm'}]); app.arrive(); }
  };
  (options.before || []).forEach(([name, type]) => app.request(name, type, 20));
  return app;
}
const part = (report, title) => { const at = report.indexOf('\n' + title + '\n'); return at === -1 ? '' : report.slice(at + title.length + 2).split('\n\n')[0]; };

test('nothing runs without the parameter: no wrapped setter, second file, stored key or console line', () => {
  const app = page({search: '?email=someone@example.test'});
  const cookie = Object.getOwnPropertyDescriptor(app.window.Document.prototype, 'cookie').set, setItem = app.window.Storage.prototype.setItem;
  app.start(); app.wait(10000);
  assert.equal(app.loaded.length, 0); assert.deepEqual(app.said(), []); assert.equal(app.session.size, 0);
  assert.equal(Object.getOwnPropertyDescriptor(app.window.Document.prototype, 'cookie').set, cookie);
  assert.equal(app.window.Storage.prototype.setItem, setItem);
  assert.equal(app.window.subschemaCheckTrackerCheck, undefined);
});

test('only the website’s own value turns the check on, and a refusal puts every setter back', () => {
  const right = page().start();
  assert.equal(right.loaded.length, 1); assert.equal(right.loaded[0].src, 'https://www.shop.example/js/tracker-check.js');
  assert.equal(right.window.subschemaCheckTrackerCheck, undefined, 'the hand-over global is gone');
  assert.ok(right.report());
  for (const [options, message] of [
    [{search: '?check_trackers=wrong'}, /value in the address is not this website’s value/],
    [{config: {trackerCheck: {value: 'has spaces'}}}, /off for this website/],
    [{config: {trackerCheck: {value: 'off'}}}, /off for this website/],
    [{config: {trackerCheck: undefined}, search: '?check_trackers=demo-1'}, /off for this website/]
  ]) {
    const app = page(options);
    const cookie = Object.getOwnPropertyDescriptor(app.window.Document.prototype, 'cookie').set, setItem = app.window.Storage.prototype.setItem;
    app.start(); app.wait(6000);
    assert.equal(app.loaded.length, 0);
    assert.equal(app.said().filter((line) => message.test(line)).length, 1, app.said().join());
    assert.equal(Object.getOwnPropertyDescriptor(app.window.Document.prototype, 'cookie').set, cookie);
    assert.equal(app.window.Storage.prototype.setItem, setItem);
    assert.equal(app.session.size, 0);
  }
});

test('the check stays on in the tab, ends with off, and ends when the value changes', () => {
  const session = new Map();
  page({session}).start();
  assert.equal(session.get('subschema_check_trackers'), 'demo-1');
  assert.ok(page({session, search: ''}).start().report(), 'the next page needs no parameter');
  const changed = page({session: new Map(session), search: '', config: {trackerCheck: {value: 'demo-2'}}}).start();
  assert.equal(changed.loaded.length, 0); assert.equal(changed.session.size, 0);
  const off = page({session, search: '?check_trackers=off'}).start();
  assert.equal(off.loaded.length, 0); assert.equal(session.size, 0);
  assert.equal(page({session, search: ''}).start().loaded.length, 0);
});

test('a mistake in trackerCheck never breaks the banner', () => {
  const app = page({config: {trackerCheck: 'demo-1'}}).start();
  assert.equal(app.loaded.length, 0);
  assert.ok(app.said().some((line) => /Ignored trackerCheck because it must be an object/.test(line)));
  assert.ok(!app.said().some((line) => /is not valid, so every optional category stays denied/.test(line)));
  app.window.SubschemaCheck.setConsent({analytics: true});
  assert.equal(app.window.SubschemaCheck.getState().analytics, true);
});

test('GTM sends its settings as a command, before its config, and they win over the page', () => {
  const settings = {name: 'Shop', trackers: [{vendor: 'meta-pixel'}]};
  const app = page({mode: 'gtm', config: {trackerCheck: {value: 'page-value'}}}).start();
  app.gtm('trackerCheck', {value: 'demo-1'});
  app.gtm('config', settings);
  assert.equal(app.loaded.length, 1); assert.ok(app.report());

  const none = page({mode: 'gtm', config: null}).start();
  none.gtm('config', settings);
  assert.ok(none.said().some((line) => /off for this website: no value is set/.test(line)));

  const silent = page({mode: 'gtm', config: null}).start();
  silent.wait(5000);
  assert.ok(silent.said().some((line) => /no settings from GTM yet/.test(line)));
  silent.gtm('trackerCheck', {value: 'demo-1'}); silent.gtm('config', settings);
  assert.ok(silent.report(), 'late settings still start it');

  const unmarked = page({mode: 'gtm', config: null}).start();
  unmarked.window.subschemaCheckQueue.push(['trackerCheck', {value: 'demo-1'}]);
  assert.equal(unmarked.loaded.length, 0);
  const off = page({mode: 'gtm', config: null, search: ''}).start();
  off.gtm('trackerCheck', {value: 'demo-1'}); off.gtm('config', settings);
  assert.deepEqual(off.said(), []);
});

test('a request from before the banner started is read back and flagged by vendor name', () => {
  const app = page({before: [[FB + '?v=2&user=a%40b.test', 'script']]}).start();
  const unlisted = part(app.report(), 'UNLISTED');
  assert.match(unlisted, /script: Meta Pixel, connect\.facebook\.net\/en_US\/fbevents\.js, before CHECK started/);
  assert.doesNotMatch(app.report(), /v=2|user=/, 'URL parameters are never printed');
});

test('a listed tracker is not flagged, waits for consent, then counts as requested', () => {
  const app = page({config: {trackers: [{vendor: 'meta-pixel'}]}}).start();
  let report = app.report();
  assert.equal(part(report, 'UNLISTED'), '');
  assert.match(part(report, 'LISTED, NOT REQUESTED'), /Meta Pixel \(marketing\), waiting for consent, as expected/);
  app.window.SubschemaCheck.setConsent({});
  assert.match(part(app.report(), 'LISTED, NOT REQUESTED'), /waiting for consent/);
  app.window.SubschemaCheck.setConsent({marketing: true});
  app.wait(10); app.request(FB); report = app.report();
  assert.match(report, /0 unlisted, 0 listed but ran too early, 0 listed but not requested/);
});

test('a listed tracker that runs early is reported with why it was not allowed', () => {
  const app = page({config: {trackers: [{vendor: 'meta-pixel'}]}}).start();
  app.request(FB);
  assert.match(part(app.report(), 'LISTED, RAN TOO EARLY'), /script: Meta Pixel \(marketing\), .*0\.1 s, before a choice/);
  const rejected = page({config: {trackers: [{vendor: 'meta-pixel'}]}}).start();
  rejected.window.SubschemaCheck.setConsent({}); rejected.wait(5); rejected.request(FB);
  assert.match(part(rejected.report(), 'LISTED, RAN TOO EARLY'), /after a rejection/);
  const withdrawn = page({config: {trackers: [{vendor: 'meta-pixel'}]}}).start();
  withdrawn.window.SubschemaCheck.setConsent({marketing: true}); withdrawn.wait(5);
  withdrawn.window.SubschemaCheck.setConsent({}); withdrawn.wait(5); withdrawn.request('https://www.facebook.com/tr/?id=1', 'img');
  assert.match(part(withdrawn.report(), 'LISTED, RAN TOO EARLY'), /after a withdrawal/);
  const google = page({config: {trackers: [{vendor: 'google-analytics'}]}}).start();
  google.request(GA);
  assert.match(part(google.report(), 'LISTED, RAN TOO EARLY'), /normal in Advanced Consent Mode, a fault in Basic/);
});

test('one Google host serves several products, told apart by the ID', () => {
  const app = page({config: {trackers: [{vendor: 'google-analytics'}]}}).start();
  app.window.SubschemaCheck.setConsent({analytics: true}); app.wait(5);
  app.request('https://www.googletagmanager.com/gtm.js?id=GTM-NQ7ZTWH9'); app.request(GA); app.request(ADS);
  app.request('https://region1.google-analytics.com/g/collect?v=2&tid=G-ABC123&dl=https%3A%2F%2Fx.test', 'beacon');
  const report = app.report();
  assert.equal(part(report, 'UNLISTED').trim(), 'script: Google Ads, www.googletagmanager.com/gtag/js AW-999, after a choice');
  assert.match(report, /1 Google Tag Manager \(GTM-NQ7ZTWH9\)/);
});

test('an address two vendors share is listed when either is', () => {
  const app = page({config: {trackers: [{vendor: 'google-analytics'}, {vendor: 'google-ads'}]}}).start();
  app.window.SubschemaCheck.setConsent({analytics: true}); app.wait(5);
  app.request('https://stats.g.doubleclick.net/g/collect?v=2', 'fetch');
  assert.match(app.report(), /0 unlisted, 0 listed but ran too early/);
});

test('Google Analytics through the website’s own domain is still named', () => {
  const app = page().start();
  app.request('https://metrics.shop.example/g/collect?v=2&tid=G-ABC123', 'fetch');
  app.request('https://www.shop.example/app.js'); app.request('https://cdn.shop.example/logo.png', 'img');
  const report = app.report();
  assert.match(part(report, 'UNLISTED'), /Google Analytics, metrics\.shop\.example\/g\/collect G-ABC123/);
  assert.match(report, /NOT FLAGGED: 2 of the site's own/);
});

test('own and expected hosts are counted, a typed address makes a tracker match, everything else is flagged', () => {
  const app = page({config: {
    trackers: [{name: 'Acme Chat', category: 'necessary'}, {name: 'hotjar', category: 'analytics'}, {name: 'Unknown Tool', category: 'analytics'}],
    trackerCheck: {value: 'demo-1', siteHosts: ['cdn.example.net'], expected: ['fonts.gstatic.com', 'https://pay.example/js/'],
      match: [{tracker: 'Acme Chat', hosts: ['widget.acme.example', '*'], cookies: ['acme_*', '*']}, {tracker: 'Nobody', hosts: ['x.example']}]}
  }}).start();
  for (const url of ['https://cdn.example.net/a.js', 'https://fonts.gstatic.com/f.woff2', 'https://pay.example/js/v3', 'https://widget.acme.example/w.js',
    'https://pay.example/other', 'https://px.vendor.example/collect', 'https://px.vendor.example/again', 'https://evilshop.example/x.js']) app.request(url);
  app.document.cookie = 'acme_123=1';
  const report = app.report(), unlisted = part(report, 'UNLISTED');
  assert.deepEqual(unlisted.split('\n').map((line) => line.trim()), [
    'script: pay.example/other, before a choice', 'script: px.vendor.example/collect (and 1 more), before a choice', 'script: evilshop.example/x.js, before a choice'
  ]);
  assert.match(report, /NOT FLAGGED: 1 of the site's own, 2 expected/);
  assert.match(part(report, 'LISTED, NO ADDRESS TO CHECK'), /Unknown Tool \(analytics\)/);
  assert.match(part(report, 'LISTED, NOT REQUESTED'), /hotjar \(analytics\), waiting/, 'a typed name finds the vendor’s rules');
  assert.match(part(report, 'NOTES'), /Left out 1 of the addresses for Acme Chat/);
  assert.match(part(report, 'NOTES'), /Left out 1 of the cookie names for Acme Chat/);
  assert.match(part(report, 'NOTES'), /match names "Nobody", which is not in the tracker list/);
});

test('cookies match by exact name or pattern, name the script that set them, and never show values', () => {
  const app = page({cookies: {old_one: 'secret-0'}, config: {declaration: [
    {name: '_ga, _ga_*', provider: 'Google', category: 'necessary', purpose: 'Counts visits', duration: '2 years'}]}}).start();
  app.run('document.cookie = "_ga=secret-1"; document.cookie = "_ga_ABC=secret-2"; document.cookie = "_gax=secret-3; path=/";', 'https://static.vendor.example/t.js?key=1');
  app.run('document.cookie = "_hjSession_1=secret-4"; document.cookie = "_hjTLDTest=1"; document.cookie = "_hjTLDTest=; max-age=0";', 'https://static.hotjar.com/h.js');
  const report = app.report();
  assert.deepEqual(part(report, 'UNLISTED').split('\n').map((line) => line.trim()), [
    'cookie: old_one, already there',
    'cookie: _gax, set by static.vendor.example/t.js, before a choice',
    'cookie: Hotjar, _hjSession_1, set by static.hotjar.com/h.js, before a choice'
  ]);
  assert.doesNotMatch(report, /secret/);
  assert.equal(app.jar.get('_ga'), 'secret-1', 'the write itself still happens');
});

test('storage keys are found with and without setItem, and CHECK’s own keys are left out', () => {
  const app = page().start();
  app.window.SubschemaCheck.setConsent({});
  app.run('localStorage.setItem("tool_a", "1"); sessionStorage.setItem("someone@example.test", "1");', 'https://tool.example/a.js');
  app.window.localStorage.show('tool_b');
  const unlisted = part(app.report(), 'UNLISTED');
  assert.match(unlisted, /local storage: tool_a, set by tool\.example\/a\.js, after a choice/);
  assert.match(unlisted, /local storage: tool_b, after a choice/);
  assert.match(unlisted, /session storage: \(hidden\)/, 'a key that is an email address is not printed');
  assert.doesNotMatch(unlisted, /check_consent|subschema/);
});

test('page text reaches the console as a value, never as its format', () => {
  const app = page().start();
  app.request('https://px.example/%c%s/jane@example.test/x.gif', 'img');
  const report = app.report(), entry = app.logs.find((item) => item[2] === report);
  assert.equal(entry[1], '%s'); assert.equal(entry.length, 3);
  assert.match(report, /px\.example\/%c%s\/\(hidden\)\/x\.gif/);
});

test('after a report, each new unlisted finding gets one line', () => {
  const app = page().start();
  app.report(); const before = app.logs.length;
  app.request(FB); app.request(FB); app.wait(3000);
  const added = app.logs.slice(before);
  assert.equal(added.length, 1); assert.match(added[0][2], /new and unlisted: script: Meta Pixel/);
});

test('a late start that lost early requests says so, and every report says what it did not check', () => {
  const before = Array.from({length: 300}, (_, index) => ['https://www.shop.example/' + index + '.png', 'img']);
  const report = page({before}).start().report();
  assert.match(report, /some early ones may be missing/);
  assert.match(report, /NOT CHECKED: HttpOnly cookies, other companies' cookies, inside iframes, other pages\. This is not a scan/);
});

test('the check changes no consent, storage or tag order', () => {
  const outcome = (search) => {
    const app = page({search, config: {trackers: [{vendor: 'meta-pixel'}]}});
    app.window.dataLayer = [];
    app.start(); app.wait(4000);
    app.window.SubschemaCheck.setConsent({analytics: true}); app.wait(4000);
    return JSON.stringify([app.window.SubschemaCheck.getState(), Object.keys(app.window.localStorage),
      app.window.dataLayer.map(({check_consent_page_view_id, ...entry}) => entry)]);
  };
  assert.equal(outcome('?check_trackers=demo-1'), outcome(''));
});

test('the page keeps working when another script wraps document.cookie too', () => {
  const late = page().start();
  late.run(`(function () { var d = Object.getOwnPropertyDescriptor(Document.prototype, 'cookie'), set = d.set;
    d.set = function (value) { return set.call(this, value + '; secure'); }; Object.defineProperty(Document.prototype, 'cookie', d); document.cookie = 'wrapped=1'; })()`);
  assert.equal(late.jar.get('wrapped'), '1');
  assert.match(part(late.report(), 'UNLISTED'), /cookie: wrapped/);
});

test('a checker file that does not load is named, and recording stops', () => {
  const app = page(); app.run(bannerSource, 'https://www.shop.example/js/consent-ui.js');
  app.loaded[0].onerror();
  assert.ok(app.said().some((line) => /could not load https:\/\/www\.shop\.example\/js\/tracker-check\.js.*content security policy/.test(line)));
  assert.equal(app.session.size, 0);
});

test('tracker rules are valid, cover every built-in vendor and match the checker’s copy', () => {
  assert.deepEqual(sync({check: true}), {ok: true, changed: false, problems: []});
  const change = (edit) => { const copy = JSON.parse(JSON.stringify(rules)); edit(copy.vendors); return validateRules(copy, vendors).join(); };
  assert.equal(change(() => {}), '');
  assert.match(change((list) => list.shift()), /needs a rule for google-tag-manager/);
  assert.match(change((list) => { list[1].cookies = ['_*']; }), /three fixed characters/);
  for (const host of ['*', 'com', 'https://x.example', 'x.example/a b']) assert.match(change((list) => { list[1].hosts = [host]; }), /address that is not/, host);
});

test('the release build ships the checker as its own file, tied to the banner by its hash', async (t) => {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'check-trackers-'));
  t.after(() => fs.rmSync(out, {recursive: true, force: true}));
  const result = await build({outDir: out, minify: false, report: () => {}});
  const read = (name) => fs.readFileSync(path.join(out, 'dist', name));
  const banner = read('subschema-check.js').toString('utf8');
  const hash = require('node:crypto').createHash('sha256').update(read('subschema-check-trackers.js')).digest('base64');
  assert.ok(banner.includes('var trackerCheckFile = {"name":"subschema-check-trackers.js","integrity":"sha256-' + hash + '"};'));
  assert.ok(!banner.includes(TRACKER_CHECK_DECLARATION));
  assert.ok(read('subschema-check-trackers.js').includes('hjViewportId') && !banner.includes('hjViewportId'), 'vendor rules stay out of the banner');
  assert.ok(result.zipEntries.some((name) => name.endsWith('/subschema-check-trackers.js')));
  for (const name of ['tracker-rules.json', 'js/tracker-check.js']) assert.ok(fs.existsSync(path.join(out, 'package/src', name)));
  const app = page(); app.run(banner, 'https://www.shop.example/js/subschema-check.js');
  assert.equal(app.loaded[0].src, 'https://www.shop.example/js/subschema-check-trackers.js');
  assert.equal(app.loaded[0].integrity, 'sha256-' + hash); assert.equal(app.loaded[0].crossOrigin, 'anonymous');
});

function pinnedTerser() {
  try {
    const terser = require(require.resolve('terser', {paths: [base]}));
    return require(require.resolve('terser/package.json', {paths: [base]})).version === require('../../package.json').devDependencies.terser ? terser : null;
  } catch (error) { return null; }
}

test('visitors download under 4 KB for the check, and none of the checker', {skip: !pinnedTerser() && 'the pinned Terser is not installed (npm ci --ignore-scripts)'}, async (t) => {
  const start = bannerSource.indexOf('  var trackerCheck = (function'), end = bannerSource.indexOf('\n  })();', start);
  assert.ok(start !== -1 && end > start);
  const {code} = await pinnedTerser().minify('(function () {' + bannerSource.slice(start, end) + '\n  })(); use(trackerCheck); })();', {compress: true, mangle: true, ecma: 2018});
  t.diagnostic('the switch is ' + code.length + ' bytes minified');
  assert.ok(code.length < 4096, code.length + ' bytes');
});
