<?php

declare(strict_types=1);

use Nexvary\ManagedFusionPbx\GatewayWriter;
use Nexvary\ManagedFusionPbx\SofiaCredentialEnvelope;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__.'/SofiaCredentialEnvelope.php';
require __DIR__.'/GatewayWriter.php';

umask(0077);
ini_set('display_errors', '0');
ini_set('log_errors', '0');
stream_set_timeout(STDIN, 2);
$line = fgets(STDIN, 8192);
$initialBuffer = ob_get_level();
ob_start();

try {
    if (!$line || !str_ends_with($line, "\n")) {
        throw new RuntimeException('Invalid gateway request.');
    }
    $request = json_decode($line, true, 12, JSON_THROW_ON_ERROR);
    $driver = '/var/www/fusionpbx';
    if (hash_file('sha256', $driver.'/app/gateways/app_config.php') !== '340b730886925e2a102e7e0d166c17c76afb008a545abcdef36aa0f4c525706c') {
        throw new RuntimeException('The FusionPBX gateway schema is unqualified.');
    }
    $map = '/etc/nexvary/fusionpbx-domains.json';
    $status = @lstat($map);
    if (!$status || $status['uid'] !== 0 || ($status['mode'] & 0170022) !== 0100000 || $status['size'] > 65536) {
        throw new RuntimeException('The FusionPBX domain map is unavailable.');
    }
    $domains = json_decode(file_get_contents($map), true, 4, JSON_THROW_ON_ERROR);
    if (!is_array($domains) || count($domains) !== count(array_unique($domains))) {
        throw new RuntimeException('An upstream domain may only map to one CX organization.');
    }
    $key = SofiaCredentialEnvelope::key('/etc/nexvary/fusionpbx-sofia.pub', SODIUM_CRYPTO_BOX_PUBLICKEYBYTES);
    $vendorDirectory = '/usr/share/freeswitch/scripts/app/xml_handler/resources/scripts/configuration';
    if (hash_file('sha256', $vendorDirectory.'/sofia.vendor.lua') !== '55c4957cecada90801d0fdc020f1ea76889ff159f8df5951f4e91b0a18b02bde'
        || hash_file('sha256', $vendorDirectory.'/sofia.conf.lua') !== hash_file('sha256', __DIR__.'/sofia.conf.lua')) {
        throw new RuntimeException('The Sofia credential resolver is unavailable.');
    }

    chdir($driver);
    require $driver.'/resources/require.php';
    $_SESSION = [];
    $permissions = permissions::new();
    foreach (['gateway_add', 'gateway_edit', 'gateway_delete'] as $permission) {
        $permissions->add($permission, 'temp');
    }
    $reload = static function (string $gateway, bool $expected): bool {
        $cache = new cache;
        $cache->delete(gethostname().':configuration:sofia.conf');
        event_socket::create();
        $removed = event_socket::api('sofia profile external killgw '.$gateway);
        if (!is_string($removed) || (!str_starts_with(trim($removed), '+OK') && trim($removed) !== '-ERR no such gateway.')) {
            return false;
        }
        $rescanned = event_socket::api('sofia profile external rescan reloadxml');
        if (!is_string($rescanned) || !str_contains($rescanned, '+OK scan complete')) {
            return false;
        }
        $raw = event_socket::api('sofia status gateway '.$gateway);

        return is_string($raw) && (preg_match('/^State\s+/m', $raw) === 1) === $expected;
    };
    $observe = static function (string $gateway): array {
        $raw = event_socket::api('sofia status gateway '.$gateway);
        $status = is_string($raw) && preg_match('/^State\s+([A-Z_]{2,20})\s*$/m', $raw, $state) ? $state[1] : 'MISSING';
        $reachable = is_string($raw) && preg_match('/^Status\s+(UP|DOWN)\s*$/m', $raw, $reachability) ? $reachability[1] : null;

        return ['state' => $status, 'reachability' => $reachable];
    };
    $result = (new GatewayWriter($database, $domains, $key, $reload, '/var/lib/nexvary-cx-fusionpbx', $observe))->apply($request);
    $response = ['ok' => true] + ($result ?? []);
} catch (Throwable) {
    $response = ['ok' => false];
}
while (ob_get_level() > $initialBuffer) {
    ob_end_clean();
}
fwrite(STDOUT, json_encode($response, JSON_THROW_ON_ERROR)."\n");
