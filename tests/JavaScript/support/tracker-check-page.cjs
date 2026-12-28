'use strict';

// A small stand-in for a browser page that runs a banner with the tracker
// check: CHECK's consent-ui.js, or with {hosted: true} Aggregate's own
// public/consent.js, each with the shared tracker-check.js.

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const base = path.join(__dirname, '../../..');
const read = (name) => fs.readFileSync(path.join(base, name), 'utf8');
const checkSource = read('micro-consent-dropins/js/tracker-check.js');
const check = {name: 'CHECK', source: read('micro-consent-dropins/js/consent-ui.js'), src: 'https://www.shop.example/js/consent-ui.js'};
const hosted = {name: 'Consent manager lite', source: read('public/consent.js'), src: 'https://stats.example/cmp-lite/sites/shop/consent.js'};
// The hosted banner's settings, as the server writes them into the script.
function configured(config) {
  const before = "var consentConfig = {namespace: 'Aggregate', name: 'Analytics'};";
  assert.ok(hosted.source.includes(before));
  return hosted.source.replace(before, () => 'var consentConfig = ' + JSON.stringify({
    namespace: 'Aggregate', name: 'Shop', siteId: 'shop', categories: ['analytics', 'marketing'],
    trackerCheck: {value: 'demo-1', file: hosted.src + '?tracker_check=1&min=1'}, ...config
  }) + ';');
}

function page(options = {}) {
  const banner = options.hosted ? hosted : check;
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
    currentScript: {src: banner.src, getAttribute: (name) => name === 'data-subschema-check-mode' && options.mode ? options.mode : null}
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
  if (options.config !== null && !options.hosted) window.SubschemaCheckConfig = {trackerCheck: {value: 'demo-1'}, ...options.config};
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
    start() { app.run(options.hosted ? configured(options.config) : banner.source, banner.src); app.arrive(); return app; },
    // The checker file arrives, when the banner asked for it.
    arrive() { if (loaded.length) app.run(checkSource, loaded[0].src); },
    said: () => logs.map((entry) => entry.slice(1).join(' ')),
    report() { app.wait(4000); const all = logs.filter((entry) => entry[0] === 'log' && String(entry[2]).startsWith(banner.name + ' tracker check')); return all.length ? all[all.length - 1][2] : null; },
    gtm(command, value) { window.subschemaCheckQueue.push([command, value, {source: 'gtm'}]); app.arrive(); }
  };
  (options.before || []).forEach(([name, type]) => app.request(name, type, 20));
  return app;
}
const part = (report, title) => { const at = report.indexOf('\n' + title + '\n'); return at === -1 ? '' : report.slice(at + title.length + 2).split('\n\n')[0]; };

module.exports = {page, part};
