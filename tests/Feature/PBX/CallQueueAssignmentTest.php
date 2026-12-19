<?php

use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\QueueProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('assigns only tenant agents and preserves retained membership state', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $first = CallAgent::factory()->create(['tenant_id' => $tenant->id]);
    $second = CallAgent::factory()->create(['tenant_id' => $tenant->id]);
    $foreign = CallAgent::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $this->mock(QueueProvisioningService::class)->shouldReceive('provision')->times(3);
    $fields = ['name' => 'Support', 'strategy' => 'ring-all', 'timeout' => 60];

    $this->actingAs($admin)->postJson(route('pbx.queues.store'), $fields + ['agent_ids' => [$foreign->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('agent_ids.0');
    $this->post(route('pbx.queues.store'), $fields + ['agent_ids' => [$first->id]])
        ->assertRedirect(route('pbx.queues.index'));

    $queue = CallQueue::where('tenant_id', $tenant->id)->sole();
    $queue->agents()->updateExistingPivot($first->id, ['status' => 'available', 'priority' => 12]);

    $this->get(route('pbx.queues.edit', $queue))->assertInertia(fn ($page) => $page
        ->component('PBX/Queues/Form')->has('agents', 2)->where('assignedAgentIds', [$first->id]));
    $this->patch(route('pbx.queues.update', $queue), $fields + ['agent_ids' => [strtoupper($first->id), $second->id]])
        ->assertRedirect(route('pbx.queues.index'));

    $this->assertDatabaseHas('call_queue_memberships', [
        'call_queue_id' => $queue->id, 'call_agent_id' => $first->id, 'tenant_id' => $tenant->id,
        'status' => 'available', 'priority' => 12,
    ]);
    $this->assertDatabaseHas('call_queue_memberships', [
        'call_queue_id' => $queue->id, 'call_agent_id' => $second->id, 'tenant_id' => $tenant->id,
        'status' => 'logged_out',
    ]);
    $this->patch(route('pbx.queues.update', $queue), $fields + ['agent_ids' => []])
        ->assertRedirect(route('pbx.queues.index'));
    expect($queue->agents()->count())->toBe(0);
});

it('signs in only an eligible assigned agent and rolls back if allocation cannot be applied', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $agent = CallAgent::factory()->create([
        'tenant_id' => $tenant->id, 'extension_id' => $extension->id, 'enabled' => true, 'status' => 'available',
        'skill_level' => 3,
    ]);
    $unassigned = CallAgent::factory()->create(['tenant_id' => $tenant->id]);
    $outside = CallAgent::factory()->create(['tenant_id' => $foreign->id]);
    $queue = CallQueue::create([
        'tenant_id' => $tenant->id, 'name' => 'Managed support', 'enabled' => true,
        'strategy' => CallQueue::MANAGED_STRATEGY, 'minimum_agent_skill' => 4,
    ]);
    $queue->agents()->attach($agent->id, ['tenant_id' => $tenant->id]);
    $provisioning = $this->mock(QueueProvisioningService::class);
    $provisioning->shouldReceive('provision')->once()->withArgs(fn (CallQueue $target) => $target->is($queue)
        && $target->agents()->findOrFail($agent->id)->pivot->status === 'available');
    $provisioning->shouldReceive('provision')->once()->withArgs(fn (CallQueue $target) => $target->is($queue)
        && $target->agents()->findOrFail($agent->id)->pivot->status === 'logged_out')
        ->andThrow(new Symfony\Component\HttpKernel\Exception\HttpException(503));
    $url = fn (CallAgent $member) => route('pbx.queues.agent-availability', [$queue, $member]);

    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    $outsideAdmin = User::factory()->create(['tenant_id' => $foreign->id]);
    $outsideAdmin->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($member)->patchJson($url($agent), ['available' => true])->assertForbidden();
    $this->actingAs($outsideAdmin)->patchJson($url($agent), ['available' => true])->assertNotFound();
    $this->actingAs($admin);
    expect($queue->agents()->findOrFail($agent->id)->pivot->status)->toBe('logged_out');

    $this->patch($url($outside), ['available' => true])->assertNotFound();
    $this->patch($url($unassigned), ['available' => true])->assertNotFound();
    $this->patchJson($url($agent), ['available' => true])->assertStatus(409);
    $agent->update(['skill_level' => 4]);
    $this->patch($url($agent), ['available' => true])->assertRedirect();
    $this->patchJson($url($agent), ['available' => false])->assertStatus(503);
    expect($queue->agents()->findOrFail($agent->id)->pivot->status)->toBe('available');
});

it('keeps platform queue and agent actions within the selected organization', function () {
    config(['nexvary.installed' => true]);
    $selected = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])
        ->assignRole(Role::findOrCreate('superadmin', 'web'));
    $extension = Extension::factory()->create(['tenant_id' => $selected->id, 'enabled' => true]);
    $foreignExtension = Extension::factory()->create(['tenant_id' => $other->id, 'enabled' => true]);
    $foreignAgent = CallAgent::factory()->create(['tenant_id' => $other->id]);
    $foreignQueue = CallQueue::create([
        'tenant_id' => $other->id, 'name' => 'Support', 'strategy' => CallQueue::MANAGED_STRATEGY,
    ]);
    $queueData = ['name' => 'Support', 'strategy' => CallQueue::MANAGED_STRATEGY, 'enabled' => true];
    $agentData = ['name' => 'Support agent', 'status' => 'available', 'enabled' => true];
    $provisioning = $this->mock(QueueProvisioningService::class);
    $provisioning->shouldReceive('provision')->times(4)
        ->withArgs(fn (CallQueue $queue) => $queue->tenant_id === $selected->id);
    $provisioning->shouldReceive('deprovision')->once()
        ->withArgs(fn (CallQueue $queue) => $queue->tenant_id === $selected->id);

    $this->actingAs($owner)->getJson(route('pbx.queues.index'))->assertForbidden();
    $this->postJson(route('pbx.agents.store'), $agentData)->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $selected->id]);
    $this->get(route('pbx.queues.index'))->assertInertia(fn ($page) => $page->has('queues.data', 0));
    $this->get(route('pbx.agents.index'))->assertInertia(fn ($page) => $page->has('agents.data', 0));
    $this->get(route('pbx.agents.create'))->assertInertia(fn ($page) => $page
        ->has('extensions', 1)->where('extensions.0.id', $extension->id));

    foreach (['queues' => $foreignQueue, 'agents' => $foreignAgent] as $resource => $record) {
        $this->getJson(route("pbx.{$resource}.show", $record))->assertNotFound();
        $this->getJson(route("pbx.{$resource}.edit", $record))->assertNotFound();
        $this->patchJson(route("pbx.{$resource}.update", $record), [])->assertNotFound();
        $this->deleteJson(route("pbx.{$resource}.destroy", $record))->assertNotFound();
    }
    $this->postJson(route('pbx.agents.set-status', $foreignAgent), ['status' => 'on_break'])->assertNotFound();
    $this->postJson(route('pbx.agents.store'), $agentData + ['extension_id' => $foreignExtension->id])
        ->assertUnprocessable()->assertJsonValidationErrors('extension_id');
    $this->post(route('pbx.agents.store'), $agentData + ['extension_id' => $extension->id])->assertRedirect();
    $agent = CallAgent::forTenant($selected->id)->sole();
    $this->postJson(route('pbx.queues.store'), $queueData + ['agent_ids' => [$foreignAgent->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('agent_ids.0');
    $this->post(route('pbx.queues.store'), $queueData + ['agent_ids' => [$agent->id]])->assertRedirect();
    $queue = CallQueue::forTenant($selected->id)->sole();
    $this->get(route('pbx.queues.edit', $queue))->assertInertia(fn ($page) => $page
        ->has('agents', 1)->where('assignedAgentIds', [$agent->id])->has('overflowExtensions', 1));
    $this->patch(route('pbx.queues.update', $queue), $queueData)->assertRedirect();
    $this->patchJson(route('pbx.queues.agent-availability', [$queue, $foreignAgent]), ['available' => true])
        ->assertNotFound();
    $this->patchJson(route('pbx.queues.agent-availability', [$queue, $agent]), ['available' => true])
        ->assertOk()->assertJsonPath('available', true);
    $this->postJson(route('pbx.agents.set-status', $agent), ['status' => 'on_break'])->assertOk();
    $this->deleteJson(route('pbx.queues.destroy', $queue))->assertOk()->assertJsonPath('id', $queue->id);
    $this->delete(route('pbx.agents.destroy', $agent))->assertRedirect();
    $this->assertDatabaseHas('call_queues', ['id' => $foreignQueue->id, 'name' => 'Support']);
    $this->assertDatabaseHas('call_agents', ['id' => $foreignAgent->id, 'status' => $foreignAgent->status]);
});

it('distinguishes native callcenter strategies from legacy FIFO settings', function () {
    foreach (CallQueue::MANAGED as $strategy => $native) {
        expect((new CallQueue(['strategy' => $strategy]))->usesManagedAgents())->toBeTrue();
    }
    expect((new CallQueue(['strategy' => 'ring-all']))->usesManagedAgents())->toBeFalse()
        ->and(CallQueue::MANAGED['managed-fewest-calls'])->toBe('agent-with-fewest-calls');
});

it('returns only aggregate live counts and refuses malformed or foreign queue results', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $this->freezeTime();
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id])->assignRole('admin');
    $queue = CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Lab', 'enabled' => true,
        'strategy' => 'managed-round-robin']);
    $url = route('pbx.queues.snapshot', $queue);
    $name = "nexvary-q-{$queue->id}@{$tenant->sipDomain()}";
    $header = "queue|uuid|cid_number|state|joined_epoch\n";
    $row = fn ($state, $age) => $name.'|'.\Illuminate\Support\Str::uuid().'|12345|'.$state.'|'.(now()->timestamp - $age)."\n";
    $first = $row('Waiting', 5);
    $uuid = explode('|', $first)[1];
    $duplicate = $header.$first.str_replace($uuid, strtoupper($uuid), $first)."+OK\n";
    $body = $header.$row('Waiting', 5).$row('Trying', 20).$row('Answered', 80).$row('Abandoned', 55)."+OK\n";
    $this->mock(\App\Services\PBX\FreeSwitchService::class)->shouldReceive('api')
        ->with("callcenter_config queue list members {$name}")->times(5)
        ->andReturn($body, str_replace($name, 'foreign', $body), '-ERR', $duplicate, '+OK');
    $this->actingAs($other)->getJson($url)->assertNotFound();
    $this->actingAs($admin)->getJson($url)->assertOk()->assertExactJson(['waiting' => 2, 'active' => 1, 'longest_seconds' => 20]);
    $this->getJson($url)->assertStatus(503);
    $this->getJson($url)->assertStatus(503);
    $this->getJson($url)->assertStatus(503);
    $this->getJson($url)->assertOk()->assertExactJson(['waiting' => 0, 'active' => 0, 'longest_seconds' => 0]);
});

