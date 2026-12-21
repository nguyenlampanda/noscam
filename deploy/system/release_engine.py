"""Filesystem release transaction primitives.

No application bootstrap, migrations or service restarts.
"""

import hashlib
import json
import os
import shutil
import tempfile

from pathlib import Path


def digest(path):
    h = hashlib.sha256()

    with Path(path).open("rb") as stream:
        for block in iter(
            lambda: stream.read(131072), b""
        ):
            h.update(block)

    return h.hexdigest()


def safe_path(root, name):
    root = Path(root).resolve()
    relative = Path(name)

    if (
        relative.is_absolute()
        or not relative.parts
        or ".." in relative.parts
    ):
        raise ValueError("Unsafe relative path")

    path = root / relative

    if path.resolve() != path:
        raise ValueError("Symlink destination rejected")

    return path


def atomic_copy(source, destination, metadata=None):
    source = Path(source)
    destination = Path(destination)

    if source.is_symlink() or not source.is_file():
        raise ValueError("Invalid source")

    destination.parent.mkdir(
        parents=True, exist_ok=True
    )

    fd, temporary = tempfile.mkstemp(
        prefix=".noscam-release-",
        dir=destination.parent,
    )

    temporary = Path(temporary)

    try:
        with os.fdopen(fd, "wb") as out:
            with source.open("rb") as stream:
                shutil.copyfileobj(stream, out)

            if metadata is not None:
                uid = metadata["uid"]
                gid = metadata["gid"]

                current = os.fstat(out.fileno())

                if (
                    current.st_uid != uid
                    or current.st_gid != gid
                ):
                    os.fchown(out.fileno(), uid, gid)

                os.fchmod(
                    out.fileno(), metadata["mode"]
                )
            else:
                mode = (
                    0o600
                    if destination.name in (
                        "config.php",
                        ".env",
                    )
                    else 0o644
                )
                os.fchmod(out.fileno(), mode)

            out.flush()
            os.fsync(out.fileno())

        os.replace(temporary, destination)

    finally:
        if temporary.exists():
            temporary.unlink()


def metadata(path):
    st = path.stat()

    return {
        "uid": st.st_uid,
        "gid": st.st_gid,
        "mode": st.st_mode & 0o777,
    }


def snapshot(root, backup, names):
    root = Path(root).resolve()
    backup = Path(backup).resolve()

    backup.mkdir(mode=0o700, parents=True)

    originals = {}

    for name in sorted(set(names)):
        path = safe_path(root, name)

        if path.exists():
            if not path.is_file():
                raise ValueError("Not a regular file")

            saved = safe_path(
                backup / "before", name
            )

            atomic_copy(
                path, saved,
                {"uid": os.getuid(),
                 "gid": os.getgid(),
                 "mode": 0o600},
            )

            originals[name] = {
                "sha256": digest(saved),
                **metadata(path),
            }
        else:
            originals[name] = None

    manifest = backup / "original.json"

    manifest.write_text(
        json.dumps(originals, indent=2)
    )

    manifest.chmod(0o600)

    ready = backup / "ready"

    ready.write_text(digest(manifest))
    ready.chmod(0o600)

    return originals


def verify_snapshot(backup):
    backup = Path(backup).resolve()
    manifest = backup / "original.json"

    if (
        digest(manifest)
        != (backup / "ready").read_text()
    ):
        raise RuntimeError("Invalid recovery manifest")

    originals = json.loads(manifest.read_text())

    for name, info in originals.items():
        if info is None:
            continue

        saved = safe_path(backup / "before", name)

        if digest(saved) != info["sha256"]:
            raise RuntimeError("Backup checksum mismatch")

    return originals


def restore(root, backup):
    root = Path(root).resolve()
    backup = Path(backup).resolve()

    originals = verify_snapshot(backup)

    for name, info in originals.items():
        destination = safe_path(root, name)

        if info is None:
            if destination.exists():
                if not destination.is_file():
                    raise ValueError(
                        "Unexpected destination type"
                    )

                destination.unlink()
        else:
            saved = safe_path(
                backup / "before", name
            )

            atomic_copy(
                saved, destination, info
            )

    for name, info in originals.items():
        path = safe_path(root, name)

        if info is None:
            if path.exists():
                raise RuntimeError(
                    "New file was not withdrawn"
                )
        else:
            if digest(path) != info["sha256"]:
                raise RuntimeError(
                    "Restored checksum mismatch"
                )

            expected = {
                k: info[k]
                for k in ("uid", "gid", "mode")
            }

            if metadata(path) != expected:
                raise RuntimeError(
                    "Restored metadata mismatch"
                )


def transaction(root, backup, files, acceptance):
    root = Path(root).resolve()
    backup = Path(backup).resolve()

    originals = snapshot(root, backup, files)

    try:
        for name, source in files.items():
            destination = safe_path(root, name)

            info = originals[name]

            atomic_copy(
                source, destination, info
            )

            if digest(destination) != digest(source):
                raise RuntimeError(
                    "Installation checksum mismatch"
                )

        acceptance()

    except BaseException:
        restore(root, backup)
        raise

    (backup / "complete").touch()
