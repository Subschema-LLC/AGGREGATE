/*! SPDX-License-Identifier: AGPL-3.0-only; see LICENSE in the source repository. */
(function () {
  'use strict';
  var consentConfig = {namespace: 'Aggregate', name: 'Analytics'};
  var consentStyles = null;
  if (window.AggregateConsent) return;
  var currentScript = document.currentScript;
  var scriptNonce = currentScript && currentScript.nonce;
  var scriptSource = currentScript && currentScript.src;

  // BEGIN tracker check switch: the hosted banner, public/consent.js, holds a copy. Edit it in micro-consent-dropins/js/consent-ui.js, then run node scripts/sync-check-vendors.cjs.
  // ?check_trackers=<value> turns on a console report of the scripts, requests,
  // cookies and storage this page uses that the banner's settings don't list.
  // The value is a switch, not a password: anyone can read it in the page, so
  // the check only reads, writes to this visitor's console and keeps one
  // sessionStorage key while the tab is open. It never changes consent and sends
  // nothing. Without the parameter or that key this returns null and costs one
  // look at each. With one of them, recording starts at once, because the value
  // to compare can come later (from GTM); a value that doesn't match stops it.
  // Detection and the report are in the check's own file, tracker-check.js.
  //
  // banner: name (how the report calls the banner), log(level, message), script
  // and nonce (of the banner's script tag), file {name, integrity, help}, later()
  // (true while settings can still arrive), view() (the settings, state and
  // consent type the report reads) and chosen() (whether the visitor has chosen).
  function trackerCheckSwitch(banner) {
    var sessionKey = 'subschema_check_trackers';
    var given = null, stopped = false, running = false, final = false, settings = null, undo = [];
    try {
      var typed = /[?&]check_trackers=([^&]*)/.exec(window.location.search);
      given = typed ? decodeURIComponent(typed[1]) : window.sessionStorage.getItem(sessionKey);
      if (!typed && /check_trackers=/.test(window.location.hash)) banner.log('warn', 'Tracker check: check_trackers has no effect after the # in the address. Put ?check_trackers=<value> before the #.');
    } catch (error) {}
    if (!given) return null;
    function forget() { try { window.sessionStorage.removeItem(sessionKey); } catch (error) {} }
    if (given === 'off') { forget(); banner.log('info', 'Tracker check: off in this tab.'); return null; }
    function field(object, key) {
      return object && typeof object === 'object' && Object.prototype.hasOwnProperty.call(object, key) ? object[key] : undefined;
    }
    function now() { try { return window.performance.now(); } catch (error) { return 0; } }
    function storageKeys(area) { try { return Object.keys(window[area]); } catch (error) { return []; } }
    var evidence = {
      name: banner.name, startedAt: now(), local: storageKeys('localStorage'), session: storageKeys('sessionStorage'),
      cookies: (function () { try { return document.cookie.split(/; */).map(function (pair) { return pair.split('=')[0]; }); } catch (error) { return []; } })(),
      // Cookie and storage writes since then, each with the call stack that names its script.
      writes: [],
      // Each consent state with its time, on the clock request start times use.
      consent: [],
      // The website's own waiting tags that the banner has started.
      tags: [],
      script: banner.script, sessionKey: sessionKey, now: now,
      settings: function () { return settings; },
      banner: banner.view,
      changed: null
    };
    function noteWrite(kind, name) {
      if (!stopped && typeof name === 'string' && evidence.writes.length < 500) {
        evidence.writes.push({kind: kind, name: name, at: now(), stack: String(new Error().stack)});
      }
    }
    // Replaces a browser setter with one that notes the write and then does it.
    function watch(owner, name, slot, note) {
      try {
        var original = Object.getOwnPropertyDescriptor(owner.prototype, name);
        var watched = Object.getOwnPropertyDescriptor(owner.prototype, name);
        if (!original.configurable || typeof original[slot] !== 'function') return;
        watched[slot] = function () {
          try { note.apply(this, arguments); } catch (error) {}
          return original[slot].apply(this, arguments);
        };
        Object.defineProperty(owner.prototype, name, watched);
        undo.push(function () {
          // Leave a setter that another script has wrapped since.
          if (Object.getOwnPropertyDescriptor(owner.prototype, name)[slot] === watched[slot]) Object.defineProperty(owner.prototype, name, original);
        });
      } catch (error) {}
    }
    watch(window.Document, 'cookie', 'set', function (value) {
      if (typeof value === 'string' && !/;\s*(max-age=(0|-)|expires=[^;]*\b1970\b)/i.test(value)) noteWrite('cookie', value.split('=')[0].trim());
    });
    watch(window.CookieStore, 'set', 'value', function (name) { noteWrite('cookie', typeof name === 'string' ? name : field(name, 'name')); });
    watch(window.Storage, 'setItem', 'value', function (name) { noteWrite(this === window.sessionStorage ? 'session' : 'local', name); });
    function stop(reason) {
      stopped = true;
      forget();
      undo.forEach(function (restore) { try { restore(); } catch (error) {} });
      banner.log('warn', 'Tracker check: ' + reason);
    }
    function load() {
      var address, file = field(settings, 'file');
      try { address = new URL(file === undefined ? banner.file.name : file, banner.script || window.location.href).href; }
      catch (error) { stop('its file address is not valid.'); return; }
      // The check's file hands itself over through this global, which is gone again before it runs.
      window.subschemaCheckTrackerCheck = function (start) { delete window.subschemaCheckTrackerCheck; if (!stopped) start(evidence); };
      var loader = document.createElement('script');
      loader.async = true;
      if (banner.nonce) loader.nonce = banner.nonce;
      if (banner.file.integrity) { loader.integrity = banner.file.integrity; loader.crossOrigin = 'anonymous'; }
      loader.onerror = function () { stop('could not load ' + address + '. ' + banner.file.help); };
      loader.src = address;
      document.head.appendChild(loader);
    }
    window.setTimeout(function () {
      if (running || stopped) return;
      if (banner.later()) banner.log('warn', 'Tracker check: no settings from GTM yet, so nothing is reported.');
      else stop('off for this website: no value is set.');
    }, 5000);
    return {
      evidence: evidence,
      // Settings from GTM's trackerCheck command, which win, or from the banner's own.
      use: function (next, wins) {
        if (stopped || (final && !wins)) return;
        var value = field(next, 'value');
        final = wins; settings = next;
        if (typeof value !== 'string' || value === 'off' || !/^[A-Za-z0-9_-]{1,64}$/.test(value)) { stop('off for this website: its value must be 1 to 64 letters, digits, - or _, and not "off".'); return; }
        if (value !== given) { stop('the value in the address is not this website’s value.'); return; }
        try { window.sessionStorage.setItem(sessionKey, given); } catch (error) {}
        if (!running) { running = true; load(); }
      },
      // The banner has its settings, or null. With last, no others are coming.
      settle: function (next, last) {
        if (next) this.use(next, false);
        else if (last && !final && !stopped) stop('off for this website: no value is set.');
      },
      consent: function () {
        var next = {at: now(), state: banner.view().state, chosen: banner.chosen()}, last = evidence.consent[evidence.consent.length - 1];
        if (stopped || (last && last.chosen === next.chosen && JSON.stringify(last.state) === JSON.stringify(next.state))) return;
        evidence.consent.push(next);
        if (evidence.changed) evidence.changed();
      }
    };
  }
  // END tracker check switch
  // Off unless a tester opens the page with ?check_trackers=<value>. The check's
  // own file comes from this script's address with tracker_check=1 added.
  var trackerCheck = trackerCheckSwitch({
    name: 'Consent manager lite', script: scriptSource, nonce: scriptNonce,
    file: {name: 'consent.js?tracker_check=1&min=1', integrity: '', help: 'Allow it in your content security policy, and check that this website’s tracker check is still on.'},
    log: function (level, message) { try { window.console[level]('Consent manager lite: ' + message); } catch (error) {} },
    later: function () { return false; },
    view: trackerCheckView,
    chosen: function () { return chosen; }
  });
  // This banner's settings in the shape the check reads. The tag manager's tags,
  // trackers, external_tags and declaration are what the website lists. The rest
  // is Aggregate's own: the names it stores, and the addresses it serves.
  function trackerCheckView() {
    var settings = own(consentConfig, 'trackerCheck');
    var origin = '';
    try { origin = new URL(own(settings, 'file') || scriptSource, scriptSource).href.split('/cmp-lite/')[0].replace(/\/consent(-manager)?(\.min)?\.js.*$/, ''); } catch (error) {}
    function rows(names, category) { return names.map(function (name) { return {name: name, category: category}; }); }
    return {
      state: state(), consentType: consentType(),
      own: (origin ? ['/cmp-lite/', '/tms-lite/', '/lib.js', '/consent.', '/consent-manager.js', '/aggregate.', '/tag-manager.', '/api/receive'].map(function (path) { return origin + path; }) : [])
        .concat([privacyRequests && privacyRequests.url, termsAcceptance && termsAcceptance.grant && termsAcceptance.grant.url]),
      config: {
        storageKey: storageKey, aggregateNamespace: consentConfig.namespace,
        trackers: (own(settings, 'tags') || []).concat(listedTrackers), externalTags: externalTags,
        declaration: declaration.concat(rows(['aggregate_visitor_id', 'aggregate_session_id', 'aggregate_session'], 'analytics'),
          rows(['aggregate_page_sequence:*', 'aggregate_attribution:*'], 'necessary'))
      }
    };
  }

  // Wording, colors and buttons come from the website's consent_manager YAML,
  // validated by the server. Anything missing or malformed uses these defaults.
  // Keep in step with ConsentAppearance::DEFAULT_TEXT (a test compares them).
  var defaultText = {
    "title": "{name}: privacy choices",
    "description": "Choose which optional categories to allow. Enhanced analytics uses browser identifiers and additional event details. Tags in each selected category may load third-party scripts.",
    "details": [
      "Coarse anonymous measurement may continue after rejection. You can change your choice here at any time. Withdrawal removes analytics identifiers and stops future enhanced detail; it does not erase stored history.",
      "After withdrawal, reload this page to stop optional scripts already loaded. Tags configured to require no consent can run regardless of these choices. See this website’s privacy notice for its data, purposes, and providers."
    ],
    "categoriesLegend": "Optional categories",
    "categories": {"analytics": "Enhanced analytics"},
    "categoryTags": "Includes: {tags}",
    "reject": "Reject all optional categories",
    "accept": "Accept all optional categories",
    "save": "Save selected choices",
    "reopen": "Privacy choices",
    "dismiss": "Close this notice",
    "dismissReject": "Reject all optional categories and close",
    "privacyLink": "Read this website’s privacy notice",
    "statusApplied": "Your privacy choices have been applied.",
    "statusNotSaved": "This choice could not be saved; choose again on your next visit.",
    "statusOtherTab": "Your privacy choices were updated in another tab.",
    "requestLink": "Make a privacy request",
    "requestTitle": "Privacy request",
    "requestIntro": "Ask this website about the personal data it holds about you. We email you a link to confirm the request before anyone acts on it.",
    "requestType": "What would you like to ask for?",
    "requestAccess": "Get a copy of my data",
    "requestCorrect": "Correct my data",
    "requestDelete": "Delete my data",
    "requestOptOut": "Stop selling or sharing my data",
    "requestEmail": "Email address",
    "requestName": "Name (optional)",
    "requestDetails": "Details (optional)",
    "requestSubmit": "Send request",
    "requestBack": "Back to privacy choices",
    "requestSending": "Sending your request…",
    "requestSent": "Check your email. We sent a link to confirm this request; it is not sent on until you open it.",
    "requestFailed": "This request could not be sent. Try again later or contact this website another way.",
    "requestFormspreeIntro": "Ask this website’s operator about the personal data it holds about you. The operator reviews each request.",
    "requestFormspreeDisclosure": "Submitting this form sends your request type, email address, and optional name and details to Formspree, a third-party form service, for this website’s operator. Nothing is sent until you submit. No visitor identifier or page address is added. Do not include sensitive information.",
    "requestFormspreeSent": "Your request was sent to Formspree for this website’s operator, who must review and process it. Sending it does not erase stored data.",
    "trackerListLink": "Trackers on this website",
    "trackerListTitle": "Trackers this website lists",
    "trackerListIntro": "This is the list of trackers this website’s operator set up in this banner, grouped by consent category. It may not be complete: anything the website loads outside these settings is not listed.",
    "trackerListAnonymous": "This website’s anonymous measurement: coarse counts of pages and events, without browser identifiers. It may continue when you reject optional categories.",
    "trackerListEnhanced": "This website’s enhanced analytics: browser identifiers and additional event details.",
    "trackerListNoConsent": "Runs without a consent choice",
    "trackerListEmpty": "Nothing is listed in this category.",
    "trackerListAllowed": "Allowed now",
    "trackerListDenied": "Not allowed now",
    "trackerListBack": "Back to privacy choices",
    "trackerListCookies": "Cookies and storage",
    "trackerListPolicy": "Cookies and privacy",
    "declarationCaption": "Cookies and similar storage",
    "declarationName": "Name",
    "declarationProvider": "Provider",
    "declarationCategory": "Category",
    "declarationPurpose": "Purpose",
    "declarationDuration": "Duration",
    "declarationNecessary": "Necessary",
    "doNotSellLink": "Do Not Sell or Share My Personal Information",
    "doNotSellTitle": "Do Not Sell or Share My Personal Information",
    "doNotSellIntro": "You can opt out of this website selling or sharing your personal information, including sharing it for targeted advertising. Opting out turns off the categories below in this browser and tells this website’s connected tools.",
    "doNotSellCategories": "Turned off when you opt out: {categories}",
    "doNotSellNoCategories": "This website lists no optional category that it sells or shares. Opting out still records your choice in this browser.",
    "doNotSellOptedOut": "You have opted out in this browser.",
    "doNotSellNotOptedOut": "You have not opted out in this browser.",
    "doNotSellGpc": "Your browser sends Global Privacy Control, which this website treats as a request to opt out in this browser. To undo it, turn the signal off in your browser.",
    "doNotSellUndo": "To undo this, go back to privacy choices and choose again.",
    "doNotSellScope": "This choice is saved in this browser only. Make it again on other browsers and devices. To ask this website to stop selling or sharing personal information it already holds, send a privacy request.",
    "doNotSellButton": "Opt out of selling and sharing",
    "doNotSellRequest": "Send an opt-out request",
    "doNotSellBack": "Back to privacy choices",
    "viewClose": "Close privacy settings"
  };
  function own(value, key) {
    try {
      return value && typeof value === 'object' && !Array.isArray(value) && Object.prototype.hasOwnProperty.call(value, key) ? value[key] : undefined;
    } catch (error) { return undefined; }
  }
  var configuredText = own(consentConfig, 'text');
  var rawRegions = Array.isArray(consentConfig.regions) ? consentConfig.regions : [];
  var regions = [];
  rawRegions.forEach(function (r) {
    if (r && typeof r === 'object' && typeof r.id === 'string' && typeof r.name === 'string') {
      regions.push(r);
    }
  });

  function getRegion(id) {
    for (var i = 0; i < regions.length; i++) {
      if (regions[i].id === id) return regions[i];
    }
    return null;
  }

  function text(key) {
    var regText = currentRegion && own(currentRegion, 'text');
    var value = regText ? own(regText, key) : undefined;
    if (typeof value !== 'string' || value.trim() === '') {
      value = own(configuredText, key);
    }
    var result = typeof value === 'string' && value.trim() !== '' ? value : defaultText[key];
    return key === 'title' ? result.split('{name}').join(consentConfig.name) : result;
  }
  function paragraphs() {
    var regText = currentRegion && own(currentRegion, 'text');
    var value = regText ? own(regText, 'details') : undefined;
    if (!Array.isArray(value)) {
      value = own(configuredText, 'details');
    }
    return Array.isArray(value) && value.length <= 4 && value.every(function (entry) { return typeof entry === 'string' && entry.trim() !== ''; })
      ? value : defaultText.details;
  }
  function categoryLabel(category) {
    var value = own(own(configuredText, 'categories'), category);
    if (typeof value === 'string' && value.trim() !== '') return value;
    return category === 'analytics' ? defaultText.categories.analytics
      : category.replace(/[-_]/g, ' ').replace(/^./, function (letter) { return letter.toUpperCase(); });
  }
  // The line under a category naming the website's other tags in it.
  function tagsLine(names) {
    var template = own(configuredText, 'categoryTags');
    if (typeof template !== 'string' || template.indexOf('{tags}') === -1) template = defaultText.categoryTags;
    return template.split('{tags}').join(names.join(', '));
  }
  var layout = own(consentConfig, 'layout') === 'bar' ? 'bar' : 'card';
  // Tags the website loads itself, outside the tag manager. Each waits in inert
  // markup until its category is allowed:
  // a script element with type="text/plain", data-consent-tag="ID" and its src or code.
  var externalTags = [];
  (Array.isArray(own(consentConfig, 'externalTags')) ? consentConfig.externalTags : []).forEach(function (tag) {
    var id = own(tag, 'id'), name = own(tag, 'name'), category = own(tag, 'category');
    if (typeof id === 'string' && /^[A-Za-z][A-Za-z0-9_-]{0,63}$/.test(id) && typeof name === 'string' && name.trim() !== ''
      && typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && category !== 'none'
      && !externalTags.some(function (entry) { return entry.id === id; })) {
      externalTags.push({id: id, name: name.trim(), category: category});
    }
  });
  function tagCategory(id) {
    for (var i = 0; i < externalTags.length; i++) if (externalTags[i].id === id) return externalTags[i].category;
    return null;
  }
  function tagNames(category) {
    return externalTags.filter(function (tag) { return tag.category === category; }).map(function (tag) { return tag.name; });
  }
  var buttonOptions = own(consentConfig, 'buttons');
  function getShownButtons() {
    var regButtons = currentRegion && own(currentRegion, 'buttons');
    var value = regButtons ? own(regButtons, 'show') : own(buttonOptions, 'show');
    var known = ['reject', 'accept', 'save'];
    if (!Array.isArray(value) || value.indexOf('reject') === -1
      || (value.indexOf('accept') === -1 && value.indexOf('save') === -1)
      || !value.every(function (entry, index) { return known.indexOf(entry) !== -1 && value.indexOf(entry) === index; })) return known;
    return value;
  }
  var shownButtons = getShownButtons();
  var reopenPosition = ['bottom-left', 'bottom-right', 'hidden'].indexOf(own(buttonOptions, 'reopen')) !== -1
    ? own(buttonOptions, 'reopen') : 'bottom-left';
  var privacyPolicyUrl = (function () {
    var value = own(consentConfig, 'privacyPolicyUrl');
    try { return typeof value === 'string' && new URL(value).protocol === 'https:' ? value : ''; }
    catch (error) { return ''; }
  })();
  // The optional privacy request form and where it posts: the website's GRANT
  // intake URL and public site key (the default provider), or a Formspree form
  // address, checked as the standalone banner checks it. Then the request kinds
  // offered. Anything malformed shows no form.
  var requestKinds = ['access', 'correct', 'delete', 'opt_out'];
  var privacyRequests = (function () {
    var value = own(consentConfig, 'privacyRequests');
    var provider = own(value, 'provider'), url = own(value, 'url'), siteKey = own(value, 'siteKey'), kinds = own(value, 'kinds');
    if (provider === 'formspree') {
      if (typeof url !== 'string' || !/^https:\/\/formspree\.io\/f\/[A-Za-z0-9]+$/.test(url) || siteKey !== undefined) return null;
    } else if (provider === undefined) {
      try { if (typeof url !== 'string' || new URL(url).protocol !== 'https:') return null; }
      catch (error) { return null; }
      if (typeof siteKey !== 'string' || !/^gsk_[0-9a-f]{40}$/.test(siteKey)) return null;
      provider = 'grant';
    } else return null;
    if (kinds === undefined) kinds = requestKinds;
    if (!Array.isArray(kinds)) return null;
    kinds = kinds.filter(function (kind, index) { return requestKinds.indexOf(kind) !== -1 && kinds.indexOf(kind) === index; });
    return kinds.length ? {provider: provider, url: url, siteKey: siteKey, kinds: kinds} : null;
  })();
  // The optional tracker list: the name and category of each enabled tag
  // manager tag (none: it runs without a consent choice). external_tags and
  // the category labels come from the rest of the configuration. Anything
  // malformed shows no list; a malformed entry is left out.
  var trackerList = (function () {
    var tags = own(own(consentConfig, 'trackerList'), 'tags');
    if (!Array.isArray(tags)) return null;
    var list = [];
    tags.forEach(function (tag) {
      var name = own(tag, 'name'), category = own(tag, 'category');
      if (typeof name === 'string' && /^[A-Za-z][A-Za-z0-9_-]{0,63}$/.test(name)
        && typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category)
        && !list.some(function (entry) { return entry.name === name && entry.category === category; })) {
        list.push({name: name, category: category});
      }
    });
    return {tags: list};
  })();
  // Trackers and cookies the operator lists by hand, as CHECK's trackers and
  // declaration settings. The server checked the rows and filled in what a
  // built-in vendor supplies; necessary means they wait for no choice.
  function listing(key, fields) {
    var value = own(consentConfig, key);
    return (Array.isArray(value) ? value : []).filter(function (row) {
      return fields.every(function (field) { return typeof own(row, field) === 'string' && row[field].trim() !== ''; })
        && /^[a-z][a-z0-9_-]{0,31}$/.test(row.category);
    });
  }
  var listedTrackers = listing('trackers', ['name', 'category']);
  var declaration = listing('declaration', ['name', 'provider', 'category', 'purpose', 'duration']);
  // The optional California view and its footer link: the categories this
  // website sells or shares, which opting out turns off. Without a list,
  // marketing and advertising, where the website has them.
  var doNotSell = (function () {
    var value = own(consentConfig, 'doNotSell');
    if (!value || typeof value !== 'object' || Array.isArray(value)) return null;
    var list = own(value, 'categories');
    if (list === undefined) list = ['marketing', 'advertising'];
    if (!Array.isArray(list)) return null;
    return {categories: list.filter(function (category, index) {
      return typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && list.indexOf(category) === index;
    })};
  })();
  // The optional terms acceptance for signed-in visitors: the categories that
  // accepting the website's terms allows, and the GRANT install it is sent to.
  var termsAcceptance = (function () {
    var value = own(consentConfig, 'termsAcceptance');
    if (!value || typeof value !== 'object' || Array.isArray(value)) return null;
    var list = own(value, 'categories');
    if (list === undefined) list = ['analytics'];
    if (!Array.isArray(list)) return null;
    var grant = own(value, 'grant'), url = own(grant, 'url'), siteKey = own(grant, 'siteKey');
    try { if (typeof url !== 'string' || new URL(url).protocol !== 'https:') url = null; }
    catch (error) { url = null; }
    if (typeof siteKey !== 'string' || !/^gsk_[0-9a-f]{40}$/.test(siteKey)) url = null;
    return {
      categories: list.filter(function (category, index) {
        return typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && list.indexOf(category) === index;
      }),
      grant: url ? {url: url, siteKey: siteKey} : null
    };
  })();
  function applyTheme(node) {
    var theme = own(consentConfig, 'theme');
    ['background', 'text', 'accent', 'border', 'buttonBackground', 'buttonText', 'buttonBorder'].forEach(function (key) {
      var color = own(theme, key);
      // Only #RRGGBB values reach the stylesheet, through CSSOM (allowed by CSP).
      if (typeof color === 'string' && /^#[0-9A-Fa-f]{6}$/.test(color) && node.style && typeof node.style.setProperty === 'function') {
        node.style.setProperty('--ac-' + key.replace(/[A-Z]/g, function (letter) { return '-' + letter.toLowerCase(); }), color);
      }
    });
  }

  var storageKey = 'analytics_consent_v1:' + consentConfig.namespace + (consentConfig.siteId ? ':' + consentConfig.siteId : '');
  var regionStorageKey = storageKey + ':region';
  var savedRegionId = (function () {
    try { return window.localStorage.getItem(regionStorageKey); } catch (e) { return null; }
  })();
  var currentRegion = (function () {
    if (regions.length === 0) return null;
    if (savedRegionId && getRegion(savedRegionId)) return getRegion(savedRegionId);
    var defId = typeof consentConfig.defaultRegion === 'string' ? consentConfig.defaultRegion : consentConfig.default_region;
    if (defId && getRegion(defId)) return getRegion(defId);
    for (var j = 0; j < regions.length; j++) {
      if (regions[j].default === true) return regions[j];
    }
    return regions[0];
  })();

  // A region's setting, otherwise the banner's.
  function setting(key) {
    var value = currentRegion ? own(currentRegion, key) : undefined;
    return value === undefined ? own(consentConfig, key) : value;
  }
  // implicit_us: a notice; default categories (enhanced analytics unless
  // configured) start granted. explicit_us and explicit_eu (the default): every
  // optional category starts denied. Older configurations used explicit and implicit.
  function consentType() {
    var value = currentRegion ? own(currentRegion, 'consentType') : undefined;
    if (value === undefined && currentRegion) value = own(currentRegion, 'consent_type');
    if (value === undefined) value = own(consentConfig, 'consentType');
    if (value === 'implicit' || value === 'implicit_us') return 'implicit_us';
    return value === 'explicit_us' ? 'explicit_us' : 'explicit_eu';
  }
  // What the close button does: configured, or reject for explicit_eu and dismiss otherwise.
  function closeAction() {
    var value = setting('closeButton');
    if (['reject', 'dismiss', 'hidden'].indexOf(value) !== -1) return value;
    return consentType() === 'explicit_eu' ? 'reject' : 'dismiss';
  }
  function globalPrivacyControl() {
    try { return own(consentConfig, 'respectGpc') !== false && window.navigator.globalPrivacyControl === true; }
    catch (error) { return false; }
  }
  // Global Privacy Control is a request not to sell or share: it keeps
  // marketing off, with any other category the Do Not Sell list names, and
  // leaves the visitor's other choices alone, as CHECK does.
  function gpcHeld() {
    if (!globalPrivacyControl()) return [];
    var held = ['marketing'].concat(doNotSell ? doNotSell.categories : []);
    return categories.filter(function (category) { return held.indexOf(category) !== -1; });
  }
  function enforceGpc() {
    gpcHeld().forEach(function (category) { choices[category] = false; });
  }
  // Categories granted before a choice: only in implicit_us, and none when the
  // browser sends Global Privacy Control. A malformed list grants nothing.
  function defaultGrants() {
    if (consentType() !== 'implicit_us' || globalPrivacyControl()) return [];
    var value = setting('defaultGranted');
    if (value === undefined) return ['analytics'];
    return Array.isArray(value) ? value.filter(function (category, index) {
      return typeof category === 'string' && categories.indexOf(category) !== -1 && value.indexOf(category) === index;
    }) : [];
  }
  function applyDefaultGrants() {
    categories.forEach(function (category) { choices[category] = false; });
    defaultGrants().forEach(function (category) { choices[category] = true; });
  }
  // Closing without a choice hides the banner for this tab's session without
  // saving anything, so the default consent stays in effect and nothing identifies the visitor.
  var dismissKey = storageKey + ':dismissed';
  var dismissed = (function () {
    try { return window.sessionStorage.getItem(dismissKey) === '1'; } catch (error) { return false; }
  })();
  function dismissedForSession() {
    return dismissed && closeAction() === 'dismiss';
  }
  var categories = ['analytics'];
  (Array.isArray(consentConfig.categories) ? consentConfig.categories : []).forEach(function (category) {
    if (typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category)
      && category !== 'none' && categories.indexOf(category) === -1) categories.push(category);
  });
  var precheck = Array.isArray(consentConfig.precheckCategories) ? consentConfig.precheckCategories : [];
  var choices = Object.create(null);
  categories.forEach(function (category) { choices[category] = false; });
  var chosen = false;
  var subscribers = [];
  var panel;
  var closeButton;
  var preferenceButton;
  var heading;
  var status;
  var description;
  var checkboxes = Object.create(null);
  var storageAvailable = true;
  var savedMap = null;
  // True when Global Privacy Control turned off a saved grant at load.
  var gpcOverrode = false;

  function readGrant(value, category) {
    try {
      return !!(value && typeof value === 'object' && !Array.isArray(value)
        && Object.prototype.hasOwnProperty.call(value, category) && value[category] === true);
    } catch (error) { return false; }
  }

  function hasChoice(value, category) {
    return !!(value && typeof value === 'object' && !Array.isArray(value)
      && Object.prototype.hasOwnProperty.call(value, category) && typeof value[category] === 'boolean');
  }

  // When a saved choice is asked for again: consentLifetimeDays after it was
  // made, or once revision changes. The date and revision sit beside the choice,
  // under their own key and only while one of the settings is on. A choice from
  // before then has no date, so its days start now, and no revision, so a
  // website that sets one asks everyone once.
  var renewalKey = storageKey + ':saved';
  var lifetimeDays = own(consentConfig, 'consentLifetimeDays');
  if (!(typeof lifetimeDays === 'number' && lifetimeDays >= 1 && lifetimeDays <= 365 && lifetimeDays % 1 === 0)) lifetimeDays = null;
  var revision = typeof own(consentConfig, 'revision') === 'string' ? consentConfig.revision : null;
  function savedRecord() {
    if (lifetimeDays === null && revision === null) return null;
    try { return JSON.parse(window.localStorage.getItem(renewalKey)); } catch (error) { return null; }
  }
  function savedDate() {
    var at = own(savedRecord(), 'at');
    return typeof at === 'number' && isFinite(at) && at > 0 ? at : null;
  }
  function rememberSaved(at) {
    if (lifetimeDays === null && revision === null) return;
    try { window.localStorage.setItem(renewalKey, JSON.stringify({at: at, revision: revision})); } catch (error) {}
  }
  // Removes a choice that is due, so the visitor counts as new.
  function dropDueChoice() {
    if ((lifetimeDays === null && revision === null) || window.localStorage.getItem(storageKey) === null) return;
    var at = savedDate(), age = Date.now() - at;
    if ((revision !== null && own(savedRecord(), 'revision') !== revision)
      || (lifetimeDays !== null && at !== null && (age < 0 || age >= lifetimeDays * 86400000))) {
      window.localStorage.removeItem(storageKey);
      window.localStorage.removeItem(renewalKey);
    } else if (at === null) rememberSaved(Date.now());
  }

  function hasSavedChoice(category) {
    return savedMap !== null && hasChoice(savedMap, category);
  }

  try {
    dropDueChoice();
    var saved = JSON.parse(window.localStorage.getItem(storageKey));
    if (typeof saved === 'boolean' || (saved && typeof saved === 'object' && !Array.isArray(saved))) {
      // If storage cannot be updated, do not restore an old affirmative choice.
      window.localStorage.setItem(storageKey, JSON.stringify(saved));
      if (typeof saved === 'boolean') {
        savedMap = {analytics: saved};
        choices.analytics = saved === true;
        chosen = categories.length === 1;
      } else {
        savedMap = saved;
        categories.forEach(function (category) { choices[category] = readGrant(saved, category); });
        chosen = categories.every(function (category) { return hasChoice(saved, category); });
      }
      // An opt-out signal wins over a saved marketing grant, and the denial is
      // stored. Other saved choices stand.
      if (gpcHeld().some(function (category) { return choices[category] === true; })) {
        enforceGpc();
        savedMap = state();
        chosen = true;
        gpcOverrode = true;
        window.localStorage.setItem(storageKey, JSON.stringify(savedMap));
      }
    } else {
      applyDefaultGrants();
    }
  } catch (error) { storageAvailable = false; }

  function state() {
    var result = {};
    categories.forEach(function (category) { result[category] = choices[category] === true; });
    return result;
  }

  // The page-level consent state for testers and tag managers, and the cmp_*
  // events. Only this script grants: nothing gated runs until cmp_consent has
  // fired for its category. Each event fires at most once per page load, kept
  // by a window flag so a second copy of the script cannot repeat it.
  var cmpSource = 'default';
  var cmpDecidedAt = null;
  var cmpIsReady = false;
  var cmpConsented = false;
  // The state the last decision left, which a later decision reports as previous.
  var cmpLastState = null;
  var cmpOptOutHooks = [];
  var cmpGates = [];
  var cmpFlags = (function () {
    try {
      if (!window.__aggregateCmpEvents || typeof window.__aggregateCmpEvents !== 'object') window.__aggregateCmpEvents = {};
      return window.__aggregateCmpEvents;
    } catch (error) { return {}; }
  })();
  // at and expires are known only while consentLifetimeDays or revision is on.
  function savedState() {
    var at = savedMap === null ? null : savedDate();
    function date(time) { return time === null ? null : new Date(time).toISOString(); }
    return {exists: savedMap !== null, at: date(at), expires: date(at === null || lifetimeDays === null ? null : at + lifetimeDays * 86400000)};
  }
  function cmpSnapshot() {
    var granted = {necessary: true};
    categories.forEach(function (category) { granted[category] = choices[category] === true; });
    var signals = {gpc: false, dnt: false};
    try {
      signals.gpc = window.navigator.globalPrivacyControl === true;
      signals.dnt = window.navigator.doNotTrack === '1';
    } catch (error) {}
    return {
      version: '1',
      ready: cmpIsReady,
      region: currentRegion ? currentRegion.id : null,
      mode: consentType() === 'implicit_us' ? 'implied' : 'explicit',
      source: cmpSource,
      categories: granted,
      signals: signals,
      saved: savedState(),
      decidedAt: cmpDecidedAt
    };
  }
  function cmpEmit(name, previous) {
    var key = storageKey + '|' + name;
    if (cmpFlags[key]) return;
    cmpFlags[key] = true;
    var snapshot = cmpSnapshot();
    var entry = {event: name, state: snapshot};
    var detail = {state: snapshot};
    if (previous) { entry.previous = previous; detail.previous = previous; }
    try { if (Array.isArray(window.dataLayer)) window.dataLayer.push(entry); } catch (error) {}
    try { document.dispatchEvent(new CustomEvent(name, {detail: detail})); } catch (error) {}
  }
  function cmpEmitReady() {
    if (cmpIsReady) return;
    cmpIsReady = true;
    cmpEmit('cmp_ready');
  }
  function cmpRunGates() {
    if (!cmpConsented) return;
    cmpGates.forEach(function (gate) {
      if (gate.ran || choices[gate.category] !== true) return;
      gate.ran = true;
      try { gate.callback(); } catch (error) {}
    });
  }

  // Google Consent Mode adapter, on when googleConsentMode is true. It only
  // writes: a denied default first (the only default this script sets), then an
  // update after each decision, as gtag does, an array whose first item is
  // 'consent'. Calling it twice with the same state pushes nothing.
  var gcmOn = own(consentConfig, 'googleConsentMode') === true;
  var gcmMap = {
    analytics: ['analytics_storage'],
    marketing: ['ad_storage', 'ad_user_data', 'ad_personalization'],
    advertising: ['ad_storage', 'ad_user_data', 'ad_personalization'],
    functional: ['functionality_storage', 'personalization_storage'],
    preferences: ['functionality_storage', 'personalization_storage']
  };
  var gcmKeys = ['ad_storage', 'analytics_storage', 'ad_user_data', 'ad_personalization',
    'functionality_storage', 'personalization_storage'];
  var gcmLast = null;
  var gcmDefaultPushed = false;
  function gcmPush(command, values) {
    try {
      if (!Array.isArray(window.dataLayer)) {
        if (window.dataLayer !== undefined) return;
        window.dataLayer = [];
      }
      window.dataLayer.push(['consent', command, values]);
    } catch (error) {}
  }
  function gcmDefault() {
    if (!gcmOn || gcmDefaultPushed) return;
    gcmDefaultPushed = true;
    var wait = own(consentConfig, 'waitForUpdate');
    var values = {};
    gcmKeys.forEach(function (key) { values[key] = 'denied'; });
    values.wait_for_update = typeof wait === 'number' && wait >= 0 && wait <= 10000 && wait % 1 === 0 ? wait : 2000;
    gcmPush('default', values);
  }
  function gcmUpdate() {
    if (!gcmOn) return;
    var values = {};
    gcmKeys.forEach(function (key) { values[key] = 'denied'; });
    categories.forEach(function (category) {
      if (choices[category] === true) (gcmMap[category] || []).forEach(function (key) { values[key] = 'granted'; });
    });
    var serialized = JSON.stringify(values);
    if (serialized === gcmLast) return;
    gcmLast = serialized;
    gcmPush('update', values);
  }

  // Categories were decided, by any source. A later decision is a change.
  function cmpDecide(source, optOut) {
    var previous = cmpConsented ? cmpLastState : null;
    cmpSource = source;
    cmpDecidedAt = new Date().toISOString();
    cmpIsReady = true;
    gcmUpdate();
    if (previous) cmpEmit('cmp_change', previous); else cmpEmit('cmp_consent');
    cmpConsented = true;
    cmpLastState = cmpSnapshot();
    if (optOut) {
      cmpEmit('cmp_optout');
      cmpOptOutHooks.slice().forEach(function (hook) { try { hook(cmpSnapshot()); } catch (error) {} });
    }
    activateTags();
    cmpRunGates();
  }
  function cmpStart() {
    if (globalPrivacyControl() && (!chosen || gpcOverrode)) { cmpDecide('gpc', true); return; }
    if (chosen) { cmpDecide('saved', false); return; }
    if (consentType() === 'implicit_us') {
      cmpEmitReady();
      cmpDecide('implied', false);
      return;
    }
    cmpEmitReady();
  }

  // Any element with data-cmp-optout opens the opt-out, including one added
  // after this script ran, so a theme's link needs no id and no setting.
  function optOutTarget(event) {
    try {
      var node = event && event.target;
      return node && typeof node.closest === 'function' ? node.closest('[data-cmp-optout]') : null;
    } catch (error) { return null; }
  }
  document.addEventListener('click', function (event) {
    if (!optOutTarget(event)) return;
    if (typeof event.preventDefault === 'function') event.preventDefault();
    openOptOut();
  });
  // With the California view on, the opt-out opens it; otherwise the choices.
  function openOptOut() {
    if (views.california) openDoNotSell();
    else open();
  }
  // CCPA expects the link in an implied region: warn when the page has none.
  function warnWithoutOptOut() {
    try {
      if (consentType() !== 'implicit_us' || document.querySelector('[data-cmp-optout]')) return;
      console.warn('Consent manager lite: this page has no element with data-cmp-optout, '
        + 'but its region needs an opt-out link.');
    } catch (error) {}
  }
  if (document.readyState === 'complete') warnWithoutOptOut();
  else window.addEventListener('load', warnWithoutOptOut);

  var cmpApi = {
    // Runs the callback once, when the category is granted: at once if it
    // already is, never if it is denied.
    gate: function (category, callback) {
      if (typeof category !== 'string' || typeof callback !== 'function' || categories.indexOf(category) === -1) return;
      cmpGates.push({category: category, callback: callback, ran: false});
      cmpRunGates();
    },
    onOptOut: function (callback) { if (typeof callback === 'function') cmpOptOutHooks.push(callback); },
    openOptOut: function () { openOptOut(); }
  };
  Object.defineProperty(cmpApi, 'state', {enumerable: true, get: cmpSnapshot});

  function notify() {
    if (trackerCheck) trackerCheck.consent();
    var tracker = window[consentConfig.namespace];
    if (!tracker || (typeof tracker !== 'object' && typeof tracker !== 'function')) {
      tracker = {};
      window[consentConfig.namespace] = tracker;
    }
    // Preload configuration also handles a tracker that loads after this script.
    tracker.consent = choices.analytics;
    try { if (typeof tracker.setConsent === 'function') tracker.setConsent(choices.analytics); } catch (error) {}
    try { if (window.AggregateTags && typeof window.AggregateTags.setConsent === 'function') window.AggregateTags.setConsent(state()); } catch (error) {}
    subscribers.slice().forEach(function (callback) {
      try { callback(state()); } catch (error) {}
    });
    pushDataLayer();
    activateTags();
    renderTrackerList();
  }

  // A tag manager that already keeps a dataLayer (Google Tag Manager, for one)
  // hears each change of choices; none is created when the page has none.
  var lastPushed = null;
  function pushDataLayer() {
    var layer;
    try { layer = window.dataLayer; } catch (error) { return; }
    if (!Array.isArray(layer)) return;
    var current = state();
    var serialized = JSON.stringify(current);
    if (serialized === lastPushed) return;
    lastPushed = serialized;
    try { layer.push({event: 'aggregate_consent_update', aggregate_consent: current}); } catch (error) {}
  }

  // Start the website's waiting tags whose category is allowed, one at a time in
  // page order: a script with src and no async attribute loads before the next
  // starts. Only listed tag IDs run, and only after cmp_consent and an explicit
  // grant (or an implicit_us default grant). Withdrawal cannot stop a tag that already ran.
  var pendingTags = [];
  var tagRunning = false;
  function activateTags() {
    if (!cmpConsented) return;
    var found;
    try { found = document.querySelectorAll('script[type="text/plain"][data-consent-tag]'); } catch (error) { return; }
    var granted = state();
    Array.prototype.forEach.call(found || [], function (node) {
      var category = tagCategory(node.getAttribute('data-consent-tag'));
      if (category && granted[category] === true && !pendingTags.some(function (entry) { return entry.node === node; })) {
        pendingTags.push({node: node, category: category});
      }
    });
    runNextTag();
  }
  function runNextTag() {
    if (tagRunning || !pendingTags.length) return;
    var entry = pendingTags.shift();
    var placeholder = entry.node;
    var parent = placeholder.parentNode;
    // A grant withdrawn while the tag waited leaves it inert.
    if (!parent || choices[entry.category] !== true) { runNextTag(); return; }
    var script = document.createElement('script');
    Array.prototype.forEach.call(placeholder.attributes, function (attribute) {
      if (attribute.name !== 'type' && attribute.name !== 'data-consent-tag') script.setAttribute(attribute.name, attribute.value);
    });
    if (placeholder.nonce) script.nonce = placeholder.nonce;
    var external = !!script.getAttribute('src');
    if (!external) script.text = placeholder.text;
    else if (trackerCheck) trackerCheck.evidence.tags.push({id: placeholder.getAttribute('data-consent-tag'), src: script.src});
    var wait = external && !placeholder.hasAttribute('async');
    if (wait) {
      tagRunning = true;
      var next = function () { if (!tagRunning) return; tagRunning = false; runNextTag(); };
      script.addEventListener('load', next);
      script.addEventListener('error', next);
    }
    try { parent.replaceChild(script, placeholder); } catch (error) { tagRunning = false; }
    if (!wait || !tagRunning) runNextTag();
  }

  function setConsent(value) { applyChoice(value, 'explicit', null); }
  // A choice from the banner, the API or the California view. optOut null
  // means an opt-out only when every category ends up denied.
  // quiet: a choice the website made for the visitor, which moves focus only
  // when the banner was open.
  function applyChoice(value, source, optOut, quiet, stay) {
    if (typeof value === 'boolean') {
      // The legacy boolean API changes analytics only, never other categories.
      choices.analytics = value === true;
    } else {
      categories.forEach(function (category) { choices[category] = readGrant(value, category); });
    }
    enforceGpc();
    chosen = true;
    savedMap = state();
    // Apply withdrawal before touching storage or rendering controls.
    notify();
    try {
      window.localStorage.setItem(storageKey, JSON.stringify(state()));
      rememberSaved(Date.now());
      storageAvailable = true;
    } catch (error) {
      storageAvailable = false;
      if (!choices.analytics || categories.some(function (category) { return !choices[category]; })) {
        try { window.localStorage.removeItem(storageKey); } catch (ignored) {}
      }
    }
    cmpDecide(source, optOut === null ? categories.every(function (category) { return choices[category] !== true; }) : optOut);
    if (panel && !stay) {
      var wasOpen = !panel.hidden;
      showPanel(false);
      if (!quiet || wasOpen) returnFocus();
      status.textContent = text('statusApplied') + (storageAvailable ? '' : ' ' + text('statusNotSaved'));
    }
  }

  // Terms acceptance. The website calls recordTermsAcceptance once a signed-in
  // visitor has accepted its terms. The banner allows the configured
  // categories (or those named, within them), saves the choice, keeps a
  // receipt in this browser, sends Aggregate a terms_accepted event without
  // identifiers and, when set up, posts the acceptance to GRANT. Global Privacy
  // Control keeps marketing off, so it lands under withheld, as in CHECK. The
  // same terms version is recorded once per browser: a later call returns the
  // first receipt and changes nothing, so a visitor's later choices stand.
  var termsKey = storageKey + ':terms';
  function termsReceipt() {
    try {
      var saved = JSON.parse(window.localStorage.getItem(termsKey));
      return saved && typeof saved === 'object' && typeof saved.termsVersion === 'string'
        && typeof saved.receiptId === 'string' ? saved : null;
    } catch (error) { return null; }
  }
  function receiptId() {
    try {
      var bytes = new Uint8Array(16);
      window.crypto.getRandomValues(bytes);
      return Array.prototype.map.call(bytes, function (byte) { return (byte < 16 ? '0' : '') + byte.toString(16); }).join('');
    } catch (error) { return null; }
  }
  function termsToAggregate(receipt) {
    var event = {eventName: 'terms_accepted', anonymous: true,
      customData: {terms_version: receipt.termsVersion, terms_categories: receipt.categories.join(',')}};
    var send = function () {
      var tracker = window[consentConfig.namespace];
      if (!tracker || typeof tracker.emit !== 'function') return false;
      try { return tracker.emit(event) === true; } catch (error) { return false; }
    };
    if (send()) return 'sent';
    if (document.readyState === 'complete') return 'unavailable';
    window.addEventListener('load', function () { send(); });
    return 'queued';
  }
  function termsToGrant(receipt, email) {
    if (!termsAcceptance.grant) return Promise.resolve('off');
    if (!email) return Promise.resolve('no_email');
    if (typeof window.fetch !== 'function') return Promise.resolve('failed');
    try {
      return Promise.resolve(window.fetch(termsAcceptance.grant.url, {
        method: 'POST', mode: 'cors', credentials: 'omit', cache: 'no-store',
        referrerPolicy: 'strict-origin', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({site_key: termsAcceptance.grant.siteKey, kind: 'terms_accepted', email: email,
          terms_version: receipt.termsVersion, categories: receipt.categories,
          receipt_id: receipt.receiptId, accepted_at: receipt.acceptedAt})
      })).then(function (response) {
        return response && response.status >= 200 && response.status < 300 ? 'sent' : 'failed';
      }, function () { return 'failed'; });
    } catch (error) { return Promise.resolve('failed'); }
  }
  function recordTermsAcceptance(options) {
    if (!termsAcceptance) return Promise.reject(new Error('Terms acceptance is not turned on for this website.'));
    var version = own(options, 'termsVersion');
    if (typeof version !== 'string' || !/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/.test(version)) {
      return Promise.reject(new TypeError('termsVersion must be 1-64 letters, digits, dots, colons, underscores or hyphens.'));
    }
    var email = own(options, 'email');
    if (email === undefined || email === null || email === '') email = null;
    else if (typeof email !== 'string' || email.length > 254 || !/^[^\s@]+@[^\s@]+$/.test(email)) {
      return Promise.reject(new TypeError('email must be an email address.'));
    }
    var allowed = termsAcceptance.categories.filter(function (category) { return categories.indexOf(category) !== -1; });
    var named = own(options, 'categories');
    if (named !== undefined && (!Array.isArray(named) || named.some(function (category) { return allowed.indexOf(category) === -1; }))) {
      return Promise.reject(new TypeError('categories must name only categories that accepting the terms allows: ' + allowed.join(', ') + '.'));
    }
    var requested = named === undefined ? allowed : allowed.filter(function (category) { return named.indexOf(category) !== -1; });
    var previous = termsReceipt();
    if (previous && previous.termsVersion === version) {
      var repeat = JSON.parse(JSON.stringify(previous));
      repeat.repeated = true;
      return Promise.resolve(repeat);
    }
    var id = receiptId();
    if (!id) return Promise.reject(new Error('This browser cannot make a random receipt ID.'));
    var held = gpcHeld();
    var receipt = {
      receiptId: id, termsVersion: version, acceptedAt: new Date().toISOString(),
      categories: requested.filter(function (category) { return held.indexOf(category) === -1; }),
      withheld: requested.filter(function (category) { return held.indexOf(category) !== -1; })
    };
    var values = state();
    receipt.categories.forEach(function (category) { values[category] = true; });
    applyChoice(values, 'terms', false, true);
    try { window.localStorage.setItem(termsKey, JSON.stringify(receipt)); } catch (error) {}
    var sent = {aggregate: termsToAggregate(receipt)};
    return termsToGrant(receipt, email).then(function (grant) {
      sent.grant = grant;
      receipt.sent = sent;
      try { window.localStorage.setItem(termsKey, JSON.stringify(receipt)); } catch (error) {}
      var detail = JSON.parse(JSON.stringify(receipt));
      try { document.dispatchEvent(new CustomEvent('aggregate:terms-accepted', {detail: detail})); } catch (error) {}
      return receipt;
    });
  }

  // The reopen button shows only while the banner is closed, so they never overlap.
  // An extra view shows as a modal dialog: centered, wider than the banner, over
  // a dimmed page, and keeping keyboard focus inside. The choices stay a banner
  // the page can be used around.
  var backdrop;
  function frame() {
    var modal = !panel.hidden && shownView !== null;
    panel.className = 'ac-consent' + (modal ? ' ac-consent--view' : layout === 'bar' ? ' ac-consent--bar' : '');
    panel.setAttribute('aria-modal', modal ? 'true' : 'false');
    backdrop.hidden = !modal;
  }
  // Where focus was on the page before the dialog took it, and the link in the
  // banner that opened a view, so closing and Back can return there.
  var pageFocus = null;
  var viewOpener = null;
  function canFocus(node) {
    return !!node && typeof node.focus === 'function' && node !== document.body && node.isConnected !== false
      && !node.hidden && !(typeof node.closest === 'function' && node.closest('[hidden]'));
  }
  function rememberFocus() {
    var active = document.activeElement;
    if (active && typeof panel.contains === 'function' && panel.contains(active)) {
      if (shownView === null) viewOpener = active;
      return;
    }
    viewOpener = null;
    pageFocus = active && active !== document.body ? active : null;
  }
  function returnFocus() {
    var node = canFocus(pageFocus) ? pageFocus : preferenceButton;
    pageFocus = null;
    if (canFocus(node)) node.focus();
  }

  function showPanel(visible) {
    panel.hidden = !visible;
    frame();
    preferenceButton.hidden = visible || reopenPosition === 'hidden';
    preferenceButton.setAttribute('aria-expanded', visible ? 'true' : 'false');
  }

  // A saved choice, otherwise the current default grant or the configured
  // pre-check. A category Global Privacy Control holds stays unchecked and
  // locked.
  function initialCheck(category) {
    if (gpcHeld().indexOf(category) !== -1) return false;
    return hasSavedChoice(category) ? choices[category] : (choices[category] === true || precheck.indexOf(category) !== -1);
  }

  function syncCheckboxes() {
    categories.forEach(function (category) {
      if (!checkboxes[category]) return;
      checkboxes[category].checked = initialCheck(category);
      checkboxes[category].disabled = gpcHeld().indexOf(category) !== -1;
    });
  }

  function setRegion(id) {
    var reg = getRegion(id);
    if (!reg) return;
    currentRegion = reg;
    try { window.localStorage.setItem(regionStorageKey, id); } catch (e) {}
    if (savedMap === null) {
      applyDefaultGrants();
      notify();
      syncCheckboxes();
      if (consentType() === 'implicit_us' && !cmpConsented && !globalPrivacyControl()) {
        cmpEmitReady();
        cmpDecide('implied', false);
      }
    }
    updateBannerContent();
  }

  function open() {
    if (!panel) return;
    rememberFocus();
    showPanel(true);
    showView(null);
    syncCheckboxes();
    heading.focus();
  }
  // Back from a view: to the choices, on the link that opened the view.
  function back() {
    var opener = viewOpener;
    open();
    if (canFocus(opener)) opener.focus();
  }
  // Closes the dialog. From a view opened before any choice, the banner still asks.
  function closeDialog() {
    if (shownView !== null && !chosen && !dismissedForSession()) { back(); return; }
    showPanel(false);
    returnFocus();
  }

  // Opening an extra view is not a consent choice: it changes no category,
  // stores nothing, sends nothing and fires no event.
  function openView(name) {
    if (!panel || !views[name]) return;
    rememberFocus();
    showPanel(true);
    showView(name);
    panel.scrollTop = 0;
    views[name].heading.focus();
  }
  // kind, one of the form's request kinds, comes preselected.
  function openPrivacyRequest(kind) {
    if (!views.request) return;
    resetRequest(typeof kind === 'string' ? kind : null);
    openView('request');
  }
  function openDoNotSell() {
    renderDoNotSell();
    openView('california');
  }
  function openTrackerList() {
    renderTrackerList();
    openView('trackers');
  }

  // A website's own links open the extra views without a script of their own:
  // any element with a hook's attribute, a link whose address is just the
  // hook's fragment, and a page address ending in that fragment, on load and
  // when it changes. A hook whose view is off leaves the link to do what it
  // would without this script, such as follow its own address.
  var viewHooks = [
    {name: 'request', attribute: 'data-aggregate-privacy-request', hash: '#aggregate-privacy-request',
      open: openPrivacyRequest},
    {name: 'trackers', attribute: 'data-aggregate-tracker-list', hash: '#aggregate-tracker-list',
      open: openTrackerList},
    {name: 'california', attribute: 'data-aggregate-do-not-sell', hash: '#aggregate-do-not-sell',
      open: openDoNotSell}
  ];
  function hookTarget(event, hook) {
    try {
      var node = event && event.target;
      if (!node || typeof node.closest !== 'function') return null;
      return node.closest('[' + hook.attribute + '], a[href="' + hook.hash + '"]');
    } catch (error) { return null; }
  }
  document.addEventListener('click', function (event) {
    viewHooks.forEach(function (hook) {
      if (!views[hook.name] || !hookTarget(event, hook)) return;
      if (typeof event.preventDefault === 'function') event.preventDefault();
      hook.open();
    });
  });
  function openFromHash() {
    var hash = '';
    try { hash = String(window.location.hash || ''); } catch (error) { return; }
    viewHooks.forEach(function (hook) { if (hash === hook.hash && views[hook.name]) hook.open(); });
  }
  window.addEventListener('hashchange', openFromHash);

  window.AggregateConsent = {
    getState: state,
    setConsent: setConsent,
    open: open,
    openPrivacyRequest: openPrivacyRequest,
    openTrackerList: openTrackerList,
    openDoNotSell: function () { if (views.california) openDoNotSell(); },
    recordTermsAcceptance: recordTermsAcceptance,
    getTermsReceipt: function () { return termsAcceptance ? termsReceipt() : null; },
    getRegion: function () { return currentRegion ? currentRegion.id : null; },
    setRegion: setRegion,
    subscribe: function (callback) {
      if (typeof callback !== 'function') return function () {};
      subscribers.push(callback);
      return function () { subscribers = subscribers.filter(function (entry) { return entry !== callback; }); };
    }
  };
  if (!window.AggregateCMP) window.AggregateCMP = cmpApi;
  gcmDefault();
  notify();
  if (trackerCheck) trackerCheck.settle(own(consentConfig, 'trackerCheck') || null, true);
  document.dispatchEvent(new CustomEvent('aggregate:consent-ready'));
  cmpStart();

  // Choices in another tab apply immediately; malformed or removed choices deny.
  window.addEventListener('storage', function (event) {
    if (event.key === regionStorageKey && event.newValue) {
      setRegion(event.newValue);
      return;
    }
    if (event.key !== storageKey && event.key !== null) return;
    var value = null;
    try { value = JSON.parse(event.newValue); } catch (error) {}
    savedMap = typeof value === 'boolean' ? {analytics: value} : (value && typeof value === 'object' && !Array.isArray(value) ? value : null);
    categories.forEach(function (category) {
      choices[category] = typeof value === 'boolean' ? category === 'analytics' && value
        : readGrant(value, category);
    });
    enforceGpc();
    chosen = event.key !== null && (typeof value === 'boolean' ? categories.length === 1
      : !!(value && typeof value === 'object' && !Array.isArray(value)
        && categories.every(function (category) { return hasChoice(value, category); })));
    notify();
    if (chosen) cmpDecide('saved', false);
    else gcmUpdate();
    if (panel) {
      showPanel(!chosen);
      syncCheckboxes();
      status.textContent = text('statusOtherTab');
    }
  });

  function element(tag, text) {
    var node = document.createElement(tag);
    if (text) node.textContent = text;
    return node;
  }

  var detailParagraphsContainer;
  var actionsRow;
  var regionSelect;
  var actions = {
    reject: function () { setConsent({}); },
    dismiss: function () {
      var action = closeAction();
      if (action === 'reject') {
        setConsent({});
        return;
      }
      if (action !== 'dismiss') return;
      dismissed = true;
      try { window.sessionStorage.setItem(dismissKey, '1'); } catch (error) {}
      showPanel(false);
      returnFocus();
    },
    accept: function () {
      var values = {};
      categories.forEach(function (category) { values[category] = true; });
      setConsent(values);
    },
    save: function () {
      var values = {};
      categories.forEach(function (category) { values[category] = checkboxes[category].checked === true; });
      setConsent(values);
    }
  };

  function labelCloseButton() {
    var action = closeAction();
    closeButton.hidden = action === 'hidden';
    var label = text(action === 'reject' ? 'dismissReject' : 'dismiss');
    closeButton.setAttribute('aria-label', label);
    closeButton.title = label;
  }

  function updateBannerContent() {
    if (!panel) return;
    labelCloseButton();
    heading.textContent = text('title');
    description.textContent = text('description');
    if (detailParagraphsContainer) {
      while (detailParagraphsContainer.firstChild) {
        detailParagraphsContainer.removeChild(detailParagraphsContainer.firstChild);
      }
      paragraphs().forEach(function (p) {
        detailParagraphsContainer.appendChild(element('p', p));
      });
    }
    if (actionsRow) {
      while (actionsRow.firstChild) {
        actionsRow.removeChild(actionsRow.firstChild);
      }
      getShownButtons().forEach(function (name) {
        var btn = element('button', text(name));
        btn.type = 'button';
        btn.addEventListener('click', actions[name]);
        actionsRow.appendChild(btn);
      });
    }
    if (preferenceButton) {
      preferenceButton.textContent = text('reopen');
    }
    if (regionSelect && currentRegion) {
      regionSelect.value = currentRegion.id;
    }
    viewTexts.forEach(function (entry) { entry.node.textContent = text(entry.key); });
    renderTrackerList();
    renderDoNotSell();
  }

  // Extra views (the privacy request form, the tracker list and the California
  // view) replace the choices in the same dialog until Back, the close button (×)
  // included, and each ends with its own close button. Each is built only when
  // configured.
  var views = Object.create(null);
  var shownView = null;
  var choiceNodes = [];
  var choiceHidden = [];
  var viewTexts = [];
  var resetRequest = function () {};
  function viewText(node, key) {
    node.textContent = text(key);
    viewTexts.push({node: node, key: key});
    return node;
  }
  function showView(name) {
    var next = name && views[name] ? name : null;
    if (!panel || next === shownView) return;
    if (shownView === null) choiceHidden = choiceNodes.map(function (node) { var was = node.hidden; node.hidden = true; return was; });
    else views[shownView].node.hidden = true;
    if (next === null) choiceNodes.forEach(function (node, index) { node.hidden = choiceHidden[index] === true; });
    else views[next].node.hidden = false;
    shownView = next;
    panel.setAttribute('aria-labelledby', next ? views[next].heading.id : 'ac-consent-title');
    panel.setAttribute('aria-describedby', next ? views[next].describedBy : 'ac-consent-description');
    frame();
  }
  // A view's container, heading and introduction paragraphs, registered under name.
  function buildView(name, id, titleKey, introKeys, first) {
    var node = element('div');
    node.id = id;
    node.className = id.replace('ac-consent-', 'ac-consent-view ac-consent-');
    node.hidden = true;
    var title = viewText(element('h2'), titleKey);
    title.id = id + '-title';
    title.tabIndex = -1;
    node.appendChild(title);
    if (first) node.appendChild(first);
    var described = (first ? [first.id] : []).concat(introKeys.map(function (entry) {
      var paragraph = viewText(element('p'), entry[1]);
      paragraph.id = id + '-' + entry[0];
      node.appendChild(paragraph);
      return paragraph.id;
    }));
    views[name] = {node: node, heading: title, describedBy: described.join(' ')};
    return node;
  }
  function viewButton(key, callback) {
    var button = viewText(element('button'), key);
    button.type = 'button';
    button.addEventListener('click', callback);
    return button;
  }
  function viewLink(key, controls, callback) {
    var link = viewText(element('button'), key);
    link.type = 'button';
    link.className = 'ac-consent-link';
    link.setAttribute('aria-controls', controls);
    link.addEventListener('click', callback);
    return link;
  }

  // The tracker list: what this website's own settings account for, grouped
  // by consent category. It reads only the configuration already in this
  // script, so it sends nothing, and it shows nothing about the visitor except
  // whether each category is allowed now, read-only.
  var trackerBody;
  function trackerGroups() {
    var tags = (trackerList ? trackerList.tags : []).concat(listedTrackers, externalTags);
    function group(row) { return row.category === 'none' || (row.category === 'necessary' && categories.indexOf('necessary') === -1) ? null : row.category; }
    return [null].concat(categories).map(function (category) {
      // Each name once, with the first policy link a row with that name gives.
      var names = [], links = [];
      if (category === null) names.push(text('trackerListAnonymous'));
      if (category === 'analytics') names.push(text('trackerListEnhanced'));
      tags.forEach(function (tag) {
        if (group(tag) !== category) return;
        var at = names.indexOf(tag.name);
        if (at === -1) at = names.push(tag.name) - 1;
        if (!links[at]) links[at] = policyLink(tag.url);
      });
      return {category: category, names: names, links: links,
        cookies: declaration.filter(function (row) { return group(row) === category; })};
    });
  }
  function policyLink(value) {
    try { return typeof value === 'string' && new URL(value).protocol === 'https:' ? value : ''; }
    catch (error) { return ''; }
  }
  function renderTrackerList() {
    if (!trackerBody) return;
    while (trackerBody.firstChild) trackerBody.removeChild(trackerBody.firstChild);
    trackerGroups().forEach(function (group) {
      var title = element('h3', group.category === null ? text('trackerListNoConsent') : categoryLabel(group.category));
      if (group.category !== null) {
        var state = element('span', ' ' + text(choices[group.category] === true ? 'trackerListAllowed' : 'trackerListDenied'));
        state.className = 'ac-consent-tracker-state';
        title.appendChild(state);
      }
      trackerBody.appendChild(title);
      var list = element('ul');
      (group.names.length || group.cookies.length ? group.names : [text('trackerListEmpty')]).forEach(function (name, index) {
        var item = element('li', name);
        // The vendor's own page on its cookies, in a new tab so the dialog stays.
        if (group.links[index]) {
          var policy = element('a', text('trackerListPolicy'));
          policy.className = 'ac-consent-tracker-policy';
          policy.href = group.links[index];
          policy.target = '_blank';
          policy.rel = 'noopener noreferrer';
          policy.referrerPolicy = 'no-referrer';
          policy.setAttribute('aria-label', name + ': ' + text('trackerListPolicy'));
          item.appendChild(policy);
        }
        list.appendChild(item);
      });
      if (list.children.length) trackerBody.appendChild(list);
      if (group.cookies.length) {
        var cookiesTitle = element('p', text('trackerListCookies'));
        cookiesTitle.className = 'ac-consent-tracker-cookies';
        trackerBody.appendChild(cookiesTitle);
        var stored = element('ul');
        group.cookies.forEach(function (row) {
          stored.appendChild(element('li', row.name + ' (' + row.provider + ', ' + row.duration + '): ' + row.purpose));
        });
        trackerBody.appendChild(stored);
      }
    });
  }
  // The declaration as a full table, in any element the website marks with
  // data-aggregate-cookie-declaration, such as on its cookie policy page.
  // Anything already inside is replaced. Every value is set as plain text.
  function renderDeclarations() {
    if (!declaration.length) return;
    var found;
    try { found = document.querySelectorAll('[data-aggregate-cookie-declaration]'); } catch (error) { return; }
    Array.prototype.forEach.call(found || [], function (target) {
      while (target.firstChild) target.removeChild(target.firstChild);
      // The table scrolls sideways on a narrow screen; the region lets keyboards scroll it.
      var wrap = element('div');
      wrap.className = 'ac-consent-declaration-wrap';
      wrap.setAttribute('role', 'region');
      wrap.setAttribute('aria-label', text('declarationCaption'));
      wrap.tabIndex = 0;
      var table = element('table');
      table.className = 'ac-consent-declaration';
      table.appendChild(element('caption', text('declarationCaption')));
      var head = element('thead'), titles = element('tr');
      ['declarationName', 'declarationProvider', 'declarationCategory', 'declarationPurpose', 'declarationDuration'].forEach(function (key) {
        var cell = element('th', text(key));
        cell.setAttribute('scope', 'col');
        titles.appendChild(cell);
      });
      head.appendChild(titles);
      table.appendChild(head);
      var body = element('tbody');
      ['necessary'].concat(categories.filter(function (category) { return category !== 'necessary'; })).forEach(function (category) {
        declaration.forEach(function (entry) {
          if (entry.category !== category) return;
          var row = element('tr');
          [entry.name, entry.provider, categories.indexOf(category) === -1 ? text('declarationNecessary') : categoryLabel(category),
            entry.purpose, entry.duration].forEach(function (value) { row.appendChild(element('td', value)); });
          body.appendChild(row);
        });
      });
      table.appendChild(body);
      wrap.appendChild(table);
      target.appendChild(wrap);
    });
  }
  function buildTrackerView() {
    var view = buildView('trackers', 'ac-consent-trackers', 'trackerListTitle', [['intro', 'trackerListIntro']]);
    trackerBody = element('div');
    trackerBody.className = 'ac-consent-tracker-groups';
    view.appendChild(trackerBody);
    renderTrackerList();
    var row = element('div');
    row.className = 'ac-consent-actions';
    row.appendChild(viewButton('trackerListBack', back));
    view.appendChild(row);
    return view;
  }

  // The California view: what opting out of selling and sharing turns off,
  // whether this browser has opted out, and a button that turns those
  // categories off and keeps the rest of the visitor's choices. Opting out is
  // a consent choice: it is saved and fires cmp_optout, as a rejection does.
  // The view stays open afterwards and says so: a filled panel with a check mark
  // replaces the plain one, and the button that has done its work goes away.
  var doNotSellState, doNotSellLabel, doNotSellNote, doNotSellList, doNotSellButton;
  var optedOutHere = false;
  function saleCategories() {
    return doNotSell ? doNotSell.categories.filter(function (category) { return categories.indexOf(category) !== -1; }) : [];
  }
  function optOutOfSale() {
    var values = state();
    saleCategories().forEach(function (category) { values[category] = false; });
    applyChoice(values, 'do_not_sell', true, false, true);
    if (!panel) return;
    optedOutHere = true;
    syncCheckboxes();
    renderDoNotSell();
    // Focus was on the button that is now gone. The text it moves to is read aloud.
    doNotSellLabel.focus();
  }
  function renderDoNotSell() {
    if (!doNotSellState) return;
    var sale = saleCategories();
    doNotSellList.textContent = sale.length
      ? text('doNotSellCategories').split('{categories}').join(sale.map(categoryLabel).join(', '))
      : text('doNotSellNoCategories');
    var gpc = globalPrivacyControl();
    // Without a category to turn off, only this page knows about an opt-out.
    var out = gpc || (sale.length ? savedMap !== null && sale.every(function (category) { return choices[category] !== true; }) : optedOutHere);
    doNotSellState.hidden = !sale.length && !out;
    doNotSellState.className = 'ac-consent-opt-out' + (out ? ' ac-consent-opt-out--on' : '');
    doNotSellLabel.textContent = text(out ? 'doNotSellOptedOut' : 'doNotSellNotOptedOut');
    doNotSellNote.textContent = !out ? '' : gpc ? text('doNotSellGpc') : storageAvailable ? text('doNotSellUndo') : text('statusNotSaved');
    doNotSellNote.hidden = !out;
    doNotSellButton.hidden = out;
  }
  function buildDoNotSellView() {
    // The state comes first, right under the title, and opens the dialog's description.
    doNotSellState = element('div');
    doNotSellState.id = 'ac-consent-california-state';
    var icon = element('span');
    icon.className = 'ac-consent-opt-out-icon';
    icon.setAttribute('aria-hidden', 'true');
    doNotSellState.appendChild(icon);
    var words = element('div');
    doNotSellLabel = element('p');
    doNotSellLabel.className = 'ac-consent-opt-out-label';
    doNotSellLabel.tabIndex = -1;
    words.appendChild(doNotSellLabel);
    doNotSellNote = element('p');
    words.appendChild(doNotSellNote);
    doNotSellState.appendChild(words);
    var view = buildView('california', 'ac-consent-california', 'doNotSellTitle', [['intro', 'doNotSellIntro']], doNotSellState);
    doNotSellList = element('p');
    doNotSellList.className = 'ac-consent-california-categories';
    view.appendChild(doNotSellList);
    view.appendChild(viewText(element('p'), 'doNotSellScope'));
    var row = element('div');
    row.className = 'ac-consent-actions';
    doNotSellButton = viewButton('doNotSellButton', optOutOfSale);
    row.appendChild(doNotSellButton);
    row.appendChild(viewButton('doNotSellBack', back));
    view.appendChild(row);
    if (privacyRequests && privacyRequests.kinds.indexOf('opt_out') !== -1) {
      var links = element('div');
      links.className = 'ac-consent-links';
      links.appendChild(viewLink('doNotSellRequest', 'ac-consent-request', function () { openPrivacyRequest('opt_out'); }));
      view.appendChild(links);
    }
    renderDoNotSell();
    return view;
  }

  // The privacy request form. It sends only what the visitor typed, the kind
  // and the provider's own fields: no identifier, consent state or page address.
  // GRANT gets a JSON body with the site key; Formspree, a third party the form
  // names, gets form fields, as the standalone banner sends them.
  var formspree = !!privacyRequests && privacyRequests.provider === 'formspree';
  function requestField(parent, tag, name, key) {
    var label = viewText(element('label'), key);
    label.setAttribute('for', 'ac-consent-request-' + name);
    var input = element(tag);
    input.id = 'ac-consent-request-' + name;
    input.name = name;
    parent.appendChild(label);
    parent.appendChild(input);
    return input;
  }
  function kindKey(kind) {
    return 'request' + kind.replace(/(^|_)(.)/g, function (match, separator, letter) { return letter.toUpperCase(); });
  }
  function buildRequestView() {
    var requestView = buildView('request', 'ac-consent-request', 'requestTitle', formspree
      ? [['intro', 'requestFormspreeIntro'], ['disclosure', 'requestFormspreeDisclosure']] : [['intro', 'requestIntro']]);
    var form = element('form');
    form.className = 'ac-consent-request-form';
    var fields = element('div');
    var kinds = element('fieldset');
    kinds.appendChild(viewText(element('legend'), 'requestType'));
    var radios = privacyRequests.kinds.map(function (kind) {
      var label = element('label');
      label.className = 'ac-consent-category';
      var radio = element('input');
      radio.type = 'radio';
      radio.name = 'kind';
      radio.value = kind;
      radio.required = true;
      radio.id = 'ac-consent-request-kind-' + kind;
      label.appendChild(radio);
      label.appendChild(viewText(element('span'), kindKey(kind)));
      kinds.appendChild(label);
      return radio;
    });
    fields.appendChild(kinds);
    var email = requestField(fields, 'input', 'email', 'requestEmail');
    email.type = 'email';
    email.required = true;
    email.autocomplete = 'email';
    email.maxLength = 254;
    var name = requestField(fields, 'input', 'name', 'requestName');
    name.type = 'text';
    name.autocomplete = 'name';
    name.maxLength = 120;
    var details = requestField(fields, 'textarea', 'details', 'requestDetails');
    details.rows = 3;
    details.maxLength = 2000;
    // A field people never see: GRANT drops a request whose website field is
    // filled, and Formspree one whose _gotcha field is.
    var trapName = formspree ? '_gotcha' : 'website';
    var trap = element('div');
    trap.className = 'ac-consent-request-trap';
    trap.setAttribute('aria-hidden', 'true');
    var trapLabel = element('label', 'Website');
    trapLabel.setAttribute('for', 'ac-consent-request-' + trapName);
    var website = element('input');
    website.id = 'ac-consent-request-' + trapName;
    website.name = trapName;
    website.type = 'text';
    website.tabIndex = -1;
    website.autocomplete = 'off';
    trap.appendChild(trapLabel);
    trap.appendChild(website);
    fields.appendChild(trap);
    form.appendChild(fields);
    var result = element('p');
    result.className = 'ac-consent-request-result';
    result.tabIndex = -1;
    result.hidden = true;
    form.appendChild(result);
    var row = element('div');
    row.className = 'ac-consent-actions';
    var submit = viewText(element('button'), 'requestSubmit');
    submit.type = 'submit';
    // After a request was sent, the next visit to the form starts empty.
    // A kind, such as opt_out from the California view, comes preselected.
    resetRequest = function (kind) {
      if (fields.hidden) {
        fields.hidden = false;
        submit.hidden = false;
        result.hidden = true;
      }
      if (kind) radios.forEach(function (radio) { if (radio.value === kind) radio.checked = true; });
    };
    row.appendChild(submit);
    row.appendChild(viewButton('requestBack', back));
    form.appendChild(row);
    // Sending is announced from inside the dialog: a modal dialog hides the rest
    // of the page, the banner's own status line included, from screen readers.
    var progress = element('p');
    progress.className = 'ac-consent-status';
    progress.setAttribute('role', 'status');
    form.appendChild(progress);
    var sending = false;
    function finish(message, sent) {
      sending = false;
      submit.disabled = false;
      progress.textContent = '';
      result.textContent = message;
      result.hidden = false;
      if (sent) {
        fields.hidden = true;
        submit.hidden = true;
        radios.forEach(function (radio) { radio.checked = false; });
        email.value = name.value = details.value = website.value = '';
      }
      result.focus();
    }
    var failed = function () { finish(text('requestFailed'), false); };
    // GRANT answers 202 once it has emailed the confirmation link, and 422 with
    // its own explanation, shown as plain text.
    function grantRequest(entries) {
      return {
        init: {
          method: 'POST', mode: 'cors', credentials: 'omit', cache: 'no-store',
          referrerPolicy: 'strict-origin', headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({site_key: privacyRequests.siteKey, kind: entries.kind, email: entries.email,
            name: entries.name, details: entries.details, website: entries.trap})
        },
        answer: function (response) {
          if (response && response.status === 202) { finish(text('requestSent'), true); return; }
          if (!response || response.status !== 422 || typeof response.json !== 'function') { failed(); return; }
          return response.json().then(function (data) {
            var message = own(data, 'error');
            if (typeof message === 'string' && message.trim() !== '') finish(message.trim().slice(0, 1000), false);
            else failed();
          }, failed);
        }
      };
    }
    // Formspree: form fields with its _gotcha honeypot and a subject naming the
    // kind, sent as the standalone banner sends them. Any 2xx answer is sent.
    function formspreeRequest(entries) {
      var data = new window.FormData();
      data.append('request_type', entries.kind);
      data.append('email', entries.email);
      data.append('name', entries.name);
      data.append('details', entries.details);
      data.append('_gotcha', entries.trap);
      data.append('_subject', text('requestTitle') + ': ' + text(kindKey(entries.kind)));
      return {
        init: {method: 'POST', body: data, headers: {'Accept': 'application/json'}, credentials: 'omit', referrerPolicy: 'no-referrer'},
        answer: function (response) {
          if (response && response.ok === true) finish(text('requestFormspreeSent'), true);
          else failed();
        }
      };
    }
    form.addEventListener('submit', function (event) {
      if (event && typeof event.preventDefault === 'function') event.preventDefault();
      if (sending) return;
      var kind = null;
      radios.forEach(function (radio) { if (radio.checked) kind = radio.value; });
      var address = String(email.value || '').trim();
      if (!kind || !address) { (kind ? email : radios[0]).focus(); return; }
      if (typeof window.fetch !== 'function' || (formspree && typeof window.FormData !== 'function')) { failed(); return; }
      var request;
      try {
        request = (formspree ? formspreeRequest : grantRequest)({kind: kind, email: address,
          name: String(name.value || '').trim(), details: String(details.value || '').trim(), trap: String(website.value || '')});
      } catch (error) { failed(); return; }
      sending = true;
      submit.disabled = true;
      result.hidden = true;
      progress.textContent = text('requestSending');
      var sent;
      try { sent = window.fetch(privacyRequests.url, request.init); } catch (error) { failed(); return; }
      Promise.resolve(sent).then(request.answer, failed);
    });
    requestView.appendChild(form);
    return requestView;
  }

  // Tab from the last control goes to the first, and Shift+Tab back. A group of
  // radio buttons is one stop, on whichever of them has focus.
  function keepTabInside(event) {
    var stops = Array.prototype.filter.call(panel.querySelectorAll('button, input, select, textarea, a[href]'), function (node) {
      return !node.disabled && node.tabIndex !== -1 && !node.closest('[hidden]');
    });
    if (!stops.length) return;
    var active = document.activeElement, first = stops[0], last = stops[stops.length - 1];
    function at(stop) { return active === stop || (active.type === 'radio' && stop.type === 'radio' && active.name === stop.name); }
    // The title and the opt-out line take focus too, before the first control.
    if (event.shiftKey ? at(first) || (first.compareDocumentPosition(active) & 2) !== 0 : at(last)) {
      event.preventDefault();
      (event.shiftKey ? last : first).focus();
    }
  }

  function mount() {
    if (!document.body || panel) return;
    // Configured scripts embed the shared CSS source. Static source files load
    // their adjacent stylesheet, without needing PHP or a JavaScript build.
    var style = element(typeof consentStyles === 'string' ? 'style' : 'link');
    if (scriptNonce) style.nonce = scriptNonce;
    if (typeof consentStyles === 'string') {
      style.textContent = consentStyles;
      document.head.appendChild(style);
    } else if (scriptSource) {
      style.rel = 'stylesheet';
      style.href = new URL('consent.css', scriptSource).href;
      style.referrerPolicy = 'no-referrer';
      document.head.appendChild(style);
    }
    panel = element('section');
    panel.id = 'ac-consent-panel';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-labelledby', 'ac-consent-title');
    panel.setAttribute('aria-describedby', 'ac-consent-description');
    applyTheme(panel);
    // The visible × is not announced; the label says what closing does.
    closeButton = element('button', '\u00D7');
    closeButton.type = 'button';
    closeButton.className = 'ac-consent-close';
    closeButton.addEventListener('click', actions.dismiss);
    labelCloseButton();
    panel.appendChild(closeButton);

    if (regions.length >= 2) {
      var regionContainer = element('div');
      regionContainer.className = 'ac-consent-region';
      var regionLabel = element('label', 'Region');
      regionLabel.setAttribute('for', 'ac-consent-region-select');
      regionSelect = element('select');
      regionSelect.id = 'ac-consent-region-select';
      regionSelect.className = 'ac-consent-region-select';
      regions.forEach(function (r) {
        var opt = element('option', r.name);
        opt.value = r.id;
        if (currentRegion && currentRegion.id === r.id) opt.selected = true;
        regionSelect.appendChild(opt);
      });
      regionSelect.addEventListener('change', function (event) {
        setRegion((event && event.target && event.target.value) || (this && this.value) || regionSelect.value);
      });
      regionContainer.appendChild(regionLabel);
      regionContainer.appendChild(regionSelect);
      panel.appendChild(regionContainer);
    }

    heading = element('h2', text('title'));
    heading.id = 'ac-consent-title';
    heading.tabIndex = -1;
    panel.appendChild(heading);
    description = element('p', text('description'));
    description.id = 'ac-consent-description';
    panel.appendChild(description);
    detailParagraphsContainer = element('div');
    detailParagraphsContainer.className = 'ac-consent-details';
    paragraphs().forEach(function (paragraph) { detailParagraphsContainer.appendChild(element('p', paragraph)); });
    panel.appendChild(detailParagraphsContainer);

    // Without a save button there is nothing to select, so the choice is all or nothing.
    if (getShownButtons().indexOf('save') !== -1) {
      var fieldset = element('fieldset');
      fieldset.appendChild(element('legend', text('categoriesLegend')));
      categories.forEach(function (category) {
        var label = element('label');
        label.className = 'ac-consent-category';
        var checkbox = element('input');
        checkbox.type = 'checkbox';
        checkbox.checked = initialCheck(category);
        checkbox.disabled = gpcHeld().indexOf(category) !== -1;
        checkbox.id = 'ac-consent-' + category;
        checkboxes[category] = checkbox;
        label.appendChild(checkbox);
        label.appendChild(element('span', ' ' + categoryLabel(category)));
        var names = tagNames(category);
        if (names.length) {
          var tags = element('span', tagsLine(names));
          tags.className = 'ac-consent-category-tags';
          label.appendChild(tags);
        }
        fieldset.appendChild(label);
      });
      panel.appendChild(fieldset);
    }
    // Every action button shares one style, so no choice is visually favored.
    actionsRow = element('div');
    actionsRow.className = 'ac-consent-actions';
    getShownButtons().forEach(function (name) {
      var button = element('button', text(name));
      button.type = 'button';
      button.addEventListener('click', actions[name]);
      actionsRow.appendChild(button);
    });
    panel.appendChild(actionsRow);
    // The privacy notice and the openers of the extra views: a quieter row of links
    // under the choices, so the choices lead and these read as more information.
    if (privacyPolicyUrl || privacyRequests || trackerList || doNotSell) {
      var notice = element('div');
      notice.className = 'ac-consent-links';
      if (privacyPolicyUrl) {
        var link = element('a', text('privacyLink'));
        link.href = privacyPolicyUrl;
        link.referrerPolicy = 'no-referrer';
        notice.appendChild(link);
      }
      if (privacyRequests) notice.appendChild(viewLink('requestLink', 'ac-consent-request', openPrivacyRequest));
      if (trackerList) notice.appendChild(viewLink('trackerListLink', 'ac-consent-trackers', openTrackerList));
      if (doNotSell) notice.appendChild(viewLink('doNotSellLink', 'ac-consent-california', openDoNotSell));
      panel.appendChild(notice);
    }
    choiceNodes = Array.prototype.slice.call(panel.children);
    if (privacyRequests) panel.appendChild(buildRequestView());
    if (trackerList) panel.appendChild(buildTrackerView());
    if (doNotSell) panel.appendChild(buildDoNotSellView());
    Object.keys(views).forEach(function (name) {
      var close = viewButton('viewClose', closeDialog);
      close.className = 'ac-consent-view-close';
      views[name].node.appendChild(close);
    });
    panel.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeDialog();
      else if (event.key === 'Tab' && shownView !== null) keepTabInside(event);
    });
    backdrop = element('div');
    backdrop.className = 'ac-consent-backdrop';
    // A click beside the dialog leaves focus where it is.
    backdrop.addEventListener('mousedown', function (event) { event.preventDefault(); });
    preferenceButton = element('button', text('reopen'));
    preferenceButton.type = 'button';
    preferenceButton.className = 'ac-consent-open' + (reopenPosition === 'bottom-right' ? ' ac-consent-open--right' : '');
    // A hidden button needs the website's own link to AggregateConsent.open().
    applyTheme(preferenceButton);
    preferenceButton.setAttribute('aria-controls', panel.id);
    preferenceButton.addEventListener('click', open);
    status = element('span');
    status.className = 'ac-consent-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    showPanel(!chosen && !dismissedForSession());
    document.body.appendChild(preferenceButton);
    document.body.appendChild(backdrop);
    document.body.appendChild(panel);
    document.body.appendChild(status);
    renderDeclarations();
    openFromHash();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount, {once: true});
  else mount();
})();
