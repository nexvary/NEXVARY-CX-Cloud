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
source "$(dirname "${BASH_SOURCE[0]}")/../lib/detect.sh"
source "$(dirname "${BASH_SOURCE[0]}")/../lib/freeswitch.sh"

mkdir -p "$tmp/build/libs/libvpx"
touch "$tmp/build/interrupted.c.o" "$tmp/build/interrupted.lo" "$tmp/build/interrupted.a" "$tmp/build/configure.stamp"
printf '%s\n' 'existing object' > "$tmp/build/complete.o"
ln -s complete.o "$tmp/build/symlink.o"
touch "$tmp/build/libs/libvpx/interrupted.c.o"
printf '%s\n' 'archive built from interrupted object' > "$tmp/build/libs/libvpx/libvpx.a"
printf '%s\n' 'link target built from interrupted archive' > "$tmp/build/libfreeswitch.la"
nx_remove_empty_freeswitch_build_artifacts "$tmp/build"
test ! -e "$tmp/build/interrupted.c.o"
test ! -e "$tmp/build/interrupted.lo"
test ! -e "$tmp/build/interrupted.a"
test -f "$tmp/build/configure.stamp"
test -L "$tmp/build/symlink.o"
grep -Fxq 'existing object' "$tmp/build/complete.o"
test ! -e "$tmp/build/libs/libvpx/interrupted.c.o"
test ! -e "$tmp/build/libs/libvpx/libvpx.a"
test ! -e "$tmp/build/libfreeswitch.la"
printf '%s\n' 'complete archive' > "$tmp/build/libs/libvpx/libvpx.a"
printf '%s\n' 'complete link target' > "$tmp/build/libfreeswitch.la"
nx_remove_empty_freeswitch_build_artifacts "$tmp/build"
grep -Fxq 'complete archive' "$tmp/build/libs/libvpx/libvpx.a"
grep -Fxq 'complete link target' "$tmp/build/libfreeswitch.la"
printf '%s\n' 'Interrupted FreeSWITCH build cleanup retained usable outputs.'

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
    <param name="ws-binding"  value=":5066"/>
    <param name="wss-binding" value=":7443"/>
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
profile="$tmp/config/sip_profiles/internal.xml"
grep -Fq 'name="wss-binding" value=":7443"' "$profile"
NX_FRESH_DIR="$tmp/fresh" nx_prepare_managed_freeswitch "$tmp/config"
if grep -Eq 'name="wss?-binding"' "$profile"; then
  exit 1
fi
install -d -o freeswitch -g freeswitch -m 0700 "$tmp/restricted-prefix"
install -o freeswitch -g freeswitch -m 0600 /dev/null "$tmp/restricted-prefix/private.cfg"
nx_allow_pbx_group_traversal "$tmp/restricted-prefix"
runuser -u "$NX_APP_USER" -- test -x "$tmp/restricted-prefix"
runuser -u "$NX_APP_USER" -- test ! -r "$tmp/restricted-prefix"
runuser -u "$NX_APP_USER" -- test ! -r "$tmp/restricted-prefix/private.cfg"
runuser -u nobody -- test ! -x "$tmp/restricted-prefix"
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
  source <(sed -E '/^readonly (NX_APP_(USER|DIR)|NX_REPO_URL)=/d' "$(dirname "${BASH_SOURCE[0]}")/../lib/app.sh")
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

  NX_REPO_URL="$tmp/source"
  nx_log_passthrough() { cat; }
  nx_info() { :; }
  nx_error() { printf '%s\n' "$*" >&2; }
  nx_composer_install() { runuser -u "$NX_APP_USER" -- mkdir "$1/vendor"; }
  nx_build_frontend() {
    runuser -u "$NX_APP_USER" -- sh -ec 'mkdir -p "$1/public/build"; touch "$1/public/build/asset.js"' sh "$1"
  }

  git init -q "$NX_REPO_URL"
  printf 'previous\n' > "$NX_REPO_URL/private.php"
  git -C "$NX_REPO_URL" add private.php
  git -C "$NX_REPO_URL" -c user.name=Fixture -c user.email=fixture@example.test commit -qm previous
  previous=$(git -C "$NX_REPO_URL" rev-parse HEAD)
  printf 'next\n' > "$NX_REPO_URL/private.php"
  git -C "$NX_REPO_URL" -c user.name=Fixture -c user.email=fixture@example.test commit -qam next
  next=$(git -C "$NX_REPO_URL" rev-parse HEAD)

  umask 077
  nx_deploy_app "$previous"
  nx_finalize_app_deploy
  grep -Fxq previous "$NX_APP_DIR/private.php"
  printf 'installation key\n' > "$NX_APP_DIR/.env"
  printf 'runtime media\n' > "$NX_APP_DIR/storage/app/public/clip.wav"

  if (nx_build_frontend() { return 71; }; nx_deploy_app "$next"); then
    printf '%s\n' 'A failed build replaced the installed app.' >&2
    exit 1
  fi
  grep -Fxq previous "$NX_APP_DIR/private.php"
  grep -Fxq 'runtime media' "$NX_APP_DIR/storage/app/public/clip.wav"

  nx_deploy_app "$next"
  grep -Fxq previous "$NX_APP_STAGE/previous/private.php"
  nx_finalize_app_deploy
  grep -Fxq next "$NX_APP_DIR/private.php"
  grep -Fxq 'installation key' "$NX_APP_DIR/.env"
  grep -Fxq 'runtime media' "$NX_APP_DIR/storage/app/public/clip.wav"
  runuser -u "$NX_APP_USER" -- test -r "$NX_APP_DIR/private.php"
  runuser -u "$NX_APP_USER" -- test ! -w "$NX_APP_DIR/private.php"
  test "$(stat -c %a "$NX_APP_DIR/.env")" = 640
)
printf '%s\n' 'Application runtime directories, public assets and configuration permissions verified.'
printf '%s\n' 'Native staged deployment preserves data and rejects a failed build before activation.'
