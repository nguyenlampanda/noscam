#!/bin/bash
set -Eeuo pipefail
umask 077

export PATH=/usr/sbin:/usr/bin:/sbin:/bin

ROOT="/var/backups/noscam-verified"
REPO="/opt/noscam-source"
LIVE="/var/www/noscam/backend"

mkdir -p "$ROOT"
chmod 700 "$ROOT"

# Serialize verified backups with coordinated deployments.
exec 8>/run/lock/noscam-deployment.lock

if ! flock -n 8; then
    echo "Deployment or coordinated backup already running"
    exit 75
fi

if [ -e /var/lib/noscam-deployment/pending.json ] ||
   [ -L /var/lib/noscam-deployment/pending.json ]; then
    echo "Pending deployment recovery required"
    exit 75
fi

exec 9>/run/lock/noscam-verified-backup.lock

if ! flock -n 9; then
    echo "Backup already running"
    exit 75
fi

AVAILABLE="$(df -PB1 "$ROOT" | awk 'NR==2 {print $4}')"

STORAGE="$(du -sb "$LIVE/storage/app" | cut -f1)"

FRONTEND="$(du -sb /var/www/noscam/frontend | cut -f1)"

DB_SIZE="$(mariadb -N -B -e "
SELECT COALESCE(SUM(data_length+index_length),0)
FROM information_schema.tables
WHERE table_schema='noscam';
")"

REQUIRED="$((2147483648 + STORAGE*2 + FRONTEND*2 + DB_SIZE*3))"

if [ "$AVAILABLE" -lt "$REQUIRED" ]; then
    echo "Insufficient disk capacity"
    exit 1
fi

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"

STAGE="$(mktemp -d "$ROOT/.incomplete.XXXXXXXX")"

FINAL="$ROOT/$STAMP"

test ! -e "$FINAL"

cleanup() {
    STATUS=$?
    trap - EXIT

    if [ "$STATUS" -ne 0 ]; then
        echo "Backup failed: exit $STATUS"

        if [ -d "$STAGE" ]; then
            rm -rf -- "$STAGE"
        fi
    fi

    exit "$STATUS"
}

trap cleanup EXIT

echo "Backup started: $STAMP"

NON_TRANSACTIONAL="$(mariadb -N -B -e "
SELECT COUNT(*)
FROM information_schema.tables
WHERE table_schema='noscam'
AND table_type='BASE TABLE'
AND engine <> 'InnoDB';
")"

test "$NON_TRANSACTIONAL" = 0

mariadb-dump \
    --single-transaction \
    --quick \
    --skip-lock-tables \
    --routines \
    --events \
    --triggers \
    --hex-blob \
    noscam |
    gzip -6 > "$STAGE/database.sql.gz"

COMMIT="$(git -C "$REPO" rev-parse HEAD)"

printf '%s\n' "$COMMIT" > "$STAGE/commit.txt"

git -C "$REPO" archive "$COMMIT" |
    gzip -6 > "$STAGE/source.tar.gz"

tar -czf "$STAGE/backend-env.tar.gz" \
    -C "$LIVE" .env

tar -czf "$STAGE/storage-app.tar.gz" \
    -C "$LIVE/storage" app

tar -czf "$STAGE/frontend.tar.gz" \
    -C /var/www/noscam frontend

tar -czf "$STAGE/system-config.tar.gz" \
    -C / \
    etc/nginx \
    etc/php/8.4/fpm \
    etc/cron.d/noscam-laravel \
    etc/cron.d/noscam-backup \
    etc/systemd/system \
    usr/local/lib/noscam-monitoring

gzip -t "$STAGE/database.sql.gz"

for ARCHIVE in "$STAGE"/*.tar.gz
do
    gzip -t "$ARCHIVE"
    tar -tzf "$ARCHIVE" >/dev/null
done

(
    cd "$STAGE"

    sha256sum *.gz commit.txt > SHA256SUMS

    sha256sum -c SHA256SUMS
)

python3 - "$STAGE" "$COMMIT" "$STAMP" <<'PY'
from pathlib import Path
from datetime import datetime, timezone
import json
import sys

root = Path(sys.argv[1])

files = {
    p.name: p.stat().st_size
    for p in root.iterdir()
    if p.is_file()
}

assert files["database.sql.gz"] > 0
assert files["storage-app.tar.gz"] > 0

metadata = {
    "status": "success",
    "started_at": sys.argv[3],
    "completed_at": datetime.now(
        timezone.utc
    ).isoformat(),
    "commit": sys.argv[2],
    "checksum_verified": True,
    "archive_verified": True,
    "files": files,
    "total_bytes": sum(files.values()),
}

(root / "metadata.json").write_text(
    json.dumps(metadata, indent=2) + "\n"
)

print("Backup metadata: PASS")
PY

(
    cd "$STAGE"
    sha256sum metadata.json >> SHA256SUMS
    sha256sum -c SHA256SUMS
)

mv -T "$STAGE" "$FINAL"

LATEST="$(mktemp "$ROOT/.latest.XXXXXXXX")"

cp "$FINAL/metadata.json" "$LATEST"

mv -f "$LATEST" "$ROOT/latest.json"

echo "Backup completed: $FINAL"

du -sh "$FINAL"

echo "Existing backups deleted: NO"
