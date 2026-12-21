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


def activate_config_cache():
    import pwd
    import hashlib
    import statistics
    import fcntl

    require_root()

    user = pwd.getpwnam("www-data")

    name = "bootstrap/cache/config.php"
    destination = LIVE / name

    if destination.exists() or destination.is_symlink():
        raise RuntimeError("Config cache already exists")

    if (LIVE / "bootstrap/cache/routes-v7.php").exists():
        raise RuntimeError("Unexpected active route cache")

    require_no_pending()

    commit = current_commit()

    def health():
        run(
            "/usr/local/sbin/noscam-deploy-preflight",
            commit,
        )

    def benchmark():
        samples = []

        for _ in range(7):
            result = subprocess.check_output(
                [
                    "curl", "--silent", "--show-error",
                    "--max-time", "10",
                    "--resolve", "noscam.vn:443:127.0.0.1",
                    "-o", "/dev/null",
                    "-w", "%{http_code} %{time_starttransfer}",
                    "https://noscam.vn/api/auth/me",
                ],
                text=True,
            ).strip().split()

            if result[0] != "401":
                raise RuntimeError("Unexpected API response")

            samples.append(float(result[1]) * 1000)

        return statistics.median(samples)

    def env_digest():
        return hashlib.sha256(
            (LIVE / ".env").read_bytes()
        ).hexdigest()

    def source_parity():
        prefix = "noscam-backend/"

        paths = subprocess.check_output(
            [
                "git", "-C", str(REPO),
                "ls-tree", "-r", "--name-only",
                commit, "--",
                prefix + "app",
                prefix + "config",
                prefix + "routes",
                prefix + "bootstrap/app.php",
                prefix + "composer.json",
                prefix + "composer.lock",
            ],
            text=True,
        ).splitlines()

        for path in paths:
            target = LIVE / path[len(prefix):]

            expected = subprocess.check_output(
                [
                    "git", "-C", str(REPO),
                    "show", commit + ":" + path,
                ]
            )

            if not target.is_file():
                raise RuntimeError("Missing runtime file")

            if target.read_bytes() != expected:
                raise RuntimeError(
                    "Runtime source mismatch: " + path
                )

        print("Runtime source parity: PASS", flush=True)

    health()
    source_parity()

    run(
        "/usr/local/sbin/noscam-cache-lifecycle",
        "validate",
    )

    before = benchmark()

    print(
        f"Uncached API median TTFB: {before:.2f} ms",
        flush=True,
    )

    original_env = env_digest()

    with tempfile.TemporaryDirectory(
        prefix="noscam-config-activation-"
    ) as directory:

        work = Path(directory)

        os.chown(work, user.pw_uid, user.pw_gid)
        work.chmod(0o700)

        candidate = work / "config.php"

        environment = {
            k: v for k, v in os.environ.items()
            if k not in {
                "APP_CONFIG_CACHE",
                "APP_ROUTES_CACHE",
                "APP_SERVICES_CACHE",
                "APP_PACKAGES_CACHE",
                "APP_EVENTS_CACHE",
            }
        }

        environment.update({
            "APP_CONFIG_CACHE": str(candidate),
            "APP_ROUTES_CACHE": str(work / "routes.php"),
            "APP_SERVICES_CACHE": str(work / "services.php"),
            "APP_PACKAGES_CACHE": str(work / "packages.php"),
            "APP_EVENTS_CACHE": str(work / "events.php"),
        })

        subprocess.run(
            [
                "runuser", "-u", "www-data", "--",
                "bash", "-c",
                "umask 077; exec php artisan config:cache",
            ],
            cwd=LIVE,
            env=environment,
            check=True,
        )

        candidate.chmod(0o600)

        run("php", "-l", candidate)

        if candidate.stat().st_uid != user.pw_uid:
            raise RuntimeError("Invalid candidate owner")

        release = PersistentRelease(
            LIVE, STATE, LOCK
        )

        def acceptance():
            if current_commit() != commit:
                raise RuntimeError("Source commit changed")

            if env_digest() != original_env:
                raise RuntimeError("Environment changed")

            st = destination.stat()

            if (
                st.st_uid != user.pw_uid
                or st.st_gid != user.pw_gid
                or st.st_mode & 0o777 != 0o600
            ):
                raise RuntimeError("Invalid cache metadata")

            run(
                "runuser", "-u", "www-data", "--",
                "php", "-l", destination,
            )

            subprocess.run(
                [
                    "runuser", "-u", "www-data", "--",
                    "php", "artisan", "route:list",
                    "--path=api/auth",
                ],
                cwd=LIVE,
                check=True,
            )

            run("systemctl", "reload", "php8.4-fpm")

            health()

            after = benchmark()

            print(
                f"Cached API median TTFB: {after:.2f} ms",
                flush=True,
            )

            if after > max(before * 1.25, before + 15):
                raise RuntimeError(
                    "Performance regression detected"
                )

            if current_commit() != commit:
                raise RuntimeError("Source commit changed")

            if env_digest() != original_env:
                raise RuntimeError("Environment changed")

        try:
            backup = release.apply(
                {name: candidate},
                acceptance,
                install_metadata={
                    name: {
                        "uid": user.pw_uid,
                        "gid": user.pw_gid,
                        "mode": 0o600,
                    }
                },
            )

        except BaseException:
            if not release.pending.exists():
                run("systemctl", "reload", "php8.4-fpm")
                health()

            raise

        print("Recovery backup:", backup, flush=True)
        print("Config cache activation: PASS", flush=True)


def blocked_cache_activation():
    raise RuntimeError(
        "Production cache activation is disabled until "
        "the complete deployment lifecycle is integrated"
    )


def main():
    parser = argparse.ArgumentParser()

    parser.add_argument(
        "action",
        choices=[
            "status",
            "prepare",
            "rehearse",
            "recover-cache",
            "activate-config-cache",
        ],
    )

    args = parser.parse_args()

    actions = {
        "status": status,
        "prepare": prepare,
        "rehearse": rehearse,
        "recover-cache": recover_cache,
        "activate-config-cache": blocked_cache_activation,
    }

    actions[args.action]()


if __name__ == "__main__":
    main()
