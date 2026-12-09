'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function loadController(sandbox = {}) {
  const source = fs.readFileSync(
    path.join(__dirname, '../../assets/controllers/components/ui/website_selector_controller.js'),
    'utf8'
  );
  return vm.runInNewContext(
    source.replace(/^import .*;\n/m, '').replace('export default class', 'class WebsiteSelectorController') +
      '\nWebsiteSelectorController;',
    { Controller: class {}, URL, URLSearchParams, ...sandbox }
  );
}

function createScopePage({ param, format = 'scope', shows, accepts, search = '' }) {
  const submits = [];
  const replaced = [];
  const input = { value: '' };
  const sibling2 = { hidden: false, dataset: {}, nextElementSibling: null };
  const sibling1 = { hidden: false, dataset: {}, nextElementSibling: sibling2 };
  const classes = new Set(['notification', 'scope-bar', 'is-warning']);
  const parts = {
    '[data-scope-bar-current]': { hidden: false },
    '[data-scope-bar-unsupported]': { hidden: true },
    '[data-scope-bar-choice-kind]': { textContent: '' },
    '[data-scope-bar-choice]': { textContent: '' },
  };
  const bar = {
    dataset: { scopeBar: 'website' },
    classList: {
      add: (...n) => n.forEach((x) => classes.add(x)),
      remove: (...n) => n.forEach((x) => classes.delete(x)),
      contains: (n) => classes.has(n),
    },
    querySelector: (sel) => parts[sel] || null,
    nextElementSibling: sibling1,
  };
  const form = {
    dataset: { scopeForm: '', scopeParam: param, scopeFormat: format, scopeShows: shows, scopeAccepts: accepts },
    querySelector: (sel) => (sel === '[data-scope-input]' ? input : null),
    closest: (sel) => (sel === '[data-scope-bar]' ? bar : null),
    submit: () => submits.push(input.value),
  };
  const href = `https://aggregate.test/dashboard/page${search}`;
  const view = {
    location: { search, href },
    history: { state: null, replaceState: (_s, _t, url) => replaced.push(url) },
  };
  return { form, bar, parts, input, siblings: [sibling1, sibling2], submits, replaced, view };
}

function createMockDom({ savedScope = null, cards = [], groupCards = [], inPageSelect = null, scopePage = null, cookie = null } = {}) {
  const storage = new Map();
  if (savedScope) {
    storage.set('aggregate_selected_scope', savedScope);
  }

  const cookies = cookie ? [cookie] : [];
  const classListFor = (initial = []) => {
    const set = new Set(initial);
    return {
      add: (...names) => names.forEach((n) => set.add(n)),
      remove: (...names) => names.forEach((n) => set.delete(n)),
      contains: (n) => set.has(n),
      toggle: (n, force) => {
        const next = force === undefined ? !set.has(n) : Boolean(force);
        if (next) set.add(n);
        else set.delete(n);
        return next;
      },
    };
  };

  const options = [
    { value: 'all', textContent: 'All websites', dataset: {} },
    { value: 'group:retail', textContent: 'Retail', dataset: { groupId: 'retail' }, parentElement: { label: 'Brands' } },
    { value: 'website:site-1', textContent: 'Shop US', dataset: { siteId: 'site-1', token: 'tok-1', groupId: 'retail' } },
    { value: 'website:site-2', textContent: 'Blog', dataset: { siteId: 'site-2', token: 'tok-2', groupId: '' } },
  ];

  const select = {
    tagName: 'SELECT',
    value: 'all',
    options,
    querySelector: (sel) => {
      const match = sel.match(/option\[value="([^"]+)"\]/);
      if (match) {
        return options.find((o) => o.value === match[1]) || null;
      }
      return null;
    },
  };

  // Mock container for cards
  const container = {
    children: [...cards],
    appendChild(child) {
      const idx = this.children.indexOf(child);
      if (idx !== -1) this.children.splice(idx, 1);
      this.children.push(child);
    },
  };

  cards.forEach((c) => {
    c.parentElement = container;
    c.classList = classListFor(c.classList || []);
    if (!c.querySelector) {
      c.querySelector = (sel) => (sel === '[data-scope-matched-badge]' ? c.badge : null);
    }
  });

  const groupContainer = {
    children: [...groupCards],
    appendChild(child) {
      const idx = this.children.indexOf(child);
      if (idx !== -1) this.children.splice(idx, 1);
      this.children.push(child);
    },
  };

  groupCards.forEach((g) => {
    g.parentElement = groupContainer;
    g.classList = classListFor(g.classList || []);
    if (!g.querySelector) {
      g.querySelector = (sel) => {
        if (sel === '.collapsible-card-header') return g.header;
        if (sel === '[data-scope-matched-badge]') return g.badge;
        return null;
      };
    }
  });

  const doc = {
    get cookie() {
      return cookies.join('; ');
    },
    set cookie(val) {
      cookies.push(val);
    },
    querySelectorAll(sel) {
      if (sel === '[data-website-card]') return cards;
      if (sel === '[data-group-card]') return groupCards;
      if (sel === '.global-website-select') return [select];
      return [];
    },
    defaultView: scopePage ? scopePage.view : undefined,
    querySelector(sel) {
      if (sel === 'form[data-scope-form]') return scopePage ? scopePage.form : null;
      if (sel === '#tag-manager-site') return inPageSelect?.id === 'tag-manager-site' ? inPageSelect : null;
      if (sel === '#consent-manager-site') return inPageSelect?.id === 'consent-manager-site' ? inPageSelect : null;
      if (sel === '#website-scope') return inPageSelect?.id === 'website-scope' ? inPageSelect : null;
      if (sel === '#setup-website') return inPageSelect?.id === 'setup-website' ? inPageSelect : null;
      return null;
    },
  };

  select.ownerDocument = doc;

  const mockLocalStorage = {
    getItem: (k) => storage.get(k) || null,
    setItem: (k, v) => storage.set(k, String(v)),
  };

  return { select, doc, container, groupContainer, mockLocalStorage, storage, cookies };
}

