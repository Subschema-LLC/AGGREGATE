# Consent manager lite

Consent manager lite is the small built-in consent banner (CMP) that loads next to
the [tag manager](TAG-MANAGER.md). It asks visitors about enhanced analytics,
every consent category used by the website's enabled tags, and any categories
and [other tags](#categories-and-other-tags) you add. It remembers the choice in
the browser, passes it to the tracker and tag manager, and starts the scripts
your website marks once their category is allowed. Two [extra views](#extra-views)
can be turned on in the same dialog: a privacy request form and a list of the
trackers your settings account for. The banner makes no network requests of its
own, except to send a [privacy request](#privacy-requests) a visitor submits,
when you turn that form on. Each registered website has its own settings and its
own hosted script:

```text
https://analytics.example.com/cmp-lite/sites/<site-id>/consent.js
```

It is one of three choices in **Setup**. The [standalone banner](../micro-consent-dropins/README.md)
is a separate, larger drop-in with its own settings, and you can also connect
[your own consent manager](TAG-MANAGER.md#install-and-connect-consent). Install
only one banner per page.

- [Configure it in the dashboard](#configure-it-in-the-dashboard)
- [YAML reference](#yaml-reference)
- [Categories and other tags](#categories-and-other-tags)
- [Wording](#wording)
- [Colors](#colors)
- [Layout](#layout)
- [Buttons](#buttons)
- [Consent behavior](#consent-behavior)
- [Regions and the close button](#regions-and-the-close-button)
- [Extra views](#extra-views): [privacy requests](#privacy-requests) and the
  [tracker list](#tracker-list)
- [Past banners](#past-banners)
- [Behavior and limits](#behavior-and-limits)

## Configure it in the dashboard

Open **Collection → Consent manager lite** and choose a website in the website
selector at the top right. With **All websites** or a group chosen, the page
says banners are set per website and shows no form until you choose one. The settings
sit in four tabs of one form, beside a preview that updates as you edit. One
**Save** button saves all four tabs, and the page reopens on the tab you saved.

The **Banner** tab has seven parts:

- **Banner**: whether the built-in banner is enabled, the name shown in its
  title, and an optional link to your privacy notice.
- **Categories and other tags**: categories to ask about even when no tag uses
  them, and the scripts your website loads itself; see
  [Categories and other tags](#categories-and-other-tags).
- **Wording**: the title, description, additional paragraphs, category list
  heading and labels, button labels, privacy-link text, and the announcements
  screen readers hear after a choice.
- **Colors**: seven colors, checked for readable contrast as you edit and again
  when you save.
- **Layout and buttons**: a card in the corner or a bar across the bottom of the
  window, which buttons appear, in what order, and where the button that reopens
  the banner sits.
- **Consent behavior**: the consent type, what the close button does, the
  categories allowed by default in implicit mode, Global Privacy Control, when
  to ask visitors again, and terms acceptance;
  see [Consent behavior](#consent-behavior).
- **Regional consent rules**: optional regions, each with its own consent
  behavior and wording; see [Regions and the close button](#regions-and-the-close-button).

The other two tabs each hold one optional view the banner can link to:

- **Privacy requests (DSAR)**: an optional form that sends data privacy requests to
  your GRANT by Subschema install or to a Formspree form. Choose the provider
  under **Send requests to**, then fill in only its settings (GRANT's address
  and site key, or the Formspree form ID, which shows once Formspree is
  chosen), the request types and the wording; see
  [Privacy requests](#privacy-requests).
- **Tracker list**: an optional view listing the trackers your settings account
  for, grouped by consent category, with its wording; see
  [Tracker list](#tracker-list). The preview shows both views. The same tab holds
  the [trackers and cookies you list yourself](#trackers-and-cookies-you-list-yourself)
  and the [tracker check](#tracker-check).

Fields start with their current wording. Text that matches the default is not
saved, so later improvements to the default wording still reach your banner;
clear a field to restore its default. If a save is rejected, nothing is written
and the page shows your entries once more with the error.

The page edits the `consent_manager` mapping in
`config/tag-manager/sites/<site-id>.yaml`, the same file the tag manager uses,
with the same validation as YAML edits. Saving the tag manager no longer changes
these settings, and saving this page leaves tags, the standalone banner and
unrelated YAML alone. Find site IDs with `php bin/console app:tag-manager:sites`.

The hosted script changes within five minutes for returning visitors, who may
reuse it that long ([browser caching](JS-BUILD.md#browser-caching)), and at once
for new ones. A copy you downloaded from
**Setup** to host yourself is a snapshot: download it again after saving.

## YAML reference

Every key is optional. Omitted keys use their defaults; the dashboard writes only
the keys you change.

```yaml
consent_manager:
  enabled: true
  name: Example shop
  privacy_policy_url: 'https://www.example.com/privacy'
  layout: bar
  categories: [functional]
  external_tags:
    - {id: meta-pixel, name: Meta Pixel, category: marketing}
    - {id: chat, name: Support chat, category: functional}
  text:
    title: 'Your privacy choices at {name}'
    description: 'We use optional cookies only with your permission.'
    details:
      - 'Anonymous, aggregate measurement continues if you reject. You can change your choice at any time.'
    categories:
      analytics: Statistics
      marketing: Advertising
    reject: Reject all
    accept: Accept all
    save: Save my choices
  theme:
    background: '#FFFFFF'
    text: '#1B1F24'
    accent: '#0B5CAD'
    button_background: '#0B5CAD'
    button_text: '#FFFFFF'
    button_border: '#0B5CAD'
  buttons:
    show: [reject, accept, save]
    reopen: bottom-right
```

| Key | Default and rules |
| --- | --- |
| `enabled` | `true`. A YAML boolean. Disabling it grants no consent; connect your own CMP instead. |
| `name` | The registered website's name. 1–120 UTF-8 bytes, no control characters. |
| `privacy_policy_url` | None. Empty or an absolute HTTPS URL without credentials. Adds a link to the banner. |
| `categories` | None. Up to 10 category names asked about even when no enabled tag uses them; see [Categories and other tags](#categories-and-other-tags). |
| `external_tags` | None. Up to 30 tags the website loads itself, each with an `id`, a `name` and a `category`; see [Categories and other tags](#categories-and-other-tags). |
| `layout` | `card`. `card` or `bar`; see [Layout](#layout). |
| `precheck_categories` | `[]`. A list of category names (e.g. `[analytics]`) whose checkboxes start selected for new visitors. In opt-in jurisdictions like the EU/UK under GDPR, keep optional categories unselected. |
| `text` | Default wording; see [Wording](#wording). |
| `theme` | Default colors; see [Colors](#colors). |
| `buttons` | `show: [reject, accept, save]`, `reopen: bottom-left`; see [Buttons](#buttons). |
| `consent_type` | `explicit_eu`. `explicit_eu`, `explicit_us` or `implicit_us`; see [Consent behavior](#consent-behavior). |
| `close_button` | Follows the consent type. `reject`, `dismiss` or `hidden`. |
| `default_granted` | `[analytics]`. Categories allowed before a choice, in `implicit_us` only. |
| `respect_gpc` | `true`. A YAML boolean. When true, Global Privacy Control withholds `default_granted` and keeps marketing off (see below). |
| `regions` | None. Up to 10 regions; see [Regions and the close button](#regions-and-the-close-button). |
| `default_region` | The region marked `default: true`, otherwise the first. The region shown to visitors who have not picked one. |
| `privacy_requests` | Off. The privacy request form; see [Privacy requests](#privacy-requests). |
| `tracker_list` | Off. The tracker list view; see [Tracker list](#tracker-list). |
| `do_not_sell` | Off. The Do Not Sell or Share view; see [Do Not Sell or Share](#do-not-sell-or-share). |
| `trackers` | None. Up to 100 trackers listed by hand; see [Trackers and cookies you list yourself](#trackers-and-cookies-you-list-yourself). |
| `declaration` | None. Up to 100 cookies and similar storage; see [Trackers and cookies you list yourself](#trackers-and-cookies-you-list-yourself). |
| `tracker_check` | Off. A console report for testers; see [Tracker check](#tracker-check). |
| `consent_lifetime_days` | None: a choice stands until the visitor changes it. 1–365 asks again that many days after a choice. |
| `revision` | None. Text up to 64 bytes. Changing it asks every visitor again. |
| `terms_acceptance` | Off. Records that a signed-in visitor accepted the website's terms; see [Terms acceptance for signed-in visitors](#terms-acceptance-for-signed-in-visitors). |

Within `text`, `theme` and `buttons`, each key you supply replaces its default.
An invalid value fails closed like the rest of the site's script settings: the
dashboard reports it, and the website's scripts are not served until it is
corrected. There are no environment-variable overrides; the
[environment precedence](TAG-MANAGER.md#yaml-configuration) of site files applies.

## Categories and other tags

The banner asks about `analytics` (enhanced analytics), then the categories in
`categories`, those of your `external_tags`, and those your enabled
[tag manager](TAG-MANAGER.md) tags use. Category names have 1–32 lowercase
letters, digits, underscores or hyphens, beginning with a letter; `none` and
`gpc` are reserved. Label each under [Wording](#wording) (`text.categories`).

`external_tags` lists scripts your website loads itself rather than through the
tag manager: an advertising pixel in your theme, a chat widget, a script a
plugin adds, or a tag you manage in Google Tag Manager. Each has an `id` (1–64
letters, digits, underscores or hyphens, beginning with a letter), the `name`
visitors see, and the `category` that must be allowed before it runs. The
banner names each tag under its category in the category list, using the
`category_tags` wording, and a category it does not already ask about is added.
The list appears with the category checkboxes, so it is not shown when the
banner has no **Save** button.

To hold a script back until its category is allowed, change its `type` to
`text/plain` and add the tag's ID:

```html
<script type="text/plain" data-consent-tag="meta-pixel" src="https://connect.facebook.net/en_US/fbevents.js"></script>
<script type="text/plain" data-consent-tag="meta-pixel" nonce="YOUR_NONCE">fbq('init', '123');</script>
```

The browser does not run a `text/plain` script. Once the visitor allows the
category, or an `implicit_us` default grant allows it, the banner replaces each
waiting script with a real one:

- in page order, keeping its attributes and its nonce, so a strict Content
  Security Policy still applies;
- a script with `src` and no `async` attribute finishes loading (or fails)
  before the next one starts, so a loader runs before the code that uses it;
- once per page: each script runs at most once;
- only for IDs listed in `external_tags`; a script with any other ID never runs.

Withdrawal stops scripts that have not run yet. It cannot stop one that already
ran: that keeps running until the visitor reloads the page, and its cookies stay
until the provider or your site removes them. The banner holds back only
`script` elements you mark. Embedded frames such as videos and maps, and scripts
other code adds later, are not covered.

### Google Tag Manager

If the page already has a `window.dataLayer` array, as Google Tag Manager
creates, the banner pushes the visitor's choices to it when the page loads and
whenever they change:

```javascript
{event: 'aggregate_consent_update', aggregate_consent: {analytics: true, functional: false, marketing: false}}
```

In GTM, fire a tag on a Custom Event trigger for `aggregate_consent_update` with
a condition on a Data Layer Variable such as `aggregate_consent.marketing`, and
list the tag in `external_tags` so visitors see it. An unchanged state is not
pushed again. No `dataLayer` is created when the page has none, so load GTM's
snippet before the banner. This is an event, not Google Consent Mode; see
[Behavior and limits](#behavior-and-limits).

## Wording

All text is plain text: HTML is shown as typed, never interpreted. Labels allow
up to 120 UTF-8 bytes, paragraphs up to 1,000, with no line breaks or control
characters.

| Key | Default |
| --- | --- |
| `title` | `{name}: privacy choices` (`{name}` is replaced with `name`) |
| `description` | Choose which optional categories to allow. Enhanced analytics uses browser identifiers and additional event details. Tags in each selected category may load third-party scripts. |
| `details` | Two paragraphs on anonymous measurement after rejection, withdrawal, and reloading. A list of up to four paragraphs; `[]` shows none. |
| `categories_legend` | Optional categories |
| `categories` | `analytics: Enhanced analytics`; other categories show their name, capitalized. Maps category names to labels. |
| `category_tags` | Includes: {tags} (the line under a category naming its [other tags](#categories-and-other-tags); must contain `{tags}`) |
| `reject` | Reject all optional categories |
| `accept` | Accept all optional categories |
| `save` | Save selected choices |
| `reopen` | Privacy choices |
| `dismiss` | Close this notice (the close button’s label when it closes without a choice) |
| `dismiss_reject` | Reject all optional categories and close (its label when it rejects) |
| `privacy_link` | Read this website’s privacy notice |
| `status_applied` | Your privacy choices have been applied. |
| `status_not_saved` | This choice could not be saved; choose again on your next visit. |
| `status_other_tab` | Your privacy choices were updated in another tab. |
| `request_*` | The [privacy request form](#privacy-requests)’s wording. |
| `tracker_list_*` | The [tracker list](#tracker-list)’s wording. |
| `declaration_*` | The headings of the [cookie table](#trackers-and-cookies-you-list-yourself) on your own page. |
| `do_not_sell_*` | The [Do Not Sell or Share](#do-not-sell-or-share) view’s wording. |
| `view_close` | Close privacy settings (closes any of the [extra views](#extra-views)) |

The three `status_*` messages are announced to screen readers, not shown, except
`status_not_saved`, which the Do Not Sell or Share view also shows. The
close button shows only ×; `dismiss` and `dismiss_reject` are its accessible
name and tooltip, so say what closing does. The
default paragraphs describe what Aggregate actually does: anonymous measurement
can continue after rejection, and withdrawal stops future enhanced detail but
does not erase history or stop scripts already running. If you replace them,
keep your wording accurate for your website and its tags.

## Colors

Colors are `#RRGGBB` or `#RGB` hex values; quote them in YAML. They are applied
as CSS custom properties, so no other CSS can be supplied.

| Key | Default | Used for |
| --- | --- | --- |
| `background` | `#FFFFFF` | Banner background |
| `text` | `#202124` | Headings and paragraphs |
| `accent` | `#2459B8` | Links, focus outlines and checkboxes |
| `border` | `#202124` | Banner and category-list borders |
| `button_background` | `#FFFFFF` | Every action button and the reopen button |
| `button_text` | `#202124` | Button labels |
| `button_border` | `#202124` | Button borders |

Saving checks contrast with the WCAG 2 formula: `text` and `accent` against
`background`, and `button_text` against `button_background`, need at least
4.5:1. Buttons also need a visible edge: `button_background` or `button_border`
must reach 3:1 against `background`. The error names the colors and the ratio.

All action buttons share one set of colors on purpose, so no choice is styled to
look preferred. Regulators in several regions treat a highlighted "Accept" next to
a muted "Reject" as steering visitors toward consent.

## Layout

`layout` is `card` (the default), a card in the bottom-right corner, or `bar`, a
full-width bar across the bottom of the window. On wide screens the bar keeps
its text and categories on the left and its buttons on the right, with the
content no wider than 72rem; on phones the buttons sit below the text. Both
use the same wording, colors and buttons, and the reopen button appears once
the banner is closed.

## Buttons

`buttons.show` lists the buttons on the banner, in display order, from `reject`,
`accept` and `save`:

- `reject` is required, so refusing always takes one click, as accepting does.
- At least one of `accept` and `save` is required, so visitors can also allow
  categories.
- Without `save`, the banner shows no category checkboxes and the choice is all
  or nothing.

`buttons.reopen` places the button that reopens the banner after a choice:
`bottom-left` (default), `bottom-right`, or `hidden`. Withdrawing consent must stay
as easy as giving it, so if you hide the button, link to the banner from every
page, for example in your footer:

```html
<a href="#privacy-choices" id="privacy-choices-link">Privacy choices</a>
<script nonce="YOUR_NONCE">
  document.getElementById('privacy-choices-link').addEventListener('click', function (event) {
    event.preventDefault();
    if (window.AggregateConsent) window.AggregateConsent.open();
  });
</script>
```

## Consent behavior

The banner's consent signal decides whether the tracker records enhanced or
anonymous analytics: enhanced while analytics is allowed, anonymous otherwise.
Four settings shape that signal. Set them with your legal team for the visitors
this banner serves; Aggregate's defaults are the conservative choice. Each is on
the dashboard's **Consent behavior** panel and in YAML:

```yaml
consent_manager:
  consent_type: implicit_us
  close_button: dismiss
  default_granted: [analytics]
  respect_gpc: true
```

| `consent_type` | Before a choice | Close button (×) by default |
| --- | --- | --- |
| `explicit_eu` (default) | Every optional category is denied: anonymous analytics. | Rejects every optional category and saves that choice, like the reject button. |
| `explicit_us` | Every optional category is denied: anonymous analytics. | Closes without a choice; categories stay denied. |
| `implicit_us` | The `default_granted` categories are allowed until the visitor opts out: enhanced analytics while `analytics` is among them. | Closes without a choice; the default grant stays. |

- **`close_button`** replaces the default action: `reject` (reject every optional
  category and save that), `dismiss` (close without a choice) or `hidden` (no
  close button). Closing without a choice keeps the banner closed for the rest of
  the visitor's browser-tab session; a new tab session shows it again.
- **`default_granted`** lists the categories allowed before a choice in
  `implicit_us`, for example `[analytics, marketing]` where opt-out rules apply
  to both, or `[]` for a notice that allows nothing. Explicit types ignore it:
  they always start every optional category denied. Categories the website does
  not use are ignored.
- **`respect_gpc`**: while true, a browser that sends Global Privacy Control gets
  no default grants, even in `implicit_us`, and marketing stays off: its box is
  locked, a saved marketing grant is turned off (and stored) when the page
  loads, and accepting all leaves it off. Any other category the
  [Do Not Sell or Share](#do-not-sell-or-share) list names is held the same
  way. The visitor can still accept the other categories, and a saved choice
  for them stands. CHECK by Subschema does the same. Set it to false only if
  your legal team says the signal does not apply.

Two more settings decide when a visitor who has chosen is asked again. Both are
off by default, so a choice stands until the visitor changes it or clears the
browser's storage:

- **`consent_lifetime_days`**: from 1 to 365 days after the choice. A choice saved
  before you turned this on has no date, so its days start at the next visit.
  This is a review interval, not a legal expiry rule.
- **`revision`**: change this text, for example to a date, when your purposes,
  trackers or notice change. A choice made under another revision, or under none,
  is asked for again once.

A choice that is due is removed, opt-outs included, and the visitor counts as new.
CHECK by Subschema has the same two settings, with 180 days and `'1'` as defaults.

A saved choice always replaces these defaults. The privacy guide compares this
with third-party consent managers in
[Which consent signal sets the mode](PRIVACY-COMPLIANCE.md#which-consent-signal-sets-the-mode).
Enhanced analytics uses browser identifiers, so use `implicit_us` only for
visitors where you have decided that notice and opt-out are lawful for this
website.

## Regions and the close button

Regions let one banner carry different wording and consent behavior. The
banner does not detect where a visitor is: with two or more regions it shows a
region selector, starting on `default_region`, and remembers the visitor's pick
in the browser. The region selector is the visitor's own statement, not a
location check. Each region has an `id` (1–32 lowercase letters, digits,
underscores or hyphens) and a `name`. Its optional `consent_type`,
`close_button`, `default_granted`, `text` and `buttons` replace the banner's for
that region; a region without one uses the banner's. `default_granted` is
accepted only in `implicit_us` regions.

```yaml
consent_manager:
  default_region: eu_eea
  regions:
    - id: eu_eea
      name: European Union & EEA
      consent_type: explicit_eu
    - id: us
      name: United States
      consent_type: implicit_us
      default_granted: [analytics, marketing]
      text:
        title: 'Your privacy choices at {name}'
        dismiss: Close this notice
```

Every banner has a close button (×) in its top-right corner unless
`close_button` is `hidden`; the [table above](#consent-behavior) lists what it
does by default. Its accessible name is `dismiss_reject` when it rejects and
`dismiss` when it closes without a choice.

A banner without `consent_type`, and a region without one, use the banner's
type, which defaults to `explicit_eu`. The values `explicit` and `implicit` from
earlier releases are still accepted and mean `explicit_eu` and `implicit_us`;
saving the dashboard page writes the new names.

Closing without a choice is kept in the tab's session storage under the consent
key with `:dismissed` appended. It holds only `1`, identifies no one and is
never sent anywhere; nothing is stored when the close button saves a rejection
instead. The Escape key hides the banner for the current page in every type.

## Extra views

The banner can show three more views in its dialog, each off by default: a
[privacy request form](#privacy-requests), a [tracker list](#tracker-list) and a
[Do Not Sell or Share](#do-not-sell-or-share) view.
Each one you turn on adds a link-styled button to the row of links under the
choice buttons, beside the privacy notice link, so the choices come first and
the links read as more information. Opening a view is not a consent choice: it
changes no category, stores nothing, and fires no analytics, tag manager or
`dataLayer` event.

A view opens as a dialog in the middle of the dimmed page, wider than the banner:

- Focus moves to the view’s heading and stays in the dialog. **Back** returns to
  the choices, on the link that opened the view.
- **Close privacy settings** and the Escape key close it and put focus back
  where it was on the page. If the visitor has not chosen yet, the banner shows again.
- It is never wider than the window, so on a phone or at 400% zoom it scrolls
  down only.

Both banners’ views were checked against the WCAG 2.1 level A and AA criteria a
banner can affect, with automated tests and in Chrome, but not with a screen
reader. That is not a statement that your website conforms: your wording, colors
and page matter too, and only people using assistive technology can confirm how
it reads.

### Links from your own pages

A website can also open any of these views from its own links, for example on its
privacy policy page or in the footer, on any page where the banner script
loads. The banner does not need to be showing: a link works after the visitor
has made a choice or closed the banner. Use whichever of these fits:

| Way | Privacy request form | Tracker list | Do Not Sell or Share |
| --- | --- | --- | --- |
| A link to the fragment, no script needed | `href="#aggregate-privacy-request"` | `href="#aggregate-tracker-list"` | `href="#aggregate-do-not-sell"` |
| An attribute on any link or button, no script needed | `data-aggregate-privacy-request` | `data-aggregate-tracker-list` | `data-aggregate-do-not-sell` |
| A page address ending in the fragment, such as from another page or an email | `/privacy#aggregate-privacy-request` | `/privacy#aggregate-tracker-list` | `/privacy#aggregate-do-not-sell` |
| Your own script | `AggregateConsent.openPrivacyRequest()` | `AggregateConsent.openTrackerList()` | `AggregateConsent.openDoNotSell()` |

For a privacy policy page, copy this where the policy explains how to make a
request:

```html
<a href="#aggregate-privacy-request">Make a privacy request</a>
```

The **Privacy requests**, **Tracker list** and **Do Not Sell or Share** tabs on
the Consent manager page show their link with a copy button.

The banner script listens for clicks anywhere on the page, so the link needs no
id, no script and no nonce, and it also works when it is added after the page
loads. A page address ending in `#aggregate-privacy-request` opens the form when
the page loads and whenever the address changes to it, so a link from another
page, such as `https://example.com/privacy#aggregate-privacy-request`, lands on
the policy with the form open. Give the attribute to an `<a href>` or a
`<button>` so visitors can reach it with the keyboard; the banner moves focus to
the form's heading when it opens.

While a view is turned off, its links do what they would do without the banner:
a fragment link jumps to the fragment, and a link with the attribute follows
its own `href`. So you can give a fallback, for example
`<a href="mailto:privacy@example.com" data-aggregate-privacy-request>Make a privacy request</a>`
emails you if the form is off. The functions do nothing while their view is
off.

With your own script instead:

```html
<a href="#privacy-request" id="privacy-request-link">Make a privacy request</a>
<script nonce="YOUR_NONCE">
  document.getElementById('privacy-request-link').addEventListener('click', function (event) {
    event.preventDefault();
    if (window.AggregateConsent) window.AggregateConsent.openPrivacyRequest();
  });
</script>
```

### Privacy requests

The form takes data privacy requests: a copy of a visitor’s data, a
correction, deletion, or an opt-out of selling or sharing. It sends each
request to one provider you choose:

- **GRANT by Subschema** (`grant`, the default), a separate consent-first CRM.
  GRANT emails the requester a link to confirm the request and passes nothing
  on until they do.
- **Formspree** (`formspree`), a third-party form service that passes what the
  visitor typed on to you, by email or in its dashboard. Formspree does not
  confirm the requester’s email address; you review each request yourself.

```yaml
consent_manager:
  privacy_policy_url: 'https://www.example.com/privacy'
  privacy_requests:
    enabled: true
    grant_url: 'https://grant.example.com'
    site_key: gsk_0123456789abcdef0123456789abcdef01234567
    kinds: [access, delete, opt_out]
  text:
    request_link: Make a privacy request
```

With Formspree, give only the form ID, the letters and digits after
`https://formspree.io/f/` in your form’s endpoint:

```yaml
consent_manager:
  privacy_requests:
    enabled: true
    provider: formspree
    formspree_form: xyzabcde
```

| Key | Default and rules |
| --- | --- |
| `enabled` | `false`. A YAML boolean. While false the banner shows nothing new and never sends a request. |
| `provider` | `grant`. `grant` or `formspree`. |
| `grant_url` | None; GRANT only, required while enabled. The absolute HTTPS address of your GRANT install, without credentials, a query or a fragment; a trailing slash is removed. The form posts to this address followed by `/intake/privacy-requests`. |
| `site_key` | None; GRANT only, required while enabled. The key from **Privacy requests** in GRANT’s settings: `gsk_` followed by 40 lowercase hexadecimal digits. |
| `formspree_form` | None; Formspree only, required while enabled. The form ID: 1–40 letters and digits. The form posts to `https://formspree.io/f/` followed by it, and to no other address. |
| `kinds` | `[access, correct, delete, opt_out]`. The request types offered, in this order, each at most once; at least one. |

A setting of the provider you did not choose is refused rather than ignored,
so a file never names two destinations; the dashboard saves only the chosen
provider’s settings. Invalid values fail closed like the rest of the banner’s
settings.

GRANT’s site key is public: it sits in the banner, and it only lets the website
addresses GRANT lists for it send requests that the requester must confirm by
email. Keep GRANT’s list of allowed addresses to your website’s own origins.
A Formspree form ID is public too: anyone can post to it. Use Formspree’s own
settings, such as spam filtering or restricting the form to your domain where
your plan offers it, to limit unwanted submissions.

#### What is sent

Nothing is sent until the visitor submits the form. Then the banner sends one
`POST` request, without cookies or other credentials. The form stores nothing
in the browser, and clears what was typed once a request is sent. Nothing else
is added: no visitor or analytics identifier, no consent state, region or page
address.

**GRANT** receives a JSON body at `grant_url` followed by
`/intake/privacy-requests`, with only the website’s origin as the referrer:

```json
{"site_key": "gsk_…", "kind": "delete", "email": "visitor@example.com", "name": "", "details": "", "website": ""}
```

`kind` is the type the visitor chose; `email`, `name` (up to 120 characters)
and `details` (up to 2,000 characters) are what they typed, empty when left
blank. `website` is a hidden field people never see; it stays empty unless a
bot fills it. GRANT answers `202` when it has emailed the confirmation link,
whether or not it knows the address; the form then shows the `request_sent`
text. When GRANT refuses a request (`422`, for example an invalid email
address), the form shows GRANT’s explanation as plain text.

**Formspree** receives form fields at `https://formspree.io/f/<formspree_form>`,
with `Accept: application/json` and no referrer, as the
[standalone banner](../micro-consent-dropins/README.md) sends them:

| Field | Value |
| --- | --- |
| `request_type` | The type the visitor chose: `access`, `correct`, `delete` or `opt_out` |
| `email` | The email address they typed |
| `name` | The name they typed (up to 120 characters), empty when left blank |
| `details` | The details they typed (up to 2,000 characters), empty when left blank |
| `_gotcha` | A hidden field people never see; Formspree drops submissions where a bot filled it |
| `_subject` | The email subject Formspree uses: `request_title`, a colon and the chosen type’s label, for example `Privacy request: Delete my data` |

Any `2xx` answer counts as sent, and the form shows `request_formspree_sent`.

With either provider, any other answer, or no answer, shows `request_failed`,
and the entries stay for another try.

Without the form, the banner still makes no network requests of its own. If
your website sends a Content Security Policy, allow the chosen provider in
`connect-src`, for example:

```text
Content-Security-Policy: connect-src 'self' https://grant.example.com
Content-Security-Policy: connect-src 'self' https://formspree.io
```

#### Wording

The form’s wording sits with the rest of the banner’s under `text`, and a
region’s `text` can replace it like any other key. The same plain-text rules
and limits apply. Each provider shows only the wording that is true for it:
GRANT’s form promises a confirmation email, and Formspree’s names Formspree as
a third party and promises none.

| Key | Default |
| --- | --- |
| `request_link` | Make a privacy request |
| `request_title` | Privacy request |
| `request_intro` | Ask this website about the personal data it holds about you. We email you a link to confirm the request before anyone acts on it. (GRANT only) |
| `request_formspree_intro` | Ask this website’s operator about the personal data it holds about you. The operator reviews each request. (Formspree only) |
| `request_formspree_disclosure` | Submitting this form sends your request type, email address, and optional name and details to Formspree, a third-party form service, for this website’s operator. Nothing is sent until you submit. No visitor identifier or page address is added. Do not include sensitive information. (Formspree only) |
| `request_type` | What would you like to ask for? (the heading of the request types) |
| `request_access` | Get a copy of my data |
| `request_correct` | Correct my data |
| `request_delete` | Delete my data |
| `request_opt_out` | Stop selling or sharing my data |
| `request_email` | Email address |
| `request_name` | Name (optional) |
| `request_details` | Details (optional) |
| `request_submit` | Send request |
| `request_back` | Back to privacy choices |
| `request_sending` | Sending your request… (announced to screen readers, not shown) |
| `request_sent` | Check your email. We sent a link to confirm this request; it is not sent on until you open it. (GRANT only) |
| `request_formspree_sent` | Your request was sent to Formspree for this website’s operator, who must review and process it. Sending it does not erase stored data. (Formspree only) |
| `request_failed` | This request could not be sent. Try again later or contact this website another way. |

If you change the wording, keep it accurate for the provider you chose.

### Tracker list

The tracker list shows visitors the trackers your settings account for,
grouped by consent category, with each category labelled as in
`text.categories` and marked **Allowed now** or **Not allowed now** from the
visitor’s current choice. That mark is read-only; choices are still made with
the banner’s buttons.

```yaml
consent_manager:
  tracker_list:
    enabled: true
```

| Key | Default and rules |
| --- | --- |
| `enabled` | `false`. A YAML boolean. While false the banner gets nothing about it. |

The list is built from four sources, all in your settings:

- **Aggregate’s own measurement**: anonymous measurement is listed under
  **Runs without a consent choice**, and enhanced analytics under the
  `analytics` category.
- **Tag manager tags**: each enabled tag the tag manager serves to the page,
  listed by its ID under its `consent` category; tags with `consent: none` are
  listed under **Runs without a consent choice**. Only each tag’s ID and
  category reach the banner, never its settings or code.
- **Other tags**: each entry in [`external_tags`](#categories-and-other-tags),
  listed by its `name` under its `category`.
- **What you list yourself**: the rows in
  [`trackers` and `declaration`](#trackers-and-cookies-you-list-yourself).

Nothing scans or crawls the website, and the view sends nothing. A script your
website loads outside these settings is not listed, and the view says the list
may not be complete. A category with nothing listed shows `tracker_list_empty`.

| Key | Default |
| --- | --- |
| `tracker_list_link` | Trackers on this website |
| `tracker_list_title` | Trackers this website lists |
| `tracker_list_intro` | This is the list of trackers this website’s operator set up in this banner, grouped by consent category. It may not be complete: anything the website loads outside these settings is not listed. |
| `tracker_list_anonymous` | This website’s anonymous measurement: coarse counts of pages and events, without browser identifiers. It may continue when you reject optional categories. |
| `tracker_list_enhanced` | This website’s enhanced analytics: browser identifiers and additional event details. |
| `tracker_list_no_consent` | Runs without a consent choice (the heading of the first group) |
| `tracker_list_empty` | Nothing is listed in this category. |
| `tracker_list_allowed` | Allowed now |
| `tracker_list_denied` | Not allowed now |
| `tracker_list_back` | Back to privacy choices |
| `tracker_list_cookies` | Cookies and storage (above a category's `declaration` rows) |
| `tracker_list_policy` | Cookies and privacy (the link to a tracker's policy page) |

### Trackers and cookies you list yourself

The banner cannot read a Google Tag Manager container or your website's code, so
list what they load here. A row only lists a tracker: it does not load a script
or hold one back. CHECK by Subschema takes the same rows.

```yaml
consent_manager:
  trackers:
    - vendor: google-analytics
    - vendor: meta-pixel
      category: advertising
    - name: Acme Chat
      category: functional
      url: https://acme.example/cookies
  declaration:
    - name: _ga, _ga_*
      provider: Google Analytics
      category: analytics
      purpose: Counts visits
      duration: 2 years
```

- **`trackers`**: a `vendor`, or a `name` and a `category`, with an optional
  `https://` address of the tracker's policy in `url`. A built-in vendor supplies its name,
  category and policy link; what the row types wins. The built-in vendors are those in
  `micro-consent-dropins/vendors.json`.
- **`declaration`**: the cookies and similar storage your website uses. All five
  fields are required.

Use the category `necessary` for anything that waits for no choice. Any other category
is one the banner then asks about. On the dashboard each row is one line
with `|` between its columns, so you can paste a long list in; write `\|` for a
`|` inside a value.

With [`tracker_list`](#tracker-list) on, both show there. To show the declaration
as a table on your own cookie policy page as well, add this where the banner loads. The
table replaces what is inside the element, so put a fallback there:

```html
<div data-aggregate-cookie-declaration>Turn on JavaScript to see our cookies.</div>
```

The table's headings are `declaration_caption` (Cookies and similar storage),
`declaration_name`, `declaration_provider`, `declaration_category`,
`declaration_purpose` and `declaration_duration`; `declaration_necessary` is
the name of the necessary category. The list and the table are as complete as your
rows: nothing scans the website.

### Tracker check

The lists above are kept by hand, so they can miss things. The tracker check compares
them with what one page really requests and stores, and prints the differences in
the browser's console. It is for testers and off until you give it a value:

```yaml
consent_manager:
  tracker_check:
    value: spring-check
    site_hosts: [cdn.example.net]
    expected: [fonts.gstatic.com]
    match:
      - tracker: Acme Chat
        hosts: [widget.acme.example]
        cookies: ['acme_*']
```

| Key | Default and rules |
| --- | --- |
| `value` | None, which keeps the check off. 1–64 letters, digits, `-` or `_`, and not `off`. |
| `site_hosts` | None. Up to 100 other hosts that are also your own. |
| `expected` | None. Up to 100 addresses you know about that are not trackers. |
| `match` | None. Up to 100 rows giving a listed `tracker`, by its name, `hosts` and `cookies` the check has no rule for. |

Open a page with `?check_trackers=spring-check` and look at the console. The
parameter goes before any `#` in the address; after it, it has no effect and the
console says so. The check stays on in that tab until you close it, change the value or
open a page with `?check_trackers=off`.

It is the check CHECK by Subschema has: both banners run the same file and the same vendor
rules. [Its guide](../micro-consent-dropins/README.md#tracker-check) explains each part of the
report, how addresses and names match, and how to get a fair test. In this banner:

- the tag manager's enabled tags, `external_tags`, `trackers` and `declaration`
  count as listed;
- Aggregate's own scripts, requests, cookies and storage are left out;
- the check's file comes from the banner's own address with `tracker_check=1`
  added, so it needs no new web server rule. A copy of the banner you host
  yourself loads it from the Aggregate server, which your Content Security
  Policy must allow.

**It is not a scan of the website.** It sees one page, in one browser, with one
consent choice, and cannot see HttpOnly cookies, other companies' cookies or
anything inside their iframes. Every report ends by saying that not seeing a
tracker does not guarantee there are none. The value is a switch and not a
password: while the check is on, anyone can read the value, `site_hosts`,
`expected`, `match` and each tag's script address in the banner script. Visitors
without the parameter download nothing more, and nothing is sent.

### Do Not Sell or Share

This view lets a visitor opt out of the website selling or sharing their
personal information. Its link, **Do Not Sell or Share My Personal
Information**, sits in the banner’s row of links. The view starts with whether
this browser has opted out, lists the categories that opting out turns off, and has a
button that turns those categories off and keeps the visitor’s other choices.

After the button is pressed the view stays open. A filled panel with a check mark says
**You have opted out in this browser** and how to undo it, and the button goes
away, since pressing it again would change nothing. A browser that sends Global
Privacy Control counts as opted out, and the panel says that the signal is why. When the
[privacy request form](#privacy-requests) offers `opt_out`, a link opens the
form with that kind already chosen.

```yaml
consent_manager:
  do_not_sell:
    enabled: true
    categories: [marketing, advertising]
```

| Key | Default and rules |
| --- | --- |
| `enabled` | `false`. A YAML boolean. While false the banner gets nothing about it. |
| `categories` | `[marketing, advertising]`. The categories that opting out turns off; names that are not in `categories` are skipped. Set it in the YAML; the dashboard keeps what the file names. |

Opting out is a consent choice, unlike opening the view: it is saved like any
other choice, reaches the tracker and tag manager through `AggregateConsent`,
and reports `cmp_optout` with the source `do_not_sell` to `AggregateCMP`. A
`data-cmp-optout` link, and `AggregateCMP.openOptOut()`, open this view while it
is on, and the choices otherwise. The choice is kept in this browser only, and
the view says so.

| Key | Default |
| --- | --- |
| `do_not_sell_link` | Do Not Sell or Share My Personal Information |
| `do_not_sell_title` | Do Not Sell or Share My Personal Information |
| `do_not_sell_intro` | You can opt out of this website selling or sharing your personal information, including sharing it for targeted advertising. Opting out turns off the categories below in this browser and tells this website’s connected tools. |
| `do_not_sell_categories` | Turned off when you opt out: {categories} (must keep `{categories}`, where the category names go) |
| `do_not_sell_no_categories` | This website lists no optional category that it sells or shares. Opting out still records your choice in this browser. |
| `do_not_sell_opted_out` | You have opted out in this browser. |
| `do_not_sell_not_opted_out` | You have not opted out in this browser. |
| `do_not_sell_gpc` | Your browser sends Global Privacy Control, which this website treats as a request to opt out in this browser. To undo it, turn the signal off in your browser. |
| `do_not_sell_undo` | To undo this, go back to privacy choices and choose again. |
| `do_not_sell_scope` | This choice is saved in this browser only. Make it again on other browsers and devices. To ask this website to stop selling or sharing personal information it already holds, send a privacy request. |
| `do_not_sell_button` | Opt out of selling and sharing |
| `do_not_sell_request` | Send an opt-out request |
| `do_not_sell_back` | Back to privacy choices |

Whether a website needs this link, which categories count as selling or
sharing, and whether the wording meets any law are for the website’s operator
and their counsel to decide. Turning the view on does not make a website
compliant with any law.

## Terms acceptance for signed-in visitors

A website whose visitors sign in and accept its terms can tell the banner so.
After a signed-in visitor accepts, the website's own page calls
`AggregateConsent.recordTermsAcceptance()` with the version of the terms. The
banner then:

- allows the categories accepting the terms allows (analytics unless you name
  others), keeps the visitor's other choices and saves the result like any
  other choice, reporting `cmp_consent` or `cmp_change` with the source `terms`;
- keeps a receipt in this browser: a random receipt ID, the terms version, the
  time, the categories allowed and any withheld;
- sends Aggregate a `terms_accepted` event with no visitor or session ID, even
  when analytics is allowed, so Aggregate counts acceptances without knowing
  whose they are;
- with `send_to_grant`, posts the acceptance, with the email address the page
  passes, to the GRANT install the [privacy request form](#privacy-requests)
  uses;
- fires `aggregate:terms-accepted` on `document` with the receipt, so the
  website can store it with the visitor's account.

```yaml
consent_manager:
  terms_acceptance:
    enabled: true
    categories: [analytics]
    send_to_grant: true
```

| Key | Default and rules |
| --- | --- |
| `enabled` | `false`. A YAML boolean. While false the banner gets nothing about it and the method refuses. |
| `categories` | `[analytics]`. The categories that accepting the terms allows. Names that are not in `categories` are skipped. |
| `send_to_grant` | `false`. A YAML boolean. Needs `privacy_requests` on with GRANT as its provider. The acceptance goes to `{grant_url}/intake/consent-records` with the same site key. |

Set these keys in the YAML; the dashboard keeps what the file names.

```javascript
// After the visitor signs in and accepts the terms on your page.
AggregateConsent.recordTermsAcceptance({
  termsVersion: '2026-12',          // 1-64 letters, digits, . : _ or -
  email: 'pat@example.com',         // optional; sent only to GRANT, never kept in the browser
  categories: ['analytics']         // optional; a subset of the configured categories
}).then(function (receipt) {
  // receipt.receiptId, termsVersion, acceptedAt, categories, withheld,
  // and sent: {aggregate: 'sent' | 'queued' | 'unavailable', grant: 'sent' | 'failed' | 'no_email' | 'off'}
});
AggregateConsent.getTermsReceipt(); // the receipt saved in this browser, or null
```

A terms version is recorded once per browser. A later call with the same
version returns the first receipt with `repeated: true` and changes nothing, so
the visitor's later choices stand. A new version records again. The method
rejects when terms acceptance is off, or when the version, email address or
categories are not valid.

Global Privacy Control keeps marketing off, and any other category the Do Not
Sell list names, so a browser that sends it gets a receipt with those under
`withheld`; the other categories are allowed, as in CHECK by Subschema. This banner has no lasting Do Not Sell flag: if `categories` names
a category the [Do Not Sell or Share](#do-not-sell-or-share) view turns off,
accepting the terms turns it back on. Leave those categories out.

The `terms_accepted` event carries `terms_version` and `terms_categories` only
when the website's data model defines both with `consent_required: false`;
otherwise Aggregate keeps just the event name and its coarse context. GRANT
must offer the consent records intake before `send_to_grant` does anything
useful; until then the receipt's `grant` reads `failed`.

The receipt shows what the browser recorded. It is not proof of who accepted.
Whether accepting the terms is a valid basis for allowing any category is for
the website's operator and their counsel to decide. Turning this on does not
make a website compliant with any law.

## Past banners

Aggregate keeps a dated copy of each version of a website's banner, so you can
show later what visitors were served on a given day. It covers the built-in
banner and the hosted [standalone banner](../micro-consent-dropins/README.md).
There is nothing to turn on.

A version is kept when a visitor's browser loads the banner and it differs from
the last one kept. Because the check looks at what is served, it notices a save on
the dashboard, `app:config`, a hand edit of the website's YAML file, a tag that
adds a category, and an application update that changes the default wording or
styling. Turning the banner off, and on again, is kept too. Settings that no
visitor was served are not kept.

On the dashboard, open **Past banners** from the Consent manager lite page. Choose a
day (UTC) to see which banner was served then, **View** to open it in a new tab, or
**Download** for a file to keep. Anyone who may view the Consent manager page for a
website may see its past banners. For a website you have removed, use the command line.

The same from the command line: list a website's versions, those of one day in UTC,
or write one to an HTML file:

```bash
php bin/console app:consent:history <site-id>
php bin/console app:consent:history <site-id> --on=2026-12-31
php bin/console app:consent:history <site-id> --id=12 --output=banner.html
```

The file opens on its own in any browser and runs the banner that was served, with
its dates, the application release and a SHA-256 fingerprint above it. It loads
nothing, sends nothing and saves nothing.

What is kept: the settings the browser received (wording, colors, buttons,
regions, categories, listed trackers) and the banner's script with its default
wording and stylesheet. The script is stored once for all versions that share it.
What is not kept:

- anything about a visitor: no address, browser, time of a visit or choice;
- the privacy request form's service keys (GRANT's site key and the Formspree form
  ID), so changing only a key adds no version;
- the [tracker check](#tracker-check)'s settings, which only testers see; and
- who made a change. The [audit trail](AUDIT-TRAIL.md) records that, by setting name.

Know its limits before you rely on it:

- **It starts with the update that adds it.** Each website's history begins when
  its banner is first loaded after that. Earlier banners cannot be recreated.
- **The dates are when a version was first served.** Browsers and CDNs may show the
  version before for up to five minutes longer.
- **It covers banners this installation serves.** A copy you downloaded and host
  yourself, CHECK installed from npm or GTM, the unconfigured `/consent-manager.js`
  and other consent managers are not seen.
- **Your website's own styles are not part of it.** They, a content blocker or an
  error on the page can change what a visitor saw.
- **If the database cannot be reached,** the banner is still served and the copy is
  tried again a minute later. The application log says so. A version that came and
  went meanwhile is missed.
- **It is a record, not a proof.** Someone who can change the database can change
  it. Nothing deletes versions, so the history grows by one small row for each
  change and by about 140 KB for each release that changes a banner's script.

The tables are described in [the database guide](DATABASE.md#consent-banner-history).

## Behavior and limits

Every optional category starts denied, except the `default_granted` categories
in `implicit_us`. Choices are stored in the browser's local
storage for that origin, tracker namespace and website, and apply across tabs. The
banner sends nothing to the server, apart from a privacy request a visitor submits
to GRANT or Formspree; the tracker and tag manager receive the choice
through `AggregateConsent`, documented with the
[tag manager's consent integration](TAG-MANAGER.md#install-and-connect-consent).

This is a lightweight category chooser, not a consent-records system. It does not
detect a visitor's region, implement Google Consent Mode or IAB TCF, keep
provider-level consent, or hold back scripts that are neither loaded through the
tag manager nor [marked for it](#categories-and-other-tags). Its
[privacy request form](#privacy-requests) only hands requests to GRANT, which
records and confirms them, or to Formspree, which passes them to you; neither
verifies identity, fulfils a request or deletes data for you. Its
[tracker list](#tracker-list) shows only what your settings list. For a Global
Privacy Control advertising opt-out, or regional examples, see the
[standalone banner](../micro-consent-dropins/README.md) and the
[regional consent examples](CONSENT-REGIONS.md). These are engineering notes, not
legal advice.
