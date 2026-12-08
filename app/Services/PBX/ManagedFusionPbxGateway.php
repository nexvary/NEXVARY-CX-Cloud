<?php

namespace App\Services\PBX;

use App\Models\Trunk;

final class ManagedFusionPbxGateway
{
    private const SOCKET = '/run/nexvary-cx-fusionpbx/gateway.sock';

    public static function available(): bool
    {
        return PbxMode::fusionPbx() && file_exists(self::SOCKET);
    }

    public static function runtimeName(Trunk $trunk): string
    {
        return PbxMode::fusionPbx() ? $trunk->id : 'nexvary-'.$trunk->id;
    }

    public function publish(Trunk $trunk): void
    {
        $this->request($trunk, 'upsert', [
            'name' => $trunk->name, 'host' => $trunk->sip_host, 'port' => $trunk->sip_port ?? 5060,
            'transport' => $trunk->transport ?? 'udp', 'username' => $trunk->username ?? '',
            'realm' => $trunk->realm ?? '', 'proxy' => $trunk->proxy ?? '',
            'enabled' => (bool) $trunk->enabled, 'register' => $trunk->auth_mode === 'credential' && $trunk->register,
            'secret' => $trunk->auth_mode === 'credential' ? ($trunk->sip_secret ?? '') : '',
            'callerIdInFrom' => (bool) $trunk->caller_id_in_from,
        ]);
    }

    public function remove(Trunk $trunk): void
    {
        $this->request($trunk, 'delete');
    }

    public function refresh(Trunk $trunk): void
    {
        $this->request($trunk, 'refresh');
    }

    private function request(Trunk $trunk, string $action, #[\SensitiveParameter] array $settings = []): void
    {
        abort_unless(self::available() && $trunk->tenant_id !== null, 503, 'Managed FusionPBX gateway service is unavailable.');
        $request = json_encode([
            'gateway' => $trunk->id, 'tenant' => $trunk->tenant_id, 'action' => $action, 'settings' => $settings,
        ], JSON_THROW_ON_ERROR)."\n";
        abort_if(strlen($request) >= 8192, 422, 'Gateway settings are too large.');
        $connection = @stream_socket_client('unix://'.self::SOCKET, $error, $message, 1);
        abort_unless($connection !== false, 503, 'Managed FusionPBX gateway service is unavailable.');
        try {
            stream_set_timeout($connection, 27);
            abort_unless(fwrite($connection, $request) === strlen($request), 503, 'Managed FusionPBX gateway service is unavailable.');
            $response = fgets($connection, 64);
            abort_unless($response === "{\"ok\":true}\n", 503, 'FusionPBX did not acknowledge the gateway operation.');
        } finally {
            fclose($connection);
        }
    }
}
