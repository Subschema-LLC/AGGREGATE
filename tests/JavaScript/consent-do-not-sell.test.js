'use strict';

// The built-in banner's California view: a Do Not Sell or Share link in the
// footer row that opens a view inside the banner, as the privacy request form does.
const assert = require('node:assert/strict');
const test = require('node:test');
const {run} = require('./support/hosted-banner.cjs');

const LINK = 'Do Not Sell or Share My Personal Information';
const siteKey = 'gsk_' + '0123456789abcdef'.repeat(2) + '01234567';
const grant = {url: 'https://grant.example.test/intake/privacy-requests', siteKey};

const on = {doNotSell: {}};
const saved = (state) => new Map([['analytics_consent_v1:Aggregate', JSON.stringify(state)]]);

test('the California view and its link stay out of the banner unless configured', () => {
  for (const doNotSell of [undefined, null, true, [], {categories: 'marketing'}]) {
    const app = run({config: doNotSell === undefined ? {} : {doNotSell}});
    assert.equal(app.find(LINK), undefined, JSON.stringify(doNotSell));
    app.window.AggregateConsent.openDoNotSell();
    assert.equal(app.view(), undefined);
  }
});

test('the footer link opens the California view in the banner, as the request form opens, and Back returns', () => {
  const app = run({config: on});
  const link = app.find(LINK);
  assert.equal(link.tagName, 'BUTTON');
  assert.equal(link.className, 'ac-consent-link');
  assert.equal(link.attributes['aria-controls'], 'ac-consent-california');
  const row = app.panel().children.find((node) => node.className === 'ac-consent-links');
  assert.equal(row.children.includes(link), true, 'the link sits in the footer row of links');
  assert.equal(app.view().hidden, true);
  link.dispatchEvent({type: 'click'});
  assert.equal(app.view().hidden, false);
  assert.equal(app.document.activeElement, app.byId('ac-consent-california-title'));
  assert.equal(app.panel().attributes['aria-labelledby'], 'ac-consent-california-title');
  assert.deepEqual(app.lines(), [
    'You can opt out of this website selling or sharing your personal information, including sharing it for targeted advertising. Opting out turns off the categories below in this browser and tells this website’s connected tools.',
    'Turned off when you opt out: Marketing',
    'This choice is saved in this browser only. Make it again on other browsers and devices. To ask this website to stop selling or sharing personal information it already holds, send a privacy request.'
  ]);
  assert.deepEqual(app.optOut(), {on: false, shown: true, focus: false, lines: ['You have not opted out in this browser.']});
  assert.equal(app.view().children[1].id, 'ac-consent-california-state', 'the state sits right under the title');
  assert.equal(app.panel().attributes['aria-describedby'], 'ac-consent-california-state ac-consent-california-intro');
  assert.deepEqual(app.events, ['cmp_ready'], 'opening the view is not a choice');
  app.click('Back to privacy choices');
  assert.equal(app.view().hidden, true);
  assert.equal(app.panel().attributes['aria-labelledby'], 'ac-consent-title');
});

test('opting out turns off only the sale categories, keeps other choices, saves and fires cmp_optout', () => {
  const app = run({categories: ['analytics', 'marketing', 'functional'], config: on,
    values: saved({analytics: true, marketing: true, functional: true})});
  const cleaned = [];
  app.window.AggregateCMP.onOptOut((state) => cleaned.push(state.categories.marketing));
  app.window.AggregateConsent.openDoNotSell();
  app.click('Opt out of selling and sharing');
  assert.deepEqual(JSON.parse(JSON.stringify(app.window.AggregateConsent.getState())), {analytics: true, marketing: false, functional: true});
  assert.deepEqual(JSON.parse(app.values.get('analytics_consent_v1:Aggregate')), {analytics: true, marketing: false, functional: true});
  assert.deepEqual(app.events, ['cmp_consent', 'cmp_change', 'cmp_optout']);
  assert.equal(app.window.AggregateCMP.state.source, 'do_not_sell');
  assert.deepEqual(cleaned, [false]);
  assert.equal(app.view().hidden, false, 'the view stays open and shows the result');
  const done = {on: true, shown: true, focus: true, lines: ['You have opted out in this browser.', 'To undo this, go back to privacy choices and choose again.']};
  assert.deepEqual(app.optOut(), done);
  assert.equal(app.find('Opt out of selling and sharing').hidden, true, 'no button that would change nothing');
  app.click('Close privacy settings');
  assert.equal(app.panel().hidden, true);
  assert.equal(app.document.activeElement, app.find('Privacy choices'));
  app.window.AggregateConsent.openDoNotSell();
  assert.deepEqual(app.optOut(), {...done, focus: false});
  // The undo it describes: back to the choices, and choose again.
  app.click('Back to privacy choices');
  app.byId('ac-consent-marketing').checked = true;
  app.click('Save selected choices');
  assert.equal(app.window.AggregateConsent.getState().marketing, true);
  app.window.AggregateConsent.openDoNotSell();
  assert.equal(app.optOut().on, false);
  assert.equal(app.find('Opt out of selling and sharing').hidden, false);
});

