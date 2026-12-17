#!/usr/bin/env python3
"""Pack a signed release into one update bundle for manual updates.

The bundle is a ZIP that holds the release ZIP, aggregate-release.json and
aggregate-release.json.sig exactly as published, so an administrator downloads
one file instead of three. It adds nothing to trust: the installation still
checks the signature on aggregate-release.json with its own key, and the
release ZIP against the checksum in that signed manifest. The three files stay
on the release as well, for the self-updater and for anyone who prefers them.
"""

import argparse
import json
from pathlib import Path
import re
import sys
import zipfile

MANIFEST = "aggregate-release.json"
SIGNATURE = "aggregate-release.json.sig"
MAX_MANIFEST_BYTES = 65536
MAX_SIGNATURE_BYTES = 256
VERSION = re.compile(r"^[0-9]{4}\.[0-9]{2}\.[0-9]{2}(\.[0-9]+)?$|^[0-9]+\.[0-9]+\.[0-9]+$")
TIMESTAMP = re.compile(r"^([0-9]{4})-([0-9]{2})-([0-9]{2})T([0-9]{2}):([0-9]{2}):([0-9]{2})Z$")


def bundle_name(version):
    return "aggregate-update-" + version + ".zip"


def read_manifest(directory):
    path = directory / MANIFEST
    data = path.read_bytes()
    if len(data) > MAX_MANIFEST_BYTES:
        raise ValueError(MANIFEST + " is larger than an installation accepts")
    manifest = json.loads(data)
    version = manifest.get("version")
    package = manifest.get("package")
    if not isinstance(version, str) or not VERSION.match(version):
        raise ValueError(MANIFEST + " has no valid version")
    if not isinstance(package, dict) or package.get("filename") != "aggregate-" + version + ".zip":
        raise ValueError(MANIFEST + " does not name the release ZIP aggregate-" + version + ".zip")
    return manifest


def entry_time(manifest):
    match = TIMESTAMP.match(str(manifest.get("built_at", "")))
    if match is None:
        return (1980, 1, 1, 0, 0, 0)
    return tuple(int(part) for part in match.groups())


def build_bundle(directory, output=None):
    """Write the bundle next to the three files (or to output) and return its path."""
    directory = Path(directory)
    manifest = read_manifest(directory)
    package = directory / manifest["package"]["filename"]
    signature = directory / SIGNATURE
    for path in (package, signature):
        if not path.is_file():
            raise ValueError("Missing " + path.name + " in " + str(directory))
    if package.stat().st_size != manifest["package"].get("size"):
        raise ValueError(package.name + " does not have the size its manifest records")
    if signature.stat().st_size > MAX_SIGNATURE_BYTES:
        raise ValueError(SIGNATURE + " is larger than an installation accepts")
    target = Path(output) if output is not None else directory / bundle_name(manifest["version"])
    when = entry_time(manifest)
    # Stored, not compressed: the release ZIP is already compressed, and an
    # installation copies each entry out without inflating anything.
    with zipfile.ZipFile(target, "x", compression=zipfile.ZIP_STORED) as archive:
        for path in (package, directory / MANIFEST, signature):
            entry = zipfile.ZipInfo(path.name, date_time=when)
            entry.compress_type = zipfile.ZIP_STORED
            entry.external_attr = (0o100644 << 16)
            with path.open("rb") as source, archive.open(entry, "w", force_zip64=True) as sink:
                while True:
                    chunk = source.read(1048576)
                    if not chunk:
                        break
                    sink.write(chunk)
    return target


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path, help="Directory holding the release ZIP, aggregate-release.json and its .sig")
    parser.add_argument("--output", type=Path, help="Where to write the bundle (default: aggregate-update-VERSION.zip in the directory)")
    arguments = parser.parse_args()
    try:
        target = build_bundle(arguments.directory, arguments.output)
    except (OSError, ValueError) as error:
        print("Cannot build the update bundle: " + str(error), file=sys.stderr)
        return 1
    print("Wrote " + str(target))
    return 0


if __name__ == "__main__":
    sys.exit(main())
