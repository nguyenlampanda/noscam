import importlib.util
import json
import tempfile
import unittest

from datetime import datetime, timezone, timedelta
from pathlib import Path

spec = importlib.util.spec_from_file_location(
    "collector",
    Path(__file__).with_name("collect-system.py")
)

collector = importlib.util.module_from_spec(spec)
spec.loader.exec_module(collector)


class BackupStatusTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.now = datetime.now(timezone.utc)

    def create_backup(self, age=1):
        completed = self.now - timedelta(hours=age)
        stamp = completed.strftime("%Y%m%dT%H%M%SZ")

        folder = self.root / stamp
        folder.mkdir()

        metadata = {
            "status": "success",
            "started_at": stamp,
            "completed_at": completed.isoformat(),
            "checksum_verified": True,
            "archive_verified": True,
        }

        for name in (
            "database.sql.gz",
            "source.tar.gz",
            "backend-env.tar.gz",
            "storage-app.tar.gz",
            "frontend.tar.gz",
            "system-config.tar.gz",
            "commit.txt",
            "SHA256SUMS",
        ):
            (folder / name).write_text("test")

        for path in (
            folder / "metadata.json",
            self.root / "latest.json",
        ):
            path.write_text(json.dumps(metadata))

        return folder

    def test_fresh_backup(self):
        self.create_backup()
        result = collector.backup_status(self.root, self.now)

        self.assertTrue(result["available"])
        self.assertTrue(result["latest_files_present"])
        self.assertEqual(result["backup_count"], 1)
        self.assertEqual(result["warnings"], [])

    def test_stale_backup(self):
        self.create_backup(age=27)
        result = collector.backup_status(self.root, self.now)

        self.assertTrue(result["warnings"])

    def test_missing_archive(self):
        folder = self.create_backup()
        (folder / "database.sql.gz").unlink()

        result = collector.backup_status(self.root, self.now)

        self.assertFalse(result["latest_files_present"])
        self.assertTrue(result["warnings"])

    def test_missing_metadata(self):
        result = collector.backup_status(self.root, self.now)

        self.assertFalse(result["available"])
        self.assertTrue(result["warnings"])

    def test_metadata_mismatch(self):
        folder = self.create_backup()
        (folder / "metadata.json").write_text("{}")

        result = collector.backup_status(self.root, self.now)

        self.assertFalse(result["available"])

    def test_retention_warning(self):
        self.create_backup()

        for day in range(1, 31):
            (self.root / f"202601{day:02d}T000000Z").mkdir()

        result = collector.backup_status(self.root, self.now)

        self.assertEqual(result["backup_count"], 31)
        self.assertIn(
            "Verified backup retention review required",
            result["warnings"]
        )


if __name__ == "__main__":
    unittest.main()
