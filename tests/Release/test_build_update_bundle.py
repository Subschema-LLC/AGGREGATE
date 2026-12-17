"""The update bundle carries the three signed release files, unchanged, in one download."""

import hashlib
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
import zipfile


SCRIPT = Path(__file__).resolve().parents[2] / "scripts/build-update-bundle.py"
SPEC = importlib.util.spec_from_file_location("build_update_bundle", SCRIPT)
BUNDLER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUNDLER)


class UpdateBundleTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix="aggregate-bundle-test-")
        self.addCleanup(self.temporary.cleanup)
        self.release = Path(self.temporary.name)
        self.package = self.release / "aggregate-2026.12.02.2.zip"
        with zipfile.ZipFile(self.package, "w", zipfile.ZIP_DEFLATED) as archive:
            archive.writestr("aggregate-2026.12.02.2/bin/console", "<?php\n")
        self.write_manifest()
        (self.release / "aggregate-release.json.sig").write_bytes(b"c2lnbmF0dXJl\n")

    def write_manifest(self, **changes):
        data = self.package.read_bytes()
        manifest = {
            "version": "2026.12.02.2",
            "built_at": "2026-12-16T23:05:09Z",
            "package": {"filename": self.package.name, "sha256": hashlib.sha256(data).hexdigest(), "size": len(data)},
        }
        manifest.update(changes)
        (self.release / "aggregate-release.json").write_text(json.dumps(manifest))

    def test_the_bundle_holds_the_three_published_files_byte_for_byte(self):
        bundle = BUNDLER.build_bundle(self.release)

        self.assertEqual("aggregate-update-2026.12.02.2.zip", bundle.name)
        with zipfile.ZipFile(bundle) as archive:
            self.assertEqual(
                ["aggregate-2026.12.02.2.zip", "aggregate-release.json", "aggregate-release.json.sig"],
                archive.namelist(),
            )
            for entry in archive.infolist():
                self.assertEqual(zipfile.ZIP_STORED, entry.compress_type)
                self.assertEqual((2026, 12, 16, 23, 5, 8), entry.date_time)
                self.assertEqual((self.release / entry.filename).read_bytes(), archive.read(entry))

    def test_the_same_release_always_gives_the_same_bundle(self):
        first = BUNDLER.build_bundle(self.release, self.release / "first.zip").read_bytes()
        second = BUNDLER.build_bundle(self.release, self.release / "second.zip").read_bytes()

        self.assertEqual(first, second)

    def test_an_existing_bundle_is_never_overwritten(self):
        BUNDLER.build_bundle(self.release)

        with self.assertRaises(FileExistsError):
            BUNDLER.build_bundle(self.release)

    def test_a_release_that_does_not_match_its_manifest_is_refused(self):
        self.write_manifest(package={"filename": self.package.name, "size": 1})
        with self.assertRaisesRegex(ValueError, "size its manifest records"):
            BUNDLER.build_bundle(self.release)

        self.write_manifest(package={"filename": "aggregate-2026.12.01.zip", "size": 1})
        with self.assertRaisesRegex(ValueError, "does not name the release ZIP"):
            BUNDLER.build_bundle(self.release)

    def test_a_missing_signature_is_refused(self):
        (self.release / "aggregate-release.json.sig").unlink()

        with self.assertRaisesRegex(ValueError, "Missing aggregate-release.json.sig"):
            BUNDLER.build_bundle(self.release)
        self.assertFalse((self.release / "aggregate-update-2026.12.02.2.zip").exists())


if __name__ == "__main__":
    unittest.main()
