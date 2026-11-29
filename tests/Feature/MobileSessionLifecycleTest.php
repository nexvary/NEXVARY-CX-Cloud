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
    $this->getJson('/api/mobile/v1/devices')->assertForbidden();
    auth()->forgetGuards();
    $this->deleteJson($devicePath)->assertForbidden();
    auth()->forgetGuards();

    $this->admin->assignRole('admin');
    $this->deleteJson($devicePath)->assertOk()->assertJson(['revoked' => true]);
    auth()->forgetGuards();
    $this->withToken($device->plainTextToken)->getJson('/api/user')->assertUnauthorized();
    auth()->forgetGuards();
    $this->withToken($foreign->plainTextToken)->getJson('/api/user')->assertOk();
});
