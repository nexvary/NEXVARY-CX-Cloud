<?php

use App\Models\DeviceProvision;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\DeviceProvisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(fn() => config(['nexvary.installed' => true]));

function makeProvAdmin(): array
{
    $t = Tenant::factory()->create();
    $u = User::factory()->create(['tenant_id' => $t->id]);
    $u->assignRole(Role::findOrCreate('admin', 'web'));
    return [$t, $u];
}

it('admin can create a device provision and receives a token', function () {
    [, $user] = makeProvAdmin();
    $ext = Extension::factory()->create(['tenant_id' => $user->tenant_id]);

    $response = $this->actingAs($user)->post('/pbx/device-provisions', [
        'extension_id' => $ext->id,
        'device_type'  => 'yealink',
        'enabled'      => true,
    ]);

    $response->assertRedirect('/pbx/device-provisions');
    $this->assertDatabaseHas('device_provisions', [
        'extension_id' => $ext->id,
        'device_type'  => 'yealink',
    ]);
});

it('provision endpoint returns 404 for unknown token', function () {
    $this->get('/provision/' . str_repeat('a', 64))->assertNotFound();
});

it('provision endpoint returns device XML for valid token', function () {
    $tenant = Tenant::factory()->create();
    $ext    = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1001']);
    ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();

    $prov = DeviceProvision::create([
        'tenant_id'            => $tenant->id,
        'extension_id'         => $ext->id,
        'device_type'          => 'yealink',
        'provision_token_hash' => $hash,
        'enabled'              => true,
    ]);

    $service = Mockery::mock(DeviceProvisionService::class);
    $service->shouldReceive('render')->once()->andReturn('<xml/>');
    $service->shouldReceive('contentType')->once()->andReturn('text/xml');
    $service->shouldReceive('filename')->once()->andReturn('test.cfg');
    app()->instance(DeviceProvisionService::class, $service);

    $this->get('/provision/' . $raw)->assertOk()->assertHeader('Content-Type', 'text/xml; charset=utf-8');
});

it('provision endpoint is disabled for a disabled record', function () {
    ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();
    DeviceProvision::create([
        'device_type'          => 'generic',
        'provision_token_hash' => $hash,
        'enabled'              => false,
    ]);
    $this->get('/provision/' . $raw)->assertNotFound();
});

it('cross-tenant admin cannot access another tenant provision', function () {
    [, $userA] = makeProvAdmin();
    [$tenantB,] = makeProvAdmin();
    ['hash' => $hash] = DeviceProvision::generateToken();
    $prov = DeviceProvision::create([
        'tenant_id'            => $tenantB->id,
        'device_type'          => 'generic',
        'provision_token_hash' => $hash,
        'enabled'              => true,
    ]);
    $this->actingAs($userA)->delete('/pbx/device-provisions/' . $prov->id)->assertNotFound();
});

it('serves scoped generic SIP settings privately and revokes the previous URL', function () {
    [$tenant, $owner] = makeProvAdmin();
    [$otherTenant, $outsider] = makeProvAdmin();
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '9771', 'enabled' => true]);
    $foreignExtension = Extension::factory()->create(['tenant_id' => $otherTenant->id, 'enabled' => true]);
    $token = DeviceProvision::generateToken();
    $provision = DeviceProvision::create([
        'tenant_id' => $tenant->id,
        'extension_id' => $extension->id,
        'device_type' => 'generic',
        'provision_token_hash' => $token['hash'],
        'enabled' => true,
    ]);
    $base = '/pbx/device-provisions/'.$provision->id;
    $url = '/provision/'.$token['raw'];

    $this->get($url)->assertOk()->assertSee('<username>9771</username>', false)
        ->assertSee('<domain>'.$tenant->sipDomain().'</domain>', false)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $this->actingAs($outsider)->postJson($base.'/regenerate-token')->assertNotFound();
    $rotation = $this->actingAs($owner)->postJson($base.'/regenerate-token')->assertOk();
    $replacement = '/provision/'.$rotation->json('token');
    $this->get($url)->assertNotFound();
    $this->get($replacement)->assertOk();
    $this->patchJson($base, ['extension_id' => $foreignExtension->id, 'device_type' => 'generic'])
        ->assertUnprocessable()->assertJsonValidationErrors('extension_id');

    $provision->update(['extension_id' => $foreignExtension->id]);
    $this->get($replacement)->assertNotFound();
    $provision->update(['extension_id' => $extension->id]);
    $extension->update(['enabled' => false]);
    $this->get($replacement)->assertNotFound();
});

it('enforces ownership and capability before changing or deleting a provision', function (bool $mobile, string $action) {
    [$tenant, $owner] = makeProvAdmin();
    [, $foreign] = makeProvAdmin();
    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    if ($mobile) {
        foreach ([$owner, $foreign] as $admin) {
            $admin->update([
                'mfa_enabled' => true,
                'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString((new \PragmaRX\Google2FA\Google2FA)->generateSecretKey()),
            ]);
        }
    }
    $record = DeviceProvision::create([
        'tenant_id' => $tenant->id, 'device_type' => 'generic',
        'provision_token_hash' => DeviceProvision::generateToken()['hash'],
        'enabled' => true,
    ]);
    $this->mock(\App\Services\PBX\FreeSwitchService::class)->shouldNotReceive('connect');
    $this->mock(\App\Services\PBX\FusionPbxConfigService::class);
    $prefix = $mobile ? '/api/mobile/v1' : '/pbx';
    $url = $prefix.'/device-provisions/'.$record->id.($action === 'rotate' ? '/regenerate-token' : '');
    $before = DeviceProvision::withoutGlobalScopes()->findOrFail($record->id)->getRawOriginal();

    $run = fn () => match ($action) {
        'update' => $this->patchJson($url, ['device_type' => 'generic', 'enabled' => false]),
        'delete' => $this->deleteJson($url),
        'rotate' => $this->postJson($url),
    };
    if ($mobile) {
        $this->withToken($owner->createToken('other module fixture', ['mobile', 'mobile.extensions.manage'])->plainTextToken);
    } else {
        $this->actingAs($member);
    }
    $run()->assertForbidden();
    if ($mobile) {
        auth()->forgetGuards();
        $this->withToken($foreign->createToken('foreign provisioning fixture', ['mobile', 'mobile.provisioning.manage'])->plainTextToken);
    } else {
        $this->actingAs($foreign);
    }
    $run()->assertNotFound();
    expect(DeviceProvision::withoutGlobalScopes()->findOrFail($record->id)->getRawOriginal())->toEqual($before);

    if ($mobile) {
        auth()->forgetGuards();
        $this->withToken($owner->createToken('owner provisioning fixture', ['mobile', 'mobile.provisioning.manage'])->plainTextToken);
    } else {
        $this->actingAs($owner);
    }
    $response = $run();
    if ($action === 'update') {
        $response->assertStatus($mobile ? 200 : 302);
        $this->assertDatabaseHas('device_provisions', ['id' => $record->id, 'enabled' => false]);
    } elseif ($action === 'delete') {
        $response->assertOk()->assertExactJson(['id' => $record->id]);
        $this->assertDatabaseMissing('device_provisions', ['id' => $record->id]);
    } else {
        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        expect(DeviceProvision::withoutGlobalScopes()->findOrFail($record->id)->getRawOriginal('provision_token_hash'))
            ->not->toBe($before['provision_token_hash']);
    }
})->with([false, true])->with(['update', 'delete', 'rotate']);
