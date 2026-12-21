#!/usr/bin/env python3

import json
import os
import subprocess
import tempfile
from pathlib import Path
from datetime import datetime, timezone

OUTPUT = Path("/var/lib/noscam-monitoring/system.json")

SERVICES = [
    "nginx",
    "php8.4-fpm",
    "mariadb",
    "cron",
    "noscam-queue",
    "noscam-reverb",
]

def run(args):
    try:
        result = subprocess.run(
            args,
            capture_output=True,
            text=True,
            timeout=8,
            check=True,
        )
        return result.stdout.strip()
    except Exception:
        return None

def service_status(name):
    output = run([
        "systemctl", "show", name,
        "--property=LoadState",
        "--property=ActiveState",
        "--property=SubState",
        "--property=NRestarts",
        "--property=MemoryCurrent",
        "--no-pager",
    ])

    fields = {}

    for line in (output or "").splitlines():
        if "=" in line:
            key, value = line.split("=", 1)
            fields[key] = value

    def integer(key):
        value = fields.get(key, "")
        return int(value) if value.isdigit() else None

    return {
        "name": name,
        "load_state": fields.get("LoadState", "unknown"),
        "active_state": fields.get("ActiveState", "unknown"),
        "sub_state": fields.get("SubState", "unknown"),
        "restarts": integer("NRestarts"),
        "memory_bytes": integer("MemoryCurrent"),
    }

def certificate():
    output = run([
        "openssl", "x509",
        "-in",
        "/etc/letsencrypt/live/noscam.vn/fullchain.pem",
        "-noout", "-enddate",
    ])

    if not output or not output.startswith("notAfter="):
        return None

    try:
        value = datetime.strptime(
            output.split("=", 1)[1],
            "%b %d %H:%M:%S %Y GMT",
        ).replace(tzinfo=timezone.utc)

        return {
            "expires_at": value.isoformat(),
            "days_remaining": (
                value - datetime.now(timezone.utc)
            ).days,
        }
    except ValueError:
        return None

def resource_status():
    import shutil

    memory = {}

    try:
        for line in Path("/proc/meminfo").read_text().splitlines():
            key, value = line.split(":", 1)
            memory[key] = int(value.strip().split()[0]) * 1024
    except (OSError, ValueError, IndexError):
        memory = {}

    total = memory.get("MemTotal")
    available = memory.get("MemAvailable")

    disk = shutil.disk_usage("/")
    load = os.getloadavg()
    cpus = os.cpu_count() or 1

    return {
        "memory_total_bytes": total,
        "memory_available_bytes": available,
        "memory_available_percent": (
            round(available / total * 100, 2)
            if total and available is not None else None
        ),
        "swap_total_bytes": memory.get("SwapTotal"),
        "swap_free_bytes": memory.get("SwapFree"),
        "disk_total_bytes": disk.total,
        "disk_free_bytes": disk.free,
        "disk_used_percent": round(
            disk.used / disk.total * 100, 2
        ),
        "cpu_count": cpus,
        "load_1m": round(load[0], 2),
        "load_5m": round(load[1], 2),
        "load_15m": round(load[2], 2),
    }


def scheduler_activity():
    output = run([
        "journalctl", "-u", "cron",
        "--since", "10 minutes ago",
        "--no-pager", "-o", "cat",
    ])

    if output is None:
        return {
            "available": False,
            "invocations_10m": None,
        }

    count = sum(
        "artisan schedule:run" in line
        and "CMD" in line
        for line in output.splitlines()
    )

    return {
        "available": True,
        "invocations_10m": count,
    }


def collect():
    services = [service_status(name) for name in SERVICES]

    warnings = []

    for service in services:
        if service["active_state"] != "active":
            warnings.append(
                service["name"] + ": "
                + service["active_state"]
            )

    ssl = certificate()

    if ssl is None:
        warnings.append("Origin SSL status unavailable")
    elif ssl["days_remaining"] <= 14:
        warnings.append("Origin SSL expires within 14 days")

    scheduler = Path("/etc/cron.d/noscam-laravel")

    try:
        scheduler_present = (
            scheduler.is_file()
            and "schedule:run" in scheduler.read_text()
        )
    except OSError:
        scheduler_present = False

    if not scheduler_present:
        warnings.append("Laravel scheduler configuration missing")

    resources = resource_status()
    activity = scheduler_activity()

    available = resources["memory_available_percent"]

    if available is None:
        warnings.append("Memory status unavailable")
    elif available < 15:
        warnings.append("Available memory below 15 percent")

    if resources["disk_used_percent"] >= 85:
        warnings.append("Root filesystem usage above 85 percent")

    if resources["load_15m"] > resources["cpu_count"] * 1.5:
        warnings.append("Sustained CPU load above threshold")

    if not activity["available"]:
        warnings.append("Scheduler activity unavailable")
    elif activity["invocations_10m"] < 5:
        warnings.append("Scheduler cron activity below expected level")

    return {
        "resources": resources,
        "scheduler_activity": activity,
        "checked_at": datetime.now(timezone.utc).isoformat(),
        "services": services,
        "origin_ssl": ssl,
        "scheduler_configured": scheduler_present,
        "warnings": warnings,
    }

def main():
    import argparse

    parser = argparse.ArgumentParser()
    parser.add_argument("--dry-run", action="store_true")
    args = parser.parse_args()

    data = collect()

    if args.dry_run:
        print(json.dumps(data, indent=2))
        return

    if os.geteuid() != 0:
        raise SystemExit("Collector requires root")

    if not OUTPUT.parent.is_dir():
        raise SystemExit("Monitoring directory missing")

    fd, temporary = tempfile.mkstemp(
        prefix=".system-",
        dir=OUTPUT.parent,
    )

    try:
        with os.fdopen(fd, "w") as stream:
            json.dump(data, stream)
            stream.flush()
            os.fsync(stream.fileno())

        os.chmod(temporary, 0o644)
        os.replace(temporary, OUTPUT)
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)

if __name__ == "__main__":
    main()
