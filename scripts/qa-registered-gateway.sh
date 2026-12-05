#!/usr/bin/env bash
set -euo pipefail
export QA_GATEWAY_TEST_DIR
QA_GATEWAY_TEST_DIR="$(mktemp -d)"
export QA_GATEWAY_PASSWORD QA_GATEWAY_ROTATED_PASSWORD
QA_GATEWAY_PASSWORD="$(openssl rand -hex 16)"
QA_GATEWAY_ROTATED_PASSWORD="$(openssl rand -hex 16)"
printf '::add-mask::%s\n' "$QA_GATEWAY_PASSWORD" "$QA_GATEWAY_ROTATED_PASSWORD"
python3 scripts/qa-sip-registrar.py &
registrar=$!
trap 'kill "$registrar" 2>/dev/null || true; rm -rf "$QA_GATEWAY_TEST_DIR"' EXIT
for attempt in {1..30}; do
  [[ ! -f "$QA_GATEWAY_TEST_DIR/ready" ]] || break
  kill -0 "$registrar"
  sleep 0.2
done
test -f "$QA_GATEWAY_TEST_DIR/ready"

docker compose --env-file deploy/.env exec -T -e QA_GATEWAY_PASSWORD -e QA_GATEWAY_ROTATED_PASSWORD app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
abort_unless(app()->environment('ci'), 403);
$tenant = App\Models\Tenant::where('slug', 'ci-tenant-a')->firstOrFail();
auth()->setUser(new App\Models\User(['tenant_id' => $tenant->id]));
$trunk = App\Models\Trunk::create([
    'tenant_id' => $tenant->id, 'name' => 'Digest integration gateway',
    'auth_mode' => 'credential', 'sip_host' => '127.0.0.1', 'sip_port' => 5097,
    'realm' => 'nexvary-ci', 'username' => 'nexvary-gateway',
    'transport' => 'udp', 'register' => true, 'enabled' => false,
]);
$lifecycle = $app->make(App\Services\PBX\TrunkLifecycleService::class);
$pbx = $app->make(App\Services\PBX\FreeSwitchService::class);
$writer = $app->make(App\Services\PBX\FusionPbxConfigService::class);
$name = "nexvary-{$trunk->id}";
$awaitState = function (string $expected) use ($pbx, $name): void {
    for ($i = 0; $i < 40; $i++) {
        if (preg_match('/^State\s+(?:' . $expected . ')\s*$/m', $pbx->api("sofia status gateway {$name}") ?: '')) {
            return;
        }
        usleep(500000);
    }
    throw new RuntimeException('Sofia did not reach the expected registration state.');
};
try {
    $lifecycle->update($trunk, ['enabled' => true], getenv('QA_GATEWAY_PASSWORD'));
    $awaitState('REGED');
    if (!$lifecycle->update($trunk, ['enabled' => false], allowOfflineDisable: true)
        || $writer->snapshotTrunkConfig($trunk) !== null) {
        throw new RuntimeException('The registered gateway did not disable cleanly.');
    }
    $lifecycle->update($trunk, ['enabled' => true]);
    $awaitState('REGED');
    echo "Sofia re-registered after activation with the saved credential.\n";

    $lifecycle->update($trunk, ['enabled' => false], allowOfflineDisable: true);
    $lifecycle->update($trunk, ['enabled' => true]);
    $awaitState('FAIL_WAIT|FAILED|TIMEOUT');
    echo "Sofia reported failed registration after the registrar rotated its credential.\n";

    $replacement = getenv('QA_GATEWAY_ROTATED_PASSWORD');
    $lifecycle->update($trunk, ['enabled' => true], $replacement);
    $awaitState('REGED');
    $stored = $trunk->fresh();
    if ($stored->sip_secret !== $replacement || $stored->getRawOriginal('sip_secret') === $replacement) {
        throw new RuntimeException('The gateway did not retain the encrypted replacement credential.');
    }
    echo "Sofia registered after applying the encrypted replacement credential.\n";
} finally {
    $pbx->api("sofia profile external killgw {$name}");
    $writer->deleteTrunkConfig($trunk);
    $trunk->delete();
}
PHP
test "$(cat "$QA_GATEWAY_TEST_DIR/accepted")" -ge 3
test "$(cat "$QA_GATEWAY_TEST_DIR/rejected")" -ge 1
echo 'PASS: credential reuse, rejected registration and recovery after credential rotation.'
