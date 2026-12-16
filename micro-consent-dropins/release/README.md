# CHECK by Subschema {{version}}

CHECK by Subschema is a cookie consent banner and preferences dialog with no
dependencies. It runs on its own, configured by a plain JavaScript object, or
takes its settings from the CHECK Google Tag Manager template. It never
needs the Aggregate server.

**No compliance guarantee.** CHECK is a tool built with privacy best practices
in mind. It is not legal advice and does not guarantee compliance with the GDPR,
the CCPA/CPRA, CIPA or any other law. The organization that deploys it is
responsible for its website's compliance, with its own legal counsel reviewing
its configuration, privacy notice and cookie list. Read `DISCLAIMER.md` in this
package before you deploy.

## What's included

| File | Use |
| --- | --- |
| `dist/subschema-check.min.js` | The banner in one file, stylesheet included. Host this one. |
| `dist/subschema-check.js` | The same file, readable. |
| `dist/gtm-consent-mode.min.js` | Optional Google Consent Mode adapter for sites that use gtag.js **without** GTM. Don't load it on a site that uses the GTM template. |
| `*.sha256` | SHA-256 of each file, to check a download. |
| `consent-config.js` (`src/` in the npm package) | Every setting with its default, ready to edit. |
| `tools/fetch-subschema-check.sh` (zip: top level) | Build step that downloads a pinned version and checks it. |
| `DISCLAIMER.md` | No compliance guarantee: what CHECK is and isn't, and who is responsible for compliance. |
| `LICENSE` | AGPL-3.0-only. Keep the license header at the top of the file you host. |

## Get the file

Pin an exact version everywhere. A published version never changes, so a
pinned version always gives the same file.

**npm (Node builds):**

```sh
npm install --save-exact {{name}}@{{version}}
```

Then copy `node_modules/{{name}}/dist/subschema-check.min.js` into your site's
assets as part of your build, so it is served from your own domain.

**Any build, no Node:** the npm registry serves every version as a plain
archive that `curl` and `tar` can read.

```sh
curl -fsSL https://registry.npmjs.org/{{name}}/-/{{basename}}-{{version}}.tgz \
  | tar -xzO package/dist/subschema-check.min.js > public/assets/subschema-check.min.js
echo "{{sha256}}  public/assets/subschema-check.min.js" | sha256sum -c -
```

For a build that should check the file and keep working when a download fails,
commit `consent.lock` and the file, and run `fetch-subschema-check.sh` in the
build. It tries the npm registry, then jsDelivr, then an optional mirror, writes
the file only when its SHA-256 matches the lock, and keeps the committed copy if
every download fails.

```sh
sh tools/fetch-subschema-check.sh --lock consent.lock --dest public/assets/subschema-check.min.js
```

To update, change `version` and `sha256` in `consent.lock` (the zip's
`consent.lock` is filled in for {{version}}) and run it again.

**Hosted script, no build:** jsDelivr and unpkg mirror every npm version.

```html
<script src="https://cdn.jsdelivr.net/npm/{{name}}@{{version}}/dist/subschema-check.min.js"
        integrity="{{sri}}" crossorigin="anonymous" defer></script>
```

`https://unpkg.com/{{name}}@{{version}}/dist/subschema-check.min.js` serves the
same file. A third-party host sees your visitors' IP addresses, so a copy on
your own domain is the better choice for a consent banner.

**Manual download:** `subschema-check-{{version}}.zip` on the GitHub release
`consent-v{{version}}` holds the file, its checksum, this README, the license
and an editable config.

## Install

### Standalone (no tag manager)

The script tag alone shows the default opt-in banner. To change settings, edit
`consent-config.js` and load it before the banner:

```html
<script src="/assets/consent-config.js" defer></script>
<script src="/assets/subschema-check.min.js" defer referrerpolicy="no-referrer"></script>
```

A separate config file needs no Content Security Policy nonce. An inline
`<script>` that sets `window.SubschemaCheckConfig` works too; give it your CSP
nonce. Once loaded, the banner's JavaScript API is `window.SubschemaCheck`
(for example `SubschemaCheck.open()` on a "Cookie settings" link).

### With Google Tag Manager

Add the GTM mode attribute, put the banner in `<head>` beside the GTM snippet,
and import the CHECK GTM template (repository
`Subschema-LLC/aggregate-dropin-consent-gtm-template`), firing on Consent
Initialization - All Pages:

```html
<script src="/assets/subschema-check.min.js" async data-subschema-check-mode="gtm" referrerpolicy="no-referrer"></script>
<!-- Google Tag Manager snippet here -->
```

In GTM mode the banner waits for the template's settings. A `consent-config.js`
loaded before it is used as the fallback if GTM is blocked.

Full documentation of every setting:
https://github.com/Subschema-LLC/aggregate/tree/consent-v{{version}}/micro-consent-dropins
