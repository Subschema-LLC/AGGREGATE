'use strict';

// How the built-in banner's extra views (request form, tracker list, California
// view) behave as a dialog: focus, Tab, Escape, names and status messages.
const assert = require('node:assert/strict');
const test = require('node:test');
const {run} = require('./support/hosted-banner.cjs');

const config = {
  doNotSell: {}, trackerList: {tags: []}, layout: 'bar',
  privacyRequests: {url: 'https://grant.example.test/intake/privacy-requests', siteKey: 'gsk_' + '0123456789abcdef'.repeat(2) + '01234567'}
};
const chosen = () => new Map([['analytics_consent_v1:Aggregate', JSON.stringify({analytics: false, marketing: false})]]);
const VIEWS = [['Make a privacy request', 'ac-consent-request'], ['Trackers on this website', 'ac-consent-trackers'],
  ['Do Not Sell or Share My Personal Information', 'ac-consent-california']];
const backdrop = (app) => app.nodes.find((node) => node.className === 'ac-consent-backdrop');
const inView = (app, id, text) => app.byId(id).inside().find((node) => node.textContent === text);

test('a view is a modal dialog over a dimmed page; the choices are not', () => {
  const app = run({config});
  assert.equal(app.panel().className, 'ac-consent ac-consent--bar');
  assert.equal(app.panel().attributes['aria-modal'], 'false');
  assert.equal(backdrop(app).hidden, true);
  for (const [link, id] of VIEWS) {
    app.click(link);
    assert.equal(app.panel().className, 'ac-consent ac-consent--view', 'as a card, whatever the layout');
    assert.equal(app.panel().attributes['aria-modal'], 'true');
    assert.equal(app.panel().attributes['aria-labelledby'], id + '-title');
    assert.equal(app.byId(id + '-title').tagName, 'H2');
    assert.equal(backdrop(app).hidden, false);
    inView(app, id, 'Back to privacy choices').dispatchEvent({type: 'click'});
    assert.equal(app.panel().className, 'ac-consent ac-consent--bar');
    assert.equal(backdrop(app).hidden, true);
  }
});

test('focus goes to a view’s title and Back returns it to the link', () => {
  const app = run({config});
  for (const [text, id] of VIEWS) {
    const link = app.find(text);
    link.focus(); link.dispatchEvent({type: 'click'});
    assert.equal(app.document.activeElement, app.byId(id + '-title'));
    inView(app, id, 'Back to privacy choices').dispatchEvent({type: 'click'});
    assert.equal(app.document.activeElement, link);
  }
});

test('Escape and Close return focus to where it was on the page', () => {
  for (const close of [(app) => app.press('Escape'), (app) => inView(app, 'ac-consent-trackers', 'Close privacy settings').dispatchEvent({type: 'click'})]) {
    const app = run({config, values: chosen()});
    const link = app.document.createElement('a'); app.document.body.appendChild(link); link.focus();
    app.window.AggregateConsent.openTrackerList();
    close(app);
    assert.equal(app.panel().hidden, true); assert.equal(backdrop(app).hidden, true);
    assert.equal(app.document.activeElement, link);
    app.window.AggregateConsent.openTrackerList(); link.hidden = true; close(app);
    assert.equal(app.document.activeElement, app.find('Privacy choices'), 'or to the reopen button when that is gone');
  }
});

test('closing a view before any choice leaves the banner asking', () => {
  const app = run({config});
  const link = app.find('Trackers on this website');
  link.focus(); link.dispatchEvent({type: 'click'});
  app.press('Escape');
  assert.equal(app.panel().hidden, false); assert.equal(app.byId('ac-consent-trackers').hidden, true);
  assert.equal(app.document.activeElement, link);
  app.press('Escape');
  assert.equal(app.panel().hidden, true, 'Escape on the choices still hides them');
  assert.equal(app.values.size, 0, 'and saves nothing');
});

test('Tab stays inside a view, with a radio group as one stop, and leaves the banner free', () => {
  const app = run({config});
  assert.equal(app.press('Tab').prevented, undefined);
  app.click('Make a privacy request');
  const last = inView(app, 'ac-consent-request', 'Close privacy settings');
  const radio = (kind) => app.byId('ac-consent-request-kind-' + kind);
  assert.equal(app.press('Tab', {shiftKey: true}).prevented, true, 'from the title');
  assert.equal(app.document.activeElement, last);
  assert.equal(app.press('Tab').prevented, true);
  assert.equal(app.document.activeElement, radio('access'));
  radio('delete').focus();
  assert.equal(app.press('Tab').prevented, undefined, 'on to the email field');
  assert.equal(app.press('Tab', {shiftKey: true}).prevented, true, 'any radio of the first group is the first stop');
  assert.equal(app.document.activeElement, last);
  app.byId('ac-consent-request-email').focus();
  assert.equal(app.press('Tab', {shiftKey: true}).prevented, undefined);
});

test('sending a request is announced from inside the dialog, and its outcome takes focus', async () => {
  let answer;
  const app = run({config, fetch: () => new Promise((resolve) => { answer = resolve; })});
  app.click('Make a privacy request');
  app.byId('ac-consent-request-kind-access').checked = true;
  app.byId('ac-consent-request-email').value = 'person@example.test';
  app.nodes.find((node) => node.tagName === 'FORM').dispatchEvent({type: 'submit', preventDefault() {}});
  const progress = app.byId('ac-consent-request').inside().find((node) => node.attributes.role === 'status');
  assert.equal(progress.textContent, 'Sending your request…');
  answer({status: 202}); await new Promise(setImmediate);
  assert.equal(progress.textContent, '');
  assert.match(app.document.activeElement.textContent, /^Check your email/);
  assert.equal(app.requests.length, 1);
});

test('every field and control in the views has a name', () => {
  const app = run({config, categories: ['analytics', 'marketing']});
  const all = app.panel().inside();
  for (const node of all) {
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(node.tagName)) {
      const label = all.find((entry) => entry.tagName === 'LABEL' && (entry.attributes.for === node.id || entry.contains(node)));
      assert.ok(label && [label, ...label.inside()].some((entry) => entry.textContent.trim()), node.id);
    }
    if (node.tagName === 'BUTTON') assert.ok(node.attributes['aria-label'] || node.textContent, node.className);
  }
});

test('no text is faded: the theme check promises 4.5:1 for the colors themselves', () => {
  const fs = require('node:fs'), path = require('node:path');
  for (const name of ['public/consent.css', 'micro-consent-dropins/css/consent-ui.css']) {
    const css = fs.readFileSync(path.join(__dirname, '../..', name), 'utf8').replace(/@keyframes[^{]+\{(?:[^{}]*\{[^}]*\})+\s*\}/g, '');
    const faded = [...css.matchAll(/([^{}]+)\{[^}]*\bopacity: 0?\.\d+/g)].map((match) => match[1].trim());
    assert.deepEqual(faded.filter((selector) => !/:disabled/.test(selector)), [], name);
  }
});
