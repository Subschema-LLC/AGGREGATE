# CHECK by Subschema: standalone privacy choices

CHECK by Subschema (called MicroConsent in this folder's file names and older
pages) is an optional, independent banner and preferences dialog. It can
run on a static website without the server, the built-in consent manager, Google,
Formspree or GRANT. Optional adapters connect its choices to the tracker/tag manager or
to Google Consent Mode signals. Install one consent manager per page.

**No compliance guarantee.** CHECK is a tool built with privacy best practices
in mind. It is not legal advice and does not guarantee compliance with the GDPR,
the CCPA/CPRA, CIPA or any other law. The organization that deploys it is
responsible for its website's compliance, with its own legal counsel reviewing
its configuration, privacy notice and cookie list. Read
[DISCLAIMER.md](DISCLAIMER.md) before you deploy.

**These examples are engineering guidance, not legal advice.** Choosing a region
or installing a banner does not establish compliance. The
[regional guide](../docs/CONSENT-REGIONS.md) explains conservative configurations,
reviewed exceptions, and limits. This option is separate from the built-in
`public/consent.js` / `AggregateConsent` implementation.

## Files and static installation

| File | Purpose |
| --- | --- |
| `consent-config.js` | Your settings: the one `SubschemaCheckConfig` object, with every option listed |
| `js/consent-ui.js` | Independent banner, preferences, remembered choices, optional request form |
| `css/consent-ui.css` | Standalone presentation; loaded relative to the core script |
| `js/aggregate-consent.js` | Optional tracker and tag-manager bridge |
| `js/gtm-consent-mode.js` | Optional Google Consent Mode signal adapter; never loads Google |
| `js/tracker-check.js` | The [tracker check](#tracker-check), a console report for testers; loaded only when someone turns it on |
| `tools/gtm-trackers.cjs` | Optional: writes the [tracker list](#fill-the-list-from-a-gtm-container) from a GTM container export |
| `DISCLAIMER.md` | No compliance guarantee: what CHECK is and isn't, and who is responsible for compliance |

Host the folder with its relative directories intact. Matching `.min.js` files
are optional; the readable sources work without a build.

Every setting lives in one object, `window.SubschemaCheckConfig`, in
`consent-config.js`. Edit that file, then load it **before** the core:

```html
<script src="/micro-consent-dropins/consent-config.js" defer></script>
<script src="/micro-consent-dropins/js/consent-ui.js" defer referrerpolicy="no-referrer"></script>
```

The file lists every option with its default; wording, colors and buttons are
commented out, so uncomment only what you change. Keep your edited copy when you
update the other files, and the defaults for anything you left commented out keep
improving. A separate file needs no inline script, so your Content Security
Policy needs no nonce or hash for configuration. If you prefer an inline
`<script>` that sets the same object, give it a nonce or hash; do not weaken your
policy to install a banner.

The core loads `../css/consent-ui.css` relative to its own script URL and carries
its nonce. If embedding the JavaScript inline, include the stylesheet explicitly.

### Load it from a CDN

Released versions are on npm as `@subschema-llc/check`, so jsDelivr and unpkg serve
them with no setup. The release file `dist/subschema-check.min.js` has the
stylesheet built in, so it is the only file to load. Pin an exact version and
add its integrity hash:

```html
<!-- Standalone -->
<script src="/consent-config.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/@subschema-llc/check@<version>/dist/subschema-check.min.js"
        integrity="sha256-<hash>" crossorigin="anonymous"
        referrerpolicy="no-referrer" defer></script>

<!-- Google Tag Manager mode, in <head> beside the GTM snippet -->
<script src="https://cdn.jsdelivr.net/npm/@subschema-llc/check@<version>/dist/subschema-check.min.js"
        integrity="sha256-<hash>" crossorigin="anonymous"
        referrerpolicy="no-referrer" async data-subschema-check-mode="gtm"></script>
```

`https://unpkg.com/@subschema-llc/check@<version>/dist/subschema-check.min.js` is
the same file with the same hash. Each release's notes on GitHub (tag
`consent-v<version>`) and its README on npm have these tags filled in with the
version and hash. A third-party CDN sees your visitors' IP addresses, so
hosting the file on your own domain is the better choice when you can. See
[`release/RELEASING.md`](release/RELEASING.md) for how releases are published.

| Setting | Default and rules |
| --- | --- |
| `name` | `'Privacy choices'`. Shown in the title; 1–120 bytes. |
| `privacyPolicyUrl` | `''`. An absolute HTTPS link to your privacy notice, or `''` for none. |
| `formspreeEndpoint` | `''`. A Formspree form for the [request form](#optional-privacy-request-form-formspree-or-grant). |
| `grantUrl`, `grantSiteKey` | `''`. A GRANT by Subschema install for the [request form](#optional-privacy-request-form-formspree-or-grant); both or neither, and never with `formspreeEndpoint`. |
| `categories` | `['analytics', 'functional', 'marketing']`. 1–10 unique lowercase names, including `analytics`. |
| `respectGpc` | `true`. See below. |
| `consentLifetimeDays` | `180`. 1–365. |
| `revision` | `'1'`. Change it when purposes or the notice change. |
| `storageKey` | `'check_consent_v1'`. Use a unique key per website on one origin. Older versions used `'micro_consent_v2'`; see "Older names" under [JavaScript API](#javascript-api). |
| `aggregateNamespace` | `'Aggregate'`. Used by the optional tracker bridge. |
| `text` | Default wording. Each key replaces one piece of text; see [wording, colors and buttons](#wording-colors-and-buttons). |
| `theme` | Default colors. Colors that fail the contrast check are left out with a console warning; the rest of the settings still apply. |
| `buttons` | `{show: ['reject', 'accept', 'manage'], reopen: 'bottom-left'}`. |
| `layout` | `'card'`. Or `'bar'`; see [layout and other tags](#layout-and-other-tags). |
| `externalTags` | `[]`. Tags your website loads itself; see [layout and other tags](#layout-and-other-tags). |
| `declaration` | `[]`. Cookies and similar storage, at most 100 rows; see [cookie declaration](#cookie-declaration). |
| `trackers` | `[]`. Trackers listed by built-in vendor or by name, at most 100; see [tracker list](#tracker-list). |
| `doNotSellLink` | `false`. `true` adds a "Do Not Sell or Share" link to the footers and its [view](#do-not-sell-or-share-view). |
| `termsAcceptance` | `false`. `{categories, sendToProvider}` lets the website record that a signed-in visitor accepted its terms; see [Terms acceptance for signed-in visitors](#terms-acceptance-for-signed-in-visitors). |
| `trackerCheck` | Off. `{value, siteHosts, expected, match, file}` turns on the [tracker check](#tracker-check) for testers. A mistake here only leaves the check off. |
| `gtmWaitMs` | `2000`. Only in [GTM mode](#google-tag-manager-mode): how long to wait for the template before this page config takes over; 0–30000. |

An unknown or invalid setting keeps every optional category denied and shows a
configuration error in the banner, so check the page after editing. There are two
exceptions: `theme`, where colors that fail are left out with a console warning and
the banner keeps its default colors, and `trackerCheck`.

Every optional category starts denied. Visitors can accept, reject, save a
selection, or reopen preferences. The preference record uses the configured
local-storage key, revision and lifetime. The default lifetime is 180 days;
1–365 days is an **operational review interval, not a legal consent-expiry rule**.
Increase `revision` when purposes or the notice change so earlier permission is
not silently reused. Use a unique storage key for independent website instances.
Storage failure does not turn missing permission into a grant.

The core does not install trackers, block scripts you have not marked, or infer a person's
country from their IP address or browser language. Its GPC support forces
`marketing: false` and `doNotSell: true` while a respected browser signal is active.
Neither the signal nor its absence grants analytics consent. Connect relevant
providers to the choice; a boolean alone does not fulfill every sale, sharing,
or targeted-advertising obligation.

## Google Tag Manager mode

The banner works on its own with the script tag above: it starts with
`window.SubschemaCheckConfig`, or with the built-in opt-in defaults when the page
sets none. Sites that configure it from the CHECK by Subschema GTM tag template add one
attribute to the same tag:

```html
<script src="/micro-consent-dropins/js/consent-ui.js" defer referrerpolicy="no-referrer"
  data-subschema-check-mode="gtm"></script>
```

With `data-subschema-check-mode="gtm"` the banner paints nothing and grants nothing
until the template's settings arrive. Any other value logs a console warning and
runs as if the attribute were absent. The older spelling `data-micro-consent-mode`
is still read.

- **Template settings win.** The template sends its settings with
  `['config', settings, {source: 'gtm'}]`. They replace the page config whole,
  once per page; a second one, or a `config` command without `{source: 'gtm'}`,
  is ignored with a console warning.
- **Fallback.** If the page also sets `SubschemaCheckConfig`, that config takes over
  after `gtmWaitMs` (default 2000 ms), for example when an ad blocker stopped GTM.
  With no page config the banner keeps waiting, denied, and logs one warning
  after 5 seconds.
- **Late settings switch in place.** If the template's settings arrive after the
  banner started (the fallback ran, or the page has the template but not the
  attribute, which logs a warning to add it), the banner re-renders inside its one
  root: never a second banner. A saved choice carries over when the storage key
  and revision match; categories the new settings leave out are withdrawn in one
  update. If the preferences dialog is open, the switch waits until it closes.
- **Invalid template settings** are ignored with a console error. In GTM mode the
  page config, or without one the denied error banner, starts at once.
- **Region comes only from configuration.** The banner never detects location.
  The template passes the region GTM resolved; a standalone page lists its own
  `regions`. Without them every visitor gets the opt-in banner. With two or more
  regions, the banner and the preferences both show a region choice with the
  configured `defaultRegion` preselected, so a visitor can correct a wrong
  location guess. Only a visitor's own pick is saved, and it wins over the
  default on later pages.

The template talks to the banner through `window.subschemaCheckQueue`, an array
used like `dataLayer`. Anything may push to it before or after the banner loads;
queued commands run in order, and later pushes run at once:

```javascript
(window.subschemaCheckQueue = window.subschemaCheckQueue || []).push(
  ['onChange', function (state) { /* same state as getState() */ }],
  ['alias', 'SiteConsent'], // also expose the API as window.SiteConsent
  ['open'],                 // open the preferences
  ['open', 'trackers', 'analytics'] // the tracker list at a category ('requests' for the form, 'california' for the Do Not Sell view)
);
```

`onChange` subscribes and hears the first state once the banner starts, or at once
if it already has. `alias` takes a plain identifier and never overwrites a global
the banner did not create.

## Cookie declaration

`declaration` lists the cookies and similar storage the site uses, kept by hand:

```javascript
declaration: [
  {name: '_ga', provider: 'Google', category: 'analytics',
   purpose: 'Distinguishes visitors for Google Analytics.', duration: '2 years'}
]
```

Every row needs exactly those five fields. `category` is a configured category,
or `necessary` for storage that needs no choice; `name`, `provider` and
`duration` are up to 120 bytes and `purpose` up to 1000. Any other shape is an
invalid setting.

The [tracker list](#tracker-list) shows each row under its category ("_ga
(Google, 2 years): Distinguishes visitors…"). On a cookie policy page, any element with the
`data-consent-declaration` attribute gets the full table, necessary storage
first, replacing what the element held:

```html
<div data-consent-declaration></div>
```

The table's wording uses the text keys `declarationCaption`, `declarationName`,
`declarationProvider`, `declarationCategory`, `declarationPurpose`,
`declarationDuration` and `declarationNecessary`. `categoryCookies` (which must
keep `{cookies}`) is still accepted but no longer shown: cookies moved from under
each checkbox to the tracker list. These keys are set in `SubschemaCheckConfig`
or the template; the server's wording settings do not include them yet.

## Tracker list

As in Aggregate's built-in banner, the preferences dialog has a **Trackers** view
whenever `trackers`, `externalTags` or `declaration` lists anything. It groups
what those settings name by category, "Runs without a consent choice" first,
and says whether each category is allowed now. It reads only the settings, so it
sends nothing.

```javascript
trackers: [
  {vendor: 'google-analytics'},
  {vendor: 'meta-pixel'},
  {vendor: 'hubspot', category: 'marketing'},
  {name: 'Chat widget', category: 'functional', url: 'https://chat.example/cookies'}
]
```

A row takes `vendor`, `name`, `category` and `url`:

- `vendor` names a [built-in vendor](#built-in-vendors) by id. The row then
  needs nothing else: the vendor's name, default category and cookie policy link
  fill in.
- `name` (up to 120 bytes), `category` (a configured category, or `necessary`)
  and `url` (an `https://` address) set those values for the row. Typed values
  win over the vendor's, so a row can rename a vendor, move it to another
  category or link your own page about it.
- A row without a built-in `vendor` needs `name` and `category`. An unknown
  vendor id with both still lists, so a template written for a newer list keeps
  working on an older banner.
- When a vendor's default category is not one of your `categories`, the whole
  config fails closed and the console names the row; set `category` on it.

Each tracker with a link shows a "Cookies and privacy" link after its name
(wording key `trackerListPolicy`). It opens the vendor's page in a new tab with
no referrer, so the visitor's choices stay put and the vendor is not told which
page sent them. Listing a tracker does not load or block it; use `externalTags`
or your tag manager's consent settings for that. A name in both `trackers` and
`externalTags` is listed once, with the first link any row gives it.

The banner cannot see the rest of your page or your GTM container, so the list
holds only what you type into these settings, and its intro says it may not be
complete.

Visitors reach it from "Trackers on this website" in the banner's footer (beside
"Make a privacy request" when a request form is set), and from "Trackers and
cookies" under each category that lists something, which opens the view at that
category. Each view has a **Back** button that returns to the preferences. Your own pages can open it, and the request form, without a script:

```html
<a href="#subschema-check-tracker-list">Trackers on this website</a>
<button type="button" data-subschema-check-tracker-list="marketing">Advertising trackers</button>
<a href="#subschema-check-privacy-request">Make a privacy request</a>
<button type="button" data-subschema-check-privacy-request>Privacy request</button>
```

A page address ending in either fragment opens it on load and when the fragment
changes. A hook whose view is off (nothing listed, or no request provider) leaves
the link alone. The wording keys are `trackerListLink`,
`requestLink`, `trackerListIntro`, `trackerListNoConsent`, `trackerListEmpty`,
`trackerListAllowed`, `trackerListDenied`, `trackerListCookies`,
`trackerListPolicy`, `trackerListBack` and `categoryTrackersLink`; `requestBack` labels
the request form's Back button and `regionLabel` the region choice. `trackersTab`,
`settingsLabel`, `preferencesTab` and `requestsTab` are still accepted but no
longer shown: the dialog's tabs became these footer links.

### Built-in vendors

[`vendors.json`](vendors.json) lists the trackers CHECK knows by id. Each
`policyUrl` is the vendor's own page about its cookies, or its privacy statement
where it has none, checked on the date in `checked`:

| `vendor` | Name | Default category |
| --- | --- | --- |
| `google-tag-manager` | Google Tag Manager | necessary |
| `google-analytics` | Google Analytics | analytics |
| `google-ads` | Google Ads | marketing |
| `youtube` | YouTube embedded videos | marketing |
| `meta-pixel` | Meta Pixel | marketing |
| `linkedin-insight-tag` | LinkedIn Insight Tag | marketing |
| `microsoft-clarity` | Microsoft Clarity | analytics |
| `microsoft-advertising` | Microsoft Advertising (UET tag) | marketing |
| `hubspot` | HubSpot tracking code | analytics |
| `tiktok-pixel` | TikTok Pixel | marketing |
| `pinterest-tag` | Pinterest Tag | marketing |
| `snap-pixel` | Snap Pixel | marketing |
| `x-pixel` | X Pixel | marketing |

The default category is a starting point, not advice for your site: check how
each tool is set up and set `category` on the row where it differs. The list is
written by hand from each vendor's own pages; no third-party cookie database is
copied into it.

The file is plain JSON for other scripts to read (the npm package ships it as
`src/vendors.json`):

```json
{
  "version": 1,
  "vendors": [
    {"id": "google-analytics", "name": "Google Analytics", "provider": "Google",
     "category": "analytics", "policyUrl": "https://policies.google.com/technologies/cookies",
     "policyKind": "cookies", "checked": "2026-12-16"}
  ]
}
```

`id` is 1 to 64 of `a-z`, `0-9` and `-`; `policyKind` is `cookies` or
`privacy`; `checked` is `YYYY-MM-DD`. The banner carries a copy of the id, name,
category and link, so it stays one file with nothing to fetch. After editing
`vendors.json`, run `npm run sync:check-vendors` (or
`node scripts/sync-check-vendors.cjs`) to check it and update that copy; the
tests fail while the two differ.

### Tracker check

The tracker list is kept by hand, so it can miss things. The tracker check compares
it with what one page really requests and stores, and prints the differences in
the browser's console. It is for testers and is off until you give it a value:

```javascript
trackerCheck: {
  value: 'spring-check',                  // 1-64 letters, digits, - or _
  siteHosts: ['cdn.example.net'],         // also the site's own
  expected: ['fonts.gstatic.com'],        // known, not a tracker
  match: [{tracker: 'Acme Chat', hosts: ['widget.acme.example'], cookies: ['acme_*']}]
}
```

Open a page with `?check_trackers=spring-check` and look at the console. The check
stays on in that tab until you close it, change the value or open a page with
`?check_trackers=off`. Put the parameter before any `#` in the address: after it, it
has no effect, and the console says so. In GTM mode the CHECK template has the same fields and sends them as
their own command, `['trackerCheck', settings, {source: 'gtm'}]`, because a banner from
before this feature rejects a config with a setting it doesn't know.

**It is not a scanner.** It sees one page, in your browser, with your consent
choice. It can't see HttpOnly cookies, cookies on other companies' domains,
anything inside another company's iframe, or requests a service worker sends.
A clean report means nothing unlisted was seen on that page, that time. It says "NO
UNLISTED TRACKERS FOUND" when something you list was seen, or "NO KNOWN TRACKERS
FOUND" when nothing was, and every report ends with "Not seeing a tracker here
does not guarantee there are none." Don't use one as evidence of compliance.

For a fair test, use a private window without an ad blocker and load the page
three times: with no choice, after rejecting and after accepting.

- **Unlisted:** requests, cookies and storage keys that no row covers. A vendor
  the check knows is named, such as Hotjar; anything else is shown by address.
- **Listed, ran too early:** before CHECK started, before a choice, after a
  rejection or after a withdrawal. Google tags in Advanced Consent Mode run
  before a choice by design.
- **Listed, not requested:** waiting for consent, which is right, or allowed but
  never seen.
- **Listed, no address to check:** the row is a name the check has no rule for.
  Add its addresses in `match`.
- **Not flagged:** counted only. The website's own addresses, those in `expected`, Google
  Tag Manager itself (its preview's `__TAG_ASSISTANT` cookie included), and the
  `micro_consent_v2` record an older version of this banner left behind.

GTM Preview adds its own panel to the page. An icon from `fonts.gstatic.com` that it
probably loads is still listed, with a note, because that is not confirmed.

How it matches: `trackers` rows by vendor, or by a name the check knows;
`externalTags` rows by the script the banner started; `declaration` rows by
cookie name, where `*` stands for a part that changes (`_ga_*`); and `match` rows by
the addresses and names you type. An address is a host, which covers its
subdomains, with an optional path start: `pay.example/js/`. "Requested" doesn't
mean "loaded": browsers don't tell a page whether another company's file arrived.

**What it does to the page.** Anyone can read the value in your page or
container, so it is a switch and not a password. The check never changes consent, never blocks a
tag and sends nothing. While it is on it notes cookie and storage writes, keeps
one `sessionStorage` key (`subschema_check_trackers`) and loads
`js/tracker-check.js`. It never prints cookie values, storage values or URL
parameters, except Google's public tag IDs. Visitors without the parameter don't
download that file. `siteHosts`, `expected` and `match` are readable in the page, so put
no internal notes in them.

In a release the file is `subschema-check-trackers.min.js`. Host it in the same folder
as the banner, from the same release: the banner carries its integrity hash and
runs no other version. If your build merges the banner into another file, or the
banner's address has no file name, set `file` to the checker's address. On another
domain that server must allow cross-origin loading, and your Content Security
Policy must allow the file.

Vendor addresses and cookie names are in `tracker-rules.json`; after editing it, run
`npm run sync:check-vendors`. The rules come from the export script's addresses, vendors'
own cookie pages where `cookiesFrom` says `vendor`, and general knowledge where it says
`unverified`. **None has been checked against recorded traffic yet**, so expect some
wrong flags. A vendor that moves to a new address shows up as unlisted.

### Fill the list from a GTM container

`tools/gtm-trackers.cjs` (Node 18 or later, no packages) writes these rows from
a GTM container export, so you don't have to type one row per tag. It runs on
your computer, reads local files only and sends nothing.

1. In GTM, open **Admin > Export Container**, pick the workspace or version you
   publish, and save the JSON file.
2. Run the script on it:

   ```sh
   node micro-consent-dropins/tools/gtm-trackers.cjs GTM-XXXXXXX_workspace.json
   ```

   The report lists one row per vendor and category, the tags each came from,
   and what needs you.
3. Use the rows one of two ways:
   - **CHECK GTM template:** add `--write-container filled.json`. It writes a
     copy of the export in which only the CHECK tag's "Trackers the site runs"
     table changes: rows already in that table stay first, exactly as typed,
     and new vendors follow. A vendor already in the table, by vendor id or
     name, is not added again, so the table still adds to and overrides the
     script. When the template's table has a Vendor column, a new row picks
     the vendor and leaves Name and Policy link blank, so the banner uses the
     vendor's own; Category is typed only when it differs from the vendor's
     default. An older table without that column gets the vendor's name and
     category instead. Import the
     file with **Admin > Import Container**, into a new workspace, with
     **Merge** and **Overwrite conflicting tags, triggers and variables**, and
     check the change list GTM shows before you publish. If the container has
     more than one CHECK tag, name one with `--check-tag "Tag name"`.
   - **Page config:** `--format page` prints the rows as JSON for
     `SubschemaCheckConfig.trackers`: `{vendor: 'google-analytics'}`, with
     `category` only where it differs from the vendor's default, so the banner
     fills in the name and the cookie policy link.

How it matches: GTM's built-in tag types (GA4, Google Ads, Conversion Linker,
Floodlight, LinkedIn Insight, Microsoft Advertising, Hotjar, Pinterest and
others), the Google tag by its tag ID (`G-`, `AW-`, `DC-`, also through a
Constant variable), and Custom HTML, Custom Image and custom template code by
the vendor's own script or pixel address (`connect.facebook.net`, `clarity.ms`,
`analytics.tiktok.com` and so on). Vendor ids, names and default categories come
from [`vendors.json`](#built-in-vendors) (`--vendors` reads another file in the
same shape). A tag matched to a vendor that isn't in that list yet, such as
Hotjar, goes to "Needs you" with the id it matched. A tag's **Consent Settings >
Additional consent checks** set its category (`ad_*` types are `marketing`,
`analytics_storage` is `analytics`, `functionality_storage` and
`personalization_storage` are `functional`, the strictest wins); a tag without
them takes the vendor's category. A vendor whose tags need different categories
is listed under each. The container itself is listed as Google Tag Manager,
`necessary` (`--no-gtm` leaves it out).

It never guesses. These are left out and listed under "Needs you": a tag it
can't match, such as a Custom HTML tag that only pushes to the data layer; a
Google tag whose ID comes from a variable other than a Constant; a vendor
missing from the vendor list; and a category the banner doesn't have (map it
with `--category marketing=advertising`). Paused tags and tags with no firing
trigger, which never run, are skipped; tags run by another tag's sequence are
kept. Scripts the site loads outside GTM aren't in the export, so add those by
hand. Rerun it whenever the container's tags change. `--format json` prints
everything as JSON for other tools.

## Wording, colors and buttons

These work like the [built-in banner's](../docs/CONSENT-MANAGER.md), with the
same rules:

- **`text`** replaces wording, as plain text: HTML is shown as typed. Labels allow
  120 UTF-8 bytes and paragraphs 1,000, without line breaks. `{name}` in `title`
  becomes `name`, and `{days}` in `storageNotice` becomes `consentLifetimeDays`.
  `details` is a list of up to four extra banner paragraphs (`[]` for none), and
  `categories` maps category names to labels. Every key, including the request
  form's, is listed in `consent-config.js`. The defaults describe what the banner
  and connected tools actually do; keep replacements accurate.
- **`theme`** sets `background`, `text`, `accent` (links, focus, checkboxes),
  `border`, `buttonBackground`, `buttonText` and `buttonBorder` as `'#RRGGBB'`.
  Text, links and button labels need 4.5:1 contrast against their background,
  and buttons need a background or border with 3:1 against the banner; colors
  left out count at their defaults. Colors that fail are left out as a set, with
  a console warning that gives the ratio. Every button shares these colors, so no
  choice is styled to look preferred.
- **`buttons.show`** lists the banner's buttons in order, from `'reject'`,
  `'accept'` and `'manage'` (which opens the preferences). `reject` is required,
  plus `accept` or `manage`. The preferences dialog shows the same buttons with
  **Save** in place of **Manage**.
- **`buttons.reopen`** places the button that reopens the banner once it is
  closed: `'bottom-left'` (the default), `'bottom-right'`, or `'hidden'`. If you hide it, link to `SubschemaCheck.open()`
  from every page, for example in your footer; withdrawing must stay as easy as
  consenting.
- **Consent behavior** works as in the built-in banner:
  - `consentType` is `'explicit_eu'` (the default), `'explicit_us'` or `'implicit_us'`.
  - `closeButton` is `'reject'`, `'dismiss'` or `'hidden'`.
  - `defaultGranted` lists the categories allowed before a choice in `implicit_us`.
  - `defaultRegion` picks the starting region.

  Each region can set its own `consentType`, `closeButton` and `defaultGranted`.
  By default the close button (×) rejects every optional category in
  `explicit_eu`, and closes the banner for the browser tab's session without a
  choice in the US styles. A respected Global Privacy Control signal withholds
  every default grant. The types and the close button's wording keys (`dismiss`,
  `dismissReject`) are described in the
  [built-in banner's guide](../docs/CONSENT-MANAGER.md#consent-behavior).

## Layout and other tags

**`layout`** is `'card'` (the default), a card in the bottom-right corner, or
`'bar'`, a full-width bar across the bottom of the window. On wide screens the
bar puts the buttons to the right of the text; on phones they sit below it. The
reopen button appears once the banner is closed. The banner, preferences dialog
and reopen button use the same look and default colors as Aggregate's built-in
banner (Consent manager lite), so a website can switch between them without a
visible change.

**`externalTags`** lists scripts your website loads itself, outside a tag
manager: an advertising pixel in your theme, a chat widget, a script a plugin
adds. Each has an `id` (1–64 letters, digits, underscores or hyphens, beginning
with a letter), the `name` visitors see, and a `category` from `categories`. Up
to 30 are allowed.

```javascript
categories: ['analytics', 'functional', 'marketing'],
externalTags: [
  {id: 'meta-pixel', name: 'Meta Pixel', category: 'marketing'},
  {id: 'chat', name: 'Support chat', category: 'functional'}
],
```

The preferences dialog names each tag under its category, using the
`categoryTags` wording (`'Includes: {tags}'`, which must keep `{tags}`). To hold
a script back until its category is allowed, change its `type` to `text/plain`
and add the tag's ID:

```html
<script type="text/plain" data-consent-tag="meta-pixel" src="https://connect.facebook.net/en_US/fbevents.js"></script>
<script type="text/plain" data-consent-tag="meta-pixel" nonce="YOUR_NONCE">fbq('init', '123');</script>
```

The browser does not run a `text/plain` script. Once the visitor allows the
category (or an `implicit_us` default allows it), the banner replaces each
waiting script with a real one, in page order, keeping its attributes and
nonce. A script with `src` and no `async` attribute finishes loading before the
next one starts, so a loader runs before the code that uses it. Only IDs listed
in `externalTags` ever start; a listed tag in a category the banner does not ask
about is a configuration error. Marketing stays held back while a respected
Global Privacy Control signal or the visitor's opt-out is active.

Withdrawal cannot stop a script that already ran: it keeps running until the
visitor reloads the page, and its cookies stay until the provider or your site
removes them. The banner holds back only `script` elements you mark; embedded
frames such as videos and maps, and scripts other code adds later, are not
covered.

## dataLayer events and page views

If the page has a `window.dataLayer` array, as Google Tag Manager creates, the
banner pushes two events to it, after its own Consent Mode update:

- `check_consent_ready`: **once per page load**, as soon as the banner knows the
  consent state (a saved choice, the region's defaults, or the GTM or page
  settings). It is never pushed again on that page, so it is safe as a page view
  trigger.
- `check_consent_update`: after that, each time the state changes: a choice,
  a withdrawal, a choice made in another tab, a region change before any choice,
  a new GTM config, an expired choice, or a Global Privacy Control change.
  Saving the same choices again pushes nothing.

```javascript
{event: 'check_consent_ready',
 check_consent: {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false},
 check_consent_mode: {analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
   functionality_storage: 'denied', personalization_storage: 'denied', security_storage: 'granted'},
 check_consent_page_view_id: '3f9c0b1e7a5d4c2b8e6f0a1d2c3b4a59'}

{event: 'check_consent_update',
 check_consent: {analytics: true, functional: false, marketing: false, doNotSell: false, gpc: false},
 check_consent_previous: {analytics: false, functional: false, marketing: false, doNotSell: false, gpc: false},
 check_consent_newly_granted: {analytics: true, functional: false, marketing: false},
 check_consent_reason: 'choice', // choice, other_tab, region, config, expired or browser_signal
 check_consent_mode: {analytics_storage: 'granted', /* … */},
 check_consent_page_view_id: '3f9c0b1e7a5d4c2b8e6f0a1d2c3b4a59'}
```

`check_consent_newly_granted` is true for a category only the first time it goes
from denied to granted on this page. A category granted in the ready event, or
granted earlier on the page, is never flagged again, so a visitor who grants,
withdraws and grants again sets it once. `check_consent_mode` uses the same
mapping as the GTM template's Consent Mode updates.

`check_consent_page_view_id` is 32 random hex digits, the same on the ready
event and every update from one page load and new on the next. It is never
stored and identifies no visitor or device. Send it with page views to spot
duplicates (see below).

No `dataLayer` is created when the page has none. If GTM's snippet comes after the
banner's script, the ready event is pushed once the page is parsed, or at the
latest when it loads. Opening the banner, the tracker list or the request form
pushes nothing.

### Page views in GA4

Which trigger you need depends on how the GA4 tag treats consent:

- **Advanced Consent Mode** (the Google tag fires while `analytics_storage` is
  denied and sends cookieless pings; GTM's default for Google tags). Fire the
  page view on `check_consent_ready` alone, or on GTM's own page view trigger,
  and add nothing for later grants. Google reports that GA4 reprocesses the
  denied hits from the same page once consent is granted there, so a second page
  view on the update would be counted twice.
- **Blocked until granted** (Basic Consent Mode, or the tag's *Require additional
  consent* set to `analytics_storage`, or a non-Google analytics tag). Use two
  Custom Event triggers on the same tag:
  1. Event name `check_consent_ready`, with the Data Layer Variable
     `check_consent.analytics` equal to `true`.
  2. Event name `check_consent_update`, with the Data Layer Variable
     `check_consent_newly_granted.analytics` equal to `true`.

  A visitor who already allowed analytics gets the page view from the first
  trigger; one who allows it later on the page gets it once from the second.
  The two can't both fire on one page view.

### Find duplicate page views with the page view ID

1. In GTM, add a Data Layer Variable named `check_consent_page_view_id` (version 2).
2. In the GA4 tag that sends the page view, add an event parameter
   `page_view_id` set to that variable.
3. In GA4, go to Admin, then Data display, then Custom definitions, and create a
   custom dimension with the Event scope and the event parameter `page_view_id`.
   GA4 starts filling it from the day you create it, not for earlier data.
4. In the BigQuery export, any `page_view_id` with more than one `page_view` is a
   duplicate:

```sql
SELECT (SELECT value.string_value FROM UNNEST(event_params) WHERE key = 'page_view_id') AS page_view_id,
       COUNT(*) AS page_views
FROM `project.analytics_123456789.events_*`
WHERE event_name = 'page_view'
GROUP BY page_view_id
HAVING page_view_id IS NOT NULL AND COUNT(*) > 1
```

Each page load has its own ID, so GA4's standard reports group it under
"(other)" on busy sites. Use it in BigQuery or in explorations, not as a report
dimension.

Don't also trigger page views on a plain `check_consent_update` without the
`newly_granted` condition: it can repeat on one page.

**`micro_consent_update` was removed.** Earlier builds also pushed this event with
the first state and every change. The banner no longer pushes it. If a container
still has a trigger on `micro_consent_update`, move page view triggers to
`check_consent_ready` as above, and tags that should follow each change to
`check_consent_ready` plus `check_consent_update`. The consent state is in
`check_consent` (same fields as the old `micro_consent`).

## Connect the tracker and tag manager

Load the separate bridge when using those products:

```html
<!-- consent-config.js and the core script appear first, as above. -->
<script src="/micro-consent-dropins/js/aggregate-consent.js" defer referrerpolicy="no-referrer"></script>
<script src="https://analytics.example.com/tms-lite/sites/SITE_ID/lib.js?min=1" defer referrerpolicy="no-referrer"></script>
```

Use your configured tracker namespace in `aggregateNamespace`. The adapter
establishes the initial tracker choice, forwards later enhanced-consent changes,
and supplies category choices to the tag manager. It does not load the tracker.
Do not also load the built-in consent-manager URL or another banner on that page.

For **no measurement before consent**, enable the tag manager and configure the
tracker script with `consent: analytics`. Remove direct tracker tags, including
copies installed through GTM. The complete
[global](examples/global.yaml), [EU/EEA](examples/eu-eea.yaml),
[UK](examples/uk.yaml), [Canada](examples/canada.yaml), and [US](examples/us.yaml)
per-site YAML examples all use this conservative gate. They intentionally use the
same opt-in behavior; their comments and the regional guide explain different
review obligations. They do not automatically detect or apply a legal regime.

The tag container can load before a choice, but its gated tracker tag cannot.
The tracker URL uses `consent=0`; an actual affirmative analytics choice supplied
by the bridge permits enhanced mode when the tracker loads. Do not use
`consent: none` when the promised behavior is no measurement before a choice.

**Withdrawal needs a distinction:** `setConsent(false)` on an already loaded
tracker removes its identifiers and returns it to anonymous collection. It does
not stop every event or erase history. To stop all measurement with the script
load gate, withdraw the choice and reload the page; the denied tag then remains
unloaded. Arrange that reload in your integration when promising an immediate
stop. Already loaded third-party code also needs provider-specific stop/cleanup
handling. The server's collection kill switch and sensitive-path exclusions
remain independent protections for both privacy modes.

## Optional Google Consent Mode signals

Load `js/gtm-consent-mode.js` **synchronously before any GTM/Google loader** so its
denied defaults are established first. Load the core normally afterward. For
example, if your site separately installs GTM:

```html
<!-- The consent-config.js script tag comes before these lines. -->
<script src="/micro-consent-dropins/js/gtm-consent-mode.js" referrerpolicy="no-referrer"></script>
<!-- Your separately reviewed Google/GTM integration goes here, if used. -->
<script src="/micro-consent-dropins/js/consent-ui.js" defer referrerpolicy="no-referrer"></script>
```

This adapter sends default/update consent signals through `gtag`/`dataLayer`;
it **never downloads Google or a GTM container**. Signals are not a script blocker.
Loading Google with denied storage may still allow requests under the provider's
configuration. If no provider contact before permission is required, separately
gate the provider's loader. Review each tag's consent checks, network behavior,
retention and international transfers. This is not an IAB TCF implementation or
a certification that a provider honors the choices.

## Do Not Sell or Share view

With `doNotSellLink: true`, the banner's and the preferences' footers get a "Do
Not Sell or Share My Personal Information" link. It opens a view inside the
banner, the way the privacy request form does, that:

- starts with whether this browser has opted out. Opted out is a filled panel with
  a check mark, which also says how to undo it, or that the browser's Global
  Privacy Control signal is why (it counts as an opt-out when `respectGpc` is on);
- says which categories an opt-out turns off (in CHECK, `marketing` when it is
  configured);
- has a button that records the opt-out (`doNotSell: true`, marketing denied)
  and keeps every other category as it was. The view stays open and shows the
  result, and the button goes away once it would change nothing;
- has a Back button and, when a request
  form is set, a link that opens the form with "Opt out of sale, sharing, or targeted advertising"
  chosen.

```html
<a href="#subschema-check-do-not-sell">Do Not Sell or Share My Personal Information</a>
<button type="button" data-subschema-check-do-not-sell>Do Not Sell or Share</button>
```

A page address ending in that fragment opens the view, as the other hooks do;
with `doNotSellLink` off the hooks are left alone. The queue takes
`['open', 'california']` and the API `openDoNotSell()`. The wording keys are
`doNotSellLink`, `doNotSellTitle`, `doNotSellIntro`, `doNotSellCategories` (must
keep `{categories}`), `doNotSellNoCategories`, `doNotSellOptedOut`,
`doNotSellNotOptedOut`, `doNotSellUndo`, `doNotSellGpc`, `doNotSellScope`, `doNotSellButton`,
`doNotSellRequest` and `doNotSellBack`.

The opt-out is saved in this browser only, and the view says so. Whether a
website needs this link, and whether its wording and connected tools meet any
law, is for the website's operator and their counsel to decide: CHECK does not
guarantee compliance (see [DISCLAIMER.md](DISCLAIMER.md)).

## Terms acceptance for signed-in visitors

A website whose visitors sign in and accept its terms can tell the banner so,
as Aggregate's built-in banner can. After a signed-in visitor accepts, the
website's page calls `SubschemaCheck.recordTermsAcceptance()` with the version
of the terms. The banner then:

- allows the categories accepting the terms allows (analytics unless
  `termsAcceptance.categories` names others), keeps the visitor's other choices
  and their opt-out, and saves the result like any other choice;
- keeps a receipt in this browser: a random receipt ID, the terms version, the
  time, the categories allowed and any withheld;
- when the Aggregate tracker is on the page (`aggregateNamespace`), sends it a
  `terms_accepted` event with no visitor or session ID;
- with `sendToProvider: true`, sends the acceptance, with the email address the
  page passes, to the [request form's provider](#optional-privacy-request-form-formspree-or-grant):
  Formspree gets the fields `request_type` (`terms_accepted`), `email`,
  `terms_version`, `categories`, `receipt_id` and `accepted_at`; GRANT gets the
  same as JSON at `{grantUrl}/intake/consent-records`;
- fires `subschema-check:terms-accepted` on `document` with the receipt, so the
  website can store it with the visitor's account.

```javascript
window.SubschemaCheckConfig = {
  // ...
  formspreeEndpoint: 'https://formspree.io/f/yourFormId',
  termsAcceptance: {categories: ['analytics'], sendToProvider: true}
};

// After the visitor signs in and accepts the terms on your page.
SubschemaCheck.recordTermsAcceptance({
  termsVersion: '2026-12',          // 1-64 letters, digits, . : _ or -
  email: 'pat@example.com',         // optional; sent only to the provider, never kept in the browser
  categories: ['analytics']         // optional; a subset of termsAcceptance.categories
}).then(function (receipt) {
  // receipt.receiptId, termsVersion, acceptedAt, categories, withheld, and
  // sent: {aggregate: 'sent' | 'queued' | 'unavailable', provider: 'sent' | 'failed' | 'no_email' | 'off'}
});
```

`termsAcceptance.categories` must name categories the banner asks about, and
`sendToProvider` needs `formspreeEndpoint`, or `grantUrl` and `grantSiteKey`;
anything else fails closed like the other settings. A terms version is recorded
once per browser: a later call with the same version returns the first receipt
with `repeated: true` and changes nothing, so the visitor's later choices stand.
The method rejects before the settings arrive, when `termsAcceptance` is off,
and when the version, email address or categories are not valid.

Global Privacy Control and the visitor's own opt-out keep marketing off here as
everywhere else in CHECK, so it lands under `withheld`. Aggregate's built-in
banner does the same. The `terms_accepted` event keeps its `terms_version` and
`terms_categories` properties only when the Aggregate data model defines both
with `consent_required: false`. GRANT must offer the consent records intake
before sending to it does anything useful; until then the receipt's `provider`
reads `failed`.

The receipt shows what the browser recorded. It is not proof of who accepted.
Whether accepting the terms is a valid basis for allowing any category is for
the website's operator and their counsel to decide: CHECK does not guarantee
compliance (see [DISCLAIMER.md](DISCLAIMER.md)).

## Optional privacy-request form (Formspree or GRANT)

The banner can offer a **Privacy request** view, opened from "Make a privacy
request" in the footer, whose form sends a visitor's
request to one provider you choose: your own **Formspree** form, or your
**GRANT by Subschema** install. Leave `formspreeEndpoint`, `grantUrl` and
`grantSiteKey` all `''` to leave the form off. Setting Formspree and GRANT
together, or only one of the two GRANT settings, is a configuration error: like
any invalid setting, it keeps every optional category denied and shows no form.
These settings are public browser configuration, not secrets.

```javascript
// Formspree:
formspreeEndpoint: 'https://formspree.io/f/xyzabcde',
// or GRANT:
grantUrl: 'https://grant.example.com',
grantSiteKey: 'gsk_0123456789abcdef0123456789abcdef01234567',
```

Nothing is sent until a visitor submits the form, and opening the view is not a
consent choice. A submission is one `POST` request without cookies or other
credentials. It does not add page addresses, tracker IDs, website tokens,
consent records, event data or any identifier, and the form stores nothing in
the browser. Visitors should not include passwords, financial details or other
unnecessary sensitive information in their message.

| Provider | Address | What it receives | Success | CSP `connect-src` |
| --- | --- | --- | --- | --- |
| Formspree | `formspreeEndpoint` | Form fields `email`, `request_type` (`access`, `delete`, `correct` or `opt-out`) and `message`, with `Accept: application/json` and no referrer | Any `2xx` | `https://formspree.io` |
| GRANT | `grantUrl` + `/intake/privacy-requests` | JSON `{"site_key", "kind", "email", "name", "details", "website"}` with only your website's origin as referrer (see below) | `202` only | Your GRANT install's origin, for example `https://grant.example.com` |

With either provider, a failed request keeps what the visitor typed so they can
try again, and a successful one clears it.

### Formspree

Create your own Formspree form and supply its exact HTTPS endpoint:
`https://formspree.io/f/ID`, with the actual alphanumeric ID. URLs on other hosts,
query strings, fragments and credentials are rejected. No placeholder endpoint
is sent anywhere.

Formspree is a **third-party recipient** and handles the network request,
including ordinary connection metadata such as the submitter's IP address.
Disclose that recipient and review its terms, account retention, recipient
location, security, activation requirements and spam controls. Formspree does
not confirm the requester's email address. Test your own endpoint and delivery
before offering it to visitors.

### GRANT by Subschema

GRANT is a separate consent-first CRM. Set `grantUrl` to your GRANT install's
absolute HTTPS address (a path is allowed; credentials, a query or a fragment
are not, and a trailing slash is removed) and `grantSiteKey` to the public site
key GRANT issued for this website: `gsk_` followed by 40 lowercase hexadecimal
digits. The key only lets the website origins GRANT lists for it submit
requests, so **list this website's origin for the key in GRANT** (GRANT's
`intake-site:add` command) and keep that list to your own origins.

The form posts to `grantUrl` followed by `/intake/privacy-requests`, with
`Content-Type: application/json`, `mode: 'cors'`, `credentials: 'omit'`,
`cache: 'no-store'` and `referrerPolicy: 'strict-origin'`:

```json
{"site_key": "gsk_…", "kind": "opt_out", "email": "visitor@example.com", "name": "", "details": "Their message", "website": ""}
```

`kind` is the type the visitor chose, with **opt-out** sent as GRANT's
`opt_out`. `details` is their message (up to 2,000 characters), empty when left
blank. This form has no name field, so `name` is always empty. `website` is a
hidden field people never see or reach with the keyboard; it stays empty unless
a bot fills it, and GRANT then drops the request.

GRANT answers `202` once it has emailed the requester a link to confirm the
request; nothing is acted on until they open it, and the form says so. When
GRANT refuses a request (`422`, for example an invalid email address), the form
shows GRANT's explanation as plain text. Any other answer, including `200`, or
no answer, counts as a failure.

### Wording for each provider

The request form's wording names its provider. `requestDisclosure`,
`requestSending` and `requestSent` name Formspree and show only with Formspree.
With GRANT, `requestGrantDisclosure`, `requestGrantSending` and
`requestGrantSent` take their places: they name this website's GRANT install,
say that a confirmation link is emailed, and say that no identifier or page
address is added. A Formspree wording change therefore never shows with GRANT,
or the other way round. Both sets can be changed in `text` and per region.

### What a request does not do

A successful submission means the request was sent. It does not verify the
requester's identity (beyond GRANT's email confirmation), erase analytics data,
complete an access/export request, or satisfy the operator's response duties.
Your organization must receive, authenticate where appropriate, evaluate,
fulfill and respond to requests through its own process. Do not treat sending
this form as the sole way to change browser choices: those controls work
immediately without submitting a request.

## JavaScript API

```javascript
// Fresh state: configured category booleans plus doNotSell and gpc.
const current = window.SubschemaCheck.getState();

// Replace category choices; only true grants permission. Omitted categories deny.
// Omitting doNotSell preserves an existing visitor opt-out.
window.SubschemaCheck.setConsent({analytics: true, functional: false, marketing: false});

// Receive later changes; inspect getState() separately for the initial state.
const unsubscribe = window.SubschemaCheck.subscribe(function (choices) {
  // Apply choices to your own explicitly connected libraries.
});
window.SubschemaCheck.open();
window.SubschemaCheck.openRequests(); // Request UI is available only with a valid endpoint.
window.SubschemaCheck.openPrivacyRequest(); // The same, by the built-in banner's name.
window.SubschemaCheck.openTrackerList('marketing'); // The tracker list, optionally at a category.
window.SubschemaCheck.openDoNotSell(); // The Do Not Sell or Share view, when doNotSellLink is true.
window.SubschemaCheck.recordTermsAcceptance({termsVersion: '2026-12'}); // When termsAcceptance is set; a Promise of the receipt.
window.SubschemaCheck.getTermsReceipt(); // The terms receipt saved in this browser, or null.
unsubscribe();
```

**Older names.** Pages written for MicroConsent keep working: `window.MicroConsent`
is the same object as `window.SubschemaCheck`, `window.MicroConsentConfig` is read
when `window.SubschemaCheckConfig` is absent (with both set, the new one wins and
a console warning says so), `window.microConsentQueue` takes the same commands,
and `data-micro-consent-mode` is read like `data-subschema-check-mode`. The
`micro-consent-ready` page event and the file names are unchanged. The server's
install scripts still set `window.MicroConsentConfig`.

Two older names are gone:

- The `micro_consent_update` dataLayer event; see
  [dataLayer events and page views](#datalayer-events-and-page-views).
- The default storage key `micro_consent_v2`, now `check_consent_v1`
  (`check_consent_v1:<site-id>` in the server's install scripts). Choices saved
  under the old key are not carried over, so every visitor is asked again, and
  the banner removes the old record when it loads. A site that wants to keep
  existing visitors' choices can set `storageKey: 'micro_consent_v2'`; the banner
  never removes the key it is using.

Commands sent through `window.subschemaCheckQueue` are described under
[Google Tag Manager mode](#google-tag-manager-mode). Before the banner starts (GTM
mode, waiting), `getState()` reports every category denied and `setConsent()` is
ignored with a console warning.

Startup emits `micro-consent-ready` on `document`, when the banner starts; changes emit `privacy_update`
on `window`. A respected active GPC signal prevents clearing `doNotSell` or
re-enabling marketing through the API. Legacy `consentWatchers` integrations from
the old prototype should migrate to the API above.

## Server-managed configuration and verification

**Setup → Install scripts** offers this standalone option separately from the
built-in CMP and can save/download its settings. The source is
`standalone_consent` in `config/tag-manager/sites/<site-id>.yaml`; see the
[configuration reference](../docs/CONFIGURATION.md#standalone-consent-settings).
The YAML accepts the same `text`, `theme`, `buttons`, `layout` and
`external_tags` settings, with snake_case keys (`privacy_link`,
`button_background`, `category_tags`). The hosted
`/standalone-cmp/sites/<site-id>/consent.js?min=1` response and Setup
JavaScript download bundle the UI, CSS, Aggregate adapter and your settings; do
not add `consent-config.js` or a second copy of that adapter when using the
configured bundle. Downloaded files are snapshots: download and deploy again
after changing settings. A standalone website can instead use `consent-config.js`
without the application.

Run the [optional JavaScript build](../docs/JS-BUILD.md) when compact assets are
needed. Test a fresh browser, remembered choices, expiry/revision changes, GPC,
withdrawal plus reload, blocked storage, keyboard controls and your request
endpoint. Inspect network requests before granting permission and after denial;
a banner's appearance is not evidence that provider requests are blocked.

Contributors follow the [branching strategy](../CONTRIBUTING.md#branching-strategy),
starting from and targeting `development`. Preserve the license notices when
redistributing the scripts and their corresponding source.
