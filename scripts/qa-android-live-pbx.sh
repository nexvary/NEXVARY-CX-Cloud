#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
scope="${1:-extensions}"
case "$scope" in
  extensions) test_class=LiveExtensionTest ;;
  trunks) test_class=LiveGatewayTest ;;
  ring-groups) test_class=LiveRingGroupsTest ;;
  ivr) test_class=LiveIvrTest ;;
  sip-profiles) test_class=LiveSipProfilesTest ;;
  sessions|devices|auth) test_class=LiveAuthenticationTest ;;
  *) printf 'Unexpected live Android test scope: %s\n' "$scope" >&2; exit 2 ;;
esac
source scripts/qa-android-emulator.sh

compose=(docker compose --env-file deploy/.env)
tls_fixture="$(mktemp -d "$RUNNER_TEMP/nexvary-android-tls.XXXXXX")"
cleanup_live_android() {
  if declare -F cleanup_calls >/dev/null; then
    cleanup_calls
  fi
  docker rm -f nexvary-android-tls >/dev/null 2>&1 || true
  kill "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null || true
  wait "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null || true
  rm -rf "$tls_fixture"
}
trap cleanup_live_android EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=localhost -addext 'subjectAltName=DNS:localhost' \
  -keyout "$tls_fixture/key.pem" -out "$tls_fixture/cert.pem" 2>/dev/null
proxy_host=${DOMAIN:?Missing isolated proxy domain}
proxy_path=/api/mobile/v1/
forwarded_host=''
if [[ "$test_class" == LiveAuthenticationTest ]]; then
  proxy_path=/
  forwarded_host='proxy_set_header X-Forwarded-Host $http_host;'
fi
cat > "$tls_fixture/proxy.conf" <<CONF
server {
  listen 127.0.0.1:8443 ssl;
  ssl_certificate /fixture/cert.pem;
  ssl_certificate_key /fixture/key.pem;
  location $proxy_path {
    proxy_pass http://127.0.0.1:${HTTP_PORT:-8080};
    proxy_set_header Host $proxy_host;
    $forwarded_host
    proxy_set_header X-Forwarded-Proto https;
    access_log off;
  }
}
CONF
docker run --rm -d --network host --name nexvary-android-tls \
  -v "$tls_fixture:/fixture:ro" -v "$tls_fixture/proxy.conf:/etc/nginx/conf.d/default.conf:ro" nginx:1.27-alpine >/dev/null
adb -s "$ANDROID_SERIAL" reverse tcp:8443 tcp:8443
curl --silent --show-error --cacert "$tls_fixture/cert.pem" --retry 6 --retry-connrefused https://localhost:8443/api/mobile/v1/status >/dev/null

if [[ "$test_class" == LiveAuthenticationTest ]]; then
  adb -s "$ANDROID_SERIAL" install -r -t android/app/build/outputs/apk/debug/app-debug.apk
  adb -s "$ANDROID_SERIAL" install -r -t android/app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk
  adb -s "$ANDROID_SERIAL" shell pm clear com.nexvary.cx >/dev/null
  adb -s "$ANDROID_SERIAL" shell pm grant --user "$ANDROID_TEST_USER" com.nexvary.cx android.permission.CAMERA
  QA_AUTH_ANDROID_CERT="$(openssl x509 -in "$tls_fixture/cert.pem" -outform DER | base64 -w0)" \
    node scripts/qa-live-auth.mjs "$scope"
  exit
fi

if [[ "$scope" == ring-groups ]]; then
  bootstrap=$("${compose[@]}" exec -T app php /dev/stdin setup < scripts/qa-live-android-ring-groups.php)
elif [[ "$scope" == ivr ]]; then
  QA_IVR_SIP_PASS_A=$(openssl rand -hex 16)
  QA_IVR_SIP_PASS_B=$(openssl rand -hex 16)
  printf '::add-mask::%s\n' "$QA_IVR_SIP_PASS_A" "$QA_IVR_SIP_PASS_B"
  export QA_IVR_SIP_PASS_A QA_IVR_SIP_PASS_B
  bootstrap=$("${compose[@]}" exec -T -e QA_IVR_SIP_PASS_A -e QA_IVR_SIP_PASS_B app php /dev/stdin setup < scripts/qa-live-android-ivr.php)
elif [[ "$scope" == sip-profiles ]]; then
  QA_PROFILE_SIP_PASS_A=$(openssl rand -hex 16)
  QA_PROFILE_SIP_PASS_B=$(openssl rand -hex 16)
  printf '::add-mask::%s\n' "$QA_PROFILE_SIP_PASS_A" "$QA_PROFILE_SIP_PASS_B"
  export QA_PROFILE_SIP_PASS_A QA_PROFILE_SIP_PASS_B
  bootstrap=$("${compose[@]}" exec -T -e QA_PROFILE_SIP_PASS_A -e QA_PROFILE_SIP_PASS_B app php /dev/stdin setup < scripts/qa-live-android-sip-profiles.php)
