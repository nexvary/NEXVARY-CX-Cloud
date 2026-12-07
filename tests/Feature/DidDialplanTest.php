<?php

use App\Models\Did;
use App\Models\Extension;
use App\Models\InboundRoute;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

function makeDidAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

function mockDidServices(): array
{
    $pbx    = Mockery::mock(FreeSwitchService::class);
    $config = Mockery::mock(FusionPbxConfigService::class);
    app()->instance(FreeSwitchService::class, $pbx);
    app()->instance(FusionPbxConfigService::class, $config);
    return [$pbx, $config];
}

// ── Create with active routing ────────────────────────────────────────────────

it('writes inbound route when DID is created with enabled + destination_type', function () {
    [$tenant, $user] = makeDidAdmin();
    [$pbx, $config]  = mockDidServices();

    $extId = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1012', 'enabled' => true])->id;

    $config->shouldReceive('reconcileInboundRoute')
           ->once()
           ->withArgs(fn ($route, $enabled, $reload) =>
               isset($route['id'], $route['did'], $route['destination'])
               && $route['did'] === '12125551234'
               && $route['destination'] === '1012'
               && $route['domain'] === $tenant->sipDomain()
               && $route['accept_e164_prefix'] && $enabled && is_callable($reload)
           )->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/dids', [
            'number'           => '+1 (212) 555-1234',
            'destination_type' => 'extension',
            'destination_id'   => $extId,
            'enabled'          => true,
        ])
        ->assertRedirect('/pbx/dids');

    $this->assertDatabaseHas('dids', [
        'number'           => '+1 (212) 555-1234',
        'destination_type' => 'extension',
        'destination_id'   => $extId,
    ]);
});

// ── Create without destination ────────────────────────────────────────────────

it('removes stale route when DID is created without destination_type', function () {
    [$tenant, $user] = makeDidAdmin();
    [$pbx, $config]  = mockDidServices();

    $config->shouldReceive('reconcileInboundRoute')->once()->withArgs(fn ($route, $enabled) => !$enabled)
        ->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/dids', [
            'number'  => '+19175550000',
            'enabled' => false,
        ])
        ->assertRedirect('/pbx/dids');

    $this->assertDatabaseHas('dids', ['number' => '+19175550000']);
});

// ── Update routing ────────────────────────────────────────────────────────────

it('rewrites inbound route when DID destination is updated', function () {
    [$tenant, $user] = makeDidAdmin();
    [$pbx, $config]  = mockDidServices();

    $did = Did::create([
        'tenant_id' => $tenant->id,
        'number'    => '+18005551111',
        'enabled'   => false,
    ]);

    $newExtId = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1013', 'enabled' => true])->id;

    $config->shouldReceive('reconcileInboundRoute')
           ->once()
           ->withArgs(fn ($route, $enabled) => $route['destination'] === '1013' && $enabled)
           ->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->patch("/pbx/dids/{$did->id}", [
            'number'           => '+18005551111',
            'destination_type' => 'extension',
            'destination_id'   => $newExtId,
            'enabled'          => true,
        ])
        ->assertRedirect('/pbx/dids');
});

// ── Destroy ───────────────────────────────────────────────────────────────────

it('removes the inbound route when a DID is deleted', function () {
    [$tenant, $user] = makeDidAdmin();
    [$pbx, $config]  = mockDidServices();

    $did = Did::create([
        'tenant_id' => $tenant->id,
        'number'    => '+13125559999',
        'enabled'   => true,
    ]);

    $config->shouldReceive('reconcileInboundRoute')
           ->once()
           ->withArgs(fn ($route, $enabled) => $route['id'] === $did->id && !$enabled)
           ->andReturnUsing(fn ($route, $enabled, $reload) => $reload());
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->delete("/pbx/dids/{$did->id}")
        ->assertRedirect('/pbx/dids');

    $this->assertDatabaseMissing('dids', ['id' => $did->id]);
});

