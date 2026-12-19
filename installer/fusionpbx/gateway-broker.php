<?php

declare(strict_types=1);

use Nexvary\ManagedFusionPbx\GatewayWriter;
use Nexvary\ManagedFusionPbx\InboundRouteWriter;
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
        $reached = static function (bool $present) use ($gateway): bool {
            for ($attempt = 0; $attempt < 25; $attempt++) {
                $raw = event_socket::api('sofia status gateway '.$gateway);
                if (is_string($raw) && (preg_match('/^State\s+/m', $raw) === 1) === $present) {
                    return true;
                }
                usleep(100000);
            }

            return false;
        };
        // Sofia removes a gateway asynchronously. Rescanning too soon can
        // keep the removed entry and discard the newly saved definition.
        if (!$reached(false)) {
            return false;
        }
        $rescanned = event_socket::api('sofia profile external rescan reloadxml');

        return is_string($rescanned) && str_contains($rescanned, '+OK scan complete') && $reached($expected);
    };
    $observe = static function (string $gateway): array {
        $raw = event_socket::api('sofia status gateway '.$gateway);
        $status = is_string($raw) && preg_match('/^State\s+([A-Z_]{2,20})\s*$/m', $raw, $state) ? $state[1] : 'MISSING';
        $reachable = is_string($raw) && preg_match('/^Status\s+(UP|DOWN)\s*$/m', $raw, $reachability) ? $reachability[1] : null;

        return ['state' => $status, 'reachability' => $reachable];
    };
    if (in_array($request['action'] ?? null, ['inbound-route', 'inbound-scope', 'inbound-extensions', 'outbound-route'], true)) {
        foreach ([
            'dialplans' => 'bf06d5d58a95903ddd814f663ab6659df647a6cdb8e9a14a2ede2a3fe7d7ec78',
            'destinations' => '5c0b6dc223e35502eef434ed4e3d78fdc488efa3137d597e17d85a75a1abef70',
            'extensions' => 'cfadfd4705253b73296799fe1d9148ddd3de91698ebe574005e3f55d66d4f957',
        ] as $app => $hash) {
            if (hash_file('sha256', $driver.'/app/'.$app.'/app_config.php') !== $hash) {
                throw new RuntimeException('The FusionPBX route schema is unqualified.');
            }
        }
        $dialplan = dirname($vendorDirectory).'/dialplan/dialplan.lua';
        if (hash_file('sha256', $dialplan) !== 'e54b789f02e6c457238e85c84f5c2894ee8f6392dd49c128c1c1f72e25937293') {
            throw new RuntimeException('The FusionPBX dialplan handler is unqualified.');
        }
        require __DIR__.'/InboundRouteWriter.php';
        foreach (['dialplan', 'destination'] as $resource) {
            foreach (['add', 'edit', 'delete'] as $operation) {
                $permissions->add($resource.'_'.$operation, 'temp');
            }
        }
        $reloadDialplan = static function (array $numbers, string $context): bool {
            $cache = new cache;
            $cache->delete('dialplan:'.$context);
            foreach ($numbers as $number) {
                $cache->delete('dialplan:public:'.$number);
                $cache->delete('dialplan:public:+'.$number);
            }
            event_socket::create();
            $result = event_socket::api('reloadxml');

            return is_string($result) && str_starts_with(trim($result), '+OK');
        };
        if (($request['action'] ?? null) === 'outbound-route' && ($request['settings']['enabled'] ?? false)) {
            if (!is_file(__DIR__.'/outbound.lua') || !is_file('/etc/nexvary/fusionpbx-outbound.conf')
                || !is_executable('/usr/bin/curl')
                || trim((string) event_socket::api('module_exists mod_xml_cdr')) !== 'true') {
                throw new RuntimeException('The outbound switch runtime is unavailable.');
            }
        }
        $result = (new InboundRouteWriter($database, $domains, '/var/lib/nexvary-cx-fusionpbx', $reloadDialplan))->apply($request);
    } else {
        $result = (new GatewayWriter($database, $domains, $key, $reload, '/var/lib/nexvary-cx-fusionpbx', $observe))->apply($request);
    }
    $response = ['ok' => true] + ($result ?? []);
} catch (Throwable) {
    $response = ['ok' => false];
}
while (ob_get_level() > $initialBuffer) {
    ob_end_clean();
}
fwrite(STDOUT, json_encode($response, JSON_THROW_ON_ERROR)."\n");
