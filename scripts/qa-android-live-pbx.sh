#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
scope="${1:-extensions}"
case "$scope" in
  extensions) test_class=LiveExtensionTest ;;
  trunks) test_class=LiveGatewayTest ;;
  *) printf 'Unexpected live Android test scope: %s\n' "$scope" >&2; exit 2 ;;
esac
source scripts/qa-android-emulator.sh

compose=(docker compose --env-file deploy/.env)
tls_fixture="$(mktemp -d "$RUNNER_TEMP/nexvary-android-tls.XXXXXX")"
trap 'docker rm -f nexvary-android-tls >/dev/null 2>&1 || true; kill "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null || true; wait "$ANDROID_TEST_EMULATOR_PID" 2>/dev/null || true; rm -rf "$tls_fixture"' EXIT
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=localhost -addext 'subjectAltName=DNS:localhost' \
  -keyout "$tls_fixture/key.pem" -out "$tls_fixture/cert.pem" 2>/dev/null
cat > "$tls_fixture/proxy.conf" <<CONF
server {
  listen 127.0.0.1:8443 ssl;
  ssl_certificate /fixture/cert.pem;
  ssl_certificate_key /fixture/key.pem;
  location /api/mobile/v1/ {
    proxy_pass http://127.0.0.1:${HTTP_PORT:-8080};
    proxy_set_header Host $DOMAIN;
    proxy_set_header X-Forwarded-Proto https;
    access_log off;
  }
}
CONF
docker run --rm -d --network host --name nexvary-android-tls \
  -v "$tls_fixture:/fixture:ro" -v "$tls_fixture/proxy.conf:/etc/nginx/conf.d/default.conf:ro" nginx:1.27-alpine >/dev/null
adb reverse tcp:8443 tcp:8443
curl --silent --show-error --cacert "$tls_fixture/cert.pem" --retry 6 --retry-connrefused https://localhost:8443/api/mobile/v1/status >/dev/null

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
    'password' => Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(24))), 'mfa_enabled' => true,
]);
$actor->assignRole(Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
auth()->setUser($actor);
$token = $actor->createToken('ci-device-pair', ['mobile.pair', "mobile.pair.{$scope}"], now()->addMinutes(12));
if ($scope === 'extensions') {
    $oldPassword = bin2hex(random_bytes(16));
    $app->make(App\Services\PBX\ExtensionService::class)->create(['number' => '7766', 'sip_password' => $oldPassword]);
    echo $token->plainTextToken, ' ', $oldPassword;

    return;
}

$other = App\Models\Tenant::where('slug', 'ci-tenant-b')->firstOrFail();
$settings = [
    'auth_mode' => 'ip_acl', 'sip_host' => '127.0.0.1', 'sip_port' => 5098,
    'transport' => 'udp', 'register' => false, 'enabled' => false,
];
App\Models\Trunk::create($settings + ['tenant_id' => $tenant->id, 'name' => 'Android lab gateway']);
$foreign = App\Models\Trunk::create($settings + ['tenant_id' => $other->id, 'name' => 'Other tenant gateway']);
echo $token->plainTextToken, ' ', $foreign->id;
PHP
)"
read -r pairing fixture_value <<< "$bootstrap"
test -n "$pairing" && test -n "$fixture_value"
printf '::add-mask::%s\n' "$pairing"
if [[ "$scope" == extensions ]]; then
  old_password="$fixture_value"
  replacement="$(openssl rand -hex 16)"
  printf '::add-mask::%s\n' "$old_password" "$replacement"
  fixture_arg="-Pandroid.testInstrumentationRunnerArguments.pbxReplacement=$replacement"
else
  fixture_arg="-Pandroid.testInstrumentationRunnerArguments.pbxForeignGateway=$fixture_value"
fi
pairing_payload="$(printf '%s' "$pairing" | base64 -w0)"
printf '::add-mask::%s\n' "$pairing_payload"
certificate="$(openssl x509 -in "$tls_fixture/cert.pem" -outform DER | base64 -w0)"
(
  cd android
  java -classpath gradle/wrapper/gradle-wrapper.jar org.gradle.wrapper.GradleWrapperMain \
    :app:connectedDebugAndroidTest --no-daemon \
    "-Pandroid.testInstrumentationRunnerArguments.class=com.nexvary.cx.$test_class" \
    -Pandroid.testInstrumentationRunnerArguments.pbxUrl=https://localhost:8443/ \
    "-Pandroid.testInstrumentationRunnerArguments.pbxCertificate=$certificate" \
    "-Pandroid.testInstrumentationRunnerArguments.pbxPairingToken=$pairing_payload" \
    "$fixture_arg"
)
if [[ "$scope" == trunks ]]; then
  echo "PASS: live Android gateway lifecycle and cross-tenant authorization"
  exit 0
fi

for scenario in register_ext register_expect_403; do
  sed 's/ci-tenant-a\.pbx\.test/ci-android-device.pbx/g' "/tmp/$scenario.xml" > "$tls_fixture/$scenario.xml"
done
sipp "${SIP_TEST_IP}:5060" -i "$SIP_TEST_IP" -bind_local -sf "$tls_fixture/register_expect_403.xml" -s 7766 -ap "$old_password" -m 1 -t u1 -timeout 15 >/dev/null
sipp "${SIP_TEST_IP}:5060" -i "$SIP_TEST_IP" -bind_local -sf "$tls_fixture/register_ext.xml" -s 7766 -ap "$replacement" -m 1 -t u1 -timeout 15 >/dev/null
echo "PASS: live Android pairing, extension controls and replacement SIP credential"
