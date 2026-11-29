<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;

beforeEach(function () {
    $this->tenant  = Tenant::factory()->create();
    $this->user    = User::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->fs = Mockery::mock(FreeSwitchService::class);
    $this->fs->shouldReceive('connect')->andReturn(true)->byDefault();
    $this->fs->shouldReceive('disconnect')->andReturn(null)->byDefault();
    // Default: uuid belongs to our tenant
    $this->fs->shouldReceive('api')
        ->with(Mockery::pattern('/^uuid_getvar .+ domain_name$/'))
        ->andReturnUsing(fn() => $this->tenant->sipDomain())
        ->byDefault();

    $this->service = new ActiveCallService($this->fs);
});

it('holds a call and applies MoH class', function () {
    $uuid = 'test-uuid-hold';

    $this->fs->shouldReceive('setMoh')
        ->once()->with($uuid, 'default')
        ->andReturn(true);
    $this->fs->shouldReceive('holdCall')
        ->once()->with($uuid)
        ->andReturn(true);

    $result = $this->service->hold($uuid, $this->tenant->id, 'default');
    expect($result)->toBeTrue();
});

it('resumes a held call', function () {
    $uuid = 'test-uuid-resume';

    $this->fs->shouldReceive('resumeCall')
        ->once()->with($uuid)
        ->andReturn(true);

    $result = $this->service->resume($uuid, $this->tenant->id);
    expect($result)->toBeTrue();
});

it('performs blind transfer', function () {
    $uuid = 'test-uuid-xfer';

    $this->fs->shouldReceive('transferCall')
        ->once()->with($uuid, '1003', Mockery::type('string'))
        ->andReturn(true);

    $result = $this->service->blindTransfer($uuid, '1003', $this->tenant->id);
    expect($result)->toBeTrue();
});

it('denies hold from a different tenant', function () {
    $other = Tenant::factory()->create();
    $uuid  = 'test-uuid-denied';

    // ESL reports call belongs to other tenant
    $this->fs->shouldReceive('api')
        ->with("uuid_getvar {$uuid} domain_name")
        ->andReturn('other-tenant-' . uniqid() . '.pbx');

    $this->fs->shouldNotReceive('holdCall');

    $result = $this->service->hold($uuid, $this->tenant->id);
    expect($result)->toBeFalse();
});

it('parks a call and returns slot number', function () {
    $uuid = 'test-uuid-park';

    $this->fs->shouldReceive('parkCall')
        ->once()->with($uuid)
        ->andReturn('101');

    $slot = $this->service->park($uuid, $this->tenant->id);
    expect($slot)->toBe('101');
});

it('performed attended transfer bridges two legs', function () {
    $orig    = 'test-uuid-orig';
    $consult = 'test-uuid-consult';

    // Both legs verified as belonging to our tenant
    $this->fs->shouldReceive('api')
        ->with("uuid_getvar {$orig} domain_name")
        ->andReturnUsing(fn() => $this->tenant->sipDomain());
    $this->fs->shouldReceive('api')
        ->with("uuid_getvar {$consult} domain_name")
        ->andReturnUsing(fn() => $this->tenant->sipDomain());
    $this->fs->shouldReceive('attendedTransfer')
        ->once()->with($orig, $consult)
        ->andReturn(true);

    $result = $this->service->attendedTransfer($orig, $consult, $this->tenant->id);
    expect($result)->toBeTrue();
});

it('filters live call details across web, API and the scoped mobile client', function () {
    config(['nexvary.installed' => true]);
    app()->instance(FreeSwitchService::class, $this->fs);
    $own = (string) \Illuminate\Support\Str::uuid();
    $foreign = (string) \Illuminate\Support\Str::uuid();
    $unassigned = (string) \Illuminate\Support\Str::uuid();
    $other = Tenant::factory()->create();

    $this->fs->shouldReceive('getActiveCalls')->andReturn([
        ['uuid' => $own, 'caller_id_number' => '4101'],
        ['uuid' => $foreign, 'caller_id_number' => '5101'],
        ['uuid' => $unassigned, 'caller_id_number' => '6101'],
    ]);
    $this->fs->shouldReceive('api')->with("uuid_getvar {$own} domain_name")->andReturn($this->tenant->sipDomain());
    $this->fs->shouldReceive('api')->with("uuid_getvar {$foreign} domain_name")->andReturn($other->sipDomain());
    $this->fs->shouldReceive('api')->with("uuid_getvar {$unassigned} domain_name")->andReturn(false);

    $this->actingAs($this->user)->get('/call-center/live')
        ->assertInertia(fn ($page) => $page->component('CallCenter/Live')
            ->has('active_calls', 1)->where('active_calls.0.uuid', $own)->where('can_hangup', false));

    $this->getJson('/api/calls/active')->assertOk()->assertJsonCount(1)->assertJsonPath('0.uuid', $own);
    $this->getJson('/api/metrics/live')->assertOk()->assertJsonCount(1, 'active_calls')
        ->assertJsonPath('active_calls.0.uuid', $own);

    $token = $this->user->createToken('test mobile reads', ['mobile'])->plainTextToken;
    auth('web')->logout();
    auth()->forgetGuards();
    $this->withToken($token)->getJson('/api/mobile/v1/calls/active')->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('data.0.uuid', $own);
});

