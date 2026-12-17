#!/usr/bin/env bash
# Operator-only. Do not run as part of packaging or validation.
set -Eeuo pipefail
umask 077
[[ ${1:-} == --approved ]]
cd "$(dirname "$0")/../.."
D=deploy/fast8
A="$(cat "$HOME/.config/noscam-seo/workspace")/fast-8/hardening"
base=f41f83b0859af2767103ad25e88154d56f7d84fa
host=root@103.77.242.100
git remote get-url --push origin | grep -Eq '^(git@github\.com:|https://github\.com/|ssh://git@github\.com/)'
shasum -a 256 -c "$A/review.sha256"
(cd "$A"; shasum -a 256 -c SHA256SUMS)
digest=$(awk 'NR==1 {print $1}' "$A/SHA256SUMS")
[[ $digest =~ ^[0-9a-f]{64}$ ]]
python3 -B "$D/check-git.py" worktree
[[ $(git ls-remote origin refs/heads/main | cut -f1) == "$base" ]]
git add --pathspec-from-file="$D/stage.list"
python3 -B "$D/check-git.py" index
git diff --cached --stat
git commit -m 'NoScam SEO V8 FAST 8: guarded runtime, admin and recoverable release'
revision=$(git rev-parse HEAD)
[[ $(git rev-parse HEAD^) == "$base" ]]
git diff --name-only --no-renames "$base" HEAD | LC_ALL=C sort | cmp - "$D/stage.list"
shasum -a 256 -c "$A/review.sha256"
git diff --quiet HEAD -- $(cat "$D/stage.list")
git push origin "$revision:refs/heads/main"
[[ $(git ls-remote origin refs/heads/main | cut -f1) == "$revision" ]]
remote=$(ssh "$host" 'umask 077; mktemp -d /opt/noscam-source/.upload-fast8.XXXXXXXX')
[[ $remote =~ ^/opt/noscam-source/\.upload-fast8\.[A-Za-z0-9]+$ ]]
scp "$A/fast8-hardened.tgz" "$host:$remote/"
ssh "$host" bash -se -- "$base" "$revision" "$digest" "$remote" <<'VPS'
set -Eeuo pipefail
umask 077
cd /opt/noscam-source
[[ $(git branch --show-current) == main && $(git rev-parse HEAD) == "$1" ]]
git diff --quiet
git diff --cached --quiet
[[ ! -e fast8-release && ! -L fast8-release ]]
printf '%s  %s\n' "$3" "$4/fast8-hardened.tgz" | sha256sum --check -
tar -xzf "$4/fast8-hardened.tgz" -C "$4"
(cd "$4/fast8-release"; sha256sum --check release.sha256)
mv -T -n "$4/fast8-release" fast8-release
test ! -e "$4/fast8-release"
bash fast8-release/deploy/fast8/preflight.sh
git fetch origin main
[[ $(git rev-parse FETCH_HEAD) == "$2" && $(git rev-parse "$2^") == "$1" ]]
git merge --ff-only "$2"
[[ $(git rev-parse HEAD) == "$2" ]]
sha256sum --check fast8-release/deploy/fast8/application.sha256
bash fast8-release/deploy/fast8/deploy.sh --confirm
VPS
