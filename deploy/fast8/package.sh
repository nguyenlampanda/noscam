#!/usr/bin/env bash
# Recovery from the accepted V7 manifest and its later JS extension fix.
set -Eeuo pipefail
umask 077
cd "$(dirname "$0")/../.."
repo=$PWD
audit="$(cat "$HOME/.config/noscam-seo/workspace")/fast-8"
v7="$(dirname "$(dirname "$audit")")/seo-growth-v7-20261216-001559"
origin="$v7/v7-2e-4e-1"
fix="$v7/v7-2e-4e-2r-3/fix.sha256"
work=$(mktemp -d /private/tmp/fast8-recovery-pkg.XXXXXX)
target=$work/fast8-release
commit=cb442e5a7703e96df06acc504ef6b7552b619f38
previous="$audit/hardening/fast8-hardened.tgz"
check() { printf '%s  %s\n' "$1" "$2" | shasum -a 256 -c -; }
check fa2bce4d7c6c5b1bad29f50711f01f61d3be2c561781d546b767c217754c6001 "$previous"
check 58e64a12fa4e329a9341c1c690c24393bea54cafc1cac00262423edbc972fb8e "$origin/frontend.tar.gz"
mkdir "$work/previous" "$work/prod" "$work/src" "$target"
tar -xzf "$previous" -C "$work/previous"
old="$work/previous/fast8-release"
(cd "$old"; shasum -a 256 -c release.sha256)
shasum -a 256 -c "$old/deploy/fast8/application.sha256"
cp -R "$old/noscam-backend" "$old/deploy" "$target/"
cmp deploy/fast8/baseline.sha256 "$target/deploy/fast8/baseline.sha256"
cp deploy/fast8/{inventory.php,release.py} "$target/deploy/fast8/"
tar -xzf "$origin/frontend.tar.gz" -C "$work/prod"
for name in free-tools-v7.js free-tools-ui-v7.js; do
  git show "$commit:noscam-frontend/public/$name" > "$work/prod/$name"
done
git diff --name-only f41f83b0859af2767103ad25e88154d56f7d84fa "$commit" -- noscam-frontend > "$work/source.delta"
printf 'noscam-frontend/src/%s\n' pages/Admin/AdminSeoPage.jsx pages/Admin/SeoAutomationPanel.jsx services/adminService.js | cmp - "$work/source.delta"
dist=${RECOVERY_DIST:-}
if [[ -z "$dist" ]]; then
  git archive "$commit:noscam-frontend" | tar -x -C "$work/src"
  ln -s "$repo/noscam-frontend/node_modules" "$work/src/node_modules"
  cp noscam-frontend/.env{,.production} "$work/src/"
  cp deploy/fast8/compat.html "$work/src/src/fast8-compat.html"
  (cd "$work/src"; npm run build > "$work/build.log" 2>&1)
  dist="$work/src/dist"
fi
mkdir -p "$target/ui/assets"
node deploy/fast8/graph.mjs "$work/prod" "$dist" "$work" "$origin/frontend.sha256" "$fix"
check 80dd9f427a33de26e8b2df75f968d29b55d503f7bf6cb853c0b00443c5e69e60 "$work/baseline.sha256"
check a44493df4b8e514040361da93799540f147234aa0ce6d1509f5454c753759ceb "$work/candidate.sha256"
cp "$work"/{baseline,candidate}.sha256 "$target/ui/"
while read -r hash file; do
  case "$file" in
    assets/*|spa.html)
      if [[ $file == spa.html || ! -f "$work/prod/$file" ]]; then
        cp "$dist/$file" "$target/ui/$file"
      else
        cmp "$work/prod/$file" "$dist/$file"
      fi ;;
  esac
done < "$work/candidate.sha256"
(cd "$target"; find deploy noscam-backend ui -type f | LC_ALL=C sort | while IFS= read -r file; do shasum -a 256 "$file"; done > release.sha256; shasum -a 256 -c release.sha256)
COPYFILE_DISABLE=1 tar -czf "$work/fast8-recovery.tgz" -C "$work" fast8-release
(cd "$work"; tar -tzf fast8-recovery.tgz > manifest.txt; shasum -a 256 fast8-recovery.tgz > SHA256SUMS; shasum -a 256 -c SHA256SUMS)
echo "$work"
