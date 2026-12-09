<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

// ── Helpers ───────────────────────────────────────────────────────────────────

function makeTrunkAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

function mockPbxServices(): array
{
    $pbx    = Mockery::mock(FreeSwitchService::class);
    $config = Mockery::mock(FusionPbxConfigService::class);
    $config->shouldReceive('withTrunkLock')->andReturnUsing(fn (Trunk $trunk, Closure $operation) => $operation())->byDefault();
    $config->shouldReceive('snapshotTrunkConfig')->andReturn(null)->byDefault();
    $config->shouldReceive('trunkPassword')->andReturn('synthetic-gateway-password')->byDefault();
    app()->instance(FreeSwitchService::class, $pbx);
    app()->instance(FusionPbxConfigService::class, $config);
    return [$pbx, $config];
}

// ── Create ────────────────────────────────────────────────────────────────────

it('creates an encrypted trunk draft without loading a FreeSWITCH gateway', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $config->shouldNotReceive('writeTrunkConfig');
    $pbx->shouldNotReceive('reloadSipProfiles');

    $response = $this->actingAs($user)
        ->post('/pbx/trunks', [
            'name'      => 'Test Trunk',
            'auth_mode' => 'credential',
            'sip_host'  => 'sip.example.com',
            'username'  => 'testuser',
            'sip_password' => 'draft-secret',
        ]);

    $response->assertRedirect('/pbx/trunks');
    $this->assertDatabaseHas('trunks', [
        'name'     => 'Test Trunk',
        'sip_host' => 'sip.example.com',
        'enabled'  => false,
    ]);
    $draft = Trunk::withoutGlobalScopes()->where('name', 'Test Trunk')->firstOrFail();
    expect($draft->sip_secret)->toBe('draft-secret');
    expect($draft->getRawOriginal('sip_secret'))->not->toContain('draft-secret');
    expect($draft->toArray())->not->toHaveKey('sip_secret');
});

it('derives SignalWire sip_host from space_name', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $config->shouldNotReceive('writeTrunkConfig');
    $pbx->shouldNotReceive('reloadSipProfiles');

    $this->actingAs($user)
        ->post('/pbx/trunks', [
            'name'       => 'SW Trunk',
            'auth_mode'  => 'credential',
            'space_name' => 'my-space',
            'username'   => 'swuser',
            'preset_key' => 'signalwire',
        ]);

    $this->assertDatabaseHas('trunks', ['sip_host' => 'my-space.sip.signalwire.com']);
});

// ── Update ────────────────────────────────────────────────────────────────────

it('updates a disabled trunk and stores a replacement password encrypted', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Old Trunk',
        'auth_mode' => 'credential',
        'sip_host'  => 'old.example.com',
        'enabled'   => false,
    ]);

    $config->shouldNotReceive('writeTrunkConfig');
    $pbx->shouldNotReceive('reloadSipProfiles');

    $this->actingAs($user)
        ->patch("/pbx/trunks/{$trunk->id}", [
            'name'         => 'Updated Trunk',
            'auth_mode'    => 'credential',
            'sip_host'     => 'new.example.com',
            'username'     => 'updateduser',
            'sip_password' => 'new-secret',
        ]);

    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'sip_host' => 'new.example.com']);
    expect($trunk->fresh()->sip_secret)->toBe('new-secret');
});

it('renames a trunk without rewriting its gateway or reloading FreeSWITCH', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Stable Trunk',
        'auth_mode' => 'ip_acl',
        'sip_host'  => 'stable.example.com',
        'enabled'   => true,
    ]);

    $config->shouldNotReceive('writeTrunkConfig');
    $pbx->shouldNotReceive('reloadSipProfiles');

    $this->actingAs($user)
        ->patch("/pbx/trunks/{$trunk->id}", [
            'name'      => 'Stable Trunk Renamed',
            'auth_mode' => 'ip_acl',
            'sip_host'  => 'stable.example.com',
        ]);

    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'name' => 'Stable Trunk Renamed']);
});

// ── Destroy ───────────────────────────────────────────────────────────────────

