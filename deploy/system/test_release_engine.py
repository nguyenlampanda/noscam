import os
import tempfile
import unittest

from pathlib import Path

from release_engine import (
    digest,
    safe_path,
    snapshot,
    restore,
    transaction,
)


class ReleaseEngineTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)

        self.root = Path(self.tmp.name) / "live"
        self.root.mkdir()

        self.backup = (
            Path(self.tmp.name) / "backup"
        )

        self.source = (
            Path(self.tmp.name) / "candidate"
        )

        self.source.write_text("new")

    def test_successful_release(self):
        path = self.root / "app.php"
        path.write_text("old")

        transaction(
            self.root,
            self.backup,
            {"app.php": self.source},
            lambda: None,
        )

        self.assertEqual(
            path.read_text(), "new"
        )

        self.assertTrue(
            (self.backup / "complete").exists()
        )

    def test_failed_acceptance_rolls_back(self):
        path = self.root / "app.php"
        path.write_text("old")

        def reject():
            raise RuntimeError("Health check failed")

        with self.assertRaises(RuntimeError):
            transaction(
                self.root,
                self.backup,
                {"app.php": self.source},
                reject,
            )

        self.assertEqual(
            path.read_text(), "old"
        )

    def test_missing_original_cache(self):
        name = "bootstrap/cache/config.php"

        def reject():
            raise RuntimeError("Reject cache")

        with self.assertRaises(RuntimeError):
            transaction(
                self.root,
                self.backup,
                {name: self.source},
                reject,
            )

        self.assertFalse(
            (self.root / name).exists()
        )

    def test_mixed_existing_and_new_files(self):
        old = self.root / "existing.php"
        old.write_text("original")

        def reject():
            raise RuntimeError("Reject release")

        with self.assertRaises(RuntimeError):
            transaction(
                self.root,
                self.backup,
                {
                    "existing.php": self.source,
                    "new.php": self.source,
                },
                reject,
            )

        self.assertEqual(
            old.read_text(), "original"
        )

        self.assertFalse(
            (self.root / "new.php").exists()
        )

    def test_preserve_permissions(self):
        path = self.root / "config.php"
        path.write_text("old")
        path.chmod(0o600)

        transaction(
            self.root,
            self.backup,
            {"config.php": self.source},
            lambda: None,
        )

        self.assertEqual(
            path.stat().st_mode & 0o777,
            0o600,
        )

        restore(self.root, self.backup)

        self.assertEqual(
            path.stat().st_mode & 0o777,
            0o600,
        )

    def test_corrupted_backup_rejected(self):
        path = self.root / "app.php"
        path.write_text("original")

        snapshot(
            self.root,
            self.backup,
            ["app.php"],
        )

        saved = (
            self.backup / "before/app.php"
        )

        saved.write_text("corrupted")

        path.write_text("current")

        with self.assertRaises(RuntimeError):
            restore(self.root, self.backup)

        self.assertEqual(
            path.read_text(), "current"
        )

    def test_manifest_tampering_rejected(self):
        snapshot(
            self.root,
            self.backup,
            ["missing.php"],
        )

        (
            self.backup / "original.json"
        ).write_text("{}")

        with self.assertRaises(RuntimeError):
            restore(self.root, self.backup)

    def test_path_traversal_rejected(self):
        with self.assertRaises(ValueError):
            safe_path(self.root, "../outside")

    def test_absolute_path_rejected(self):
        with self.assertRaises(ValueError):
            safe_path(self.root, "/etc/passwd")

    def test_symlink_rejected(self):
        path = self.root / "link"
        path.symlink_to(self.source)

        with self.assertRaises(ValueError):
            safe_path(self.root, "link")

    def test_interruption_rolls_back(self):
        path = self.root / "app.php"
        path.write_text("old")

        def interrupt():
            raise KeyboardInterrupt()

        with self.assertRaises(KeyboardInterrupt):
            transaction(
                self.root,
                self.backup,
                {"app.php": self.source},
                interrupt,
            )

        self.assertEqual(
            path.read_text(), "old"
        )

    def test_manual_restore(self):
        path = self.root / "app.php"
        path.write_text("old")

        before = digest(path)

        transaction(
            self.root,
            self.backup,
            {"app.php": self.source},
            lambda: None,
        )

        restore(self.root, self.backup)

        self.assertEqual(
            digest(path), before
        )


if __name__ == "__main__":
    unittest.main()