else
  bootstrap="$( "${compose[@]}" exec -T -e "NX_ANDROID_LIVE_SCOPE=$scope" app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
abort_unless(app()->environment('ci'), 403);
$scope = getenv('NX_ANDROID_LIVE_SCOPE');
$slug = $scope === 'extensions' ? 'ci-android-device' : 'ci-android-gateway';
$tenant = App\Models\Tenant::create(['name' => 'Android test', 'slug' => $slug, 'status' => 'active']);
$actor = App\Models\User::create([
    'tenant_id' => $tenant->id, 'name' => 'Android test', 'email' => "{$slug}@example.invalid",
    'password' => Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(24))),
    'mfa_enabled' => true, 'active' => true,
]);
$actor->assignRole(Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
auth()->setUser($actor);
$token = $actor->createToken('ci-device-pair', ['mobile.pair', "mobile.pair.{$scope}"], now()->addMinutes(12));
if ($scope === 'extensions') {
    $oldPassword = bin2hex(random_bytes(16));
    $app->make(App\Services\PBX\ExtensionService::class)->create(['number' => '7766', 'sip_password' => $oldPassword]);
    $app->make(App\Services\PBX\ExtensionService::class)->create(['number' => '7767', 'sip_password' => $oldPassword]);
    printf("\nNX_ANDROID_FIXTURE %s %s\n", $token->plainTextToken, $oldPassword);

    return;
}

$other = App\Models\Tenant::where('slug', 'ci-tenant-b')->firstOrFail();
$settings = [
    'auth_mode' => 'ip_acl', 'sip_host' => '127.0.0.1', 'sip_port' => 5098,
    'transport' => 'udp', 'register' => false, 'enabled' => false,
];
App\Models\Trunk::create($settings + ['tenant_id' => $tenant->id, 'name' => 'Android lab gateway']);
$foreign = App\Models\Trunk::create($settings + ['tenant_id' => $other->id, 'name' => 'Other tenant gateway']);
printf("\nNX_ANDROID_FIXTURE %s %s\n", $token->plainTextToken, $foreign->id);
PHP
)"
fi
fixture_record="$(printf '%s\n' "$bootstrap" | tr -d '\r' | sed -n 's/^NX_ANDROID_FIXTURE //p')"
if [[ ! "$fixture_record" =~ ^([0-9]+\|[[:alnum:]]+)[[:space:]]([[:alnum:]|.-]+)$ ]]; then
  echo 'The live Android fixture did not return a pairing token and scenario value.' >&2
  exit 1
fi
pairing="${BASH_REMATCH[1]}"
fixture_value="${BASH_REMATCH[2]}"
unset bootstrap fixture_record
printf '::add-mask::%s\n' "$pairing"
if [[ "$scope" == extensions ]]; then
  [[ "$fixture_value" =~ ^[[:xdigit:]]{32}$ ]]
  old_password="$fixture_value"
  replacement="$(openssl rand -hex 16)"
  printf '::add-mask::%s\n' "$old_password" "$replacement"
  fixture_key=pbxReplacement
  fixture_arg="$replacement"
elif [[ "$scope" == trunks ]]; then
  [[ "$fixture_value" =~ ^[[:xdigit:]]{8}-[[:xdigit:]]{4}-[[:xdigit:]]{4}-[[:xdigit:]]{4}-[[:xdigit:]]{12}$ ]]
  fixture_key=pbxForeignGateway
  fixture_arg="$fixture_value"
else
  [[ "$fixture_value" =~ ^[0-9]+\|[[:alnum:]]+$ ]]
  printf '::add-mask::%s\n' "$fixture_value"
  fixture_key=pbxSecondPairingToken
  fixture_arg="$(printf '%s' "$fixture_value" | base64 -w0)"
  printf '::add-mask::%s\n' "$fixture_arg"
fi
pairing_payload="$(printf '%s' "$pairing" | base64 -w0)"
printf '::add-mask::%s\n' "$pairing_payload"
certificate="$(openssl x509 -in "$tls_fixture/cert.pem" -outform DER | base64 -w0)"
android_results="android/app/build/outputs/androidTest-results/live-$scope"
mkdir -p "$android_results"
cp "$emulator_log" "$android_results/emulator.log"

