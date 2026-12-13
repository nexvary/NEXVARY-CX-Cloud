#!/bin/bash
# Unsigned signing input only. Refuse to overwrite an existing manifest or signature.
set -euo pipefail
set -C
cd "$1"
[[ ! -e release.sig && ! -e release.manifest && -s release.tar.gz ]]
target=$(<native-app-v1)
[[ $target =~ ^[a-f0-9]{40}$ && $target == "$2" ]]
source_revision=b1052a1232ee4c6254e269da8b4f32da1dddaf6e
[[ $target != "$source_revision" ]]
pin=f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299
digest=$(sha256sum release.tar.gz)
printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=9\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
  "$pin" "$source_revision" "$target" "${digest%% *}" > release.manifest
sha256sum release.manifest
