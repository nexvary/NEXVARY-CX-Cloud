#!/bin/bash
set -euo pipefail
umask 022
repo=$(cd "$(dirname "$0")/../.." && pwd)
source "$repo/installer/lib/native-packages.sh"
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
cd "$tmp"
commit=abcdef0123456789abcdef0123456789abcdef01
mkdir -p scripts/native installer/lib public/build packages root/DEBIAN
cp "$repo/scripts/native/package.sh" scripts/native/
cp "$repo/installer/lib/native-packages.sh" installer/lib/
printf '{}\n' > public/build/manifest.json
bash scripts/native/package.sh frontend "$commit" trixie packages
for key in expected wrong; do
  openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$key" 2>/dev/null
  openssl pkey -in "$key" -pubout -out "$key.pub"
done
reject() {
  if nx_verify_packages packages "$@" 2>/dev/null; then echo 'Unexpected acceptance' >&2; exit 1; fi
}
# Exercise the same data-only extraction used by the installer without touching host paths.
NX_FS_SOURCE_REVISION=fixture
NX_FS_INSTALL_PREFIX="$tmp/runtime"
NX_FS_DEPENDENCY_PREFIX="$tmp/libs"
NX_APP_USER=fixture
runuser() { [[ "$1 $2 $3" == '-u fixture --' ]] || return 1; shift 3; "$@"; }
runtime=root/usr/local/freeswitch
mkdir -p "$runtime"/{bin,conf,mod} root/usr/local/freeswitch-dependencies/lib
touch "$runtime"/bin/{freeswitch,fs_cli} "$runtime/conf/freeswitch.xml"
chmod 0755 "$runtime"/bin/*
echo fixture > "$runtime/.nexvary-source"
for mod in sofia event_socket pgsql xml_cdr loopback spandsp; do echo fixture > "$runtime/mod/mod_$mod.so"; done
mkdir bundle
cp expected.pub bundle/native-public.pem
sha256sum < expected.pub > bundle/native-key.sha256
for suite in bookworm trixie; do
  names=$(nx_package_files "$commit" "$suite")
  file=${names%%$'\n'*}
  cat > root/DEBIAN/control <<CONTROL
Package: nexvary-freeswitch
Version: 1.0.0~rc.${commit:0:7}+$suite
Architecture: amd64
X-Nexvary-Commit: $commit
Maintainer: Test <test@example.invalid>
Description: Test only
CONTROL
  dpkg-deb --root-owner-group --build root "packages/$file"
  bash "$repo/scripts/native/sign.sh" expected "$commit" "$suite" packages
  nx_verify_packages packages expected.pub "$commit" "$suite"
  cp -r packages bundle/native
  nx_verify_native_bundle bundle "$commit" "$suite"
  mkdir -p app/public
  nx_native_frontend app bundle "$commit" "$suite"
  cmp public/build/manifest.json app/public/build/manifest.json
  nx_unpack_native_freeswitch bundle "$commit" "$suite"
  [[ -x runtime/bin/freeswitch && -s libs/.nexvary-package ]]
  if nx_unpack_native_freeswitch bundle "$commit" "$suite"; then exit 1; fi
  mv runtime "runtime-$suite"
  nx_unpack_native_freeswitch bundle "$commit" "$suite"
  mv runtime "retry-$suite"
  mv libs "libs-$suite"
  mv app "app-$suite"
  printf x >> "bundle/native/$file"
  if nx_unpack_native_freeswitch bundle "$commit" "$suite" 2>/dev/null; then exit 1; fi
  [[ ! -e runtime && ! -e libs ]]
  mv bundle/native "bad-$suite"
  reject wrong.pub "$commit" "$suite"
  reject expected.pub "${commit%?}0" "$suite"
  reject expected.pub "$commit" sid
  while read -r item; do
    for path in "packages/$item" "packages/$item.sig"; do
      mv "$path" saved
      reject expected.pub "$commit" "$suite"
      cp saved "$path"
      printf 'tampered' >> "$path"
      reject expected.pub "$commit" "$suite"
      mv saved "$path"
    done
  done <<< "MANIFEST
$names"
  # A correctly signed but mislabeled package must still be refused.
  cp "packages/${names##*$'\n'}" "packages/$file"
  bash "$repo/scripts/native/sign.sh" expected "$commit" "$suite" packages
  reject expected.pub "$commit" "$suite"
done
echo 'PASS native package signatures, identity, metadata and tamper checks'
