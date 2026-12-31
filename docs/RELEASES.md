# Signed release packages

[Updating](UPDATES.md) · [Configuration](CONFIGURATION.md) · [JavaScript build](JS-BUILD.md)

GitHub Releases on the public `Subschema-LLC/aggregate` repository host installable ZIPs. A separate artifact repository is unnecessary. Installations check versions without Git, verify packages against an independently trusted key, and install them in place with `app:updates:apply` or the dashboard **Install update** button, keeping their configuration.

Before the first public release, complete the [repository and reporting setup](PUBLIC-RELEASE.md).

## Branch settings

Deployments select their update channel in the active aggregate YAML configuration:

```yaml
updates_branch: master
```

`master` is the default when omitted. Environment-specific files or `environments` entries can override it; uppercase environment variables do not override this setting. Git checks compare against this upstream branch, even if the checkout is on another branch or detached. Source pulls require the local branch to match and never switch branches automatically.

Maintainers select the publishing branch in the tracked `config/release.yaml`:

```yaml
branch: master
```

The release workflow runs only on that branch and releases its newest commit. Keep this separate from each customer's installed configuration. ZIP update checks use the manifest's explicit branch, since GitHub's `target_commitish` can be a branch name or a commit hash.

## One-time maintainer setup

Generate an Ed25519 signing key pair on a trusted machine with PHP sodium. Keep the private file outside the repository:

```bash
mkdir -p "$HOME/.config/aggregate-release"
php scripts/sign-release.php --generate-keypair \
  "$HOME/.config/aggregate-release/private.key" \
  config/release-signing.pub
```

The helper creates a private file with mode `0600` and refuses to overwrite existing destinations. It prints file paths, never key contents. Commit **only** `config/release-signing.pub`, which contains the base64 public key. Add the contents of the private file as the **`RELEASE_SIGNING_PRIVATE_KEY`** secret in the **`release-signing`** GitHub Actions environment (configured with required reviewers), which is used only by the isolated `sign` job after packaging completes. Back up the private key securely; never place it in application YAML, an environment example, or a ZIP.

The public key and Actions secret are intentionally not generated or populated by this source change. Until both are configured and match, the release workflow stops in the `sign` job, which names the problem: the secret is empty, is not base64, holds the public key instead of the private key, or does not match `config/release-signing.pub`. Check a key locally the same way without printing it:

```bash
RELEASE_SIGNING_PRIVATE_KEY="$(cat "$HOME/.config/aggregate-release/private.key")" \
  php scripts/sign-release.php --check-key
```

The workflow builds the publishing branch's newest commit, so commit `config/release-signing.pub` and promote it to that branch before the first [release](#publish-a-release). Future key rotation needs a trust transition for existing installations; replacing a key in a downloaded package does not authorize that new key.

## Version numbers

Releases use calendar versions: `vYYYY.MM.NN`, the year, the two-digit month, and
`NN`, the release's number within that month starting at `01`. `NN` is not the day:
the first release in September 2026 is `v2026.09.01`, the second is `v2026.09.02`,
and the first in October is `v2026.10.01`. Numbering continues after the highest
existing release for the month; a skipped number is not reused.