# CI has already assembled these APKs. Target the verified device directly so
# DDMLib's emulator console discovery cannot filter it out before execution.
adb -s "$ANDROID_SERIAL" install -r -t android/app/build/outputs/apk/debug/app-debug.apk
adb -s "$ANDROID_SERIAL" install -r -t android/app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk
adb -s "$ANDROID_SERIAL" shell am instrument --user "$ANDROID_TEST_USER" -w -r \
  -e class "com.nexvary.cx.$test_class" \
  -e pbxUrl https://localhost:8443/ \
  -e pbxCertificate "$certificate" \
  -e pbxPairingToken "$pairing_payload" \
  -e "$fixture_key" "$fixture_arg" \
  com.nexvary.cx.test/androidx.test.runner.AndroidJUnitRunner \
  | tr -d '\r' | awk '/^INSTRUMENTATION_STATUS: test=[a-zA-Z0-9_]+$/ ||
    /^INSTRUMENTATION_(STATUS_)?CODE: -?[0-9]+$/ || /^OK \([0-9]+ tests?\)$/ ||
    /^FAILURES!!!$/ {print}' | tee "$android_results/instrumentation.txt"

# am can return zero even when the runner fails or executes no tests.
if ! grep -Eq '^INSTRUMENTATION_CODE: -1$' "$android_results/instrumentation.txt" ||
   ! grep -Eq '^OK \(1 test\)$' "$android_results/instrumentation.txt" ||
   grep -Eq '^(FAILURES!!!|INSTRUMENTATION_STATUS_CODE: -)' "$android_results/instrumentation.txt"; then
  echo 'The Android instrumentation runner did not report a successful nonempty suite.' >&2
  exit 1
fi
if [[ "$scope" == trunks ]]; then
  echo "PASS: live Android gateway lifecycle and cross-tenant authorization"
  exit 0
fi
if [[ "$scope" == ring-groups ]]; then
  credential_file="$RUNNER_TEMP/nexvary-ring-groups-sip-credential"
  if ! IFS= read -r QA_RING_SIP_PASS_A_1001 < "$credential_file" ||
     [[ ! "$QA_RING_SIP_PASS_A_1001" =~ ^[[:xdigit:]]{32}$ ]]; then
    echo 'Missing current credential for the synthetic extension rotated by the lifecycle test.' >&2
    exit 1
  fi
  rm -f -- "$credential_file"
  export QA_RING_SIP_PASS_A_1001
  bash scripts/qa-live-android-ring-groups.sh
  exit 0
fi
if [[ "$scope" == ivr ]]; then
  CI_SIP_PASS_A="$QA_IVR_SIP_PASS_A" CI_SIP_PASS_B="$QA_IVR_SIP_PASS_B" bash scripts/qa-live-android-ivr.sh
  exit 0
fi
if [[ "$scope" == sip-profiles ]]; then
  CI_SIP_PASS_A="$QA_PROFILE_SIP_PASS_A" CI_SIP_PASS_B="$QA_PROFILE_SIP_PASS_B" bash scripts/qa-live-android-sip-profiles.sh
  exit 0
fi

for scenario in register_ext register_expect_403; do
  sed 's/ci-tenant-a\.pbx\.test/ci-android-device.pbx/g' "/tmp/$scenario.xml" > "$tls_fixture/$scenario.xml"
done
sipp "${SIP_TEST_IP}:5060" -i "$SIP_TEST_IP" -bind_local -sf "$tls_fixture/register_expect_403.xml" -s 7766 -ap "$old_password" -m 1 -t u1 -timeout 15 >/dev/null
sipp "${SIP_TEST_IP}:5060" -i "$SIP_TEST_IP" -bind_local -sf "$tls_fixture/register_ext.xml" -s 7766 -ap "$replacement" -m 1 -t u1 -timeout 15 >/dev/null

CI_SIP_PASS_A="$old_password"
QA_SIP_REGISTER_SCENARIO="$tls_fixture/register_ext.xml"
source scripts/qa-sip-call-fixture.sh
endpoint a 7767 5337 6920 550
domain=ci-android-device.pbx
result=$(fs "originate {originate_timeout=6,absolute_codec_string=PCMU,domain_name=$domain}user/7766@$domain &echo()")
[[ "$result" =~ ^\+OK[[:space:]]+([0-9a-f-]{36}) ]]
call_uuid=${BASH_REMATCH[1]}
channels+=("$call_uuid")
[[ $(fs "uuid_getvar $call_uuid channel_name") == *"/7767@"* ]]
read -r before_in before_out <<< "$(rtp "$call_uuid")"
sleep 1
read -r after_in after_out <<< "$(rtp "$call_uuid")"
(( after_in > before_in && after_out > before_out ))
printf 'Android-configured forward UUID %s reached 7767 with RTP %d/%d.\n' \
  "$call_uuid" "$((after_in-before_in))" "$((after_out-before_out))"
[[ $(fs "uuid_kill $call_uuid NORMAL_CLEARING") == +OK* ]]
wait "${pids[-1]}"
echo "PASS: live Android pairing, extension controls, replacement SIP credential and forward with bidirectional RTP"
