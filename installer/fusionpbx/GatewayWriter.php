<?php

declare(strict_types=1);

namespace Nexvary\ManagedFusionPbx;

use Closure;
use RuntimeException;
use Throwable;

final class GatewayWriter
{
    private const UUID = '/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/D';

    private const COLUMNS = 'gateway_uuid,domain_uuid,gateway,username,password,realm,proxy,outbound_proxy,'
        .'register,register_transport,caller_id_in_from,context,profile,enabled,description';

    public function __construct(
        private readonly object $database,
        private readonly array $domains,
        private readonly string $publicKey,
        private readonly Closure $reload,
        private readonly string $state,
        private readonly ?Closure $observe = null
    ) {}

    public function apply(array $request): ?array
    {
        $tenant = $request['tenant'] ?? '';
        $gateway = $request['gateway'] ?? '';
        if (!self::uuid($tenant) || !self::uuid($gateway) || !isset($this->domains[$tenant])) {
            throw new RuntimeException('Gateway scope unavailable.');
        }
        $domain = $this->domains[$tenant];
        $action = $request['action'] ?? '';
        if (!self::uuid($domain) || !in_array($action, ['upsert', 'delete', 'refresh', 'status'], true)) {
            throw new RuntimeException('Gateway request is invalid.');
        }
        if (!$this->database->select(
            'select domain_uuid from v_domains where domain_uuid = :domain and domain_enabled = true',
            ['domain' => $domain], 'row'
        )) {
            throw new RuntimeException('Gateway scope unavailable.');
        }

        $lock = fopen($this->state.'/writer.lock', 'c');
        if (!$lock) {
            throw new RuntimeException('Gateway lock is unavailable.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Gateway operation already active.');
            }
            $this->recover();
            $_SESSION['domain_uuid'] = $domain;
            $old = $this->read($gateway);
            $marker = 'Managed by NEXVARY CX '.$tenant;
            if ($old && ($old['domain_uuid'] !== $domain || $old['description'] !== $marker)) {
                throw new RuntimeException('Gateway scope unavailable.');
            }
            if (!empty($old['password']) && !str_starts_with($old['password'], 'nxcx-v1.')) {
                throw new RuntimeException('The existing gateway credential is unmanaged.');
            }
            if ($action === 'status') {
                if (!$old || !$this->observe) {
                    throw new RuntimeException('Gateway status is unavailable.');
                }

                return ($this->observe)($gateway);
            }
            if ($action === 'refresh') {
                if (!$old || !$old['enabled'] || !($this->reload)($gateway, true)) {
                    throw new RuntimeException('Gateway could not be refreshed.');
                }

                return null;
            }
            $desired = $action === 'upsert' ? $this->desired($request, $gateway, $domain, $marker) : null;
            if ($this->matches($old, $desired)) {
                return null;
            }
            $this->record(['gateway' => $gateway, 'domain' => $domain, 'marker' => $marker, 'old' => $old]);
            try {
                $this->write($gateway, $desired);
                if (($old['enabled'] ?? false) || ($desired['enabled'] ?? false)) {
                    if (!($this->reload)($gateway, $desired['enabled'] ?? false)) {
                        throw new RuntimeException('Sofia rejected the gateway change.');
                    }
                }
            } catch (Throwable $error) {
                $this->recover();
                throw $error;
            }
            $this->finish();
        } finally {
            fclose($lock);
        }