A hotfix adds a fourth number to the latest release, starting at `1`: the first fix to
`v2026.09.02` is `v2026.09.02.1`, the next `v2026.09.02.2`. The next regular release
is still `v2026.09.03` (or the next month's `01`); hotfix numbers never change it.

The release workflow chooses the version for you. To see what it would choose, or to
check a tag:

```bash
python3 scripts/release-version.py next            # next release for the current UTC month
python3 scripts/release-version.py next --month 2026.10
python3 scripts/release-version.py next --hotfix   # next hotfix of the latest release
python3 scripts/release-version.py check v2026.09.01
```

The month is the UTC month, so a release on the evening of the last day of a month in
the Americas may already belong to the next one.

The release workflow and `build-release.py` accept only these formats; a tag such as
`v2026.9.1`, `v2026.09.00`, `v2026.09.01.0` or `v1.2.3` fails before anything is
built. Package metadata and file names drop the `v` (`2026.09.01`,
`aggregate-2026.09.01.1.zip`). Installations order versions by year, month, index and
hotfix, so a hotfix is newer than its release and older than the next one, every
calendar release is newer than an earlier `X.Y.Z` package, and installations from such
packages can still read their own metadata and update.

Installations older than hotfix numbering skip hotfix releases: they are offered the
next regular release, and every hotfix after it.

## Publish a release

Follow the [branching strategy](../CONTRIBUTING.md#branching-strategy): working
branches start from `development` and merge back into it through contributor PRs.

1. Open and merge a promotion PR from `development` to `uat`, then complete user acceptance testing. Submit any fixes through working-branch PRs to `development` and promote them to `uat` for testing too.
2. After acceptance testing passes, open and merge a promotion PR from `uat` to `master`. Production publishing defaults to `master`; maintainers using a different publishing branch must keep `config/release.yaml` aligned with their production target.
3. In **Actions → Publish release → Run workflow**, choose the publishing branch and:
   - **kind**: `release` for the next [calendar version](#version-numbers) of the current UTC month, or `hotfix` for the next hotfix of the latest release.
   - **label**: `Beta` titles the release "Beta v2026.11.05"; `none` titles it "v2026.11.05". The label is only the title: the release is published as a stable GitHub release either way, because installations ignore prereleases.
4. The workflow chooses the version and builds the branch's newest commit, even if the branch moves during the run. It tests PHP, JavaScript, and release tooling; prepares clean production dependencies; compiles dashboard and minified browser assets; creates and signs the ZIP; boots the extracted package; and verifies it with the application's own verifier.
5. Only then does it tag the commit, create the release with its generated notes, attach the ZIP, manifest and signature with the update bundle, and publish it. Installations are offered it from then on. Edit the release notes on GitHub if you like; never replace the files.

Do not create tags or releases by hand: the workflow refuses a commit that already has a release tag, and only runs on the publishing branch. Runs wait for each other, so two runs never choose the same version.

A failed run creates no tag or release. Fix the cause, promote the fix to the publishing branch, and run the workflow again; it chooses the same version if nothing was released in between. If only the last job fails, for example on a GitHub outage, rerun that job: it reuses the tag it created for the same commit. If it reports a release with fewer than four files, delete that release on GitHub (the tag stays) and rerun the job. The workflow never replaces a published release's files; a correction is a new release or hotfix.

Each release includes:

| Asset | Purpose |
| --- | --- |
| `aggregate-YYYY.MM.NN.zip` | Application source, production dependencies, configuration defaults and examples, built assets, public signing key, embedded `release.json`, and `release-files.json` (the SHA-256 of every file in the package) |
| `aggregate-release.json` | Version, repository, branch, commit, UTC build time, runtime requirements, ZIP filename, size, and SHA-256 |
| `aggregate-release.json.sig` | Base64 detached Ed25519 signature over the exact manifest bytes |
| `aggregate-update-YYYY.MM.NN.zip` | The update bundle: the three files above, unchanged and uncompressed, so a manual update is one download. Installations verify its contents exactly as the three files; the self-updater keeps reading the three files |

The workflow uses short-lived Actions artifacts to transfer files between jobs; customers download durable GitHub Release assets. Packages contain no development dependencies, application cache, logs, database files, user configuration, branding uploads, or deployment secrets. They include a generated production `.env` with an empty `APP_SECRET`; configure `.env.local` before installation. The readable tracker and its BSD license remain alongside generated minified scripts.

PHP requirements come from Composer's generated platform check with a baseline of PHP 8.2; required extensions include production Composer requirements and packaging/verification requirements. The host also needs the PDO driver for its chosen database. PHP/platform checks do not establish database-server compatibility or migration readiness.

## Check and verify on an installation

The deployment-wide `updates` [feature flag](FEATURE-FLAGS.md) must be enabled
(the default) for these commands and the Updates page. Its navigation visibility
is independent of availability. Disabling it also blocks Git source pulls;
re-enable it through active YAML or the Feature flags admin page when needed.

```bash
php bin/console app:updates:check --refresh --json
php bin/console app:updates:verify-package \
  /path/to/aggregate-2026.09.01.zip \
  /path/to/aggregate-release.json \
  /path/to/aggregate-release.json.sig
php bin/console app:updates:verify-package /path/to/aggregate-update-2026.09.01.zip
```

The Updates page uses the same checks. A source checkout with its own `.git` uses Git; a ZIP installation with `release.json` and no `.git` uses stable releases without invoking Git. Keep `release.json` from the original package intact; invalid metadata is reported as an error. Source ZIPs automatically supplied by GitHub do not contain this production package or its metadata.

Release discovery checks stable versions, configured branch, asset metadata, and PHP/extension compatibility. It does **not** verify signatures or download/extract the ZIP. Results are cached for one hour, errors for one minute.

Without a token, the check reads the release GitHub marks as latest through its public download links (`https://github.com/OWNER/NAME/releases/latest/download/aggregate-release.json`, which redirects to the tagged release and then to GitHub's file CDN), and downloads install files the same way. These links are not GitHub REST API calls, so they do not count against the API's 60 requests an hour per IP address, and a check costs three small requests. Only when that latest release cannot be used here (it was built from another `updates_branch`, needs newer PHP or extensions, a specific older version was asked for, or the latest release has no package manifest) does the check fall back to the bounded API search, which examines at most 60 release entries and 20 manifests (about one API call per page and per manifest). It reads the newest first, so the older releases it leaves out never hide an update: a site on the newest release found is up to date. Only when nothing it read can be installed here does it say that the search was limited. With `AGGREGATE_GITHUB_TOKEN` set, the API search is always used, which also reads a private repository.

Publishing therefore keeps one rule: the newest packaged release must be the one GitHub marks as **Latest** (the publish workflow does this). A source-only release marked latest makes every installation fall back to the API search.

The verification command uses the independently trusted public key already installed at `config/release-signing.pub`. A deployment may explicitly override it in YAML:

```yaml
updates_signing_public_key: 'BASE64_ED25519_PUBLIC_KEY'
```

The command verifies the signature, branch, runtime requirements, ZIP size/hash, bounded archive layout, and agreement with embedded `release.json`. Unsafe paths, symlinks, duplicate/case-conflicting paths, missing required files, and oversized archives are rejected. Inputs must be local files; the command performs no network requests, extraction, file replacement, or database changes. It checks the PHP runtime running the command; verify that the web process uses a compatible runtime too. Signature verification requires a public key trusted independently of the package being verified, including during initial installation.

## Update an installation

Release ZIPs are the recommended update method (`updates_method: release`) and
work for every installation that is not a Git clone of the repository; the
[update guide](UPDATES.md) compares them with repository updates. On the dashboard **Updates** page, use **Download from GitHub**, or **Upload a release
ZIP** with the update bundle (or the ZIP with its manifest and signature) when the
server cannot reach GitHub; the
page's system check shows anything that would stop the update. From the command
line, run as the user that owns the application files:

```bash
php bin/console app:updates:apply --preflight   # checks only; changes nothing
php bin/console app:updates:apply                # downloads, verifies and installs the newest release
php bin/console app:updates:apply --release=2026.10.01
php bin/console app:updates:apply \
  --package=/path/to/aggregate-2026.10.01.zip \
  --manifest=/path/to/aggregate-release.json \
  --signature=/path/to/aggregate-release.json.sig
php bin/console app:updates:apply --package=/path/to/aggregate-update-2026.10.01.zip
```

Add `--database-backup-confirmed` for PostgreSQL, MySQL, MariaDB and SQL Server
after backing up the database; SQLite is snapshotted automatically. Administrators
can start the same update from the dashboard **Updates** page. Downgrades are refused.

The update runs these steps and records them in `var/updates/state.json`, so it can
be resumed with `--resume` after an interruption. A lock prevents two updates at once.

1. **Download and verify** the three release assets (skipped for local files). The
   manifest signature, branch, runtime requirements, package checksum and archive
   layout are checked as by `app:updates:verify-package`.
2. **Stage and plan.** The ZIP is extracted under `var/updates/staging/`, every file
   is checked against `release-files.json`, and the update works out which files
   change. It stops here, before anything changes, if a file is not writable or an
   edited configuration default conflicts with an existing override.
3. **Maintenance and backup.** Web requests get a 503 page; workers are signalled;
   an SQLite database is copied into the backup.
4. **Install files** in place, dependencies first, each file written to a temporary
   file and renamed. Every replaced or removed file is copied to
   `var/updates/backups/<id>/` first. `release.json` and `release-files.json` are
   written last. If this step fails, the files are restored automatically.
5. **Continue with the new code.** A fresh `app:updates:apply --resume` process runs
   migrations, `app:analytics:glossary:sync`, cache warmup and the worker restart
   signal, writes `var/php-reload-requested` for a panel that
   [reloads PHP](UPDATES.md#reload-php-after-an-update), then leaves maintenance
   mode and removes the staging copy.

How files are treated:

| Files | Update behavior |
| --- | --- |
| `.env.local`, `.env.*.local`, `.env.prod`, `config/aggregate.yaml`, `config/aggregate_*.yaml`, `config/websites.yaml`, `config/website-scopes.yaml`, `config/website-scopes/`, `config/tag-manager/sites/`, `config/*.local.yaml`, `config/secrets/`, `var/` (except `var/browser/`) | Never replaced or deleted. Packages cannot contain them: the builder refuses them and the updater rejects a package that includes one. |
| `config/goals.yaml`, `config/navigation.yaml`, `config/quick_search.yaml` | Edits move to `config/NAME.local.yaml` (see [local overrides](CONFIGURATION.md#local-overrides-for-shipped-defaults)); the new default is installed. |
| `.env` | Existing values kept; keys new in the release are appended. |
| `config/release-signing.pub` | The installed trusted key is never replaced by a package. |
| `public/.htaccess`, `public/robots.txt` | Kept when you changed them; the release's version is saved in the backup's `incoming/` folder. |
| Other shipped files | Replaced when they changed. Locally edited copies are reported and kept in the backup. |
| Files in release-owned directories (`src`, `templates`, `translations`, `migrations`, `assets`, `micro-consent-dropins`, `scripts`, `vendor`, `public/assets`, `public/bundles`, `config/packages`, `config/routes`) that the new release does not ship | Removed after backup, so stale classes cannot be autoloaded. Keep custom code outside these directories. |
| Root files that the previous release shipped and the new one does not | Removed when unchanged; kept and reported when you edited them. |

Installations whose code predates `app:updates:apply` (such as the v0.2
prerelease) need one manual update, described below; later updates use the
command. An installation without `release.json`, such as files copied by a
deployment tool without `.git`, is offered the latest release; installing it records the version. The comparison
uses the installed `release-files.json`. When it is missing, for example after a
manual deployment, the update still runs, but because unchanged
files cannot be told apart from edits, any shipped config default that differs from
the new one is kept as an override; review those override files after the update. Packages without `release-files.json` cannot be applied automatically;
install them manually as described below.

Recovery keeps files and the database separate:

- `php bin/console app:updates:rollback` restores the files the last update changed
  (Git checkouts return to the previous commit) and warms the cache. It never
  reverses migrations. `--restore-database` additionally restores the SQLite
  snapshot, discarding data recorded since the update started.
- If the console cannot start, `php scripts/restore-update-files.php` restores the
  files from the backup without loading the application and leaves maintenance
  mode on; then run `cache:clear` and `app:updates:maintenance off`.
- `app:updates:maintenance on|off|status` controls the maintenance page directly.

## Install or deploy a verified package

The ZIP contains its files at the archive root. Extract it into a fresh application directory, point the web server at `public/`, and open the site. No Git, Composer, or Node installation is needed on the target server for a prepared release package.

Until the installation has an application secret and a database, every request gets a **setup page** instead of the application (`config/setup.php`, loaded by `public/index.php` before Composer). It:

- checks the PHP version and extensions against the package's `release.json` (PHP 8.2 passes, with a warning about its [security fixes](UPDATES.md#troubleshooting)), the prepared dependencies, write access, and that the document root exposes only `public/`, and (with JavaScript) that application routes and `/aggregate.js` reach PHP;
- asks for the one-time code that it writes to `SETUP-CODE.txt` in the application directory, so only someone who can read the server's files can continue;
- tests a MySQL/MariaDB or PostgreSQL connection, or creates the SQLite file, checks that the user can create tables and views and that the database holds no other application's tables, and detects the `serverVersion`;
- writes `.env.local` (mode `0600`, never replacing an existing file) with a new `APP_SECRET` and the `DATABASE_URL`, then continues to `/install`.

`/install` accepts the code from that browser's cookie, or asks for it in another browser, and deletes `SETUP-CODE.txt` once the administrator exists. The setup page never appears when `.env.local`, `.env.local.php`, a non-empty `APP_SECRET` in `.env`, `.env.prod` or `.env.prod.local`, or a real `APP_SECRET` or `DATABASE_URL` environment variable exists. Deployments that write `.env.local` themselves are unaffected. To run the setup page again, delete `.env.local`. The [deployment guide](../DEPLOYMENT.md#release-zip-on-a-web-host) walks through it and links step-by-step hosting panel guides.

To update an existing installation, prefer [`app:updates:apply`](#update-an-installation). To deploy manually instead (for example, from a package without `release-files.json`), stage the new directory and retain deployment data deliberately:

- Preserve `.env.local` and other actual environment overrides, the active `config/aggregate.yaml` or environment-specific files, `config/websites.yaml`, `config/website-scopes.yaml` and `config/website-scopes/` with website groups and their settings, and `config/tag-manager/sites/` with each website's tag/CMP settings and environment overrides.
- Preserve `config/*.local.yaml` overrides, and move any edits of the shipped `config/goals.yaml`, `config/navigation.yaml` or `config/quick_search.yaml` into those overrides. Do not carry forward the entire old `config/` directory, which would hide new routes and service definitions.
- Preserve `var/branding`, any SQLite database, and separately configured logo/MMDB paths. Do not share the whole `var/` directory: `var/cache` belongs to the new release and `var/browser` contains that release's compiled tracker, CMP, and tag-manager templates.
- Back up the database and configuration, pause collection/async workers as required, run migrations and rebuild production caches against the preserved configuration, activate the new release, restart workers/reload PHP, and verify `/api/health` before resuming collection.

Replacing application files does not reverse database migrations. File recovery and database restoration need separate procedures. `app:updates:verify-package` only verifies and leaves the installation untouched.

## Local package development

Use Python 3.11+, PHP with sodium, Composer, and the pinned JavaScript build dependency on the build machine. Prepare a **separate clean staging checkout** so installing production dependencies does not remove development tools from your working copy. The workflow is the complete reference for dependency preparation and asset compilation. It excludes development fixtures before compiling the production container.

After preparing the stage, build and sign:

```bash
python3 scripts/build-release.py \
  --source-dir /path/to/prepared-stage \
  --output-dir /path/to/empty-dist \
  --version v2026.09.01 --branch master --commit FULL_COMMIT_SHA
php scripts/sign-release.php \
  /path/to/empty-dist/aggregate-release.json \
  config/release-signing.pub
```

For signing, provide `RELEASE_SIGNING_PRIVATE_KEY` through your local secret manager or CI environment; avoid typing private keys into shell history. `--built-at` accepts a UTC timestamp for reproducible ZIP timestamps. The local builder validates package inputs but does not prove Git ancestry; the release workflow performs that check. Existing outputs are never replaced.

Release-tooling tests run with `python3 -m unittest discover -s tests/Release -p 'test_*.py' -v`. PHP's normal suite covers branch selection, release discovery, package verification, and UI/CLI behavior. Run the extracted ZIP's production container and console commands before publishing.