it('deletes a trunk and removes its FreeSWITCH gateway config', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Doomed Trunk',
        'auth_mode' => 'credential',
        'sip_host'  => 'gone.example.com',
        'enabled'   => false,
    ]);

    $config->shouldReceive('snapshotTrunkConfig')->andReturn('<include/>');
    $config->shouldReceive('deleteTrunkConfig')->once()->with(Mockery::on(fn ($t) => $t->id === $trunk->id));
    $pbx->shouldReceive('api')->once()->with("sofia profile external killgw nexvary-{$trunk->id}")->andReturn('+OK');
    $pbx->shouldNotReceive('reloadSipProfiles');

    $this->actingAs($user)
        ->delete("/pbx/trunks/{$trunk->id}")
        ->assertRedirect('/pbx/trunks');

    $this->assertDatabaseMissing('trunks', ['id' => $trunk->id]);
});

// ── Reload ────────────────────────────────────────────────────────────────────

it('reload uses the correct FreeSWITCH gateway name nexvary-{uuid}', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Reload Test',
        'auth_mode' => 'credential',
        'sip_host'  => 'reload.example.com',
        'enabled'   => true,
    ]);

    $pbx->shouldReceive('reloadGateway')
        ->once()
        ->with("nexvary-{$trunk->id}")
        ->andReturn(true);
    $pbx->shouldReceive('api')->once()->with("sofia status gateway nexvary-{$trunk->id}")
        ->andReturn("Realm\tfailed.example.test\nState\tTRYING\nStatus\tUP\n");

    $this->actingAs($user)
        ->post("/pbx/trunks/{$trunk->id}/reload")
        ->assertOk()
        ->assertExactJson(['ok' => true, 'acknowledged' => true, 'status' => 'TRYING', 'reachability' => 'UP']);
});

it('returns an unsuccessful reconnect with the observed switch state', function (bool $acknowledged, string|false $raw, string $expected) {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config] = mockPbxServices();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Synthetic gateway', 'auth_mode' => 'credential',
        'sip_host' => 'reconnect.example.test', 'enabled' => true,
    ]);
    $config->shouldNotReceive('writeTrunkConfig');
    $pbx->shouldReceive('reloadGateway')->once()->with("nexvary-{$trunk->id}")->andReturn($acknowledged);
    $pbx->shouldReceive('api')->once()->with("sofia status gateway nexvary-{$trunk->id}")->andReturn($raw);

    $this->actingAs($user)->postJson("/pbx/trunks/{$trunk->id}/reload")->assertServiceUnavailable()
        ->assertJson(['ok' => false, 'acknowledged' => $acknowledged, 'status' => $expected]);
    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => true]);
})->with([
    'rejected operation with a visible state' => [false, "State\tFAIL_WAIT\nStatus\tDOWN\n", 'FAIL_WAIT'],
    'switch unavailable after acknowledgement' => [true, false, 'UNAVAILABLE'],
    'gateway missing after acknowledgement' => [true, 'Invalid Gateway!', 'MISSING'],
]);

it('rejects reconnecting a disabled or foreign gateway before contacting FreeSWITCH', function () {
    [$tenant, $owner] = makeTrunkAdmin();
    [, $otherAdmin] = makeTrunkAdmin();
    [$pbx] = mockPbxServices();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Disabled gateway', 'auth_mode' => 'credential',
        'sip_host' => 'reconnect.example.test', 'enabled' => false,
    ]);
    $pbx->shouldNotReceive('reloadGateway');
    $pbx->shouldNotReceive('api');

    $this->actingAs($otherAdmin)->postJson("/pbx/trunks/{$trunk->id}/reload")->assertNotFound();
    $this->actingAs($owner)->postJson("/pbx/trunks/{$trunk->id}/reload")->assertConflict()
        ->assertExactJson(['ok' => false, 'acknowledged' => false, 'status' => 'DISABLED']);
});

// ── Activate / Deactivate (CX02 hardened) ────────────────────────────────────

it('activate writes config, reloads gateway, marks trunk enabled, returns REGED status', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Activate Me',
        'auth_mode' => 'credential',
        'sip_host'  => 'activate.example.com',
        'enabled'   => false,
    ]);

    $config->shouldReceive('writeTrunkConfig')
           ->once()
           ->withArgs(fn ($t) => $t->id === $trunk->id);
    $pbx->shouldReceive('reloadGateway')
        ->once()
        ->with("nexvary-{$trunk->id}")
        ->andReturn(true);
    $pbx->shouldReceive('api')
        ->once()
        ->with("sofia status gateway nexvary-{$trunk->id}")
        ->andReturn("State\tREGED\nStatus\tUP\n");

    $this->actingAs($user)
        ->post("/pbx/trunks/{$trunk->id}/activate")
        ->assertOk()
        ->assertJson(['ok' => true, 'configured' => true, 'enabled' => true, 'status' => 'REGED']);

    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => true]);
});

