#!/usr/bin/env bash
# Read-only. No installation, reset, certificate replacement or device selection by default.
set -euo pipefail
apk=${1:?candidate apk}
pkg=com.nexvary.cx.internal
badging=$(aapt dump badging "$apk")
grep -Fq "package: name='$pkg' versionCode='26' versionName='1.0.18'" <<<"$badging"
echo 'Candidate identity OK'
aapt dump permissions "$apk"
cert() {
    apksigner verify --print-certs "$1" | awk '/^Signer #[0-9]+ certificate SHA-256 digest:/ {print $NF; n++} END {if(n!=1)exit 1}'
}
candidate=$(cert "$apk")
[[ $candidate =~ ^[0-9a-fA-F]{64}$ ]]
: "${AUTHORIZED_ADB_SERIAL:?supply the explicitly authorized lab device serial}"
device() { adb -s "$AUTHORIZED_ADB_SERIAL" "$@" | tr -d '\r'; }
[[ $(device get-serialno) == "$AUTHORIZED_ADB_SERIAL" ]]
sdk=$(device shell getprop ro.build.version.sdk)
min=$(sed -n "s/^sdkVersion:'\([0-9]*\)'.*/\1/p" <<<"$badging")
[[ $min =~ ^[0-9]+$ && $sdk =~ ^[0-9]+$ && $sdk -ge $min ]]
echo "Android API $sdk"
installed=$(device shell pm path "$pkg" | sed -n 's/^package:\(\/data\/app\/.*\/base.apk\)$/\1/p')
[[ -n $installed && $installed != *$'\n'* ]]
tmp=$(mktemp -d)
trap 'rm -f "$tmp/installed.apk"; rmdir "$tmp"' EXIT
device pull "$installed" "$tmp/installed.apk" >/dev/null
old=$(aapt dump badging "$tmp/installed.apk")
grep -Fq "package: name='$pkg' versionCode='25'" <<<"$old"
[[ $(cert "$tmp/installed.apk") == "$candidate" ]]
available=$(device shell df -k /data | awk 'END {print $4}')
[[ $available =~ ^[0-9]+$ && $((available*1024)) -gt $(($(wc -c <"$apk")*3)) ]]
device shell dumpsys package "$pkg" | grep -E 'android.permission.[A-Z_]+: granted='
echo "PASS matching signer $candidate and upgrade metadata. Review permission grants before separate field authorization."
