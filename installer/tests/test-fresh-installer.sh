#!/usr/bin/env bash
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
[[ "$EUID" == 0 && -f /.dockerenv && ! -e /run/nexvary && ! -e /etc/nexvary &&
   ! -e /var/lib/nexvary-installer && ! -e /usr/local/freeswitch ]]
source "$repo/installer/lib/ui.sh"
source "$repo/installer/lib/fresh.sh"
source "$repo/installer/lib/debian.sh"
source "$repo/installer/lib/freeswitch.sh"

fixture=$(mktemp -d)
trap 'rm -rf -- "$fixture"' EXIT
NX_FRESH_DIR="$fixture/state"
NX_FRESH_ID=$(printf '%064d' 1)
NX_STAGE=preflight
mkdir -m 0700 "$NX_FRESH_DIR"

reject() {
  local expected="$1"
  shift
  set +e
  (set -e; "$@") > "$fixture/output" 2>&1
  local result=$?
  set -e
  [[ "$result" != 0 ]]
  grep -F -- "$expected" "$fixture/output"
}
apt-get() { return 100; }
reject 'apt-get update failed' nx_apt_update
curl() { return 7; }
reject 'FreeSWITCH PCRE 8.45 source download' env NX_OS_CODENAME=trixie bash -c '
  source "$1/installer/lib/ui.sh"
  source "$1/installer/lib/freeswitch.sh"
  curl() { return 7; }
  nx_fs_prefetch "$2"
' bash "$repo" "$fixture"
ss() { printf 'udp UNCONN 0 0 127.0.0.1:5060 0.0.0.0:* users:(("other",pid=42,fd=4))\n'; }
reject 'Conflicting listener(s), protocol and port: udp 5060' nx_fresh_conflict 0
ss() { printf 'tcp LISTEN 0 50 127.0.0.1:80 0.0.0.0:* users:(("nginx",pid=42,fd=4))\n'; }
nx_fresh_conflict 1
NX_FRESH_PROFILE=debian-base
NX_BASE_PROFILE_CHECKED=no
nx_fresh_debian_base_check() { NX_BASE_PROFILE_CHECKED=yes; }
ss() {
  printf '%s\n' \
    'tcp LISTEN 0 50 127.0.0.1:80 0.0.0.0:* users:(("nginx",pid=42,fd=4))' \
    'tcp LISTEN 0 128 0.0.0.0:5432 0.0.0.0:* users:(("postgres",pid=42,fd=4))'
}
nx_fresh_conflict 0
[[ "$NX_BASE_PROFILE_CHECKED" == yes ]]
NX_BASE_PROFILE_CHECKED=no
ss() { printf 'tcp LISTEN 0 50 127.0.0.1:80 0.0.0.0:* users:(("custom",pid=42,fd=4))\n'; }
reject 'Conflicting listener(s), protocol and port: tcp 80' nx_fresh_conflict 0
NX_FRESH_PROFILE=''
nx_fresh_platform() { :; }
systemctl() { printf 'running\n'; }
nproc() { printf '1\n'; }
reject 'At least two vCPUs are required' nx_fresh_preflight
nproc() { printf '2\n'; }
nx_fs_memory_kib() { printf '1000000\n'; }
reject 'At least 2 GB RAM is required' nx_fresh_preflight
nx_fs_memory_kib() { printf '2020000\n'; }
df() { printf 'header\nmock 1000 999 1 1%% /\n'; }
NX_HTTPS=self
reject 'Less than 20 GiB available' nx_fresh_preflight
df() { printf 'header\nmock 50000000 1000 49000000 1%% /\n'; }
getent() { return 2; }
NX_DOMAIN=pbx.example.test
reject 'hostname does not resolve' nx_fresh_preflight

record() { printf '%s\n' "$NX_STAGE" >> "$fixture/journal"; }
abort() { nx_fatal "injected failure $NX_STAGE"; }
names=(dependencies postgresql freeswitch application_and_migrations nginx_and_tls services verification)
nx_fresh_write_progress 1
for number in "${!names[@]}"; do
  stage="${names[$number]}"
  next=$((number + 1))
  reject "injected failure $stage" nx_fresh_phase "$next" "$stage" abort
  read -r identity recorded < "$NX_FRESH_DIR/progress"
  [[ "$identity" == "$NX_FRESH_ID" && "$recorded" == "$next" ]]
  nx_fresh_phase "$next" "$stage" record
  nx_fresh_phase "$next" "$stage" abort
done
[[ "$(cat "$fixture/journal")" == "$(printf '%s\n' "${names[@]}")" ]]
[[ "$NX_FRESH_STEP" == 8 ]]

mkdir -p "$fixture/bundle/installer" /run/nexvary
cp -a "$repo/installer/." "$fixture/bundle/installer/"
printf '%040d\n' 1 > "$fixture/bundle/installer/RELEASE"
chmod 0750 /run/nexvary
(
  exec 8>>/run/nexvary/install.lock
  flock -n 8
  reject 'Another NEXVARY installation is already running' bash "$fixture/bundle/installer/nexvary-install.sh" \
    --fresh-only --domain=pbx.example.test --https=self
)
reject 'stage=preflight result=failed' bash "$fixture/bundle/installer/nexvary-install.sh" \
  --fresh-only --domain=pbx.example.test --https=self
[[ ! -e /var/lib/nexvary-installer ]]

# Exercise the same Git transport against an isolated repository and a missing SHA.
git init --quiet "$fixture/source"
git -C "$fixture/source" -c user.name=Fixture -c user.email=fixture@example.test \
  commit --quiet --allow-empty -m fixture
