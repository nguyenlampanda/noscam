#!/usr/bin/env python3

"""NoScam deployment coordinator.

Production status and preparation are read-only.
Release and recovery rehearsals use isolated files.
"""

import argparse
import json
import os
import subprocess
import tempfile

from pathlib import Path

from release_engine import digest
from release_recovery import (
    PersistentRelease,
    deployment_lock,
)

REPO = Path("/opt/noscam-source")
LIVE = Path("/var/www/noscam/backend")
STATE = Path("/var/lib/noscam-deployment")
LOCK = Path("/run/lock/noscam-deployment.lock")


def run(*args):
    subprocess.run(
        [str(arg) for arg in args],
        check=True,
    )


def current_commit():
    return subprocess.check_output(
        [
            "git", "-C", str(REPO),
            "rev-parse", "HEAD",
        ],
        text=True,
    ).strip()


def require_root():
    if os.geteuid() != 0:
        raise RuntimeError(
            "Root privileges required"
        )


def require_no_pending():
    pending = STATE / "pending.json"

    if pending.exists() or pending.is_symlink():
        raise RuntimeError(
            "Unresolved production release"
        )


def status():
    require_root()

    print("Commit:", current_commit(), flush=True)

    print(
        "Pending release:",
        (STATE / "pending.json").exists(),
        flush=True,
    )

    run(
        "/usr/local/sbin/noscam-cache-lifecycle",
        "status",
    )


def prepare():
    require_root()

    with deployment_lock(LOCK):
        require_no_pending()

        commit = current_commit()

        run(
            "/usr/local/sbin/noscam-deploy-preflight",
            commit,
        )

        run(
            "/usr/local/sbin/noscam-cache-lifecycle",
            "prepare",
        )

        if current_commit() != commit:
            raise RuntimeError(
                "Repository changed during preparation"
            )

        require_no_pending()

        print(
            "Integrated deployment preparation: PASS",
            flush=True,
        )


def rehearse():
    with tempfile.TemporaryDirectory(
        prefix="noscam-deployment-rehearsal-"
    ) as directory:

        base = Path(directory)

        root = base / "live"
        root.mkdir()

        state = base / "state"
        lock = base / "deployment.lock"

        source = base / "candidate"
        source.mkdir()

        original = root / "app.php"
        original.write_text("original")

        original.chmod(0o640)

        before = digest(original)

        app = source / "app.php"
        app.write_text("candidate")

        config = source / "config.php"
        config.write_text("synthetic config")

        routes = source / "routes-v7.php"
        routes.write_text("synthetic routes")

        files = {
            "app.php": app,
            "bootstrap/cache/config.php": config,
            "bootstrap/cache/routes-v7.php": routes,
        }

        release = PersistentRelease(
            root, state, lock
        )

        def reject():
            raise RuntimeError(
                "Simulated health check failure"
            )

        try:
            release.apply(files, reject)

        except RuntimeError as error:
            if str(error) != (
                "Simulated health check failure"
            ):
                raise

        else:
            raise RuntimeError(
                "Expected rollback did not occur"
            )

        assert digest(original) == before
        assert original.stat().st_mode & 0o777 == 0o640

        for name in files:
            if name != "app.php":
                assert not (root / name).exists()

        assert not release.pending.exists()

        print(
            "Integrated failed release rollback: PASS",
            flush=True,
        )

        def accept():
            for name, candidate in files.items():
                assert digest(root / name) == digest(candidate)

            assert (
                root / "bootstrap/cache/config.php"
            ).stat().st_mode & 0o777 == 0o600

        backup = release.apply(files, accept)

        assert not release.pending.exists()
        assert (backup / "accepted.json").is_file()

        print(
            "Integrated successful release: PASS",
            flush=True,
        )

        print(
            "Integrated cache permission check: PASS",
            flush=True,
        )

        print(
            "Production files touched: NO",
            flush=True,
        )


def recover_cache():
    require_root()

    release = PersistentRelease(
        LIVE, STATE, LOCK
    )

    with deployment_lock(LOCK):
        backup = release.read_pending()

        if backup is None:
            print("No pending release")
            return

        manifest = json.loads(
            (backup / "original.json").read_text()
        )

        allowed = {
            "bootstrap/cache/config.php",
            "bootstrap/cache/routes-v7.php",
        }

        if not manifest or not set(manifest) <= allowed:
            raise RuntimeError(
                "Pending release is not cache-only"
            )

        release.recover_locked()

        run("systemctl", "reload", "php8.4-fpm")

        run(
            "/usr/local/sbin/noscam-deploy-preflight",
            current_commit(),
        )

        print("Cache file recovery: PASS")


def main():
    parser = argparse.ArgumentParser()

    parser.add_argument(
        "action",
        choices=[
            "status",
            "prepare",
            "rehearse",
            "recover-cache",
        ],
    )

    args = parser.parse_args()

    actions = {
        "status": status,
        "prepare": prepare,
        "rehearse": rehearse,
        "recover-cache": recover_cache,
    }

    actions[args.action]()


if __name__ == "__main__":
    main()
