# Releasing CHECK by Subschema

CHECK by Subschema (`micro-consent-dropins/`) is released on its own, separate from
Aggregate. Its releases are tagged `consent-vX.Y.Z`; Aggregate's release
workflow and update checker only look at `v*` tags, so the two never mix.

| File | Purpose |
| --- | --- |
| `release/package.json` | npm name and version of the package. The version here is the release version. |
| `release/README.md` | README in the npm package and the zip. `{{version}}`, `{{name}}`, `{{basename}}`, `{{sha256}}` and `{{sri}}` are filled in by the build. |
| `release/fetch-subschema-check.sh` | Build step for client sites: download a pinned version and check it against `consent.lock`. Shipped in the package and the zip. |
| `../scripts/build-check.cjs` | Builds `dist/`, the npm package folder, the zip, checksums and release notes. |
| `../.github/workflows/consent-release.yml` | Tests, builds and publishes on a `consent-v*` tag; a dry run on pull requests. |

## Where a release goes

1. **npm** (required). Immutable once published. Client builds use
   `npm install`, or download the registry tarball with `curl` and `tar` and no
   Node. Neither touches GitHub, so GitHub's rate limits don't apply.
2. **jsDelivr and unpkg** (automatic). Both mirror every npm version, so
   `https://cdn.jsdelivr.net/npm/<name>@<version>/dist/subschema-check.min.js`
   works as soon as npm has the version. Nothing to set up.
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
   The package name is `@subschema/check`, which needs you to control the npm
   organization `subschema`. On Dec 15, 2026 an npm organization with that name
   already existed and held older `subschema` and `subschema-*` packages that
   are not ours. If you don't control it, pick a scope you can own (for example
   `@subschema-llc/check`) and change `name` in `release/package.json`.
   `@subschema/check` itself was not published yet.
2. **`NPM_TOKEN` secret.** Create a granular access token with read and write
   access to the `subschema` organization's packages, and save it as the
   repository secret `NPM_TOKEN` (Settings > Secrets and variables > Actions).
   After the first publish you can switch the package to npm's trusted
   publishing for this workflow and remove the token; the workflow's token
   check would then need to come out.
3. **Protect the tags.** Pushing a `consent-v*` tag publishes to npm, so add a
   tag ruleset that lets only maintainers create `consent-v*` tags.
4. **Cloudflare R2 (optional).** Create a bucket and an R2 API token with
   Object Read & Write on that bucket only, then add the repository secrets
   `R2_ACCOUNT_ID`, `R2_BUCKET`, `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`.
   To serve it publicly, connect a custom domain to the bucket and set the
   repository variable `R2_PUBLIC_BASE_URL` (for example
   `https://cdn.example.com`). Without the secrets the step is skipped.

## Cutting a release

1. Change `version` in `release/package.json` in a pull request. The pull
   request runs the build and an `npm publish --dry-run`.
2. After it merges, tag that commit and push the tag:

   ```sh
   git tag consent-v0.1.0 <commit>
   git push origin consent-v0.1.0
   ```

3. The workflow checks the tag matches the version, runs the tests, builds,
   publishes to npm, creates the GitHub release and uploads to R2 if set up. A
   rerun skips anything already published after checking it is the same file.

Build locally with `npm ci --ignore-scripts` and then
`node scripts/build-check.cjs` (output in `var/check-release/`).
`--no-minify` skips the minified file when Terser isn't installed.
