<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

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

    public function create(array $data, ?string $tenantId = null): Extension
    {
        $tenantId ??= auth()->user()?->tenant_id;
        return $this->mutate(null, function (?Extension $unused, Closure $apply) use ($data, $tenantId) {
            $sipPassword = $data['sip_password'] ?? Str::random(24);

            if (Extension::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('number', $data['number'])->exists()) {
                throw ValidationException::withMessages(['number' => [__('validation.unique', ['attribute' => 'number'])]]);
            }

            $extension = Extension::create([
                'tenant_id'       => $tenantId,
                'number'          => $data['number'],
                'description'     => $data['description'] ?? '',
                'sip_password'    => $this->hashPassword($sipPassword),
                'voicemail_pin'   => $data['voicemail_pin'] ?? random_int(10000000, 99999999),
                'call_timeout'    => $data['call_timeout'] ?? 30,
                'forward_enabled' => false,
                'dnd_enabled'     => false,
                'enabled'         => true,
                'user_id'         => $data['user_id'] ?? null,
            ]);

            if (!$extension->exists) {
                throw new RuntimeException('Unable to create extension.');
            }

            $apply($extension, function (string $domain) use ($extension, $sipPassword) {
                $this->config->ensureDomainDialplanDir($domain);
                $this->config->writeExtensionConfig($extension, $sipPassword, $domain);
            }, credentialChanged: true);

            return $extension->refresh();
        }, creatingTenantId: $tenantId);
    }

    public function rotateMailboxPin(Extension $extension, string $owner): string
    {
        return $this->mutate($extension, function (Extension $current, Closure $apply) use ($owner) {
            abort_unless($current->user_id === $owner && $current->enabled && $current->voicemail_enabled
                && $current->deleted_at === null, 403);
            do {
                $pin = random_int(10000000, 99999999);
            } while ((string) $pin === (string) $current->voicemail_pin);
            $apply($current, fn (string $domain) => $this->config->replaceMailboxPin($current, $domain, $pin));
            $current->voicemail_pin = $pin;
            if (!$current->save()) {
                throw new RuntimeException('Unable to update mailbox.');
            }

            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'tenant_id' => $current->tenant_id, 'user_id' => $owner,
                'action' => 'mailbox.pin.rotated', 'created_at' => now(), 'updated_at' => now(),
                'new_values' => json_encode(['extension_id' => $current->id], JSON_THROW_ON_ERROR),
            ]);

            return (string) $pin;
        });
    }

    public function update(Extension $extension, array $data): Extension
    {
        return $this->mutate($extension, function (Extension $current, Closure $apply) use ($data) {
            $password = $data['sip_password'] ?? null;
            unset($data['sip_password'], $data['enabled']);
            $current->fill($data);
            if ($current->isDirty('direct_pickup_enabled') && $current->direct_pickup_enabled
                && (!$current->enabled || !$current->tenant_id || !ctype_digit($current->number)
                    || !config('nexvary.freeswitch.manage_tenant_xml'))) {
                throw ValidationException::withMessages([
                    'direct_pickup_enabled' => [__('validation.direct_pickup_requires_managed_extension')],
                ]);
            }
            if (array_intersect(array_keys($data), ['forward_enabled', 'forward_destination', 'follow_me_destinations']) !== []) {
                $this->validateRoutingDestinations($current);
            }

            if ($password !== null && $password !== '') {
                if (!$current->enabled) {
                    throw ValidationException::withMessages([
                        'sip_password' => ['Re-enable the extension before changing its SIP password.'],
                    ]);
                }

                $this->writeCredential($current, $password, $apply, revoke: true);
            } else {
                $this->applyExtensionSettings($current, $apply, $data);
            }

            if (!$current->save()) {
                throw new RuntimeException('Unable to save extension.');
            }

            return $current->refresh();
        });
    }

    /**
     * Shared lifecycle entry point for authorized web and mobile callers.
     */
    public function setEnabled(Extension $extension, bool $enabled, ?string $sipPassword = null): void
    {
        $this->mutate($extension, function (Extension $current, Closure $apply) use ($enabled, $sipPassword) {
            if (!$enabled) {
                $this->removeConfiguration($current, $apply);
                $current->enabled = false;
                if (!$current->save()) {
                    throw new RuntimeException('Unable to save extension.');
                }
                return;
            }

            if ($current->enabled && $sipPassword === null) {
                $this->verifyDirectoryEntry($current, $this->resolveDomain($current), true);
                return;
            }

            if ($sipPassword === null || mb_strlen($sipPassword) < 8) {
                throw ValidationException::withMessages([
                    'sip_password' => ['A new SIP password is required to re-enable this extension.'],
                ]);
            }

            $revoke = $current->enabled;
            $current->enabled = true;
            $this->writeCredential($current, $sipPassword, $apply, revoke: $revoke);
            if (!$current->save()) {
                throw new RuntimeException('Unable to save extension.');
            }
        });
    }

    public function delete(Extension $extension): void
    {
        $this->mutate($extension, function (Extension $current, Closure $apply) {
            $this->removeConfiguration($current, $apply);
            if (!$current->delete()) {
                throw new RuntimeException('Unable to delete extension.');
            }
        }, deleting: true);
    }

    public function setDnd(Extension $extension, bool $enabled): void
    {
        $this->update($extension, ['dnd_enabled' => $enabled]);
    }

    public function setForward(Extension $extension, ?string $destination, ?array $followMe = null): Extension
    {
        $settings = [
            'forward_enabled' => $destination !== null,
            'forward_destination' => $destination,
        ];
        if ($followMe !== null) {
            $settings['follow_me_destinations'] = $followMe;
        }

        return $this->update($extension, $settings);
    }

    private function validateRoutingDestinations(Extension $extension): void
    {
        if (!config('nexvary.freeswitch.manage_tenant_xml')) {
            if ($extension->follow_me_destinations) {
                throw ValidationException::withMessages(['follow_me' => 'Follow Me requires standalone tenant provisioning.']);
            }

            return;
        }
        $targets = array_filter(array_merge([$extension->forward_destination], $extension->follow_me_destinations ?? []));
        if ($targets === []) {
            return;
        }
        if (!$extension->tenant_id || in_array($extension->number, $targets, true)) {
            throw ValidationException::withMessages(['number' => 'Select other extensions owned by this tenant.']);
        }
        $routes = Extension::forTenant($extension->tenant_id)->whereNull('deleted_at')
            ->get(['number', 'enabled', 'forward_enabled', 'forward_destination', 'follow_me_destinations'])->keyBy('number');
        if (array_filter($targets, fn ($number) => !$routes->get($number)?->enabled) !== []) {
            throw ValidationException::withMessages(['number' => 'Select active extensions from this tenant.']);
        }
        $seen = [];
        while ($targets !== []) {
            $number = array_pop($targets);
            if ($number === $extension->number) {
                throw ValidationException::withMessages(['number' => 'These destinations would route a call back to this extension.']);
            }
            $next = $routes->get($number);
            if (isset($seen[$number]) || !$next) {
                continue;
            }
            $seen[$number] = true;
            $targets = array_merge($targets, $next->forward_enabled && $next->forward_destination
                ? [$next->forward_destination]
                : ($next->follow_me_destinations ?? []));
        }
    }

    private function writeCredential(Extension $extension, string $password, Closure $apply, bool $revoke): void
    {
        $extension->sip_password = $this->hashPassword($password);
        $apply($extension, fn (string $domain) =>
            $this->config->writeExtensionConfig($extension, $password, $domain),
            revoke: $revoke,
            credentialChanged: true,
        );
    }

    private function applyExtensionSettings(Extension $extension, Closure $apply, array $settings): void
    {
        if (!$extension->enabled) {
            return;
        }

        $variables = [];
        if ($extension->isDirty('description')) {
            $variables['effective_caller_id_name'] = $extension->description ?? '';
            $variables['outbound_caller_id_name'] = $extension->description ?? '';
        }
        if ($extension->isDirty('call_timeout')) {
            $variables['call_timeout'] = (string) $extension->call_timeout;
        }
        if (array_key_exists('dnd_enabled', $settings)) {
            $variables['do_not_disturb'] = $extension->dnd_enabled ? 'true' : 'false';
        }
        if ($extension->isDirty(['forward_destination', 'forward_enabled'])) {
            $variables['call_forward_all'] = $extension->forward_destination ?? '';
            $variables['call_forward_all_enabled'] = $extension->forward_enabled ? 'true' : 'false';
        }
        if (array_key_exists('follow_me_destinations', $settings)) {
            $variables['nexvary_follow_me'] = implode(',', $extension->follow_me_destinations ?? []);
        }
        if ($extension->isDirty('direct_pickup_enabled')) {
            $variables['nexvary_direct_pickup_target'] = '';
        }

        if ($variables !== []) {
            $apply($extension, fn (string $domain) => $this->config->updateExtensionVariables($extension, $variables, $domain),
                skipMissing: !$extension->isDirty('direct_pickup_enabled') || !$extension->direct_pickup_enabled);
        }
    }

    private function removeConfiguration(Extension $extension, Closure $apply): void
    {
        $apply($extension, fn (string $domain) =>
            $this->config->deleteExtensionConfig($extension, $domain), revoke: true, present: false);
    }

    /**
     * Hold a shared configuration lock through database commit or compensation.
     * All callers acquire it before locking a row or changing directory XML.
     */
    private function mutate(?Extension $extension, Closure $operation, bool $deleting = false, ?string $creatingTenantId = null): mixed
    {
        return $this->config->withExtensionLock(function () use ($extension, $operation, $deleting, $creatingTenantId) {
            $this->reconcilePendingOperation();
            $tenantId = $extension ? $extension->tenant_id : $creatingTenantId;
            abort_if($tenantId !== null && !Tenant::whereKey($tenantId)->where('status', 'active')->exists(), 403);
            $rollback = null;
            $apply = function (
                Extension $target,
                Closure $write,
                bool $revoke = false,
                bool $skipMissing = false,
                bool $present = true,
                bool $credentialChanged = false,
            ) use (&$rollback, $deleting) {
                $domain = $this->resolveDomain($target);
                $snapshot = $this->config->snapshotExtensionConfig($target, $domain);
                if ($skipMissing && $snapshot === null) {
                    return;
                }

                $operationId = (string) Str::uuid();
                $this->config->recordExtensionOperation([
                    'id' => $operationId,
                    'extension_id' => $target->getKey(),
                    'tenant_id' => $target->tenant_id,
                    'number' => $target->number,
                    'domain' => $domain,
                    'snapshot' => $snapshot,
                    'previous_id' => $target->getRawOriginal('pbx_operation_id'),
                    'creating' => $target->wasRecentlyCreated,
                    'deleting' => $deleting,
                    'present' => $present,
                    'revoke_on_rollback' => $credentialChanged,
                ]);
                $rollback = fn () => $this->restoreAfterFailure($target, $domain, $snapshot);
                $write($domain);
                if (!$this->fs->reloadDialplan()) {
                    abort(503, 'FreeSWITCH configuration reload failed.');
                }
                $this->verifyDirectoryEntry($target, $domain, $present);
                if ($revoke && !$this->fs->revokeRegistrations($target->number, $domain)) {
                    abort(503, 'FreeSWITCH registration revocation failed.');
                }
                DB::table('extensions')->where('id', $target->getKey())->update(['pbx_operation_id' => $operationId]);
            };

            $prepared = false;
            try {
                $result = DB::transaction(function () use ($extension, $operation, $apply, &$prepared) {
                    $current = $extension?->newQueryWithoutScopes()
                        ->where('tenant_id', $extension->tenant_id)
                        ->lockForUpdate()
                        ->findOrFail($extension->getKey());

                    $result = $operation($current, $apply);
                    $prepared = true;

                    return $result;
                });
            } catch (Throwable $e) {
                if ($prepared && $rollback !== null) {
                    // The commit may have reached PostgreSQL before the client lost its connection.
                    try {
                        $this->reconcilePendingOperation();
                    } catch (Throwable) {
                        Log::critical('Unable to reconcile the SIP extension operation after a commit error.');
                    }
                } elseif ($rollback?->__invoke()) {
                    $this->clearOperationAfterMutation();
                }
                throw $e;
            }

            if ($rollback !== null) {
                $this->clearOperationAfterMutation();
            }

            return $result;
        });
    }

    public function recoverPendingOperation(): void
    {
        if ($this->config->hasPendingExtensionOperation()) {
            $this->config->withExtensionLock(fn () => $this->reconcilePendingOperation());
        }
    }

    private function reconcilePendingOperation(): void
    {
        $pending = $this->config->readPendingExtensionOperation();
        if ($pending === null) {
            return;
        }

        $row = Extension::withoutGlobalScopes()->find($pending['extension_id']);
        $committed = $row === null
            ? $pending['deleting']
            : $row->getRawOriginal('pbx_operation_id') === $pending['id'];
        $rolledBack = $row === null
            ? $pending['creating']
            : !$pending['creating'] && $row->getRawOriginal('pbx_operation_id') === $pending['previous_id'];
        abort_unless($committed || $rolledBack, 503, 'The pending SIP operation does not match the database.');

        $target = $row ?? new Extension(['tenant_id' => $pending['tenant_id'], 'number' => $pending['number']]);
        $target->setAttribute($target->getKeyName(), $pending['extension_id']);
        $domain = $pending['domain'];
        abort_unless($target->tenant_id === $pending['tenant_id'] && $target->number === $pending['number']
            && $this->resolveDomain($target) === $domain, 503, 'The pending SIP operation no longer matches the tenant.');

        $current = $this->config->snapshotExtensionConfig($target, $domain);
        if (!$committed && $current !== $pending['snapshot']) {
            $this->config->restoreExtensionConfig($target, $domain, $pending['snapshot']);
        }

        if (!$this->fs->reloadDialplan()) {
            abort(503, 'FreeSWITCH configuration reload failed during extension recovery.');
        }
        $this->verifyDirectoryEntry($target, $domain, $committed ? $pending['present'] : $pending['snapshot'] !== null);
        if (!$committed && ($pending['revoke_on_rollback'] ?? false)
            && !$this->fs->revokeRegistrations($target->number, $domain)) {
            abort(503, 'FreeSWITCH registration revocation failed during extension recovery.');
        }
        $this->config->clearExtensionOperation();
    }

    private function clearOperationAfterMutation(): void
    {
        try {
            $this->config->clearExtensionOperation();
        } catch (Throwable) {
            Log::critical('Unable to clear the SIP extension operation journal.');
        }
    }

    private function verifyDirectoryEntry(Extension $extension, string $domain, bool $expected): void
    {
        if ($this->fs->extensionDirectoryContains($extension->number, $domain) !== $expected) {
            abort(503, 'FreeSWITCH did not confirm the expected extension directory state.');
        }
    }

    public function getRegistrationStatus(Extension $extension): array
    {
        if (!$extension->enabled) {
            return ['registered' => false, 'status' => 'disabled'];
        }
        if (!$this->fs->connect()) {
            return ['registered' => false, 'status' => 'pbx_unavailable'];
        }

        $domain = $this->resolveDomain($extension);
        try {
            $contact = $this->fs->hasSofiaContact($extension->number, $domain);
            if ($contact !== true) {
                return [
                    'registered' => false,
                    'status' => $contact === false ? 'not_registered' : 'pbx_unavailable',
                    'domain' => $domain,
                ];
            }

            $registrations = $this->fs->getRegistrations();
        } finally {
            $this->fs->disconnect();
        }

        foreach ($registrations as $reg) {
            if (FreeSwitchService::registrationIdentity($reg) === $extension->number . '@' . strtolower($domain)) {
                return [
                    'registered' => true,
                    'domain'     => $domain,
                    'ip'         => $reg['network_ip'] ?? null,
                    'agent'      => $reg['user_agent'] ?? null,
                    'expires'    => $reg['expires'] ?? null,
                ];
            }
        }

        return ['registered' => true, 'domain' => $domain];
    }

    private function restoreAfterFailure(Extension $extension, string $domain, ?string $snapshot): bool
    {
        try {
            $this->config->restoreExtensionConfig($extension, $domain, $snapshot);
            if (!$this->fs->reloadDialplan()) {
                Log::critical('Extension configuration rollback reload failed', ['extension_id' => $extension->id]);

                return false;
            }

            return true;
        } catch (Throwable) {
            Log::critical('Extension configuration rollback failed', ['extension_id' => $extension->id]);

            return false;
        }
    }

    private function hashPassword(string $password): string
    {
        return hash('sha256', $password);
    }
}