it('renders only assigned priority tiers and rejects out-of-range levels', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $line = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true, 'number' => '1209']);
    $agent = CallAgent::factory()->create(['tenant_id' => $tenant->id, 'extension_id' => $line->id]);
    $other = CallAgent::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $this->mock(QueueProvisioningService::class)->shouldReceive('provision')->once();
    $params = ['wrap_up_seconds' => 37, 'name' => 'Tiers', 'strategy' => 'managed-priority', 'agent_ids' => [$agent->id]];
    $this->actingAs($admin)->postJson(route('pbx.queues.store'), $params + ['tiers' => [$agent->id => 11]])
        ->assertUnprocessable();
    foreach ([-1, 3601] as $invalid) {
        $this->postJson(route('pbx.queues.store'), ['wrap_up_seconds' => $invalid] + $params)
            ->assertUnprocessable()->assertJsonValidationErrors('wrap_up_seconds');
    }
    $this->post(route('pbx.queues.store'), $params + ['tiers' => [$agent->id => 3, $other->id => 2]])
        ->assertRedirect();
    $queue = CallQueue::forTenant($tenant->id)->sole();
    expect((int) $queue->agents()->sole()->pivot->priority)->toBe(3);
    $service = app(\App\Services\PBX\ManagedQueueProvisioningService::class);
    $xml = (new ReflectionMethod($service, 'renderDefinitions'))->invoke($service, $queue, 'test.example', 'test');
    expect($queue->wrap_up_seconds)->toBe(37)
        ->and($xml['agents'])->toContain('wrap-up-time="37"')
        ->and($xml['tiers'])->toContain('level="3"')
        ->and($xml['queues'])->toContain('name="tier-rules-apply" value="true"');
});