test('website selector restores saved selection and expands matching website card on top', () => {
  const badge1 = { hidden: true };
  const card1 = {
    dataset: { websiteCard: '', websiteId: 'site-1', websiteToken: 'tok-1', websiteGroup: 'retail' },
    open: false,
    badge: badge1,
  };

  const badge2 = { hidden: true };
  const card2 = {
    dataset: { websiteCard: '', websiteId: 'site-2', websiteToken: 'tok-2', websiteGroup: '' },
    open: true,
    badge: badge2,
  };

  const { select, mockLocalStorage, container, cookies } = createMockDom({
    savedScope: 'website:site-1',
    cards: [card1, card2],
  });

  const WebsiteSelector = loadController({ localStorage: mockLocalStorage });
  const instance = Object.assign(new WebsiteSelector(), { element: select });
  instance.connect();

  assert.equal(select.value, 'website:site-1');
  assert.equal(card1.open, true, 'matching website card must be expanded');
  assert.equal(card1.classList.contains('is-scope-matched'), true);
  assert.equal(badge1.hidden, false, 'matching badge shown');

  assert.equal(card2.open, false, 'non-matching website card must be collapsed');
  assert.equal(card2.classList.contains('is-scope-matched'), false);
  assert.equal(badge2.hidden, true);
  assert.notEqual(card2.hidden, true, 'non-matching card must NOT be hidden');

  // Matching card should be first in container
  assert.equal(container.children[0], card1, 'matching card must be placed at the top');
  assert.equal(container.children[1], card2);

  // Verify cookies were written
  const cookieString = select.ownerDocument.cookie;
  assert.ok(cookieString.includes('aggregate_scope=website%3Asite-1'));
  assert.ok(cookieString.includes('aggregate_site=site-1'));
});

test('website selector expands all website cards in group when group is chosen', () => {
  const card1 = {
    dataset: { websiteCard: '', websiteId: 'site-1', websiteToken: 'tok-1', websiteGroup: 'retail' },
    open: false,
    badge: { hidden: true },
  };
  const card2 = {
    dataset: { websiteCard: '', websiteId: 'site-2', websiteToken: 'tok-2', websiteGroup: '' },
    open: true,
    badge: { hidden: true },
  };

  const { select, mockLocalStorage, container } = createMockDom({
    savedScope: 'group:retail',
    cards: [card1, card2],
  });

  const WebsiteSelector = loadController({ localStorage: mockLocalStorage });
  const instance = Object.assign(new WebsiteSelector(), { element: select });
  instance.connect();

  assert.equal(select.value, 'group:retail');
  assert.equal(card1.open, true, 'card in group must be opened');
  assert.equal(card1.classList.contains('is-scope-matched'), true);
  assert.equal(card2.open, false, 'card not in group must be collapsed');
  assert.equal(container.children[0], card1, 'group card must be sorted first');
});

test('website selector restores original order when switching to All websites', () => {
  const card1 = {
    dataset: { websiteCard: '', websiteId: 'site-1', websiteToken: 'tok-1', websiteGroup: 'retail' },
    open: false,
    badge: { hidden: true },
  };
  const card2 = {
    dataset: { websiteCard: '', websiteId: 'site-2', websiteToken: 'tok-2', websiteGroup: '' },
    open: false,
    badge: { hidden: true },
  };

  const { select, mockLocalStorage, container } = createMockDom({
    savedScope: 'website:site-2',
    cards: [card1, card2],
  });

  const WebsiteSelector = loadController({ localStorage: mockLocalStorage });
  const instance = Object.assign(new WebsiteSelector(), { element: select });
  instance.connect();

  // With site-2 selected, card2 was moved first
  assert.equal(container.children[0], card2);

  // Now user switches to 'all'
  select.value = 'all';
  instance.change({ target: select });

  assert.equal(container.children[0], card1, 'original order restored');
  assert.equal(container.children[1], card2);
  assert.equal(card1.classList.contains('is-scope-matched'), false);
  assert.equal(card2.classList.contains('is-scope-matched'), false);
});

