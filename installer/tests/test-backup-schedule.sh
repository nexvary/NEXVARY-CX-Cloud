#!/usr/bin/env bash
set -euo pipefail
umask 077

base=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
export NX_BACKUP_FIXTURE="$fixture"
root="$fixture/root"
out="$fixture/backup"
mkdir -p "$root/etc/systemd/system" "$out" "$fixture/keys" "$fixture/encrypt" "$fixture/bin"

gpg_fixture=(gpg --homedir "$fixture/keys" --batch --quiet --pinentry-mode loopback --passphrase '')
"${gpg_fixture[@]}" --quick-generate-key 'Synthetic Backup Fixture <fixture@example.test>' default default 1d >/dev/null 2>&1
"${gpg_fixture[@]}" --armor --export > "$fixture/public.asc"
"${gpg_fixture[@]}" --armor --export-secret-keys > "$fixture/private.asc"

cat > "$fixture/bin/systemctl" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$*" >> "$NX_BACKUP_FIXTURE/control.log"
case "$1" in
  show) [[ ! -e "$NX_BACKUP_FIXTURE/fail-inspection" ]] || exit 7 ;;
  is-active)
    if [[ "$3" == nexvary-backup.service && -f "$NX_BACKUP_FIXTURE/busy" ]]; then exit 0; fi
    [[ "$3" == nexvary-backup.timer && -e "$NX_BACKUP_FIXTURE/active" ]] ;;
  is-enabled) [[ -e "$NX_BACKUP_FIXTURE/enabled" ]] ;;
  stop) rm -f -- "$NX_BACKUP_FIXTURE/active" ;;
  start) touch "$NX_BACKUP_FIXTURE/active" ;;
  disable) rm -f -- "$NX_BACKUP_FIXTURE/enabled" ;;
  enable)
    if [[ -e "$NX_BACKUP_FIXTURE/fail-enable" ]]; then exit 1; fi
    touch "$NX_BACKUP_FIXTURE/enabled" "$NX_BACKUP_FIXTURE/active" ;;
  daemon-reload) ;;
  *) exit 3 ;;
esac
STUB
chmod +x "$fixture/bin/systemctl"
export PATH="$fixture/bin:$PATH"

schedule() {
  bash -euo pipefail -c 'source "$1"; shift; nx_backup_schedule "$@"' runner "$base/lib/backup-schedule.sh" "$root" "$base" "$1" "$2" "$3"
}

schedule "$fixture/public.asc" "$out" plan | grep -q 'Plan a daily encrypted native recovery export'
[[ ! -e "$fixture/control.log" && ! -d "$root/etc/nexvary-backup" ]]
if schedule "$fixture/private.asc" "$out" plan >/dev/null 2>&1; then exit 1; fi
mkdir -m 0755 "$fixture/shared"
if schedule "$fixture/public.asc" "$fixture/shared" plan >/dev/null 2>&1; then exit 1; fi

schedule "$fixture/public.asc" "$out" apply
service="$root/etc/systemd/system/nexvary-backup.service"
timer="$root/etc/systemd/system/nexvary-backup.timer"
configured="$root/etc/nexvary-backup"
grep -Fxq "ReadWritePaths=$out" "$service"
grep -Fq 'nexvary-backup.sh /etc/nexvary-backup/recipient.asc' "$service"
grep -Fxq 'OnCalendar=daily' "$timer"
grep -Fxq 'Persistent=true' "$timer"
[[ "$(stat -c %a "$configured/recipient.asc")" == 600 ]]
cmp "$fixture/public.asc" "$configured/recipient.asc"
cmp "$base/nexvary-backup.sh" "$configured/nexvary-backup.sh"
cmp "$base/lib/detect.sh" "$configured/lib/detect.sh"

# This path uses the same GPG recipient-file option as a native backup.
printf 'synthetic recovery fixture\n' > "$fixture/recovery.txt"
gpg --homedir "$fixture/encrypt" --batch --quiet --encrypt --recipient-file "$configured/recipient.asc"   --output "$fixture/recovery.gpg" "$fixture/recovery.txt"
"${gpg_fixture[@]}" --decrypt "$fixture/recovery.gpg" > "$fixture/decrypted.txt"
cmp "$fixture/recovery.txt" "$fixture/decrypted.txt"

cp "$service" "$fixture/service.before"
mkdir -m 0700 "$fixture/replacement"
touch "$fixture/fail-inspection"
if schedule "$fixture/public.asc" "$fixture/replacement" apply >/dev/null 2>&1; then
  printf '%s\n' 'The scheduler accepted an unverified systemd unit state.' >&2
  exit 1
fi
cmp "$service" "$fixture/service.before"
[[ -e "$fixture/active" && -e "$fixture/enabled" ]]
rm -- "$fixture/fail-inspection"
touch "$fixture/busy"
if schedule "$fixture/public.asc" "$fixture/replacement" apply >/dev/null 2>&1; then exit 1; fi
cmp "$service" "$fixture/service.before"
rm -- "$fixture/busy"
touch "$fixture/fail-enable"
if schedule "$fixture/public.asc" "$fixture/replacement" apply >/dev/null 2>&1; then exit 1; fi
cmp "$service" "$fixture/service.before"
[[ -e "$fixture/active" && -e "$fixture/enabled" ]]
rm -- "$fixture/fail-enable"
schedule "$fixture/public.asc" "$fixture/replacement" apply
grep -Fxq "ReadWritePaths=$fixture/replacement" "$service"
bash "$base/nexvary-install.sh" backup --schedule --help | grep -q 'nexvary backup --schedule'

printf 'Backup scheduling fixture passed plan, private key rejection, timer setup, encrypted round trip, systemd inspection refusal and rollback.\n'