it('patches priority tiers by UUID without replacing or signing out existing members', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $member = CallAgent::factory()->create([
        'id' => 'abcdef12-3456-4789-8abc-123456789abc', 'tenant_id' => $tenant->id,
    ]);
    $other = CallAgent::factory()->create(['tenant_id' => $tenant->id]);
    $fields = ['name' => 'Priority', 'strategy' => 'managed-priority'];
    $queue = CallQueue::create(['tenant_id' => $tenant->id] + $fields);
    $queue->agents()->attach($member->id, ['tenant_id' => $tenant->id, 'priority' => 2, 'status' => 'available']);
    $url = route('pbx.queues.update', $queue);
    $this->mock(QueueProvisioningService::class)->shouldReceive('provision')->once();

    $this->actingAs($admin)->patchJson($url, $fields + ['tiers' => [
        $member->id => 1, strtoupper($member->id) => 7,
    ]])->assertUnprocessable()->assertJsonValidationErrors('tiers');
    expect((int) $queue->agents()->sole()->pivot->priority)->toBe(2);

    $this->patchJson($url, $fields + ['tiers' => [
        strtoupper($member->id) => 4, $other->id => 8,
    ]])->assertRedirect();
    $retained = $queue->agents()->sole();
    expect($retained->id)->toBe($member->id)
        ->and($retained->pivot->status)->toBe('available')
        ->and((int) $retained->pivot->priority)->toBe(4);
});

