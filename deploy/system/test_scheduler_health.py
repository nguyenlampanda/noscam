import importlib.util
import unittest
from pathlib import Path
from unittest.mock import patch


path = Path(__file__).with_name(
    "scheduler-health.py"
)

spec = importlib.util.spec_from_file_location(
    "scheduler_health",
    path,
)

health = importlib.util.module_from_spec(spec)
spec.loader.exec_module(health)


class SchedulerHealthTest(unittest.TestCase):

    def test_count_real_scheduler_invocations(self):
        text = """
(www-data) CMD (cd /app && php artisan schedule:run)
(www-data) CMD (cd /app && /usr/bin/php artisan schedule:run >> /dev/null 2>&1)
(root) CMD (backup-system)
"""

        self.assertEqual(
            health.count_invocations(text), 2
        )

    def test_ignore_other_commands(self):
        text = """
(www-data) CMD (php artisan schedule:list)
(www-data) CMD (php artisan schedule:run-other)
(root) CMD (php artisan queue:work)
"""

        self.assertEqual(
            health.count_invocations(text), 0
        )

    def test_normal_window(self):
        self.assertEqual(
            health.classify(30, 30), "ok"
        )

    def test_window_boundary_tolerance(self):
        self.assertEqual(
            health.classify(28, 30), "ok"
        )

        self.assertEqual(
            health.classify(32, 30), "ok"
        )

    def test_missing_invocations(self):
        self.assertEqual(
            health.classify(20, 30), "warning"
        )

    def test_duplicate_invocations(self):
        self.assertEqual(
            health.classify(60, 30), "warning"
        )

    def test_unavailable_journal(self):
        self.assertEqual(
            health.classify(None, 30),
            "unavailable",
        )

    @patch.object(
        health.subprocess,
        "run",
        side_effect=OSError("unavailable"),
    )
    def test_command_failure(self, mocked):
        self.assertIsNone(
            health.run(["missing-command"])
        )

    @patch.object(
        health,
        "run",
        return_value=None,
    )
    @patch.object(
        health,
        "memory_available",
        return_value=400,
    )
    def test_missing_data_not_reported_as_success(
        self,
        memory,
        command,
    ):
        report = health.snapshot(30)

        self.assertIsNone(
            report["scheduler_invocations"]
        )

        self.assertFalse(
            report["cron_active"]
        )

        self.assertFalse(
            report["task_completion_verified"]
        )

        self.assertTrue(
            report["warnings"]
        )


if __name__ == "__main__":
    unittest.main()
