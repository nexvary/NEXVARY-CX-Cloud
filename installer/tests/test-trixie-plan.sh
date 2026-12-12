#!/bin/bash
set -euo pipefail

installer=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
source "$installer/lib/ui.sh"
source "$installer/lib/freeswitch.sh"
source "$installer/lib/fresh-apt.sh"

scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
NX_PREFLIGHT_DIR="$scratch/preflight"
NX_OS_ID=debian NX_OS_CODENAME=trixie NX_HTTPS=certbot
mkdir "$NX_PREFLIGHT_DIR"
[[ "$(nx_fs_build_jobs 2000000 2)" == 1 ]]
[[ "$(nx_fs_build_jobs 3900000 2)" == 2 ]]
[[ "$(nx_fs_build_jobs 8000000 8)" == 4 ]]
manifest=$(nx_native_package_plan)
grep -Fxq ghostscript <<< "$manifest"
grep -Fxq libtiff-tools <<< "$manifest"
printf '%s\n' '<modules>' '  <!--<load module="mod_spandsp"/>-->' '</modules>' > "$scratch/modules.xml"
nx_enable_fax_module "$scratch/modules.xml"
nx_enable_fax_module "$scratch/modules.xml"
[[ "$(grep -c '^[[:space:]]*<load module="mod_spandsp"/>' "$scratch/modules.xml")" == 1 ]]
grep -Fxq php8.3-fpm <<< "$manifest"
grep -Fxq postgresql-16 <<< "$manifest"
if grep -Eq '^(nodejs|build-essential|cmake|bzip2)|-dev$' <<< "$manifest"; then exit 1; fi
grep -Fxq certbot <<< "$manifest"
grep -Fxq libssl3t64 <<< "$manifest"
if grep -Fxq libpcre3-dev <<< "$manifest"; then exit 1; fi

nx_fs_download_verified() { printf 'fixture\n' > "$3"; }
nx_native_apt() {
  printf '%s\n' "$*" >> "$scratch/apt-calls"
  if [[ "${FAIL_SIMULATION:-}" == yes && "$1" == -s ]]; then return 1; fi
  if [[ "$1" == -s && -n "${SIMULATED_ACTION:-}" ]]; then printf '%s\n' "$SIMULATED_ACTION"; fi
  return 0
}
if (FAIL_SIMULATION=yes nx_native_preflight_packages) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'cannot resolve the full package plan' "$scratch/stdout"
if grep -Fq -- --download-only "$scratch/apt-calls"; then exit 1; fi

for action in 'Inst libpq5 [16.0] (17.0 Test)' 'Remv nginx [1.26]'; do
  if (SIMULATED_ACTION="$action" nx_native_preflight_packages) > "$scratch/stdout" 2>&1; then exit 1; fi
  grep -Fq 'upgrade or remove an existing package' "$scratch/stdout"
  if grep -Fq -- --download-only "$scratch/apt-calls"; then exit 1; fi
done

for suite in trixie bookworm; do
  case "$suite" in
    trixie) transition='Inst libpcre2-8-0 [10.46-1~deb13u3] (10.49-1+debsuryorg13.1+1 Test [amd64])' ;;
    bookworm) transition='Inst libpcre2-8-0 [10.42-1+deb12u2] (10.49-1+debsuryorg12.1+1 Test [amd64])' ;;
  esac
  (
    NX_OS_CODENAME=$suite
    SIMULATED_ACTION=$transition
    plan="$scratch/transition"
    if (nx_native_check_apt_plan "$plan") > "$scratch/refusal" 2>&1; then exit 1; fi
    grep -Fq -- '--pcre2=10.49' "$scratch/refusal"
    NX_FRESH_PCRE2=10.49
    nx_native_check_apt_plan "$plan"
    if (NX_FRESH_PROFILE=debian-base nx_native_check_apt_plan "$plan") >/dev/null 2>&1; then exit 1; fi
    if (nx_native_verify_downloads "$plan") >/dev/null 2>&1; then exit 1; fi
    for bad in "${transition/10.49/10.50}" "${transition/10.4/10.3}" "$transition"$'\nRemv nginx [1]' \
      "$transition"$'\nInst libpq5 [16] (17 Test)' "$transition"$'\n'"$transition"; do
      if (SIMULATED_ACTION="$bad" nx_native_check_apt_plan "$plan") >/dev/null 2>&1; then exit 1; fi
    done
  )
