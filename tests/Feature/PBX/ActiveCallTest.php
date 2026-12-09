<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Support\Str;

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
    $this->fs->shouldReceive('api')
        ->with(Mockery::pattern('/^uuid_getvar .+ signal_bond$/'))
        ->andReturn('_undef_')
        ->byDefault();

    $this->service = new ActiveCallService($this->fs);
});

it('holds a call and applies MoH class', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();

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
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->fs->shouldReceive('resumeCall')
        ->once()->with($uuid)
        ->andReturn(true);

    $result = $this->service->resume($uuid, $this->tenant->id);
    expect($result)->toBeTrue();
});

it('performs blind transfer', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->fs->shouldReceive('transferCall')
        ->once()->with($uuid, '1003', Mockery::type('string'))
        ->andReturn(true);

    $result = $this->service->blindTransfer($uuid, '1003', $this->tenant->id);
    expect($result)->toBeTrue();
});

it('rejects a blind transfer whose existing peer is outside the tenant', function () {
    $original = (string) \Illuminate\Support\Str::uuid();
    $peer = (string) \Illuminate\Support\Str::uuid();
    $this->fs->shouldReceive('api')->with("uuid_getvar {$original} signal_bond")->andReturn($peer);
    $this->fs->shouldReceive('api')->with("uuid_getvar {$peer} domain_name")->andReturn('foreign.pbx.test');
    $this->fs->shouldNotReceive('transferCall');

    expect($this->service->blindTransfer($original, '1003', $this->tenant->id))->toBeFalse();
});

it('denies hold from a different tenant', function () {
    $other = Tenant::factory()->create();
    $uuid  = (string) \Illuminate\Support\Str::uuid();

    // ESL reports call belongs to other tenant
    $this->fs->shouldReceive('api')
        ->with("uuid_getvar {$uuid} domain_name")
        ->andReturn('other-tenant-' . uniqid() . '.pbx');

    $this->fs->shouldNotReceive('holdCall');

    $result = $this->service->hold($uuid, $this->tenant->id);
    expect($result)->toBeFalse();
});

it('cannot hold or resume a call whose bridged peer belongs to another tenant', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $partner = (string) \Illuminate\Support\Str::uuid();
    $this->fs->shouldReceive('api')->with("uuid_getvar {$uuid} signal_bond")->andReturn($partner);
    $this->fs->shouldReceive('api')->with("uuid_getvar {$partner} domain_name")->andReturn('other.pbx.test');
    $this->fs->shouldNotReceive('setMoh', 'holdCall', 'resumeCall');

    expect($this->service->hold($uuid, $this->tenant->id, 'default'))->toBeFalse()
        ->and($this->service->resume($uuid, $this->tenant->id))->toBeFalse();
});

it('does not place a call on hold if the selected music could not be configured', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $this->fs->shouldReceive('setMoh')->once()->with($uuid, 'default')->andReturn(false);
    $this->fs->shouldNotReceive('holdCall');

    expect($this->service->hold($uuid, $this->tenant->id, 'default'))->toBeFalse();
});

it('parks a call and returns slot number', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->fs->shouldReceive('parkCall')
        ->once()->with($uuid, $this->tenant->id)
        ->andReturn('700');

    $slot = $this->service->park($uuid, $this->tenant->id);
    expect($slot)->toBe('700');
});

it('does not park a leg whose currently bridged peer belongs to another tenant', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $partner = (string) \Illuminate\Support\Str::uuid();
    $this->fs->shouldReceive('api')->with("uuid_getvar {$uuid} signal_bond")->once()->andReturn($partner);
    $this->fs->shouldReceive('api')->with("uuid_getvar {$partner} domain_name")->once()->andReturn('other.pbx.test');
    $this->fs->shouldNotReceive('parkCall');

    expect($this->service->park($uuid, $this->tenant->id))->toBe('');
});

