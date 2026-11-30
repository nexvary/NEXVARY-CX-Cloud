#!/usr/bin/env bash
set -euo pipefail

# This fixture uses fresh operating-system users. Run only on a disposable host.
if [[ "$EUID" -ne 0 ]] || getent passwd freeswitch >/dev/null || getent passwd nx-pbx-fixture >/dev/null ||
  getent group nexvary-pbx >/dev/null; then
  printf '%s\n' 'A clean disposable host is required.' >&2
  exit 1
fi
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"; userdel nx-pbx-fixture 2>/dev/null || true; userdel freeswitch 2>/dev/null || true; groupdel nexvary-pbx 2>/dev/null || true' EXIT
chmod 0711 "$tmp"
useradd --system --user-group freeswitch
useradd --system --user-group nx-pbx-fixture
readonly NX_APP_USER=nx-pbx-fixture
nx_fatal() { printf '%s\n' "$*" >&2; exit 1; }
source "$(dirname "${BASH_SOURCE[0]}")/../lib/freeswitch.sh"

mkdir -p "$tmp/config/sip_profiles"
chgrp freeswitch "$tmp/config" "$tmp/config/sip_profiles"
chmod 0750 "$tmp/config" "$tmp/config/sip_profiles"
cat > "$tmp/config/sip_profiles/internal.xml" <<'XML'
<profile name="internal">
  <settings>
    <param name="auth-calls" value="false"/>
    <param name="force-register-domain" value="old.invalid"/>
    <param name="force-register-db-domain" value="old.invalid"/>
    <param name="force-subscription-domain" value="old.invalid"/>
    <param name="sip-port" value="5060"/>
  </settings>
</profile>
XML
cat > "$tmp/config/vars.xml" <<'XML'
<X-PRE-PROCESS cmd="set" data="default_password=1234"/>
<X-PRE-PROCESS cmd="stun-set" data="external_rtp_ip=stun:stun.freeswitch.org"/>
<X-PRE-PROCESS cmd="stun-set" data="external_sip_ip=stun:stun.freeswitch.org"/>
<X-PRE-PROCESS cmd="set" data="operator_setting=unchanged"/>
XML
nx_prepare_managed_freeswitch "$tmp/config"
grep -Eq 'data="default_password=[0-9a-f]{48}"' "$tmp/config/vars.xml"
grep -Fq 'cmd="set" data="external_rtp_ip=auto"' "$tmp/config/vars.xml"
grep -Fq 'cmd="set" data="external_sip_ip=auto"' "$tmp/config/vars.xml"
grep -Fq 'data="operator_setting=unchanged"' "$tmp/config/vars.xml"
runuser -u freeswitch -- test -r "$tmp/config/vars.xml"
runuser -u "$NX_APP_USER" -- test ! -r "$tmp/config/vars.xml"
profile="$tmp/config/sip_profiles/internal.xml"
grep -Fq 'name="auth-calls" value="true"' "$profile"
grep -Fq 'name="sip-port" value="5060"' "$profile"
if grep -Eq 'force-(register-domain|register-db-domain|subscription-domain)' "$profile"; then
  exit 1
fi
runuser -u "$NX_APP_USER" -- sh -ec 'umask 027; printf fixture > "$1/directory/tenant.xml"' sh "$tmp/config"
runuser -u freeswitch -- grep -Fxq fixture "$tmp/config/directory/tenant.xml"
test "$(stat -c %G "$tmp/config/directory/tenant.xml")" = nexvary-pbx
test "$(stat -c %a "$tmp/config/directory/tenant.xml")" = 640
runuser -u nobody -- test ! -r "$tmp/config/directory/tenant.xml"
runuser -u "$NX_APP_USER" -- sh -ec 'umask 027; printf fixture > "$1/ivr_menus/menu.xml"' sh "$tmp/config"
runuser -u freeswitch -- grep -Fxq fixture "$tmp/config/ivr_menus/menu.xml"
runuser -u nobody -- test ! -r "$tmp/config/ivr_menus/menu.xml"
printf '%s\n' 'Standalone profile and credential-file permissions verified.'

(
  # Use the same app permission function against the temporary document root.
  source <(sed '/^readonly NX_APP_\(USER\|DIR\)=/d' "$(dirname "${BASH_SOURCE[0]}")/../lib/app.sh")
  NX_APP_DIR="$tmp/app"
  nx_ok() { :; }
  nx_step() { :; }
  mkdir -p "$NX_APP_DIR/public/build"
  touch "$NX_APP_DIR/.env" "$NX_APP_DIR/public/build/asset.js" "$NX_APP_DIR/private.php"
  nx_set_permissions
  runuser -u "$NX_APP_USER" -- sh -ec '
    touch "$1/bootstrap/cache/config.php" "$1/storage/logs/laravel.log"
    test ! -w "$1/private.php"
  ' sh "$NX_APP_DIR"
  runuser -u nobody -- sh -ec '
    test -r "$1/public/build/asset.js"
    test ! -r "$1/.env"
    test ! -r "$1/private.php"
    test ! -r "$1/storage/logs/laravel.log"
  ' sh "$NX_APP_DIR"
)
printf '%s\n' 'Application runtime directories, public assets and configuration permissions verified.'
