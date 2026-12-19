<?php

use App\Models\CallFreeze;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\CallFreezeService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundRouteProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

// ── Helpers ───────────────────────────────────────────────────────────────────

function makeAdminWithTenant(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

function seedFreeze(Tenant $tenant, User $activatedBy): CallFreeze
{
    return CallFreeze::create([
        'scope'        => 'tenant',
        'tenant_id'    => $tenant->id,
        'trunk_id'     => null,
        'reason'       => 'Test freeze',
        'activated_by' => $activatedBy->id,
        'activated_at' => now(),
        'active'       => true,
    ]);
}

// ── Users without MFA ─────────────────────────────────────────────────────────

it('allows a non-MFA user to deactivate a freeze without a code', function () {
    [$tenant, $user] = makeAdminWithTenant();
    // Confirm no MFA
    expect($user->mfa_enabled)->toBeFalse();

    $freeze = seedFreeze($tenant, $user);

    $this->actingAs($user)
        ->post("/admin/call-freeze/{$freeze->id}/deactivate")
        ->assertRedirect();

    $this->assertDatabaseHas('call_freezes', [
        'id'     => $freeze->id,
        'active' => false,
    ]);
});

// ── Users with MFA ────────────────────────────────────────────────────────────

it('blocks a MFA user from deactivating a freeze without a code', function () {
    [$tenant, $user] = makeAdminWithTenant();

    $g2fa   = new Google2FA;
    $secret = $g2fa->generateSecretKey();
    $user->update([
        'mfa_enabled' => true,
        'mfa_secret'  => Crypt::encryptString($secret),
    ]);

    $freeze = seedFreeze($tenant, $user);

    $this->actingAs($user)
        ->post("/admin/call-freeze/{$freeze->id}/deactivate")
        ->assertSessionHasErrors('code');

    // Freeze must remain active
    $this->assertDatabaseHas('call_freezes', ['id' => $freeze->id, 'active' => true]);
});

it('blocks a MFA user from deactivating with an invalid code', function () {
    [$tenant, $user] = makeAdminWithTenant();

    $g2fa   = new Google2FA;
    $secret = $g2fa->generateSecretKey();
    $user->update([
        'mfa_enabled' => true,
        'mfa_secret'  => Crypt::encryptString($secret),
    ]);

    $freeze = seedFreeze($tenant, $user);

    $this->actingAs($user)
        ->post("/admin/call-freeze/{$freeze->id}/deactivate", ['code' => '000000'])
        ->assertSessionHasErrors('code');

    $this->assertDatabaseHas('call_freezes', ['id' => $freeze->id, 'active' => true]);
});

it('allows a MFA user to deactivate a freeze with a valid TOTP code', function () {
    [$tenant, $user] = makeAdminWithTenant();

    $g2fa   = new Google2FA;
    $secret = $g2fa->generateSecretKey();
    $user->update([
        'mfa_enabled' => true,
        'mfa_secret'  => Crypt::encryptString($secret),
    ]);

    $freeze = seedFreeze($tenant, $user);

    $validCode = $g2fa->getCurrentOtp($secret);

    $this->actingAs($user)
        ->post("/admin/call-freeze/{$freeze->id}/deactivate", ['code' => $validCode])
        ->assertRedirect();

    $this->assertDatabaseHas('call_freezes', ['id' => $freeze->id, 'active' => false]);
});

function seedFreezeGateway(Tenant $tenant): Trunk
{
    return Trunk::create([
        'tenant_id' => $tenant->id,
        'name' => 'Test gateway',
        'auth_mode' => 'ip',
        'sip_host' => 'gateway.example.test',
        'enabled' => true,
    ]);
}

it('scopes freeze administration to the current tenant and requires an unbound superadmin for platform access', function () {
    [$tenantA, $adminA] = makeAdminWithTenant();
    [$tenantB, $adminB] = makeAdminWithTenant();
    $freezeA = seedFreeze($tenantA, $adminA);
    $freezeB = seedFreeze($tenantB, $adminB);
    $gatewayA = seedFreezeGateway($tenantA);
    $gatewayB = seedFreezeGateway($tenantB);
    $owner = User::factory()->create(['tenant_id' => null]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $service = app(CallFreezeService::class);

    foreach ([[$tenantA, $adminA, $freezeA, $gatewayA], [$tenantB, $adminB, $freezeB, $gatewayB]] as [$tenant, $admin, $freeze, $gateway]) {
        expect($service->managedTenants($admin)->pluck('id')->all())->toBe([$tenant->id])
            ->and($service->managedGateways($admin)->pluck('id')->all())->toBe([$gateway->id])
            ->and($service->managedFreezes($admin)->actionable()->pluck('id')->all())->toBe([$freeze->id]);

        $this->actingAs($admin)->get(route('admin.call_freeze'))->assertInertia(fn ($page) => $page
            ->component('Admin/CallFreeze')
            ->has('active_freezes', 1)->where('active_freezes.0.id', $freeze->id)
            ->has('history.data', 1)->where('history.data.0.id', $freeze->id)
            ->has('tenants', 1)->where('tenants.0.id', $tenant->id)
            ->has('trunks', 1)->where('trunks.0.id', $gateway->id)
            ->where('requires_mfa', false));
    }

    $this->actingAs($owner)->get(route('admin.call_freeze'))->assertInertia(fn ($page) => $page
        ->component('Admin/CallFreeze')->has('active_freezes', 2)->has('history.data', 2)
        ->has('tenants', 2)->has('trunks', 2));

    $adminA->assignRole('superadmin');
    expect($service->managedFreezes($adminA)->pluck('id')->all())->toBe([$freezeA->id]);
});

it('records and lifts authorized tenant and gateway freezes and records the targets in the audit log', function () {
    [$tenant, $admin] = makeAdminWithTenant();
    $gateway = seedFreezeGateway($tenant);
    OutboundRoute::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic outbound route',
        'trunk_id' => $gateway->id, 'dial_pattern' => '7001', 'priority' => 10, 'enabled' => true,
    ]);
    $configPath = sys_get_temp_dir().'/freeze-test-'.Str::uuid();
    File::makeDirectory($configPath);
    config(['nexvary.freeswitch.conf_dir' => $configPath]);
    $this->mock(FreeSwitchService::class, function ($switch) {
        $switch->shouldReceive('reloadDialplan')->times(3)->andReturn(true);
    });

    try {
        app(OutboundRouteProvisioningService::class)->reconcile($tenant->id, $tenant->sipDomain());
        $path = "$configPath/dialplan/{$tenant->sipDomain()}/nexvary-outbound-routes.xml";
        $normal = File::get($path);

        $this->actingAs($admin)
            ->post(route('admin.call_freeze.tenant'), ['tenant_id' => $tenant->id, 'reason' => 'Tenant review'])
            ->assertRedirect()->assertSessionHas('success', 'Emergency freeze recorded.');
        $this->post(route('admin.call_freeze.gateway'), ['trunk_id' => $gateway->id, 'reason' => 'Gateway review'])
            ->assertRedirect()->assertSessionHas('success', 'Emergency freeze recorded.');

        $service = app(CallFreezeService::class);
        expect($service->isTenantFrozen($tenant->id))->toBeTrue()
            ->and($service->isGatewayFrozen($gateway->id))->toBeTrue();
        expect(File::get($path))->toContain('503 Outbound service temporarily suspended')
            ->not->toContain('application="bridge"');

        foreach ($service->managedFreezes($admin)->actionable()->get() as $freeze) {
            $this->post(route('admin.call_freeze.deactivate', $freeze->id))->assertRedirect()
                ->assertSessionHas('success', 'Emergency freeze lifted.');
            $this->assertDatabaseHas('call_freezes', [
                'id' => $freeze->id, 'active' => false, 'deactivated_by' => $admin->id,
            ]);
            $target = DB::table('audit_logs')->where('model_id', $freeze->id)->where('action', 'freeze.deactivated')->sole();
            expect($target->user_id)->toBe($admin->id)
                ->and($target->model_type)->toBe(CallFreeze::class)
                ->and(json_decode($target->new_values, true, flags: JSON_THROW_ON_ERROR))->toMatchArray([
                    'tenant_id' => $tenant->id, 'trunk_id' => $freeze->trunk_id, 'active' => false,
                ]);
        }

        $this->assertDatabaseCount('audit_logs', 4);
        expect($service->isTenantFrozen($tenant->id))->toBeFalse()
            ->and($service->isGatewayFrozen($gateway->id))->toBeFalse();
        expect(File::get($path))->toBe($normal)
            ->and($normal)->toContain('application="bridge"');
    } finally {
        File::deleteDirectory($configPath);
    }
});