it('activate rolls back config and returns 503 when ESL is unreachable', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'ESL Down',
        'auth_mode' => 'credential',
        'sip_host'  => 'esl-down.example.com',
        'enabled'   => false,
    ]);

    $config->shouldReceive('writeTrunkConfig')->once();
    $pbx->shouldReceive('reloadGateway')
        ->once()
        ->with("nexvary-{$trunk->id}")
        ->andReturn(false);
    $pbx->shouldReceive('api')->once()->with("sofia profile external killgw nexvary-{$trunk->id}")->andReturn(false);
    // Rollback removes the staged file when no original file existed.
    $config->shouldReceive('restoreTrunkConfig')
           ->once()
           ->withArgs(fn ($t, $snapshot) => $t->id === $trunk->id && $snapshot === null);

    $this->actingAs($user)
        ->post("/pbx/trunks/{$trunk->id}/activate")
        ->assertStatus(503)
        ->assertJson(['ok' => false, 'status' => 'ESL_ERROR', 'enabled' => false]);

    // Trunk must remain disabled in database after ESL failure
    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => false]);
});

it('activate returns UNKNOWN when status query returns no recognizable token', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Unknown Status',
        'auth_mode' => 'credential',
        'sip_host'  => 'unknown.example.com',
        'enabled'   => false,
    ]);

    $config->shouldReceive('writeTrunkConfig')->once();
    $pbx->shouldReceive('reloadGateway')->once()->andReturn(true);
    $pbx->shouldReceive('api')
        ->once()
        ->with("sofia status gateway nexvary-{$trunk->id}")
        ->andReturn(false);

    $this->actingAs($user)
        ->post("/pbx/trunks/{$trunk->id}/activate")
        ->assertOk()
        ->assertJsonFragment(['status' => 'UNKNOWN']);
});

it('deactivate sends killgw, removes config file, marks trunk disabled', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Kill Me',
        'auth_mode' => 'credential',
        'sip_host'  => 'kill.example.com',
        'enabled'   => true,
    ]);

    $pbx->shouldReceive('api')
        ->once()
        ->with("sofia profile external killgw nexvary-{$trunk->id}")
        ->andReturn('+OK');
    $config->shouldReceive('snapshotTrunkConfig')->andReturn('<include/>');
    $config->shouldReceive('deleteTrunkConfig')
           ->once()
           ->withArgs(fn ($t) => $t->id === $trunk->id);

    $this->actingAs($user)
        ->post("/pbx/trunks/{$trunk->id}/deactivate")
        ->assertOk()
        ->assertJson([
            'ok'         => true,
            'configured' => false,
            'enabled'    => false,
            'status'     => 'DISABLED',
            'esl_killgw' => true,
        ]);

    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => false]);
});

it('deactivate still removes config and disables trunk when ESL is unreachable', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'ESL Down Deactivate',
        'auth_mode' => 'credential',
        'sip_host'  => 'esl-down-deact.example.com',
        'enabled'   => true,
    ]);

    // ESL unreachable: api() returns false
    $pbx->shouldReceive('api')
        ->once()
        ->with("sofia profile external killgw nexvary-{$trunk->id}")
        ->andReturn(false);
    $config->shouldReceive('snapshotTrunkConfig')->andReturn('<include/>');
    $config->shouldReceive('deleteTrunkConfig')->once();

    $this->actingAs($user)
        ->post("/pbx/trunks/{$trunk->id}/deactivate")
        ->assertOk()
        ->assertJson(['ok' => true, 'enabled' => false, 'esl_killgw' => false]);

    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => false]);
});

it('activate is blocked for a trunk belonging to a different tenant', function () {
    // Tenant A owns the trunk; Tenant B user tries to activate it
    [$tenantA, $userA] = makeTrunkAdmin();
    [$tenantB, $userB] = makeTrunkAdmin();
    mockPbxServices();

    // Create the trunk under tenantA with no global scope bypass
    $trunk = Trunk::withoutGlobalScopes()->create([
        'tenant_id' => $tenantA->id,
        'name'      => 'Tenant A Trunk',
        'auth_mode' => 'credential',
        'sip_host'  => 'tenant-a.example.com',
        'enabled'   => false,
    ]);

    // TenantScope on model binding: tenantB user will get 404 (scope filters it out)
    $this->actingAs($userB)
        ->post("/pbx/trunks/{$trunk->id}/activate")
        ->assertNotFound();

    // Trunk must remain disabled
    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => false]);
});

