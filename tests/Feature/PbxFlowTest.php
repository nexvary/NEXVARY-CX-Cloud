<?php

use App\Models\CallQueue;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

// ── Shared helpers ────────────────────────────────────────────────────────────

function pbxAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

function mockPbx(): object
{
    $pbx = Mockery::mock(FreeSwitchService::class);
    app()->instance(FreeSwitchService::class, $pbx);
    return $pbx;
}

function mockPbxAndConfig(): array
{
    $pbx    = Mockery::mock(FreeSwitchService::class);
    $config = Mockery::mock(FusionPbxConfigService::class);
    app()->instance(FreeSwitchService::class, $pbx);
    app()->instance(FusionPbxConfigService::class, $config);
    return [$pbx, $config];
}

// ── Call Queues ───────────────────────────────────────────────────────────────

it('admin can create a call queue', function () {
    [, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/queues', [
            'name'     => 'Support Queue',
            'strategy' => 'ring-all',
            'timeout'  => 60,
        ])
        ->assertRedirect('/pbx/queues');

    $this->assertDatabaseHas('call_queues', ['name' => 'Support Queue', 'strategy' => 'ring-all']);
});

it('queue name must be unique within the tenant scope', function () {
    [$tenant, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    // First queue succeeds
    $this->actingAs($user)
        ->post('/pbx/queues', ['name' => 'Sales', 'strategy' => 'ring-all'])
        ->assertRedirect('/pbx/queues');

    // Duplicate name should fail validation
    $this->actingAs($user)
        ->post('/pbx/queues', ['name' => 'Sales', 'strategy' => 'ring-all'])
        ->assertSessionHasErrors('name');
});

it('admin can update a call queue and dialplan reloads', function () {
    [$tenant, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->twice()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/queues', ['name' => 'OldQueue', 'strategy' => 'ring-all'])
        ->assertRedirect();

    $queue = CallQueue::first();

    $this->actingAs($user)
        ->patch("/pbx/queues/{$queue->id}", ['name' => 'NewQueue', 'strategy' => 'sequential', 'timeout' => 120])
        ->assertRedirect('/pbx/queues');

    expect($queue->fresh()->name)->toBe('NewQueue');
});

it('admin can delete a call queue', function () {
    [$tenant, $user] = pbxAdmin();
    $pbx = mockPbx();
    // CallQueueController::destroy() removes the row but does not reload
    // the dialplan (queues are addressed by name in FreeSWITCH, not extension).
    $pbx->shouldReceive('reloadDialplan')->zeroOrMoreTimes()->andReturn(true);

    $queue = CallQueue::create([
        'tenant_id' => $tenant->id,
        'name'      => 'ToDelete',
        'strategy'  => 'ring-all',
    ]);

    $this->actingAs($user)
        ->delete("/pbx/queues/{$queue->id}")
        ->assertRedirect('/pbx/queues');

    $this->assertDatabaseMissing('call_queues', ['id' => $queue->id]);
});

it('non-admin cannot access queue routes', function () {
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('agent', 'web'));

    $this->actingAs($user)
        ->get('/pbx/queues')
        ->assertForbidden();
});

it('queue from another tenant is not resolvable via route model binding', function () {
    [, $userA] = pbxAdmin();
    [$tenantB, $userB] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    // Create queue as tenant B
    $this->actingAs($userB)
        ->post('/pbx/queues', ['name' => 'B-Queue', 'strategy' => 'ring-all']);

    $bQueue = CallQueue::withoutGlobalScopes()->where('tenant_id', $tenantB->id)->first();

    // Tenant A cannot edit tenant B's queue — route model binding applies TenantScope
    $this->actingAs($userA)
        ->get("/pbx/queues/{$bQueue->id}/edit")
        ->assertNotFound();
});

it('targets only the configured queue destination in each tenant and unpublishes a disabled queue', function () {
    [$tenantA, $userA] = pbxAdmin();
    [$tenantB, $userB] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->times(3)->andReturn(true);
    $payload = ['name' => 'Support -- Tier 1', 'strategy' => 'ring-all', 'extension' => '+3290', 'timeout' => 60];

    $this->actingAs($userA)->post('/pbx/queues', $payload)->assertRedirect('/pbx/queues');
    $this->actingAs($userB)->post('/pbx/queues', $payload)->assertRedirect('/pbx/queues');

    $queueA = CallQueue::forTenant($tenantA->id)->firstOrFail();
    $queueB = CallQueue::forTenant($tenantB->id)->firstOrFail();
    $root = rtrim(config('nexvary.freeswitch.conf_dir'), '/');
    $domainA = $tenantA->sipDomain();
    $path = fn (CallQueue $queue, Tenant $tenant) => "{$root}/dialplan/{$tenant->sipDomain()}/nexvary-queue-dp-{$queue->id}.xml";
    $document = new DOMDocument();
    expect($document->load($path($queueA, $tenantA)))->toBeTrue()
        ->and($queueA->extension)->toBe('+3290');

    $xpath = new DOMXPath($document);
    $destination = $xpath->evaluate('string(//condition[@field="destination_number"]/@expression)');
    $domain = $xpath->evaluate('string(//condition[@field="${domain_name}"]/@expression)');
    expect(preg_match("~{$destination}~", '+3290'))->toBe(1)
        ->and(preg_match("~{$destination}~", $queueA->id))->toBe(1)
        ->and(preg_match("~{$destination}~", '3290'))->toBe(0)
        ->and(preg_match("~{$destination}~", '1001'))->toBe(0)
        ->and(preg_match("~{$domain}~", $domainA))->toBe(1)
        ->and(preg_match("~{$domain}~", str_replace('.', 'X', $domainA)))->toBe(0)
        ->and($xpath->evaluate('string(//action[@application="fifo"]/@data)'))->toBe("nexvary-q-{$queueA->id}@{$domainA} in undef local_stream://default");

    $this->actingAs($userA)->patch("/pbx/queues/{$queueA->id}", $payload + ['enabled' => false])->assertRedirect('/pbx/queues');
    expect(is_file($path($queueA, $tenantA)))->toBeFalse()
        ->and(is_file($path($queueB, $tenantB)))->toBeTrue();
});

it('restores the previous queue XML and database values when FreeSWITCH rejects reload', function () {
    [$tenant, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->times(3)->andReturn(true, false, true);
    $payload = ['name' => 'Support', 'strategy' => 'ring-all', 'extension' => '3290'];
    $this->actingAs($user)->post('/pbx/queues', $payload)->assertRedirect('/pbx/queues');
    $queue = CallQueue::firstOrFail();
    $root = rtrim(config('nexvary.freeswitch.conf_dir'), '/');
    $path = "{$root}/dialplan/{$tenant->sipDomain()}/nexvary-queue-dp-{$queue->id}.xml";
    $previousXml = file_get_contents($path);

    $this->patch("/pbx/queues/{$queue->id}", array_replace($payload, ['extension' => '3291']))->assertServiceUnavailable();
    expect($queue->refresh()->extension)->toBe('3290')
        ->and(file_get_contents($path))->toBe($previousXml);
});

// ── IVR Menus ─────────────────────────────────────────────────────────────────

it('publishes a native IVR and only permits digit targets belonging to its tenant', function () {
    [$tenant, $user] = pbxAdmin();
    $foreign = Tenant::factory()->create();
    Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1002', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '1003', 'enabled' => true]);
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $payload = [
        'name' => 'Support IVR', 'timeout_ms' => 2500, 'max_retries' => 2,
        'entries' => [['digit' => '1', 'action' => 'transfer', 'param' => '1002'], ['digit' => '2', 'action' => 'hangup']],
    ];

    $this->actingAs($user)->postJson('/pbx/ivr', array_replace($payload, [
        'entries' => [['digit' => '1', 'action' => 'transfer', 'param' => '1003']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $this->post('/pbx/ivr', $payload)->assertRedirect('/pbx/ivr');

    $menu = IvrMenu::firstOrFail();
    $domain = $tenant->sipDomain();
    $root = rtrim(config('nexvary.freeswitch.conf_dir'), '/');
    $menuPath = "{$root}/ivr_menus/nexvary-ivr-{$menu->id}.xml";
    $dialplanPath = "{$root}/dialplan/{$domain}/nexvary-ivr-{$menu->id}.xml";
    $document = new DOMDocument();
    expect($document->load($menuPath))->toBeTrue()->and(is_file($dialplanPath))->toBeTrue();
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('string(//menu/@timeout)'))->toBe('2500')
        ->and($xpath->evaluate('string(//entry[@digits="1"]/@param)'))->toBe("transfer 1002 XML {$domain}")
        ->and($xpath->evaluate('string(//entry[@digits="2"]/@param)'))->toBe('hangup NORMAL_CLEARING');

    $this->patch("/pbx/ivr/{$menu->id}", $payload + ['enabled' => false])->assertRedirect('/pbx/ivr');
    expect(is_file($menuPath))->toBeFalse()->and(is_file($dialplanPath))->toBeFalse();
});

it('rolls back an IVR edit and both files when reloading FreeSWITCH fails', function () {
    [$tenant, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->times(3)->andReturn(true, false, true);
    $payload = ['name' => 'Rollback IVR', 'timeout_ms' => 3000, 'entries' => [['digit' => '2', 'action' => 'hangup']]];
    $this->actingAs($user)->post('/pbx/ivr', $payload)->assertRedirect('/pbx/ivr');

    $menu = IvrMenu::firstOrFail();
    $directory = rtrim(config('nexvary.freeswitch.conf_dir'), '/');
    $menuPath = "{$directory}/ivr_menus/nexvary-ivr-{$menu->id}.xml";
    $dialplanPath = "{$directory}/dialplan/{$tenant->sipDomain()}/nexvary-ivr-{$menu->id}.xml";
    $previousMenu = file_get_contents($menuPath);
    $previousDialplan = file_get_contents($dialplanPath);

    $this->patch("/pbx/ivr/{$menu->id}", array_replace($payload, ['enabled' => false, 'entries' => []]))->assertServiceUnavailable();
    expect($menu->refresh()->enabled)->toBeTrue()
        ->and($menu->entries()->pluck('digit')->all())->toBe(['2'])
        ->and(file_get_contents($menuPath))->toBe($previousMenu)
        ->and(file_get_contents($dialplanPath))->toBe($previousDialplan);
});

it('admin can create an IVR menu', function () {
    [, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/ivr', [
            'name'         => 'Main Menu',
            'greeting_tts' => 'Press 1 for sales',
            'timeout'      => 10,
            'max_failures' => 3,
        ])
        ->assertRedirect('/pbx/ivr');

    $this->assertDatabaseHas('ivr_menus', ['name' => 'Main Menu']);
});

it('admin can delete an IVR menu and dialplan reloads', function () {
    [, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->twice()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/ivr', ['name' => 'OldIVR', 'timeout' => 5, 'max_failures' => 2]);

    $ivr = IvrMenu::first();

    $this->actingAs($user)
        ->delete("/pbx/ivr/{$ivr->id}")
        ->assertRedirect('/pbx/ivr');

    $this->assertDatabaseMissing('ivr_menus', ['id' => $ivr->id]);
});

it('IVR name must be unique', function () {
    [, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/ivr', ['name' => 'Main Menu', 'timeout' => 10, 'max_failures' => 3]);

    $this->actingAs($user)
        ->post('/pbx/ivr', ['name' => 'Main Menu', 'timeout' => 10, 'max_failures' => 3])
        ->assertSessionHasErrors('name');
});

// ── Ring Groups ───────────────────────────────────────────────────────────────

it('admin can create a ring group with members', function () {
    [$tenant, $user] = pbxAdmin();
    foreach (['1001', '1002', '1003'] as $number) {
        Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => $number]);
    }
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/ring-groups', [
            'name'      => 'Sales Team',
            'extension' => '2000',
            'strategy'  => 'simultaneous',
            'timeout'   => 30,
            'members'   => ['1001', '1002', '1003'],
        ])
        ->assertRedirect('/pbx/ring-groups');

    $rg = RingGroup::first();
    expect($rg)->not->toBeNull();
    expect($rg->members()->count())->toBe(3);
});

it('admin can update a ring group and members are replaced', function () {
    [$tenant, $user] = pbxAdmin();
    foreach (['1001', '1002', '1003'] as $number) {
        Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => $number]);
    }
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->twice()->andReturn(true);

    $this->actingAs($user)
        ->post('/pbx/ring-groups', [
            'name'      => 'Old Group',
            'extension' => '2001',
            'strategy'  => 'sequential',
            'members'   => ['1001', '1002'],
        ]);

    $rg = RingGroup::first();

    $this->actingAs($user)
        ->patch("/pbx/ring-groups/{$rg->id}", [
            'name'      => 'New Group',
            'strategy'  => 'simultaneous',
            'members'   => ['1003'],
        ])
        ->assertRedirect('/pbx/ring-groups');

    $rg->refresh();
    expect($rg->name)->toBe('New Group');
    expect($rg->members()->count())->toBe(1);
    expect($rg->members()->first()->number)->toBe('1003');
});

it('admin can delete a ring group and its members are removed', function () {
    [$tenant, $user] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);

    // Create the ring group directly so the delete request is the only
    // one that triggers reloadDialplan (avoids a twice() race with mocks).
    $rg = RingGroup::create([
        'tenant_id' => $tenant->id,
        'name'      => 'ToDelete',
        'extension' => '2099',
        'strategy'  => 'simultaneous',
        'timeout'   => 30,
    ]);
    $rg->members()->create(['number' => '1001']);

    $this->actingAs($user)
        ->delete("/pbx/ring-groups/{$rg->id}")
        ->assertRedirect('/pbx/ring-groups');

    // RingGroup uses SoftDeletes — the row is soft-deleted, not physically removed.
    $this->assertSoftDeleted('ring_groups', ['id' => $rg->id]);
    expect(\App\Models\RingGroupMember::where('ring_group_id', $rg->id)->count())->toBe(0);
});

