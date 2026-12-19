#!/usr/bin/env bash
set -euo pipefail

base=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
export NX_UNINSTALL_FIXTURE="$fixture"
root="$fixture/root"
app="$root/var/www/nexvary-cx"
archive="$root/var/lib/nexvary/uninstall"
mkdir -p "$root/etc/"{systemd/system,nginx/conf.d,nginx/sites-enabled} "$app/"{public,storage} "$fixture/bin"
printf '%s\n' '{"name":"nexvary/nexvary-cx-cloud"}' > "$app/composer.json"
printf 'fixture app\n' > "$app/public/index.php"
printf 'fixture environment\n' > "$app/.env"
printf 'fixture media\n' > "$app/storage/fixture.wav"
printf 'fixture database\n' > "$root/database"
printf 'fixture shared config\n' > "$root/etc/nginx/conf.d/unrelated.conf"
export NX_UNINSTALL_TEST_ROOT="$root"

cat > "$fixture/bin/systemctl" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
root=$NX_UNINSTALL_TEST_ROOT
echo "$*" >> "$NX_UNINSTALL_FIXTURE/services.log"
case "$1" in
  show)
    case "$3" in
      FragmentPath) printf '%s\n' "$root/etc/systemd/system/$5" ;;
      DropInPaths) if [[ -e "$NX_UNINSTALL_FIXTURE/override" ]]; then printf 'fixture override\n'; fi ;;
    esac
    ;;
  is-active)
    if [[ "$2" != --quiet ]]; then printf 'active\n'; fi
    ;;
  is-enabled)
    case "$2" in
      nexvary-scheduler.timer) printf 'enabled-runtime\n' ;;
      nexvary-queue.service) printf 'enabled\n' ;;
      *) printf 'static\n' ;;
    esac
    ;;
  *) ;;
esac
STUB
cat > "$fixture/bin/nginx" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
echo "$*" >> "$NX_UNINSTALL_FIXTURE/nginx.log"
if [[ -e "$NX_UNINSTALL_FIXTURE/fail-nginx" && ! -e "$NX_UNINSTALL_TEST_ROOT/etc/nginx/conf.d/nexvary-cx.conf" ]]; then exit 1; fi
STUB
chmod +x "$fixture/bin/"*
export PATH="$fixture/bin:$PATH"

site="$root/etc/nginx/conf.d/nexvary-cx.conf"
link="$root/etc/nginx/sites-enabled/nexvary-cx.conf"
queue="$root/etc/systemd/system/nexvary-queue.service"
scheduler="$root/etc/systemd/system/nexvary-scheduler.service"
timer="$root/etc/systemd/system/nexvary-scheduler.timer"
printf 'WorkingDirectory=%s\nExecStart=/usr/bin/php artisan queue:work redis\n' "$app" > "$queue"
printf 'WorkingDirectory=%s\nExecStart=/usr/bin/php artisan schedule:run --no-interaction\n' "$app" > "$scheduler"
printf 'Description=NEXVARY CX Cloud — Task Scheduler\nUnit=nexvary-scheduler.service\n' > "$timer"
printf '# NEXVARY CX Cloud — Nginx configuration\nroot %s/public;\n' "$app" > "$site"
ln -s "$site" "$link"

run() {
  bash -euo pipefail -c 'source "$1"; shift; nx_uninstall "$@"' shell "$base/lib/uninstall.sh" "$root" "$app" "$archive" "$1"
}

run plan | grep -q 'Managed configuration to archive'
[[ -f "$site" && ! -e "$fixture/services.log" && ! -e "$archive" ]]
touch "$fixture/override"
if run apply > "$fixture/override.log" 2>&1; then exit 1; fi
[[ -f "$site" && -f "$queue" ]]
if grep -q '^stop ' "$fixture/services.log"; then exit 1; fi
rm -- "$fixture/override"

touch "$fixture/fail-nginx"
if run apply > "$fixture/rollback.log" 2>&1; then exit 1; fi
grep -q 'managed configuration was restored' "$fixture/rollback.log"
[[ -f "$site" && -f "$queue" && -f "$scheduler" && -f "$timer" && -L "$link" ]]
grep -Fxq 'enable --runtime nexvary-scheduler.timer' "$fixture/services.log"
grep -Fxq 'start nexvary-queue.service' "$fixture/services.log"
grep -Fxq 'fixture environment' "$app/.env"
grep -Fxq 'fixture database' "$root/database"
grep -Fxq 'fixture media' "$app/storage/fixture.wav"
grep -Fxq 'fixture shared config' "$root/etc/nginx/conf.d/unrelated.conf"
rm -- "$fixture/fail-nginx"

run apply > "$fixture/apply.log"
grep -q 'Application data remains in place' "$fixture/apply.log"
[[ ! -e "$site" && ! -L "$link" && ! -e "$queue" && ! -e "$scheduler" && ! -e "$timer" ]]
grep -Fxq 'fixture environment' "$app/.env"
grep -Fxq 'fixture database' "$root/database"
grep -Fxq 'fixture media' "$app/storage/fixture.wav"
grep -Fxq 'fixture shared config' "$root/etc/nginx/conf.d/unrelated.conf"
run apply | grep -q 'already detached'
# Every stop/disable issued by either path must target a managed unit.
if grep -E '^(stop|disable) ' "$fixture/services.log" |
  grep -Ev '^(stop|disable( --runtime)?) nexvary-(queue\.service|scheduler\.(service|timer))$'; then
  exit 1
fi
bash "$base/nexvary-install.sh" uninstall --help | grep -q 'nexvary uninstall'

# Use the actual unit writers with their destination under the disposable root.
sed "s|/etc/systemd/system/|$root/etc/systemd/system/|g" "$base/lib/systemd.sh" > "$fixture/systemd-reinstall.sh"
NX_APP_DIR="$app" bash -euo pipefail -c '
  nx_step() { :; }
  nx_ok() { :; }
  source "$1"
  nx_install_queue_worker
  nx_install_scheduler
' shell "$fixture/systemd-reinstall.sh"
run plan | grep -q 'nexvary-queue.service'
grep -Fxq 'fixture environment' "$app/.env"
grep -Fxq 'fixture media' "$app/storage/fixture.wav"
grep -Fxq 'fixture database' "$root/database"

printf 'Native uninstall fixture passed dry run, ownership checks, rollback, data preservation, repeat application and unit recreation.\n'