test('website selector expands matching group card on Groups page', () => {
  const groupCard = {
    dataset: { groupCard: 'retail' },
    classList: ['is-collapsible-card', 'is-collapsed'],
    badge: { hidden: true },
    header: {
      setAttribute(k, v) { this[k] = v; },
    },
  };

  const { select, mockLocalStorage, groupContainer } = createMockDom({
    savedScope: 'group:retail',
    groupCards: [groupCard],
  });

  const WebsiteSelector = loadController({ localStorage: mockLocalStorage });
  const instance = Object.assign(new WebsiteSelector(), { element: select });
  instance.connect();

  assert.equal(groupCard.classList.contains('is-collapsed'), false, 'group card expanded');
  assert.equal(groupCard.classList.contains('is-scope-matched'), true);
  assert.equal(groupCard.header['aria-expanded'], 'true');
  assert.equal(groupCard.badge.hidden, false);
});

function connect({ savedScope = null, scope, cookie = null }) {
  const scopePage = createScopePage(scope);
  const dom = createMockDom({ savedScope, scopePage, cookie });
  const WebsiteSelector = loadController({ localStorage: dom.mockLocalStorage });
  const instance = Object.assign(new WebsiteSelector(), { element: dom.select });
  instance.connect();
  return { ...dom, page: scopePage, instance };
}

function choose(ctx, value) {
  ctx.select.value = value;
  ctx.instance.change({ target: ctx.select });
}

const consentPage = { param: 'site', format: 'site', shows: 'website:site-1', accepts: 'website:site-1 website:site-2' };

test('All websites on Consent manager keeps the choice and hides the website form', () => {
  const ctx = connect({ scope: consentPage });
  assert.equal(ctx.select.value, 'website:site-1', 'first visit shows the page website');

  choose(ctx, 'all');

  assert.equal(ctx.select.value, 'all');
  assert.deepEqual(ctx.page.submits, [], 'no reload into a scope the page cannot edit');
  assert.equal(ctx.page.parts['[data-scope-bar-current]'].hidden, true);
  assert.equal(ctx.page.parts['[data-scope-bar-unsupported]'].hidden, false);
  assert.equal(ctx.page.parts['[data-scope-bar-choice]'].textContent, 'All websites');
  assert.equal(ctx.page.bar.classList.contains('is-info'), true);
  assert.equal(ctx.page.siblings.every((el) => el.hidden), true, 'the old website form is hidden');
  assert.equal(ctx.storage.get('aggregate_selected_scope'), 'all');
});

test('a group on Consent manager names the group', () => {
  const ctx = connect({ scope: consentPage });
  choose(ctx, 'group:retail');

  assert.equal(ctx.page.parts['[data-scope-bar-choice-kind]'].textContent, 'Brands');
  assert.equal(ctx.page.parts['[data-scope-bar-choice]'].textContent, 'Retail');
  assert.equal(ctx.page.bar.classList.contains('is-warning'), true);
});

test('a website on Consent manager reloads the page for that website', () => {
  const ctx = connect({ scope: consentPage });
  choose(ctx, 'website:site-2');

  assert.deepEqual(ctx.page.submits, ['site-2']);
  assert.ok(ctx.select.ownerDocument.cookie.includes('aggregate_site=site-2'));
});

test('picking the page website again after All websites brings its form back', () => {
  const ctx = connect({ scope: consentPage });
  choose(ctx, 'all');
  choose(ctx, 'website:site-1');

  assert.deepEqual(ctx.page.submits, ['site-1']);
});

test('refreshing Consent manager keeps All websites selected', () => {
  // The server fell back to the first website because the cookie names none.
  const ctx = connect({ savedScope: 'all', scope: consentPage });

  assert.equal(ctx.select.value, 'all');
  assert.equal(ctx.storage.get('aggregate_selected_scope'), 'all', 'the choice is not replaced by the fallback');
  assert.deepEqual(ctx.page.submits, []);
  assert.equal(ctx.page.parts['[data-scope-bar-unsupported]'].hidden, false);
});

