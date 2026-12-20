#!/bin/bash
# Materialize the published app only in the disposable runner. No production key enters the VM.
set -euo pipefail
[[ $GITHUB_ACTIONS == true && ( $PANEL_SOURCE == 3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7 || $PANEL_SOURCE == 64ac074c291dcb09fb4428586deef76777258f90 || $PANEL_SOURCE == 4305eace44272e1d033269950646edaa72a7fd45 || $PANEL_SOURCE == 5b641bced8551da07bb76abcb4d1468a9de0adbc || $PANEL_SOURCE == 5ff84c8732b20c3f276549b11894d2800f8250b9 || $PANEL_SOURCE == 45ae1028a0de9f0b416a55a5d7ec2e1030b03e93 || $PANEL_SOURCE == 1fe815c9d093be730f9ccfcd4ae8890967e5acca || $PANEL_SOURCE == bcfccb4df5b82aed958a974a881816fd95054635 || $PANEL_SOURCE == dcb5968a79625ed8f7bdc2311749291ad8997fb6 ) ]]
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
cd "$work"
origin=https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download
pin=f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299
digest=cd8786a5cea16647a92ad8ec6307d2e206fdd81898303e2d538b6f3d3e5177f9
fetch() {
  curl --disable -fsSL --proto '=https' --proto-redir '=https' --retry 3 --max-time 180 \
    --max-filesize "$3" "$origin/$1/$2" -o "$2"
}
fetch cx-managed-3016b55 publisher.pem 16384
openssl pkey -pubin -in publisher.pem -outform DER -out publisher.der
echo "$pin  publisher.der" | sha256sum --check --strict
tag=cx-native-engineering-3aa0c32
previous=027243f788ff4429e94caa660e43389b12158748
counter=14
if [[ $PANEL_SOURCE == dcb5968a79625ed8f7bdc2311749291ad8997fb6 ]]; then
  tag=cx-native-engineering-dcb5968
  previous=bcfccb4df5b82aed958a974a881816fd95054635
  counter=22
  digest=b366a4782cbf5c31c079538d81c84cdb970b143cc1ae2383c0ab357e0711657d
elif [[ $PANEL_SOURCE == bcfccb4df5b82aed958a974a881816fd95054635 ]]; then
  tag=cx-native-engineering-bcfccb4
  previous=1fe815c9d093be730f9ccfcd4ae8890967e5acca
  counter=21
  digest=1c9faca2ce66f0e2c85309c323cf489483789e0d7ecf427babc80037ceb72422
elif [[ $PANEL_SOURCE == 1fe815c9d093be730f9ccfcd4ae8890967e5acca ]]; then
  tag=cx-native-engineering-1fe815c
  previous=45ae1028a0de9f0b416a55a5d7ec2e1030b03e93
  counter=20
  digest=c3bf9a66f75e32531be67b033cbae18aba431fe8556e2803b08fc649493fa98d
elif [[ $PANEL_SOURCE == 45ae1028a0de9f0b416a55a5d7ec2e1030b03e93 ]]; then
  tag=cx-native-engineering-45ae102
  previous=5ff84c8732b20c3f276549b11894d2800f8250b9
  counter=19
  digest=77cec2e6c9042cfe293a6136ad0da0ad56e8c84305645a7cd0d2f7942d0f9857
elif [[ $PANEL_SOURCE == 5ff84c8732b20c3f276549b11894d2800f8250b9 ]]; then
  tag=cx-native-engineering-5ff84c8
  previous=5b641bced8551da07bb76abcb4d1468a9de0adbc
  counter=18
  digest=005a2212a8686a3e175b0e45afe4a3c2eeb4f2f87e0d4d14f9408bd5eb4a77dd
elif [[ $PANEL_SOURCE == 5b641bced8551da07bb76abcb4d1468a9de0adbc ]]; then
  tag=cx-native-engineering-5b641bc
  previous=4305eace44272e1d033269950646edaa72a7fd45
  counter=17
  digest=9a25ba7286666f7825a167e673724b0fdebc79525d6d1a938df024b50a8c5dbe
elif [[ $PANEL_SOURCE == 4305eace44272e1d033269950646edaa72a7fd45 ]]; then
  tag=cx-native-engineering-4305eac
  previous=64ac074c291dcb09fb4428586deef76777258f90
  counter=16
  digest=3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da
elif [[ $PANEL_SOURCE == 64ac074c291dcb09fb4428586deef76777258f90 ]]; then
  tag=cx-native-engineering-64ac074
  previous=3aa0c3243065dc3bb1b3de0006a19a984ec7e3a7
  counter=15
  digest=9622cbb5b6ebf2ef04bd44f8432f922d3f0f72644d6dd1a7fa066fbe2488ae29
fi
fetch "$tag" release.manifest 4096
fetch "$tag" release.sig 16384
openssl dgst -sha256 -verify publisher.pem -signature release.sig release.manifest
printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=%s\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
  "$pin" "$counter" "$previous" "$PANEL_SOURCE" "$digest" | cmp - release.manifest
fetch "$tag" release.tar.gz 268435456
echo "$digest  release.tar.gz" | sha256sum --check --strict
echo "$pin" > "$PANEL/source-pin"
tar -xzf release.tar.gz
cd nexvary-panel
sha256sum --check --strict --quiet SHA256SUMS
[[ -f installer/NATIVE-APP && $(<app/.nexvary-version) == "$PANEL_SOURCE" && -s app/vendor/autoload.php ]]
[[ ! -e app/.env && ! -e app/storage ]]
tar -C app -czf "$PANEL/source.tar.gz" .
echo "$counter $PANEL_SOURCE $digest" > "$PANEL/previous-sequence"
echo "PASS verified published source $PANEL_SOURCE"
