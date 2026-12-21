#!/bin/bash
set -Eeuo pipefail
umask 077

ROOT="$(cd "${1:?Backend directory required}" && pwd -P)"

test -f "$ROOT/artisan"
test -f "$ROOT/vendor/autoload.php"

WORK="$(mktemp -d /tmp/noscam-cache-validation.XXXXXXXX)"

cleanup() {
    STATUS=$?
    trap - EXIT
    rm -rf -- "$WORK"
    exit "$STATUS"
}

trap cleanup EXIT

export APP_CONFIG_CACHE="$WORK/config.php"
export APP_ROUTES_CACHE="$WORK/routes.php"
export APP_SERVICES_CACHE="$WORK/services.php"
export APP_PACKAGES_CACHE="$WORK/packages.php"
export APP_EVENTS_CACHE="$WORK/events.php"

cd "$ROOT"

cat > "$WORK/snapshot.php" <<'PHP'
<?php

require getcwd().'/vendor/autoload.php';

$app = require getcwd().'/bootstrap/app.php';

$app->make(
    Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

$expected = getenv('EXPECT_CACHED') === '1';

if (
    $app->configurationIsCached() !== $expected ||
    $app->routesAreCached() !== $expected
) {
    fwrite(STDERR, "Unexpected cache state\n");
    exit(1);
}

$config = config()->all();

ksort($config);

$routes = [];

foreach ($app['router']->getRoutes() as $route) {
    $name = $route->getName();

    if (
        is_string($name) &&
        str_starts_with($name, 'generated::')
    ) {
        $name = null;
    }

    $action = $route->getActionName();

    $routes[] = [
        'methods' => $route->methods(),
        'domain' => $route->getDomain(),
        'uri' => $route->uri(),
        'name' => $name,
        'action' => $action,
        'middleware' => $route->gatherMiddleware(),
        'wheres' => $route->wheres,
        'defaults' => $route->defaults,
    ];
}

$result = [
    'config_hash' => hash(
        'sha256',
        serialize($config)
    ),
    'config_groups' => count($config),
    'routes_hash' => hash(
        'sha256',
        serialize($routes)
    ),
    'route_count' => count($routes),
];

echo json_encode(
    $result,
    JSON_THROW_ON_ERROR
).PHP_EOL;
PHP

echo "--- Uncached baseline ---"

EXPECT_CACHED=0 php "$WORK/snapshot.php" \
    > "$WORK/before.json"

echo "--- Build isolated configuration cache ---"

php artisan config:cache

test -s "$APP_CONFIG_CACHE"

chmod 600 "$APP_CONFIG_CACHE"

php -l "$APP_CONFIG_CACHE"

echo "--- Build isolated route cache ---"

php artisan route:cache

test -s "$APP_ROUTES_CACHE"

php -l "$APP_ROUTES_CACHE"

EXPECT_CACHED=1 php "$WORK/snapshot.php" \
    > "$WORK/after.json"

python3 - "$WORK/before.json" "$WORK/after.json" <<'PY'
import json
import sys

with open(sys.argv[1]) as f:
    before = json.load(f)

with open(sys.argv[2]) as f:
    after = json.load(f)

for key in (
    "config_groups",
    "route_count",
    "config_hash",
    "routes_hash",
):
    if before[key] != after[key]:
        print(key + ": MISMATCH")
        sys.exit(1)

    print(key + ": PASS")

print("Config groups:", before["config_groups"])
print("Routes:", before["route_count"])
print("Configuration parity: PASS")
print("Route parity: PASS")
PY

php artisan route:list --path=api/auth

php artisan schedule:list

echo "Isolated Laravel cache validation: PASS"
echo "Live cache activation: NO"
