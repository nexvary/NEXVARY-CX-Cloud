<?php

/**
 * Stage 1 PBX Foundation — Domain-Based Multi-Tenancy Tests
 *
 * Verifies the four Stage 1 capabilities:
 *   1A. Domain-based multi-tenancy (isolated SIP contexts per tenant)
 *   1B. Working SIP extensions (create, update, disable, delete)
 *   1C. SIP trunks and DID routing
 *   1D. Real inbound and outbound routing (RouteController persistence)
 *
 * Tests use mocked FreeSWITCH services to avoid requiring a live PBX.
 * The domain isolation assertions verify that FreeSWITCH config paths
 * use the per-tenant SIP domain, not the shared "default" context.
 */

use App\Models\Did;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\InboundRoute;
use App\Models\OutboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

// ── Helpers ───────────────────────────────────────────────────────────────────

/**
 * Create a tenant with a named SIP domain and an admin user.
 * Returns [$tenant, $user, $domain].
 */
function makeIsolatedTenant(string $sipDomain): array
{
    $tenant = Tenant::factory()->create();
    $domain = Domain::create([
        'tenant_id' => $tenant->id,
        'name'      => $sipDomain,
        'type'      => 'sip',
        'enabled'   => true,
        'verified'  => true,
    ]);
    $tenant->update(['primary_domain_id' => $domain->id]);

    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));

    return [$tenant, $user, $domain];
}

function mockExtServices(): array
{
    $pbx    = Mockery::mock(FreeSwitchService::class);
    $config = Mockery::mock(FusionPbxConfigService::class);
    $pbx->shouldReceive('extensionDirectoryContains')->andReturn(true)->byDefault();
    $config->shouldReceive('withExtensionLock')->andReturnUsing(fn (Closure $operation) => $operation())->byDefault();
    $config->shouldReceive('snapshotExtensionConfig')->andReturn(null)->byDefault();
    $config->shouldReceive('readPendingExtensionOperation')->andReturn(null)->byDefault();
    $config->shouldReceive('recordExtensionOperation')->andReturn(null)->byDefault();
    $config->shouldReceive('clearExtensionOperation')->andReturn(null)->byDefault();
    app()->instance(FreeSwitchService::class, $pbx);
    app()->instance(FusionPbxConfigService::class, $config);
    return [$pbx, $config];
}

// ═══════════════════════════════════════════════════════════════════════════════
// 1A — Domain-based multi-tenancy
// ═══════════════════════════════════════════════════════════════════════════════

it('1A: Tenant::sipDomain() returns the primary SIP domain name', function () {
    [$tenant,, $domain] = makeIsolatedTenant('company-a.nexvary.cloud');
    expect($tenant->sipDomain())->toBe('company-a.nexvary.cloud');
});

it('1A: Tenant::sipDomain() falls back to slug.pbx when no domain is configured', function () {
    $tenant = Tenant::factory()->create(['slug' => 'acme-test']);
    expect($tenant->sipDomain())->toBe('acme-test.pbx');
});

it('1A: two tenants can each create extension 1001 without DB conflict', function () {
    [$tenantA, $userA] = makeIsolatedTenant('company-a.pbx.test');
    [$tenantB, $userB] = makeIsolatedTenant('company-b.pbx.test');

    [$pbx, $config] = mockExtServices();
    $pbx->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $config->shouldReceive('ensureDomainDialplanDir')->twice()->andReturn(true);

    $config->shouldReceive('writeExtensionConfig')
        ->once()
        ->withArgs(fn ($ext, $pass, $dom) => $dom === 'company-a.pbx.test');

    $config->shouldReceive('writeExtensionConfig')
        ->once()
        ->withArgs(fn ($ext, $pass, $dom) => $dom === 'company-b.pbx.test');

    $this->actingAs($userA)->post('/pbx/extensions', [
        'number'      => '1001',
        'description' => 'Company A Reception',
    ])->assertRedirect('/pbx/extensions');

    $this->actingAs($userB)->post('/pbx/extensions', [
        'number'      => '1001',
        'description' => 'Company B Reception',
    ])->assertRedirect('/pbx/extensions');

    expect(Extension::withoutGlobalScopes()->where('number', '1001')->count())->toBe(2);
});

