#!/bin/bash
# Materialize the published app only in the disposable runner. No production key enters the VM.
set -euo pipefail
[[ $GITHUB_ACTIONS == true && $PANEL_SOURCE == b6f95da2ff94b1042da7e6474b03ebd041be8b6b ]]
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
cd "$work"
origin=https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download
pin=f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299
digest=10190c92a1986b765ff26bdb6f2ff660f62b8e4135121e47a2ab08985e89d01b
fetch() {
  curl --disable -fsSL --proto '=https' --proto-redir '=https' --retry 3 --max-time 180 \
    --max-filesize "$3" "$origin/$1/$2" -o "$2"
}
fetch cx-managed-3016b55 publisher.pem 16384
openssl pkey -pubin -in publisher.pem -outform DER -out publisher.der
echo "$pin  publisher.der" | sha256sum --check --strict
tag=cx-native-engineering-b6f95da
fetch "$tag" release.manifest 4096
fetch "$tag" release.sig 16384
openssl dgst -sha256 -verify publisher.pem -signature release.sig release.manifest
printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=11\nfrom_revision=9826846b2a76ceb5491d47fda2af7a80f52fbc66\ntarget_revision=%s\narchive_sha256=%s\n' \
  "$pin" "$PANEL_SOURCE" "$digest" | cmp - release.manifest
fetch "$tag" release.tar.gz 268435456
echo "$digest  release.tar.gz" | sha256sum --check --strict
echo "$pin" > "$PANEL/source-pin"
tar -xzf release.tar.gz
cd nexvary-panel
sha256sum --check --strict --quiet SHA256SUMS
[[ -f installer/NATIVE-APP && $(<app/.nexvary-version) == "$PANEL_SOURCE" && -s app/vendor/autoload.php ]]
[[ ! -e app/.env && ! -e app/storage ]]
tar -C app -czf "$PANEL/source.tar.gz" .
echo "11 $PANEL_SOURCE $digest" > "$PANEL/previous-sequence"
echo "PASS verified published source $PANEL_SOURCE"