it('rejects missing and invalid resources, unbound administrators, role changes and invalidated sessions before side effects', function () {
    [$tenant, $admin] = makeAdminWithTenant();
    $freeze = seedFreeze($tenant, $admin);
    $unbound = User::factory()->create(['tenant_id' => null]);
    $unbound->assignRole('admin');
    $this->mock(FreeSwitchService::class)->shouldNotReceive('api');

    $this->actingAs($admin);
    $this->postJson(route('admin.call_freeze.tenant'), ['reason' => 'Tenant review'])
        ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    $this->postJson(route('admin.call_freeze.tenant'), ['tenant_id' => (string) Str::uuid(), 'reason' => 'Tenant review'])
        ->assertNotFound();
    $this->post(route('admin.call_freeze.deactivate', 'invalid'))->assertNotFound();
    $this->post(route('admin.call_freeze.deactivate', Str::uuid()))->assertNotFound();

    $this->actingAs($unbound)->get(route('admin.call_freeze'))->assertForbidden();
    $this->post(route('admin.call_freeze.deactivate', $freeze->id))->assertForbidden();

    $admin->removeRole('admin');
    $this->actingAs($admin->fresh())->get(route('admin.call_freeze'))->assertForbidden();
    $this->post(route('admin.call_freeze.deactivate', $freeze->id))->assertForbidden();

    $admin->assignRole('admin');
    $this->actingAs($admin->fresh())->withSession(['mfa_pending' => true])
        ->post(route('admin.call_freeze.deactivate', $freeze->id))->assertRedirect(route('mfa'));
    $tenant->forceFill(['access_generation' => 1])->save();
    $this->post(route('admin.call_freeze.deactivate', $freeze->id))->assertRedirect(route('login'));

    $this->assertDatabaseCount('call_freezes', 1);
    $this->assertDatabaseCount('audit_logs', 0);
    expect($freeze->fresh()->active)->toBeTrue();
});

