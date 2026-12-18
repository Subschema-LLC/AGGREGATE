# Releasing CHECK by Subschema

CHECK by Subschema (`micro-consent-dropins/`) is released on its own, separate from
Aggregate. Its releases are tagged `consent-vX.Y.Z`; Aggregate's release
workflow and update checker only look at `v*` tags, so the two never mix.

| File | Purpose |
| --- | --- |
| `release/package.json` | npm name of the package and the first release's version. Later versions are picked by the release workflow; don't bump this by hand. |
| `release/README.md` | README in the npm package and the zip. `{{version}}`, `{{name}}`, `{{basename}}`, `{{sha256}}` and `{{sri}}` are filled in by the build. |
| `release/fetch-subschema-check.sh` | Build step for client sites: download a pinned version and check it against `consent.lock`. Shipped in the package and the zip. |
| `../scripts/build-check.cjs` | Builds `dist/`, the npm package folder, the zip, checksums and release notes, for the version it is given. |
| `../scripts/check-release-version.cjs` | Picks the next version from the `consent-v*` tags and npm, as `scripts/release-version.py` does for Aggregate. |
| `../.github/workflows/consent-release.yml` | Picks the version, tests, builds, tags and publishes on a manual run; a dry run on pull requests. |

## Where a release goes

1. **npm** (required). Immutable once published. Client builds use
   `npm install`, or download the registry tarball with `curl` and `tar` and no
   Node. Neither touches GitHub, so GitHub's rate limits don't apply.
2. **jsDelivr and unpkg** (automatic). Both mirror every npm version, so
   `https://cdn.jsdelivr.net/npm/<name>@<version>/dist/subschema-check.min.js`
   and `https://unpkg.com/<name>@<version>/dist/subschema-check.min.js` work as
   soon as npm has the version. Nothing to set up. The `jsdelivr`, `unpkg` and
   `main` fields in `release/package.json` point at the same file, so the
   address with no file path serves it too. The copy-paste script tags, with
   the integrity (SRI) hash filled in, are in the package README and the
   GitHub release notes; see "Script tags and integrity hashes" below.
3. **GitHub release** (always). Files, the install zip and `SHA256SUMS`, for
   people downloading by hand. Created as not-latest so Aggregate's own release
   stays the latest one.
4. **Cloudflare R2** (optional). The same files under
   `subschema-check/<version>/` in your bucket, only when the R2 secrets are set.
   Client builds can use it as a last fallback with `SUBSCHEMA_CHECK_MIRROR`.

No step ever replaces a published file. To fix a release, publish a new
version (and `npm deprecate` the bad one).

## One-time setup

1. **npm account and scope.** Sign in to npm with two-factor authentication on.
   The package is `@subschema-llc/check`, published under the `subschema-llc`
   npm organization. (The `@subschema` scope on npm belongs to an unrelated
   project, so it can't be used.) The account that creates `NPM_TOKEN` needs
   publish rights in that organization: an owner or admin, or a member of a
   team with write access to its packages.
2. **`NPM_TOKEN` secret.** Create a granular access token with read and write
   access to the `@subschema-llc` scope's packages, and save it as the
   repository secret `NPM_TOKEN` (Settings > Secrets and variables > Actions).
   The first publish creates the package, so the token must cover the whole
   scope, not a list of existing packages. If your account requires two-factor
   authentication for writes, the token needs npm's "bypass two-factor
   authentication" option to publish from a workflow.
   After the first publish you can switch the package to npm's trusted
   publishing for this workflow and remove the token; the workflow's token
   check would then need to come out.
3. **Protect the tags.** Pushing a `consent-v*` tag publishes to npm, so add a
   tag ruleset that lets only maintainers create `consent-v*` tags. The
   workflow also publishes only for repository admins. The release run
   (below) creates the tag itself with the workflow's own token, so the
   ruleset's bypass list must include GitHub Actions (Settings > Rules >
   Rulesets > the ruleset > Bypass list > Add bypass > GitHub Actions, set to
   Always allow). If GitHub Actions isn't offered there, turn off "Restrict
   creations" in the ruleset instead and keep the other rules; the workflow
   still publishes only for repository admins. Without one of the two, the
   run stops before anything is published.
