'use strict';

// The tracker check in Aggregate's hosted banner, public/consent.js: the same
// switch and the same tracker-check.js as CHECK by Subschema, fed from the
// website's own consent settings.

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const {page, part} = require('./support/tracker-check-page.cjs');

const FB = 'https://connect.facebook.net/en_US/fbevents.js';
const open = (options = {}) => page({hosted: true, ...options}).start();

test('the switch is the same code in both banners', () => {
  const block = (name) => {
    const source = fs.readFileSync(path.join(__dirname, '../..', name), 'utf8');
    return source.slice(source.indexOf('  function trackerCheckSwitch('), source.indexOf('  // END tracker check switch'));
  };
  assert.ok(block('public/consent.js').length > 1000);
  assert.equal(block('public/consent.js'), block('micro-consent-dropins/js/consent-ui.js'));
});

test('nothing runs, loads or is stored without the parameter', () => {
  const app = open({search: ''}); app.wait(10000);
  assert.equal(app.loaded.length, 0); assert.deepEqual(app.said(), []); assert.equal(app.session.size, 0);
});

test('the check loads from the banner’s own address and reports under the hosted banner’s name', () => {
  const app = open({before: [[FB, 'script']]});
  assert.equal(app.loaded[0].src, 'https://stats.example/cmp-lite/sites/shop/consent.js?tracker_check=1&min=1');
  const report = app.report();
  assert.match(report, /^Consent manager lite tracker check: \/pricing \(opt-in region, no choice made yet\)/);
  assert.match(part(report, 'UNLISTED'), /script: Meta Pixel, .*before Consent manager lite started/);
  assert.doesNotMatch(report, /CHECK started/);
  assert.match(report, /\nNot seeing a tracker here does not guarantee there are none\.$/);
});

test('it is off without a value in the settings, and refuses another value', () => {
  const off = open({config: {trackerCheck: undefined}}); off.wait(6000);
  assert.equal(off.loaded.length, 0);
  assert.ok(off.said().some((line) => /off for this website: no value is set/.test(line)));
  const wrong = open({search: '?check_trackers=wrong'});
  assert.equal(wrong.loaded.length, 0);
  assert.ok(wrong.said().some((line) => /not this website’s value/.test(line)));
});

test('tag manager tags, listed trackers, external tags and the declaration all count as listed', () => {
  const app = open({config: {
    trackerCheck: {value: 'demo-1', file: 'https://stats.example/cmp-lite/sites/shop/consent.js?tracker_check=1&min=1',
      tags: [{name: 'ads', category: 'marketing', src: FB}, {name: 'widget', category: 'none', src: 'https://widget.example/w.js?v={{Version}}'}]},
    trackers: [{vendor: 'hotjar', name: 'Hotjar', category: 'analytics'}],
    externalTags: [{id: 'clarity', name: 'Microsoft Clarity', category: 'analytics'}],
    declaration: [{name: 'basket', provider: 'Shop', category: 'necessary', purpose: 'Keeps the basket', duration: 'Session'}]
  }, cookies: {basket: '1'}});
  app.window.AggregateConsent.setConsent({analytics: true, marketing: true}); app.wait(5);
  for (const url of [FB, 'https://widget.example/w.js?v=3', 'https://static.hotjar.com/h.js', 'https://www.clarity.ms/tag/x']) app.request(url);
  assert.match(app.report(), /0 unlisted, 0 listed but ran too early, 0 listed but not requested/);
  assert.match(app.report(), /NO UNLISTED TRACKERS FOUND/);
});

test('a listed tag manager tag that runs before consent is reported', () => {
  const app = open({config: {trackerCheck: {value: 'demo-1', tags: [{name: 'ads', category: 'marketing', src: FB}]}}});
  app.request(FB);
  assert.match(part(app.report(), 'LISTED, RAN TOO EARLY'), /script: ads \(marketing\), .*before a choice/);
});

test('Aggregate’s own scripts, requests, cookies and storage are left out', () => {
  const app = open();
  app.window.AggregateConsent.setConsent({analytics: true}); app.wait(5);
  for (const url of ['https://stats.example/lib.js', 'https://stats.example/api/receive', 'https://stats.example/tms-lite/sites/shop/tag.js',
    'https://stats.example/cmp-lite/sites/shop/consent.js']) app.request(url);
  app.document.cookie = 'aggregate_visitor_id=1';
  app.window.localStorage.setItem('aggregate_session', '{}');
  app.window.sessionStorage.setItem('aggregate_attribution:shop', '{}');
  const report = app.report();
  assert.equal(part(report, 'UNLISTED'), '', report);
  app.request('https://stats.example/other/pixel.gif', 'img');
  app.wait(3000);
  assert.ok(app.said().some((line) => /new and unlisted: img: stats\.example\/other\/pixel\.gif/.test(line)), 'another file on that server is not hidden');
});

test('the check changes no choice, stored choice or event', () => {
  const outcome = (search) => {
    const app = open({search}); app.wait(4000);
    app.window.AggregateConsent.setConsent({analytics: true}); app.wait(4000);
    return JSON.stringify([app.window.AggregateConsent.getState(), Object.keys(app.window.localStorage)]);
  };
  assert.equal(outcome('?check_trackers=demo-1'), outcome(''));
});