it('1A: extension config is written to the per-domain directory path', function () {
    [$tenant, $user] = makeIsolatedTenant('acme.sip.local');
    [$pbx, $config]  = mockExtServices();

    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $config->shouldReceive('ensureDomainDialplanDir')->once()->with('acme.sip.local');
    $config->shouldReceive('writeExtensionConfig')
        ->once()
        ->withArgs(fn ($ext, $pass, $dom) => $dom === 'acme.sip.local');

    $this->actingAs($user)->post('/pbx/extensions', [
        'number'      => '2001',
        'description' => 'Acme Sales',
    ])->assertRedirect('/pbx/extensions');
});

it('1A: tenant A cannot see tenant B extensions via Eloquent (TenantScope)', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.sip.test');
    [$tenantB,]        = makeIsolatedTenant('b.sip.test');

    Extension::withoutGlobalScopes()->create([
        'id'          => \Illuminate\Support\Str::uuid(),
        'tenant_id'   => $tenantB->id,
        'number'      => '5555',
        'description' => 'Tenant B private',
        'enabled'     => true,
        'sip_password'=> hash('sha256', 'secret'),
    ]);

    $this->actingAs($userA);
    expect(Extension::where('number', '5555')->get())->toBeEmpty();
});

it('1A: cross-tenant route model binding returns 404', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.pbx.test');
    [$tenantB, $userB] = makeIsolatedTenant('b.pbx.test');

    // Create extension in tenant B's scope
    $extB = Extension::withoutGlobalScopes()->create([
        'id'          => \Illuminate\Support\Str::uuid(),
        'tenant_id'   => $tenantB->id,
        'number'      => '9999',
        'sip_password'=> hash('sha256', 'pass'),
        'enabled'     => true,
    ]);

    // Tenant A trying to edit tenant B's extension → 404
    $this->actingAs($userA)
        ->get("/pbx/extensions/{$extB->id}/edit")
        ->assertNotFound();
});

// ═══════════════════════════════════════════════════════════════════════════════
// 1B — Working SIP extensions
// ═══════════════════════════════════════════════════════════════════════════════

it('1B: creates extension with tenant-scoped unique validation', function () {
    [$tenant, $user] = makeIsolatedTenant('ext.test.local');
    [$pbx, $config]  = mockExtServices();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $config->shouldReceive('ensureDomainDialplanDir')->once();
    $config->shouldReceive('writeExtensionConfig')->once();

    $this->actingAs($user)->post('/pbx/extensions', [
        'number' => '1001',
    ])->assertRedirect('/pbx/extensions');

    $this->assertDatabaseHas('extensions', [
        'number'    => '1001',
        'tenant_id' => $tenant->id,
    ]);
});

it('1B: rejects duplicate extension number within same tenant', function () {
    [$tenant, $user] = makeIsolatedTenant('dup.test.local');
    [$pbx, $config]  = mockExtServices();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $config->shouldReceive('ensureDomainDialplanDir')->once();
    $config->shouldReceive('writeExtensionConfig')->once();

    $this->actingAs($user)->post('/pbx/extensions', ['number' => '2002'])
        ->assertRedirect('/pbx/extensions');

    $this->actingAs($user)->post('/pbx/extensions', ['number' => '2002'])
        ->assertSessionHasErrors('number');
});

it('1B: deletes extension config from per-domain path', function () {
    [$tenant, $user] = makeIsolatedTenant('del.test.local');
    [$pbx, $config]  = mockExtServices();

    $ext = Extension::withoutGlobalScopes()->create([
        'id'          => \Illuminate\Support\Str::uuid(),
        'tenant_id'   => $tenant->id,
        'number'      => '3003',
        'sip_password'=> hash('sha256', 'pw'),
        'enabled'     => true,
    ]);

    $config->shouldReceive('deleteExtensionConfig')
        ->once()
        ->withArgs(fn ($e, $dom) => $e->id === $ext->id && $dom === 'del.test.local');
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $pbx->shouldReceive('extensionDirectoryContains')->once()->with($ext->number, 'del.test.local')->andReturn(false);
    $pbx->shouldReceive('revokeRegistrations')->once()->with($ext->number, 'del.test.local')->andReturn(true);

    $this->actingAs($user)->delete("/pbx/extensions/{$ext->id}")
        ->assertRedirect('/pbx/extensions');

    // Extension uses hard delete (no SoftDeletes trait)
    $this->assertDatabaseMissing('extensions', ['id' => $ext->id]);
});

