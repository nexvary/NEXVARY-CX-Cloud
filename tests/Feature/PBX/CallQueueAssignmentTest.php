<?php

use App\Models\CallAgent;
use App\Models\CallQueue;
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
