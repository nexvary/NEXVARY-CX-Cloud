#!/bin/bash
# Unsigned signing input only. Refuse to overwrite an existing manifest or signature.
set -euo pipefail
set -C
cd "$1"
[[ ! -e release.sig && ! -e release.manifest && -s release.tar.gz ]]
target=$(<native-app-v1)
[[ $target =~ ^[a-f0-9]{40}$ && $target == "$2" ]]
source_revision=b6f95da2ff94b1042da7e6474b03ebd041be8b6b
sequence=12
if [[ ${GITHUB_REF_NAME:-} == feature/cx-update-17 ]]; then
  source_revision=dcb5968a79625ed8f7bdc2311749291ad8997fb6
  sequence=23
elif [[ ${GITHUB_REF_NAME:-} == feature/cx-update-16 ]]; then
  source_revision=bcfccb4df5b82aed958a974a881816fd95054635
  sequence=22
elif [[ ${GITHUB_REF_NAME:-} == feature/cx-update-15 ]]; then
  source_revision=64ac074c291dcb09fb4428586deef76777258f90
  sequence=16
elif [[ ${GITHUB_REF_NAME:-} == feature/cx-update-14 ]]; then
  source_revision=3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7
  # Update 14.1 corrects the published Update 14. This is a replay counter.
  sequence=15
elif [[ ${GITHUB_REF_NAME:-} == feature/cx-update-13 ]]; then
  source_revision=e9dc6c34a20df6ac1247d5a707e31ff0e6c10841
  sequence=13
fi
[[ $target != "$source_revision" ]]
pin=f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299
digest=$(sha256sum release.tar.gz)
printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=%s\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
  "$pin" "$sequence" "$source_revision" "$target" "${digest%% *}" > release.manifest
sha256sum release.manifest
