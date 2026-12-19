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

    public static function outboundAvailable(): bool
    {
        return self::available() && is_file('/etc/nexvary/fusionpbx-outbound.ready');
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

    public function inbound(string $tenant, string $id, array $settings): void
    {
        $this->exchange(['tenant' => $tenant, 'route' => $id, 'action' => 'inbound-route', 'settings' => $settings]);
    }

    public function outbound(string $tenant, bool $enabled): void
    {
        $this->exchange(['tenant' => $tenant, 'action' => 'outbound-route', 'settings' => ['enabled' => $enabled]]);
    }

    public function inboundContext(string $tenant): string
    {
        $reply = $this->exchange(['tenant' => $tenant, 'action' => 'inbound-scope']);

        return $reply['context'] ?? '';
    }

    public function inboundExtensions(string $tenant): array
    {
        $result = $this->exchange(['tenant' => $tenant, 'action' => 'inbound-extensions']);

        return $result['extensions'] ?? [];
    }

    private function request(Trunk $trunk, string $action, #[\SensitiveParameter] array $settings = []): array
    {
        return $this->exchange([
            'gateway' => $trunk->id, 'tenant' => $trunk->tenant_id, 'action' => $action, 'settings' => $settings,
        ]);
    }

    private function exchange(#[\SensitiveParameter] array $data): array
    {
        abort_unless(self::available() && isset($data['tenant']), 503, 'Managed FusionPBX service is unavailable.');
        $request = json_encode($data, JSON_THROW_ON_ERROR)."\n";
        abort_if(strlen($request) >= 8192, 422, 'Gateway settings are too large.');
        $connection = @stream_socket_client('unix://'.self::SOCKET, $error, $message, 1);
        abort_unless($connection !== false, 503, 'Managed FusionPBX service is unavailable.');
        try {
            stream_set_timeout($connection, 27);
            abort_unless(fwrite($connection, $request) === strlen($request), 503, 'Managed FusionPBX service is unavailable.');
            $response = fgets($connection, 65536);
            $decoded = $response && str_ends_with($response, "\n") ? json_decode($response, true) : null;
            abort_unless(is_array($decoded) && ($decoded['ok'] ?? null) === true, 503, 'FusionPBX did not acknowledge the operation.');

            return $decoded;
        } finally {
            fclose($connection);
        }
    }
}