it('1B: disabling an extension removes its FreeSWITCH directory entry', function () {
    [$tenant, $user] = makeIsolatedTenant('disable.test.local');
    [$pbx, $config]  = mockExtServices();

    $ext = Extension::withoutGlobalScopes()->create([
        'id'          => \Illuminate\Support\Str::uuid(),
        'tenant_id'   => $tenant->id,
        'number'      => '4004',
        'sip_password'=> hash('sha256', 'pw'),
        'enabled'     => true,
    ]);

    $config->shouldReceive('deleteExtensionConfig')
        ->once()
        ->withArgs(fn ($e, $dom) => $dom === 'disable.test.local');
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $pbx->shouldReceive('extensionDirectoryContains')->once()->with($ext->number, 'disable.test.local')->andReturn(false);
    $pbx->shouldReceive('revokeRegistrations')->once()->with($ext->number, 'disable.test.local')->andReturn(true);

    $this->actingAs($user)
        ->post("/pbx/extensions/{$ext->id}/enabled", ['enabled' => false])
        ->assertOk()
        ->assertJson(['ok' => true, 'enabled' => false]);
});

// ═══════════════════════════════════════════════════════════════════════════════
// 1C — SIP trunks and DIDs
// ═══════════════════════════════════════════════════════════════════════════════

it('1C: trunk name must be unique within tenant', function () {
    [$tenant, $user] = makeIsolatedTenant('trunk.test.local');
    [$pbx, $config]  = mockExtServices();

    $config->shouldNotReceive('writeTrunkConfig');
    $pbx->shouldNotReceive('reloadSipProfiles');

    $this->actingAs($user)->post('/pbx/trunks', [
        'name'      => 'Primary SIP',
        'auth_mode' => 'credential',
        'sip_host'  => 'sip.provider.com',
        'username'  => 'user1',
    ])->assertRedirect('/pbx/trunks');

    $this->actingAs($user)->post('/pbx/trunks', [
        'name'      => 'Primary SIP',
        'auth_mode' => 'credential',
        'sip_host'  => 'sip.provider.com',
        'username'  => 'user2',
    ])->assertSessionHasErrors('name');
});

it('1C: DID inbound route is written with tenant domain context', function () {
    [$tenant, $user] = makeIsolatedTenant('did.test.local');
    [$pbx, $config]  = mockExtServices();

    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1012', 'enabled' => true]);

    $config->shouldReceive('reconcileInboundRoute')
        ->once()
        ->withArgs(fn ($route, $enabled) =>
            $route['domain'] === 'did.test.local'
            && $route['did'] === '12125551234'
            && $route['destination'] === $extension->number && $enabled
        )->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)->post('/pbx/dids', [
        'number'           => '+1 (212) 555-1234',
        'destination_type' => 'extension',
        'destination_id'   => $extension->id,
        'enabled'          => true,
    ])->assertRedirect('/pbx/dids');
});

it('1C: tenant B DID route is not visible to tenant A', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.did.test');
    [$tenantB,]        = makeIsolatedTenant('b.did.test');

    Did::withoutGlobalScopes()->create([
        'id'        => \Illuminate\Support\Str::uuid(),
        'tenant_id' => $tenantB->id,
        'number'    => '+19995550000',
        'enabled'   => true,
    ]);

    $this->actingAs($userA);
    expect(Did::where('number', '+19995550000')->get())->toBeEmpty();
});

// ═══════════════════════════════════════════════════════════════════════════════
// 1D — Real inbound and outbound routing
// ═══════════════════════════════════════════════════════════════════════════════

