/*! SPDX-License-Identifier: AGPL-3.0-only; see LICENSE in the source repository. CHECK by Subschema is not legal advice and does not guarantee compliance with any law; see DISCLAIMER.md. */
/*
 * CHECK by Subschema (MicroConsent) settings: the one place to configure the
 * standalone banner.
 *
 * Load this file before the banner script:
 *
 *   <script src="/micro-consent-dropins/consent-config.js" defer></script>
 *   <script src="/micro-consent-dropins/js/consent-ui.js" defer referrerpolicy="no-referrer"></script>
 *
 * Every setting is optional: delete it, or leave it commented out, to use its
 * default. A misspelled or invalid setting keeps every optional category denied
 * and shows a configuration error in the banner, so check the page after
 * editing. Keep your edited copy when you update the other drop-in files.
 */
window.SubschemaCheckConfig = {
  // Shown in the title wherever it contains {name}. Up to 120 bytes.
  name: 'Example website',
  // An absolute HTTPS link to your privacy notice, or '' for no link.
  privacyPolicyUrl: '',
  // The privacy request form sends to one provider; leave all three '' for no
  // form. Formspree: your own form, 'https://formspree.io/f/ID'.
  formspreeEndpoint: '',
  // Or GRANT by Subschema: your GRANT install's HTTPS address and the public
  // site key it issued for this website ('gsk_' and 40 lowercase hex digits).
  // Both are needed, and formspreeEndpoint must then be ''.
  grantUrl: '',
  grantSiteKey: '',
  // 1-10 lowercase category names, including analytics. Each starts denied.
  categories: ['analytics', 'functional', 'marketing'],
  // Honor the browser's Global Privacy Control signal: marketing stays denied.
  respectGpc: true,
  // Ask again after this many days (1-365).
  consentLifetimeDays: 180,
  // Change this when your purposes or notice change, to ask everyone again.
  revision: '1',
  // Browser storage key. Use a different key for each website on one domain.
  storageKey: 'check_consent_v1',
  // The tracker namespace used by the optional js/aggregate-consent.js bridge.
  aggregateNamespace: 'Aggregate',
  // 'card' (a panel above the reopen button) or 'bar' (a full-width bar across
  // the bottom of the window, with the buttons on the right on wide screens).
  // layout: 'card',
  // true adds a "Do Not Sell or Share My Personal Information" link to the
  // banner's footer, which opens a view where visitors opt out of sale and
  // sharing (marketing turns off). See the README before turning it on.
  // doNotSellLink: false,
  // Lets the website record that a signed-in visitor accepted its terms, with
  // SubschemaCheck.recordTermsAcceptance({termsVersion, email}). It allows the
  // categories listed (analytics by default) and keeps a receipt in this
  // browser. sendToProvider: true also sends it to Formspree or GRANT. See the
  // README before turning it on.
  // termsAcceptance: {categories: ['analytics'], sendToProvider: false},
  // Tags your website loads itself, outside any tag manager. Each is named under
  // its category in the preferences and starts once that category is allowed.
  // Mark it in the page with type="text/plain" and its id, for example
  //   <script type="text/plain" data-consent-tag="meta-pixel" src="https://...">
  // and list it here, with a category from categories above:
  //   {id: 'meta-pixel', name: 'Meta Pixel', category: 'marketing'}
  // externalTags: [],
  // Trackers to list by name in the banner's tracker list, such as the other
  // tags in your tag manager, which the banner cannot find by itself. Listing
  // one does not load or block it. category is one from categories above, or
  // 'necessary' for ones that run without a choice. Up to 100:
  //   {name: 'Google Analytics 4', category: 'analytics'}
  // trackers: [],
  // Cookies and similar storage, for your cookie policy. Each row is listed
  // under its category in the tracker list, and the full table appears in any
  // element with the data-consent-declaration attribute, for example
  //   <div data-consent-declaration></div>
  // Every field is required. category is one from categories above, or
  // 'necessary' for storage that needs no choice. Up to 100 rows, kept by hand:
  //   {name: '_ga', provider: 'Google', category: 'analytics',
  //    purpose: 'Distinguishes visitors for Google Analytics.', duration: '2 years'}
  // declaration: [],
  // For testers: with a value here, opening a page with
  // ?check_trackers=<the value> prints in the browser console what the page
  // requests or stores that the two lists above don't cover. It is not a scan
  // of the website. Needs subschema-check-trackers.min.js beside the banner. See
  // "Tracker check" in the README:
  //   {value: 'spring-check', expected: ['fonts.gstatic.com']}
  // trackerCheck: {},
  // Only with data-subschema-check-mode="gtm" on the banner's script tag: how
  // many milliseconds (0-30000) to wait for the GTM template's settings before
  // these page settings take over, for example when a blocker stopped GTM.
  // gtmWaitMs: 2000,

  // Consent behavior. Choose these with your legal team; see the consent
  // manager guide's "Consent behavior" section. The consent type is
  // 'explicit_eu' (every optional category starts denied; the close button
  // rejects them all), 'explicit_us' (starts denied; the close button only
  // closes) or 'implicit_us' (a notice; the categories in defaultGranted start
  // allowed until the visitor opts out).
  // consentType: 'explicit_eu',
  // What the close button does: 'reject', 'dismiss' (close without a choice)
  // or 'hidden'. Left out, it follows the consent type.
  // closeButton: 'reject',
  // Categories allowed before a choice in implicit_us. A respected Global
  // Privacy Control signal withholds them all.
  // defaultGranted: ['analytics'],

  // Wording, as plain text: HTML is shown as typed. Labels allow 120 bytes and
  // paragraphs 1,000, without line breaks. Uncomment a line to change it.
  // {name} in title becomes the name above; {days} in storageNotice the lifetime.
  // details is a list of up to four paragraphs; [] shows none. categories maps
  // category names to labels; others show their name, capitalized.
  text: {
    // Banner.
    // title: '{name}: privacy choices',
    // description: 'Choose which optional categories to allow. They start denied. You can change your choices at any time.',
    // details: ['These choices apply to connected tools. If this website uses privacy-minimized analytics, coarse measurement may continue after rejection. See its privacy notice for the actual data and providers.'],
    // privacyLink: 'Read this website’s privacy notice',
    // reject: 'Reject optional categories',
    // accept: 'Accept optional categories',
    // manage: 'Manage choices',
    // reopen: 'Privacy choices',
    // Accessible name of the banner's close button (×). Regions whose
    // consentType is 'explicit_us' or 'implicit_us' use dismiss; the close button
    // hides the banner for the tab session. Otherwise it rejects optional
    // categories and uses dismissReject.
    // dismiss: 'Close this notice',
    // dismissReject: 'Reject optional categories and close',
    // Preferences dialog.
    // settingsLabel: 'Privacy settings',
    // preferencesTab: 'Preferences',
    // requestsTab: 'Privacy request',
    // preferencesIntro: 'Allow only the categories you choose. Rejection and withdrawal stop future actions in connected tools. Scripts already loaded may continue until you reload, and their cookies and stored history are not automatically erased.',
    // categoriesLegend: 'Optional categories',
    // categories: {analytics: 'Analytics (enhanced details when connected to the analytics tracker)'},
    // The line naming a category's tags from externalTags; must contain {tags}.
    // categoryTags: 'Includes: {tags}',
    // optOut: 'Opt out of sale, sharing, or targeted advertising in connected tools',
    // optOutHelp: 'This opt-out disables the marketing category and signals connected providers. It cannot enforce choices for tools that are not connected or process an organization-wide privacy request.',
    // gpcNotice: 'Your browser sends Global Privacy Control. We keep the advertising opt-out on and marketing denied. This signal does not grant analytics consent.',
    // storageNotice: 'Your category choices, opt-out, policy revision, and save time are stored in this browser for up to {days} days. No visitor identifier is added.',
    // save: 'Save selected choices',
    // close: 'Close privacy settings',
    // Announced to screen readers after a choice.
    // statusApplied: 'Your privacy choices have been applied.',
    // statusNotSaved: 'They could not be saved. Choose again on your next visit.',
    // statusOtherTab: 'Privacy choices were updated in another tab.',
    // Privacy request form, shown only with formspreeEndpoint or grantUrl and
    // grantSiteKey. requestDisclosure, requestSending and requestSent name
    // Formspree and show only with it; GRANT shows the three requestGrant lines.
    // requestDisclosure: 'Submitting this form sends your email address, request type, and optional message to Formspree for this website’s operator. Nothing is sent until you submit. No visitor identifier or page URL is added. Do not include sensitive information.',
    // requestEmail: 'Email address',
    // requestType: 'Request type',
    // requestAccess: 'Access my data',
    // requestDelete: 'Delete my data',
    // requestCorrect: 'Correct my data',
    // requestOptOut: 'Opt out of sale, sharing, or targeted advertising',
    // requestMessage: 'Message (optional, up to 2,000 characters)',
    // requestSubmit: 'Submit privacy request',
    // requestInvalid: 'Enter a valid email address and request type, and keep your message within 2,000 characters.',
    // requestUnavailable: 'This request could not be sent. Use the contact information in this website’s privacy notice.',
    // requestSending: 'Sending your request to Formspree…',
    // requestFailed: 'Your request could not be submitted. Your entries are still here; retry or use the contact information in this website’s privacy notice.',
    // requestSent: 'Your request was submitted to Formspree for this website’s operator. The operator must review and process it; submission does not erase stored data.',
    // requestGrantDisclosure: 'Submitting this form sends your email address, request type, and optional message to this website’s GRANT install, the service its operator uses for privacy requests. GRANT emails you a link to confirm the request, and nothing is acted on until you open it. Nothing is sent until you submit. No visitor identifier or page address is added. Do not include sensitive information.',
    // requestGrantSending: 'Sending your request to this website’s GRANT install…',
    // requestGrantSent: 'Check your email: this website’s GRANT install sent you a link to confirm this request. Nothing is acted on until you open it, and confirming it does not erase stored data.',
    // Cookie declaration wording; categoryCookies must keep {cookies}.
    // declarationCaption: 'Cookies and similar storage',
    // declarationName: 'Name',
    // declarationProvider: 'Provider',
    // declarationCategory: 'Category',
    // declarationPurpose: 'Purpose',
    // declarationDuration: 'Duration',
    // declarationNecessary: 'Necessary',
    // categoryCookies: 'Cookies and storage: {cookies}',
    // Tracker list wording, and the region choice's label.
    // categoryTrackersLink: 'Trackers and cookies',
    // regionLabel: 'Region',
    // trackerListLink: 'Trackers on this website',
    // requestLink: 'Make a privacy request',
    // trackerListIntro: 'These are the trackers and cookies this website’s operator listed in this banner, grouped by consent category. It may not be complete: anything the website loads outside these settings is not listed.',
    // trackerListNoConsent: 'Runs without a consent choice',
    // trackerListEmpty: 'Nothing is listed in this category.',
    // trackerListAllowed: 'Allowed now',
    // trackerListDenied: 'Not allowed now',
    // trackerListCookies: 'Cookies and storage',
    // trackerListBack: 'Back to privacy choices',
    // requestBack: 'Back to privacy choices',
    // Do Not Sell or Share view wording (used when doNotSellLink is true).
    // doNotSellLink: 'Do Not Sell or Share My Personal Information',
    // doNotSellTitle: 'Do Not Sell or Share My Personal Information',
    // doNotSellIntro: 'You can opt out of this website selling or sharing your personal information, including sharing it for targeted advertising. Opting out turns off the categories below in this browser and tells this website’s connected tools.',
    // doNotSellCategories: 'Turned off when you opt out: {categories}',
    // doNotSellNoCategories: 'This website lists no optional category that it sells or shares. Opting out still records your choice in this browser.',
    // doNotSellOptedOut: 'You have opted out in this browser.',
    // doNotSellNotOptedOut: 'You have not opted out in this browser.',
    // doNotSellGpc: 'Your browser sends Global Privacy Control, which this website treats as a request to opt out in this browser. To undo it, turn the signal off in your browser.',
    // doNotSellUndo: 'To undo this, go back to privacy choices, clear the opt-out box and save.',
    // doNotSellScope: 'This choice is saved in this browser only. Make it again on other browsers and devices. To ask this website to stop selling or sharing personal information it already holds, send a privacy request.',
    // doNotSellButton: 'Opt out of selling and sharing',
    // doNotSellRequest: 'Send an opt-out request',
    // doNotSellBack: 'Back to privacy choices',
  },

  // Colors as '#RRGGBB'. Text, links and button labels need 4.5:1 contrast
  // against their background, and buttons need a background or border with 3:1
  // against the banner. Every button shares these colors, so no choice looks preferred.
  theme: {
    // background: '#FFFFFF',  /* banner and dialog background */
    // text: '#202124',  /* headings and paragraphs */
    // accent: '#2459B8',  /* links, focus outlines and checkboxes */
    // border: '#202124',  /* banner, dialog and field borders */
    // buttonBackground: '#FFFFFF',  /* every button */
    // buttonText: '#202124',  /* button labels */
    // buttonBorder: '#202124',  /* button borders */
  },

  buttons: {
    // The banner's buttons, in order, from 'reject', 'accept' and 'manage'
    // (manage opens the preferences). reject is required, plus accept or manage.
    // show: ['reject', 'accept', 'manage'],
    // The button that reopens the banner later: 'bottom-right', 'bottom-left',
    // or 'hidden' if every page links to SubschemaCheck.open() instead.
    // reopen: 'bottom-left'
  }
};
