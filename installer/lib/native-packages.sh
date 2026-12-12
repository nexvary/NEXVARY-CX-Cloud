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