it('keeps the prior outbound routes and freeze state when FreeSWITCH rejects the reload', function () {
    [$tenant, $admin] = makeAdminWithTenant();
    $gateway = seedFreezeGateway($tenant);
    OutboundRoute::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic outbound',
        'trunk_id' => $gateway->id, 'dial_pattern' => '7001', 'priority' => 10, 'enabled' => true,
    ]);
    $configPath = sys_get_temp_dir().'/freeze-failure-'.Str::uuid();
    File::makeDirectory($configPath);
    config(['nexvary.freeswitch.conf_dir' => $configPath]);
    $this->mock(FreeSwitchService::class)->shouldReceive('reloadDialplan')->times(3)->andReturn(true, false, true);

    try {
        $outbound = app(OutboundRouteProvisioningService::class);
        $outbound->reconcile($tenant->id, $tenant->sipDomain());
        $path = "$configPath/dialplan/{$tenant->sipDomain()}/nexvary-outbound-routes.xml";
        $before = File::get($path);

        $this->actingAs($admin)->postJson(route('admin.call_freeze.tenant'), [
            'tenant_id' => $tenant->id, 'reason' => 'Synthetic rejection case',
        ])->assertStatus(503);

        $this->assertDatabaseCount('call_freezes', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        expect(File::get($path))->toBe($before)->toContain('application="bridge"');
    } finally {
        File::deleteDirectory($configPath);
    }
});
