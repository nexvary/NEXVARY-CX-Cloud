#!/usr/bin/env bash
# Source this script in a GitHub-hosted job before running connected Android tests.
set -euo pipefail
sdk_root="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-/usr/local/lib/android/sdk}}"
sdkmanager="$sdk_root/cmdline-tools/latest/bin/sdkmanager"
if [[ ! -x "$sdkmanager" ]]; then
  sdkmanager="$(find "$sdk_root/cmdline-tools" -path '*/bin/sdkmanager' -print | sort -V | tail -1)"
fi
test -x "$sdkmanager"
system_image='system-images;android-35;google_apis;x86_64'
"$sdkmanager" --sdk_root="$sdk_root" emulator platform-tools "$system_image"
export ANDROID_USER_HOME="$RUNNER_TEMP/nexvary-android"
export ANDROID_EMULATOR_HOME="$ANDROID_USER_HOME"
export ANDROID_AVD_HOME="$ANDROID_USER_HOME/avd"
mkdir -p "$ANDROID_AVD_HOME"
"${sdkmanager%/*}/avdmanager" create avd --force --name nexvary-ci --package "$system_image" \
  --device pixel_2 --path "$ANDROID_AVD_HOME/nexvary-ci.avd" <<< no
export PATH="$sdk_root/platform-tools:$sdk_root/emulator:$PATH"
emulator -list-avds | grep -Fx nexvary-ci
emulator -avd nexvary-ci -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect &
ANDROID_TEST_EMULATOR_PID=$!
trap 'kill "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null || true' EXIT
timeout 180 adb wait-for-device
timeout 180 bash -c 'until [[ "$(adb shell getprop sys.boot_completed | tr -d "\r")" == 1 ]]; do sleep 2; done'
adb shell input keyevent 82
