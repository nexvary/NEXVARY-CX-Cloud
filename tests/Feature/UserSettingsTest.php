<?php

use App\Models\Tenant;
use App\Models\TenantUserGroup;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(fn () => config(['nexvary.installed' => true]));

it('lists accounts and creates a tenant agent through user settings', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $this->actingAs($owner)->get('/settings/users')->assertInertia(fn ($page) => $page
        ->component('Settings/Users')->where('canCreate', true)->where('users.data.0.id', $owner->id)
        ->missing('users.data.0.password'));

    $this->post('/settings/users', [
        'name' => 'New Agent',
        'email' => 'Agent@example.test',
        'password' => 'Local-test-password-12',
        'password_confirmation' => 'Local-test-password-12',
        'tenant_id' => $tenant->id,
        'role' => 'superadmin',
    ])->assertRedirect('/settings/users');

    $agent = User::where('email', 'agent@example.test')->sole();
    expect($agent->tenant_id)->toBe($tenant->id)
        ->and($agent->getRoleNames()->all())->toBe(['agent'])
        ->and(Hash::check('Local-test-password-12', $agent->password))->toBeTrue();
});

it('limits tenant administrators to their own accounts and blocks creation', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($admin)->get('/settings/users')->assertInertia(fn ($page) => $page
        ->where('canCreate', false)->has('users.data', 1)->where('users.data.0.id', $admin->id));
    $this->post('/settings/users')->assertForbidden();
});

it('maintains group membership and effective roles through owner changes', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $tenant = Tenant::factory()->create();

    $this->actingAs($owner)->post('/settings/users/groups', [
        'tenant_id' => $tenant->id, 'name' => 'Dispatch', 'role' => 'admin',
    ])->assertRedirect('/settings/users');
    $group = TenantUserGroup::where('tenant_id', $tenant->id)->sole();
    $this->post('/settings/users', [
        'name' => 'Dispatcher', 'email' => 'dispatch@example.test', 'tenant_id' => $tenant->id,
        'password' => 'Local-test-password-23', 'password_confirmation' => 'Local-test-password-23',
        'group_id' => $group->id,
    ])->assertRedirect('/settings/users');
    $member = User::where('email', 'dispatch@example.test')->sole();
    expect($member->group_id)->toBe($group->id)->and($member->hasRole('admin'))->toBeTrue();
    $member->createToken('dispatcher', ['mobile']);
    $this->actingAs($member)->get('/settings/users')->assertOk();
    $this->patch("/settings/users/groups/{$group->id}", ['name' => 'Supervisor', 'role' => 'admin'])->assertForbidden();

    $this->actingAs($owner)->patch("/settings/users/groups/{$group->id}", [
        'name' => 'Dispatch agents', 'role' => 'agent',
    ])->assertRedirect('/settings/users');
    expect($group->fresh()->name)->toBe('Dispatch agents')
        ->and($member->fresh()->getRoleNames()->all())->toBe(['agent'])
        ->and($member->tokens()->count())->toBe(0);
    $this->actingAs($member->fresh())->get('/settings/users')->assertForbidden();

    $this->actingAs($owner)->delete("/settings/users/groups/{$group->id}")->assertSessionHasErrors('group');
    $this->patch("/settings/users/{$member->id}/membership", ['group_id' => null, 'tenant_role' => 'agent'])
        ->assertRedirect('/settings/users');
    expect($member->fresh()->group_id)->toBeNull();
    $this->delete("/settings/users/groups/{$group->id}")->assertRedirect('/settings/users');
    $this->assertDatabaseMissing('tenant_user_groups', ['id' => $group->id]);
});

it('keeps equal group names and member changes isolated across organizations', function () {
    $owner = User::factory()->create();
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));

    $group = TenantUserGroup::create(['tenant_id' => $tenant->id, 'name' => 'Dispatch', 'role' => 'agent']);
    $foreign = TenantUserGroup::create(['tenant_id' => $other->id, 'name' => 'Dispatch', 'role' => 'admin']);
    $foreignMember = User::factory()->create(['tenant_id' => $other->id])->assignRole('admin');
    $this->actingAs($admin)->get('/settings/users')->assertInertia(fn ($page) => $page
        ->has('groups', 1)->where('groups.0.id', $group->id));
    $this->patch("/settings/users/{$admin->id}/membership", ['group_id' => $foreign->id])->assertForbidden();
    $this->patch("/settings/users/{$foreignMember->id}/membership", ['tenant_role' => 'agent'])->assertForbidden();
    $this->patch("/settings/users/groups/{$foreign->id}", ['name' => 'Renamed', 'role' => 'agent'])->assertForbidden();
    $this->delete("/settings/users/groups/{$foreign->id}")->assertForbidden();

    auth()->forgetGuards();
    $token = $owner->createToken('unrelated mobile fixture', ['mobile'])->plainTextToken;
    $this->withToken($token)->patchJson("/settings/users/{$admin->id}/membership", ['tenant_role' => 'agent'])->assertUnauthorized();
    $this->deleteJson("/settings/users/groups/{$group->id}")->assertUnauthorized();

    $this->actingAs($owner)->patch("/settings/users/{$admin->id}/membership", ['group_id' => $foreign->id])
        ->assertSessionHasErrors('group_id');
    $this->patch("/settings/users/{$admin->id}/membership", ['tenant_role' => 'superadmin'])
        ->assertSessionHasErrors('tenant_role');
    expect($admin->fresh()->group_id)->toBeNull()->and($admin->fresh()->getRoleNames()->all())->toBe(['admin']);
    expect($foreignMember->fresh()->getRoleNames()->all())->toBe(['admin'])
        ->and($foreign->fresh()->name)->toBe('Dispatch')->and($foreign->fresh()->role)->toBe('admin');

    expect(fn () => $admin->forceFill(['group_id' => $foreign->id])->save())->toThrow(QueryException::class);
});
