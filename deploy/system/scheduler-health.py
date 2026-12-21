#!/usr/bin/env python3

import argparse
import json
import re
import shutil
import subprocess
from datetime import datetime, timezone
from pathlib import Path


CRON_PATTERN = re.compile(
    r"\bCMD\s+\(.*\bartisan\s+schedule:run(?:\s|\)|$)"
)


def count_invocations(output):
    return sum(
        bool(CRON_PATTERN.search(line))
        for line in output.splitlines()
    )


def classify(invocations, minutes):
    if invocations is None:
        return "unavailable"

    if invocations < max(1, minutes - 2):
        return "warning"

    if invocations > minutes + 2:
        return "warning"

    return "ok"


def run(args, timeout=15):
    try:
        result = subprocess.run(
            args,
            text=True,
            capture_output=True,
            timeout=timeout,
            check=False,
        )

        if result.returncode != 0:
            return None

        return result.stdout

    except (OSError, subprocess.TimeoutExpired):
        return None


def memory_available():
    try:
        for line in Path("/proc/meminfo").read_text().splitlines():
            if line.startswith("MemAvailable:"):
                return round(int(line.split()[1]) / 1024, 2)

    except (OSError, ValueError, IndexError):
        pass

    return None


def snapshot(minutes):
    journal = run([
        "journalctl",
        "-u", "cron",
        "--since", f"{minutes} minutes ago",
        "--no-pager",
        "-o", "cat",
    ])

    count = (
        count_invocations(journal)
        if journal is not None
        else None
    )

    cron = run([
        "systemctl", "is-active", "cron"
    ])

    disk = shutil.disk_usage("/")
    used_percent = round(
        disk.used / disk.total * 100, 2
    )

    available = memory_available()

    status = classify(count, minutes)

    warnings = []

    if status != "ok":
        warnings.append(
            "Scheduler invocation count: " + status
        )

    if cron is None or cron.strip() != "active":
        warnings.append(
            "Cron is not confirmed active"
        )

    if used_percent >= 85:
        warnings.append(
            "Disk usage is at least 85 percent"
        )

    if available is None:
        warnings.append(
            "Available memory could not be measured"
        )
    elif available < 150:
        warnings.append(
            "Available memory below 150 MiB"
        )

    return {
        "generated_at": datetime.now(
            timezone.utc
        ).isoformat(),
        "window_minutes": minutes,
        "scheduler_invocations": count,
        "scheduler_invocation_status": status,
        "cron_active": (
            cron is not None
            and cron.strip() == "active"
        ),
        "memory_available_mib": available,
        "disk_used_percent": used_percent,
        "disk_free_bytes": disk.free,
        "task_completion_verified": False,
        "warnings": warnings,
    }


def main():
    parser = argparse.ArgumentParser()

    parser.add_argument(
        "--minutes",
        type=int,
        default=30,
    )

    args = parser.parse_args()

    if not 5 <= args.minutes <= 120:
        parser.error(
            "minutes must be between 5 and 120"
        )

    report = snapshot(args.minutes)

    print(json.dumps(
        report,
        indent=2,
        sort_keys=True,
    ))

    return 1 if report["warnings"] else 0


if __name__ == "__main__":
    raise SystemExit(main())
