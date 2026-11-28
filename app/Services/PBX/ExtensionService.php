<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExtensionService
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $fs,
    ) {}

    /**
     * Resolve the FreeSWITCH SIP domain for an extension's tenant.
     * This domain is used as both the directory path and the user_context.
     *
     * Never returns the shared 'default' context — that would mix tenant traffic.
     * Extensions without a resolvable tenant get an isolated 'no-tenant' context
     * which has no dialplan routes, so they cannot reach other tenants.
     */
    private function resolveDomain(Extension $extension): string
    {
        if ($extension->tenant_id) {
            $tenant = $extension->relationLoaded('tenant')
                ? $extension->tenant
                : Tenant::find($extension->tenant_id);
            if ($tenant) {
                return $tenant->sipDomain();
            }
        }
        Log::warning('Extension has no resolvable tenant — using isolated no-tenant context', [
            'extension_id' => $extension->id,
            'number'       => $extension->number,
        ]);
        return 'no-tenant';
    }

    public function list(array $filters = []): Collection
    {
        return Extension::query()
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('number', 'like', "%{$search}%")
                      ->orWhere('description', 'ilike', "%{$search}%");
                });
            })
            ->when($filters['enabled'] ?? null, fn($q, $v) => $q->where('enabled', $v === 'true'))
            ->orderBy('number')
            ->get();
    }

    public function create(array $data): Extension
    {
        return DB::transaction(function () use ($data) {
            $sipPassword = $data['sip_password'] ?? Str::random(24);

            $extension = Extension::create([
                'number'          => $data['number'],
                'description'     => $data['description'] ?? '',
                'sip_password'    => $this->hashPassword($sipPassword),
                'voicemail_pin'   => $data['voicemail_pin'] ?? random_int(1000, 9999),
                'call_timeout'    => $data['call_timeout'] ?? 30,
                'forward_enabled' => false,
                'dnd_enabled'     => false,
                'enabled'         => true,
                'user_id'         => $data['user_id'] ?? null,
            ]);

            $domain = $this->resolveDomain($extension);
            $this->config->ensureDomainDialplanDir($domain);
            $snapshot = $this->config->snapshotExtensionConfig($extension, $domain);
            try {
                $this->config->writeExtensionConfig($extension, $sipPassword, $domain);
                if (!$this->fs->reloadDialplan()) {
                    abort(503, 'FreeSWITCH configuration reload failed.');
                }
            } catch (\Throwable $e) {
                $this->restoreAfterFailure($extension, $domain, $snapshot);
                throw $e;
            }

            return $extension->fresh();
        });
    }

    public function update(Extension $extension, array $data): Extension
    {
        return DB::transaction(function () use ($extension, $data) {
            $sipPassword = null;
            if (!empty($data['sip_password'])) {
                if (!$extension->enabled && ($data['enabled'] ?? false) !== true) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'sip_password' => ['Re-enable the extension before changing its SIP password.'],
                    ]);
                }
                $sipPassword = $data['sip_password'];
                $data['sip_password'] = $this->hashPassword($sipPassword);
            } else {
                unset($data['sip_password']);
            }

            $extension->update($data);

            if ($sipPassword !== null) {
                $domain = $this->resolveDomain($extension);
                $snapshot = $this->config->snapshotExtensionConfig($extension, $domain);
                try {
                    $this->config->writeExtensionConfig($extension, $sipPassword, $domain);
                    if (!$this->fs->reloadDialplan()) {
                        abort(503, 'FreeSWITCH configuration reload failed.');
                    }
                } catch (\Throwable $e) {
                    $this->restoreAfterFailure($extension, $domain, $snapshot);
                    throw $e;
                }
            }

            return $extension->fresh();
        });
    }

    /**
     * Shared lifecycle entry point for authorized web and mobile callers.
     */
    public function setEnabled(Extension $extension, bool $enabled, ?string $sipPassword = null): void
    {
        if ($enabled) {
            if (!$extension->enabled && ($sipPassword === null || strlen($sipPassword) < 8)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'sip_password' => ['A new SIP password is required to re-enable this extension.'],
                ]);
            }
            if ($sipPassword !== null && $sipPassword !== '') {
                $this->update($extension, ['sip_password' => $sipPassword, 'enabled' => true]);
            }
            return;
        }

        $domain = $this->resolveDomain($extension);
        $snapshot = $this->config->snapshotExtensionConfig($extension, $domain);
        try {
            DB::transaction(function () use ($extension, $domain) {
                $this->config->deleteExtensionConfig($extension, $domain);
                if (!$this->fs->reloadDialplan()) {
                    abort(503, 'FreeSWITCH configuration reload failed.');
                }
                $extension->update(['enabled' => false]);
            });
        } catch (\Throwable $e) {
            $this->restoreAfterFailure($extension, $domain, $snapshot);
            throw $e;
        }
    }

    public function delete(Extension $extension): void
    {
        DB::transaction(function () use ($extension) {
            $domain = $this->resolveDomain($extension);
            $snapshot = $this->config->snapshotExtensionConfig($extension, $domain);
            try {
                $this->config->deleteExtensionConfig($extension, $domain);
                if (!$extension->delete()) {
                    throw new \RuntimeException('Unable to delete extension.');
                }
                if (!$this->fs->reloadDialplan()) {
                    abort(503, 'FreeSWITCH configuration reload failed.');
                }
            } catch (\Throwable $e) {
                $this->restoreAfterFailure($extension, $domain, $snapshot);
                throw $e;
            }
        });
    }

    public function setDnd(Extension $extension, bool $enabled): void
    {
        $domain = $this->resolveDomain($extension);
        $extension->update(['dnd_enabled' => $enabled]);
        $this->config->updateExtensionVariable($extension, 'do_not_disturb', $enabled ? 'true' : 'false', $domain);
    }

    public function setForward(Extension $extension, ?string $destination): void
    {
        $domain = $this->resolveDomain($extension);
        $extension->update([
            'forward_enabled'     => $destination !== null,
            'forward_destination' => $destination,
        ]);
        $this->config->updateExtensionVariable($extension, 'call_forward_all', $destination ?? '', $domain);
        $this->config->updateExtensionVariable(
            $extension,
            'call_forward_all_enabled',
            $destination !== null ? 'true' : 'false',
            $domain
        );
    }

    /**
     * Removes the FreeSWITCH directory config for a disabled extension.
     * Without a directory entry, FreeSWITCH will return 403 to SIP REGISTER.
     */
    public function disableInFreeSWITCH(Extension $extension): void
    {
        $domain = $this->resolveDomain($extension);
        $snapshot = $this->config->snapshotExtensionConfig($extension, $domain);
        try {
            $this->config->deleteExtensionConfig($extension, $domain);
            if (!$this->fs->reloadDialplan()) {
                abort(503, 'FreeSWITCH configuration reload failed.');
            }
        } catch (\Throwable $e) {
            $this->restoreAfterFailure($extension, $domain, $snapshot);
            throw $e;
        }
    }

    public function getRegistrationStatus(Extension $extension): array
    {
        if (!$this->fs->connect()) {
            return ['registered' => false, 'status' => 'pbx_unavailable'];
        }

        $registrations = $this->fs->getRegistrations();
        $this->fs->disconnect();

        $domain = $this->resolveDomain($extension);

        foreach ($registrations as $reg) {
            // FreeSWITCH show registrations reports user as "ext@domain"
            $regUser   = $reg['user'] ?? '';
            $regDomain = $reg['realm'] ?? ($reg['domain_name'] ?? '');
            if ($regUser === $extension->number && $regDomain === $domain) {
                return [
                    'registered' => true,
                    'domain'     => $domain,
                    'ip'         => $reg['network_ip'] ?? null,
                    'agent'      => $reg['user_agent'] ?? null,
                    'expires'    => $reg['expires'] ?? null,
                ];
            }
            // Also match "user@domain" combined format
            if ($regUser === "{$extension->number}@{$domain}") {
                return [
                    'registered' => true,
                    'domain'     => $domain,
                    'ip'         => $reg['network_ip'] ?? null,
                    'agent'      => $reg['user_agent'] ?? null,
                    'expires'    => $reg['expires'] ?? null,
                ];
            }
        }

        return ['registered' => false, 'status' => 'not_registered', 'domain' => $domain];
    }

    private function restoreAfterFailure(Extension $extension, string $domain, ?string $snapshot): void
    {
        try {
            $this->config->restoreExtensionConfig($extension, $domain, $snapshot);
            if (!$this->fs->reloadDialplan()) {
                Log::critical('Extension configuration rollback reload failed', ['extension_id' => $extension->id]);
            }
        } catch (\Throwable $e) {
            Log::critical('Extension configuration rollback failed', ['extension_id' => $extension->id]);
        }
    }

    private function hashPassword(string $password): string
    {
        return hash('sha256', $password);
    }
}