// ── Call Records (tenant-scoped) ──────────────────────────────────────────────

it('call records index returns only own tenant records', function () {
    [$tenantA, $userA] = pbxAdmin();
    [$tenantB,]        = pbxAdmin();

    // Seed records for both tenants directly
    \Illuminate\Support\Facades\DB::table('call_records')->insert([
        [
            'id'                  => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'           => $tenantA->id,
            'uuid'                => (string) \Illuminate\Support\Str::uuid(),
            'caller_id_number'    => '1001',
            'caller_id_name'      => 'Alice',
            'destination_number'  => '2001',
            'direction'           => 'inbound',
            'duration_seconds'    => 30,
            'billable_seconds'    => 25,
            'hangup_cause'        => 'NORMAL_CLEARING',
            'started_at'          => now()->toDateTimeString(),
            'answered_at'         => now()->toDateTimeString(),
            'ended_at'            => now()->toDateTimeString(),
            'created_at'          => now()->toDateTimeString(),
            'updated_at'          => now()->toDateTimeString(),
        ],
        [
            'id'                  => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'           => $tenantB->id,
            'uuid'                => (string) \Illuminate\Support\Str::uuid(),
            'caller_id_number'    => '2001',
            'caller_id_name'      => 'Bob',
            'destination_number'  => '3001',
            'direction'           => 'outbound',
            'duration_seconds'    => 60,
            'billable_seconds'    => 55,
            'hangup_cause'        => 'NORMAL_CLEARING',
            'started_at'          => now()->toDateTimeString(),
            'answered_at'         => now()->toDateTimeString(),
            'ended_at'            => now()->toDateTimeString(),
            'created_at'          => now()->toDateTimeString(),
            'updated_at'          => now()->toDateTimeString(),
        ],
    ]);

    $this->actingAs($userA)
        ->get('/call-center/records')
        ->assertOk()
        ->assertInertia(fn ($page) =>
            $page->has('records.data', 1)
                 ->where('records.data.0.caller_id_number', '1001')
        );
});

