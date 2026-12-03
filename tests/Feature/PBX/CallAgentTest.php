<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\QueueProvisioningService;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->tenant = Tenant::factory()->create();
    $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->user->assignRole(Role::findOrCreate('admin', 'web'));
});

it('admin can create a call agent', function () {
    $this->actingAs($this->user)
        ->post(route('pbx.agents.store'), [
            'name'        => 'Alice Support',
            'status'      => 'available',
            'skill_level' => 3,
            'enabled'     => true,
        ])
        ->assertRedirect(route('pbx.agents.index'));

    expect(CallAgent::where('name', 'Alice Support')->exists())->toBeTrue();
});

it('agent belongs to creating tenant', function () {
    $this->actingAs($this->user)
        ->post(route('pbx.agents.store'), [
            'name'   => 'Bob Agent',
            'status' => 'available',
        ]);

    expect(CallAgent::where('tenant_id', $this->tenant->id)->exists())->toBeTrue();
});

it('cross-tenant admin cannot access another tenant agent', function () {
    $other = Tenant::factory()->create();
    $agent = CallAgent::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($this->user)
        ->delete(route('pbx.agents.destroy', $agent))
        ->assertStatus(404);
});

it('agent status can be updated via JSON endpoint', function () {
    $agent = CallAgent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'status'    => 'available',
    ]);

    $this->actingAs($this->user)
        ->postJson(route('pbx.agents.set-status', $agent), ['status' => 'on_break'])
        ->assertJson(['ok' => true, 'status' => 'on_break']);

    expect($agent->fresh()->status)->toBe('on_break');
});

it('reconciles a signed-in agent through break, return and logout within its own tenant', function () {
    $extension = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'enabled' => true]);
    $agent = CallAgent::factory()->create([
        'tenant_id' => $this->tenant->id, 'extension_id' => $extension->id,
        'enabled' => true, 'status' => 'available',
    ]);
    $queue = CallQueue::create([
        'tenant_id' => $this->tenant->id, 'name' => 'Managed support',
        'strategy' => CallQueue::MANAGED_STRATEGY, 'enabled' => true,
    ]);
    $queue->agents()->attach($agent->id, ['tenant_id' => $this->tenant->id]);
    $otherTenant = Tenant::factory()->create();
    $otherAdmin = User::factory()->create(['tenant_id' => $otherTenant->id]);
    $otherAdmin->assignRole(Role::findOrCreate('admin', 'web'));
    $member = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $availability = route('pbx.queues.agent-availability', [$queue, $agent]);
    $status = route('pbx.agents.set-status', $agent);

    $provisioning = $this->mock(QueueProvisioningService::class);
    foreach ([['available', 'available'], ['on_break', 'available'], ['available', 'available'],
        ['available', 'logged_out']] as [$state, $presence]) {
        $provisioning->shouldReceive('provision')->once()->ordered()->withArgs(function (CallQueue $current) use ($queue, $agent, $state, $presence) {
            $member = $current->agents()->findOrFail($agent->id);

            return $current->is($queue) && $member->status === $state && $member->pivot->status === $presence;
        });
    }

    $this->actingAs($otherAdmin)->postJson($status, ['status' => 'on_break'])->assertNotFound();
    $this->patchJson($availability, ['available' => true])->assertNotFound();
    $this->actingAs($member)->postJson($status, ['status' => 'on_break'])->assertForbidden();
    $this->patchJson($availability, ['available' => true])->assertForbidden();

    $this->actingAs($this->user)->patch($availability, ['available' => true])->assertRedirect();
    $this->postJson($status, ['status' => 'on_break'])->assertOk()->assertJsonPath('status', 'on_break');
    $this->patchJson($availability, ['available' => true])->assertConflict();
    $this->postJson($status, ['status' => 'available'])->assertOk()->assertJsonPath('status', 'available');
    $this->patch($availability, ['available' => false])->assertRedirect();

    expect($queue->agents()->findOrFail($agent->id)->pivot->status)->toBe('logged_out');
});

it('rejects assigning another tenant extension when creating or editing an agent', function () {
    $extension = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $agent = CallAgent::factory()->create(['tenant_id' => $this->tenant->id]);
    $payload = ['name' => 'Support Agent', 'status' => 'available', 'extension_id' => $extension->id];

    $this->actingAs($this->user)->postJson(route('pbx.agents.store'), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('extension_id');
    $this->patchJson(route('pbx.agents.update', $agent), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('extension_id');
});
