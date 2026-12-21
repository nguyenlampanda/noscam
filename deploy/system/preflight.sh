#!/bin/bash
set -Eeuo pipefail

export PATH=/usr/sbin:/usr/bin:/sbin:/bin

REPO="/opt/noscam-source"
LIVE="/var/www/noscam/backend"

TARGET="${1:?Expected current commit required}"

[[ "$TARGET" =~ ^[0-9a-f]{40}$ ]]

test "$(git -C "$REPO" rev-parse HEAD)" = "$TARGET"

git -C "$REPO" diff --quiet
git -C "$REPO" diff --cached --quiet

echo "Repository state: PASS"

for SERVICE in \
    nginx mariadb php8.4-fpm \
    noscam-queue noscam-reverb cron
do
    systemctl is-active "$SERVICE"
done

nginx -t
php-fpm8.4 -t

AVAILABLE="$(df -PB1 / | awk 'NR==2 {print $4}')"

test "$AVAILABLE" -gt 2147483648

echo "Disk capacity: PASS"

python3 <<'PY'
from pathlib import Path
from datetime import datetime, timezone
import json
import re

root = Path("/var/backups/noscam-verified")

data = json.loads((root / "latest.json").read_text())

assert data["status"] == "success"
assert data["checksum_verified"] is True
assert data["archive_verified"] is True

age = (
    datetime.now(timezone.utc)
    - datetime.fromisoformat(data["completed_at"])
).total_seconds()

assert 0 <= age < 26 * 3600

stamp = data["started_at"]

assert re.fullmatch(r"[0-9]{8}T[0-9]{6}Z", stamp)

folder = root / stamp

assert not folder.is_symlink()
assert json.loads((folder / "metadata.json").read_text()) == data

for name in (
    "database.sql.gz",
    "source.tar.gz",
    "backend-env.tar.gz",
    "storage-app.tar.gz",
    "frontend.tar.gz",
    "system-config.tar.gz",
    "commit.txt",
    "SHA256SUMS",
    "metadata.json",
):
    path = folder / name
    assert path.is_file()
    assert not path.is_symlink()
    assert path.stat().st_size > 0

print("Recent verified backup metadata: PASS")
PY

STAMP="$(python3 -c '
import json
print(json.load(open(
"/var/backups/noscam-verified/latest.json"
))["started_at"])
')"

(
    cd "/var/backups/noscam-verified/$STAMP"
    sha256sum -c SHA256SUMS
)

cd "$LIVE"

echo "Laravel cache state:"

for FILE in bootstrap/cache/config.php bootstrap/cache/routes*.php
do
    if [ -f "$FILE" ]; then
        echo "$(basename "$FILE"): PRESENT"
    fi
done

for PATHNAME in / /wallet /admin /up
do
    CODE="$(curl -sS --max-time 20 \
        --resolve noscam.vn:443:127.0.0.1 \
        -o /dev/null -w '%{http_code}' \
        "https://noscam.vn$PATHNAME")"

    echo "$PATHNAME HTTP $CODE"
    test "$CODE" = 200
done

CODE="$(curl -sS --max-time 20 \
    --resolve noscam.vn:443:127.0.0.1 \
    -H 'Accept: application/json' \
    -o /dev/null -w '%{http_code}' \
    https://noscam.vn/api/auth/me)"

test "$CODE" = 401

echo "Protected API: PASS"


AUTOLOAD_VALIDATOR="/opt/noscam-source/deploy/system/validate-autoload.php"

test -f "$AUTOLOAD_VALIDATOR"

runuser -u www-data -- /usr/bin/php \
    "$AUTOLOAD_VALIDATOR" \
    /var/www/noscam/backend |
    /usr/bin/python3 -c '
import json
import sys

data = json.load(sys.stdin)

assert data["status"] == "PASS"
assert data["missing_files"] == 0
assert data["external_paths"] == 0
assert data["required_classes"] >= 9

print("Runtime classmap: PASS")
print("Optimized classes:", data["classmap_count"])
'

echo "DEPLOYMENT PREFLIGHT: PASS"