// ── Health ────────────────────────────────────────────────────────────────────

it('health uses the correct FreeSWITCH gateway name nexvary-{uuid}', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config]  = mockPbxServices();

    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name'      => 'Health Test',
        'auth_mode' => 'credential',
        'sip_host'  => 'health.example.com',
        'enabled'   => true,
    ]);

    $pbx->shouldReceive('api')
        ->once()
        ->with("sofia status gateway nexvary-{$trunk->id}")
        ->andReturn("State REGED\nStatus UP\nPassword synthetic-never-serialize\n");

    $this->actingAs($user)
        ->get("/pbx/trunks/{$trunk->id}/health")
        ->assertOk()
        ->assertExactJson(['status' => 'REGED', 'reachability' => 'UP']);
});

it('reconciles active gateway edits without replacing its existing SIP password', function (bool $applied) {
    [$tenant, $user] = makeTrunkAdmin();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name' => 'Editable gateway',
        'auth_mode' => 'credential',
        'username' => 'test-user',
        'sip_host' => 'old.example.test',
        'sip_port' => 5070,
        'transport' => 'udp',
        'enabled' => true,
    ]);
    $directory = sys_get_temp_dir() . '/nexvary-trunk-edit-' . Str::uuid();
    $writer = new FusionPbxConfigService($directory);
    $password = 'synthetic "<& gateway secret';
    $writer->writeTrunkConfig($trunk, $password);
    $original = $writer->snapshotTrunkConfig($trunk);
    $gateway = "nexvary-{$trunk->id}";

    $pbx = Mockery::mock(FreeSwitchService::class);
    $pbx->shouldReceive('reloadGateway')->with($gateway)->times($applied ? 1 : 2)
        ->andReturn($applied, true);
    app()->instance(FusionPbxConfigService::class, $writer);
    app()->instance(FreeSwitchService::class, $pbx);

    try {
        $response = $this->actingAs($user)->patch("/pbx/trunks/{$trunk->id}", [
            'name' => $trunk->name,
            'auth_mode' => 'credential',
            'username' => 'test-user',
            'sip_host' => 'new.example.test',
            'sip_port' => 5071,
            'transport' => 'tls',
            'proxy' => 'proxy.example.test',
            'caller_id_in_from' => true,
        ]);
        $xml = $writer->snapshotTrunkConfig($trunk);
        if (!$applied) {
            $response->assertStatus(503);
            expect($xml)->toBe($original);
            expect($trunk->fresh()->sip_host)->toBe('old.example.test');

            return;
        }
        $response->assertRedirect('/pbx/trunks');
        expect($trunk->fresh()->sip_host)->toBe('new.example.test');
        $gatewayXml = simplexml_load_string($xml);
        $parameters = collect($gatewayXml->xpath('/include/gateway/param'))
            ->mapWithKeys(fn ($param) => [(string) $param['name'] => (string) $param['value']]);
        expect($parameters->get('password'))->toBe($password);
        expect($parameters->get('register-proxy'))->toBe('new.example.test:5071');
        expect($parameters->get('proxy'))->toBe('proxy.example.test');
        expect($parameters->get('register-transport'))->toBe('tls');
        expect($parameters->get('caller-id-in-from'))->toBe('true');
        expect(fileperms("{$directory}/sip_profiles/external/nexvary-trunk-{$trunk->id}.xml") & 0777)->toBe(0640);
    } finally {
        File::deleteDirectory($directory);
    }
})->with(['applied' => true, 'rolled back' => false]);

