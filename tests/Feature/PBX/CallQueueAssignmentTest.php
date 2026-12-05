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