it('denies cross-tenant destinations and duplicate normalized active numbers', function () {
    [$tenant, $user] = makeDidAdmin();
    [$other] = makeDidAdmin();
    $ownExtension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $foreignExtension = Extension::factory()->create(['tenant_id' => $other->id, 'enabled' => true]);
    Did::create([
        'tenant_id' => $other->id, 'number' => '15555550199', 'enabled' => true,
        'destination_type' => 'extension', 'destination_id' => $foreignExtension->id,
    ]);
    [$pbx, $config] = mockDidServices();
    $pbx->shouldNotReceive('reloadDialplan');
    $config->shouldNotReceive('reconcileInboundRoute');

    $this->actingAs($user)->postJson('/pbx/dids', [
        'number' => '15555550198', 'destination_type' => 'extension', 'destination_id' => $foreignExtension->id, 'enabled' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('destination_id');
    $this->postJson('/pbx/dids', [
        'number' => '+1 (555) 555-0199', 'destination_type' => 'extension', 'destination_id' => $ownExtension->id, 'enabled' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('number');
    $this->postJson('/pbx/inbound-routes', [
        'name' => 'Conflicting public route', 'did' => '+1 (555) 555-0199', 'destination_type' => 'extension',
        'destination' => $ownExtension->number, 'enabled' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('did');
    $this->assertDatabaseMissing('dids', ['number' => '15555550198']);
    $this->assertDatabaseMissing('dids', ['number' => '+1 (555) 555-0199']);
    $this->assertDatabaseMissing('inbound_routes', ['name' => 'Conflicting public route']);
});

it('rejects a DID that would shadow an already active public inbound route', function () {
    [$tenant, $user] = makeDidAdmin();
    [$other] = makeDidAdmin();
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    InboundRoute::create([
        'tenant_id' => $other->id, 'name' => 'Existing inbound route', 'did' => '15555550197',
        'destination_type' => 'extension', 'destination' => '1002', 'enabled' => true,
    ]);
    [$pbx, $config] = mockDidServices();
    $pbx->shouldNotReceive('reloadDialplan');
    $config->shouldNotReceive('reconcileInboundRoute');
    $this->actingAs($user)->postJson('/pbx/dids', [
        'number' => '+1 (555) 555-0197', 'destination_type' => 'extension', 'destination_id' => $extension->id, 'enabled' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('number');
});

it('restores the previous DID file and record after the running engine rejects a reload', function () {
    [$tenant, $user] = makeDidAdmin();
    $first = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1012', 'enabled' => true]);
    $second = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1013', 'enabled' => true]);
    $dir = sys_get_temp_dir().'/nx-did-'.Str::uuid();
    $pbx = Mockery::mock(FreeSwitchService::class);
    $pbx->shouldReceive('reloadDialplan')->times(3)->andReturn(true, false, true);
    app()->instance(FreeSwitchService::class, $pbx);
    app()->instance(FusionPbxConfigService::class, new FusionPbxConfigService($dir));

    try {
        $original = ['number' => '+1 (555) 555-0199', 'destination_type' => 'extension', 'destination_id' => $first->id, 'enabled' => true];
        $this->actingAs($user)->post('/pbx/dids', $original)->assertRedirect('/pbx/dids');
        $did = Did::where('number', $original['number'])->sole();
        $file = "$dir/dialplan/public/nexvary-inbound-{$did->id}.xml";
        $before = File::get($file);
        expect($before)->toContain('^\\+?15555550199$', '1012 XML '.$tenant->sipDomain());

        $this->patchJson('/pbx/dids/'.$did->id, [...$original, 'destination_id' => $second->id])->assertServiceUnavailable();
        expect($did->fresh()->destination_id)->toBe($first->id)->and(File::get($file))->toBe($before);
    } finally {
        File::deleteDirectory($dir);
    }
});

it('guards individual DID actions without changing routes or their configured destination', function (string $method, string $suffix) {
    [$tenant] = makeDidAdmin();
    [, $foreignAdmin] = makeDidAdmin();
    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $did = Did::create([
        'tenant_id' => $tenant->id, 'number' => '12025550180', 'enabled' => true,
        'destination_type' => 'extension', 'destination_id' => $extension->id,
    ]);
    $before = Did::withoutGlobalScopes()->findOrFail($did->id)->getRawOriginal();
    mockDidServices();

    $uri = "/pbx/dids/{$did->id}$suffix";
    $payload = $method === 'PATCH' ? [
        'number' => '12025550181', 'enabled' => false,
        'destination_type' => 'extension', 'destination_id' => $extension->id,
    ] : [];
    $this->actingAs($member)->json($method, $uri, $payload)->assertForbidden();
    $this->actingAs($foreignAdmin)->json($method, $uri, $payload)->assertNotFound();

    expect(Did::withoutGlobalScopes()->findOrFail($did->id)->getRawOriginal())->toEqual($before);
})->with([
    'detail' => ['GET', ''],
    'edit form' => ['GET', '/edit'],
    'update' => ['PATCH', ''],
    'delete' => ['DELETE', ''],
]);

it('loads DID editing choices and writes routes only for the platform owner’s selected organization', function () {
    [$tenant] = makeDidAdmin();
    [$other] = makeDidAdmin();
    $owner = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1012', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $other->id, 'number' => '1012', 'enabled' => true]);
    $gateway = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Own gateway', 'sip_host' => 'own.example.test']);
    $foreignGateway = Trunk::create(['tenant_id' => $other->id, 'name' => 'Other gateway', 'sip_host' => 'other.example.test']);
    $foreignDid = Did::create(['tenant_id' => $other->id, 'number' => '12025550188']);
    [, $config] = mockDidServices();
    $config->shouldReceive('reconcileInboundRoute')->once()->withArgs(fn ($route, $enabled) =>
        $enabled && $route['domain'] === $tenant->sipDomain() && $route['destination'] === $extension->number);

    $this->actingAs($owner)->getJson(route('pbx.dids.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $tenant->id]);
    $this->get(route('pbx.dids.create'))->assertInertia(fn ($page) => $page->component('PBX/DIDs/Form')
        ->has('trunks', 1)->where('trunks.0.id', $gateway->id)
        ->has('destinations.extension', 1)->where('destinations.extension.0.id', $extension->id));
    $this->getJson(route('pbx.dids.edit', $foreignDid))->assertNotFound();
    $this->deleteJson(route('pbx.dids.destroy', $foreignDid))->assertNotFound();

    $fields = ['number' => '12025550189', 'destination_type' => 'extension', 'destination_id' => $extension->id, 'enabled' => true];
    $this->postJson(route('pbx.dids.store'), $fields + ['trunk_id' => $foreignGateway->id])
        ->assertUnprocessable()->assertJsonValidationErrors('trunk_id');
    $this->post(route('pbx.dids.store'), $fields + ['trunk_id' => $gateway->id])->assertRedirect();
    $own = Did::forTenant($tenant->id)->sole();
    $this->get(route('pbx.dids.show', $own))->assertInertia(fn ($page) => $page->component('PBX/DIDs/Form')
        ->where('readonly', true)->where('did.id', $own->id));
});