        return null;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1;
    }

    private function read(string $gateway): ?array
    {
        return $this->database->select(
            'select '.self::COLUMNS.' from v_gateways where gateway_uuid = :gateway',
            ['gateway' => $gateway], 'row'
        ) ?: null;
    }

    private function desired(array $request, string $gateway, string $domain, string $marker): array
    {
        $data = $request['settings'] ?? [];
        $name = $data['name'] ?? '';
        $host = $data['host'] ?? '';
        $port = $data['port'] ?? null;
        $transport = $data['transport'] ?? null;
        $enabled = $data['enabled'] ?? null;
        $register = $data['register'] ?? null;
        if (!is_string($name) || $name === '' || strlen($name) > 180 || preg_match('/[\x00-\x1f]/', $name)
            || !is_string($host) || !(filter_var($host, FILTER_VALIDATE_IP) || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
            || !is_int($port) || $port < 1 || $port > 65535 || !in_array($transport, ['udp', 'tcp', 'tls'], true)
            || !is_bool($enabled) || !is_bool($register)) {
            throw new RuntimeException('Gateway settings are invalid.');
        }
        $username = $this->sipField($data['username'] ?? '');
        $realm = $this->sipField($data['realm'] ?? '');
        $outbound = $this->sipField($data['proxy'] ?? '');
        $secret = $data['secret'] ?? '';
        if (!is_string($secret) || ($enabled && $register && ($username === '' || $secret === ''))) {
            throw new RuntimeException('Gateway registration settings are incomplete.');
        }

        return [
            'gateway_uuid' => $gateway, 'domain_uuid' => $domain, 'gateway' => $name,
            'username' => $username, 'realm' => $realm,
            'password' => $secret === '' ? null : SofiaCredentialEnvelope::seal($gateway, $domain, $secret, $this->publicKey),
            'proxy' => (str_contains($host, ':') ? '['.$host.']' : $host).':'.$port,
            'outbound_proxy' => $outbound, 'enabled' => $enabled, 'register' => $register,
            'register_transport' => $transport, 'caller_id_in_from' => ($data['callerIdInFrom'] ?? false) === true,
            'profile' => 'external', 'context' => 'public', 'description' => $marker,
        ];
    }

    private function sipField(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 253 || preg_match('/[\x00-\x20<>\x22\x27;]/', $value)) {
            throw new RuntimeException('Gateway settings are invalid.');
        }

        return $value;
    }

    private function matches(?array $saved, ?array $expected): bool
    {
        if ($saved === null || $expected === null) {
            return $saved === $expected;
        }
        foreach ($expected as $column => $value) {
            $current = $saved[$column] ?? null;
            if (($current === '' ? null : $current) !== ($value === '' ? null : $value)) {
                return false;
            }
        }

        return true;
    }

    private function write(string $gateway, ?array $row): void
    {
        if ($this->matches($this->read($gateway), $row)) {
            return;
        }
        $this->database->uuid($gateway);
        if ($row === null) {
            $delete = ['gateways' => [['gateway_uuid' => $gateway]]];
            $this->database->delete($delete);
            if ($this->read($gateway) !== null) {
                throw new RuntimeException('FusionPBX did not delete the gateway.');
            }

            return;
        }
        $expected = $row;
        foreach (['enabled', 'register', 'caller_id_in_from'] as $boolean) {
            if (is_bool($row[$boolean] ?? null)) {
                $row[$boolean] = $row[$boolean] ? 'true' : 'false';
            }
        }
        $save = ['gateways' => [$row]];
        $this->database->save($save);
        if (!$this->matches($this->read($gateway), $expected)) {
            throw new RuntimeException('FusionPBX did not save the gateway.');
        }
    }

    private function record(array $intent): void
    {
        $temporary = $this->state.'/pending.tmp';
        $data = json_encode($intent, JSON_THROW_ON_ERROR);
        $file = fopen($temporary, 'wb');
        if (!$file) {
            throw new RuntimeException('Gateway recovery storage is unavailable.');
        }
        try {
            if (fwrite($file, $data) !== strlen($data) || !fflush($file) || !fsync($file)) {
                throw new RuntimeException('Gateway recovery storage is unavailable.');
            }
        } finally {
            fclose($file);
        }
        if (!rename($temporary, $this->state.'/pending.json')) {
            throw new RuntimeException('Gateway recovery storage is unavailable.');
        }
    }

    private function recover(): void
    {
        $path = $this->state.'/pending.json';
        if (!is_file($path)) {
            return;
        }
        $intent = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        $current = $this->read($intent['gateway']);
        if ($current && ($current['domain_uuid'] !== $intent['domain'] || $current['description'] !== $intent['marker'])) {
            throw new RuntimeException('The gateway recovery scope has changed.');
        }
        $_SESSION['domain_uuid'] = $intent['domain'];
        $this->write($intent['gateway'], $intent['old']);
        if (!($this->reload)($intent['gateway'], $intent['old']['enabled'] ?? false)) {
            throw new RuntimeException('Gateway recovery has not been acknowledged.');
        }
        $this->finish();
    }

    private function finish(): void
    {
        if (!unlink($this->state.'/pending.json')) {
            throw new RuntimeException('Gateway recovery storage is unavailable.');
        }
    }
}