it('bridges two tenant-owned legs for attended transfer', function () {
    $orig    = (string) \Illuminate\Support\Str::uuid();
    $consult = (string) \Illuminate\Support\Str::uuid();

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

it('denies attended transfer when an existing peer belongs to another tenant', function () {
    $original = (string) \Illuminate\Support\Str::uuid();
    $consult = (string) \Illuminate\Support\Str::uuid();
    $foreign = (string) \Illuminate\Support\Str::uuid();
    $this->fs->shouldReceive('api')->with("uuid_getvar {$consult} signal_bond")->once()->andReturn($foreign);
    $this->fs->shouldReceive('api')->with("uuid_getvar {$foreign} domain_name")->once()->andReturn('foreign.pbx.test');
    $this->fs->shouldNotReceive('attendedTransfer');

    expect($this->service->attendedTransfer($original, $consult, $this->tenant->id))->toBeFalse();
});

it('filters live call details across web, API and the scoped mobile client', function () {
    config(['nexvary.installed' => true]);
    app()->instance(FreeSwitchService::class, $this->fs);
    $own = (string) \Illuminate\Support\Str::uuid();
    $foreign = (string) \Illuminate\Support\Str::uuid();
    $unassigned = (string) \Illuminate\Support\Str::uuid();
    $other = Tenant::factory()->create();

    $this->fs->shouldReceive('readActiveCalls')->andReturn([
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

    $this->fs->shouldReceive('listParkedCalls')->with($this->tenant->id)->andReturn([
        ['slot' => '700', 'uuid' => $own],
        ['slot' => '701', 'uuid' => $foreign],
    ]);
    foreach ([$retriever, $own] as $uuid) {
        $this->fs->shouldReceive('api')->with("uuid_getvar {$uuid} domain_name")->andReturn($this->tenant->sipDomain());
    }
    $this->fs->shouldReceive('api')->with("uuid_getvar {$foreign} domain_name")->andReturn($other->sipDomain());
    $this->fs->shouldReceive('pickupParked')->with($retriever, $foreign, $this->tenant->id)->never();
    $this->fs->shouldReceive('pickupParked')->with($retriever, $own, $this->tenant->id)->once()->andReturn(true);

    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $this->actingAs($this->user)->getJson('/api/v1/calls/parking')->assertOk()
        ->assertExactJson(['parked' => [['slot' => '700', 'uuid' => $own]]]);
    $this->postJson('/api/v1/calls/parking/701/pickup', ['retrieve_uuid' => $retriever])->assertUnprocessable();
    $this->postJson('/api/v1/calls/parking/700/pickup', ['retrieve_uuid' => $foreign])->assertUnprocessable();
    $this->postJson('/api/v1/calls/parking/700/pickup', ['retrieve_uuid' => $own])->assertUnprocessable();
    $this->postJson('/api/v1/calls/parking/700/pickup', ['retrieve_uuid' => $retriever])->assertOk();
});

it('serializes park and pickup for one tenant', function () {
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $lock = \Illuminate\Support\Facades\Cache::lock("pbx:parking:{$this->tenant->id}", 60);
    expect($lock->get())->toBeTrue();
    $this->fs->shouldNotReceive('connect');

    try {
        expect($this->service->park($uuid, $this->tenant->id))->toBe('')
            ->and($this->service->pickup($uuid, '700', $this->tenant->id))->toBeFalse();
    } finally {
        $lock->release();
    }
});

it('rejects invalid call-control inputs before opening an ESL session', function () {
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->fs->shouldNotReceive('connect');
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $this->actingAs($this->user)->postJson('/api/v1/calls/invalid-id/hold')->assertNotFound();
    $this->postJson("/api/v1/calls/{$uuid}/hold", ['moh_class' => ['default']])
        ->assertUnprocessable()->assertJsonValidationErrors('moh_class');
    $this->postJson("/api/v1/calls/{$uuid}/transfer", ['type' => 'blind', 'destination' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('destination');
    $this->postJson('/api/v1/calls/parking/invalid-slot/pickup', ['retrieve_uuid' => $uuid])->assertNotFound();
});

it('keeps an extension-only bearer out of parking even when the user has tenant access', function () {
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->fs->shouldNotReceive('connect');
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $token = $this->user->createToken('extension enrollment', ['mobile.extensions.manage'])->plainTextToken;
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->withToken($token)->getJson('/api/v1/calls/parking')->assertForbidden();
    $this->postJson("/api/v1/calls/{$uuid}/park")->assertForbidden();
    $this->postJson('/api/v1/calls/parking/700/pickup', ['retrieve_uuid' => $uuid])->assertForbidden();
});


it('requires the operator role for every call-control route before contacting ESL', function (string $role) {
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->fs->shouldNotReceive('connect');
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate($role, 'web'));
    $this->actingAs($this->user);
    $uuid = (string) \Illuminate\Support\Str::uuid();

    $this->postJson("/api/v1/calls/{$uuid}/hold")->assertForbidden();
    $this->deleteJson("/api/v1/calls/{$uuid}/hold")->assertForbidden();
    $this->postJson("/api/v1/calls/{$uuid}/transfer", ['type' => 'blind', 'destination' => '1003'])->assertForbidden();
    $this->postJson("/api/v1/calls/{$uuid}/park")->assertForbidden();
    $this->getJson('/api/v1/calls/parking')->assertForbidden();
    $this->postJson('/api/v1/calls/parking/700/pickup', ['retrieve_uuid' => $uuid])->assertForbidden();
})->with(['supervisor', 'agent', 'user']);

it('allows a tenant administrator session to control its tenant call', function () {
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $this->fs->shouldReceive('holdCall')->once()->with($uuid)->andReturnTrue();

    $this->actingAs($this->user)->postJson("/api/v1/calls/{$uuid}/hold")->assertOk();
});

it('requires an explicitly scoped bearer on the operator API', function (array $abilities, bool $allowed) {
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $uuid = (string) \Illuminate\Support\Str::uuid();
    if ($allowed) {
        $this->fs->shouldReceive('resumeCall')->once()->with($uuid)->andReturnTrue();
    } else {
        $this->fs->shouldNotReceive('connect');
    }

    $token = $this->user->createToken('operator fixture', $abilities)->plainTextToken;
    $this->withToken($token)->deleteJson("/api/v1/calls/{$uuid}/hold")->assertStatus($allowed ? 200 : 403);
})->with([
    'calls management' => [['calls.manage'], true],
    'call read' => [['calls.read'], false],
    'generic wildcard' => [['*'], false],
]);

it('blocks foreign administrators and unbound platform sessions from mutating a call', function (bool $platform) {
    app()->instance(FreeSwitchService::class, $this->fs);
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $user = User::factory()->create(['tenant_id' => $platform ? null : Tenant::factory()->create()->id]);
    $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate($platform ? 'superadmin' : 'admin', 'web'));
    $this->fs->shouldNotReceive('holdCall');
    if ($platform) {
        $this->fs->shouldNotReceive('connect');
    }
    $this->actingAs($user)->postJson("/api/v1/calls/{$uuid}/hold")->assertStatus($platform ? 403 : 422);
})->with([true, false]);

it('keeps observed empty and unavailable live snapshots distinct for the signed-in tenant', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.mode' => 'standalone']);
    $own = (string) Str::uuid();
    $foreign = (string) Str::uuid();
    $tenant = Tenant::findOrFail($this->user->tenant_id);
    $this->fs->shouldReceive('readActiveCalls')->times(3)->andReturn(null, [], [
        ['uuid' => $own, 'cid_num' => '1101'],
        ['uuid' => $foreign, 'cid_num' => '9981'],
    ]);
    $this->fs->shouldReceive('api')->with("uuid_getvar $own domain_name")->once()->andReturn($tenant->sipDomain());
    $this->fs->shouldReceive('api')->with("uuid_getvar $foreign domain_name")->once()->andReturn('other.example.test');
    $this->app->instance(FreeSwitchService::class, $this->fs);

    $this->actingAs($this->user)->getJson('/call-center/live/snapshot')->assertStatus(503)
        ->assertJsonPath('active_calls', null);
    $this->getJson('/call-center/live/snapshot')->assertOk()->assertJsonPath('active_calls', []);
    $this->getJson('/call-center/live/snapshot')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonCount(1, 'active_calls')->assertJsonPath('active_calls.0.uuid', $own);
});

it('rejects every unscoped call command before validating input or opening ESL', function (array $abilities) {
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $token = $this->user->createToken('restricted operator fixture', $abilities)->plainTextToken;
    $call = (string) Str::uuid();
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect');
    $this->withToken($token);

    foreach ([
        ['POST', "$call/hold", ['moh_class' => []]],
        ['DELETE', "$call/hold", []],
        ['POST', "$call/transfer", []],
        ['POST', "$call/park", []],
        ['GET', 'parking', []],
        ['POST', 'parking/700/pickup', []],
    ] as [$method, $action, $payload]) {
        $this->json($method, '/api/v1/calls/'.$action, $payload)->assertForbidden();
    }
})->with([
    'read-only' => [['calls.read']],
    'wildcard' => [['*']],
]);
