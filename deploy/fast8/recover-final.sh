#!/usr/bin/env bash
# Run on the Mac only after review. This is not the original approved.sh workflow.
set -Eeuo pipefail
umask 077
[[ ${1:-} == --approved ]]
cd "$(dirname "$0")/../.."
host=root@103.77.242.100
vps=f41f83b0859af2767103ad25e88154d56f7d84fa
base=cb442e5a7703e96df06acc504ef6b7552b619f38
audit="$(cat "$HOME/.config/noscam-seo/workspace")/fast-8/recovery-final"
archive=fast8-recovery.tgz
digest=a835ad6b9e63b28e5ecd0a4dbabd05c22611c824744be68d5763fdcf6b9292f0
paths=(deploy/fast8/{compat.html,graph.mjs,inventory.php,package.sh,recover-final.sh,release.py,test_recovery.py})
[[ $(git branch --show-current) == main && $(git rev-parse HEAD) == "$base" ]]
[[ $(git rev-parse HEAD^) == "$vps" ]]
git remote get-url --push origin | grep -Eq '^(git@github\.com:|https://github\.com/|ssh://git@github\.com/)'
git diff --cached --exit-code --quiet
git diff --name-only "$vps" "$base" | LC_ALL=C sort | cmp - deploy/fast8/stage.list
shasum -a 256 -c "$audit/review.sha256"
shasum -a 256 -c deploy/fast8/application.sha256
printf '%s  %s\n' "$digest" "$audit/$archive" | shasum -a 256 -c -
[[ $(git ls-remote origin refs/heads/main | cut -f1) == "$base" ]]
# Abort before staging if the previous upload is missing, modified or no longer current.
ssh "$host" bash -se -- "$vps" <<'CHECK'
set -Eeuo pipefail
cd /opt/noscam-source
[[ $(git rev-parse HEAD) == "$1" && $(git branch --show-current) == main ]]
git diff --quiet
git diff --cached --quiet
test ! -e /var/backups/noscam-fast8/pending
cd fast8-release
printf '%s  release.sha256\n' 456b1d92b88af6d9c4f0140785335006d7a01ecf4b5368dc88cb7cfcbe96537b | sha256sum -c -
sha256sum --check --quiet release.sha256
CHECK
git add -- "${paths[@]}"
git diff --cached --check
git diff --cached --name-only --no-renames | LC_ALL=C sort | cmp - "$audit/recovery.list"
git diff --quiet -- "${paths[@]}"
shasum -a 256 -c "$audit/review.sha256"
git diff --cached --stat
git commit -m 'FAST 8 recovery: validate accepted production graph and deploy verified admin assets'
rev=$(git rev-parse HEAD)
[[ $(git rev-parse HEAD^) == "$base" ]]
git diff --name-only --no-renames "$base" "$rev" | LC_ALL=C sort | cmp - "$audit/recovery.list"
git diff --quiet HEAD -- "${paths[@]}"
shasum -a 256 -c "$audit/review.sha256"
git push origin "$rev:refs/heads/main"
[[ $(git ls-remote origin refs/heads/main | cut -f1) == "$rev" ]]
upload=$(ssh "$host" 'umask 077; mktemp -d /opt/noscam-source/.fast8-recovery.XXXXXXXX')
[[ $upload =~ ^/opt/noscam-source/\.fast8-recovery\.[A-Za-z0-9]+$ ]]
scp "$audit/$archive" "$host:$upload/"
ssh "$host" bash -se -- "$upload" "$digest" "$vps" "$rev" <<'VPS'
set -Eeuo pipefail
umask 077
cd /opt/noscam-source
exec 8>/run/lock/noscam-fast8-recovery
flock -n 8
[[ $(git rev-parse HEAD) == "$3" && $(git branch --show-current) == main ]]
git diff --quiet
git diff --cached --quiet
git fetch origin main
[[ $(git rev-parse FETCH_HEAD) == "$4" && $(git rev-parse "$4^^") == "$3" ]]
printf '%s  %s\n' "$2" "$1/fast8-recovery.tgz" | sha256sum --check -
tar -xzf "$1/fast8-recovery.tgz" -C "$1"
(cd "$1/fast8-release"; sha256sum -c --quiet release.sha256)
# Keep the old upload intact. Use the deployment lock during directory exchange only.
exec 9>/run/lock/noscam-fast8
flock -n 9
test ! -e /var/backups/noscam-fast8/pending
[[ -d fast8-release && ! -L fast8-release ]]
(cd fast8-release; printf '%s  release.sha256\n' 456b1d92b88af6d9c4f0140785335006d7a01ecf4b5368dc88cb7cfcbe96537b | sha256sum -c -; sha256sum --check --quiet release.sha256)
prior="$1/previous-fast8-release"
[[ ! -e "$prior" ]]
echo "Preserved upload path $prior"
mv -T fast8-release "$prior"
if ! mv -T "$1/fast8-release" fast8-release; then
  mv -T "$prior" fast8-release
  exit 1
fi
if ! bash fast8-release/deploy/fast8/preflight.sh; then
  mv -T fast8-release "$1/failed-preflight"
  mv -T "$prior" fast8-release
  exit 1
fi
flock -u 9
exec 9>&-
git merge --ff-only "$4"
[[ $(git rev-parse HEAD) == "$4" ]]
sha256sum --check --quiet fast8-release/deploy/fast8/application.sha256
cmp deploy/fast8/release.py fast8-release/deploy/fast8/release.py
cmp deploy/fast8/inventory.php fast8-release/deploy/fast8/inventory.php
bash fast8-release/deploy/fast8/deploy.sh --confirm
echo "VPS source $(git rev-parse HEAD)"
cat /var/backups/noscam-fast8/latest
echo
VPS
[[ $(git rev-parse HEAD) == "$rev" && $(git ls-remote origin refs/heads/main | cut -f1) == "$rev" ]]
echo "Verified Git SHA $rev. FAST 8 deployment passed automated checks with automation disabled."