// ── Voicemail ─────────────────────────────────────────────────────────────────

it('voicemail index is accessible to admin and returns a page', function () {
    [, $user] = pbxAdmin();

    $this->actingAs($user)
        ->get('/pbx/voicemail')
        ->assertOk();
});

it('only publishes a FIFO overflow extension owned by the current tenant', function () {
    [$tenant, $user] = pbxAdmin();
    [$foreign] = pbxAdmin();
    $pbx = mockPbx();
    $pbx->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $valid = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1002', 'enabled' => true]);
    $invalid = Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '1003', 'enabled' => true]);
    $payload = ['name' => 'Support overflow', 'strategy' => 'ring-all', 'extension' => '3290'];

    $this->actingAs($user)->postJson('/pbx/queues', $payload + ['overflow_extension' => $invalid->number])
        ->assertUnprocessable()->assertJsonValidationErrors('overflow_extension');
    $this->post('/pbx/queues', $payload + ['overflow_extension' => $valid->number])->assertRedirect('/pbx/queues');
    $queue = CallQueue::forTenant($tenant->id)->sole();
    $directory = rtrim(config('nexvary.freeswitch.conf_dir'), '/');
    $domain = $tenant->sipDomain();
    $document = new DOMDocument;
    expect($document->load("{$directory}/dialplan/{$domain}/nexvary-queue-dp-{$queue->id}.xml"))->toBeTrue();
    $xpath = new DOMXPath($document);
    expect($queue->overflow_extension)->toBe($valid->number)
        ->and($xpath->evaluate('string(//action[@application="bridge"]/@data)'))->toBe("user/1002@{$domain}")
        ->and($xpath->evaluate('string(//condition[@field="${nexvary_fifo_overflow}"]/@expression)'))->toBe("^{$queue->id}$");
});
