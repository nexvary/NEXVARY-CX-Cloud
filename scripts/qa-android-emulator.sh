#!/usr/bin/env bash
# Source this script in a GitHub-hosted job before running connected Android tests.
set -euo pipefail
sdk_root="${ANDROID_SDK_ROOT:-${ANDROID_HOME:-/usr/local/lib/android/sdk}}"
sdkmanager="$sdk_root/cmdline-tools/latest/bin/sdkmanager"
if [[ ! -x "$sdkmanager" ]]; then
  sdkmanager="$(find "$sdk_root/cmdline-tools" -path '*/bin/sdkmanager' -print | sort -V | tail -1)"
fi
test -x "$sdkmanager"
expected_sdk="${CX_ANDROID_API:-35}"
[[ "$expected_sdk" =~ ^(29|3[0-6])$ ]]
system_image="system-images;android-$expected_sdk;google_apis;x86_64"
system_image_path="$sdk_root/${system_image//;//}"
ensure_sdk_space() {
  local required_kb="$1" available_kb
  available_kb="$(df -Pk "$sdk_root" | awk 'NR == 2 {print $4}')"
  [[ "$available_kb" =~ ^[0-9]+$ ]] && (( available_kb >= required_kb )) || {
    printf 'Insufficient free space under Android SDK root: %s KB available, %s KB required.\n' \
      "${available_kb:-unknown}" "$required_kb" >&2
    return 1
  }
}
sdk_payload_ready() {
  case "$1" in
    "$system_image") [[ -s "$2/system.img" && -s "$2/ramdisk.img" ]] ;;
    emulator) [[ -x "$2/emulator" ]] ;;
    platform-tools) [[ -x "$2/adb" ]] ;;
    *) return 1 ;;
  esac
}
install_sdk_package() {
  local package="$1" attempt log package_path package_dir installed installed_list
  package_path="${package//;//}"
  package_dir="$sdk_root/$package_path"
  for attempt in 1 2 3; do
    ensure_sdk_space 3000000 || return 1
    log="$(mktemp "${RUNNER_TEMP:-/tmp}/nexvary-sdkmanager.XXXXXX")"
    if "$sdkmanager" --sdk_root="$sdk_root" --install --channel=0 "$package" >"$log" 2>&1; then
      if installed_list="$("$sdkmanager" --sdk_root="$sdk_root" --list_installed 2>>"$log")"; then
        installed="$(printf '%s\n' "$installed_list" | tr -d '\r' | awk -F '|' -v wanted="$package" '{
          gsub(/^[[:space:]]+|[[:space:]]+$/, "", $1)
          if ($1 == wanted) found = wanted
        } END {if (found) print found}')"
        if [[ -n "$installed" ]] && [[ -s "$package_dir/package.xml" || -s "$package_dir/source.properties" ]] && sdk_payload_ready "$package" "$package_dir"; then
          rm -f "$log"
          return 0
        fi
        printf 'SDK package %s is absent from the inventory or has incomplete payload files.\n' "$package" >&2
      else
        printf 'sdkmanager --list_installed failed after installing %s.\n' "$package" >&2
      fi
    fi
    printf 'sdkmanager failed to install %s (attempt %s/3); retrying with a clean temporary download cache.\n' \
      "$package" "$attempt" >&2
    tail -n 40 "$log" >&2
    df -h "$sdk_root" >&2 || true
    if ! "$sdkmanager" --sdk_root="$sdk_root" --clear-cache >>"$log" 2>&1; then
      printf 'sdkmanager cache clear failed; removing only temporary and partial package data.\n' >&2
      tail -n 10 "$log" >&2
    fi
    rm -f "$log"
    # Only discard incomplete SDK download staging files on this ephemeral runner.
    if [[ ${RUNNER_ENVIRONMENT:-} == github-hosted && "$sdk_root" == /* && "$sdk_root" != / ]]; then
      rm -rf -- "$sdk_root/temp" "$sdk_root/.temp"
      if ! sdk_payload_ready "$package" "$package_dir"; then
        rm -rf -- "$package_dir"
      fi
    fi
    sleep "$attempt"
  done
  return 1
}
for package in emulator platform-tools "$system_image"; do
  install_sdk_package "$package"
done
test -x "$sdk_root/emulator/emulator"
test -x "$sdk_root/platform-tools/adb"
test -s "$system_image_path/package.xml" || test -s "$system_image_path/source.properties"
test -s "$system_image_path/system.img"
ensure_sdk_space 2000000
export ANDROID_USER_HOME="$RUNNER_TEMP/nexvary-android"
export ANDROID_EMULATOR_HOME="$ANDROID_USER_HOME"
export ANDROID_AVD_HOME="$ANDROID_USER_HOME/avd"
mkdir -p "$ANDROID_AVD_HOME"
"${sdkmanager%/*}/avdmanager" create avd --force --name nexvary-ci --package "$system_image" \
  --device pixel_2 --path "$ANDROID_AVD_HOME/nexvary-ci.avd" <<< no
export PATH="$sdk_root/platform-tools:$sdk_root/emulator:$PATH"
emulator -list-avds | grep -Fx nexvary-ci
export ANDROID_SERIAL=emulator-5554
emulator_log="$ANDROID_USER_HOME/emulator.log"
adb start-server
emulator -avd nexvary-ci -port 5554 -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect \
  >"$emulator_log" 2>&1 &
ANDROID_TEST_EMULATOR_PID=$!
trap 'kill "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null || true' EXIT

android_wait_until_ready() {
  local deadline=$((SECONDS + 180))
  local current_user
  while (( SECONDS < deadline )) && kill -0 "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null; do
    if [[ "$(timeout 5 adb -s "$ANDROID_SERIAL" get-state 2>/dev/null)" == device ]] &&
       [[ "$(timeout 5 adb -s "$ANDROID_SERIAL" shell getprop sys.boot_completed 2>/dev/null | tr -d '\r')" == 1 ]] &&
       timeout 5 adb -s "$ANDROID_SERIAL" shell cmd package list packages android 2>/dev/null |
         tr -d '\r' | grep -Fx 'package:android' >/dev/null; then
      current_user="$(timeout 5 adb -s "$ANDROID_SERIAL" shell am get-current-user 2>/dev/null | tr -d '\r')" || current_user=''
      if [[ "$current_user" =~ ^[0-9]+$ ]] &&
         [[ "$(timeout 5 adb -s "$ANDROID_SERIAL" shell am get-started-user-state "$current_user" 2>/dev/null | tr -d '\r')" == RUNNING_UNLOCKED ]]; then
        export ANDROID_TEST_USER="$current_user"
        return 0
      fi
    fi
    sleep 2
  done

  adb devices -l >&2
  tail -n 80 "$emulator_log" >&2
  return 1
}

android_wait_until_ready
android_sdk=$(adb -s "$ANDROID_SERIAL" shell getprop ro.build.version.sdk | tr -d '\r')
android_abi=$(adb -s "$ANDROID_SERIAL" shell getprop ro.product.cpu.abi | tr -d '\r')
printf 'Android test device %s is ready (API %s, ABI %s, unlocked user %s).\n' "$ANDROID_SERIAL" "$android_sdk" "$android_abi" "$ANDROID_TEST_USER"
[[ "$android_sdk" == "$expected_sdk" && "$android_abi" == x86_64 ]]
adb -s "$ANDROID_SERIAL" shell input keyevent 82