done
nx_native_preflight_packages
grep -Fq -- --download-only "$scratch/apt-calls"
if (SIMULATED_ACTION='Inst new-package (1.0 Test)' nx_native_install_packages) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'package plan changed after preflight' "$scratch/stdout"
if grep -Fq -- --no-download "$scratch/apt-calls"; then exit 1; fi
grep -Fxq -- '-q -o APT::Update::Error-Mode=any update' "$scratch/apt-calls"
sources="$NX_PREFLIGHT_DIR/apt/debian.list"
grep -Fq 'debian trixie main' "$sources"
grep -Fq 'trixie-pgdg main' "$sources"
grep -Fq 'php/ trixie main' "$sources"
if grep -Fq nodesource "$sources"; then exit 1; fi
if grep -Eq 'bookworm|bullseye|trusted=yes' "$sources"; then exit 1; fi

curl() { touch "$scratch/signalwire-accessed"; return 1; }
if (_nx_install_freeswitch_signalwire_debian) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'only available on Debian 12' "$scratch/stdout"
[[ ! -e "$scratch/signalwire-accessed" ]]

nx_log_passthrough() { cat; }
git() {
  case "$*" in
    *'rev-parse --verify'*) [[ -f "$scratch/checkout-complete" ]] ;;
    init*) touch "$scratch/checkout-started" ;;
    *'fetch --depth=1'*) [[ -f "$scratch/network-ready" ]] ;;
    *'checkout --quiet --detach FETCH_HEAD') touch "$scratch/checkout-complete" ;;
    *) return 1 ;;
  esac
}
if (nx_fs_checkout_source "$scratch/free-switch") > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'The pinned FreeSWITCH source checkout failed' "$scratch/stdout"
[[ -f "$scratch/checkout-started" && ! -e "$scratch/checkout-complete" ]]
touch "$scratch/network-ready"
nx_fs_checkout_source "$scratch/free-switch"
[[ -f "$scratch/checkout-complete" ]]
rm -- "$scratch/network-ready"
nx_fs_checkout_source "$scratch/free-switch"

# The 2 GiB native guest opened ESL 41 seconds after systemd reported Started.
esl_elapsed=0
esl_ready_at=42
nx_freeswitch_running() { :; }
ss() {
  [[ "$*" == '-H -ltn sport = :8021' ]]
  if (( esl_elapsed >= esl_ready_at )); then
    printf '%s\n' 'LISTEN 0 5 127.0.0.1:8021 0.0.0.0:*'
  fi
}
sleep() { esl_elapsed=$((esl_elapsed + $1)); }
fs_cli() {
  case "${*: -1}" in
    'show status') printf '%s\n' 'UP 1 second' ;;
    'module_exists mod_spandsp') echo "${fax_loaded:-true}" ;;
    'module_exists mod_sofia'|'module_exists mod_event_socket') printf '%s\n' true ;;
    *) return 1 ;;
  esac
}
NX_FRESH_DIR="$scratch/fresh" nx_verify_freeswitch > "$scratch/stdout" 2>&1
grep -Fq 'after 42s' "$scratch/stdout"
grep -Fq 'authenticated connection verified' "$scratch/stdout"
grep -Fq 'mod_spandsp is loaded' "$scratch/stdout"
if (fax_loaded=false NX_FRESH_DIR="$scratch/fresh" nx_verify_freeswitch) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'mod_spandsp is not loaded' "$scratch/stdout"
if (esl_elapsed=0; esl_ready_at=91; nx_verify_freeswitch) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'did not open within 90 seconds' "$scratch/stdout"
unset -f fs_cli
command() {
  if [[ "$*" == '-v fs_cli' ]]; then return 1; fi
  builtin command "$@"
}
if (NX_FRESH_DIR="$scratch/fresh" nx_verify_freeswitch) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'fs_cli is required to authenticate ESL' "$scratch/stdout"
printf '%s\n' 'Trixie dependency planning, failure boundary, package isolation and build limits passed.'
