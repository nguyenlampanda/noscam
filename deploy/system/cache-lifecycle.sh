#!/bin/bash
set -Eeuo pipefail
umask 077

export PATH=/usr/sbin:/usr/bin:/sbin:/bin

LIVE="/var/www/noscam/backend"
REPO="/opt/noscam-source"
CACHE="$LIVE/bootstrap/cache"

ACTION="${1:-status}"

case "$ACTION" in
    status|validate|prepare) ;;
    *)
        echo "Usage: $0 status|validate|prepare"
        exit 2
        ;;
esac

test "$(id -u)" = 0

cd "$LIVE"

unset APP_CONFIG_CACHE APP_ROUTES_CACHE
unset APP_SERVICES_CACHE APP_PACKAGES_CACHE
unset APP_EVENTS_CACHE

echo "===== CACHE LIFECYCLE: $ACTION ====="

echo "Commit: $(git -C "$REPO" rev-parse HEAD)"

show_status() {
    for NAME in config.php routes-v7.php
    do
        if [ -f "$CACHE/$NAME" ]; then
            echo "$NAME: ENABLED"

            stat -c \
                'Owner=%U Group=%G Mode=%a Size=%s' \
                "$CACHE/$NAME"
        else
            echo "$NAME: DISABLED"
        fi
    done
}

show_status

if [ "$ACTION" = status ]; then
    exit 0
fi

exec 9>/run/lock/noscam-cache-lifecycle.lock

flock -n 9

TARGET="$(git -C "$REPO" rev-parse HEAD)"

/usr/local/sbin/noscam-deploy-preflight "$TARGET"

VALIDATOR="$REPO/deploy/system/validate-laravel-cache.sh"

test -f "$VALIDATOR"

WORK="$(mktemp -d /tmp/noscam-cache-lifecycle.XXXXXXXX)"

cleanup() {
    STATUS=$?
    trap - EXIT
    rm -rf -- "$WORK"
    exit "$STATUS"
}

trap cleanup EXIT

snapshot() {
    (
        cd "$CACHE"

        find . -type f -print0 |
            sort -z |
            xargs -0 -r sha256sum
    )
}

snapshot > "$WORK/live-before.txt"

install -o www-data -g www-data -m 700 \
    "$VALIDATOR" "$WORK/validate.sh"

chown www-data:www-data "$WORK"
chmod 700 "$WORK"

echo "===== VALIDATE AS APPLICATION USER ====="

runuser -u www-data -- \
    bash "$WORK/validate.sh" "$LIVE"

snapshot > "$WORK/live-after.txt"

cmp "$WORK/live-before.txt" \
    "$WORK/live-after.txt"

echo "Live cache unchanged: PASS"

if [ "$ACTION" = validate ]; then
    echo "Application-user cache validation: PASS"
    exit 0
fi

echo "===== PREPARE RELEASE CACHE CANDIDATE ====="

CANDIDATE="$WORK/candidate"

install -d \
    -o www-data -g www-data -m 700 \
    "$CANDIDATE"

SOURCE_BEFORE="$(git -C "$REPO" rev-parse HEAD)"
ENV_BEFORE="$(sha256sum "$LIVE/.env" | awk '{print $1}')"

runuser -u www-data -- env \
    APP_CONFIG_CACHE="$CANDIDATE/config.php" \
    APP_ROUTES_CACHE="$CANDIDATE/routes-v7.php" \
    APP_SERVICES_CACHE="$CANDIDATE/services.php" \
    APP_PACKAGES_CACHE="$CANDIDATE/packages.php" \
    APP_EVENTS_CACHE="$CANDIDATE/events.php" \
    bash -c '
        set -Eeuo pipefail
        umask 077

        php artisan config:cache
        php artisan route:cache

        chmod 600 "$APP_CONFIG_CACHE"
        chmod 600 "$APP_ROUTES_CACHE"

        php -l "$APP_CONFIG_CACHE"
        php -l "$APP_ROUTES_CACHE"

        php artisan route:list --path=api/auth
        php artisan schedule:list
    '

test -s "$CANDIDATE/config.php"
test -s "$CANDIDATE/routes-v7.php"

test "$(stat -c %U "$CANDIDATE/config.php")" = www-data
test "$(stat -c %a "$CANDIDATE/config.php")" = 600

test "$(git -C "$REPO" rev-parse HEAD)" = "$SOURCE_BEFORE"

test "$(sha256sum "$LIVE/.env" | awk '{print $1}')" \
    = "$ENV_BEFORE"

echo "Source and environment stability: PASS"

echo "===== CACHE CANDIDATE METADATA ====="

stat -c '%n: %s bytes, %U:%G, mode %a' \
    "$CANDIDATE/config.php" \
    "$CANDIDATE/routes-v7.php"

snapshot > "$WORK/live-final.txt"

cmp "$WORK/live-before.txt" \
    "$WORK/live-final.txt"

echo "Live bootstrap cache unchanged: PASS"

echo "Release cache candidate: PASS"
echo "Candidate ownership: PASS"
echo "Candidate permissions: PASS"
echo "Candidate activation: NO"
echo "Temporary candidate cleanup: ON EXIT"
