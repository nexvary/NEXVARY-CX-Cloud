<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('keeps a tenant-bound administrator within organization scope for platform web operations', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.manage_tenant_xml' => true]);
    $own = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $role = Role::findOrCreate('superadmin', 'web');
    $actor = User::factory()->create(['tenant_id' => $own->id])->assignRole($role);
    $foreignUser = User::factory()->create(['tenant_id' => $foreign->id]);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldNotReceive('bgapi');

    $this->actingAs($actor)->get('/admin')->assertInertia(fn ($page) => $page->where('availableTenants', []));
    $this->get('/admin/extensions')->assertInertia(fn ($page) => $page->where('availableTenants', []));
    $this->post('/admin/select-tenant', ['tenant_id' => $foreign->id])->assertForbidden();
    $this->get('/settings/organization')->assertInertia(fn ($page) => $page->where('canManageTenants', false)
        ->where('canChangeLifecycle', false)->where('organization.name', $own->name)->where('tenants', []));
    $this->get('/settings/users')->assertInertia(fn ($page) => $page->where('canCreate', false)->where('tenants', [])
        ->has('users.data', 1)->where('users.data.0.id', $actor->id));

    $this->post('/settings/organization/tenants')->assertForbidden();
    $this->patch("/settings/organization/tenants/{$foreign->id}", ['name' => 'Synthetic replacement'])->assertForbidden();
    $this->post("/settings/organization/tenants/{$foreign->id}/lifecycle", ['action' => 'suspend'])->assertForbidden();
    $this->post('/settings/users')->assertForbidden();
    $this->post('/settings/users/groups')->assertForbidden();
    $this->patch("/settings/users/{$foreignUser->id}/membership", ['tenant_role' => 'admin'])->assertForbidden();
    $this->post('/settings/server/freeswitch/restart')->assertForbidden();
    $this->post('/settings/devices/pair/organizations')->assertForbidden();
    $this->assertDatabaseHas('tenants', ['id' => $foreign->id, 'name' => $foreign->name, 'status' => 'active']);
});

it('denies platform organization management to a tenant-bound mobile grant', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => true]);
    $own = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $role = Role::findOrCreate('superadmin', 'web');
    $actor = User::factory()->create(['tenant_id' => $own->id])->assignRole($role);
    $token = $actor->createToken('synthetic mobile grant', ['mobile', 'mobile.organizations.manage'])->plainTextToken;

    $this->withToken($token)->getJson('/api/mobile/v1/status?include=details')->assertOk()
        ->assertJsonPath('capabilities.organization_management', false);
    $this->getJson('/api/mobile/v1/organizations')->assertForbidden();
    $this->postJson('/api/mobile/v1/organizations')->assertForbidden();
    $this->patchJson("/api/mobile/v1/organizations/{$foreign->id}", ['name' => 'Synthetic replacement'])->assertForbidden();
    $this->postJson("/api/mobile/v1/organizations/{$foreign->id}/lifecycle", ['action' => 'suspend'])->assertForbidden();

    $platform = User::factory()->create(['tenant_id' => null])->assignRole($role);
    $authorized = $platform->createToken('synthetic platform grant', ['mobile', 'mobile.organizations.manage'])->plainTextToken;
    auth()->forgetGuards();
    $this->withToken($authorized)->getJson('/api/mobile/v1/organizations')->assertOk()->assertJsonCount(2, 'data');
});
