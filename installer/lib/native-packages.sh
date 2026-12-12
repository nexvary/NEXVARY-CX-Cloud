#!/bin/bash
# Package identities are reconstructed locally. Never execute or source a manifest.
nx_package_files() {
  local commit=$1 suite=$2
  [[ "$commit" =~ ^[0-9a-f]{40}$ && "$suite" =~ ^(bookworm|trixie)$ ]] || return 1
  printf '%s\n' "nexvary-freeswitch_1.0.0~rc.${commit:0:7}+${suite}_amd64.deb" \
    "nexvary-frontend_1.0.0~rc.${commit:0:7}_all.deb"
}

nx_package_manifest() (
  local commit=$1 suite=$2 file names
  names=$(nx_package_files "$commit" "$suite") || exit 1
  printf 'release=1.0.0-rc.%s\ncommit=%s\nsuite=%s\narch=amd64\n' "${commit:0:7}" "$commit" "$suite"
  while read -r file; do
    [[ -f "$file" && ! -L "$file" ]] || exit 1
    sha256sum -- "$file" || exit 1
  done <<< "$names"
)

nx_verify_packages() (
  local dir=$1 key=$2 commit=$3 suite=$4 file names manifest package version arch
  [[ -f "$key" && ! -L "$key" && -d "$dir" && ! -L "$dir" ]] || exit 1
  key=$(realpath -e "$key") || exit 1
  cd "$dir" || exit 1
  names=$(nx_package_files "$commit" "$suite") || exit 1
  while read -r file; do
    [[ -f "$file" && ! -L "$file" && -f "$file.sig" && ! -L "$file.sig" ]] || exit 1
    # OpenSSL can ignore trailing bytes. Require an exact RSA-3072 signature.
    [[ "$(stat -c %s "$file.sig")" == 384 ]] || exit 1
    openssl dgst -sha256 -verify "$key" -signature "$file.sig" "$file" >/dev/null || exit 1
  done <<< "MANIFEST
$names"
  manifest=$(nx_package_manifest "$commit" "$suite") || exit 1
  printf '%s\n' "$manifest" | cmp -s - MANIFEST || exit 1
  while IFS=_ read -r package version arch; do
    file=${package}_${version}_${arch}
    [[ "$(dpkg-deb -f "$file" Package)" == "$package" &&
       "$(dpkg-deb -f "$file" Version)" == "$version" &&
       "$(dpkg-deb -f "$file" Architecture)" == "${arch%.deb}" &&
       "$(dpkg-deb -f "$file" X-Nexvary-Commit)" == "$commit" ]] || exit 1
  done <<< "$names"
)

# The key and its fingerprint are pinned by the SHA-256 verified installer archive.
nx_verify_native_bundle() (
  local installer=$1 commit=$2 suite=$3 key="$1/native-public.pem"
  [[ -f "$installer/native-key.sha256" && ! -L "$installer/native-key.sha256" ]] || exit 1
  sha256sum < "$key" | cmp -s - "$installer/native-key.sha256" || exit 1
  nx_verify_packages "$installer/native" "$key" "$commit" "$suite"
)

nx_unpack_native_freeswitch() (
  local installer=$1 commit=$2 suite=$3 stage names dist prefix marker digest
  nx_verify_native_bundle "$installer" "$commit" "$suite" || exit 1
  names=$(nx_package_files "$commit" "$suite") || exit 1
  dist="$installer/native/${names%%$'\n'*}"
  digest=$(sha256sum < "$dist") || exit 1
  stage=$(mktemp -d "${NX_FS_INSTALL_PREFIX%/*}/.nexvary-native.XXXXXX") || exit 1
  trap 'rm -rf -- "$stage"' EXIT
  dpkg-deb -x "$dist" "$stage" || exit 1
  prefix="$stage/usr/local/freeswitch"
  [[ -x "$prefix/bin/freeswitch" && -x "$prefix/bin/fs_cli" &&
     -f "$prefix/conf/freeswitch.xml" && "$(<"$prefix/.nexvary-source")" == "$NX_FS_SOURCE_REVISION" &&
     -d "$stage/usr/local/freeswitch-dependencies/lib" ]] || exit 1
  local module
  for module in mod_sofia mod_event_socket mod_pgsql mod_xml_cdr mod_loopback mod_spandsp; do
    [[ -s "$prefix/mod/$module.so" ]] || exit 1
  done
  [[ ! -e "$NX_FS_INSTALL_PREFIX" && ! -L "$NX_FS_INSTALL_PREFIX" ]] || exit 1
  # A failed second rename can leave only the already verified libraries.
  marker="$NX_FS_DEPENDENCY_PREFIX/.nexvary-package"
  if [[ -e "$NX_FS_DEPENDENCY_PREFIX" || -L "$NX_FS_DEPENDENCY_PREFIX" ]]; then
    [[ -d "$NX_FS_DEPENDENCY_PREFIX" && ! -L "$NX_FS_DEPENDENCY_PREFIX" &&
       -f "$marker" && ! -L "$marker" && -O "$marker" && "$(<"$marker")" == "$digest" ]] || exit 1
  else
    printf '%s\n' "$digest" > "$stage/usr/local/freeswitch-dependencies/.nexvary-package" || exit 1
    mv -T -- "$stage/usr/local/freeswitch-dependencies" "$NX_FS_DEPENDENCY_PREFIX" || exit 1
  fi
  printf '%s\n' "$digest" > "$prefix/.nexvary-package" || exit 1
  mv -T -- "$prefix" "$NX_FS_INSTALL_PREFIX" || exit 1
)

nx_native_frontend() (
  local app=$1 installer=$2 commit=$3 suite=$4 names dist
  nx_verify_native_bundle "$installer" "$commit" "$suite" || exit 1
  names=$(nx_package_files "$commit" "$suite") || exit 1
  dist="$installer/native/${names##*$'\n'}"
  [[ -d "$app/public" && ! -L "$app/public" && ! -e "$app/public/build" && ! -L "$app/public/build" ]] || exit 1
  # Only the unprivileged deployment account writes into the staged checkout.
  set -o pipefail
  dpkg-deb --fsys-tarfile "$dist" |
    runuser -u "$NX_APP_USER" -- tar --no-same-owner --strip-components=4 -C "$app/public" -xf - ./usr/share/nexvary/build || exit 1
  [[ -s "$app/public/build/manifest.json" && ! -L "$app/public/build" ]]
)
