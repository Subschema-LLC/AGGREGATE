/*! SPDX-License-Identifier: AGPL-3.0-only; see LICENSE in the source repository. CHECK by Subschema is not legal advice and does not guarantee compliance with any law; see DISCLAIMER.md. */
(function () {
  'use strict';
  if (window.SubschemaCheck || window.MicroConsent) return;
  var microConsentStyles = null;
  var script = document.currentScript;
  var scriptSource = script && script.src;
  var scriptNonce = script && script.nonce;
  var absent = {};
  var validConfig = true;
  var input = {};
  // Why the last check failed, in plain words, so the console can name the setting.
  var why = '';
  function fail(reason) { why = reason; return false; }
  var reserved = ['none', 'gpc', 'doNotSell', 'constructor', 'prototype', '__proto__'];

  // The tracker check's own file, loaded only when a tester turns the check on.
  // The release build fills in its published name and integrity hash.
  var trackerCheckFile = {name: 'tracker-check.js', integrity: ''};
  trackerCheckFile.help = 'Host that file beside the banner, from the same release, and allow it in your content security policy.';

  function record(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }
  function own(value, key) {
    if (!record(value) && typeof value !== 'function') return absent;
    try {
      var descriptor = Object.getOwnPropertyDescriptor(value, key);
      return descriptor && Object.prototype.hasOwnProperty.call(descriptor, 'value') ? descriptor.value : absent;
    } catch (error) { return absent; }
  }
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
  var trackerCheck = trackerCheckSwitch({
    name: 'CHECK', log: log, script: scriptSource, nonce: scriptNonce, file: trackerCheckFile,
    later: function () { return mode === 'gtm'; },
    view: function () { return {config: config, state: snapshot(), consentType: consentType()}; },
    chosen: function () { return chosen; }
  });
  function boundedText(value, maximum, empty) {
    if (typeof value !== 'string' || /[\u0000-\u001f\u007f-\u009f]/.test(value)) return false;
    try { return (empty || value.trim() !== '') && encodeURIComponent(value).replace(/%[A-F0-9]{2}/gi, 'x').length <= maximum; }
    catch (error) { return false; }
  }
  function policyUrl(value) {
    if (value === '') return true;
    if (!boundedText(value, 2048, false) || /\s|\\/.test(value)) return false;
    try {
      var parsed = new URL(value);
      return parsed.protocol === 'https:' && !parsed.username && !parsed.password && !!parsed.hostname;
    } catch (error) { return false; }
  }
  // A GRANT by Subschema install's address, as the server's ConsentGrantIntake
  // accepts it: absolute HTTPS, without credentials, a query or a fragment.
  function grantUrl(value) {
    return value === '' || (policyUrl(value) && !/[?#]/.test(value));
  }
  // One schema for both sources: window.SubschemaCheckConfig on the page, and the
  // GTM template's ['config', cfg, {source: 'gtm'}] through the queue.
  var keys = ['name', 'privacyPolicyUrl', 'formspreeEndpoint', 'grantUrl', 'grantSiteKey', 'categories', 'respectGpc', 'consentLifetimeDays', 'revision', 'storageKey', 'aggregateNamespace', 'text', 'theme', 'buttons', 'layout', 'externalTags', 'regions', 'defaultRegion', 'consentType', 'closeButton', 'defaultGranted', 'gtmWaitMs', 'declaration', 'trackers', 'doNotSellLink', 'termsAcceptance', 'trackerCheck'];
  // Default wording. Keep in step with ConsentAppearance::DEFAULT_TEXT (a test compares them).
  var defaultText = {
    "title": "{name}: privacy choices",
    "description": "Choose which optional categories to allow. They start denied. You can change your choices at any time.",
    "details": [
      "These choices apply to connected tools. If this website uses privacy-minimized analytics, coarse measurement may continue after rejection. See its privacy notice for the actual data and providers."
    ],
    "privacyLink": "Read this website’s privacy notice",
    "reject": "Reject optional categories",
    "accept": "Accept optional categories",
    "manage": "Manage choices",
    "save": "Save selected choices",
    "reopen": "Privacy choices",
    "close": "Close privacy settings",
    "dismiss": "Close this notice",
    "dismissReject": "Reject optional categories and close",
    "settingsLabel": "Privacy settings",
    "preferencesTab": "Preferences",
    "requestsTab": "Privacy request",
    "preferencesIntro": "Allow only the categories you choose. Rejection and withdrawal stop future actions in connected tools. Scripts already loaded may continue until you reload, and their cookies and stored history are not automatically erased.",
    "categoriesLegend": "Optional categories",
    "categories": {
      "analytics": "Analytics (enhanced details when connected to the analytics tracker)"
    },
    "categoryTags": "Includes: {tags}",
    "optOut": "Opt out of sale, sharing, or targeted advertising in connected tools",
    "optOutHelp": "This opt-out disables the marketing category and signals connected providers. It cannot enforce choices for tools that are not connected or process an organization-wide privacy request.",
    "gpcNotice": "Your browser sends Global Privacy Control. We keep the advertising opt-out on and marketing denied. This signal does not grant analytics consent.",
    "storageNotice": "Your category choices, opt-out, policy revision, and save time are stored in this browser for up to {days} days. No visitor identifier is added.",
    "statusApplied": "Your privacy choices have been applied.",
    "statusNotSaved": "They could not be saved. Choose again on your next visit.",
    "statusOtherTab": "Privacy choices were updated in another tab.",
    "requestDisclosure": "Submitting this form sends your email address, request type, and optional message to Formspree for this website’s operator. Nothing is sent until you submit. No visitor identifier or page URL is added. Do not include sensitive information.",
    "requestEmail": "Email address",
    "requestType": "Request type",
    "requestAccess": "Access my data",
    "requestDelete": "Delete my data",
    "requestCorrect": "Correct my data",
    "requestOptOut": "Opt out of sale, sharing, or targeted advertising",
    "requestMessage": "Message (optional, up to 2,000 characters)",
    "requestSubmit": "Submit privacy request",
    "requestInvalid": "Enter a valid email address and request type, and keep your message within 2,000 characters.",
    "requestUnavailable": "This request could not be sent. Use the contact information in this website’s privacy notice.",
    "requestSending": "Sending your request to Formspree…",
    "requestFailed": "Your request could not be submitted. Your entries are still here; retry or use the contact information in this website’s privacy notice.",
    "requestSent": "Your request was submitted to Formspree for this website’s operator. The operator must review and process it; submission does not erase stored data.",
    "requestGrantDisclosure": "Submitting this form sends your email address, request type, and optional message to this website’s GRANT install, the service its operator uses for privacy requests. GRANT emails you a link to confirm the request, and nothing is acted on until you open it. Nothing is sent until you submit. No visitor identifier or page address is added. Do not include sensitive information.",
    "requestGrantSending": "Sending your request to this website’s GRANT install…",
    "requestGrantSent": "Check your email: this website’s GRANT install sent you a link to confirm this request. Nothing is acted on until you open it, and confirming it does not erase stored data."
  };
  // Wording for the cookie declaration. It is not part of the server's wording
  // list, so it lives apart from defaultText; text overrides it the same way.
  var declarationText = {
    "declarationCaption": "Cookies and similar storage",
    "declarationName": "Name",
    "declarationProvider": "Provider",
    "declarationCategory": "Category",
    "declarationPurpose": "Purpose",
    "declarationDuration": "Duration",
    "declarationNecessary": "Necessary",
    "categoryCookies": "Cookies and storage: {cookies}",
    "categoryTrackersLink": "Trackers and cookies",
    "regionLabel": "Region",
    "trackersTab": "Trackers",
    "trackerListLink": "Trackers on this website",
    "requestLink": "Make a privacy request",
    "trackerListIntro": "These are the trackers and cookies this website’s operator listed in this banner, grouped by consent category. It may not be complete: anything the website loads outside these settings is not listed.",
    "trackerListNoConsent": "Runs without a consent choice",
    "trackerListEmpty": "Nothing is listed in this category.",
    "trackerListAllowed": "Allowed now",
    "trackerListDenied": "Not allowed now",
    "trackerListCookies": "Cookies and storage",
    "trackerListPolicy": "Cookies and privacy",
    "trackerListBack": "Back to privacy choices",
    "requestBack": "Back to privacy choices",
    "doNotSellLink": "Do Not Sell or Share My Personal Information",
    "doNotSellTitle": "Do Not Sell or Share My Personal Information",
    "doNotSellIntro": "You can opt out of this website selling or sharing your personal information, including sharing it for targeted advertising. Opting out turns off the categories below in this browser and tells this website’s connected tools.",
    "doNotSellCategories": "Turned off when you opt out: {categories}",
    "doNotSellNoCategories": "This website lists no optional category that it sells or shares. Opting out still records your choice in this browser.",
    "doNotSellOptedOut": "You have opted out in this browser.",
    "doNotSellNotOptedOut": "You have not opted out in this browser.",
    "doNotSellGpc": "Your browser sends Global Privacy Control, which this website treats as a request to opt out in this browser. To undo it, turn the signal off in your browser.",
    "doNotSellUndo": "To undo this, go back to privacy choices, clear the opt-out box and save.",
    "doNotSellScope": "This choice is saved in this browser only. Make it again on other browsers and devices. To ask this website to stop selling or sharing personal information it already holds, send a privacy request.",
    "doNotSellButton": "Opt out of selling and sharing",
    "doNotSellRequest": "Send an opt-out request",
    "doNotSellBack": "Back to privacy choices"
  };
  // Tracker vendors a trackers row can name by id instead of typing its name,
  // category and policy link. vendors.json is the source; this is its copy.
  // BEGIN built-in vendors: generated from vendors.json by scripts/sync-check-vendors.cjs. Edit vendors.json, not this block.
  var builtInVendors = {
    "google-tag-manager": {"name":"Google Tag Manager","category":"necessary","policyUrl":"https://policies.google.com/privacy"},
    "google-analytics": {"name":"Google Analytics","category":"analytics","policyUrl":"https://policies.google.com/technologies/cookies"},
    "google-ads": {"name":"Google Ads","category":"marketing","policyUrl":"https://policies.google.com/technologies/cookies"},
    "youtube": {"name":"YouTube embedded videos","category":"marketing","policyUrl":"https://policies.google.com/technologies/cookies"},
    "meta-pixel": {"name":"Meta Pixel","category":"marketing","policyUrl":"https://www.facebook.com/privacy/policies/cookies/"},
    "linkedin-insight-tag": {"name":"LinkedIn Insight Tag","category":"marketing","policyUrl":"https://www.linkedin.com/legal/cookie-policy"},
    "microsoft-clarity": {"name":"Microsoft Clarity","category":"analytics","policyUrl":"https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-cookies"},
    "microsoft-advertising": {"name":"Microsoft Advertising (UET tag)","category":"marketing","policyUrl":"https://www.microsoft.com/en-us/privacy/privacystatement#maincookiessimilartechnologiesmodule"},
    "hubspot": {"name":"HubSpot tracking code","category":"analytics","policyUrl":"https://knowledge.hubspot.com/privacy-and-consent/what-cookies-does-hubspot-set-in-a-visitor-s-browser"},
    "tiktok-pixel": {"name":"TikTok Pixel","category":"marketing","policyUrl":"https://www.tiktok.com/legal/page/global/tiktok-website-cookies-policy/en"},
    "pinterest-tag": {"name":"Pinterest Tag","category":"marketing","policyUrl":"https://policy.pinterest.com/en/cookies"},
    "snap-pixel": {"name":"Snap Pixel","category":"marketing","policyUrl":"https://www.snap.com/privacy/cookie-information"},
    "x-pixel": {"name":"X Pixel","category":"marketing","policyUrl":"https://help.x.com/en/rules-and-policies/x-cookies"}
  };
  // END built-in vendors
  // Labels allow 120 UTF-8 bytes; paragraphs and messages allow 1,000.
  var labelKeys = ["declarationCaption", "declarationName", "declarationProvider", "declarationCategory", "declarationPurpose", "declarationDuration", "declarationNecessary", "categoryCookies", "categoryTrackersLink", "regionLabel", "trackersTab", "trackerListLink", "requestLink", "trackerListNoConsent", "trackerListAllowed", "trackerListDenied", "trackerListCookies", "trackerListPolicy", "trackerListBack", "requestBack", "doNotSellLink", "doNotSellTitle", "doNotSellCategories", "doNotSellOptedOut", "doNotSellNotOptedOut", "doNotSellButton", "doNotSellRequest", "doNotSellBack", "title", "privacyLink", "reject", "accept", "manage", "save", "reopen", "close", "dismiss", "dismissReject", "settingsLabel", "preferencesTab", "requestsTab", "categoriesLegend", "categories", "categoryTags", "requestEmail", "requestType", "requestAccess", "requestDelete", "requestCorrect", "requestOptOut", "requestMessage", "requestSubmit"];
  var themeDefaults = {background: '#FFFFFF', text: '#202124', accent: '#2459B8', border: '#202124', buttonBackground: '#FFFFFF', buttonText: '#202124', buttonBorder: '#202124'};
  var buttonNames = ['reject', 'accept', 'manage'];
  var reopenPositions = ['bottom-left', 'bottom-right', 'hidden'];
  function names(value) {
    try { return Object.keys(value); } catch (error) { return null; }
  }
  function hexColor(value) {
    if (typeof value !== 'string' || !/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/.test(value)) return null;
    var hex = value.slice(1).toUpperCase();
    return '#' + (hex.length === 3 ? hex.replace(/./g, '$&$&') : hex);
  }
  function contrast(first, second) {
    function luminance(hex) {
      return [1, 3, 5].reduce(function (sum, offset, index) {
        var channel = parseInt(hex.slice(offset, offset + 2), 16) / 255;
        channel = channel <= 0.04045 ? channel / 12.92 : Math.pow((channel + 0.055) / 1.055, 2.4);
        return sum + [0.2126, 0.7152, 0.0722][index] * channel;
      }, 0);
    }
    var a = luminance(first), b = luminance(second);
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
  }
  // The same rules as the server's ConsentAppearance; anything else fails closed.
  function validText(value) {
    var entries = record(value) ? names(value) : null;
    if (!entries) return fail('must be an object of wording keys');
    return entries.every(function (key) {
      var entry = own(value, key);
      if ((!Object.prototype.hasOwnProperty.call(defaultText, key) && !Object.prototype.hasOwnProperty.call(declarationText, key)) || entry === absent) {
        return fail('"' + key.slice(0, 40) + '" is not a wording key');
      }
      if (key === 'details') {
        return (Array.isArray(entry) && entry.length <= 4 && entry.every(function (paragraph) { return boundedText(paragraph, 1000, false); }))
          || fail('details takes up to 4 paragraphs of plain text, each up to 1,000 bytes');
      }
      if (key === 'categories') {
        var categories = record(entry) ? names(entry) : null;
        if (!categories) return fail('categories must map category names to labels');
        return categories.every(function (category) {
          if (!/^[a-z][a-z0-9_-]{0,31}$/.test(category) || reserved.indexOf(category) !== -1) {
            return fail('category label "' + category.slice(0, 40) + '" needs a lowercase category name (a-z, 0-9, - and _)');
          }
          return boundedText(own(entry, category), 120, false) || fail('the label for ' + category + ' must be plain text up to 120 bytes');
        });
      }
      if (key === 'categoryTags' && (typeof entry !== 'string' || entry.indexOf('{tags}') === -1)) return fail('categoryTags must contain {tags}');
      if (key === 'doNotSellCategories' && (typeof entry !== 'string' || entry.indexOf('{categories}') === -1)) return fail('doNotSellCategories must contain {categories}');
      if (key === 'categoryCookies' && (typeof entry !== 'string' || entry.indexOf('{cookies}') === -1)) return fail('categoryCookies must contain {cookies}');
      var limit = labelKeys.indexOf(key) === -1 ? 1000 : 120;
      return boundedText(entry, limit, false) || fail(key + ' must be plain text up to ' + (limit === 1000 ? '1,000' : '120') + ' bytes');
    });
  }
  function validTheme(value) {
    var entries = record(value) ? names(value) : null;
    if (!entries) return fail('must be an object of colors');
    var badColor = null;
    entries.some(function (key) {
      if (!Object.prototype.hasOwnProperty.call(themeDefaults, key)) { badColor = '"' + key.slice(0, 40) + '" is not a theme color'; return true; }
      if (hexColor(own(value, key)) === null) { badColor = key + ' must be a #RRGGBB color'; return true; }
      return false;
    });
    if (badColor) return fail(badColor);
    var colors = {};
    names(themeDefaults).forEach(function (key) { colors[key] = entries.indexOf(key) === -1 ? themeDefaults[key] : hexColor(own(value, key)); });
    function low(first, second, needed, what) {
      var ratio = contrast(colors[first], colors[second]);
      return ratio < needed ? fail(what + ' has ' + (Math.floor(ratio * 10) / 10) + ':1 contrast; it needs ' + needed + ':1') : true;
    }
    if (!low('text', 'background', 4.5, 'text on background')) return false;
    if (!low('accent', 'background', 4.5, 'accent (links) on background')) return false;
    if (!low('buttonText', 'buttonBackground', 4.5, 'button text on button background')) return false;
    var edge = Math.max(contrast(colors.buttonBackground, colors.background), contrast(colors.buttonBorder, colors.background));
    return edge >= 3 || fail('buttons need a background or border with 3:1 contrast against the banner background; the best is ' + (Math.floor(edge * 10) / 10) + ':1');
  }
  function validButtons(value) {
    var entries = record(value) ? names(value) : null;
    if (!entries || !entries.every(function (key) { return key === 'show' || key === 'reopen'; })) return fail('takes only show and reopen');
    var show = own(value, 'show'), reopen = own(value, 'reopen');
    if (show !== absent && !(Array.isArray(show) && show.indexOf('reject') !== -1
        && (show.indexOf('accept') !== -1 || show.indexOf('manage') !== -1)
        && show.every(function (button, index) { return buttonNames.indexOf(button) !== -1 && show.indexOf(button) === index; }))) {
      return fail('show must list reject plus accept or manage, each once, from reject, accept and manage');
    }
    return reopen === absent || reopenPositions.indexOf(reopen) !== -1 || fail('reopen must be bottom-left, bottom-right or hidden');
  }
  // Tags the website loads itself: a unique id the markup refers to, a name and
  // a category, as the server's ConsentAppearance::externalTags() requires.
  function validExternalTags(value) {
    if (!Array.isArray(value) || value.length > 30) return fail('must be a list of up to 30 tags');
    var seen = [];
    return value.every(function (tag, index) {
      var row = 'row ' + (index + 1) + ': ';
      var entries = record(tag) ? names(tag) : null;
      if (!entries || !entries.every(function (key) { return key === 'id' || key === 'name' || key === 'category'; })) return fail(row + 'takes only id, name and category');
      var id = own(tag, 'id'), category = own(tag, 'category');
      if (typeof id !== 'string' || !/^[A-Za-z][A-Za-z0-9_-]{0,63}$/.test(id)) return fail(row + 'id must start with a letter and use only letters, digits, - and _');
      if (seen.indexOf(id) !== -1) return fail(row + 'id ' + id + ' is used twice');
      seen.push(id);
      if (!boundedText(own(tag, 'name'), 120, false)) return fail(row + 'name must be plain text up to 120 bytes');
      return (typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && reserved.indexOf(category) === -1)
        || fail(row + 'category must be a lowercase category name');
    });
  }
  // Cookie declaration rows: every field is required plain text. The category
  // is one the banner asks about, or necessary for storage that needs no choice.
  var declarationFields = ['name', 'provider', 'category', 'purpose', 'duration'];
  function validDeclaration(value) {
    if (!Array.isArray(value) || value.length > 100) return fail('must be a list of up to 100 rows');
    return value.every(function (row, index) {
      var label = 'row ' + (index + 1) + ': ';
      var entries = record(row) ? names(row) : null;
      if (!entries || !entries.every(function (key) { return declarationFields.indexOf(key) !== -1; })) return fail(label + 'takes only name, provider, category, purpose and duration');
      var missing = declarationFields.filter(function (key) { return own(row, key) === absent; });
      if (missing.length) return fail(label + 'needs ' + missing.join(', '));
      var category = own(row, 'category');
      var tooLong = ['name', 'provider', 'duration'].filter(function (key) { return !boundedText(own(row, key), 120, false); });
      if (tooLong.length) return fail(label + tooLong.join(', ') + ' must be plain text up to 120 bytes');
      if (!boundedText(own(row, 'purpose'), 1000, false)) return fail(label + 'purpose must be plain text up to 1,000 bytes');
      return (typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && reserved.indexOf(category) === -1)
        || fail(label + 'category must be a lowercase category name');
    });
  }
  // Trackers the operator lists, such as the other tags in a GTM container,
  // which the template cannot read for itself. Listed only. A row names a
  // built-in vendor, types its own name and category, or both: what the row
  // types wins over the vendor's name, category and policy link.
  var trackerKeys = ['vendor', 'name', 'category', 'url'];
  function builtInVendor(id) {
    return typeof id === 'string' && Object.prototype.hasOwnProperty.call(builtInVendors, id) ? builtInVendors[id] : null;
  }
  function validTrackers(value) {
    if (!Array.isArray(value) || value.length > 100) return fail('must be a list of up to 100 trackers');
    return value.every(function (row, index) {
      var label = 'row ' + (index + 1) + ': ';
      var entries = record(row) ? names(row) : null;
      if (!entries || !entries.every(function (key) { return trackerKeys.indexOf(key) !== -1; })) return fail(label + 'takes only vendor, name, category and url');
      var vendor = own(row, 'vendor'), name = own(row, 'name'), category = own(row, 'category'), url = own(row, 'url');
      if (vendor !== absent && (typeof vendor !== 'string' || !/^[a-z0-9][a-z0-9-]{0,63}$/.test(vendor))) {
        return fail(label + 'vendor must be a vendor id such as google-analytics');
      }
      var known = builtInVendor(vendor === absent ? null : vendor);
      if (name === absent && !known) return fail(label + (vendor === absent ? 'needs a name, or a vendor' : 'vendor ' + vendor + ' is not a built-in vendor, so the row needs a name and a category'));
      if (name !== absent && !boundedText(name, 120, false)) return fail(label + 'name must be plain text up to 120 bytes');
      if (category === absent && !known) return fail(label + (vendor === absent ? 'needs a category' : 'vendor ' + vendor + ' is not a built-in vendor, so the row needs a name and a category'));
      if (category !== absent && !(typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && reserved.indexOf(category) === -1)) {
        return fail(label + 'category must be a lowercase category name');
      }
      return url === absent || (url !== '' && policyUrl(url)) || fail(label + 'url must be an https:// address without a user name or password');
    });
  }
  // A valid row with the vendor's values filled in where the row has none.
  function resolveTracker(row) {
    var vendorId = own(row, 'vendor'), name = own(row, 'name'), category = own(row, 'category'), url = own(row, 'url');
    var vendor = builtInVendor(vendorId) || {};
    var entry = {
      name: (name !== absent ? name : vendor.name).trim(),
      category: category !== absent ? category : vendor.category,
      url: url !== absent ? url : vendor.policyUrl || ''
    };
    if (vendorId !== absent) entry.vendor = vendorId;
    if (category === absent) entry.vendorCategory = true;
    return entry;
  }
  // The first three are current; explicit and implicit are older names.
  var consentTypes = ['implicit_us', 'explicit_us', 'explicit_eu', 'explicit', 'implicit'];
  var closeButtons = ['reject', 'dismiss', 'hidden'];
  function validConsentType(value) { return consentTypes.indexOf(value) !== -1 || fail('must be implicit_us, explicit_us or explicit_eu'); }
  function validCloseButton(value) { return closeButtons.indexOf(value) !== -1 || fail('must be reject, dismiss or hidden'); }
  function validCategoryList(value) {
    return (Array.isArray(value) && value.length <= 10 && value.every(function (category) {
      return typeof category === 'string' && /^[a-z][a-z0-9_-]{0,31}$/.test(category) && reserved.indexOf(category) === -1;
    })) || fail('must be a list of up to 10 lowercase category names');
  }
  // termsAcceptance: false, or {categories, sendToProvider}. Its categories are
  // checked against the banner's own once every setting is read.
  function validTermsAcceptance(value) {
    if (value === false) return true;
    if (!record(value)) return false;
    var names = Object.getOwnPropertyNames(value);
    if (!names.every(function (key) { return key === 'categories' || key === 'sendToProvider'; })) return fail('takes only categories and sendToProvider');
    var list = own(value, 'categories'), send = own(value, 'sendToProvider');
    if (list !== absent && (!validCategoryList(list) || list.length === 0)) return fail('categories must be a list of 1 to 10 lowercase category names');
    if (send !== absent && typeof send !== 'boolean') return fail('sendToProvider must be true or false');
    return true;
  }
  function validRegions(value) {
    if (!Array.isArray(value) || value.length > 10) return fail('must be a list of up to 10 regions');
    var seen = [];
    var hasDefault = false;
    return value.every(function (reg, index) {
      var row = 'row ' + (index + 1) + ': ';
      if (!record(reg)) return fail(row + 'must be an object');
      var id = own(reg, 'id');
      var name = own(reg, 'name');
      var consentType = own(reg, 'consentType') === absent ? own(reg, 'consent_type') : own(reg, 'consentType');
      var isDefault = own(reg, 'default');
      if (typeof id !== 'string' || !/^[a-z0-9_-]{1,32}$/.test(id)) return fail(row + 'id must be 1 to 32 of a-z, 0-9, - and _');
      if (seen.indexOf(id) !== -1) return fail(row + 'id ' + id + ' is used twice');
      seen.push(id);
      if (!boundedText(name, 120, false)) return fail(row + 'name must be plain text up to 120 bytes');
      if (consentType !== absent && consentTypes.indexOf(consentType) === -1) return fail(row + 'consentType must be implicit_us, explicit_us or explicit_eu');
      if (isDefault !== absent && typeof isDefault !== 'boolean') return fail(row + 'default must be true or false');
      if (isDefault === true) {
        if (hasDefault) return fail(row + 'only one region can be the default');
        hasDefault = true;
      }
      var regText = own(reg, 'text');
      if (regText !== absent && !validText(regText)) return fail(row + 'text: ' + why);
      var regButtons = own(reg, 'buttons');
      if (regButtons !== absent && !validButtons(regButtons)) return fail(row + 'buttons: ' + why);
      var regClose = own(reg, 'closeButton');
      if (regClose !== absent && !validCloseButton(regClose)) return fail(row + 'closeButton: ' + why);
      var regGranted = own(reg, 'defaultGranted');
      // Default grants belong only to implicit regions, as the server requires.
      var regType = consentType === absent ? own(input, 'consentType') : consentType;
      if (regGranted !== absent && !validCategoryList(regGranted)) return fail(row + 'defaultGranted: ' + why);
      if (regGranted !== absent && regType !== 'implicit_us' && regType !== 'implicit') return fail(row + 'defaultGranted works only in an implicit_us region');
      return true;
    });
  }
  // Validates one configuration without applying it. Anything invalid fails
  // closed: every optional category stays denied and the banner says so.
  // Rules for settings whose check gives no reason of its own.
  var rules = {
    name: 'must be plain text up to 120 bytes',
    privacyPolicyUrl: 'must be an https:// address without a user name or password, or empty',
    formspreeEndpoint: 'must be https://formspree.io/f/ followed by the form ID, or empty',
    grantUrl: 'must be an https:// address with no query or fragment, or empty',
    grantSiteKey: 'must be the gsk_ key GRANT issued (gsk_ and 40 lowercase hex digits), or empty',
    categories: 'must be 1 to 10 different lowercase names (a-z, 0-9, - and _) and include analytics; none and gpc are reserved',
    respectGpc: 'must be true or false',
    consentLifetimeDays: 'must be a whole number from 1 to 365',
    revision: 'must be plain text up to 64 bytes',
    storageKey: 'must be plain text up to 191 bytes',
    aggregateNamespace: 'must be plain text up to 120 bytes',
    layout: 'must be card or bar',
    doNotSellLink: 'must be true or false',
    termsAcceptance: 'must be false, or an object with categories (a list of category names) and sendToProvider (true or false)',
    defaultRegion: 'must be up to 32 of a-z, 0-9, - and _',
    gtmWaitMs: 'must be a whole number from 0 to 30000'
  };
  function parse(source) {
    var priorValid = validConfig, priorInput = input;
    var problems = [];
    var warnings = [];
    function problem(text) { validConfig = false; problems.push(text); }
    validConfig = true;
    input = source === absent || source === undefined ? {} : source;
    if (!record(input)) { problem('the settings must be an object'); input = {}; }
    try {
      Object.getOwnPropertyNames(input).forEach(function (key) {
        if (keys.indexOf(key) === -1) problem('"' + key.slice(0, 40) + '" is not a setting');
        else if (own(input, key) === absent) problem(key + ' must be a plain value, not a getter');
      });
    } catch (error) { problem('the settings could not be read'); }
    function option(key, fallback, check) {
      var value = own(input, key);
      if (value === absent) return fallback;
      why = '';
      if (!check(value)) { problem(key + ': ' + (why || rules[key] || 'is not valid')); return fallback; }
      return value;
    }
    var parsed = {
      name: option('name', 'Privacy choices', function (value) { return boundedText(value, 120, false); }),
      privacyPolicyUrl: option('privacyPolicyUrl', '', policyUrl),
      formspreeEndpoint: option('formspreeEndpoint', '', function (value) {
        return boundedText(value, 2048, true) && (value === '' || /^https:\/\/formspree\.io\/f\/[A-Za-z0-9]+$/.test(value));
      }),
      grantUrl: option('grantUrl', '', grantUrl),
      grantSiteKey: option('grantSiteKey', '', function (value) { return value === '' || (typeof value === 'string' && /^gsk_[0-9a-f]{40}$/.test(value)); }),
      categories: option('categories', ['analytics', 'functional', 'marketing'], function (value) {
        return Array.isArray(value) && value.length > 0 && value.length <= 10 && value.indexOf('analytics') !== -1
          && value.every(function (category, index) {
            return boundedText(category, 32, false) && /^[a-z][a-z0-9_-]{0,31}$/.test(category)
              && reserved.indexOf(category) === -1 && value.indexOf(category) === index;
          });
      }),
      respectGpc: option('respectGpc', true, function (value) { return typeof value === 'boolean'; }),
      consentLifetimeDays: option('consentLifetimeDays', 180, function (value) { return Number.isInteger(value) && value >= 1 && value <= 365; }),
      revision: option('revision', '1', function (value) { return boundedText(value, 64, false); }),
      storageKey: option('storageKey', 'check_consent_v1', function (value) { return boundedText(value, 191, false); }),
      aggregateNamespace: option('aggregateNamespace', 'Aggregate', function (value) { return boundedText(value, 120, false) && reserved.indexOf(value) === -1; }),
      text: option('text', {}, validText),
      // Colors are only the look: colors that fail are left out with a warning,
      // and the rest of the settings still apply.
      theme: (function () {
        var value = own(input, 'theme');
        if (value === absent) return {};
        why = '';
        if (validTheme(value)) return value;
        warnings.push('Left out the theme colors because ' + (why || 'they are not valid') + '; the banner uses its default colors.');
        return {};
      })(),
      buttons: option('buttons', {}, validButtons),
      layout: option('layout', 'card', function (value) { return value === 'card' || value === 'bar'; }),
      externalTags: option('externalTags', [], validExternalTags),
      regions: option('regions', [], validRegions),
      defaultRegion: option('defaultRegion', '', function (value) { return typeof value === 'string' && /^[a-z0-9_-]{0,32}$/.test(value); }),
      consentType: option('consentType', 'explicit_eu', validConsentType),
      closeButton: option('closeButton', '', validCloseButton),
      defaultGranted: option('defaultGranted', null, validCategoryList),
      gtmWaitMs: option('gtmWaitMs', 2000, function (value) { return Number.isInteger(value) && value >= 0 && value <= 30000; }),
      declaration: option('declaration', [], validDeclaration),
      trackers: option('trackers', [], validTrackers),
      doNotSellLink: option('doNotSellLink', false, function (value) { return typeof value === 'boolean'; }),
      termsAcceptance: option('termsAcceptance', false, validTermsAcceptance),
      // A tester's tool, so a mistake in it only leaves the check off.
      trackerCheck: own(input, 'trackerCheck') !== absent && record(own(input, 'trackerCheck')) ? own(input, 'trackerCheck') : null
    };
    // The request form sends to one provider: Formspree, or GRANT with both its
    // address and site key. Half a GRANT setting, or both providers, fails closed.
    if (!parsed.grantUrl !== !parsed.grantSiteKey) problem('grantUrl and grantSiteKey: set both or neither');
    if (parsed.formspreeEndpoint && parsed.grantUrl) problem('formspreeEndpoint and grantUrl: choose one request provider');
    parsed.grantUrl = parsed.grantUrl.replace(/\/+$/, '');
    // Terms acceptance allows analytics unless it names its categories, each one
    // the banner asks about. Sending the record needs a request provider.
    if (parsed.termsAcceptance !== false) {
      var terms = parsed.termsAcceptance;
      var termsCategories = own(terms, 'categories');
      parsed.termsAcceptance = {categories: termsCategories === absent ? ['analytics'] : termsCategories.slice(),
        sendToProvider: own(terms, 'sendToProvider') === true};
      parsed.termsAcceptance.categories.forEach(function (category) {
        if (parsed.categories.indexOf(category) === -1) problem('termsAcceptance: category ' + category + ' is not one of the categories (' + parsed.categories.join(', ') + ')');
      });
      if (parsed.termsAcceptance.sendToProvider && !parsed.formspreeEndpoint && !parsed.grantUrl) {
        problem('termsAcceptance: sendToProvider needs formspreeEndpoint, or grantUrl and grantSiteKey');
      }
    }
    // A tag waiting for a category the banner does not ask about could never run.
    parsed.externalTags.forEach(function (tag, index) {
      if (parsed.categories.indexOf(tag.category) === -1) problem('externalTags: row ' + (index + 1) + ': category ' + tag.category + ' is not one of the categories (' + parsed.categories.join(', ') + ')');
    });
    // A declared cookie belongs to a category the banner asks about, or necessary.
    parsed.declaration.forEach(function (row, index) {
      if (row.category !== 'necessary' && parsed.categories.indexOf(row.category) === -1) {
        problem('declaration: row ' + (index + 1) + ': category ' + row.category + ' is not necessary or one of the categories (' + parsed.categories.join(', ') + ')');
      }
    });
    parsed.trackers = parsed.trackers.map(resolveTracker);
    parsed.trackers.forEach(function (row, index) {
      if (row.category !== 'necessary' && parsed.categories.indexOf(row.category) === -1) {
        problem('trackers: row ' + (index + 1) + ': category ' + row.category + (row.vendorCategory ? ' (vendor ' + row.vendor + '’s default; set category on the row to use another)' : '')
          + ' is not necessary or one of the categories (' + parsed.categories.join(', ') + ')');
      }
      delete row.vendorCategory;
    });
    if (own(input, 'trackerCheck') !== absent && !parsed.trackerCheck) warnings.push('Ignored trackerCheck because it must be an object; the tracker check is off.');
    // Invalid settings deny everything, so no tag is listed or started.
    if (!validConfig) { parsed.externalTags = []; parsed.declaration = []; parsed.trackers = []; }
    parsed.name = parsed.name.trim();
    parsed.revision = parsed.revision.trim();
    parsed.categories = parsed.categories.slice();
    var result = {valid: validConfig, config: parsed, input: input, problems: problems, warnings: warnings};
    validConfig = priorValid; input = priorInput;
    return result;
  }
  // The configuration in use. adopt() replaces it whole, so a GTM config that
  // arrives after the banner started takes over in place.
  var config, requestProvider, regions, currentRegion, regionStorageKey, dismissKey, dismissed, reopenPosition;
  var choices = Object.create(null);
  function adopt(result) {
    validConfig = result.valid; input = result.input; config = result.config;
    requestProvider = !validConfig ? '' : config.formspreeEndpoint ? 'formspree' : config.grantUrl ? 'grant' : '';
    regions = [];
    (Array.isArray(config.regions) ? config.regions : []).forEach(function (r) {
      if (r && typeof r === 'object' && typeof r.id === 'string' && typeof r.name === 'string') regions.push(r);
    });
    regionStorageKey = config.storageKey + ':region';
    var savedRegionId = (function () {
      try { return window.localStorage.getItem(regionStorageKey); } catch (e) { return null; }
    })();
    currentRegion = (function () {
      if (regions.length === 0) return null;
      if (savedRegionId && getRegion(savedRegionId)) return getRegion(savedRegionId);
      var defId = typeof config.defaultRegion === 'string' ? config.defaultRegion : config.default_region;
      if (defId && getRegion(defId)) return getRegion(defId);
      for (var j = 0; j < regions.length; j++) {
        if (regions[j].default === true) return regions[j];
      }
      return regions[0];
    })();
    dismissKey = config.storageKey + ':dismissed';
    dismissed = (function () {
      try { return window.sessionStorage.getItem(dismissKey) === '1'; } catch (error) { return false; }
    })();
    reopenPosition = own(config.buttons, 'reopen') === absent ? 'bottom-left' : own(config.buttons, 'reopen');
    choices = Object.create(null);
    config.categories.forEach(function (category) { choices[category] = false; });
  }

  function getRegion(id) {
    for (var i = 0; i < regions.length; i++) {
      if (regions[i].id === id) return regions[i];
    }
    return null;
  }

  // implicit_us: a notice; default categories (analytics unless configured)
  // start granted. explicit_us and explicit_eu (the default): every optional
  // category starts denied. Older configurations used explicit and implicit.
  function consentType() {
    var value = currentRegion ? own(currentRegion, 'consentType') : absent;
    if (value === absent && currentRegion) value = own(currentRegion, 'consent_type');
    if (value === absent) value = config.consentType;
    if (value === 'implicit' || value === 'implicit_us') return 'implicit_us';
    return value === 'explicit_us' ? 'explicit_us' : 'explicit_eu';
  }
  // What the close button does: configured, or reject for explicit_eu and dismiss otherwise.
  function closeAction() {
    var value = currentRegion ? own(currentRegion, 'closeButton') : absent;
    if (value === absent) value = config.closeButton;
    if (closeButtons.indexOf(value) !== -1) return value;
    return consentType() === 'explicit_eu' ? 'reject' : 'dismiss';
  }
  // Categories granted before a choice: only in implicit_us, and none when a
  // respected Global Privacy Control signal is present.
  function defaultGrants() {
    if (!validConfig || consentType() !== 'implicit_us' || gpc()) return [];
    var value = currentRegion ? own(currentRegion, 'defaultGranted') : absent;
    if (value === absent) value = config.defaultGranted;
    if (value === null) value = ['analytics'];
    return value.filter(function (category) { return Object.prototype.hasOwnProperty.call(choices, category); });
  }
  function applyDefaultGrants() {
    config.categories.forEach(function (category) { choices[category] = false; });
    defaultGrants().forEach(function (category) { choices[category] = true; });
    enforceSignals();
  }
  // Closing without a choice hides the banner for this tab's session without
  // saving anything, so the default consent stays in effect and nothing identifies the visitor.
  // With settings that failed validation nothing can be saved, so any close or
  // reject hides the banner the same way; every optional category stays denied.
  function dismissedForSession() {
    return dismissed && (closeAction() === 'dismiss' || !validConfig);
  }
  function dismissForSession() {
    dismissed = true;
    try { window.sessionStorage.setItem(dismissKey, '1'); } catch (error) {}
  }

  function t(key) {
    var regText = currentRegion && own(currentRegion, 'text');
    var value = regText !== absent && regText ? own(regText, key) : absent;
    if (value === absent) {
      value = own(config.text, key);
    }
    var result = typeof value === 'string' ? value.trim()
      : Object.prototype.hasOwnProperty.call(defaultText, key) ? defaultText[key] : declarationText[key];
    if (key === 'title') result = result.split('{name}').join(config.name.trim());
    if (key === 'storageNotice') result = result.split('{days}').join(String(config.consentLifetimeDays));
    return result;
  }
  function details() {
    var regText = currentRegion && own(currentRegion, 'text');
    var value = regText !== absent && regText ? own(regText, 'details') : absent;
    if (value === absent || !Array.isArray(value)) {
      value = own(config.text, 'details');
    }
    return (value === absent ? defaultText.details : value).map(function (paragraph) { return paragraph.trim(); });
  }
  function tagNames(category) {
    return config.externalTags.filter(function (tag) { return tag.category === category; }).map(function (tag) { return tag.name.trim(); });
  }
  function tagCategory(id) {
    for (var i = 0; i < config.externalTags.length; i++) if (config.externalTags[i].id === id) return config.externalTags[i].category;
    return null;
  }
  function categoryLabel(category) {
    var value = own(own(config.text, 'categories'), category);
    if (typeof value === 'string') return value.trim();
    return own(defaultText.categories, category) !== absent ? defaultText.categories[category]
      : category.replace(/[-_]/g, ' ').replace(/^./, function (letter) { return letter.toUpperCase(); });
  }
  function currentShownButtons() {
    var regButtons = currentRegion && own(currentRegion, 'buttons');
    var show = regButtons !== absent && regButtons ? own(regButtons, 'show') : absent;
    if (show !== absent && Array.isArray(show)) return show.slice();
    return own(config.buttons, 'show') === absent ? buttonNames.slice() : own(config.buttons, 'show').slice();
  }
  var visitorOptOut = false;
  var chosen = false;
  var storageAvailable = true;
  var savedAt = 0;
  var expiryTimer = null;
  var subscribers = [];
  var root, banner, closeButton, dialog, opener, heading, status, preferences, requests, requestKind, optOutControl, gpcNotice;
  var trackers, trackerBody, trackerHeadings = {};
  var california, californiaCategories, californiaState, californiaLabel, californiaNote, californiaButton, viewTitles = {};
  var checkboxes = Object.create(null);
  var pendingOpen = null;
  var priorFocus, viewOpener = null;
  var openPanel = false;

  function gpc() {
    try { return config.respectGpc && window.navigator.globalPrivacyControl === true; }
    catch (error) { return false; }
  }
  function enforceSignals() {
    if ((visitorOptOut || gpc()) && Object.prototype.hasOwnProperty.call(choices, 'marketing')) choices.marketing = false;
  }
  function snapshot() {
    var result = {};
    var signal = gpc();
    config.categories.forEach(function (category) {
      result[category] = validConfig && choices[category] === true && !(category === 'marketing' && (signal || visitorOptOut));
    });
    result.doNotSell = visitorOptOut || signal;
    result.gpc = signal;
    return result;
  }
  function deny() {
    if (expiryTimer !== null) window.clearTimeout(expiryTimer);
    expiryTimer = null;
    config.categories.forEach(function (category) { choices[category] = false; });
    visitorOptOut = false;
    chosen = false;
    savedAt = 0;
  }
  function scheduleExpiry() {
    if (expiryTimer !== null) window.clearTimeout(expiryTimer);
    expiryTimer = null;
    if (savedAt <= 0) return;
    var remaining = Math.max(1, savedAt + config.consentLifetimeDays * 86400000 - Date.now());
    // Browser timers are signed 32-bit milliseconds; long lifetimes rearm.
    expiryTimer = window.setTimeout(function () {
      expiryTimer = null;
      getState();
      if (savedAt > 0) scheduleExpiry();
    }, Math.min(remaining, 2147483647));
  }
  function getState() {
    if (savedAt > 0 && Date.now() - savedAt >= config.consentLifetimeDays * 86400000) {
      deny(); notify('expired'); renderState();
    }
    return snapshot();
  }
  // reason says why the state may have changed; it is passed on with
  // check_consent_update: choice, other_tab, region, config, expired or browser_signal.
  function notify(reason) {
    enforceSignals();
    if (trackerCheck && started) trackerCheck.consent();
    subscribers.slice().forEach(function (callback) { try { callback(snapshot()); } catch (error) {} });
    window.dispatchEvent(new CustomEvent('privacy_update', {detail: snapshot()}));
    pushDataLayer(reason || 'choice');
    activateTags();
  }
  // A tag manager that already keeps a dataLayer (Google Tag Manager, for one)
  // hears the consent state; none is created when the page has none.
  //   check_consent_ready: once per page load, the first time the banner knows
  //     the state and finds a dataLayer. Safe as a page view trigger.
  //   check_consent_update: after that, each time the state changes, with the
  //     previous state and, per category, newly_granted: true only the first
  //     time this page that category goes from denied to granted.
  // One random ID per page load, sent with both events so duplicate page views
  // can be found later. It is never stored, is new on every load and identifies
  // no visitor or device.
  var pageViewId = (function () {
    var bytes = [];
    try {
      var source = window.crypto;
      if (source && typeof source.getRandomValues === 'function') bytes = Array.prototype.slice.call(source.getRandomValues(new Uint8Array(16)));
    } catch (error) { bytes = []; }
    if (bytes.length !== 16) { bytes = []; for (var i = 0; i < 16; i++) bytes.push(Math.floor(Math.random() * 256)); }
    return bytes.map(function (value) { return (value < 16 ? '0' : '') + value.toString(16); }).join('');
  })();
  var readyPushed = false;
  var checkPushed = null;
  var everGranted = Object.create(null);
  function consentModeOf(state) {
    var ads = state.marketing === true && state.doNotSell !== true && state.gpc !== true;
    var functional = state.functional === true;
    function granted(value) { return value ? 'granted' : 'denied'; }
    // The same mapping as the GTM template's Consent Mode updates.
    return {
      analytics_storage: granted(state.analytics === true),
      ad_storage: granted(ads), ad_user_data: granted(ads), ad_personalization: granted(ads),
      functionality_storage: granted(functional), personalization_storage: granted(functional),
      security_storage: 'granted'
    };
  }
  function pushDataLayer(reason) {
    if (!started) return;
    var layer = own(window, 'dataLayer');
    if (!Array.isArray(layer)) return;
    var current = snapshot();
    var serialized = JSON.stringify(current);
    if (!readyPushed) {
      readyPushed = true;
      checkPushed = serialized;
      config.categories.forEach(function (category) { if (current[category] === true) everGranted[category] = true; });
      try {
        layer.push({event: 'check_consent_ready', check_consent: current, check_consent_mode: consentModeOf(current),
          check_consent_page_view_id: pageViewId});
      } catch (error) {}
    } else if (serialized !== checkPushed) {
      var previous = JSON.parse(checkPushed);
      checkPushed = serialized;
      var newlyGranted = {};
      config.categories.forEach(function (category) {
        newlyGranted[category] = current[category] === true && everGranted[category] !== true;
        if (current[category] === true) everGranted[category] = true;
      });
      try {
        layer.push({
          event: 'check_consent_update', check_consent: current, check_consent_previous: previous,
          check_consent_newly_granted: newlyGranted, check_consent_reason: reason, check_consent_mode: consentModeOf(current),
          check_consent_page_view_id: pageViewId
        });
      } catch (error) {}
    }
  }
  // A dataLayer made after the banner started (GTM's snippet placed after the
  // banner's script) still gets check_consent_ready once, when the page is
  // parsed or loaded.
  function deliverReady() { if (started && !readyPushed) pushDataLayer('choice'); }
  window.addEventListener('load', deliverReady);
  // Start the website's waiting tags whose category is allowed, one at a time in
  // page order: a script with src and no async attribute loads before the next
  // starts. Only listed tag IDs run, and only after an explicit grant (or an
  // implicit_us default grant). Withdrawal cannot stop a tag that already ran.
  var pendingTags = [];
  var tagRunning = false;
  function activateTags() {
    var found;
    try { found = document.querySelectorAll('script[type="text/plain"][data-consent-tag]'); } catch (error) { return; }
    var granted = snapshot();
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
    if (!parent || snapshot()[entry.category] !== true) { runNextTag(); return; }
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
  function readSaved(raw) {
    try {
      var saved = JSON.parse(raw);
      var timestamp = own(saved, 'savedAt');
      var selected = own(saved, 'choices');
      var optOut = own(saved, 'doNotSell');
      if (!record(saved) || own(saved, 'revision') !== config.revision
        || !Number.isSafeInteger(timestamp) || timestamp <= 0 || timestamp > Date.now()
        || Date.now() - timestamp >= config.consentLifetimeDays * 86400000
        || !record(selected) || typeof optOut !== 'boolean'
        || !config.categories.every(function (category) { return typeof own(selected, category) === 'boolean'; })) return null;
      return {choices: selected, doNotSell: optOut, savedAt: timestamp};
    } catch (error) { return null; }
  }
  function restore(raw) {
    deny();
    var saved = validConfig ? readSaved(raw) : null;
    if (!saved) {
      applyDefaultGrants();
      return;
    }
    try {
      // Probe writability without rewriting a possibly stale preference record.
      window.localStorage.setItem(config.storageKey + ':probe', '1');
      window.localStorage.removeItem(config.storageKey + ':probe');
    } catch (error) { storageAvailable = false; return; }
    config.categories.forEach(function (category) { choices[category] = own(saved.choices, category) === true; });
    visitorOptOut = saved.doNotSell;
    savedAt = saved.savedAt;
    chosen = true;
    enforceSignals();
    scheduleExpiry();
  }
  // Choices saved under the old default key (micro_consent_v2, before the CHECK
  // rename) are not carried over, so the visitor chooses again. The old records
  // are removed so they don't linger. A site that sets its own storageKey keeps
  // whatever it stored.
  var legacyKeyPrefix = 'micro_consent_v2';
  var keyPrefix = 'check_consent_v1';
  function removeLegacyRecords() {
    var key = config.storageKey;
    if (key.slice(0, keyPrefix.length) !== keyPrefix) return;
    var old = legacyKeyPrefix + key.slice(keyPrefix.length);
    function remove(area, name) {
      // Reading window.localStorage itself can throw when storage is blocked.
      try { var store = window[area]; if (store.getItem(name) !== null) store.removeItem(name); } catch (error) {}
    }
    remove('localStorage', old);
    remove('localStorage', old + ':region');
    remove('sessionStorage', old + ':dismissed');
  }
  function restoreSaved() {
    storageAvailable = true;
    if (!validConfig) return;
    removeLegacyRecords();
    try { restore(window.localStorage.getItem(config.storageKey)); }
    catch (error) { storageAvailable = false; deny(); }
  }
  function canFocus(node) {
    return !!node && typeof node.focus === 'function' && node !== document.body && node.isConnected !== false
      && !node.hidden && !(typeof node.closest === 'function' && node.closest('[hidden]'));
  }
  function closePanel() {
    if (!dialog || !openPanel) return;
    openPanel = false;
    if (typeof dialog.close === 'function' && dialog.open) dialog.close();
    dialog.hidden = true;
    dialog.removeAttribute('open');
    opener.setAttribute('aria-expanded', 'false');
    // A choice can hide what had focus before, such as a link in the banner.
    if (canFocus(priorFocus)) priorFocus.focus();
    else if (canFocus(opener)) opener.focus();
    else if (!banner.hidden) bannerTitle.focus();
    // A GTM config that arrived while the dialog was open takes over now.
    if (pendingSwitch) { var next = pendingSwitch; pendingSwitch = null; switchTo(next); }
  }
  function renderState() {
    if (!root) return;
    var state = snapshot();
    banner.hidden = chosen || dismissedForSession();
    // As in Aggregate's built-in banner, the reopen button shows only once the banner is closed.
    opener.hidden = reopenPosition === 'hidden' || !banner.hidden;
    config.categories.forEach(function (category) {
      checkboxes[category].checked = state[category];
      checkboxes[category].disabled = !validConfig || (category === 'marketing' && state.doNotSell);
    });
    optOutControl.checked = state.doNotSell;
    optOutControl.disabled = !validConfig || state.gpc;
    gpcNotice.hidden = !state.gpc;
    renderTrackers(); renderCalifornia();
  }
  function setConsent(value) { choose(value, false); }
  // stay: the choice was made in a view that shows its result, so it stays open.
  function choose(value, stay) {
    if (!started) { log('warn', 'Ignored a choice made before the settings arrived.'); return; }
    config.categories.forEach(function (category) { choices[category] = validConfig && own(value, category) === true; });
    var optOut = own(value, 'doNotSell');
    if (typeof optOut === 'boolean') visitorOptOut = optOut;
    enforceSignals();
    chosen = validConfig;
    savedAt = validConfig ? Date.now() : 0;
    if (!validConfig) dismissForSession();
    scheduleExpiry();
    // Withdrawal reaches connected tools before storage or rendering can fail.
    notify();
    if (validConfig) {
      try {
        window.localStorage.setItem(config.storageKey, JSON.stringify({revision: config.revision, savedAt: savedAt, choices: choices, doNotSell: visitorOptOut}));
        storageAvailable = true;
      } catch (error) {
        storageAvailable = false;
        try { window.localStorage.removeItem(config.storageKey); } catch (ignored) {}
      }
    }
    renderState();
    if (stay) return;
    closePanel();
    if (status) status.textContent = validConfig
      ? t('statusApplied') + (storageAvailable ? '' : ' ' + t('statusNotSaved'))
      : 'Privacy controls are misconfigured. Optional categories remain denied.';
  }
  // Terms acceptance. The website calls recordTermsAcceptance once a signed-in
  // visitor has accepted its terms. The banner allows termsAcceptance's
  // categories (or those named, within them), saves the choice as any choice is
  // saved, keeps a receipt in this browser, sends Aggregate a terms_accepted
  // event without identifiers when its tracker is on the page and, with
  // sendToProvider, sends the acceptance to Formspree or GRANT. Global Privacy
  // Control and the visitor's own opt-out keep marketing off, as they do for any
  // choice. The same terms version is recorded once per browser: a later call
  // returns the first receipt and changes nothing, so later choices stand.
  function termsKey() { return config.storageKey + ':terms'; }
  function termsReceipt() {
    try {
      var saved = JSON.parse(window.localStorage.getItem(termsKey()));
      return record(saved) && typeof own(saved, 'termsVersion') === 'string' && typeof own(saved, 'receiptId') === 'string' ? saved : null;
    } catch (error) { return null; }
  }
  function receiptId() {
    try {
      var bytes = window.crypto.getRandomValues(new Uint8Array(16));
      return Array.prototype.map.call(bytes, function (value) { return (value < 16 ? '0' : '') + value.toString(16); }).join('');
    } catch (error) { return null; }
  }
  function termsToAggregate(receipt) {
    var event = {eventName: 'terms_accepted', anonymous: true,
      customData: {terms_version: receipt.termsVersion, terms_categories: receipt.categories.join(',')}};
    var namespace = config.aggregateNamespace;
    function send() {
      var tracker = own(window, namespace);
      if (tracker === absent || !tracker || typeof tracker.emit !== 'function') return false;
      try { return tracker.emit(event) === true; } catch (error) { return false; }
    }
    if (send()) return 'sent';
    if (document.readyState === 'complete') return 'unavailable';
    window.addEventListener('load', function () { send(); });
    return 'queued';
  }
  // Formspree gets the acceptance as form fields, GRANT as JSON to its consent
  // records intake. Neither gets anything without an email address.
  function termsToProvider(receipt, email) {
    if (!config.termsAcceptance.sendToProvider || !requestProvider) return Promise.resolve('off');
    if (!email) return Promise.resolve('no_email');
    if (typeof window.fetch !== 'function') return Promise.resolve('failed');
    var submission;
    try {
      if (requestProvider === 'grant') {
        submission = window.fetch(config.grantUrl + '/intake/consent-records', {
          method: 'POST', mode: 'cors', credentials: 'omit', cache: 'no-store', referrerPolicy: 'strict-origin',
          headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({site_key: config.grantSiteKey, kind: 'terms_accepted', email: email,
            terms_version: receipt.termsVersion, categories: receipt.categories,
            receipt_id: receipt.receiptId, accepted_at: receipt.acceptedAt})
        });
      } else {
        var data = new FormData();
        data.append('_subject', config.name + ': terms accepted');
        data.append('request_type', 'terms_accepted');
        data.append('email', email);
        data.append('terms_version', receipt.termsVersion);
        data.append('categories', receipt.categories.join(', '));
        data.append('receipt_id', receipt.receiptId);
        data.append('accepted_at', receipt.acceptedAt);
        submission = window.fetch(config.formspreeEndpoint, {
          method: 'POST', body: data, headers: {'Accept': 'application/json'}, credentials: 'omit', referrerPolicy: 'no-referrer'
        });
      }
    } catch (error) { return Promise.resolve('failed'); }
    return Promise.resolve(submission).then(function (response) {
      return response && response.status >= 200 && response.status < 300 ? 'sent' : 'failed';
    }, function () { return 'failed'; });
  }
  function recordTermsAcceptance(options) {
    if (!started) return Promise.reject(new Error('CHECK by Subschema has not received its settings yet.'));
    if (!validConfig || config.termsAcceptance === false) return Promise.reject(new Error('Terms acceptance is not turned on for this website.'));
    var version = own(options, 'termsVersion');
    if (typeof version !== 'string' || !/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/.test(version)) {
      return Promise.reject(new TypeError('termsVersion must be 1-64 letters, digits, dots, colons, underscores or hyphens.'));
    }
    var email = own(options, 'email');
    if (email === absent || email === null || email === '') email = null;
    else if (typeof email !== 'string' || email.length > 254 || !/^[^\s@]+@[^\s@]+$/.test(email)) {
      return Promise.reject(new TypeError('email must be an email address.'));
    }
    var allowed = config.termsAcceptance.categories;
    var named = own(options, 'categories');
    if (named !== absent && (!Array.isArray(named) || named.some(function (category) { return allowed.indexOf(category) === -1; }))) {
      return Promise.reject(new TypeError('categories must name only categories that accepting the terms allows: ' + allowed.join(', ') + '.'));
    }
    var requested = named === absent ? allowed.slice() : allowed.filter(function (category) { return named.indexOf(category) !== -1; });
    var previous = termsReceipt();
    if (previous && previous.termsVersion === version) {
      var repeat = JSON.parse(JSON.stringify(previous));
      repeat.repeated = true;
      return Promise.resolve(repeat);
    }
    var id = receiptId();
    if (!id) return Promise.reject(new Error('This browser cannot make a random receipt ID.'));
    var values = {doNotSell: visitorOptOut};
    config.categories.forEach(function (category) { values[category] = choices[category] === true || requested.indexOf(category) !== -1; });
    setConsent(values);
    var after = snapshot();
    var receipt = {
      receiptId: id, termsVersion: version, acceptedAt: new Date().toISOString(),
      categories: requested.filter(function (category) { return after[category] === true; }),
      withheld: requested.filter(function (category) { return after[category] !== true; })
    };
    try { window.localStorage.setItem(termsKey(), JSON.stringify(receipt)); } catch (error) {}
    var sent = {aggregate: termsToAggregate(receipt)};
    return termsToProvider(receipt, email).then(function (provider) {
      sent.provider = provider;
      receipt.sent = sent;
      try { window.localStorage.setItem(termsKey(), JSON.stringify(receipt)); } catch (error) {}
      try { document.dispatchEvent(new CustomEvent('subschema-check:terms-accepted', {detail: JSON.parse(JSON.stringify(receipt))})); } catch (error) {}
      return receipt;
    });
  }
  // The dialog's views: the preferences, and in their place until Back, the
  // privacy request form when a provider is set, the tracker list when anything
  // is listed and the California view when doNotSellLink is on. Each opens from
  // a link in the footer, as in Aggregate's built-in banner. true is the older
  // way to ask for the request form.
  function panelName(value) {
    if (value === true) return 'requests';
    return value === 'requests' || value === 'trackers' || value === 'california' ? value : 'preferences';
  }
  function viewList() {
    return [['preferences', preferences, heading], ['requests', requests, viewTitles.requests],
      ['trackers', trackers, viewTitles.trackers], ['california', california, viewTitles.california]]
      .filter(function (entry) { return !!entry[1]; });
  }
  function selectPanel(which) {
    var name = panelName(which);
    var list = viewList();
    if (!list.some(function (entry) { return entry[0] === name; })) name = 'preferences';
    list.forEach(function (entry) {
      entry[1].hidden = entry[0] !== name;
      if (entry[0] === name) dialog.setAttribute('aria-labelledby', entry[2].id);
    });
    heading.hidden = name !== 'preferences';
    dialog.className = 'mc-dialog' + (name === 'preferences' ? '' : ' mc-dialog--view');
    if (name === 'trackers') renderTrackers();
    if (name === 'california') { renderCalifornia(); dialog.setAttribute('aria-describedby', 'mc-california-state'); }
    else dialog.removeAttribute('aria-describedby');
    return name;
  }
  // category, with the tracker list, moves focus to that category's group.
  function open(which, category) {
    if (!dialog) { pendingOpen = {panel: which, category: category}; return; }
    getState(); renderState();
    var active = document.activeElement;
    if (!openPanel) { priorFocus = active; viewOpener = null; }
    else if (!preferences.hidden) viewOpener = active;
    var name = selectPanel(which);
    openPanel = true;
    dialog.hidden = false;
    if (typeof dialog.showModal === 'function') { if (!dialog.open) dialog.showModal(); }
    else dialog.setAttribute('open', '');
    opener.setAttribute('aria-expanded', 'true');
    var group = name === 'trackers' && typeof category === 'string' && Object.prototype.hasOwnProperty.call(trackerHeadings, category)
      ? trackerHeadings[category] : null;
    if (group) {
      group.focus();
      if (typeof group.scrollIntoView === 'function') try { group.scrollIntoView({block: 'start'}); } catch (error) {}
    } else {
      dialog.scrollTop = 0;
      (name === 'preferences' ? heading : viewTitles[name]).focus();
    }
  }
  // Back from a view: to the preferences, on the link that opened the view.
  function back() {
    var link = viewOpener;
    open(false);
    if (canFocus(link)) link.focus();
  }
  function openTrackerList(category) { open('trackers', category); }
  // The request form with a request type chosen, as the California view's link opens it.
  function openRequest(kind) {
    if (requestKind && typeof kind === 'string') requestKind.value = kind;
    open('requests');
  }
  var bannerTitle, bannerDescription, regionSelects = [];
  var bannerButtons = {};

  function dismiss() {
    var action = closeAction();
    if (action === 'reject') {
      setConsent({});
      if (banner.hidden && !opener.hidden) opener.focus();
      return;
    }
    if (action !== 'dismiss') return;
    dismissForSession();
    renderState();
    if (!opener.hidden) opener.focus();
  }
  function labelCloseButton() {
    if (!closeButton) return;
    var action = closeAction();
    closeButton.hidden = action === 'hidden';
    var label = t(action === 'reject' ? 'dismissReject' : 'dismiss');
    closeButton.setAttribute('aria-label', label);
    closeButton.title = label;
  }

  function updateUiText() {
    labelCloseButton();
    if (bannerTitle) bannerTitle.textContent = t('title');
    if (bannerDescription) bannerDescription.textContent = t('description');
    if (bannerButtons.reject) bannerButtons.reject.textContent = t('reject');
    if (bannerButtons.accept) bannerButtons.accept.textContent = t('accept');
    if (bannerButtons.manage) bannerButtons.manage.textContent = t('manage');
    if (opener) opener.textContent = t('reopen');
    if (heading) heading.textContent = t('title');
    regionSelects.forEach(function (select) { if (currentRegion) select.value = currentRegion.id; });
  }

  function setRegion(id) {
    if (!started) return;
    var reg = getRegion(id);
    if (!reg) return;
    currentRegion = reg;
    try { window.localStorage.setItem(regionStorageKey, id); } catch (e) {}
    if (!chosen && savedAt === 0) {
      applyDefaultGrants();
      notify('region');
      renderState();
    }
    updateUiText();
  }

  function subscribe(callback) {
    if (typeof callback !== 'function') return function () {};
    subscribers.push(callback);
    return function () { subscribers = subscribers.filter(function (entry) { return entry !== callback; }); };
  }
  var api = {
    getState: getState,
    setConsent: setConsent,
    getRegion: function () { return currentRegion ? currentRegion.id : null; },
    setRegion: setRegion,
    subscribe: subscribe,
    open: function () { open(false); },
    openRequests: function () { open(true); },
    openPrivacyRequest: function () { open('requests'); },
    openTrackerList: function (category) { openTrackerList(category); },
    openDoNotSell: function () { if (config && config.doNotSellLink) open('california'); },
    recordTermsAcceptance: recordTermsAcceptance,
    getTermsReceipt: function () { return started && validConfig && config.termsAcceptance !== false ? termsReceipt() : null; }
  };
  // CHECK by Subschema's API. MicroConsent is its older name, kept so existing
  // pages and the bridges keep working.
  window.SubschemaCheck = api;
  window.MicroConsent = api;
  window.addEventListener('storage', function (event) {
    if (!started) return;
    if (event.key === regionStorageKey && event.newValue) {
      setRegion(event.newValue);
      return;
    }
    if (event.key !== config.storageKey && event.key !== null) return;
    // Storage events may be delivered after a newer choice. Read the latest
    // shared value, never rewrite an old event payload or resurrect its grant.
    try { restore(window.localStorage.getItem(config.storageKey)); }
    catch (error) { storageAvailable = false; deny(); }
    notify('other_tab'); renderState();
    if (status) status.textContent = t('statusOtherTab');
  });
  window.addEventListener('focus', function () { if (!started) return; getState(); enforceSignals(); notify('browser_signal'); renderState(); });

  // A website's own links open the tracker list or the request form without a
  // script of their own, as in Aggregate's built-in banner: any element with the
  // hook's attribute (on the tracker list, its value may name a category), a
  // link whose address is just the hook's fragment, and a page address ending
  // in that fragment, on load and when it changes. A hook whose tab is off
  // leaves the link to do what it would without this script.
  var viewHooks = [
    {panel: 'trackers', attribute: 'data-subschema-check-tracker-list', hash: '#subschema-check-tracker-list'},
    {panel: 'requests', attribute: 'data-subschema-check-privacy-request', hash: '#subschema-check-privacy-request'},
    {panel: 'california', attribute: 'data-subschema-check-do-not-sell', hash: '#subschema-check-do-not-sell'}
  ];
  function hookAvailable(hook) {
    if (hook.panel === 'trackers') return hasTrackerList();
    return hook.panel === 'california' ? config.doNotSellLink === true : !!requestProvider;
  }
  document.addEventListener('click', function (event) {
    if (!started) return;
    viewHooks.forEach(function (hook) {
      var node = null;
      try {
        var clicked = event && event.target;
        if (clicked && typeof clicked.closest === 'function') node = clicked.closest('[' + hook.attribute + '], a[href="' + hook.hash + '"]');
      } catch (error) { node = null; }
      if (!node || !hookAvailable(hook)) return;
      if (typeof event.preventDefault === 'function') event.preventDefault();
      var category = null;
      try { category = node.getAttribute(hook.attribute); } catch (error) {}
      open(hook.panel, category || undefined);
    });
  });
  function openFromHash() {
    if (!started) return;
    var hash = '';
    try { hash = String(window.location.hash || ''); } catch (error) { return; }
    viewHooks.forEach(function (hook) { if (hash === hook.hash && hookAvailable(hook)) open(hook.panel); });
  }
  window.addEventListener('hashchange', openFromHash);

  function element(tag, text, className) {
    var node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
  }
  function button(label, action) {
    var node = element('button', label, 'mc-button');
    node.type = 'button'; node.addEventListener('click', action);
    return node;
  }
  // A button that reads as a link: it opens a view of the dialog, not a choice.
  function linkButton(label, controls, action) {
    var node = element('button', label, 'mc-link'); node.type = 'button';
    node.setAttribute('aria-controls', controls); node.addEventListener('click', action);
    return node;
  }
  // The privacy notice link and the openers of the request form, the tracker
  // list and the California view sit in a quieter row under the choice buttons,
  // in the banner and under the preferences, as in Aggregate's built-in banner,
  // so the choices lead.
  function footerLinks(parent, withOpeners) {
    var row = element('div', null, 'mc-links');
    if (config.privacyPolicyUrl) {
      var link = element('a', t('privacyLink'));
      link.href = config.privacyPolicyUrl; link.referrerPolicy = 'no-referrer'; row.appendChild(link);
    }
    if (withOpeners && requestProvider) row.appendChild(linkButton(t('requestLink'), 'mc-dialog', function () { open('requests'); }));
    if (withOpeners && hasTrackerList()) row.appendChild(linkButton(t('trackerListLink'), 'mc-dialog', function () { openTrackerList(); }));
    if (withOpeners && config.doNotSellLink) row.appendChild(linkButton(t('doNotSellLink'), 'mc-dialog', function () { open('california'); }));
    if (row.children.length) parent.appendChild(row);
  }
  // A region choice, so a visitor can correct a location guess. The detected or
  // default region comes preselected; only a visitor's own pick is saved.
  function regionPicker(parent, id) {
    if (regions.length < 2) return;
    var row = element('div', null, 'mc-region');
    var label = element('label', t('regionLabel'), 'mc-region-label'); label.setAttribute('for', id);
    var select = element('select', null, 'mc-region-select'); select.id = id;
    regions.forEach(function (r) {
      var option = element('option', r.name);
      option.value = r.id;
      if (currentRegion && currentRegion.id === r.id) option.selected = true;
      select.appendChild(option);
    });
    select.addEventListener('change', function (event) {
      setRegion((event && event.target && event.target.value) || (this && this.value) || select.value);
    });
    regionSelects.push(select);
    row.appendChild(label); row.appendChild(select); parent.appendChild(row);
  }
  function accept() {
    var selected = {};
    config.categories.forEach(function (category) { selected[category] = true; });
    setConsent(selected);
  }
  // The banner shows the configured buttons; the preferences dialog replaces
  // manage with save. Every action button shares one style.
  function actions(parent, withSave) {
    var row = element('div', null, 'mc-actions');
    var list = currentShownButtons().map(function (name) { return withSave && name === 'manage' ? 'save' : name; });
    if (withSave && list.indexOf('save') === -1) list.push('save');
    list.forEach(function (name) {
      var node;
      if (name === 'reject') {
        node = button(t('reject'), function () { setConsent({}); });
        if (!withSave) bannerButtons.reject = node;
      } else if (name === 'manage') {
        node = button(t('manage'), function () { open(false); });
        if (!withSave) bannerButtons.manage = node;
      } else if (name === 'accept') {
        node = button(t('accept'), accept); node.disabled = !validConfig;
        if (!withSave) bannerButtons.accept = node;
      }
      else {
        node = button(t('save'), function () {
          var selected = {};
          config.categories.forEach(function (category) { selected[category] = checkboxes[category].checked === true; });
          selected.doNotSell = optOutControl.checked === true;
          setConsent(selected);
        });
        node.disabled = !validConfig;
      }
      row.appendChild(node);
    });
    parent.appendChild(row);
  }
  // The request form's wording for the configured provider. GRANT has its own
  // disclosure, sending and sent lines, so Formspree's name never shows for it.
  var grantText = {requestDisclosure: 'requestGrantDisclosure', requestSending: 'requestGrantSending', requestSent: 'requestGrantSent'};
  function requestText(key) {
    return t(requestProvider === 'grant' && own(grantText, key) !== absent ? grantText[key] : key);
  }
  // GRANT's intake: a JSON body with the public site key, sent without cookies
  // and with only this website's origin as referrer. opt-out is GRANT's opt_out.
  function grantRequest(fields) {
    return {
      method: 'POST', mode: 'cors', credentials: 'omit', cache: 'no-store', referrerPolicy: 'strict-origin',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({site_key: config.grantSiteKey, kind: fields.kind === 'opt-out' ? 'opt_out' : fields.kind,
        email: fields.email, name: '', details: fields.details, website: fields.website})
    };
  }
  function requestForm(parent) {
    var disclosure = element('p', requestText('requestDisclosure'));
    disclosure.id = 'mc-request-disclosure'; parent.appendChild(disclosure);
    var form = element('form');
    form.id = 'mc-request-form'; form.method = 'post';
    if (requestProvider === 'formspree') form.action = config.formspreeEndpoint;
    form.setAttribute('aria-describedby', disclosure.id);
    function field(tag, name, text) {
      var row = element('div', null, 'mc-field');
      var label = element('label', text); label.htmlFor = 'mc-request-' + name;
      var control = element(tag); control.id = label.htmlFor; control.name = name;
      row.appendChild(label); row.appendChild(control); form.appendChild(row);
      return control;
    }
    var email = field('input', 'email', t('requestEmail'));
    email.type = 'email'; email.required = true; email.maxLength = 254; email.autocomplete = 'email';
    var type = field('select', 'request_type', t('requestType')); requestKind = type;
    [['access', t('requestAccess')], ['delete', t('requestDelete')], ['correct', t('requestCorrect')], ['opt-out', t('requestOptOut')]].forEach(function (entry) {
      var option = element('option', entry[1]); option.value = entry[0]; type.appendChild(option);
    });
    type.value = 'access';
    var message = field('textarea', 'message', t('requestMessage'));
    message.maxLength = 2000; message.rows = 3;
    // GRANT drops a request whose website field is filled: people never see
    // it or reach it with the keyboard, so only form-filling bots fill it.
    var trap = null;
    if (requestProvider === 'grant') {
      var trapRow = element('div', null, 'mc-request-trap'); trapRow.setAttribute('aria-hidden', 'true');
      var trapLabel = element('label', 'Website'); trapLabel.htmlFor = 'mc-request-website';
      trap = element('input'); trap.id = trapLabel.htmlFor; trap.name = 'website'; trap.type = 'text';
      trap.tabIndex = -1; trap.autocomplete = 'off';
      trapRow.appendChild(trapLabel); trapRow.appendChild(trap); form.appendChild(trapRow);
    }
    var submit = element('button', t('requestSubmit'), 'mc-button'); submit.type = 'submit'; form.appendChild(submit);
    var feedback = element('p', '', 'mc-request-status'); feedback.id = 'mc-request-status';
    feedback.setAttribute('role', 'status'); feedback.setAttribute('aria-live', 'polite'); form.appendChild(feedback);
    var pending = false;
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (pending) return;
      [email, message].forEach(function (input) { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); });
      var address = typeof email.value === 'string' ? email.value.trim() : '';
      var kind = type.value;
      var text = typeof message.value === 'string' ? message.value.trim() : '';
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(address) || address.length > 254
        || ['access', 'delete', 'correct', 'opt-out'].indexOf(kind) === -1 || text.length > 2000
        || /[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f-\u009f]/.test(text)) {
        // The message names what to fix; focus goes to the field, which it describes.
        var wrong = text.length > 2000 || /[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f-\u009f]/.test(text) ? message : email;
        feedback.textContent = t('requestInvalid');
        wrong.setAttribute('aria-invalid', 'true'); wrong.setAttribute('aria-describedby', feedback.id); wrong.focus();
        return;
      }
      if (!requestProvider || typeof window.fetch !== 'function') {
        feedback.textContent = t('requestUnavailable'); return;
      }
      var grant = requestProvider === 'grant';
      var data = grant ? null : new FormData();
      if (data) { data.append('email', address); data.append('request_type', kind); data.append('message', text); }
      pending = true; submit.disabled = true; feedback.textContent = requestText('requestSending');
      function failed() { feedback.textContent = t('requestFailed'); }
      function sent() {
        email.value = ''; message.value = ''; if (trap) trap.value = '';
        feedback.textContent = requestText('requestSent');
      }
      // GRANT answers 202 once it has emailed the confirmation link, and 422
      // with its own explanation, shown as plain text. Anything else failed.
      function grantAnswer(response) {
        if (response && response.status === 202) { sent(); return; }
        if (!response || response.status !== 422 || typeof response.json !== 'function') { failed(); return; }
        return Promise.resolve().then(function () { return response.json(); }).then(function (body) {
          var error = own(body, 'error');
          if (typeof error === 'string' && error.trim() !== '') feedback.textContent = error.trim().slice(0, 1000);
          else failed();
        }, failed);
      }
      var submission;
      try {
        submission = grant
          ? window.fetch(config.grantUrl + '/intake/privacy-requests', grantRequest({
            kind: kind, email: address, details: text, website: typeof trap.value === 'string' ? trap.value : ''}))
          : window.fetch(config.formspreeEndpoint, {
            method: 'POST', body: data, headers: {'Accept': 'application/json'}, credentials: 'omit', referrerPolicy: 'no-referrer'
          });
      } catch (error) { submission = Promise.reject(error); }
      Promise.resolve(submission).then(grant ? grantAnswer : function (response) {
        if (!response || response.ok !== true) { failed(); return; }
        sent();
      }, failed).then(function () { pending = false; submit.disabled = false; });
    });
    parent.appendChild(form);
  }
  function mount() {
    deliverReady();
    if (root || !document.body) return;
    var style = element(typeof microConsentStyles === 'string' ? 'style' : 'link');
    if (scriptNonce) style.nonce = scriptNonce;
    if (typeof microConsentStyles === 'string') { style.textContent = microConsentStyles; document.head.appendChild(style); }
    else if (scriptSource) {
      style.rel = 'stylesheet'; style.href = new URL('../css/consent-ui.css', scriptSource).href;
      style.referrerPolicy = 'no-referrer'; document.head.appendChild(style);
    }
    root = element('div', null, 'mc-root');
    build();
    document.body.appendChild(root);
    if (pendingOpen) { var requested = pendingOpen; pendingOpen = null; open(requested.panel, requested.category); }
    else openFromHash();
  }
  // Builds the banner, reopen button, dialog and status inside the one root. A
  // GTM config that arrives later rebuilds them here, so there is never a second banner.
  function build() {
    while (root.lastChild) root.removeChild(root.lastChild);
    bannerButtons = {}; checkboxes = Object.create(null);
    regionSelects = []; requests = null; requestKind = null; trackers = null; trackerBody = null; trackerHeadings = {};
    california = null; californiaCategories = null; californiaState = null; viewTitles = {};
    // Validated #RRGGBB colors reach the stylesheet through CSSOM, which CSP allows.
    names(themeDefaults).forEach(function (key) {
      var property = '--mc-' + key.replace(/[A-Z]/g, function (letter) { return '-' + letter.toLowerCase(); });
      if (root.style && typeof root.style.removeProperty === 'function') root.style.removeProperty(property);
      if (own(config.theme, key) !== absent && root.style && typeof root.style.setProperty === 'function') {
        root.style.setProperty(property, hexColor(config.theme[key]));
      }
    });
    banner = element('section', null, 'mc-banner' + (config.layout === 'bar' ? ' mc-banner--bar' : '')); banner.setAttribute('aria-labelledby', 'mc-banner-title');
    // The visible × is not announced; the label says what closing does.
    closeButton = element('button', '\u00D7', 'mc-close'); closeButton.type = 'button';
    closeButton.addEventListener('click', dismiss); labelCloseButton(); banner.appendChild(closeButton);

    regionPicker(banner, 'mc-region-select');

    bannerTitle = element('h2', t('title')); bannerTitle.id = 'mc-banner-title'; bannerTitle.tabIndex = -1; banner.appendChild(bannerTitle);
    bannerDescription = element('p', t('description')); banner.appendChild(bannerDescription);
    details().forEach(function (paragraph) { banner.appendChild(element('p', paragraph)); });
    if (!validConfig) banner.appendChild(element('p', 'Privacy controls are misconfigured. Optional categories remain denied. Contact this website’s operator.', 'mc-error'));
    actions(banner, false); footerLinks(banner, true);
    opener = button(t('reopen'), function () { open(false); }); opener.className += ' mc-open' + (reopenPosition === 'bottom-right' ? ' mc-open--right' : '');
    // A hidden button needs the website's own link to SubschemaCheck.open().
    opener.hidden = reopenPosition === 'hidden';
    opener.setAttribute('aria-controls', 'mc-dialog'); opener.setAttribute('aria-expanded', 'false');
    dialog = element('dialog', null, 'mc-dialog'); dialog.id = 'mc-dialog'; dialog.hidden = true;
    dialog.setAttribute('role', 'dialog'); dialog.setAttribute('aria-modal', 'true'); dialog.setAttribute('aria-labelledby', 'mc-dialog-title');
    heading = element('h2', t('title')); heading.id = 'mc-dialog-title'; heading.tabIndex = -1; dialog.appendChild(heading);
    preferences = element('section'); preferences.id = 'mc-preferences'; preferences.setAttribute('aria-labelledby', heading.id);
    regionPicker(preferences, 'mc-dialog-region-select');
    preferences.appendChild(element('p', t('preferencesIntro')));
    var fields = element('fieldset'); fields.appendChild(element('legend', t('categoriesLegend')));
    config.categories.forEach(function (category) {
      var row = element('label', null, 'mc-category'); var checkbox = element('input');
      checkbox.type = 'checkbox'; checkbox.id = 'mc-category-' + category; row.htmlFor = checkbox.id; checkboxes[category] = checkbox; row.appendChild(checkbox);
      row.appendChild(element('span', categoryLabel(category)));
      var tagList = tagNames(category);
      if (tagList.length) row.appendChild(element('span', t('categoryTags').split('{tags}').join(tagList.join(', ')), 'mc-category-tags'));
      fields.appendChild(row);
      // The category's trackers and cookies are one link away, in the tracker
      // list, so a long cookie list never crowds the choices. The link sits
      // outside the label, so it is not part of the checkbox's name.
      if (hasTrackerList() && listedIn(category)) {
        var more = linkButton(t('categoryTrackersLink'), 'mc-trackers', function () { openTrackerList(category); });
        more.className += ' mc-category-more';
        more.setAttribute('aria-label', t('categoryTrackersLink') + ': ' + categoryLabel(category));
        fields.appendChild(more);
      }
    });
    preferences.appendChild(fields);
    var optOutLabel = element('label', null, 'mc-category'); optOutControl = element('input'); optOutControl.type = 'checkbox';
    optOutControl.id = 'mc-do-not-sell'; optOutLabel.htmlFor = optOutControl.id; optOutLabel.appendChild(optOutControl);
    optOutLabel.appendChild(element('span', t('optOut')));
    optOutControl.addEventListener('change', function () {
      if (checkboxes.marketing) {
        checkboxes.marketing.disabled = !validConfig || optOutControl.checked || gpc();
        if (optOutControl.checked || gpc()) checkboxes.marketing.checked = false;
      }
    });
    preferences.appendChild(optOutLabel);
    preferences.appendChild(element('p', t('optOutHelp')));
    gpcNotice = element('p', t('gpcNotice'), 'mc-notice'); preferences.appendChild(gpcNotice);
    preferences.appendChild(element('p', t('storageNotice')));
    actions(preferences, true); footerLinks(preferences, true); dialog.appendChild(preferences);
    if (requestProvider) {
      requests = view('requests', 'mc-requests', t('requestsTab'));
      requestForm(requests); backButton(requests, 'requestBack');
    }
    if (hasTrackerList()) {
      trackers = view('trackers', 'mc-trackers', t('trackersTab'));
      trackers.appendChild(element('p', t('trackerListIntro')));
      trackerBody = element('div', null, 'mc-tracker-groups'); trackers.appendChild(trackerBody);
      backButton(trackers, 'trackerListBack');
    }
    if (config.doNotSellLink) californiaView(view('california', 'mc-california', t('doNotSellTitle')));
    dialog.appendChild(button(t('close'), closePanel));
    dialog.addEventListener('cancel', function (event) { event.preventDefault(); closePanel(); });
    dialog.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') { event.preventDefault(); closePanel(); return; }
      if (event.key !== 'Tab') return;
      var focusable = Array.prototype.filter.call(dialog.querySelectorAll('button, input, select, textarea, a[href]'), function (node) {
        return !node.disabled && node.tabIndex !== -1 && !(node.closest && node.closest('[hidden]'));
      });
      if (!focusable.length) return;
      var first = focusable[0], last = focusable[focusable.length - 1];
      // A view's title and the opt-out line take focus too, before the first control.
      var beforeFirst = document.activeElement === heading || (typeof first.compareDocumentPosition === 'function' && (first.compareDocumentPosition(document.activeElement) & 2) !== 0);
      if (event.shiftKey && (document.activeElement === first || beforeFirst)) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    status = element('p', '', 'mc-status'); status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
    root.appendChild(banner); root.appendChild(opener); root.appendChild(dialog); root.appendChild(status);
    selectPanel(false); renderState();
  }

  // A view of the dialog: a section with its own heading, which labels the
  // dialog and takes focus while the view shows.
  function view(name, id, title) {
    var section = element('section', null, 'mc-view'); section.id = id; section.hidden = true;
    var titleNode = element('h2', title); titleNode.id = id + '-title'; titleNode.tabIndex = -1;
    section.setAttribute('aria-labelledby', titleNode.id); section.appendChild(titleNode);
    viewTitles[name] = titleNode; dialog.appendChild(section);
    return section;
  }
  function backButton(parent, key) {
    var row = element('div', null, 'mc-actions');
    row.appendChild(button(t(key), back));
    parent.appendChild(row);
  }
  // The California view. Its button opts out of sale and sharing as the
  // preferences' opt-out does: marketing turns off, and the visitor's other
  // choices stay as they are. The view stays open afterwards and says so: a
  // filled panel with a check mark replaces the plain one, and the button that
  // has done its work goes away.
  function californiaView(section) {
    california = section;
    // The state comes first, right under the title, and describes the dialog.
    californiaState = element('div'); californiaState.id = 'mc-california-state';
    var icon = element('span', null, 'mc-opt-out-icon'); icon.setAttribute('aria-hidden', 'true');
    californiaState.appendChild(icon);
    var words = element('div');
    californiaLabel = element('p', null, 'mc-opt-out-label'); californiaLabel.tabIndex = -1; words.appendChild(californiaLabel);
    californiaNote = element('p'); words.appendChild(californiaNote);
    californiaState.appendChild(words); section.appendChild(californiaState);
    section.appendChild(element('p', t('doNotSellIntro')));
    californiaCategories = element('p'); section.appendChild(californiaCategories);
    section.appendChild(element('p', t('doNotSellScope')));
    var row = element('div', null, 'mc-actions');
    californiaButton = button(t('doNotSellButton'), optOutOfSale); californiaButton.disabled = !validConfig;
    row.appendChild(californiaButton);
    row.appendChild(button(t('doNotSellBack'), back));
    section.appendChild(row);
    if (requestProvider) {
      var links = element('div', null, 'mc-links');
      links.appendChild(linkButton(t('doNotSellRequest'), 'mc-requests', function () { openRequest('opt-out'); }));
      section.appendChild(links);
    }
    renderCalifornia();
  }
  function saleCategories() { return config.categories.indexOf('marketing') === -1 ? [] : ['marketing']; }
  function renderCalifornia() {
    if (!california) return;
    var state = snapshot();
    var sale = saleCategories();
    californiaCategories.textContent = sale.length
      ? t('doNotSellCategories').split('{categories}').join(sale.map(categoryLabel).join(', '))
      : t('doNotSellNoCategories');
    var out = state.doNotSell;
    californiaState.className = 'mc-opt-out' + (out ? ' mc-opt-out--on' : '');
    californiaLabel.textContent = t(out ? 'doNotSellOptedOut' : 'doNotSellNotOptedOut');
    californiaNote.textContent = !out ? '' : state.gpc ? t('doNotSellGpc') : storageAvailable ? t('doNotSellUndo') : t('statusApplied') + ' ' + t('statusNotSaved');
    californiaNote.hidden = !out;
    californiaButton.hidden = out;
  }
  function optOutOfSale() {
    var state = snapshot();
    var value = {doNotSell: true};
    config.categories.forEach(function (category) { value[category] = state[category] === true; });
    choose(value, true);
    // Focus was on the button that is now gone. The text it moves to is read aloud.
    californiaLabel.focus();
  }

  // The cookie declaration: listed under each category in the preferences, and
  // as a full table in any element with data-consent-declaration (anything
  // already inside it is replaced). Every value is set as plain text.
  var declarationTargets = [];
  function declaredIn(category) {
    return config.declaration.filter(function (row) { return row.category === category; });
  }
  // The tracker list: what this website's own settings name, grouped by consent
  // category, as in Aggregate's built-in banner. It reads only the settings, so
  // it sends nothing, and shows nothing about the visitor except whether each
  // category is allowed now.
  function hasTrackerList() {
    return validConfig && (config.trackers.length > 0 || config.externalTags.length > 0 || config.declaration.length > 0);
  }
  // Each name once, with the first policy link a row with that name gives.
  function trackerNames(category) {
    var list = [], links = [];
    config.trackers.concat(config.externalTags).forEach(function (row) {
      var name = row.name.trim(), at = list.indexOf(name);
      if (row.category !== category) return;
      if (at === -1) { list.push(name); links.push(row.url || ''); }
      else if (!links[at] && row.url) links[at] = row.url;
    });
    return list.map(function (name, index) { return {name: name, url: links[index]}; });
  }
  function listedIn(category) { return trackerNames(category).length > 0 || declaredIn(category).length > 0; }
  function renderTrackers() {
    if (!trackerBody) return;
    while (trackerBody.lastChild) trackerBody.removeChild(trackerBody.lastChild);
    trackerHeadings = {};
    var state = snapshot();
    ['necessary'].concat(config.categories).forEach(function (category) {
      var title = element('h3', category === 'necessary' ? t('trackerListNoConsent') : categoryLabel(category));
      title.id = 'mc-trackers-' + category; title.tabIndex = -1;
      if (category !== 'necessary') title.appendChild(element('span', ' ' + t(state[category] === true ? 'trackerListAllowed' : 'trackerListDenied'), 'mc-tracker-state'));
      trackerHeadings[category] = title; trackerBody.appendChild(title);
      var names = trackerNames(category), cookies = declaredIn(category);
      if (names.length || !cookies.length) {
        var list = element('ul');
        if (!names.length) list.appendChild(element('li', t('trackerListEmpty')));
        names.forEach(function (entry) {
          var item = element('li', entry.name);
          // The vendor's own page on its cookies, opened in a new tab so the
          // dialog and its choices stay put.
          if (entry.url) {
            var policy = element('a', t('trackerListPolicy'), 'mc-tracker-policy');
            policy.href = entry.url; policy.target = '_blank'; policy.rel = 'noopener noreferrer'; policy.referrerPolicy = 'no-referrer';
            policy.setAttribute('aria-label', entry.name + ': ' + t('trackerListPolicy'));
            item.appendChild(policy);
          }
          list.appendChild(item);
        });
        trackerBody.appendChild(list);
      }
      if (cookies.length) {
        trackerBody.appendChild(element('p', t('trackerListCookies'), 'mc-tracker-cookies'));
        var stored = element('ul');
        cookies.forEach(function (entry) {
          stored.appendChild(element('li', entry.name.trim() + ' (' + entry.provider.trim() + ', ' + entry.duration.trim() + '): ' + entry.purpose.trim()));
        });
        trackerBody.appendChild(stored);
      }
    });
  }
  function declarationLabel(category) {
    return category === 'necessary' ? t('declarationNecessary') : categoryLabel(category);
  }
  function renderDeclarations() {
    var found;
    try { found = document.querySelectorAll('[data-consent-declaration]'); } catch (error) { return; }
    Array.prototype.forEach.call(found || [], function (target) {
      var rendered = declarationTargets.indexOf(target) !== -1;
      if (!config.declaration.length && !rendered) return;
      while (target.lastChild) target.removeChild(target.lastChild);
      if (!rendered) declarationTargets.push(target);
      if (!config.declaration.length) return;
      // The table scrolls sideways on narrow screens; the region lets keyboards scroll it.
      var wrap = element('div', null, 'mc-declaration-wrap');
      wrap.setAttribute('role', 'region'); wrap.setAttribute('aria-label', t('declarationCaption')); wrap.tabIndex = 0;
      var table = element('table', null, 'mc-declaration');
      table.appendChild(element('caption', t('declarationCaption')));
      var head = element('thead'), headings = element('tr');
      ['declarationName', 'declarationProvider', 'declarationCategory', 'declarationPurpose', 'declarationDuration'].forEach(function (key) {
        var cell = element('th', t(key)); cell.setAttribute('scope', 'col'); headings.appendChild(cell);
      });
      head.appendChild(headings); table.appendChild(head);
      var body = element('tbody');
      ['necessary'].concat(config.categories).forEach(function (category) {
        declaredIn(category).forEach(function (entry) {
          var row = element('tr');
          [entry.name, entry.provider, declarationLabel(category), entry.purpose, entry.duration].forEach(function (value) {
            row.appendChild(element('td', value.trim()));
          });
          body.appendChild(row);
        });
      });
      table.appendChild(body); wrap.appendChild(table); target.appendChild(wrap);
    });
  }

  function log(level, message) {
    try {
      var output = window.console;
      if (output && typeof output[level] === 'function') output[level]('CHECK by Subschema: ' + message);
    } catch (error) {}
  }
  // Names every setting that failed, once per configuration, so the operator
  // knows which field to fix. Values are not repeated in the console.
  function report(result) {
    if (result.reported) return;
    result.reported = true;
    (result.warnings || []).forEach(function (warning) {
      log('warn', (result.label === 'gtm' ? 'GTM config: ' : 'window.' + pageName + ': ') + warning);
    });
    if (result.valid) return;
    var list = result.problems.slice(0, 12);
    if (result.problems.length > list.length) list.push((result.problems.length - list.length) + ' more');
    log('error', (result.label === 'gtm'
      ? 'Ignored the GTM config because these settings are not valid: '
      : 'window.' + pageName + ' is not valid, so every optional category stays denied: ')
      + list.join('; ') + '.' + (result.label === 'gtm' ? ' Check them in the CHECK by Subschema tag.' : ''));
  }
  var started = false;
  var pendingSwitch = null;
  // Applies the first configuration: restores a saved choice, tells connected
  // tools once, and shows the banner.
  function startWith(result) {
    if (started) return;
    report(result);
    clearWaiting();
    adopt(result);
    started = true;
    restoreSaved();
    notify();
    if (trackerCheck) trackerCheck.settle(config.trackerCheck, false);
    renderDeclarations();
    document.dispatchEvent(new CustomEvent('micro-consent-ready'));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount, {once: true});
    else mount();
  }
  // GTM's config replaces the one in use, in place. A saved choice carries over
  // when the storage key and revision match; grants only the earlier config
  // allowed are withdrawn with one update. The open dialog is never rebuilt.
  function switchTo(result) {
    if (openPanel) { pendingSwitch = result; return; }
    deny();
    adopt(result);
    restoreSaved();
    notify('config');
    renderDeclarations();
    if (!root) return;
    // Keyboard focus inside the old banner moves to the same place in the new one.
    var focused = false;
    try { focused = typeof root.contains === 'function' && root.contains(document.activeElement); } catch (error) {}
    build();
    if (focused) {
      var target = !banner.hidden ? bannerButtons.reject : !opener.hidden ? opener : null;
      if (target && typeof target.focus === 'function') target.focus();
    }
  }

  // The command queue, used like dataLayer: (window.subschemaCheckQueue =
  // window.subschemaCheckQueue || []).push([...]). The library keeps the same array,
  // because GTM's createQueue holds a reference, runs what was queued in order,
  // then replaces push so later commands run at once.
  var reservedWords = ('break case catch class const continue debugger default delete do else enum export extends false '
    + 'finally for function if implements import in instanceof interface let new null package private protected public '
    + 'return static super switch this throw true try typeof var void while with yield await arguments eval undefined '
    + 'NaN Infinity').split(' ');
  var aliases = [];
  // ['alias', name] also exposes the API as window[name]; a global the library
  // did not create is never overwritten.
  function alias(name) {
    if (typeof name !== 'string' || !/^[A-Za-z_$][A-Za-z0-9_$]{0,63}$/.test(name) || reservedWords.indexOf(name) !== -1) {
      log('warn', 'Ignored an alias that is not a usable global name.'); return;
    }
    if (aliases.indexOf(name) !== -1 || own(window, name) === api) return;
    var taken;
    try { taken = name in window; } catch (error) { taken = true; }
    if (taken) { log('warn', 'Did not alias ' + name + ': that global already exists.'); return; }
    try { window[name] = api; aliases.push(name); } catch (error) { log('warn', 'Could not alias ' + name + '.'); }
  }
  var mode = (function () {
    var value = null;
    try {
      // data-micro-consent-mode is the older spelling, still read.
      var tagged = script;
      if (!tagged && typeof document.querySelector === 'function') {
        tagged = document.querySelector('script[data-subschema-check-mode], script[data-micro-consent-mode]');
      }
      if (tagged && typeof tagged.getAttribute === 'function') {
        value = tagged.getAttribute('data-subschema-check-mode');
        if (value === null || value === undefined) value = tagged.getAttribute('data-micro-consent-mode');
      }
    } catch (error) { value = null; }
    if (value === null || value === undefined) return 'standalone';
    if (value === 'gtm') return 'gtm';
    log('warn', 'Unknown data-subschema-check-mode "' + String(value).slice(0, 40) + '"; running standalone.');
    return 'standalone';
  })();
  // window.MicroConsentConfig is the older name, still read when the new one is absent.
  var pageName = 'SubschemaCheckConfig';
  var pageSource = own(window, 'SubschemaCheckConfig');
  if (pageSource === absent) { pageSource = own(window, 'MicroConsentConfig'); if (pageSource !== absent) pageName = 'MicroConsentConfig'; }
  else if (own(window, 'MicroConsentConfig') !== absent) log('warn', 'Using window.SubschemaCheckConfig; window.MicroConsentConfig is ignored.');
  var gtmConfigured = false;
  var waitTimer = null, warnTimer = null;
  function clearWaiting() {
    if (waitTimer !== null) window.clearTimeout(waitTimer);
    if (warnTimer !== null) window.clearTimeout(warnTimer);
    waitTimer = warnTimer = null;
  }
  // Only the GTM template sends {source: 'gtm'}. Its config always wins: it
  // replaces the page config whole, once per page.
  function receiveConfig(source, meta) {
    if (!record(meta) || own(meta, 'source') !== 'gtm') {
      log('warn', 'Ignored a config command without {source: "gtm"}; set window.SubschemaCheckConfig for page settings.');
      return;
    }
    if (gtmConfigured) { log('warn', 'Ignored a second GTM config.'); return; }
    if (mode !== 'gtm') log('warn', 'GTM sent settings, but the script tag has no data-subschema-check-mode="gtm"; add it so the banner waits for GTM.');
    var result = parse(source === undefined ? absent : source);
    result.label = 'gtm';
    report(result);
    if (trackerCheck) {
      var fallback = own(pageSource, 'trackerCheck');
      trackerCheck.settle(result.config.trackerCheck || (fallback === absent ? null : fallback), true);
    }
    if (!result.valid) {
      // In GTM mode, the page config (or, without one, the denied error banner) starts now.
      if (!started && mode === 'gtm') {
        if (pageSource === absent) log('warn', 'No window.SubschemaCheckConfig to fall back on, so the banner shows a settings error and denies every optional category.');
        else log('warn', 'Using window.' + pageName + ' instead.');
        startWith(pageSource === absent ? result : parse(pageSource));
      }
      return;
    }
    gtmConfigured = true;
    if (started) switchTo(result);
    else startWith(result);
  }
  function command(entry) {
    if (!Array.isArray(entry) || typeof entry[0] !== 'string') { log('warn', 'Ignored a queue entry that is not a command array.'); return; }
    if (entry[0] === 'config') receiveConfig(entry[1], entry[2]);
    else if (entry[0] === 'onChange') {
      if (typeof entry[1] !== 'function') { log('warn', 'onChange needs a function.'); return; }
      subscribe(entry[1]);
      // Before the banner starts, its first update reaches the new subscriber.
      if (started) try { entry[1](getState()); } catch (error) {}
    }
    // ['open'], ['open', 'requests'], ['open', 'california'] or ['open', 'trackers', category].
    else if (entry[0] === 'open') open(entry[1], typeof entry[2] === 'string' ? entry[2] : undefined);
    else if (entry[0] === 'alias') alias(entry[1]);
    // The GTM template sends these apart from its config, and before it: banners
    // from before the tracker check reject a config with a setting they don't know.
    else if (entry[0] === 'trackerCheck') {
      if (own(entry[2], 'source') !== 'gtm') log('warn', 'Ignored a trackerCheck command without {source: "gtm"}; set trackerCheck in window.SubschemaCheckConfig.');
      else if (trackerCheck) trackerCheck.use(entry[1], true);
    }
    else log('warn', 'Ignored an unknown command.');
  }
  // window.microConsentQueue is the older name for the same queue. Commands
  // queued under either name run, the new name's first; a name nothing set yet
  // gets the new queue, so later pushes under either name arrive.
  var queues = [];
  ['subschemaCheckQueue', 'microConsentQueue'].forEach(function (name) {
    var found = own(window, name);
    if (Array.isArray(found) && queues.indexOf(found) === -1) queues.push(found);
  });
  if (!queues.length) queues.push([]);
  ['subschemaCheckQueue', 'microConsentQueue'].forEach(function (name) {
    if (!Array.isArray(own(window, name))) try { window[name] = queues[0]; } catch (error) {}
  });
  adopt(parse(absent));
  queues.forEach(function (queue) {
    try {
      queue.push = function () {
        for (var i = 0; i < arguments.length; i++) command(arguments[i]);
        return queue.length;
      };
    } catch (error) {}
  });
  queues.forEach(function (queue) { queue.splice(0, queue.length).forEach(command); });
  if (!started && mode === 'gtm') {
    // Nothing paints or grants until GTM's config arrives. A page config takes
    // over after gtmWaitMs, for example when a blocker stopped GTM; without one
    // the library keeps waiting, denied.
    if (pageSource !== absent) {
      var fallback = parse(pageSource);
      waitTimer = window.setTimeout(function () { waitTimer = null; startWith(fallback); }, fallback.config.gtmWaitMs);
    } else {
      warnTimer = window.setTimeout(function () {
        warnTimer = null;
        if (!started) log('warn', 'Still waiting for the GTM template config; nothing is shown or granted until it arrives.');
      }, 5000);
    }
  } else if (!started) startWith(parse(pageSource));
})();
