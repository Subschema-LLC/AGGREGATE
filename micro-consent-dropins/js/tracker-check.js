/*! SPDX-License-Identifier: AGPL-3.0-only; see LICENSE in the source repository. CHECK by Subschema is not legal advice and does not guarantee compliance with any law; see DISCLAIMER.md. */
// The tracker check: compares what this page has requested and stored with the
// trackers and cookies in the banner's settings, and prints the differences in
// the console. CHECK (consent-ui.js) and Aggregate's hosted banner
// (public/consent.js) both load this file, only when a tester opens the page
// with ?check_trackers=<the website's value>, and hand over what they recorded.
//
// It sees one page, in one browser, with one consent choice. It is not a scan of
// the website: HttpOnly cookies, other companies' cookies and anything inside
// another company's iframe are hidden from every script on the page. It reads
// and prints only: no consent change, no blocking, no request of its own.
(function () {
  'use strict';
  var start = window.subschemaCheckTrackerCheck;
  if (typeof start !== 'function') return;

  // Vendor rules. tracker-rules.json is the source; this is its copy.
  // BEGIN tracker rules: generated from tracker-rules.json by scripts/sync-check-vendors.cjs. Edit tracker-rules.json, not this block.
  var vendorRules = {
    "google-tag-manager": {"name":"Google Tag Manager","hosts":["www.googletagmanager.com/gtm.js","www.googletagmanager.com/ns.html","www.googletagmanager.com/a","www.googletagmanager.com/td?id=GTM-","www.googletagmanager.com/debug/","www.googletagmanager.com/static/","tagmanager.google.com","tagassistant.google.com","*/gtm.js?id=GTM-"],"cookies":["__TAG_ASSISTANT"],"storage":[]},
    "google-analytics": {"name":"Google Analytics","hosts":["www.googletagmanager.com/gtag/js?id=G-","www.googletagmanager.com/gtag/destination?id=G-","www.googletagmanager.com/gtag/js?id=GT-","google-analytics.com","analytics.google.com","stats.g.doubleclick.net","google.*/ads/ga-audiences","*/g/collect?tid=G-","*/gtag/js?id=G-"],"cookies":["_ga","_ga_*","_gid","_gat","_gat_*","_gac_*","_dc_gtm_*","FPID","FPLC","AMP_TOKEN","__utma","__utmb","__utmc","__utmt","__utmv","__utmz"],"storage":[]},
    "google-ads": {"name":"Google Ads","hosts":["www.googletagmanager.com/gtag/js?id=AW-","www.googletagmanager.com/gtag/destination?id=AW-","www.googletagmanager.com/gtag/js?id=GT-","www.googletagmanager.com/td?id=AW-","googleadservices.com","googleads.g.doubleclick.net","stats.g.doubleclick.net","td.doubleclick.net","pagead2.googlesyndication.com","google.*/pagead/","google.*/ccm/","google.*/rmkt/","google.*/ads/ga-audiences","*/gtag/js?id=AW-"],"cookies":["_gcl_*","_gac_gb_*","__gads","FPAU","FPGCL*","FPGSID"],"storage":["_gcl_*"]},
    "google-floodlight": {"name":"Google Floodlight","hosts":["www.googletagmanager.com/gtag/js?id=DC-","www.googletagmanager.com/gtag/destination?id=DC-","www.googletagmanager.com/td?id=DC-","ad.doubleclick.net","ade.googlesyndication.com","adservice.google.com","fls.doubleclick.net","pagead2.googlesyndication.com","google.*/ccm/"],"cookies":["_gcl_au","_gcl_dc","FPAU","FPGCLDC","FPGCLGS"],"storage":[]},
    "youtube": {"name":"YouTube embedded videos","hosts":["youtube.com","youtube-nocookie.com","ytimg.com"],"cookies":[],"storage":[]},
    "meta-pixel": {"name":"Meta Pixel","hosts":["connect.facebook.net","facebook.com/tr","facebook.com/privacy_sandbox/"],"cookies":["_fbp","_fbc"],"storage":[]},
    "linkedin-insight-tag": {"name":"LinkedIn Insight Tag","hosts":["snap.licdn.com","px.ads.linkedin.com","px4.ads.linkedin.com"],"cookies":["li_fat_id","li_giant","ln_or"],"storage":["li_adsId"]},
    "microsoft-clarity": {"name":"Microsoft Clarity","hosts":["clarity.ms","c.bing.com"],"cookies":["_clck","_clsk"],"storage":["_cltk"]},
    "microsoft-advertising": {"name":"Microsoft Advertising (UET tag)","hosts":["bat.bing.com","bat.bing.net"],"cookies":["_uetsid","_uetvid","_uetmsclkid"],"storage":["_uetsid*","_uetvid*","_uetmsclkid*"]},
    "hubspot": {"name":"HubSpot tracking code","hosts":["hs-scripts.com","hs-analytics.net","hs-banner.com","hscollectedforms.net","hsforms.net","hsforms.com","hsadspixel.net","usemessages.com","hubspot.com","hubapi.com"],"cookies":["__hstc","hubspotutk","__hssc","__hssrc","messagesUtk","hs-messages-*","hs_ab_test","__hs_*","__hsmem"],"storage":["__hmpl","hublytics_*"]},
    "tiktok-pixel": {"name":"TikTok Pixel","hosts":["analytics.tiktok.com"],"cookies":["_ttp","ttcsid","ttcsid_*","ttclid"],"storage":["tt_*"]},
    "pinterest-tag": {"name":"Pinterest Tag","hosts":["s.pinimg.com/ct/","ct.pinterest.com"],"cookies":["_pin_unauth","_pinterest_*","_epik","_derived_epik","_routing_id","_pin_aem"],"storage":[]},
    "snap-pixel": {"name":"Snap Pixel","hosts":["sc-static.net","tr.snapchat.com","tr6.snapchat.com"],"cookies":["_scid","_scid_r","_ScCbts","_sctr"],"storage":[]},
    "x-pixel": {"name":"X Pixel","hosts":["static.ads-twitter.com","analytics.twitter.com","t.co/i/adsct","t.co/1/i/adsct"],"cookies":["_twclid","twclid"],"storage":[]},
    "hotjar": {"name":"Hotjar","hosts":["hotjar.com","hotjar.io"],"cookies":["_hj*"],"storage":["_hj*","hjViewportId","hjActiveViewportIds"]},
    "reddit-pixel": {"name":"Reddit Pixel","hosts":["redditstatic.com/ads/","alb.reddit.com","pixel-config.reddit.com"],"cookies":["_rdt_*"],"storage":[]},
    "segment": {"name":"Segment","hosts":["cdn.segment.com","api.segment.io"],"cookies":["ajs_*"],"storage":["ajs_*"]},
    "plausible": {"name":"Plausible","hosts":["plausible.io"],"cookies":[],"storage":["plausible_ignore"]},
    "matomo": {"name":"Matomo","hosts":["matomo.cloud","*/matomo.js","*/matomo.php","*/piwik.js","*/piwik.php"],"cookies":["_pk_*","mtm_*"],"storage":[]},
    "intercom": {"name":"Intercom","hosts":["intercom.io","intercomcdn.com","intercomassets.com"],"cookies":["intercom-*"],"storage":["intercom*"]},
    "criteo": {"name":"Criteo","hosts":["criteo.com","criteo.net"],"cookies":["cto_*"],"storage":["criteo_*","cto_*"]},
    "taboola": {"name":"Taboola","hosts":["taboola.com"],"cookies":["_tb_*","taboola*"],"storage":["taboola*","_tb_*"]},
    "outbrain": {"name":"Outbrain","hosts":["outbrain.com"],"cookies":["_ob*","outbrain*"],"storage":["outbrain*","OB-*"]},
    "klaviyo": {"name":"Klaviyo","hosts":["klaviyo.com"],"cookies":["__kla_*"],"storage":["__kla*","kla*"]},
    "mixpanel": {"name":"Mixpanel","hosts":["mxpnl.com","mixpanel.com"],"cookies":["mp_*_mixpanel"],"storage":["mp_*_mixpanel","__mp*"]},
    "amplitude": {"name":"Amplitude","hosts":["amplitude.com"],"cookies":["AMP_*","amp_*"],"storage":["AMP_*","amplitude*"]},
    "heap": {"name":"Heap","hosts":["heapanalytics.com","heap-api.com"],"cookies":["_hp2_*","_hp5_*"],"storage":[]},
    "crazy-egg": {"name":"Crazy Egg","hosts":["crazyegg.com"],"cookies":["_ce.*","_CEFT","cebs*","ceg.*"],"storage":[]},
    "mouseflow": {"name":"Mouseflow","hosts":["mouseflow.com"],"cookies":["mf_*"],"storage":["mf_*"]},
    "quantcast": {"name":"Quantcast","hosts":["quantserve.com","quantcount.com"],"cookies":["__qca"],"storage":["_qc*"]},
    "google-optimize": {"name":"Google Optimize","hosts":["optimize.google.com","googleoptimize.com"],"cookies":["_gaexp","_gaexp_rc","_opt_*"],"storage":[]}
  };
  // END tracker rules

  var QUIET = 3000;     // wait this long after load, or a consent change, before a report
  var EVERY = 1000;     // compare cookies and storage this often
  var MOST = 2000;      // stop collecting requests here, for a page that never stops

  function list(value) { return Array.isArray(value) ? value : []; }
  function text(value) { return typeof value === 'string' ? value.trim() : ''; }
  function same(first, second) { return text(first).toLowerCase() === text(second).toLowerCase(); }
  // One line of plain characters, with anything that looks like an email hidden:
  // testers paste reports into tickets.
  function plain(value) {
    return String(value).replace(/[\u0000-\u001f\u007f-\u009f\u2028\u2029]/g, ' ')
      .replace(/[^\s\/=;,&]*(@|%40)[^\s\/=;,&]*/gi, '(hidden)').slice(0, 120);
  }

  // --- rules ----------------------------------------------------------------

  // "host/path?name=start": the host covers its subdomains, the path is a start
  // and one URL parameter may be required to begin with a value. Only built-in
  // rules may use a host of * (any host whose path ends with the rest) or end a
  // host in .* (any country domain), because those reach further than they look.
  function addressRule(value, builtIn) {
    var found = /^(?:https?:\/\/)?([^\/?#\s]+)(\/[^?#\s]*)?(?:\?([^=&#\s]+)=([^&#\s]*))?$/i.exec(text(value));
    if (!found) return null;
    var host = found[1].toLowerCase().replace(/^\*\.(?=.)/, '');
    if (!builtIn && !/^[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(host)) return null;
    return {host: host, path: found[2] || '', name: found[3] || '', start: found[4] || ''};
  }
  function addressMatches(rule, address) {
    var path = address.pathname, host = address.hostname.toLowerCase();
    if (rule.host === '*') {
      if (path.slice(-rule.path.length) !== rule.path) return false;
    } else {
      if (/\.\*$/.test(rule.host)) {
        if (!new RegExp('(^|\\.)' + rule.host.slice(0, -2).replace(/[.*+?^${}()|[\]\\\/\-]/g, '\\$&') + '\\.[a-z]{2,3}(\\.[a-z]{2})?$').test(host)) return false;
      } else if (host !== rule.host && host.slice(-rule.host.length - 1) !== '.' + rule.host) return false;
      if (path.slice(0, rule.path.length) !== rule.path) return false;
    }
    if (!rule.name) return true;
    var value = address.searchParams.get(rule.name);
    return value !== null && value.slice(0, rule.start.length) === rule.start;
  }
  // A cookie or storage name, with * for a part that changes. Three fixed
  // characters at least, so a pattern can't quietly cover everything.
  function namePattern(value) {
    var pattern = text(value);
    if (!pattern || pattern.replace(/\*/g, '').length < (pattern.indexOf('*') === -1 ? 1 : 3)) return null;
    return new RegExp('^' + pattern.replace(/[.+?^${}()|[\]\\\/\-]/g, '\\$&').replace(/\*+/g, '.*') + '$');
  }
  function names(values) { return list(values).map(namePattern).filter(Boolean); }
  function addresses(values, builtIn) { return list(values).map(function (value) { return addressRule(value, builtIn); }).filter(Boolean); }
  function matchesName(patterns, name) { return patterns.some(function (pattern) { return pattern.test(name); }); }

  var vendors = Object.keys(vendorRules).map(function (id) {
    var rule = vendorRules[id];
    return {id: id, name: rule.name, hosts: addresses(rule.hosts, true), cookies: names(rule.cookies), storage: names(rule.storage)};
  });
  function slug(value) { return text(value).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }
  // By the vendor's name or its ID, however it is spaced: "Meta Pixel", meta_pixel.
  function vendorNamed(name) {
    return vendors.filter(function (vendor) { return slug(name) !== '' && (slug(vendor.name) === slug(name) || vendor.id === slug(name)); })[0] || null;
  }
  // A tag manager tag's script address, which can hold {{variables}}: the vendor
  // it belongs to, or else a rule for the address up to its first variable.
  function vendorAt(source) {
    try {
      var address = new URL(source.replace(/\{\{[^}]*\}\}/g, ''));
      return vendors.filter(function (vendor) { return vendor.hosts.some(function (rule) { return addressMatches(rule, address); }); })[0] || null;
    } catch (error) { return null; }
  }
  function sourceRule(source) { return addressRule(source.split('{{')[0].split('?')[0]); }
  // Categories that wait for nobody: necessary, and the tag manager's none.
  function free(categories) { return categories.indexOf('necessary') !== -1 || categories.indexOf('none') !== -1; }
  function label(entry) {
    return entry.name + ' (' + entry.categories.map(function (category) { return category === 'none' ? 'no consent needed' : category; }).join(', ') + ')';
  }

  // What the settings list, ready to match: one entry per tracker name.
  function readList(settings, config, notes) {
    var entries = [];
    function entry(name, vendorId, category, source) {
      var vendor = vendors.filter(function (item) { return item.id === vendorId; })[0] || (source && vendorAt(source)) || vendorNamed(name);
      var found = entries.filter(function (item) { return same(item.name, name); })[0];
      if (!found) {
        found = {name: text(name), vendorId: vendorId || '', vendor: vendor, categories: [], hosts: [], cookies: [], seen: []};
        entries.push(found);
      }
      if (found.categories.indexOf(category) === -1) found.categories.push(category);
      var rule = source && !vendorAt(source) ? sourceRule(source) : null;
      if (rule) found.hosts.push(rule);
      return found;
    }
    list(config.trackers).forEach(function (row) { entry(row.name, row.vendor, row.category, text(row.src)); });
    list(config.externalTags).forEach(function (tag) { entry(tag.name, (vendorNamed(tag.id) || {}).id, tag.category).tagId = tag.id; });
    list(settings.match).slice(0, 100).forEach(function (row) {
      var found = entries.filter(function (item) { return row && (same(item.name, row.tracker) || (item.vendorId && same(item.vendorId, row.tracker)) || (item.tagId && same(item.tagId, row.tracker))); });
      if (!found.length) { notes.push('match names "' + plain(row && row.tracker) + '", which is not in the tracker list.'); return; }
      ['hosts', 'cookies'].forEach(function (key) {
        var values = list(row[key]).slice(0, 20), read = key === 'hosts' ? addresses(values) : names(values);
        if (read.length !== values.length) notes.push('Left out ' + (values.length - read.length) + ' of the ' + (key === 'hosts' ? 'addresses' : 'cookie names') + ' for ' + plain(row.tracker) + ', which can\'t be used.');
        found.forEach(function (item) { item[key] = item[key].concat(read); });
      });
    });
    return entries;
  }

  function run(evidence) {
    var requests = [], stored = [], early = false, fresh = false, reported = false, timer = null, told = {};
    var here = window.location.hostname.toLowerCase().replace(/^www\./, '');

    // --- what happened --------------------------------------------------------

    function addRequest(item) {
      if (requests.length >= MOST) return;
      try {
        var address = new URL(item.name);
        if (/^https?:$/.test(address.protocol)) requests.push({kind: item.initiatorType || 'request', at: item.startTime, address: address});
      } catch (error) {}
    }
    function watchRequests() {
      try {
        var first = true;
        new window.PerformanceObserver(function (batch, observer, options) {
          var entries = batch.getEntries();
          // The browser keeps only its first requests for a late observer.
          if (first && (entries.length >= 250 || (options && options.droppedEntriesCount > 0))) early = true;
          first = false;
          entries.forEach(addRequest);
          fresh = true;
        }).observe({type: 'resource', buffered: true});
      } catch (error) { print('warn', ['This browser can\'t list requests, so only cookies and storage are checked.']); }
    }

    function currentNames(kind) {
      try {
        if (kind !== 'cookie') return Object.keys(kind === 'local' ? window.localStorage : window.sessionStorage);
        return document.cookie.split(/; */).map(function (pair) { return pair.split('=')[0]; }).filter(Boolean);
      } catch (error) { return []; }
    }
    // The script a write came from: the first address in its call stack that is
    // not one of the banner's own files.
    function writer(stack) {
      var found = String(stack).match(/(?:https?|blob):[^\s()]+/g) || [];
      for (var i = 0; i < found.length; i++) {
        var address = found[i].replace(/(:\d+){1,2}$/, '');
        if (address !== evidence.script && !/\/(subschema-check-trackers|tracker-check)(\.min)?\.js/.test(address)) return address;
      }
      return '';
    }
    function own(kind, name) {
      var key = evidence.banner().config.storageKey;
      return kind !== 'cookie' && (name === evidence.sessionKey || name === key || name.indexOf(key + ':') === 0);
    }
    function compareStored() {
      [['cookie', evidence.cookies], ['local', evidence.local], ['session', evidence.session]].forEach(function (pair) {
        var kind = pair[0];
        currentNames(kind).forEach(function (name) {
          if (own(kind, name) || stored.some(function (item) { return item.kind === kind && item.name === name; })) return;
          var write = evidence.writes.filter(function (item) { return item.kind === kind && item.name === name; })[0];
          var before = pair[1].indexOf(name) !== -1;
          stored.push({kind: kind, name: name, before: before, at: before ? null : write ? write.at : evidence.now(), by: write && !before ? writer(write.stack) : ''});
        });
      });
    }

    // --- consent at a time ------------------------------------------------------

    // Why a category was not allowed at a time, or '' when it was allowed.
    function refusal(at, categories) {
      if (at < evidence.startedAt) return 'before ' + evidence.name + ' started';
      var then = null, allowedEarlier = false;
      evidence.consent.forEach(function (entry) {
        if (entry.at > at) return;
        then = entry;
        if (categories.some(function (category) { return entry.state[category] === true; })) allowedEarlier = true;
      });
      if (then && categories.some(function (category) { return then.state[category] === true; })) return '';
      if (!then || !then.chosen) return 'before a choice';
      return allowedEarlier ? 'after a withdrawal' : 'after a rejection';
    }
    // For a finding with no category: only when it happened.
    function moment(at) {
      if (at === null) return 'already there';
      if (at < evidence.startedAt) return 'before ' + evidence.name + ' started';
      var chosen = evidence.consent.some(function (entry) { return entry.at <= at && entry.chosen; });
      return chosen ? 'after a choice' : 'before a choice';
    }

    // --- matching ---------------------------------------------------------------

    // Google's IDs are public and tell its products apart, so they are the one
    // URL parameter shown. Every other parameter is left out.
    function show(address) {
      var id = address.searchParams.get('id') || address.searchParams.get('tid') || '';
      return plain(address.hostname + address.pathname) + (/^(G|GT|AW|DC|GTM)-[A-Z0-9-]{1,30}$/i.test(id) ? ' ' + id : '');
    }
    function analyse() {
      var notes = [], settings = evidence.settings() || {}, banner = evidence.banner(), config = banner.config;
      var entries = readList(settings, config, notes);
      var siteHosts = list(settings.siteHosts).map(function (host) { return addressRule(host); }).filter(Boolean);
      var expected = addresses(settings.expected);
      var declared = list(config.declaration).map(function (row) {
        return {name: row.name, category: row.category, patterns: names(String(row.name).split(','))};
      });
      var counts = {site: 0, expected: 0, gtm: 0, old: 0}, containers = [];
      var unlisted = {}, tooEarly = {};

      function flag(group, key, item, when) {
        var found = group[key];
        if (!found) group[key] = {kind: item.kind, what: item.what, detail: item.detail, when: [when], count: 1, note: item.note || '', at: item.at};
        else { found.count++; if (found.when.indexOf(when) === -1) found.when.push(when); }
      }
      function listed(entry, item) {
        entry.seen.push(item);
        if (free(entry.categories) || item.at === null) return;
        var why = refusal(item.at, entry.categories);
        if (!why) return;
        var google = entry.vendor && /^google-/.test(entry.vendor.id) && item.kind !== 'cookie' && item.at >= evidence.startedAt;
        flag(tooEarly, entry.name + '|' + item.kind, {kind: item.kind, what: label(entry), detail: item.detail, at: item.at,
          note: google ? 'normal in Advanced Consent Mode, a fault in Basic' : ''}, why);
      }
      function checkOwn(address) {
        var script = null, endpoint = null;
        try { script = new URL(evidence.script); } catch (error) {}
        if (script && address.origin === script.origin && (address.pathname === script.pathname || /\/(subschema-check[^\/]*|consent-ui|tracker-check|consent-config)(\.min)?\.(js|css)$/.test(address.pathname))) return true;
        try { endpoint = window[config.aggregateNamespace] && window[config.aggregateNamespace].endpoint; } catch (error) {}
        // own: what the hosted banner's own server serves to the page.
        return [config.formspreeEndpoint, config.grantUrl, endpoint].concat(list(banner.own)).some(function (value) {
          return typeof value === 'string' && value !== '' && address.href.indexOf(value) === 0;
        });
      }
      var gtm = vendors.filter(function (vendor) { return vendor.id === 'google-tag-manager'; })[0];

      var previewing = stored.some(function (item) { return item.name === '__TAG_ASSISTANT'; });

      requests.forEach(function (request) {
        var address = request.address, item = {kind: request.kind, at: request.at, detail: show(address)};
        function hit(rules) { return rules.some(function (rule) { return addressMatches(rule, address); }); }
        if (checkOwn(address)) {
          // The tracker itself can be a tag manager tag, so it still counts as requested.
          entries.forEach(function (entry) { if (hit(entry.hosts)) entry.seen.push(item); });
          return;
        }
        if (gtm && hit(gtm.hosts)) {
          counts.gtm++;
          var id = /^GTM-[A-Z0-9]+$/.exec(address.searchParams.get('id') || '');
          if (id && containers.indexOf(id[0]) === -1) containers.push(id[0]);
          entries.forEach(function (entry) { if (entry.vendor === gtm) entry.seen.push(item); });
          return;
        }
        var owners = entries.filter(function (entry) {
          return hit(entry.hosts) || (entry.vendor && hit(entry.vendor.hosts))
            || (entry.tagId && evidence.tags.some(function (tag) { return tag.id === entry.tagId && tag.src === address.href; }));
        });
        if (owners.length) {
          // An address two listed vendors share is too early only if neither was allowed.
          var allowed = owners.filter(function (entry) { return free(entry.categories) || !refusal(item.at, entry.categories); });
          if (allowed.length) allowed.forEach(function (entry) { entry.seen.push(item); });
          else owners.forEach(function (entry) { listed(entry, item); });
          return;
        }
        var known = vendors.filter(function (vendor) { return hit(vendor.hosts); })[0];
        if (known) { item.what = known.name; flag(unlisted, 'vendor|' + known.id, item, moment(item.at)); return; }
        var host = address.hostname.toLowerCase();
        if (host === here || host.slice(-here.length - 1) === '.' + here || hit(siteHosts)) { counts.site++; return; }
        if (hit(expected)) { counts.expected++; return; }
        item.what = 'unknown';
        // An icon Tag Assistant's panel most likely loads. Not confirmed, so it is still reported.
        if (previewing && host === 'fonts.gstatic.com' && address.pathname.indexOf('/s/i/googlematerialicons/') === 0) item.note = 'probably the Tag Assistant panel, which only GTM Preview shows';
        flag(unlisted, 'host|' + host, item, moment(item.at));
      });

      stored.forEach(function (item) {
        // CHECK's own key from before its rename, left behind where the website names its own storageKey.
        if (item.kind !== 'cookie' && /^micro_consent_v2(:|$)/.test(item.name)) { counts.old++; return; }
        if (gtm && item.kind === 'cookie' && matchesName(gtm.cookies, item.name)) { counts.gtm++; return; }
        var area = {cookie: 'cookie', local: 'local storage', session: 'session storage'}[item.kind], field = item.kind === 'cookie' ? 'cookies' : 'storage';
        var row = {kind: area, at: item.at, detail: plain(item.name) + (item.by ? ', set by ' + plain(item.by.replace(/^https?:\/\//, '').replace(/[?#].*$/, '')) : '')};
        var declaration = declared.filter(function (entry) { return matchesName(entry.patterns, item.name); })[0];
        if (declaration) { listed({name: declaration.name, categories: [declaration.category], seen: []}, row); return; }
        var owners = entries.filter(function (entry) { return matchesName(entry.cookies, item.name) || (entry.vendor && matchesName(entry.vendor[field], item.name)); });
        if (owners.length) { listed(owners[0], row); return; }
        var known = vendors.filter(function (vendor) { return matchesName(vendor[field], item.name); })[0];
        row.what = known ? known.name : 'unknown';
        flag(unlisted, item.kind + '|' + item.name, row, moment(item.at));
      });

      var quiet = [], waiting = [], unchecked = [];
      entries.forEach(function (entry) {
        if (entry.seen.length) return;
        var what = label(entry);
        if (!entry.vendor && !entry.hosts.length && !entry.tagId) { unchecked.push(what); return; }
        var allowed = free(entry.categories) || entry.categories.some(function (category) { return banner.state[category] === true; });
        (allowed ? quiet : waiting).push(what);
      });
      function rows(group) { return Object.keys(group).map(function (key) { group[key].key = key; return group[key]; }).sort(function (a, b) { return (a.at === null ? -1 : a.at) - (b.at === null ? -1 : b.at); }); }
      return {unlisted: rows(unlisted), tooEarly: rows(tooEarly), quiet: quiet, waiting: waiting, unchecked: unchecked, counts: counts,
        containers: containers, notes: notes, banner: banner,
        seen: counts.gtm > 0 || entries.some(function (entry) { return entry.seen.length > 0; })};
    }

    // --- the report ---------------------------------------------------------------

    // Page text is always a value for %s, never the format, so an address can't
    // style or rewrite the console.
    function print(level, lines) {
      try { window.console[level]('%s', lines.join('\n')); } catch (error) {}
    }
    function describe(row, seconds) {
      return '  ' + row.kind + ': ' + (row.what === 'unknown' ? '' : row.what + ', ') + row.detail + (row.count > 1 ? ' (and ' + (row.count - 1) + ' more)' : '')
        + ', ' + (seconds && row.at !== null ? (row.at / 1000).toFixed(1) + ' s, ' : '') + row.when.join(' and ') + (row.note ? '. ' + row.note : '');
    }
    function reportNow() {
      timer = null; reported = true;
      compareStored();
      var found = analyse(), latest = evidence.consent[evidence.consent.length - 1], lines = [];
      function section(title, items) { if (items.length) lines.push('', title, items.join('\n')); }
      lines.push(evidence.name + ' tracker check: ' + plain(window.location.pathname) + ' ('
        + (found.banner.consentType === 'implicit_us' ? 'opt-out region' : 'opt-in region') + ', ' + (latest && latest.chosen ? 'choice made' : 'no choice made yet') + ')');
      lines.push(found.unlisted.length + ' unlisted, ' + found.tooEarly.length + ' listed but ran too early, '
        + (found.quiet.length + found.waiting.length) + ' listed but not requested');
      // Says what was looked at, so a clean report can't read as a clean website.
      if (!found.unlisted.length) {
        lines.push('', (found.seen ? 'NO UNLISTED TRACKERS FOUND: everything seen is in the settings' : 'NO KNOWN TRACKERS FOUND: nothing the check looks for was seen')
          + ' on this page, in this browser, with this consent choice.');
      }
      section('UNLISTED', found.unlisted.map(function (row) { return describe(row); }));
      section('LISTED, RAN TOO EARLY', found.tooEarly.map(function (row) { return describe(row, true); }));
      section('LISTED, NOT REQUESTED', found.waiting.map(function (what) { return '  ' + plain(what) + ', waiting for consent, as expected'; })
        .concat(found.quiet.map(function (what) { return '  ' + plain(what) + ', allowed but never requested: broken, blocked or not used on this page'; })));
      section('LISTED, NO ADDRESS TO CHECK', found.unchecked.map(function (what) { return '  ' + plain(what) + ', add its addresses to check it'; }));
      if (early) found.notes.push('The browser kept only its first requests, so some early ones may be missing.');
      try { if (window.navigator.serviceWorker && window.navigator.serviceWorker.controller) found.notes.push('A service worker runs on this website. Requests it sends don\'t appear here.'); } catch (error) {}
      section('NOTES', found.notes.map(function (note) { return '  ' + note; }));
      lines.push('', 'NOT FLAGGED: ' + found.counts.site + ' of the site\'s own, ' + found.counts.expected + ' expected, ' + found.counts.gtm + ' Google Tag Manager'
        + (found.containers.length ? ' (' + found.containers.join(', ') + ')' : '')
        + (found.counts.old ? ', ' + found.counts.old + ' old CHECK key (micro_consent_v2)' : ''));
      lines.push('NOT CHECKED: HttpOnly cookies, other companies\' cookies, inside iframes, other pages. This is not a scan of the website.');
      lines.push('Not seeing a tracker here does not guarantee there are none.');
      print('log', lines);
      found.unlisted.forEach(function (row) { told[row.key] = true; });
    }
    // After the first report, each new unlisted finding gets one line.
    function tell() {
      if (!reported || timer !== null) return;
      analyse().unlisted.forEach(function (row) {
        if (told[row.key]) return;
        told[row.key] = true;
        print('warn', [evidence.name + ' tracker check, new and unlisted:' + describe(row).slice(1)]);
      });
    }
    function reportSoon() {
      if (timer !== null) window.clearTimeout(timer);
      timer = window.setTimeout(reportNow, QUIET);
    }

    evidence.changed = function () { if (reported || timer !== null) reportSoon(); };
    watchRequests();
    compareStored();
    window.setInterval(function () {
      var before = stored.length;
      compareStored();
      if (!fresh && stored.length === before) return;
      fresh = false;
      tell();
    }, EVERY);
    if (document.readyState === 'complete') reportSoon();
    else window.addEventListener('load', reportSoon);
  }

  start(run);
})();
