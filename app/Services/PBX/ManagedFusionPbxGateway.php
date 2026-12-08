<?php

namespace App\Services\PBX;

use App\Models\Trunk;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ManagedFusionPbxGateway
{
    private const SOCKET = '/run/nexvary-cx-fusionpbx/gateway.sock';

    public static function available(): bool
    {
        return PbxMode::fusionPbx() && file_exists(self::SOCKET);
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

    public function status(Trunk $trunk): string|false
    {
        try {
            $reply = $this->request($trunk, 'status');
        } catch (HttpException) {
            return false;
        }
        $state = $reply['state'] ?? '';
        $reachability = $reply['reachability'] ?? '';
        if (!is_string($state) || !preg_match('/\A[A-Z_]{2,20}\z/D', $state)) {
            return false;
        }

        return $state === 'MISSING' ? 'Invalid Gateway' : "State\t".$state."\nStatus\t".(in_array($reachability, ['UP', 'DOWN'], true) ? $reachability : '');
    }

    private function request(Trunk $trunk, string $action, #[\SensitiveParameter] array $settings = []): array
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
            $response = fgets($connection, 256);
            $decoded = $response && str_ends_with($response, "\n") ? json_decode($response, true) : null;
            abort_unless(is_array($decoded) && ($decoded['ok'] ?? null) === true, 503, 'FusionPBX did not acknowledge the gateway operation.');

            return $decoded;
        } finally {
            fclose($connection);
        }
    }
}
