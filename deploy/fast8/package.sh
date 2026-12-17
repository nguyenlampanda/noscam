#!/usr/bin/env bash
# Reuse the approved application bytes. Never include local .env or working-tree builds.
set -Eeuo pipefail
umask 077
cd "$(dirname "$0")/../.."
audit="$(cat "$HOME/.config/noscam-seo/workspace")/fast-8"
tmp=$(mktemp -d /private/tmp/noscam-hardening.XXXXXX)
old="$audit/fast8-release.tgz"
printf '%s  %s\n' 1495c401b5f2703e4a37ce6733f12739d4b2f160f965a1947344825c22078c73 "$old" | shasum -a 256 -c -
tar -xzf "$old" -C "$tmp"
root="$tmp/fast8-release"
(cd "$root"; shasum -a 256 -c release.sha256)
cmp "$root/deploy/fast8/backend.list" deploy/fast8/backend.list
while IFS= read -r name; do cmp "noscam-backend/$name" "$root/noscam-backend/$name"; done < deploy/fast8/backend.list
shasum -a 256 -c deploy/fast8/application.sha256
cp deploy/fast8/{deploy.sh,preflight.sh,rollback.sh,inventory.php,release.py,baseline.sha256,application.sha256} "$root/deploy/fast8/"
(
  cd "$root"
  find deploy noscam-backend ui -type f | LC_ALL=C sort | while IFS= read -r file; do shasum -a 256 "$file"; done > release.sha256
  shasum -a 256 -c release.sha256
)
COPYFILE_DISABLE=1 tar -czf "$tmp/fast8-hardened.tgz" -C "$tmp" fast8-release
(cd "$tmp"; tar -tzf fast8-hardened.tgz > manifest.txt; shasum -a 256 fast8-hardened.tgz > SHA256SUMS; shasum -a 256 -c SHA256SUMS)
echo "$tmp"
