#!/bin/bash
# Run in disposable CI build environments, never on an installation target.
set -euo pipefail
umask 022
cd "$(dirname "$0")/../.."
source installer/lib/native-packages.sh
kind=$1 commit=$2 suite=$3 out=$4
names=$(nx_package_files "$commit" "$suite")
mkdir -p "$out"
root=$(mktemp -d)
chmod 0755 "$root"
trap 'rm -rf -- "$root"' EXIT
mkdir "$root/DEBIAN"
case "$kind" in
  frontend)
    file=${names##*$'\n'}
    test -s public/build/manifest.json
    test -z "$(find public/build \( -type l -o -name '*.map' -o -name '.env*' \) -print -quit)"
    mkdir -p "$root/usr/share/nexvary"
    cp -a public/build "$root/usr/share/nexvary/"
    ;;
  freeswitch)
    file=${names%%$'\n'*}
    source /etc/os-release
    [[ "$VERSION_CODENAME" == "$suite" && "$(dpkg --print-architecture)" == amd64 ]]
    [[ ! -e /usr/local/freeswitch && ! -e /usr/local/freeswitch-dependencies ]]
    source installer/lib/ui.sh
    source installer/lib/freeswitch.sh
    export NX_OS_CODENAME=$suite
    NX_PREFLIGHT_DIR=$(mktemp -d)
    export DEBIAN_FRONTEND=noninteractive
    apt-get -o Acquire::Retries=3 update
    mapfile -t packages < <(nx_fs_build_packages)
    apt-get -y --no-install-recommends install "${packages[@]}" openssl
    nx_fs_prefetch "$NX_PREFLIGHT_DIR"
    export NX_FRESH_DIR=$NX_PREFLIGHT_DIR
    nx_log_passthrough() { cat; }
    # Stop at the validated stock tree, before generating any service credentials.
    nx_install_built_freeswitch() { nx_fs_publish_fresh "$1"; }
    nx_install_freeswitch_from_source
    mkdir -p "$root/usr/local"
    cp -a "$NX_FS_INSTALL_PREFIX" "$NX_FS_DEPENDENCY_PREFIX" "$root/usr/local/"
    test -z "$(find "$root/usr/local" \( -name '*.key' -o -name '*.pem' -o -name '*.db' -o -name .git \) -print -quit)"
    source installer/lib/native-runtime.sh
    printf 'Depends: %s\n' "$(nx_runtime_packages "$suite" | paste -sd,)" > "$root/DEBIAN/control"
    ;;
  *) exit 2 ;;
esac
IFS=_ read -r package version arch <<< "$file"
cat >> "$root/DEBIAN/control" <<CONTROL
Package: $package
Version: $version
Architecture: ${arch%.deb}
X-Nexvary-Commit: $commit
Maintainer: NEXVARY <info@nexvary.com>
Description: NEXVARY CX Cloud $kind runtime
CONTROL
dpkg-deb --root-owner-group -Zxz -z3 --build "$root" "$out/$file"
