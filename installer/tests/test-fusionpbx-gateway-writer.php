<?php

declare(strict_types=1);

use Nexvary\ManagedFusionPbx\GatewayWriter;
use Nexvary\ManagedFusionPbx\SofiaCredentialEnvelope;

if (PHP_SAPI !== 'cli' || getenv('CX_FUSION_GATEWAY_FIXTURE') !== 'isolated') {
    exit(64);
}
require dirname(__DIR__).'/fusionpbx/SofiaCredentialEnvelope.php';
require dirname(__DIR__).'/fusionpbx/GatewayWriter.php';
require '/var/www/fusionpbx/resources/require.php';
if ($config->get('database.0.name') !== 'fusionpbx_568_lab' || !is_file('/.dockerenv')) {
    exit(64);
}

function expectFixture(bool $value, string $failure): void
{
    if (!$value) {
        throw new RuntimeException($failure);
    }
}

$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$permissions = permissions::new();
foreach (['domain_add', 'gateway_add', 'gateway_edit', 'gateway_delete'] as $permission) {
    $permissions->add($permission, 'temp');
}
[$tenantA, $tenantB, $domainA, $domainB, $gateway] = array_map(static fn () => uuid(), range(1, 5));
$domains = ['domains' => [
    ['domain_uuid' => $domainA, 'domain_name' => $domainA.'.example.test', 'domain_enabled' => 'true'],
    ['domain_uuid' => $domainB, 'domain_name' => $domainB.'.example.test', 'domain_enabled' => 'true'],
]];
expectFixture(($database->save($domains)['code'] ?? null) === '200', 'Synthetic domains could not be created.');
$keypair = sodium_crypto_box_keypair();
$secret = bin2hex(random_bytes(24));
$state = sys_get_temp_dir().'/cx-gateway-fixture-'.bin2hex(random_bytes(10));
mkdir($state, 0700);
$failNext = false;
$runtime = static function () use (&$failNext): bool {
    $outcome = !$failNext;
    $failNext = false;

    return $outcome;
};
$writer = new GatewayWriter($database, [$tenantA => $domainA, $tenantB => $domainB], sodium_crypto_box_publickey($keypair), $runtime, $state);
$request = [
    'action' => 'upsert', 'tenant' => $tenantA, 'gateway' => $gateway,
    'settings' => ['name' => 'Scoped lab gateway', 'host' => '127.0.0.1', 'port' => 5097, 'transport' => 'udp',
        'enabled' => true, 'register' => true, 'username' => 'test-gateway', 'secret' => $secret],
];
$row = static fn () => $database->select(
    'select domain_uuid, gateway, enabled, password from v_gateways where gateway_uuid = :id',
    ['id' => $gateway], 'row'
);
$writer->apply($request);
$initial = $row();
expectFixture($initial['domain_uuid'] === $domainA && $initial['enabled'] === true
    && !str_contains($initial['password'], $secret)
    && hash_equals($secret, SofiaCredentialEnvelope::resolve($gateway, $initial['password'], $keypair)),
    'The persisted credential did not use the expected binding and encryption.');
foreach ([[$tenantB, $gateway, 'delete'], [$tenantB, $gateway, 'upsert'], [$tenantA, 'bad-id', 'delete']] as [$tenant, $id, $action]) {
    $denied = false;
    try {
        $writer->apply(array_replace($request, ['tenant' => $tenant, 'gateway' => $id, 'action' => $action]));
    } catch (RuntimeException) {
        $denied = true;
    }
    expectFixture($denied && $row() === $initial, 'A foreign or malformed gateway operation was not denied.');
}
$failNext = true;
$applied = false;
try {
    $replacement = $request;
    $replacement['settings']['secret'] = bin2hex(random_bytes(32));
    $writer->apply($replacement);
    $applied = true;
} catch (RuntimeException) {
    // The synthetic switch fails its first application, then accepts restoration.
}
expectFixture(!$applied && $row() === $initial && !file_exists($state.'/pending.json'), 'Gateway rollback did not restore the prior row.');
$writer->apply(array_replace($request, ['action' => 'delete']));
expectFixture(!$row(), 'Gateway deletion did not clear the row.');
try {
    SofiaCredentialEnvelope::resolve(uuid(), $initial['password'], $keypair);
    throw new LogicException('A copied protected credential was accepted under a different gateway.');
} catch (RuntimeException) {
    // The ciphertext is bound to the original gateway UUID.
}
echo "PASS: official FusionPBX writer persisted ciphertext, denied cross-domain writes, compensated an apply failure and removed the gateway.\n";