it('1D: creates inbound route and writes FS config', function () {
    [$tenant, $user] = makeIsolatedTenant('routes.test.local');
    [$pbx, $config]  = mockExtServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Provider',
        'auth_mode' => 'credential',
        'sip_host'  => 'sip.prov.com',
        'enabled'   => true,
    ]);

    $config->shouldReceive('reconcileInboundRoute')
        ->once()
        ->withArgs(fn ($r, $enabled) => $enabled &&
            $r['domain'] === 'routes.test.local'
            && $r['destination'] === '1001'
        )->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)->post('/pbx/inbound-routes', [
        'name'             => 'Main Line',
        'did'              => '+15551234567',
        'destination_type' => 'extension',
        'destination'      => '1001',
        'trunk_id'         => $trunk->id,
        'priority'         => 10,
        'enabled'          => true,
    ])->assertRedirect('/pbx/inbound-routes');

    $this->assertDatabaseHas('inbound_routes', [
        'name'        => 'Main Line',
        'destination' => '1001',
        'tenant_id'   => $tenant->id,
    ]);
});

it('1D: creates outbound route scoped to tenant domain', function () {
    [$tenant, $user] = makeIsolatedTenant('outbound.test.local');
    [$pbx, $config]  = mockExtServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Outbound Provider',
        'auth_mode' => 'credential',
        'sip_host'  => 'out.prov.com',
        'enabled'   => true,
    ]);

    $config->shouldReceive('reconcileOutboundRoutes')
        ->once()
        ->withArgs(fn ($domain, $routes) => $domain === 'outbound.test.local'
            && count($routes) === 1
            && $routes[0]['pattern'] === '^1[2-9]\d{9}$'
            && str_contains($routes[0]['gateway'], $trunk->id)
        )->andReturnUsing(fn ($domain, $routes, $legacyIds, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)->post('/pbx/outbound-routes', [
        'name'         => 'US Local',
        'dial_pattern' => '^1[2-9]\d{9}$',
        'trunk_id'     => $trunk->id,
        'priority'     => 10,
        'enabled'      => true,
    ])->assertRedirect('/pbx/outbound-routes');

    $this->assertDatabaseHas('outbound_routes', [
        'name'       => 'US Local',
        'tenant_id'  => $tenant->id,
    ]);
});

it('1D: inbound route index returns only own tenant routes', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.routes.test');
    [$tenantB,]        = makeIsolatedTenant('b.routes.test');

    InboundRoute::withoutGlobalScopes()->create([
        'id'               => \Illuminate\Support\Str::uuid(),
        'tenant_id'        => $tenantA->id,
        'name'             => 'Route A',
        'destination_type' => 'extension',
        'destination'      => '1001',
        'enabled'          => true,
    ]);
    InboundRoute::withoutGlobalScopes()->create([
        'id'               => \Illuminate\Support\Str::uuid(),
        'tenant_id'        => $tenantB->id,
        'name'             => 'Route B',
        'destination_type' => 'extension',
        'destination'      => '2001',
        'enabled'          => true,
    ]);

    $this->actingAs($userA)
        ->get('/pbx/inbound-routes')
        ->assertOk()
        ->assertInertia(fn ($page) =>
            $page->has('routes', 1)
                 ->where('routes.0.name', 'Route A')
        );
});

it('1D: deletes inbound route and removes FS config', function () {
    [$tenant, $user] = makeIsolatedTenant('del-route.test.local');
    [$pbx, $config]  = mockExtServices();

    $route = InboundRoute::withoutGlobalScopes()->create([
        'id'               => \Illuminate\Support\Str::uuid(),
        'tenant_id'        => $tenant->id,
        'name'             => 'To Delete',
        'destination_type' => 'extension',
        'destination'      => '1001',
        'enabled'          => true,
    ]);

    $config->shouldReceive('reconcileInboundRoute')
        ->once()
        ->withArgs(fn ($r, $enabled) => !$enabled && $r['id'] === $route->id)
        ->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->delete("/pbx/inbound-routes/{$route->id}")
        ->assertRedirect('/pbx/inbound-routes');

    $this->assertDatabaseMissing('inbound_routes', ['id' => $route->id]);
});