test('moving from Collection controls with a group chosen to Tag manager keeps the group', () => {
  const ctx = connect({
    savedScope: 'group:retail',
    scope: { param: 'site', format: 'site', shows: 'website:site-1', accepts: 'website:site-1 website:site-2' },
  });

  assert.equal(ctx.select.value, 'group:retail');
  assert.deepEqual(ctx.page.submits, []);
  assert.equal(ctx.page.parts['[data-scope-bar-choice]'].textContent, 'Retail');
});

test('moving to Tag manager with All websites chosen opens the shared configuration where allowed', () => {
  const ctx = connect({
    savedScope: 'all',
    scope: { param: 'site', format: 'site', shows: 'website:site-1', accepts: 'all website:site-1 website:site-2' },
  });

  assert.equal(ctx.select.value, 'all');
  assert.deepEqual(ctx.page.submits, [''], 'an empty site is the shared configuration');
});

test('the shared tag manager configuration shows as All websites', () => {
  const ctx = connect({
    savedScope: 'all',
    scope: { param: 'site', format: 'site', shows: 'all', accepts: 'all website:site-1', search: '?site=' },
  });

  assert.equal(ctx.select.value, 'all');
  assert.deepEqual(ctx.page.submits, []);
});

test('an address that names a website wins over the saved choice and becomes it', () => {
  const ctx = connect({ savedScope: 'all', scope: { ...consentPage, shows: 'website:site-2', search: '?site=site-2' } });

  assert.equal(ctx.select.value, 'website:site-2');
  assert.equal(ctx.storage.get('aggregate_selected_scope'), 'website:site-2');
  assert.deepEqual(ctx.page.submits, []);
});

test('choosing a scope the page cannot edit drops the website from the address so a refresh keeps it', () => {
  const ctx = connect({ scope: { ...consentPage, search: '?site=site-1' } });
  choose(ctx, 'all');

  assert.equal(ctx.page.replaced.length, 1);
  assert.equal(new URL(ctx.page.replaced[0]).searchParams.has('site'), false);
});

test('Collection controls reloads for the chosen scope and keeps it through a refresh', () => {
  const collection = { param: 'scope', shows: 'website:site-1', accepts: 'all group:retail website:site-1 website:site-2' };
  const ctx = connect({ scope: collection });
  choose(ctx, 'group:retail');
  assert.deepEqual(ctx.page.submits, ['group:retail']);

  // A later visit without the scope in the address, where the page loaded another scope.
  const refreshed = connect({ savedScope: 'group:retail', scope: collection });
  assert.equal(refreshed.select.value, 'group:retail');
  assert.deepEqual(refreshed.page.submits, ['group:retail']);
});

test('All websites asks Collection controls for the deployment scope', () => {
  const ctx = connect({ scope: { param: 'scope', shows: 'website:site-1', accepts: 'all website:site-1' } });
  choose(ctx, 'all');

  assert.deepEqual(ctx.page.submits, ['deployment']);
});

test('a page in the chosen scope does not reload', () => {
  const ctx = connect({ savedScope: 'all', scope: { param: 'scope', shows: 'all', accepts: 'all website:site-1' } });

  assert.equal(ctx.select.value, 'all');
  assert.deepEqual(ctx.page.submits, []);
  assert.equal(ctx.page.parts['[data-scope-bar-unsupported]'].hidden, true);
});

test('Collection controls says so when the choice is a scope the user cannot edit', () => {
  const ctx = connect({ savedScope: 'all', scope: { param: 'scope', shows: 'group:retail', accepts: 'group:retail website:site-1' } });

  assert.equal(ctx.select.value, 'all');
  assert.deepEqual(ctx.page.submits, []);
  assert.equal(ctx.page.parts['[data-scope-bar-unsupported]'].hidden, false);
});

test('Setup follows the selector by website token', () => {
  const setup = { param: 'website', format: 'token', shows: 'token:tok-1', accepts: 'token:tok-1 token:tok-2' };
  const ctx = connect({ scope: setup });
  assert.equal(ctx.select.value, 'website:site-1', 'the setup website shows in the selector');

  choose(ctx, 'website:site-2');
  assert.deepEqual(ctx.page.submits, ['tok-2']);

  const grouped = connect({ scope: setup });
  choose(grouped, 'group:retail');
  assert.deepEqual(grouped.page.submits, []);
  assert.equal(grouped.page.parts['[data-scope-bar-unsupported]'].hidden, false);
});

test('the scope cookie stands in when local storage has no choice', () => {
  const ctx = connect({ cookie: 'aggregate_scope=deployment', scope: consentPage });

  assert.equal(ctx.select.value, 'all');
  assert.equal(ctx.page.parts['[data-scope-bar-unsupported]'].hidden, false);
});

test('the duplicate toolbar does not reload the page twice', () => {
  const ctx = connect({ savedScope: 'website:site-2', scope: consentPage });
  ctx.instance.connect();

  assert.deepEqual(ctx.page.submits, ['site-2']);
});
