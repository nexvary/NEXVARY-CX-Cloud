<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->admin = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
});

it('accepts an active device token until expiry or account suspension', function () {
    $device = $this->admin->createToken('device-current', ['mobile'], now()->addMinute());
    $this->withToken($device->plainTextToken)->getJson('/api/user')->assertOk();
    auth()->forgetGuards();

    $this->travel(2)->minutes();
    $this->getJson('/api/user')->assertUnauthorized();
    auth()->forgetGuards();
    $this->travelBack();

    $this->admin->update(['active' => false]);
    $this->getJson('/api/user')->assertUnauthorized();
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/status')->assertUnauthorized();
});

it('rejects stale tenant tokens while a separate tenant retains mobile access', function () {
    $tenant = Tenant::findOrFail($this->admin->tenant_id);
    $stale = $this->admin->createToken('old-device', ['mobile']);
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $otherDevice = $other->createToken('other-device', ['mobile']);

    $tenant->update(['status' => 'suspended']);
    $tenant->increment('access_generation');
    $this->withToken($stale->plainTextToken)->getJson('/api/mobile/v1/status')->assertUnauthorized();
    auth()->forgetGuards();
    $this->withToken($otherDevice->plainTextToken)->getJson('/api/user')->assertOk();

    $tenant->update(['status' => 'active']);
    auth()->forgetGuards();
    $this->withToken($stale->plainTextToken)->getJson('/api/user')->assertUnauthorized();
    $current = $this->admin->createToken('new-device', ['mobile']);
    auth()->forgetGuards();
    $this->withToken($current->plainTextToken)->getJson('/api/user')->assertOk();
});

it('enforces current role and device ownership for management and rejects the revoked client', function () {
    $admin = $this->admin->createToken('device-admin', ['mobile', 'mobile.admin'], now()->addHour());
    $device = $this->admin->createToken('device-current', ['mobile'], now()->addHour());
    $foreignUser = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $foreign = $foreignUser->createToken('device-foreign', ['mobile'], now()->addHour());
    $devicePath = '/api/mobile/v1/devices/'.$device->accessToken->id;

    $this->withToken($device->plainTextToken)->getJson('/api/user')->assertOk();
    auth()->forgetGuards();
    $this->withToken($admin->plainTextToken)->getJson('/api/mobile/v1/devices')->assertOk()->assertJsonCount(2, 'data');
    auth()->forgetGuards();
    $this->deleteJson('/api/mobile/v1/devices/'.$foreign->accessToken->id)->assertNotFound();
    auth()->forgetGuards();

    $this->admin->removeRole('admin');
    $this->getJson('/api/mobile/v1/devices')->assertUnauthorized();
    auth()->forgetGuards();
    $this->deleteJson($devicePath)->assertUnauthorized();
    auth()->forgetGuards();

    $this->admin->assignRole('admin');
    $this->deleteJson($devicePath)->assertOk()->assertJson(['revoked' => true]);
    auth()->forgetGuards();
    $this->withToken($device->plainTextToken)->getJson('/api/user')->assertUnauthorized();
    auth()->forgetGuards();
    $this->withToken($foreign->plainTextToken)->getJson('/api/user')->assertOk();
});

it('reports observed PostgreSQL failure and recovery in Android status', function () {
    config(['nexvary.freeswitch.fusionpbx' => true]);
    $monitor = Mockery::mock(App\Services\PBX\PbxServiceMonitor::class);
    $monitor->shouldReceive('databaseHealthy')->twice()->andReturn(false, true);
    $this->app->instance(App\Services\PBX\PbxServiceMonitor::class, $monitor);
    $device = $this->admin->createToken('health-only', ['mobile']);

    $this->withToken($device->plainTextToken)->getJson('/api/mobile/v1/status')
        ->assertOk()->assertJsonPath('services.postgresql', 'down');
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/status')->assertOk()->assertJsonPath('services.postgresql', 'up');
});
