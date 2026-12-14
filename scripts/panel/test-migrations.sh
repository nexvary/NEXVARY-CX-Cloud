#!/bin/bash
# Exercise the real admission code, without a root application or database.
set -euo pipefail
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
app=$work/live
base=$work/payload
old=$app/database/migrations
new=$base/app/database/migrations
mkdir -p "$old" "$new"
cp database/migrations/*.php "$new/"
cp "$new"/*.php "$old/"
rm "$old"/2026_12_14_160000_create_recording_controls.php "$old"/2026_12_15_000001_queue_wrap_up.php
rm "$old"/2026_12_12_230000* "$old"/2026_12_13_*
sed -n '/^old="\$app\/database\/migrations"/,/^stage=\$(mktemp/{ /^stage=/!p; }' installer/native-panel-apply.sh > "$work/guard"
test -s "$work/guard"
check() { app="$app" base="$base" bash -eu -o pipefail "$work/guard"; }
reject() { if check >/dev/null 2>&1; then echo "accepted $1" >&2; exit 1; fi; }
check
touch "$new/unknown.php"
reject unreviewed
rm "$new/unknown.php"
for file in "$new"/2026_12_1[23]* "$new"/2026_12_14_160000_create_recording_controls.php "$new"/2026_12_15_000001_queue_wrap_up.php; do
  mv "$file" "$work/saved"
  reject missing
  echo changed > "$file"
  reject altered
  ln -sf "$work/saved" "$file"
  reject symlink
  mv -f "$work/saved" "$file"
done
rm "$old"/2026_12_12_*
check
echo 'PASS Native migration history and cumulative additions'