it('1D: outbound route name must be unique within tenant', function () {
    [$tenant, $user] = makeIsolatedTenant('unique-route.test.local');
    [$pbx, $config]  = mockExtServices();

    $config->shouldReceive('reconcileOutboundRoutes')->once()->andReturnUsing(fn ($domain, $routes, $legacyIds, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)->post('/pbx/outbound-routes', [
        'name'         => 'Primary',
        'dial_pattern' => '.*',
        'enabled'      => true,
    ])->assertRedirect('/pbx/outbound-routes');

    $this->actingAs($user)->post('/pbx/outbound-routes', [
        'name'         => 'Primary',
        'dial_pattern' => '[0-9]+',
        'enabled'      => true,
    ])->assertSessionHasErrors('name');
});

it('1D: cross-tenant route access returns 404', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.rt.test');
    [$tenantB,]        = makeIsolatedTenant('b.rt.test');

    $routeB = OutboundRoute::withoutGlobalScopes()->create([
        'id'           => \Illuminate\Support\Str::uuid(),
        'tenant_id'    => $tenantB->id,
        'name'         => 'B Route',
        'dial_pattern' => '.*',
        'enabled'      => true,
    ]);

    $this->actingAs($userA)
        ->get("/pbx/outbound-routes/{$routeB->id}/edit")
        ->assertNotFound();
});

it('keeps the :dataset rule and its published file consistent when enabling and disabling it', function (string $direction) {
    [$tenant, $user] = makeIsolatedTenant('route-state.test');
    $root = sys_get_temp_dir().'/nexvary-route-'.\Illuminate\Support\Str::uuid();
    config(['nexvary.freeswitch.conf_dir' => $root]);
    $this->mock(FreeSwitchService::class)
        ->shouldReceive('reloadDialplan')->times(5)->andReturn(true, true, false, true, true);

    $url = "/pbx/{$direction}-routes";
    $table = "{$direction}_routes";
    $payload = ['name' => 'Lifecycle fixture', 'enabled' => false] + ($direction === 'inbound'
        ? ['did' => '15555550123', 'destination_type' => 'extension', 'destination' => '1001']
        : ['dial_pattern' => '15555550123']);

    try {
        $this->actingAs($user)->post($url, $payload)->assertRedirect($url);
        $id = \Illuminate\Support\Facades\DB::table($table)->where('tenant_id', $tenant->id)->value('id');
        $context = $direction === 'inbound' ? 'public' : 'route-state.test';
        $path = $direction === 'inbound'
            ? "$root/dialplan/$context/nexvary-inbound-$id.xml"
            : "$root/dialplan/$context/nexvary-outbound-routes.xml";
        expect(is_file($path))->toBeFalse();

        $this->patch("$url/$id", array_replace($payload, ['enabled' => true]))->assertRedirect($url);
        $activeXml = file_get_contents($path);
        expect($activeXml)->toContain('15555550123');
        if ($direction === 'outbound') {
            $legacy = "$root/dialplan/default/nexvary-outbound-$id.xml";
            \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($legacy));
            file_put_contents($legacy, $activeXml);
        }

        $this->patch("$url/$id", $payload)->assertServiceUnavailable();
        expect(file_get_contents($path))->toBe($activeXml);
        $this->assertDatabaseHas($table, ['id' => $id, 'enabled' => true]);
        if (isset($legacy)) {
            expect(file_get_contents($legacy))->toBe($activeXml);
        }

        $this->patch("$url/$id", $payload)->assertRedirect($url);
        expect(is_file($path))->toBeFalse();
        if (isset($legacy)) {
            expect(is_file($legacy))->toBeFalse();
        }
        $this->assertDatabaseHas($table, ['id' => $id, 'enabled' => false]);
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
})->with(['inbound', 'outbound']);

