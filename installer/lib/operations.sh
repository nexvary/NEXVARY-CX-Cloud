#!/usr/bin/env bash
# Local deployment inventory for the unified installer.
# shellcheck disable=SC2034 # Inventory outputs are consumed by callers.

nx_op_env_value() {
  local key="$1" file="$2"
  [[ -f "$file" && ! -L "$file" ]] || return 0
  awk -v key="$key" '
    index($0, key "=") == 1 {
      count++
      value = substr($0, length(key) + 2)
      sub(/\r$/, "", value)
      if (value ~ /^".*"$/ || value ~ /^\047.*\047$/) value = substr(value, 2, length(value) - 2)
    }
    END { if (count == 1) print value; else if (count > 1) exit 1 }' "$file"
}

nx_op_domain() {
  local domain="$1"
  [[ ${#domain} -le 253 && "$domain" =~ [a-zA-Z] &&
    "$domain" =~ ^([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?$ ]]
}

nx_op_probe() {
  # The root argument is used by inventory fixture tests; the CLI always probes /.
  local root="${1%/}" app legacy marker url fusion switch_host candidate containers git_dir
  app="$root/var/www/nexvary-cx"
  legacy="$root/opt/nexvary-cx"
  marker="$root/etc/nexvary/installed_revision"
  NX_OP_LAYOUT=fresh
  NX_OP_REVISION=unknown
  NX_OP_DOMAIN=''
  NX_OP_SCHEME=''
  NX_OP_MODE=unknown
  NX_OP_LEGACY_PATHS=()

  if [[ -S "$root/var/run/docker.sock" ]]; then
    if ! containers=$(timeout 8 docker --host "unix://$root/var/run/docker.sock" ps -a --format '{{.Image}} {{.Names}}' 2>/dev/null); then
      NX_OP_LAYOUT=unclassified
      return
    fi
    if grep -Eiq '(^|[/[:space:]])nexvary[-_](cx|app|freeswitch|fpm)([-_:/.[:space:]]|$)' <<< "$containers"; then
      NX_OP_LAYOUT=container
      if [[ -e "$app" || -e "$marker" || -L "$app" || -L "$marker" ]]; then NX_OP_LAYOUT=mixed; fi
      return
    fi
  fi
  for candidate in "$root"/etc/systemd/system/nexvary-*.service "$root"/etc/systemd/system/nexvary-*.timer \
    "$root"/etc/nginx/conf.d/nexvary*.conf "$root"/etc/nginx/sites-enabled/nexvary*; do
    if [[ -e "$candidate" || -L "$candidate" ]]; then NX_OP_LAYOUT=unclassified; break; fi
  done
  for candidate in "$root"/srv/*/composer.json "$root"/var/www/*/composer.json "$root"/opt/*/composer.json; do
    [[ -f "$candidate" && ! -L "$candidate" && "${candidate%/*}" != "$app" &&
       "${candidate%/*}" != "$legacy" && ! -L "${candidate%/*}" ]] || continue
    if LC_ALL=C grep -Eq '"name"[[:space:]]*:[[:space:]]*"nexvary/nexvary-cx-cloud"' "$candidate"; then
      NX_OP_LEGACY_PATHS+=("${candidate%/*}")
    fi
  done
  if (( ${#NX_OP_LEGACY_PATHS[@]} )); then
    NX_OP_LAYOUT=legacy
    if [[ -e "$app" || -L "$app" || -e "$marker" || -L "$marker" ]]; then NX_OP_LAYOUT=mixed; fi
    return
  fi
  if [[ -e "$legacy" || -L "$legacy" ]]; then
    NX_OP_LAYOUT=legacy
    if [[ -e "$app" || -L "$app" ]]; then NX_OP_LAYOUT=mixed; fi
    if [[ -f "$legacy/.nexvary-version" && ! -L "$legacy/.nexvary-version" ]]; then
      candidate=$(<"$legacy/.nexvary-version")
      if [[ "$candidate" =~ ^[0-9a-f]{40}$ ]]; then NX_OP_REVISION="$candidate"; fi
    fi
    return
  fi
  if [[ ! -e "$app" && ! -L "$app" && ! -e "$marker" && ! -L "$marker" && ! -e "$root/etc/nexvary" ]]; then
    for candidate in "$root"/{var/www/fusionpbx,etc/fusionpbx,usr/share/fusionpbx,usr/local/fusionpbx}; do
      if [[ -e "$candidate" || -L "$candidate" ]]; then
        NX_OP_LAYOUT=fusionpbx
        break
      fi
    done
    return
  fi
  NX_OP_LAYOUT=unclassified
  [[ -d "$app" && ! -L "$app" && -f "$app/artisan" && -f "$app/.env" && ! -L "$app/.env" ]] || return 0
  NX_OP_LAYOUT=legacy
  [[ -f "$marker" && ! -L "$marker" ]] || return 0
  candidate=$(<"$marker")
  [[ "$candidate" =~ ^[0-9a-f]{40}$ ]] || return 0
  NX_OP_LAYOUT=unclassified
  [[ "$(stat -c %u -- "$marker")" == 0 ]] || return 0
  local permissions
  permissions=$(stat -c %a -- "$marker")
  (( (8#$permissions & 8#022) == 0 )) || return 0
  NX_OP_REVISION="$candidate"
  if [[ -e "$app/.git" || -L "$app/.git" ]]; then
    [[ -d "$app/.git" && ! -L "$app/.git" ]] || return 0
    git_dir=$(git -c "safe.directory=$app" -C "$app" rev-parse --verify HEAD 2>/dev/null) || return 0
    [[ "$git_dir" == "$NX_OP_REVISION" ]] || return 0
  fi
  url=$(nx_op_env_value APP_URL "$app/.env") || return 0
  if [[ "$url" =~ ^(https?)://([^/]+)/*$ ]]; then
    NX_OP_SCHEME="${BASH_REMATCH[1]}"
    NX_OP_DOMAIN="${BASH_REMATCH[2]}"
    if ! nx_op_domain "$NX_OP_DOMAIN" && [[ "$NX_OP_DOMAIN" != localhost ]]; then
      NX_OP_DOMAIN=''
      return
    fi
  else
    return
  fi
  fusion=$(nx_op_env_value FREESWITCH_FUSIONPBX "$app/.env") || return 0
  switch_host=$(nx_op_env_value FREESWITCH_HOST "$app/.env") || return 0
  case "${fusion,,}:$switch_host" in
    false:|0:|:|false:127.0.0.1|0:127.0.0.1|:127.0.0.1|false:localhost|0:localhost|:localhost|false:::1|0:::1|:::1)
      NX_OP_MODE=standalone
      NX_OP_LAYOUT=native ;;
    *) NX_OP_MODE=external; NX_OP_LAYOUT=managed-pbx ;;
  esac
}

nx_op_service() {
  if timeout 8 systemctl is-active --quiet "$1" 2>/dev/null; then
    printf '%s=active\n' "$1"
  else
    printf '%s=unavailable_or_inactive\n' "$1"
    return 1
  fi
}

nx_op_verify() {
  local ca="$1" port=80 body result=0 service default_ca
  if [[ "$NX_OP_SCHEME" == https ]]; then
    port=443
    default_ca="/etc/ssl/nexvary/$NX_OP_DOMAIN/fullchain.pem"
    if [[ -z "$ca" && -r "$default_ca" ]]; then ca="$default_ca"; fi
  fi
  for service in nginx php8.3-fpm postgresql redis-server freeswitch nexvary-queue nexvary-scheduler.timer; do
    nx_op_service "$service" || result=1
  done
  if [[ -S /run/php/nexvary-cx.sock ]]; then
    printf '%s\n' 'php_fpm_socket=available'
  else
    printf '%s\n' 'php_fpm_socket=missing'
    result=1
  fi
  if nx_op_database; then
    printf '%s\n' 'postgresql_connection_and_migrations=ok'
  else
    printf '%s\n' 'postgresql_connection_and_migrations=unavailable_or_pending'
    result=1
  fi
  if nx_op_sofia; then
    printf '%s\n' 'local_esl_and_internal_sofia_profile=running'
  else
    printf '%s\n' 'local_esl_and_internal_sofia_profile=unavailable'
    result=1
  fi
  printf '%s\n' 'sip_registration=not_run' 'bidirectional_rtp=not_run' 'call_cdr=not_run'
  local tls_flags=()
  if [[ -n "$ca" ]]; then tls_flags=(--cacert "$ca"); fi
  # shellcheck disable=SC2016 # Pass the PHP expression literally.
  if body=$(curl --disable --silent --fail --noproxy '*' --max-time 8 --max-filesize 4096 \
      --resolve "$NX_OP_DOMAIN:$port:127.0.0.1" "${tls_flags[@]}" \
      "$NX_OP_SCHEME://$NX_OP_DOMAIN/api/health" 2>/dev/null) &&
      php -n -r '$data = json_decode(stream_get_contents(STDIN), true); exit(($data["status"] ?? null) === "ok" ? 0 : 1);' <<< "$body"; then
    printf '%s\n' 'http_health=ok'
  else
    printf '%s\n' 'http_health=unavailable_or_invalid'
    result=1
  fi
  return "$result"
}


nx_op_database() (
  cd /var/www/nexvary-cx || return 1
  timeout 30 runuser -u nexvary -- php8.3 -d display_errors=0 -d log_errors=0 >/dev/null 2>&1 <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($app->make('db')->connection()->getDriverName() !== 'pgsql') {
    exit(1);
}
$migrator = $app->make('migrator');
$expected = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
$applied = $migrator->getRepository()->getRan();
exit($expected && !array_diff($expected, $applied) ? 0 : 1);
PHP
)

nx_op_sofia() (
  umask 077
  local cli_profile password output
  password=$(nx_op_env_value FREESWITCH_ESL_PASSWORD /etc/nexvary/freeswitch.conf)
  [[ "$password" =~ ^[0-9a-f]{48}$ ]] || return 1
  cli_profile=$(mktemp -d) || return 1
  trap 'rm -rf -- "$cli_profile"' EXIT
  printf '[default]\nhost => 127.0.0.1\nport => 8021\npassword => %s\n' "$password" > "$cli_profile/.fs_cli_conf"
  if [[ ${1:-} == fax ]]; then
    output=$(timeout 8 env "HOME=$cli_profile" fs_cli -x 'module_exists mod_spandsp' 2>/dev/null) || return 1
    [[ "$output" == true ]] || return 1
  fi
  output=$(timeout 8 env "HOME=$cli_profile" fs_cli -x 'sofia status' 2>/dev/null) || return 1
  awk '$1 == "internal" && $2 == "profile" && $4 == "RUNNING" {running=1} END {exit !running}' <<< "$output"
)
