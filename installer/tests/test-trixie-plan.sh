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
grep -Fxq php8.3-fpm <<< "$manifest"
grep -Fxq postgresql-16 <<< "$manifest"
grep -Fxq 'nodejs=22.*' <<< "$manifest"
grep -Fxq certbot <<< "$manifest"
grep -Fxq bzip2 <<< "$manifest"
if grep -Fxq libpcre3-dev <<< "$manifest"; then exit 1; fi

nx_fs_download_verified() { printf 'fixture\n' > "$3"; }
nx_native_apt() {
  printf '%s\n' "$*" >> "$scratch/apt-calls"
  if [[ "${FAIL_SIMULATION:-}" == yes && "$1" == -s ]]; then return 1; fi
}
if (FAIL_SIMULATION=yes nx_native_preflight_packages) > "$scratch/stdout" 2>&1; then exit 1; fi
grep -Fq 'cannot resolve the full package plan' "$scratch/stdout"
if grep -Fq -- --download-only "$scratch/apt-calls"; then exit 1; fi

nx_native_preflight_packages
grep -Fq -- --download-only "$scratch/apt-calls"
grep -Fxq -- '-q -o APT::Update::Error-Mode=any update' "$scratch/apt-calls"
sources="$NX_PREFLIGHT_DIR/apt/debian.list"
grep -Fq 'debian trixie main' "$sources"
grep -Fq 'trixie-pgdg main' "$sources"
grep -Fq 'php/ trixie main' "$sources"
grep -Fq 'node_22.x nodistro main' "$sources"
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
printf '%s\n' 'Trixie dependency planning, failure boundary, package isolation and build limits passed.'
