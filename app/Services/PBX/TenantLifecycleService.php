<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TenantLifecycleService
{
    private const PENDING = ['suspending', 'reactivating'];

    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $fs,
    ) {}

    public function change(User $actor, string $id, string $action, ?string $ip): Tenant
    {
        abort_unless($actor->isPlatformAdministrator(), 403);

        return $this->config->withExtensionLock(function () use ($actor, $id, $action, $ip) {
            $tenant = Tenant::findOrFail($id);
            $domain = $this->managedDomain($tenant);
            abort_if($tenant->users()->with('roles')->get(['id'])->contains(fn (User $user) => $user->hasRole('superadmin')), 409,
                'An organization with an installation owner cannot be taken offline.');

            $alreadyApplied = match ($action) {
                'suspend' => $tenant->status === 'suspended',
                'reactivate' => $tenant->status === 'active',
                'decommission' => $tenant->status === 'decommissioned',
                default => false,
            };
            if ($alreadyApplied) {
                return $tenant;
            }
            if (($action === 'suspend' && $tenant->status === 'suspending')
                || ($action === 'reactivate' && $tenant->status === 'reactivating')) {
                return $this->finish($tenant, $domain);
            }

            $next = match ($action) {
                'suspend' => $tenant->status === 'active' ? 'suspending' : null,
                'reactivate' => $tenant->status === 'suspended' ? 'reactivating' : null,
                'decommission' => $tenant->status === 'suspended' ? 'decommissioned' : null,
                default => null,
            };
            abort_if($next === null, 409, 'The tenant cannot enter the requested state.');

            if ($next === 'decommissioned') {
                // Verify the fence again before recording terminal retirement. No records
                // or media are removed and no running channel is terminated.
                $this->apply($tenant, $domain, true);
            }
            $this->record($tenant, $next, $actor, $ip);

            return in_array($next, self::PENDING, true) ? $this->finish($tenant, $domain) : $tenant;
        });
    }

    public function reconcile(): void
    {
        if (PbxMode::fusionPbx() || !config('nexvary.freeswitch.manage_tenant_xml')) {
            return;
        }

        foreach (Tenant::whereIn('status', self::PENDING)->pluck('id') as $id) {
            try {
                $this->config->withExtensionLock(function () use ($id) {
                    $tenant = Tenant::find($id);
                    if ($tenant && in_array($tenant->status, self::PENDING, true)) {
                        $this->finish($tenant, $this->managedDomain($tenant));
                    }
                });
            } catch (Throwable) {
                Log::warning('Tenant switch lifecycle is pending reconciliation.', ['tenant_id' => $id]);
            }
        }
    }

    private function managedDomain(Tenant $tenant): string
    {
        abort_if($this->config->hasPendingExtensionOperation(), 503, 'An extension change must be recovered first.');
        $domain = $tenant->sipDomain();
        abort_if($tenant->domains()->whereIn('type', ['sip', 'both'])->where('enabled', true)
            ->where('name', '!=', $domain)->exists(), 409, 'The tenant has separately managed SIP domains.');
        $this->config->assertTenantManifestsManaged($domain);

        return $domain;
    }

    private function finish(Tenant $tenant, string $domain): Tenant
    {
        $suspended = $tenant->status === 'suspending';
        try {
            $this->apply($tenant, $domain, $suspended);
            $this->record($tenant, $suspended ? 'suspended' : 'active');
        } catch (Throwable) {
            // A database connection can fail after the state and audit entry committed.
            // Keep the verified switch state if PostgreSQL confirms completion.
            try {
                $persisted = Tenant::find($tenant->id);
                if ($persisted?->status === ($suspended ? 'suspended' : 'active')) {
                    return $persisted;
                }
            } catch (Throwable) {
                // The worker will retry a pending state after the database recovers.
            }
            if (!$suspended) {
                try {
                    $this->apply($tenant, $domain, true);
                } catch (Throwable) {
                    Log::critical('Unable to confirm the tenant switch fence.', ['tenant_id' => $tenant->id]);
                }
            }
            abort(503, 'The tenant switch transition is pending reconciliation.');
        }

        return $tenant;
    }

    private function apply(Tenant $tenant, string $domain, bool $suspended): void
    {
        $this->config->setTenantManifestsSuspended($domain, $suspended);
        abort_unless($this->fs->reloadDialplan() && $this->fs->tenantDialplanMatches($domain, $suspended), 503,
            'FreeSWITCH did not confirm the tenant dialplan.');

        $extensions = Extension::withoutGlobalScopes()->where('tenant_id', $tenant->id)->get(['number', 'enabled']);
        foreach ($extensions as $extension) {
            $expected = !$suspended && $extension->enabled;
            abort_unless($this->fs->extensionDirectoryContains($extension->number, $domain) === $expected, 503,
                'FreeSWITCH did not confirm the tenant directory.');
        }

        if ($suspended) {
            $registered = $this->fs->tenantRegistrationNumbers($domain);
            abort_if($registered === null, 503, 'FreeSWITCH did not report registrations.');
            $numbers = array_unique([...$registered, ...$extensions->pluck('number')->all()]);
            foreach ($numbers as $number) {
                $contact = $this->fs->hasSofiaContact($number, $domain);
                if ($contact === true) {
                    abort_unless($this->fs->revokeRegistrations($number, $domain), 503,
                        'FreeSWITCH did not revoke the tenant registration.');
                    $contact = $this->fs->hasSofiaContact($number, $domain);
                }
                // Sofia removes its routable contact immediately. The separate core
                // registration list can still include an expired snapshot of it.
                abort_unless($contact === false, 503, 'Sofia did not confirm the tenant contact was removed.');
            }
        }
    }

    private function record(Tenant $tenant, string $status, ?User $actor = null, ?string $ip = null): void
    {
        DB::transaction(function () use ($tenant, $status, $actor, $ip) {
            $previous = $tenant->status;
            $tenant->status = $status;
            if ($status === 'suspending') {
                $tenant->access_generation++;
                $users = User::where('tenant_id', $tenant->id);
                $users->update(['remember_token' => null]);
                DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $users->pluck('id'))->delete();
            }
            $tenant->saveOrFail();
            DB::table('audit_logs')->insert([
                'tenant_id' => $tenant->id,
                'id' => Str::uuid(),
                'user_id' => $actor?->id,
                'model_type' => Tenant::class,
                'model_id' => $tenant->id,
                'action' => "tenant.lifecycle.{$status}",
                'old_values' => json_encode(['status' => $previous]),
                'new_values' => json_encode(['status' => $status]),
                'ip_address' => $ip,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