it('adopts a legacy XML gateway secret and restores it on a later activation', function () {
    [$tenant, $user] = makeTrunkAdmin();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id,
        'name' => 'Legacy active gateway',
        'auth_mode' => 'credential',
        'username' => 'lab-user',
        'sip_host' => 'registrar.example.invalid',
        'register' => true,
        'enabled' => true,
    ]);
    $directory = sys_get_temp_dir() . '/nexvary-trunk-cycle-' . Str::uuid();
    $writer = new FusionPbxConfigService($directory);
    $credential = 'synthetic-gateway-credential';
    $writer->writeTrunkConfig($trunk, $credential);
    $gateway = "nexvary-{$trunk->id}";
    $pbx = Mockery::mock(FreeSwitchService::class);
    $pbx->shouldReceive('api')->once()->with("sofia profile external killgw {$gateway}")->andReturn('+OK');
    $pbx->shouldReceive('reloadGateway')->once()->with($gateway)->andReturn(true);
    $pbx->shouldReceive('api')->once()->with("sofia status gateway {$gateway}")->andReturn('TRYING');
    app()->instance(FusionPbxConfigService::class, $writer);
    app()->instance(FreeSwitchService::class, $pbx);

    try {
        $this->actingAs($user)->postJson("/pbx/trunks/{$trunk->id}/deactivate")->assertOk();
        $saved = $trunk->fresh();
        expect($writer->snapshotTrunkConfig($saved))->toBeNull();
        expect($saved->getRawOriginal('sip_secret'))->not->toContain($credential);
        expect($saved->sip_secret)->toBe($credential);
        $this->postJson("/pbx/trunks/{$trunk->id}/activate")->assertOk()->assertJsonMissing(['sip_secret' => $credential]);
        $active = $trunk->fresh();
        expect($active->enabled)->toBeTrue();
        expect($writer->trunkPassword($active, $writer->snapshotTrunkConfig($active)))->toBe($credential);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('scopes native gateway edits to an elevated token and its tenant', function () {
    [$tenant, $user] = makeTrunkAdmin();
    $foreignTenant = Tenant::factory()->create();
    $foreign = Trunk::withoutGlobalScopes()->create([
        'tenant_id' => $foreignTenant->id, 'name' => 'Foreign gateway', 'sip_host' => 'other.example.invalid',
    ]);
    $readToken = $user->createToken('extensions only', ['mobile', 'mobile.extensions.manage'])->plainTextToken;
    $trunksToken = $user->createToken('trunks only', ['mobile', 'mobile.trunks.manage'])->plainTextToken;
    $endpoint = '/api/mobile/v1/trunks';
    $payload = [
        'name' => 'Android draft', 'sip_host' => 'lab.example.invalid', 'auth_mode' => 'credential',
        'username' => 'lab-user', 'sip_password' => 'synthetic-native-secret',
    ];
    $this->withToken($readToken)->postJson($endpoint, $payload)->assertForbidden();
    auth()->forgetGuards();
    $id = $this->withToken($trunksToken)->postJson($endpoint, $payload)->assertCreated()->json('id');
    $this->getJson($endpoint)->assertOk()->assertJsonPath('data.0.id', $id)
        ->assertJsonMissingPath('data.0.sip_secret')->assertJsonMissingPath('data.0.password');
    $this->deleteJson("$endpoint/{$foreign->id}")->assertNotFound();
    expect(Trunk::withoutGlobalScopes()->findOrFail($id)->sip_secret)->toBe('synthetic-native-secret');
});

it('reports a gateway’s observed state, scoped completed calls and posted charges', function () {
    [$tenant, $admin] = makeTrunkAdmin();
    [$foreign, $foreignAdmin] = makeTrunkAdmin();
    [$pbx] = mockPbxServices();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Usage gateway', 'sip_host' => 'gateway.example.test', 'enabled' => true,
    ]);
    $alternate = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Alternate gateway', 'sip_host' => 'alternate.example.test', 'enabled' => true,
    ]);
    $fixture = fn ($owner, array $overrides = []) => CallRecord::create($overrides + [
        'tenant_id' => $owner->id, 'trunk_id' => $trunk->id, 'uuid' => (string) Str::uuid(),
        'caller_id_number' => '1001', 'destination_number' => '1002', 'direction' => 'outbound',
        'started_at' => now()->subHour(), 'answered_at' => now()->subHour(), 'ended_at' => now()->subMinutes(59),
        'billable_seconds' => 30,
    ]);
    $call = $fixture($tenant);
    $fixture($tenant, ['answered_at' => null, 'billable_seconds' => 0]);
    $fixture($tenant, ['ended_at' => now()->subDays(2)]);
    $fixture($tenant, ['ended_at' => null]);
    $foreignRecord = $fixture($foreign);
    $alternateCall = $fixture($tenant, ['trunk_id' => $alternate->id, 'billable_seconds' => 45]);

    foreach ([[$call, $tenant, 'USD', '0.125000'], [$foreignRecord, $foreign, 'EUR', '9.000000'], [$alternateCall, $tenant, 'USD', '0.250000']] as [$record, $owner, $currency, $amount]) {
        $account = BillingAccount::create([
            'tenant_id' => $owner->id, 'name' => 'Synthetic billing', 'type' => 'prepaid', 'currency' => $currency,
        ]);
        DB::table('call_charges')->insert([
            'id' => (string) Str::uuid(), 'call_record_id' => $record->id, 'billing_account_id' => $account->id,
            'rate_table_id' => (string) Str::uuid(), 'rate_id' => (string) Str::uuid(), 'destination' => '1002',
            'prefix_matched' => '1', 'duration_seconds' => 60, 'billable_seconds' => 30, 'rate_per_minute' => '0.25',
            'amount' => $amount, 'currency' => $currency, 'rated_at' => now(),
        ]);
    }

    $calls = $this->mock(\App\Services\PBX\ActiveCallService::class);
    $calls->shouldReceive('readOutboundGatewayCallCount')->with($tenant->id, $trunk->id)->times(3)->andReturn(2, 0, null);
    $calls->shouldReceive('readOutboundGatewayCallCount')->with($tenant->id, $alternate->id)->once()->andReturn(0);
    $url = "/pbx/trunks/{$trunk->id}";
    $pbx->shouldReceive('api')->times(4)->with("sofia status gateway nexvary-{$trunk->id}")
        ->andReturn("State\tREGED\nStatus\tUP\nCallsIN\t3\nCallsOUT\t7\nFailedCallsIN\t1\nFailedCallsOUT\t2\n", "State\tFAIL_WAIT\nStatus\tDOWN\n", false, "State\tREGED\nStatus\tUP\n");
    $pbx->shouldReceive('api')->once()->with("sofia status gateway nexvary-{$alternate->id}")
        ->andReturn("State\tREGED\nStatus\tUP\n");
    $this->actingAs($foreignAdmin)->get($url)->assertNotFound();
    $this->actingAs($admin)->get($url)
        ->assertInertia(fn ($page) => $page->component('PBX/Trunks/Show')->where('trunk.enabled', true)->where('state', 'REGED')->where('reachability', 'UP')
            ->where('metrics.calls', 2)->where('metrics.active_outbound', 2)->where('metrics.answered', 1)->where('metrics.billable_seconds', 30)
            ->where('metrics.switch_counters', ['inbound' => 3, 'outbound' => 7, 'failed_inbound' => 1, 'failed_outbound' => 2])
            ->has('metrics.charges', 1)->where('metrics.charges.0.currency', 'USD')
            ->where('metrics.charges.0.amount', fn ($amount) => bccomp($amount, '0.125', 6) === 0));
    $this->get($url)->assertInertia(fn ($page) => $page->where('trunk.enabled', true)
        ->where('state', 'FAIL_WAIT')->where('reachability', 'DOWN')->where('metrics.calls', 2));
    $this->get("/pbx/trunks/{$alternate->id}")->assertInertia(fn ($page) => $page->where('reachability', 'UP')
        ->where('metrics.calls', 1)->where('metrics.billable_seconds', 45)->has('metrics.charges', 1)
        ->where('metrics.charges.0.amount', fn ($amount) => bccomp($amount, '0.25', 6) === 0));
    $this->get($url)->assertInertia(fn ($page) => $page->where('trunk.enabled', true)
        ->where('state', null)->where('reachability', null)->where('metrics.calls', 2)->where('metrics.switch_counters', null));
    $this->get($url)->assertInertia(fn ($page) => $page->where('trunk.enabled', true)
        ->where('state', 'REGED')->where('reachability', 'UP')->where('metrics.calls', 2));
    $this->assertDatabaseHas('trunks', ['id' => $trunk->id, 'enabled' => true]);
});