it('requires an administrator and confirmed tenant ownership before ending a live call', function () {
    config(['nexvary.installed' => true]);
    app()->instance(FreeSwitchService::class, $this->fs);
    $own = (string) \Illuminate\Support\Str::uuid();
    $foreign = (string) \Illuminate\Support\Str::uuid();
    $other = Tenant::factory()->create();

    $this->actingAs($this->user)->deleteJson("/call-center/live/{$own}")->assertForbidden();
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $this->fs->shouldReceive('api')->with("uuid_getvar {$foreign} domain_name")->once()->andReturn($other->sipDomain());
    $this->fs->shouldReceive('api')->with("uuid_kill {$foreign}")->never();
    $this->deleteJson("/call-center/live/{$foreign}")->assertNotFound();
    $this->deleteJson('/call-center/live/invalid-id')->assertNotFound();

    $this->fs->shouldReceive('api')->with("uuid_getvar {$own} domain_name")->twice()->andReturn($this->tenant->sipDomain());
    $this->fs->shouldReceive('api')->with("uuid_kill {$own}")->twice()->andReturn('-ERR No such channel', '+OK');
    $this->deleteJson("/call-center/live/{$own}")->assertNotFound();
    $this->deleteJson("/call-center/live/{$own}")->assertOk()->assertExactJson(['ok' => true]);
});

it('scopes listed parking slots and checks both channels before pickup', function () {
    app()->instance(FreeSwitchService::class, $this->fs);
    $retriever = (string) \Illuminate\Support\Str::uuid();
    $own = (string) \Illuminate\Support\Str::uuid();
    $foreign = (string) \Illuminate\Support\Str::uuid();
    $other = Tenant::factory()->create();

    $this->fs->shouldReceive('listParkedCalls')->andReturn([
        ['slot' => '101', 'uuid' => $own],
        ['slot' => '102', 'uuid' => $foreign],
    ]);
    foreach ([$retriever, $own] as $uuid) {
        $this->fs->shouldReceive('api')->with("uuid_getvar {$uuid} domain_name")->andReturn($this->tenant->sipDomain());
    }
    $this->fs->shouldReceive('api')->with("uuid_getvar {$foreign} domain_name")->andReturn($other->sipDomain());
    $this->fs->shouldReceive('pickupParked')->with($retriever, '102')->never();
    $this->fs->shouldReceive('pickupParked')->with($retriever, '101')->once()->andReturn(true);

    $this->actingAs($this->user)->getJson('/api/v1/calls/parking')->assertOk()
        ->assertExactJson(['parked' => [['slot' => '101', 'uuid' => $own]]]);
    $this->postJson('/api/v1/calls/parking/102/pickup', ['retrieve_uuid' => $retriever])->assertUnprocessable();
    $this->postJson('/api/v1/calls/parking/101/pickup', ['retrieve_uuid' => $foreign])->assertUnprocessable();
    $this->postJson('/api/v1/calls/parking/101/pickup', ['retrieve_uuid' => $retriever])->assertOk();
});

it('rejects invalid call-control inputs before opening an ESL session', function () {
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->fs->shouldNotReceive('connect');
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->actingAs($this->user)->postJson('/api/v1/calls/invalid-id/hold')->assertNotFound();
    $this->postJson("/api/v1/calls/{$uuid}/hold", ['moh_class' => ['default']])
        ->assertUnprocessable()->assertJsonValidationErrors('moh_class');
    $this->postJson("/api/v1/calls/{$uuid}/transfer", ['type' => 'blind', 'destination' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('destination');
    $this->postJson('/api/v1/calls/parking/invalid-slot/pickup', ['retrieve_uuid' => $uuid])->assertNotFound();
});
