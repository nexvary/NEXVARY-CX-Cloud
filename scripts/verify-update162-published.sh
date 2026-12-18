#!/bin/bash
# Read-only verification after publication. Optional adb operations target an empty emulator only.
set -euo pipefail
umask 077
repo=nexvary/NEXVARY-CX-Cloud
release=https://github.com/$repo/releases/download
source_sha=45ae1028a0de9f0b416a55a5d7ec2e1030b03e93
old=5ff84c8732b20c3f276549b11894d2800f8250b9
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
phone=cx-android-engineering-21-${source_sha:0:7}
fetch "$server/release.manifest" release.manifest 4096
fetch "$server/release.sig" release.sig 16384
fetch cx-managed-3016b55/publisher.pem publisher.pem 16384
openssl pkey -pubin -in publisher.pem -outform DER -out key.der
echo "$pin  key.der" | sha256sum -c --strict
openssl dgst -sha256 -verify publisher.pem -signature release.sig release.manifest
fetch "$server/release.tar.gz" release.tar.gz 268435456
digest=$(sha256sum release.tar.gz | cut -d' ' -f1)
[[ "$digest" == 77cec2e6c9042cfe293a6136ad0da0ad56e8c84305645a7cd0d2f7942d0f9857 ]]
fetch "$server/native-app-v1" native-app-v1 4096
echo "$source_sha" | cmp - native-app-v1
fetch "$server/SHA256SUMS.txt" SHA256SUMS.txt 4096
sha256sum release.tar.gz release.manifest release.sig native-app-v1 | cmp - SHA256SUMS.txt
printf 'schema=nexvary-update-v1\npublisher_key_sha256=%s\nsequence=19\nfrom_revision=%s\ntarget_revision=%s\narchive_sha256=%s\n' \
  "$pin" "$old" "$source_sha" "$digest" | cmp - release.manifest
tar -xOzf release.tar.gz nexvary-panel/app/.nexvary-version | grep -Fx "$source_sha"

# Run Update 16.1's shipped controller and reuse the isolated request stubs from its predecessor.
fetch cx-native-engineering-5ff84c8/release.tar.gz prior.tar.gz 268435456
echo '005a2212a8686a3e175b0e45afe4a3c2eeb4f2f87e0d4d14f9408bd5eb4a77dd  prior.tar.gz' | sha256sum -c --strict
tar -xOzf prior.tar.gz nexvary-panel/app/.nexvary-version > .nexvary-version
grep -Fx "$old" .nexvary-version
tar -xOzf prior.tar.gz nexvary-panel/app/app/Http/Controllers/Server/OperationsController.php > OperationsController.php
curl --disable -fsS --max-time 30 "https://api.github.com/repos/$repo/releases?per_page=25" > releases.json
sed -n '/^          <?php$/,/^          PHP$/p' "$root/.github/workflows/verify-update15-discovery.yml" |
  sed -e '$d' -e 's/^          //' -e "s/cx-native-engineering-4305eac/$server/g" \
      -e "s/64ac074c291dcb09fb4428586deef76777258f90/$old/g" \
      -e 's/Update 15 on Development/Update 16.2 on Development/;s/Update 14.1 controller/Update 16.1 controller/' > check.php
grep -Fq "throw new RuntimeException('Discovery mismatch')" check.php
php check.php | grep -F 'PASS: exact published Update 16.1 controller chose Update 16.2'

fetch cx-android-engineering-20-5ff84c8/NEXVARY-CX-Internal-20.apk 20.apk 268435456
echo '05f7d82a97a1ef18f439311d7b9692addb35ee00117efbe61b07b427065deee1  20.apk' | sha256sum -c --strict
fetch "$phone/NEXVARY-CX-Internal-21.apk" 21.apk 268435456
: "${SIGNED_APK_SHA256:?Use the Build 21 digest from the verified central signing receipt}"
[[ "$SIGNED_APK_SHA256" =~ ^[a-f0-9]{64}$ ]]
echo "$SIGNED_APK_SHA256  21.apk" | sha256sum -c --strict
fetch "$phone/Android-SHA256SUMS.txt" Android-SHA256SUMS.txt 4096
echo "$SIGNED_APK_SHA256  NEXVARY-CX-Internal-21.apk" | cmp - Android-SHA256SUMS.txt
tools="${ANDROID_HOME:?}/build-tools/35.0.0"
package=com.nexvary.cx.internal
for build in 20 21; do
  version=1.0.16.1
  if [[ $build == 21 ]]; then version=1.0.16.2; fi
  "$tools/apksigner" verify --verbose --print-certs "$build.apk" > verified
  grep -Fx 'Number of signers: 1' verified
  grep -Fx "Signer #1 certificate SHA-256 digest: $cert" verified
  grep -Fx 'Verified using v2 scheme (APK Signature Scheme v2): true' verified
  grep -Fx 'Verified using v3 scheme (APK Signature Scheme v3): true' verified
  "$tools/aapt" dump badging "$build.apk" > badging
  grep -F "package: name='$package' versionCode='$build' versionName='$version'" badging
done
sha256sum release.tar.gz release.manifest release.sig 21.apk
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
  adb install 20.apk
  adb shell pm grant "$package" android.permission.POST_NOTIFICATIONS
  sleep 2
  identity > before
  adb install -r 21.apk
  identity > after
  cmp before after
  adb shell dumpsys package "$package" | grep -E 'versionCode=21( |$)'
fi
