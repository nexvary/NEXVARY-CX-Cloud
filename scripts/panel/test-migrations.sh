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
# Reconstruct b6f95da2ff94b1042da7e6474b03ebd041be8b6b, even in shallow CI.
export LC_ALL=C
additions=(
  2026_12_20_000001_create_provider_reconciliations.php
  2026_12_20_000002_guard_billing_ledger.php
  2026_12_20_000003_record_billing_hold_history.php
  2026_12_19_000003_create_voicemail_folders.php
  2026_12_19_000001_add_monthly_billing_limit.php
  2026_12_19_000002_link_billing_reversals.php
  2026_12_18_220000_bind_outbound_reservation_retries.php
  2026_12_18_050000_seal_recordings.php
  2026_12_18_000002_media_controls.php
  2026_12_18_000001_contact_center.php
  2026_12_15_200000_scope_phone_cdr.php
  2026_12_14_160000_create_recording_controls.php
  2026_12_15_000001_queue_wrap_up.php
  2026_12_15_030000_add_fax_source_digest.php
  2026_12_15_050000_schedule_billing_rate_versions.php
)
for name in "${additions[@]}"; do rm "$old/$name"; done
history=$(cd "$old" && for f in *.php; do
  printf '%s\n' "$f"
  sha256sum -b "$f" | cut -c1-64
done | sha256sum)
[[ ${history%% *} == 2809eff67c529cd9aec2c9077b8fe500b5bad52c17b29ab37bc91e7056a89a90 ]] ||
  { echo 'Update 11 migration history mismatch' >&2; exit 1; }
sed -n '/^old="\$app\/database\/migrations"/,/^stage=\$(mktemp/{ /^stage=/!p; }' installer/native-panel-apply.sh > "$work/guard"
test -s "$work/guard"
check() { app="$app" base="$base" bash -eu -o pipefail "$work/guard"; }
reject() { if check >/dev/null 2>&1; then echo "accepted $1" >&2; exit 1; fi; }
check
touch "$new/unknown.php"
reject unreviewed
rm "$new/unknown.php"
for name in "${additions[@]}"; do
  file="$new/$name"
  mv "$file" "$work/saved"
  reject missing
  echo changed > "$file"
  reject altered
  ln -sf "$work/saved" "$file"
  reject symlink
  mv -f "$work/saved" "$file"
done
history_file=$(find "$old" -name '*.php' -print -quit)
printf 'changed\n' >> "$history_file"
reject history
cp "$new/${history_file##*/}" "$history_file"
check
echo 'PASS Update 11 history and all reviewed additions through Update 17'

# Model an in-place 16.5 installation. Voicemail folders, two billing migrations and the retry binding are new.
for name in "${additions[@]:7}"; do cp "$new/$name" "$old/$name"; done
check
for name in "${additions[@]:0:7}"; do
  cp "$new/$name" "$work/original"
  printf '\n' >> "$new/$name"
  reject "changed $name"
  mv "$work/original" "$new/$name"
done
check
echo 'PASS 16.5 migration history and seven exact Update 17 additions'
