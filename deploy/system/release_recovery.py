"""Persistent filesystem recovery for controlled releases.

All participating deployment processes must use the same
lock and recovery directory.
"""

import fcntl
import json
import os
import tempfile

from contextlib import contextmanager
from pathlib import Path

from release_engine import (
    atomic_copy,
    digest,
    safe_path,
    snapshot,
    restore,
    verify_snapshot,
)


def sync_directory(path):
    fd = os.open(
        str(path),
        os.O_RDONLY | os.O_DIRECTORY,
    )

    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def sync_tree(root):
    root = Path(root)

    for folder, dirs, files in os.walk(
        root, topdown=False
    ):
        for name in files:
            path = Path(folder) / name

            with path.open("rb") as stream:
                os.fsync(stream.fileno())

        sync_directory(folder)


def write_state(path, data):
    path = Path(path)

    fd, temporary = tempfile.mkstemp(
        prefix=".state-",
        dir=path.parent,
    )

    try:
        with os.fdopen(fd, "w") as stream:
            os.fchmod(stream.fileno(), 0o600)

            json.dump(data, stream)

            stream.flush()
            os.fsync(stream.fileno())

        os.replace(temporary, path)
        sync_directory(path.parent)

    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)


@contextmanager
def deployment_lock(path):
    path = Path(path)

    fd = os.open(
        str(path),
        os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW,
        0o600,
    )

    try:
        fcntl.flock(
            fd,
            fcntl.LOCK_EX | fcntl.LOCK_NB,
        )

        yield

    finally:
        os.close(fd)


class PersistentRelease:
    def __init__(self, root, state, lock):
        self.root = Path(root).resolve()
        self.state = Path(state).resolve()
        self.lock = Path(lock)

        self.state.mkdir(
            parents=True,
            exist_ok=True,
            mode=0o700,
        )

        self.pending = self.state / "pending.json"

    def read_pending(self):
        if not self.pending.exists():
            return None

        data = json.loads(
            self.pending.read_text()
        )

        if data["root"] != str(self.root):
            raise RuntimeError(
                "Recovery root mismatch"
            )

        name = data["backup"]

        if (
            not isinstance(name, str)
            or not name.startswith("release-")
            or Path(name).name != name
        ):
            raise RuntimeError(
                "Invalid recovery directory"
            )

        backup = safe_path(self.state, name)

        verify_snapshot(backup)

        return backup

    def clear_pending(self):
        self.pending.unlink()
        sync_directory(self.state)

    def recover_locked(self):
        backup = self.read_pending()

        if backup is None:
            return False

        restore(self.root, backup)

        originals = verify_snapshot(backup)

        for name in originals:
            path = safe_path(self.root, name)

            parent = path.parent

            while parent != self.root:
                if parent.exists():
                    sync_directory(parent)

                parent = parent.parent

        sync_directory(self.root)

        write_state(
            backup / "recovered.json",
            {"status": "recovered"},
        )

        self.clear_pending()

        return True

    def recover(self):
        with deployment_lock(self.lock):
            return self.recover_locked()

    def apply(self, files, acceptance, install_metadata=None):
        with deployment_lock(self.lock):
            if self.pending.exists():
                raise RuntimeError(
                    "Pending release requires recovery"
                )

            backup = Path(tempfile.mkdtemp(
                prefix="release-",
                dir=self.state,
            ))

            backup.rmdir()

            originals = snapshot(
                self.root,
                backup,
                files,
            )

            verify_snapshot(backup)

            sync_tree(backup)
            sync_directory(self.state)

            write_state(
                self.pending,
                {
                    "root": str(self.root),
                    "backup": backup.name,
                },
            )

            try:
                for name, source in files.items():
                    destination = safe_path(
                        self.root, name
                    )

                    info = originals[name]

                    if install_metadata is not None:
                        info = install_metadata.get(name, info)

                    atomic_copy(
                        source,
                        destination,
                        info,
                    )

                    if (
                        digest(destination)
                        != digest(source)
                    ):
                        raise RuntimeError(
                            "Installation mismatch"
                        )

                    parent = destination.parent

                    while parent != self.root:
                        sync_directory(parent)
                        parent = parent.parent

                    sync_directory(self.root)

                acceptance()

                write_state(
                    backup / "accepted.json",
                    {"status": "accepted"},
                )

            except BaseException:
                self.recover_locked()
                raise

            self.clear_pending()

            return backup