it('counts live assigned agents without exposing contacts or reporting wrap-up as available', function () {
    $this->freezeTime();
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $queue = CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Presence', 'enabled' => true,
        'strategy' => 'managed-round-robin']);
    $name = "nexvary-q-{$queue->id}@{$tenant->sipDomain()}";
    $url = route('pbx.queues.snapshot', $queue).'?agents=1';
    $tier = "queue|agent|state\n";
    $rows = "name|contact|status|state|last_bridge_end|wrap_up_time|ready_time|external_calls_count\n";
    $now = now()->timestamp;
    foreach ([
        ['Available', 'Waiting', $now - 2, 0, 0],
        ['Logged Out', 'Waiting', $now - 2, 0, 0],
        ['Available', 'Waiting', $now - 6, 0, 0],
        ['Available', 'Waiting', $now - 5, 0, 0],
        ['Available', 'Waiting', 0, $now + 2, 0],
        ['On Break', 'Waiting', 0, 0, 0],
        ['Logged Out', 'Waiting', 0, 0, 0],
        ['Available', 'In a queue call', 0, 0, 0],
        ['Available', 'Receiving', 0, 0, 0],
        ['Available', 'Waiting', 0, 0, 1],
    ] as [$status, $state, $ended, $ready, $external]) {
        $agent = CallAgent::factory()->create(['tenant_id' => $tenant->id]);
        $queue->agents()->attach($agent->id, ['tenant_id' => $tenant->id]);
        $id = "nx-q-{$queue->id}-{$agent->id}";
        $tier .= "$name|$id|Ready\n";
        $last = "$id|hidden|$status|$state|$ended|5|$ready|$external\n";
        $rows .= $last;
    }
    $switch = $this->mock(\App\Services\PBX\FreeSwitchService::class);
    $switch->shouldReceive('api')->with("callcenter_config queue list members $name")->times(5)->andReturn('+OK');
    $switch->shouldReceive('api')->with("callcenter_config queue list tiers $name")->times(5)
        ->andReturn($tier.'+OK', str_replace($name, 'other', $tier).'+OK', $tier.'+OK');
    $switch->shouldReceive('api')->with("callcenter_config queue list agents $name")->times(4)
        ->andReturn($rows.'+OK', $rows.$last.'+OK', str_replace($last, '', $rows).'+OK', str_replace('|5|', '|bad|', $rows).'+OK');
    foreach ([-10, 10] as $minutes) {
        \Illuminate\Support\Facades\DB::table('queue_callbacks')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id,
            'queue_id' => $queue->id, 'destination' => '100', 'due_at' => now()->addMinutes($minutes)->toIso8601String(),
        ]);
    }
    $this->actingAs($admin)->getJson($url.'&daily=1')->assertOk()->assertExactJson([
        'daily' => ['answered' => 0, 'missed' => 0, 'abandoned' => 0, 'wait' => null, 'sla' => null, 'due' => 1],
        'waiting' => 0, 'active' => 0, 'longest_seconds' => 0, 'available_agents' => 1, 'busy_agents' => 3, 'wrap_up_agents' => 2,
    ]);
    for ($i = 0; $i < 4; $i++) {
        $this->getJson($url)->assertServiceUnavailable();
    }
});