4. **Cloudflare R2 (optional).** Create a bucket and an R2 API token with
   Object Read & Write on that bucket only, then add the repository secrets
   `R2_ACCOUNT_ID`, `R2_BUCKET`, `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`.
   To serve it publicly, connect a custom domain to the bucket and set the
   repository variable `R2_PUBLIC_BASE_URL` (for example
   `https://cdn.example.com`). Without the secrets the step is skipped.

## Cutting a release

Like Aggregate's own release, the workflow picks the version and makes the tag.
Nobody bumps `release/package.json` or pushes a tag.

1. Merge the changes into the branch you publish from: the publishing branch
   in `config/release.yaml` (`master`, where Aggregate's releases run), or the
   default branch (`development`). Pull requests that touch the drop-in run the
   build and an `npm publish --dry-run`.
2. Actions > "CHECK by Subschema package" > Run workflow. Pick `master` (or
   the default branch), tick "Publish to npm", and choose which part of the
   version to raise:
   - **patch** (the default): fixes, `0.1.0` to `0.1.1`.
   - **minor**: new features, `0.1.0` to `0.2.0`.
   - **major**: changes that need sites to change their setup, `0.1.0` to `1.0.0`.

   Unticked, a manual run is only a dry run.
3. The run finds the highest version already tagged `consent-v*` or on npm,
   raises the part you chose, and shows the version it picked in the run
   summary. It stops if the commit is already released. It then runs the
   tests, builds that version, tags the run's commit `consent-v<version>`,
   publishes to npm, creates the GitHub release and uploads to R2 if set up,
   all in this one run. Releases run one at a time, so two runs never pick the
   same version.
4. With npm's staged publishing on, the new version waits on npmjs.com under
   the package's Staged Packages tab until you approve it there (with your
   two-factor code). jsDelivr and unpkg have it only after that.

The version in `release/package.json` stays at the first release's version.
Only a local build without `--version` uses it.

If a run fails after it made its tag, rerun that run's failed jobs: the rerun
keeps the same version and skips anything already published after checking it
is the same file. A new run on the same commit stops with "Already released".
If nothing reached npm and the fix is in the workflow itself, merge the fix and
run the workflow again; it picks the next version, and the unused tag can be
deleted by an admin. Once a version is on npm, never move its tag.

An admin can still publish a chosen version by pushing its tag; the run builds
exactly that version:

```sh
git tag consent-v1.0.0 <commit>
git push origin consent-v1.0.0
```

4. Check the CDN copies (see below).

## Script tags and integrity hashes

The build fills the package README's jsDelivr and unpkg script tags, standalone
and GTM mode (`data-subschema-check-mode="gtm"`), with the version and the
`sha256-` integrity hash of `dist/subschema-check.min.js`. The same tags and
hashes are in `RELEASE_NOTES.md`, which becomes the GitHub release body, and
the workflow prints them in the run summary of every pull request and tag. A
pull request's summary shows the hash a tag of that commit would publish, as
long as nothing else merges first.

After a release, check that the CDNs serve the published file:

```sh
v=0.1.0
curl -fsSL "https://cdn.jsdelivr.net/npm/@subschema-llc/check@$v/dist/subschema-check.min.js" \
  | openssl dgst -sha256 -binary | openssl base64 -A; echo
curl -fsSL "https://unpkg.com/@subschema-llc/check@$v/dist/subschema-check.min.js" \
  | openssl dgst -sha256 -binary | openssl base64 -A; echo
```

Both should print the hash in the release notes, without the `sha256-`.
jsDelivr's API gives the same value as `hash` in
`https://data.jsdelivr.com/v1/packages/npm/@subschema-llc/check@$v?structure=flat`.
A brand-new version can take a few minutes to appear on either CDN.

**Fallback straight from GitHub.** The repository is public, so jsDelivr also
serves its files by tag:
`https://cdn.jsdelivr.net/gh/Subschema-LLC/aggregate@<commit>/micro-consent-dropins/js/consent-ui.js`.
That is the readable source, not the release file: it isn't minified, has no
version header, and loads `../css/consent-ui.css` as a second request that an
integrity hash on the script doesn't cover. Use the full commit hash of the
release tag rather than the tag name, and never a range such as `@1`: the
repository's own `v*` tags would match it. It's a fallback for when npm is
unavailable, not the recommended way to load CHECK.

Build locally with `npm ci --ignore-scripts` and then
`node scripts/build-check.cjs` (output in `var/check-release/`).
`--no-minify` skips the minified file when Terser isn't installed.