it('shows the legacy unassigned gateway without reading unscoped metrics', function () {
    [$pbx] = mockPbxServices();
    $pbx->shouldNotReceive('api');
    $owner = User::factory()->create(['tenant_id' => null]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $trunk = Trunk::create(['name' => 'Unassigned legacy gateway', 'sip_host' => 'gateway.example.test']);

    $this->actingAs($owner)->get("/pbx/trunks/{$trunk->id}")
        ->assertInertia(fn ($page) => $page->component('PBX/Trunks/Show')
            ->where('trunk.id', $trunk->id)->where('metrics', null)->where('state', null));
});

it('guards individual gateway actions before changing a stored gateway or contacting the switch', function (
    string $surface, string $method, string $suffix, string $actor, int $status,
) {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    [$tenant, $admin] = makeTrunkAdmin();
    [, $foreignAdmin] = makeTrunkAdmin();
    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Owned gateway', 'enabled' => true,
        'auth_mode' => 'ip_acl', 'sip_host' => 'trunk.example.test',
    ]);
    $trunk->sip_secret = 'synthetic-retained-credential';
    $trunk->save();
    $before = Trunk::withoutGlobalScopes()->findOrFail($trunk->id)->getRawOriginal();

    // Any attempted FreeSWITCH command or configuration access fails the test.
    app()->instance(FreeSwitchService::class, Mockery::mock(FreeSwitchService::class));
    app()->instance(FusionPbxConfigService::class, Mockery::mock(FusionPbxConfigService::class));

    if ($surface === 'web') {
        $this->actingAs($actor === 'member' ? $member : $foreignAdmin);
        $prefix = '/pbx/trunks';
    } else {
        $tokenOwner = $actor === 'foreign' ? $foreignAdmin : $admin;
        $ability = $actor === 'foreign' ? 'mobile.trunks.manage' : 'mobile.extensions.manage';
        $this->withToken($tokenOwner->createToken('gateway-acl-fixture', ['mobile', $ability])->plainTextToken);
        $prefix = '/api/mobile/v1/trunks';
    }

    $payload = $method === 'PATCH' ? [
        'name' => 'Edited gateway', 'auth_mode' => 'ip_acl', 'sip_host' => 'replacement.example.test',
    ] : [];
    $this->json($method, "$prefix/{$trunk->id}$suffix", $payload)->assertStatus($status);

    $snapshot = Trunk::withoutGlobalScopes()->findOrFail($trunk->id);
    expect($snapshot->getRawOriginal())->toEqual($before);
})->with(function () {
    $actions = [
        'detail' => ['GET', '', false],
        'edit form' => ['GET', '/edit', false],
        'update' => ['PATCH', '', true],
        'delete' => ['DELETE', '', true],
        'reload' => ['POST', '/reload', false],
        'activate' => ['POST', '/activate', true],
        'deactivate' => ['POST', '/deactivate', true],
        'health' => ['GET', '/health', true],
    ];

    foreach ($actions as $name => [$method, $suffix, $mobile]) {
        yield "web $name by a member" => ['web', $method, $suffix, 'member', 403];
        yield "web $name for a foreign record" => ['web', $method, $suffix, 'foreign', 404];
        if ($mobile) {
            yield "mobile $name with an unrelated grant" => ['mobile', $method, $suffix, 'limited', 403];
            yield "mobile $name for a foreign record" => ['mobile', $method, $suffix, 'foreign', 404];
        }
    }
});

