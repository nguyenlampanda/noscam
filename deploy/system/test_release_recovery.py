import os
import signal
import subprocess
import sys
import tempfile
import unittest

from pathlib import Path

from release_recovery import (
    PersistentRelease,
    deployment_lock,
)


class RecoveryTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)

        self.base = Path(self.tmp.name)
        self.root = self.base / "live"
        self.state = self.base / "state"
        self.lock = self.base / "deployment.lock"

        self.root.mkdir()

        self.old = self.root / "app.php"
        self.old.write_text("original")

        self.source = self.base / "candidate"
        self.source.write_text("updated")

        self.release = PersistentRelease(
            self.root,
            self.state,
            self.lock,
        )

    def test_success(self):
        self.release.apply(
            {"app.php": self.source},
            lambda: None,
        )

        self.assertEqual(
            self.old.read_text(), "updated"
        )

        self.assertFalse(
            self.release.pending.exists()
        )

    def test_failed_acceptance(self):
        def reject():
            raise RuntimeError("Rejected")

        with self.assertRaises(RuntimeError):
            self.release.apply(
                {"app.php": self.source},
                reject,
            )

        self.assertEqual(
            self.old.read_text(), "original"
        )

        self.assertFalse(
            self.release.pending.exists()
        )

    def test_lock_contention(self):
        with deployment_lock(self.lock):
            with self.assertRaises(
                BlockingIOError
            ):
                self.release.recover()

    def test_sensitive_permissions(self):
        self.release.apply(
            {
                "bootstrap/cache/config.php":
                    self.source,
            },
            lambda: None,
        )

        path = (
            self.root /
            "bootstrap/cache/config.php"
        )

        self.assertEqual(
            path.stat().st_mode & 0o777,
            0o600,
        )

    def test_sigkill_recovery(self):
        script = '''
import os
import signal
import sys

from pathlib import Path
from release_recovery import PersistentRelease

root, state, lock, source = map(
    Path, sys.argv[1:]
)

release = PersistentRelease(
    root, state, lock
)

def interrupt():
    os.kill(os.getpid(), signal.SIGKILL)

release.apply(
    {
        "app.php": source,
        "bootstrap/cache/config.php": source,
    },
    interrupt,
)
'''

        env = dict(os.environ)

        env["PYTHONPATH"] = str(
            Path(__file__).resolve().parent
        )

        result = subprocess.run(
            [
                sys.executable,
                "-B",
                "-c",
                script,
                str(self.root),
                str(self.state),
                str(self.lock),
                str(self.source),
            ],
            env=env,
            timeout=30,
        )

        self.assertEqual(
            result.returncode,
            -signal.SIGKILL,
        )

        self.assertTrue(
            self.release.pending.exists()
        )

        self.assertEqual(
            self.old.read_text(), "updated"
        )

        with self.assertRaises(RuntimeError):
            self.release.apply(
                {"app.php": self.source},
                lambda: None,
            )

        self.assertTrue(
            self.release.recover()
        )

        self.assertEqual(
            self.old.read_text(), "original"
        )

        self.assertFalse(
            (
                self.root /
                "bootstrap/cache/config.php"
            ).exists()
        )

        self.assertFalse(
            self.release.pending.exists()
        )

        self.assertFalse(
            self.release.recover()
        )


if __name__ == "__main__":
    unittest.main()
