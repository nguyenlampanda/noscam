import importlib.util
import unittest
from pathlib import Path
from unittest.mock import patch

path = Path(__file__).with_name("collect-system.py")

spec = importlib.util.spec_from_file_location(
    "collector", path
)

collector = importlib.util.module_from_spec(spec)
spec.loader.exec_module(collector)


class CollectorTests(unittest.TestCase):
    def test_scheduler_activity(self):
        log = "\n".join([
            "CRON CMD artisan schedule:run",
            "CRON CMD artisan schedule:run",
            "unrelated entry",
        ])

        with patch.object(
            collector, "run", return_value=log
        ):
            self.assertEqual(
                collector.scheduler_activity(),
                {
                    "available": True,
                    "invocations_10m": 2,
                }
            )

    def test_scheduler_unavailable(self):
        with patch.object(
            collector, "run", return_value=None
        ):
            self.assertFalse(
                collector.scheduler_activity()["available"]
            )

    def test_scheduler_no_invocations(self):
        with patch.object(
            collector, "run", return_value=""
        ):
            self.assertEqual(
                collector.scheduler_activity()["invocations_10m"],
                0
            )

    def test_resource_status(self):
        with patch.object(
            collector.Path,
            "read_text",
            return_value=(
                "MemTotal: 1000 kB\n"
                "MemAvailable: 500 kB\n"
                "SwapTotal: 1000 kB\n"
                "SwapFree: 900 kB\n"
            )
        ):
            result = collector.resource_status()

        self.assertEqual(
            result["memory_available_percent"], 50
        )

        self.assertEqual(
            result["swap_free_bytes"], 900 * 1024
        )

        self.assertGreater(result["disk_total_bytes"], 0)


if __name__ == "__main__":
    unittest.main()