it('keeps a synthetic gateway credential available during rotation and restores its earlier ciphertext', function () {
    [$tenant] = makeTrunkAdmin();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Rotation fixture', 'sip_host' => 'gateway.example.test',
    ]);
    $load = fn () => Trunk::withoutGlobalScopes()->findOrFail($trunk->id);
    $originalEncrypter = Trunk::currentEncrypter();
    $old = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
    $new = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
    $credential = Str::random(40);
    $writer = app(FusionPbxConfigService::class);

    try {
        Trunk::encryptUsing($old);
        $trunk->sip_secret = $credential;
        $trunk->saveOrFail();
        $before = $load()->getRawOriginal('sip_secret');

        Trunk::encryptUsing($new);
        expect(fn () => $writer->trunkPassword($load(), null))
            ->toThrow(\Illuminate\Contracts\Encryption\DecryptException::class);

        $new->previousKeys([$old->getKey()]);
        $current = $load();
        expect(hash_equals($credential, $writer->trunkPassword($current, null)))->toBeTrue();
        $current->sip_secret = $current->sip_secret;
        $current->saveOrFail();

        $new->previousKeys([]);
        expect($load()->getRawOriginal('sip_secret'))->not->toBe($before)
            ->and(hash_equals($credential, $writer->trunkPassword($load(), null)))->toBeTrue();

        // Recover the saved ciphertext and its corresponding key together.
        DB::table('trunks')->where('id', $trunk->id)->update(['sip_secret' => $before]);
        Trunk::encryptUsing($old);
        expect(hash_equals($credential, $writer->trunkPassword($load(), null)))->toBeTrue();
    } finally {
        Trunk::encryptUsing($originalEncrypter);
    }
});

