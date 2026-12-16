#!/bin/sh
# SPDX-License-Identifier: AGPL-3.0-only
#
# Example for a client site's build: fetch the pinned CHECK by Subschema file, check it
# against consent.lock, and write it into the site's own assets so it is served
# first-party. Needs only sh, curl, tar and a SHA-256 tool; no Node.
#
#   sh fetch-subschema-check.sh [--lock consent.lock] [--dest public/assets/subschema-check.min.js] [--strict]
#
# consent.lock (commit it next to the file):
#   name=@subschema-llc/check
#   version=0.1.0
#   file=subschema-check.min.js
#   sha256=<64 hex characters, from the release's .sha256 file>
#
# Sources, tried in order until one matches the lock's sha256:
#   1. the npm registry tarball (SUBSCHEMA_CHECK_REGISTRY, default https://registry.npmjs.org)
#   2. jsDelivr's npm mirror     (SUBSCHEMA_CHECK_CDN, default https://cdn.jsdelivr.net/npm)
#   3. an optional mirror such as Cloudflare R2 (SUBSCHEMA_CHECK_MIRROR, unset by default;
#      the file is read from $SUBSCHEMA_CHECK_MIRROR/<version>/<file>)
#
# If the file at --dest already matches the lock, nothing is downloaded. If every
# download fails, the copy already at --dest is kept and the build goes on with a
# warning; pass --strict (or SUBSCHEMA_CHECK_STRICT=1) to fail the build instead.
# A downloaded file that does not match the lock is never written.

set -eu

lock=consent.lock
dest=public/assets/subschema-check.min.js
strict=${SUBSCHEMA_CHECK_STRICT:-0}
registry=${SUBSCHEMA_CHECK_REGISTRY:-https://registry.npmjs.org}
cdn=${SUBSCHEMA_CHECK_CDN:-https://cdn.jsdelivr.net/npm}
mirror=${SUBSCHEMA_CHECK_MIRROR:-}
# Downloads are HTTPS only. The package's own tests point this at a local
# http:// server; a real build should leave it alone.
protocols=${SUBSCHEMA_CHECK_CURL_PROTO:-=https}

while [ $# -gt 0 ]; do
  case "$1" in
    --lock) lock=$2; shift 2 ;;
    --dest) dest=$2; shift 2 ;;
    --strict) strict=1; shift ;;
    *) echo "Usage: $0 [--lock consent.lock] [--dest path/to/subschema-check.min.js] [--strict]" >&2; exit 2 ;;
  esac
done

say() { echo "subschema-check: $*" >&2; }

hash_file() {
  if command -v sha256sum > /dev/null 2>&1; then sha256sum "$1" | cut -d ' ' -f 1
  elif command -v shasum > /dev/null 2>&1; then shasum -a 256 "$1" | cut -d ' ' -f 1
  else openssl dgst -sha256 -r "$1" | cut -d ' ' -f 1
  fi
}

lock_value() {
  sed -n "s/^$1=//p" "$lock" | tail -n 1 | tr -d '\r'
}

[ -f "$lock" ] || { say "no lock file at $lock"; exit 1; }
name=$(lock_value name)
version=$(lock_value version)
file=$(lock_value file)
expected=$(lock_value sha256)
[ -n "$file" ] || file=subschema-check.min.js

# Refuse anything that could turn into a different URL or path.
echo "$name" | grep -Eq '^(@[a-z0-9][a-z0-9._~-]*/)?[a-z0-9][a-z0-9._~-]*$' || { say "bad name in $lock"; exit 1; }
echo "$version" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$' || { say "bad version in $lock"; exit 1; }
case "$file" in
  subschema-check.min.js|subschema-check.js|gtm-consent-mode.min.js|gtm-consent-mode.js) ;;
  *) say "bad file in $lock"; exit 1 ;;
esac
echo "$expected" | grep -Eq '^[0-9a-f]{64}$' || { say "bad sha256 in $lock"; exit 1; }

if [ -f "$dest" ] && [ "$(hash_file "$dest")" = "$expected" ]; then
  say "$dest already matches $name@$version"
  exit 0
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT INT TERM

install_if_match() {
  [ -s "$1" ] || return 1
  actual=$(hash_file "$1")
  if [ "$actual" != "$expected" ]; then
    say "$2 gave a file with sha256 $actual, not the locked $expected; ignored"
    return 1
  fi
  mkdir -p "$(dirname "$dest")"
  cp "$1" "$dest.tmp.$$"
  mv "$dest.tmp.$$" "$dest"
  say "installed $name@$version $file from $2"
  exit 0
}

fetch() {
  curl -fsSL --proto "$protocols" --tlsv1.2 --retry 2 --connect-timeout 10 --max-time 60 -o "$2" "$1"
}

# 1. npm registry tarball: <registry>/<name>/-/<name without scope>-<version>.tgz
tarball="$registry/$name/-/${name##*/}-$version.tgz"
if fetch "$tarball" "$work/package.tgz" 2> /dev/null \
  && tar -xzf "$work/package.tgz" -C "$work" "package/dist/$file" 2> /dev/null; then
  install_if_match "$work/package/dist/$file" "the npm registry" || true
else
  say "could not download $tarball"
fi

# 2. jsDelivr, which mirrors every npm version.
if fetch "$cdn/$name@$version/dist/$file" "$work/cdn.js" 2> /dev/null; then
  install_if_match "$work/cdn.js" "jsDelivr" || true
else
  say "could not download from jsDelivr"
fi

# 3. Optional mirror (for example a Cloudflare R2 bucket on a Subschema domain).
if [ -n "$mirror" ]; then
  if fetch "${mirror%/}/$version/$file" "$work/mirror.js" 2> /dev/null; then
    install_if_match "$work/mirror.js" "the mirror" || true
  else
    say "could not download from the mirror"
  fi
fi

if [ -f "$dest" ]; then
  say "WARNING: no source gave a file matching $lock; keeping the existing $dest (sha256 $(hash_file "$dest"))"
  [ "$strict" = 1 ] && exit 1
  exit 0
fi
say "no source gave a file matching $lock, and there is no existing $dest to keep"
exit 1