it('publishes tenant outbound gateways in priority order and migrates only the owning legacy files', function () {
    [$tenant, $user] = makeIsolatedTenant('fallback.test.local');
    [$other] = makeIsolatedTenant('other-fallback.test.local');
    $root = sys_get_temp_dir().'/nexvary-fallback-'.\Illuminate\Support\Str::uuid();
    config(['nexvary.freeswitch.conf_dir' => $root]);
    $this->mock(FreeSwitchService::class)->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $trunks = collect(['Primary', 'Secondary'])->map(fn ($name) => Trunk::create([
        'tenant_id' => $tenant->id, 'name' => $name, 'auth_mode' => 'ip_acl',
        'sip_host' => '127.0.0.1', 'enabled' => true,
    ]));
    [$primary, $secondary] = $trunks->all();
    $payload = ['dial_pattern' => '998([0-9]{3})', 'enabled' => true];
    $existing = OutboundRoute::create($payload + [
        'tenant_id' => $tenant->id, 'name' => 'Older secondary', 'trunk_id' => $secondary->id, 'priority' => 20,
    ]);
    $foreign = OutboundRoute::create($payload + ['tenant_id' => $other->id, 'name' => 'Foreign route', 'priority' => 1]);
    $directory = "$root/dialplan/fallback.test.local";
    $oldLocal = "$directory/nexvary-outbound-{$existing->id}.xml";
    $oldDefault = "$root/dialplan/default/nexvary-outbound-{$existing->id}.xml";
    $foreignDefault = "$root/dialplan/default/nexvary-outbound-{$foreign->id}.xml";

    try {
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($oldDefault));
        foreach ([$oldLocal, $oldDefault, $foreignDefault] as $legacy) {
            file_put_contents($legacy, '<include/>');
        }

        $this->actingAs($user)->post('/pbx/outbound-routes', $payload + [
            'name' => 'New primary', 'priority' => 10, 'trunk_id' => $primary->id,
        ])->assertRedirect('/pbx/outbound-routes');

        $xml = file_get_contents("$directory/nexvary-outbound-routes.xml");
        $primaryBridge = 'sofia/gateway/nexvary-'.$primary->id.'/$1';
        $secondaryBridge = 'sofia/gateway/nexvary-'.$secondary->id.'/$1';
        expect($xml)->toContain($primaryBridge, $secondaryBridge, 'continue="true"', 'continue_on_fail=INVALID_GATEWAY')
            ->not->toContain($foreign->id, 'USER_BUSY');
        expect(substr_count($xml, 'CALL_REJECTED'))->toBe(1);
        $parsed = simplexml_load_string($xml);
        expect((string) $parsed->extension[0]->condition[1]->action[1]['data'])->toBe('CALL_REJECTED');
        foreach ([$primary, $secondary] as $index => $trunk) {
            $actions = collect(iterator_to_array($parsed->extension[$index + 1]->condition->action, false))
                ->map(fn ($action) => (string) $action['data'])->all();
            expect(array_slice($actions, -2))->toBe([
                "nexvary_gateway_id={$trunk->id}", "sofia/gateway/nexvary-{$trunk->id}/\$1",
            ]);
        }
        expect(strpos($xml, $primaryBridge))->toBeLessThan(strpos($xml, $secondaryBridge));
        expect(is_file($oldLocal))->toBeFalse();
        expect(is_file($oldDefault))->toBeFalse();
        expect(file_get_contents($foreignDefault))->toBe('<include/>');
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
});

// ═══════════════════════════════════════════════════════════════════════════════
// Security hardening — tenant-scoped trunk validation & routing fixes
// ═══════════════════════════════════════════════════════════════════════════════

it('SEC: cannot reference another tenant\'s trunk in an inbound route', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.sec.test');
    [$tenantB,]        = makeIsolatedTenant('b.sec.test');

    // Trunk belonging to tenant B
    $trunkB = Trunk::create([
        'tenant_id' => $tenantB->id,
        'name'      => 'B Trunk',
        'auth_mode' => 'credential',
        'sip_host'  => 'sip.b.test',
        'enabled'   => true,
    ]);

    $this->actingAs($userA)->post('/pbx/inbound-routes', [
        'name'             => 'Attack Route',
        'did'              => '+15559999999',
        'destination_type' => 'extension',
        'destination'      => '1001',
        'trunk_id'         => $trunkB->id,  // cross-tenant trunk
        'enabled'          => true,
    ])->assertSessionHasErrors('trunk_id');
});

