#!/bin/bash
# Read-only verification after publication. Optional adb operations target an empty emulator only.
set -euo pipefail
umask 077
repo=nexvary/NEXVARY-CX-Cloud
release=https://github.com/$repo/releases/download
source_sha=5b641bced8551da07bb76abcb4d1468a9de0adbc
old=4305eace44272e1d033269950646edaa72a7fd45
pin=f03837c79e85d8383ed9b4b821093a875fbee645ca2df09c33375aaa51073299
cert=151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd
root=$(cd "$(dirname "$0")/.." && pwd)
temp=$(mktemp -d)
trap 'rm -rf -- "$temp"' EXIT
cd "$temp"
fetch() {
  curl --disable -fsSL --proto '=https' --proto-redir '=https' --max-time 240 --max-filesize "$3" -o "$2" "$release/$1"
}
server=cx-native-engineering-${source_sha:0:7}
phone=cx-android-engineering-19-${source_sha:0:7}
fetch "$server/release.manifest" release.manifest 4096
fetch "$server/release.sig" release.sig 16384
fetch cx-managed-3016b55/publisher.pem publisher.pem 16384
openssl pkey -pubin -in publisher.pem -outform DER -out key.der
echo "$pin  key.der" | sha256sum -c --strict
openssl dgst -sha256 -verify publisher.pem -signature release.sig release.manifest
fetch "$server/release.tar.gz" release.tar.gz 268435456
digest=$(sha256sum release.tar.gz | cut -d' ' -f1)
[[ "$digest" == 9a25ba7286666f7825a167e673724b0fdebc79525d6d1a938df024b50a8c5dbe ]]
fetch "$server/native-app-v1" native-app-v1 4096
echo "$source_sha" | cmp - native-app-v1
fetch "$server/SHA256SUMS.txt" SHA256SUMS.txt 4096
sha256sum release.tar.gz release.manifest release.sig native-app-v1 | cmp - SHA256SUMS.txt
printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=17\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
  "$pin" "$old" "$source_sha" "$digest" | cmp - release.manifest
tar -xOzf release.tar.gz nexvary-panel/app/.nexvary-version | grep -Fx "$source_sha"

# Run Update 15's shipped controller and reuse the isolated request stubs from its predecessor.
fetch cx-native-engineering-4305eac/release.tar.gz prior.tar.gz 268435456
echo '3b4a4d053f5cb10adb2b139749016a84406ebe659ee13adc4070eeccabf7e5da  prior.tar.gz' | sha256sum -c --strict
tar -xOzf prior.tar.gz nexvary-panel/app/.nexvary-version > .nexvary-version
grep -Fx "$old" .nexvary-version
tar -xOzf prior.tar.gz nexvary-panel/app/app/Http/Controllers/Server/OperationsController.php > OperationsController.php
curl --disable -fsS --max-time 30 "https://api.github.com/repos/$repo/releases?per_page=25" > releases.json
sed -n '/^          <?php$/,/^          PHP$/p' "$root/.github/workflows/verify-update15-discovery.yml" |
  sed -e '$d' -e 's/^          //' -e "s/cx-native-engineering-4305eac/$server/g" \
      -e "s/64ac074c291dcb09fb4428586deef76777258f90/$old/g" \
      -e 's/Update 15 on Development/Update 16 on Development/;s/Update 14.1 controller/Update 15 controller/' > check.php
grep -Fq "throw new RuntimeException('Discovery mismatch')" check.php
php check.php | grep -F 'PASS: exact published Update 15 controller chose Update 16'

fetch cx-android-engineering-18-4305eac/NEXVARY-CX-Internal-18.apk 18.apk 268435456
echo '14242ca00170d40c4379d9a62c5cfd295e7d818dbe8010cad168afe5d94cdcc6  18.apk' | sha256sum -c --strict
fetch "$phone/NEXVARY-CX-Internal-19.apk" 19.apk 268435456
: "${SIGNED_APK_SHA256:?Use the Build 19 digest from the verified central signing receipt}"
[[ "$SIGNED_APK_SHA256" =~ ^[a-f0-9]{64}$ ]]
echo "$SIGNED_APK_SHA256  19.apk" | sha256sum -c --strict
fetch "$phone/Android-SHA256SUMS.txt" Android-SHA256SUMS.txt 4096
echo "$SIGNED_APK_SHA256  NEXVARY-CX-Internal-19.apk" | cmp - Android-SHA256SUMS.txt
tools="${ANDROID_HOME:?}/build-tools/35.0.0"
package=com.nexvary.cx.internal
for build in 18 19; do
  "$tools/apksigner" verify --verbose --print-certs "$build.apk" > verified
  grep -Fx 'Number of signers: 1' verified
  grep -Fx "Signer #1 certificate SHA-256 digest: $cert" verified
  grep -Fx 'Verified using v2 scheme (APK Signature Scheme v2): true' verified
  grep -Fx 'Verified using v3 scheme (APK Signature Scheme v3): true' verified
  "$tools/aapt" dump badging "$build.apk" > badging
  grep -F "package: name='$package' versionCode='$build' versionName='1.0.$((build-3))'" badging
done
sha256sum release.tar.gz release.manifest release.sig 19.apk
if [[ ${1:-} == --emulator ]]; then
  [[ ${ANDROID_SERIAL:-} =~ ^emulator-[0-9]+$ ]]
  [[ $(adb shell getprop ro.kernel.qemu | tr -d '\r') == 1 ]] ||
    [[ $(adb shell getprop ro.boot.qemu | tr -d '\r') == 1 ]]
  adb shell cmd package list packages "$package" > existing
  test ! -s existing
  identity() {
    adb shell cmd package list packages -U "$package" | grep -F "package:$package uid:"
    adb shell dumpsys package "$package" | grep 'firstInstallTime='
    adb shell dumpsys package "$package" | grep -F "android.permission.POST_NOTIFICATIONS: granted=true" | cut -d, -f1
  }
  adb install 18.apk
  adb shell pm grant "$package" android.permission.POST_NOTIFICATIONS
  sleep 2
  identity > before
  adb install -r 19.apk
  identity > after
  cmp before after
  adb shell dumpsys package "$package" | grep -E 'versionCode=19( |$)'
fi