it('counts attributed active calls without querying a foreign tenant’s gateway marker', function () {
    [$tenant] = makeTrunkAdmin();
    [$foreign] = makeTrunkAdmin();
    $owned = (string) Str::uuid();
    $other = (string) Str::uuid();
    $gateway = (string) Str::uuid();
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('connect')->twice()->andReturn(true);
    $switch->shouldReceive('readActiveCalls')->twice()->andReturn(
        [['uuid' => $owned], ['uuid' => $other]],
        array_fill(0, 33, ['uuid' => $owned])
    );
    $switch->shouldReceive('api')->once()->with("uuid_getvar {$owned} domain_name")->andReturn($tenant->sipDomain());
    $switch->shouldReceive('api')->once()->with("uuid_getvar {$other} domain_name")->andReturn($foreign->sipDomain());
    $switch->shouldReceive('api')->once()->with("uuid_getvar {$owned} nexvary_gateway_id")->andReturn($gateway);
    $switch->shouldReceive('disconnect')->twice();

    $calls = new \App\Services\PBX\ActiveCallService($switch);
    expect($calls->readOutboundGatewayCallCount($tenant->id, $gateway))->toBe(1)
        ->and($calls->readOutboundGatewayCallCount($tenant->id, $gateway))->toBeNull();
});

it('observes gateway outages and successful connections without a signed-in tenant', function () {
    [$tenant] = makeTrunkAdmin();
    $trunk = Trunk::create([
        'tenant_id' => $tenant->id, 'name' => 'Monitored fixture', 'sip_host' => 'registrar.example.test',
        'enabled' => true, 'register' => true,
    ]);
    $temporary = sys_get_temp_dir().'/nx-gateway-monitor-'.Str::uuid();
    $this->app->useStoragePath($temporary);
    config(['cache.stores.file.path' => "$temporary/cache", 'cache.stores.file.lock_path' => "$temporary/cache"]);
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('probe')->andReturn(true);
    $switch->shouldReceive('disconnect')->times(6);
    $switch->shouldReceive('api')->with('sofia xmlstatus gateway')->times(3)->andReturn(
        '<gateways/>', '<gateways/>',
        "<gateways><gateway><name>nexvary-{$trunk->id}</name><state>REGED</state><status>UP</status></gateway></gateways>",
    );
    $monitor = Mockery::mock(\App\Services\PBX\PbxServiceMonitor::class, [$switch])->makePartial()->shouldAllowMockingProtectedMethods();
    $monitor->shouldReceive('databaseReachable')->andReturn(true);
    $monitor->shouldReceive('redisReachable')->andReturn(true);

    try {
        $monitor->sample();
        $down = $monitor->latest()['services']['sip_gateways'];
        expect($down['up'])->toBeFalse();
        $monitor->sample();
        expect($monitor->latest()['services']['sip_gateways']['alert'])->toBe($down['alert']);
        $monitor->sample();
        expect($monitor->latest()['services']['sip_gateways']['up'])->toBeTrue()
            ->and($monitor->latest()['history'][0]['recovered_at'])->not->toBeNull()
            ->and(Trunk::forTenant($tenant->id)->findOrFail($trunk->id)->last_connection_observed_at)->not->toBeNull();
    } finally {
        File::deleteDirectory($temporary);
    }
});

it('fills documented defaults server-side without silently registering a new gateway', function () {
    [$tenant, $user] = makeTrunkAdmin();
    [$pbx, $config] = mockPbxServices();
    $config->shouldNotReceive('writeTrunkConfig');
    $this->actingAs($user)->post('/pbx/trunks', [
        'name' => 'Telnyx lab draft', 'preset_key' => 'telnyx', 'auth_mode' => 'credential',
        'username' => 'lab', 'sip_password' => 'fixture-only', 'preset_version' => 'spoofed',
    ])->assertRedirect('/pbx/trunks');
    $this->assertDatabaseHas('trunks', [
        'tenant_id' => $tenant->id, 'name' => 'Telnyx lab draft', 'sip_host' => 'sip.telnyx.com',
        'preset_version' => \App\Data\SipProviderPresets::VERSION, 'transport' => 'tls', 'enabled' => false,
    ]);
    $this->postJson('/pbx/trunks', [
        'name' => 'Invalid mode', 'preset_key' => 'telnyx', 'auth_mode' => 'ip_acl',
    ])->assertUnprocessable()->assertJsonValidationErrors('auth_mode');
});