it('SEC: cannot reference another tenant\'s trunk in an outbound route', function () {
    [$tenantA, $userA] = makeIsolatedTenant('a.sec2.test');
    [$tenantB,]        = makeIsolatedTenant('b.sec2.test');

    $trunkB = Trunk::create([
        'tenant_id' => $tenantB->id,
        'name'      => 'B Outbound Trunk',
        'auth_mode' => 'credential',
        'sip_host'  => 'out.b.test',
        'enabled'   => true,
    ]);

    $this->actingAs($userA)->post('/pbx/outbound-routes', [
        'name'         => 'Attack Outbound',
        'dial_pattern' => '.*',
        'trunk_id'     => $trunkB->id,  // cross-tenant trunk
        'enabled'      => true,
    ])->assertSessionHasErrors('trunk_id');
});

it('SEC: outbound route with no capture group passes the dialed number', function (string $pattern) {
    $service = app(\App\Services\PBX\FusionPbxConfigService::class);
    $method  = (new \ReflectionClass($service))->getMethod('renderOutboundRouteXml');
    $method->setAccessible(true);
    $xml = $method->invoke($service, [
        'id'      => 'test-uuid',
        'pattern' => $pattern,
        'gateway' => 'nexvary-gw1',
        'prefix'  => '',
        'domain'  => 'acme.test',
    ]);
    expect($xml)->toContain('sofia/gateway/nexvary-gw1/${destination_number}"')
                ->not->toContain('$1');
})->with(['.*', '^(?:998)[0-9]{3}$']);

it('SEC: outbound route with capture group uses $1', function () {
    // Pattern '^9(\d+)$' captures digits after prefix 9: bridge must use $1
    $service = app(\App\Services\PBX\FusionPbxConfigService::class);
    $method  = (new \ReflectionClass($service))->getMethod('renderOutboundRouteXml');
    $method->setAccessible(true);
    $xml = $method->invoke($service, [
        'id'      => 'test-uuid2',
        'pattern' => '^9(\d+)$',
        'gateway' => 'nexvary-gw1',
        'prefix'  => '',
        'domain'  => 'acme.test',
    ]);
    expect($xml)->toContain('sofia/gateway/nexvary-gw1/$1"');
});

it('SEC: invalid dial pattern is rejected on create', function () {
    [$tenant, $user] = makeIsolatedTenant('pat.test.local');
    mockExtServices();

    $this->actingAs($user)->post('/pbx/outbound-routes', [
        'name'         => 'Bad Pattern',
        'dial_pattern' => '(unclosed',  // invalid regex
        'enabled'      => true,
    ])->assertSessionHasErrors('dial_pattern');
});

it('SEC: DID number is globally unique across tenants', function () {
    // A public telephone number must never be assigned to two tenants.
    // The DB has a global unique constraint (dids_number_unique); the controller
    // must validate before hitting it, returning a 422 with errors on 'number'.
    [$tenantA, $userA] = makeIsolatedTenant('a.did.sec.test');
    [$tenantB, $userB] = makeIsolatedTenant('b.did.sec.test');
    [$pbxA, $configA]  = mockExtServices();

    $configA->shouldReceive('reconcileInboundRoute')->once()->withArgs(fn ($route, $enabled) => !$enabled)
        ->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbxA->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($userA)->post('/pbx/dids', [
        'number'  => '+12125550000',
        'enabled' => false,
    ])->assertRedirect('/pbx/dids');

    [$pbxB, $configB] = mockExtServices();
    // Tenant B must NOT be allowed to claim the same number
    $this->actingAs($userB)->post('/pbx/dids', [
        'number'  => '+12125550000',
        'enabled' => false,
    ])->assertSessionHasErrors('number');
});

it('SEC: extension without tenant uses no-tenant domain, not shared default', function () {
    $service = app(\App\Services\PBX\ExtensionService::class);
    $ext     = new \App\Models\Extension(['number' => '5000', 'tenant_id' => null]);

    $method = (new \ReflectionClass($service))->getMethod('resolveDomain');
    $method->setAccessible(true);
    $domain = $method->invoke($service, $ext);

    expect($domain)->toBe('no-tenant')
                   ->not->toBe('default');
});
