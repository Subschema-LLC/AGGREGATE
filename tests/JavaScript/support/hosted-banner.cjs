'use strict';

// Runs the built-in banner, public/consent.js, against a small stand-in for a
// browser page, with the settings the server would write into the script.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(process.env.AGGREGATE_CONSENT_SOURCE || path.join(__dirname, '../../../public/consent.js'), 'utf8');
const NAMES = ['cmp_ready', 'cmp_consent', 'cmp_change', 'cmp_optout'];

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
  const requests = [];
  const events = [];
  const storage = {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => { if (options.writeBlocked) throw Error('Blocked'); values.set(key, String(value)); },
    removeItem: (key) => { values.delete(key); }
  };
  const document = target({readyState: 'complete'});
  document.createElement = (tag) => {
    const node = target({tagName: tag.toUpperCase(), textContent: '', children: [], attributes: {}, hidden: false,
      style: {setProperty() {}}});
    node.setAttribute = (key, value) => { node.attributes[key] = String(value); };
    node.getAttribute = (key) => node.attributes[key] ?? null;
    node.appendChild = (child) => { node.children.push(child); child.parentNode = node; return child; };
    node.contains = (other) => { for (let at = other; at; at = at.parentNode) if (at === node) return true; return false; };
    node.closest = () => { for (let at = node; at; at = at.parentNode) if (at.hidden) return at; return null; };
    const inside = () => node.children.flatMap((child) => [child, ...child.inside()]);
    node.inside = inside;
    node.querySelectorAll = () => inside().filter((child) => ['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'A'].includes(child.tagName));
    node.compareDocumentPosition = (other) => (nodes[0].inside().indexOf(other) < nodes[0].inside().indexOf(node) ? 2 : 4);
    node.removeChild = (child) => { node.children.splice(node.children.indexOf(child), 1); return child; };
    Object.defineProperty(node, 'firstChild', {get: () => node.children[0] || null});
    node.focus = () => { document.activeElement = node; };
    nodes.push(node);
    return node;
  };
  document.body = document.createElement('body');
  document.head = document.createElement('head');
  document.currentScript = {src: 'https://analytics.example.test/consent.js', nonce: ''};
  const window = target({localStorage: storage, sessionStorage: storage, dataLayer: [],
    navigator: {globalPrivacyControl: options.gpc === true}, location: {hash: options.hash || ''}});
  // A website's own elements, by the selector the banner looks for.
  document.querySelectorAll = (selector) => (options.page && options.page[selector]) || [];
  window.fetch = (url, init) => { requests.push({url, init}); return options.fetch(url, init); };
  const context = vm.createContext({
    window, document, console, URL,
    CustomEvent: class { constructor(type, details) { this.type = type; Object.assign(this, details); } }
  });
  const configuration = JSON.stringify({namespace: 'Aggregate', name: 'Shop',
    categories: options.categories || ['analytics', 'marketing'], ...(options.config || {})});
  const configured = source.replace("var consentConfig = {namespace: 'Aggregate', name: 'Analytics'};", 'var consentConfig = ' + configuration + ';');
  for (const name of NAMES) document.addEventListener(name, () => events.push(name));
  vm.runInContext(configured, context);
  const byId = (id) => nodes.find((node) => node.id === id);
  const find = (text) => nodes.find((node) => node.textContent === text);
  return {
    window, document, values, events, nodes, requests, byId, find,
    press: (key, extra) => { const event = {type: 'keydown', key, preventDefault() { this.prevented = true; }, ...extra}; byId('ac-consent-panel').dispatchEvent(event); return event; },
    // The panel under the California view's title: filled or plain, whether its line has focus, and what it says.
    optOut: () => {
      const box = byId('ac-consent-california-state'), words = box.children[1];
      return {on: box.className === 'ac-consent-opt-out ac-consent-opt-out--on', shown: !box.hidden, focus: document.activeElement === words.children[0],
        lines: words.children.filter((node) => !node.hidden).map((node) => node.textContent)};
    },
    click: (text) => find(text).dispatchEvent({type: 'click'}),
    panel: () => byId('ac-consent-panel'),
    view: () => byId('ac-consent-california'),
    lines: () => byId('ac-consent-california').children.filter((node) => node.tagName === 'P' && !node.hidden)
      .map((node) => node.textContent)
  };
}

module.exports = {run};