it('isolates agent wait, talk and inclusive SLA from other tenants and older shifts', function () {
    config(['nexvary.installed' => true]);
    $this->freezeTime();
    $tenant = Tenant::factory()->create();
    $queue = CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Stats', 'enabled' => true,
        'strategy' => 'managed-round-robin']);
    $agents = CallAgent::factory()->count(2)->create(['tenant_id' => $tenant->id]);
    $foreign = Tenant::factory()->create();
    foreach ([[0, 20, 42, 1], [0, 21, 40, 2], [1, 8, 18, 1], [1, 32, 1, 25]] as [$index, $wait, $talk, $hours]) {
        $end = now()->subHours($hours);
        \App\Models\CallRecord::forceCreate([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id, 'queue_id' => $queue->id,
            'direction' => 'inbound', 'caller_id_number' => '100', 'destination_number' => '200',
            'started_at' => $end->copy()->subMinutes(2), 'ended_at' => $end, 'queue_result' => 'answered',
            'queue_wait' => $wait, 'queue_talk' => $talk, 'queue_agent_id' => $agents[$index]->id,
        ]);
    }
    $rows = \App\Services\PBX\QueueReport::talk($queue)['agents']->keyBy('name');
    $first = $rows[$agents[0]->name];
    expect($rows)->toHaveCount(2);
    expect((float) $first->wait)->toBe(20.5)->and((float) $first->talk)->toBe(41.0)
        ->and((float) $first->sla)->toBe(50.0)->and((float) $rows[$agents[1]->name]->sla)->toBe(100.0);
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $url = route('pbx.queues.history', $queue);
    $this->actingAs($admin)->getJson($url.'?interval=week')->assertUnprocessable();
    $daily = $this->getJson($url.'?interval=day')->assertOk()->assertJsonCount(31)->json();
    $monthly = $this->getJson($url.'?interval=month')->assertOk()->assertJsonCount(12)->json();
    expect(array_sum(array_column($daily, 'answered')))->toBe(4)
        ->and(array_sum(array_column($monthly, 'answered')))->toBe(4)
        ->and($daily[0]['asa'])->toBeNull()->and($daily[0]['sla'])->toBeNull();
    $outsider = User::factory()->create(['tenant_id' => $foreign->id])->assignRole('admin');
    $this->actingAs($outsider)->getJson($url.'?interval=day')->assertNotFound();
    $queue->tenant_id = $foreign->id;
    expect(\App\Services\PBX\QueueReport::talk($queue)['agents'])->toBeEmpty();
});