test('an opt-out that could not be saved says so instead of how to undo it', () => {
  const app = run({config: on, writeBlocked: true});
  app.window.AggregateConsent.openDoNotSell();
  app.click('Opt out of selling and sharing');
  assert.equal(app.optOut().on, true);
  assert.match(app.optOut().lines[1], /could not be saved/);
});

test('the sale categories can be named, and a website with none still records the opt-out', () => {
  const named = run({categories: ['analytics', 'ads', 'marketing'], config: {doNotSell: {categories: ['ads', 'missing']}},
    values: saved({analytics: true, ads: true, marketing: true})});
  named.window.AggregateConsent.openDoNotSell();
  assert.equal(named.lines()[1], 'Turned off when you opt out: Ads');
  named.click('Opt out of selling and sharing');
  assert.deepEqual(JSON.parse(JSON.stringify(named.window.AggregateConsent.getState())), {analytics: true, ads: false, marketing: true});
  const none = run({categories: ['analytics'], config: on});
  none.window.AggregateConsent.openDoNotSell();
  assert.deepEqual(none.lines().slice(1, 2), ['This website lists no optional category that it sells or shares. Opting out still records your choice in this browser.']);
  assert.equal(none.optOut().shown, false, 'nothing here can tell a saved opt-out from another choice');
  none.click('Opt out of selling and sharing');
  assert.equal(none.events.includes('cmp_optout'), true);
  assert.deepEqual([none.optOut().shown, none.optOut().on], [true, true]);
});

test('Global Privacy Control shows as an opt-out, with its own line', () => {
  const app = run({gpc: true, config: on});
  app.window.AggregateConsent.openDoNotSell();
  assert.deepEqual(app.optOut(), {on: true, shown: true, focus: false, lines: ['You have opted out in this browser.',
    'Your browser sends Global Privacy Control, which this website treats as a request to opt out in this browser. To undo it, turn the signal off in your browser.']});
  assert.equal(app.find('Opt out of selling and sharing').hidden, true);
});

test('data-cmp-optout, the hook attribute and the fragment open the California view when it is on', () => {
  const app = run({config: on, values: saved({analytics: false, marketing: false})});
  const click = (selector) => {
    let prevented = false;
    app.document.dispatchEvent({type: 'click', target: {closest: (asked) => (asked === selector ? {} : null)},
      preventDefault: () => { prevented = true; }});
    return prevented;
  };
  assert.equal(app.panel().hidden, true);
  assert.equal(click('[data-cmp-optout]'), true);
  assert.equal(app.view().hidden, false);
  app.window.AggregateConsent.open();
  assert.equal(click('[data-aggregate-do-not-sell], a[href="#aggregate-do-not-sell"]'), true);
  assert.equal(app.view().hidden, false);
  app.window.AggregateConsent.open();
  app.window.location.hash = '#aggregate-do-not-sell';
  app.window.dispatchEvent({type: 'hashchange'});
  assert.equal(app.view().hidden, false);
  app.window.AggregateCMP.openOptOut();
  assert.equal(app.view().hidden, false);
  const off = run({values: saved({analytics: false, marketing: false})});
  off.document.dispatchEvent({type: 'click', target: {closest: (asked) => (asked === '[data-cmp-optout]' ? {} : null)},
    preventDefault() {}});
  assert.equal(off.panel().hidden, false, 'without the view the opt-out opens the choices, as before');
});

test('with an opt_out request kind, the view links to the request form with that kind chosen', () => {
  const app = run({config: {...on, privacyRequests: grant}});
  app.window.AggregateConsent.openDoNotSell();
  app.click('Send an opt-out request');
  assert.equal(app.byId('ac-consent-request').hidden, false);
  assert.equal(app.byId('ac-consent-request-kind-opt_out').checked, true);
  const without = run({config: {...on, privacyRequests: {...grant, kinds: ['access']}}});
  assert.equal(without.find('Send an opt-out request'), undefined);
});