git -C "$fixture/source" config uploadpack.allowFilter true
available=$(git -C "$fixture/source" rev-parse HEAD)
missing=$(printf '%040d' 1)
NX_REPO_URL="file://$fixture/source" nx_fresh_check_source "$available"
reject 'Could not fetch the pinned application commit' env \
  GIT_CONFIG_COUNT=1 "GIT_CONFIG_KEY_0=url.file://$fixture/source.insteadOf" \
  GIT_CONFIG_VALUE_0=https://github.com/nexvary/NEXVARY-CX-Cloud.git \
  bash -c 'source "$1/installer/lib/ui.sh"; source "$1/installer/lib/fresh.sh"
    NX_REPO_URL=https://github.com/nexvary/NEXVARY-CX-Cloud.git nx_fresh_check_source "$2"' bash "$repo" "$missing"

getent() {
  if [[ "$1" == ahosts ]]; then return 0; fi
  command getent "$@"
}
export -f systemctl df getent
reject 'Could not fetch the pinned application commit' env \
  GIT_CONFIG_COUNT=1 "GIT_CONFIG_KEY_0=url.file://$fixture/source.insteadOf" \
  GIT_CONFIG_VALUE_0=https://github.com/nexvary/NEXVARY-CX-Cloud.git \
  bash "$fixture/bundle/installer/nexvary-install.sh" --fresh-only --domain=pbx.example.test --https=self
[[ ! -e /var/lib/nexvary-installer ]]
export -n -f systemctl df getent

mkdir -p /var/www/fusionpbx
printf 'preserved\n' > /var/www/fusionpbx/fixture
cp "$repo/install-cx.sh" "$fixture/bundle/"
reject 'does not support this native operation' bash "$fixture/bundle/install-cx.sh" install --domain=pbx.example.test
grep -Fxq 'preserved' /var/www/fusionpbx/fixture

# Match the summary table emitted by the pinned mod_sofia.
source "$repo/installer/lib/operations.sh"
install -d -m 0700 /etc/nexvary "$fixture/bin"
printf 'FREESWITCH_ESL_PASSWORD=%048d\n' 0 > /etc/nexvary/freeswitch.conf
cat > "$fixture/bin/fs_cli" <<'CLI'
#!/bin/bash
[[ "$*" == '-x sofia status' && -r "$HOME/.fs_cli_conf" ]] || exit 1
printf '%25s\t%s\t  %40s\t%s\n' 'Name' '   Type' 'Data' 'State'
printf '%25s\t%s\t  %40s\t%s (0)\n' internal profile 'sip:mod_sofia@127.0.0.1:5060' "${SOFIA_STATE:-RUNNING}"
CLI
chmod 0755 "$fixture/bin/fs_cli"
export PATH="$fixture/bin:$PATH"
nx_op_sofia
if SOFIA_STATE=DOWN nx_op_sofia; then exit 1; fi

# Render CDR as the application user while the installer keeps its private build TMPDIR.
useradd --system --user-group freeswitch
useradd --system --user-group nx-cdr-fixture
chmod 0711 "$fixture" "$fixture/bin"
NX_APP_USER=nx-cdr-fixture
NX_APP_DIR="$fixture/app"
install -d -m 0700 "$fixture/private-build" "$fixture/private-build/tmp" \
  "$NX_FS_INSTALL_PREFIX/conf/autoload_configs" "$NX_FS_INSTALL_PREFIX/mod"
touch "$NX_FS_INSTALL_PREFIX/mod/mod_xml_cdr.so"
printf '%s\n' 'FREESWITCH_MANAGE_TENANT_XML=true' "FREESWITCH_CONF_DIR=$NX_FS_INSTALL_PREFIX/conf" >> /etc/nexvary/freeswitch.conf
cdr_config="$NX_FS_INSTALL_PREFIX/conf/autoload_configs/xml_cdr.conf.xml"
printf '%s\n' '<!-- NEXVARY managed CDR delivery -->' > "$cdr_config"
printf '%s\n' '<load module="mod_xml_cdr"/>' > "${cdr_config%/*}/modules.conf.xml"
cat > "$fixture/bin/php" <<'PHP'
#!/bin/bash
set -euo pipefail
[[ $(id -un) == nx-cdr-fixture && "$TMPDIR" == "$FREESWITCH_CONF_DIR" && $(stat -c %a "$TMPDIR") == 700 ]]
mkdir "$FREESWITCH_CONF_DIR/autoload_configs"
printf '%s\n' '<!-- NEXVARY managed CDR delivery -->' > "$FREESWITCH_CONF_DIR/autoload_configs/xml_cdr.conf.xml"
PHP
cat > "$fixture/bin/fs_cli" <<'CLI'
#!/bin/bash
[[ "$*" == '-x module_exists mod_xml_cdr' && -r "$HOME/.fs_cli_conf" ]] || exit 1
printf '%s\n' true
CLI
chmod 0755 "$fixture/bin/php" "$fixture/bin/fs_cli"
nx_ensure_cdr_secret() { :; }
TMPDIR="$fixture/private-build/tmp" nx_prepare_native_cdr | tee "$fixture/output"
grep -Fq 'Authenticated HTTPS CDR delivery is configured' "$fixture/output"
printf '%s\n' 'The application rendered CDR in private staging with a root-only build TMPDIR.'
printf '%s\n' 'Fresh admission, conflict checks, stage interruption, resume and native lock passed.'
