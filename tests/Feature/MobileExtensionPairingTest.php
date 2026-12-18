<?php

use App\Models\Extension;
use App\Models\DeviceProvision;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\SipProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ActiveCallService;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\RingGroupProvisioningService;
use App\Services\PBX\SipProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.url' => 'https://pbx.example.test']);
    $this->otp = new Google2FA();
    $this->secret = $this->otp->generateSecretKey();
    $this->admin = User::factory()->create([
        'tenant_id' => Tenant::factory()->create()->id,
        'password' => Hash::make('synthetic-web-password'),
        'mfa_secret' => Crypt::encryptString($this->secret),
        'mfa_enabled' => true,
    ]);
    $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->enrollment = '/settings/devices/pair/extensions';
    $this->exchange = '/api/mobile/v1/pair/exchange';
    $this->device = ['device_name' => 'Test device', 'device_id' => 'test-device'];
});

it('issues a single-use pairing and a short-lived token scoped to extensions', function () {
    $response = $this->actingAs($this->admin)->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $pairing = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];

    auth('web')->logout();
    auth()->forgetGuards();
    $issued = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk();
    expect($issued->headers->get('Cache-Control'))->toContain('no-store');
    $deviceToken = $issued->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($deviceToken);
    expect($token->abilities)->toBe(['mobile', 'mobile.extensions.manage']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.extensions.pairing_issued', 'user_id' => $this->admin->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.extensions.device_enrolled', 'user_id' => $this->admin->id]);
    expect($token->expires_at->isBetween(now()->addMinutes(58), now()->addHour()))->toBeTrue();

    auth()->forgetGuards();
    $this->postJson($this->exchange, $this->device)->assertUnauthorized();

    auth()->forgetGuards();
    $this->withToken($deviceToken)->getJson('/api/mobile/v1/devices')->assertForbidden();
});

it('requires step-up and administrator privileges for extension enrollment', function () {
    $code = $this->otp->getCurrentOtp($this->secret);
    $this->actingAs($this->admin)->postJson($this->enrollment, [
        'current_password' => 'wrong-password',
        'code' => $code,
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => '12345',
    ])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->admin->update(['mfa_enabled' => false]);
    $this->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => $code,
    ])->assertForbidden();
    $this->admin->removeRole('admin');
    $this->actingAs($this->admin)->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => $code,
    ])->assertForbidden();
    expect($this->admin->tokens()->count())->toBe(0);
});

it('preserves read-only pairing and rejects web session token exchange', function () {
    $response = $this->actingAs($this->admin)
        ->postJson('/settings/devices/pair')->assertOk();
    $pairing = $response->json('pairing_token');
    $this->postJson($this->exchange, $this->device)->assertForbidden();
    auth('web')->logout();
    auth()->forgetGuards();

    $deviceToken = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($deviceToken)->abilities)->toBe(['mobile']);
});

it('enrolls a gateway manager without granting extension or device administration', function () {
    $response = $this->actingAs($this->admin)->postJson('/settings/devices/pair/trunks', [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $issued = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($issued);
    expect($token->abilities)->toBe(['mobile', 'mobile.trunks.manage']);
});

it('applies the same tenant and permission checks to mobile routing changes', function () {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $source = App\Models\Extension::factory()->create(['tenant_id' => $this->admin->tenant_id, 'number' => '1101']);
    $foreign = App\Models\Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $route = fn ($extension) => '/api/mobile/v1/extensions/'.$extension->id.'/forward';
    $readOnly = $this->admin->createToken('readonly', ['mobile'], now()->addHour());
    $manager = $this->admin->createToken('routing-manager', ['mobile', 'mobile.extensions.manage'], now()->addHour());
    $data = ['enabled' => true, 'number' => '1102', 'follow_me' => ['1103']];

    $this->withToken($readOnly->plainTextToken)->postJson($route($source), $data)->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($manager->plainTextToken)->postJson($route($foreign), $data)->assertNotFound();
    auth()->forgetGuards();

    $shared = Mockery::mock(App\Services\PBX\ExtensionService::class);
    $shared->shouldReceive('setForward')->once()
        ->with(Mockery::on(fn ($model) => $source->is($model)), '1102', ['1103'])
        ->andReturn($source->fill(['forward_enabled' => true, 'forward_destination' => '1102', 'follow_me_destinations' => ['1103']]));
    $this->app->instance(App\Services\PBX\ExtensionService::class, $shared);
    $this->withToken($manager->plainTextToken)->postJson($route($source), $data)->assertOk()
        ->assertJsonPath('number', '1102')->assertJsonPath('follow_me', ['1103']);
});

it('exchanges a real step-up grant for narrow device administration and denies inactive privileges', function () {
    $response = $this->actingAs($this->admin)->postJson('/settings/devices/pair/devices', [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();

    $this->withToken($pairing)->getJson('/api/user')->assertUnauthorized();
    auth()->forgetGuards();
    $issued = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($issued);
    expect($token->abilities)->toBe(['mobile', 'mobile.devices.manage']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.devices.device_enrolled', 'user_id' => $this->admin->id]);

    auth()->forgetGuards();
    $this->withToken($issued)->getJson('/api/mobile/v1/devices')->assertOk()
        ->assertJsonPath('data.0.id', $token->id)
        ->assertJsonPath('data.0.current', true)
        ->assertJsonPath('data.0.label', $this->device['device_name']);
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/trunks')->assertForbidden();

    auth()->forgetGuards();
    $this->admin->removeRole('admin');
    $this->getJson('/api/user')->assertUnauthorized();
    auth()->forgetGuards();

    $this->admin->assignRole('admin');
    $this->deleteJson('/api/mobile/v1/devices/'.$token->id)->assertOk()->assertJson(['revoked' => true]);
    auth()->forgetGuards();
    $this->getJson('/api/user')->assertUnauthorized();
});

it('lists and revokes only devices belonging to the signed-in browser account', function () {
    $own = $this->admin->createToken('device-prior-format', ['mobile'], now()->addHour());
    $grant = $this->admin->createToken('pairing-devices', ['mobile.pair', 'mobile.pair.devices'], now()->addMinutes(5));
    $colleague = User::factory()->create(['tenant_id' => $this->admin->tenant_id]);
    $foreign = $colleague->createToken('device-other-account', ['mobile']);

    $inventory = $this->actingAs($this->admin)->getJson('/settings/devices/inventory')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->accessToken->id)
        ->assertJsonPath('data.0.current', false)->assertJsonPath('data.0.label', 'device-prior-format');
    expect($inventory->headers->get('Cache-Control'))->toContain('no-store');
    expect($inventory->getContent())->not->toContain($own->plainTextToken, $own->accessToken->token);

    $this->deleteJson('/settings/devices/'.$grant->accessToken->id)->assertNotFound();
    $this->deleteJson('/settings/devices/'.$foreign->accessToken->id)->assertNotFound();
    $this->deleteJson('/settings/devices/'.$own->accessToken->id)->assertOk()->assertJsonPath('revoked', true);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.device_revoked', 'user_id' => $this->admin->id]);
    $this->assertModelExists($grant->accessToken);
    $this->assertModelExists($foreign->accessToken);
    $this->assertModelMissing($own->accessToken);
});

it('enrolls only ring-group management and scopes mobile publishing and destinations to the tenant', function () {
    $foreign = Tenant::factory()->create();
    $owned = Extension::factory()->create(['tenant_id' => $this->admin->tenant_id, 'number' => '5611', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '5612', 'enabled' => true]);
    $foreignGroup = RingGroup::factory()->create(['tenant_id' => $foreign->id]);
    $provisioning = Mockery::mock(RingGroupProvisioningService::class);
    $provisioning->shouldReceive('provision')->twice()->withArgs(fn (RingGroup $group) => $group->tenant_id === $this->admin->tenant_id);
    $provisioning->shouldReceive('deprovision')->once()->withArgs(fn (RingGroup $group) => $group->tenant_id === $this->admin->tenant_id);
    app()->instance(RingGroupProvisioningService::class, $provisioning);

    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/ring-groups', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $token = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token)->abilities)->toBe(['mobile', 'mobile.ring-groups.manage']);
    $endpoint = '/api/mobile/v1/ring-groups';
    $payload = ['name' => 'Synthetic ring group', 'extension' => '5600', 'strategy' => 'sequential', 'enabled' => true];

    auth()->forgetGuards();
    $this->withToken($token)->getJson($endpoint)->assertOk()->assertJsonCount(0, 'data')
        ->assertJsonPath('options.extension.0.value', $owned->number)->assertJsonCount(1, 'options.extension');
    auth()->forgetGuards();
    $this->postJson($endpoint, $payload + ['members' => ['5612']])->assertUnprocessable()->assertJsonValidationErrors('members.0');
    auth()->forgetGuards();
    $group = $this->postJson($endpoint, $payload + ['members' => [$owned->number]])->assertCreated()
        ->assertJsonPath('enabled', true)->assertJsonPath('members.0.number', $owned->number)->json();

    auth()->forgetGuards();
    $this->patchJson($endpoint.'/'.$group['id'], ['enabled' => false])
        ->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('members.0.number', $owned->number);
    auth()->forgetGuards();
    $this->deleteJson($endpoint.'/'.$foreignGroup->id)->assertNotFound();
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/trunks')->assertForbidden();
    auth()->forgetGuards();
    $this->deleteJson($endpoint.'/'.$group['id'])->assertOk();
    $this->assertSoftDeleted('ring_groups', ['id' => $group['id']]);
});

it('pairs IVR administration and preserves prompts when publishing an eligible tenant menu', function () {
    $tenantId = $this->admin->tenant_id;
    $foreign = Tenant::factory()->create();
    $foreignMenu = IvrMenu::factory()->create(['tenant_id' => $foreign->id]);
    $destination = Extension::factory()->create(['tenant_id' => $tenantId, 'number' => '5721', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '5722', 'enabled' => true]);
    $provisioning = Mockery::mock(IvrProvisioningService::class);
    $provisioning->shouldReceive('provision')->once()->withArgs(fn (IvrMenu $menu) => !$menu->enabled && $menu->tenant_id === $tenantId);
    $provisioning->shouldReceive('provision')->once()->withArgs(fn (IvrMenu $menu) => $menu->enabled && $menu->tenant_id === $tenantId);
    $provisioning->shouldReceive('deprovision')->once()->withArgs(fn (IvrMenu $menu) => $menu->tenant_id === $tenantId);
    app()->instance(IvrProvisioningService::class, $provisioning);

    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/ivr', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $token = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token)->abilities)->toBe(['mobile', 'mobile.ivr.manage']);

    $endpoint = '/api/mobile/v1/ivr';
    auth()->forgetGuards();
    $this->withToken($token)->getJson($endpoint)->assertOk()->assertJsonCount(0, 'data')
        ->assertJsonCount(0, 'options.menus')->assertJsonCount(1, 'options.extensions')
        ->assertJsonPath('options.extensions.0.number', $destination->number);
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/ring-groups')->assertForbidden();

    $payload = ['name' => 'Synthetic IVR', 'enabled' => false, 'prompt_locale' => 'ar',
        'invalid_file' => 'ivr/invalid.wav', 'exit_file' => 'ivr/exit.wav'];
    auth()->forgetGuards();
    $this->postJson($endpoint, $payload)->assertUnprocessable()->assertJsonValidationErrors('greeting_file');
    $payload['greeting_file'] = 'ivr/greeting.wav';
    auth()->forgetGuards();
    $this->postJson($endpoint, $payload + ['entries' => [['digit' => '1', 'action' => 'transfer', 'param' => '5722']]])
        ->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    auth()->forgetGuards();
    $menu = $this->postJson($endpoint, $payload + ['entries' => [['digit' => '1', 'action' => 'transfer', 'param' => '5721']]])
        ->assertCreated()->assertJsonPath('enabled', false)->json();

    $destination->update(['enabled' => false]);
    auth()->forgetGuards();
    $this->patchJson($endpoint.'/'.$menu['id'], ['enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $this->assertDatabaseHas('ivr_menus', ['id' => $menu['id'], 'enabled' => false]);
    $destination->update(['enabled' => true]);
    auth()->forgetGuards();
    $this->patchJson($endpoint.'/'.$menu['id'], ['enabled' => true])->assertOk()->assertJsonPath('enabled', true)
        ->assertJsonPath('prompt_locale', 'ar')->assertJsonPath('greeting_file', 'ivr/greeting.wav')
        ->assertJsonPath('invalid_file', 'ivr/invalid.wav')->assertJsonPath('exit_file', 'ivr/exit.wav')
        ->assertJsonPath('entries.0.param', $destination->number);
    auth()->forgetGuards();
    $this->deleteJson($endpoint.'/'.$foreignMenu->id)->assertNotFound();
    auth()->forgetGuards();
    $this->deleteJson($endpoint.'/'.$menu['id'])->assertOk()->assertJsonPath('id', $menu['id']);
    $this->assertDatabaseMissing('ivr_menus', ['id' => $menu['id']]);
});

it('pairs SIP profile management without granting provisioning and reports observed listener state separately', function () {
    $tenantId = $this->admin->tenant_id;
    $foreign = SipProfile::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $service = Mockery::mock(SipProfileService::class);
    $service->shouldReceive('getStatus')->once()->withArgs(fn (SipProfile $profile) => $profile->tenant_id === $tenantId)
        ->andReturn(['status' => 'not_loaded', 'running' => false]);
    $service->shouldReceive('update')->once()->andReturnUsing(function (SipProfile $profile, array $settings) {
        $profile->update($settings);
    });
    app()->instance(SipProfileService::class, $service);

    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/sip-profiles', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $token = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token)->abilities)->toBe(['mobile', 'mobile.sip-profiles.manage']);
    $endpoint = '/api/mobile/v1/sip-profiles';
    auth()->forgetGuards();
    $payload = ['name' => 'Synthetic listener', 'type' => 'internal', 'sip_port' => 15677, 'enabled' => true];
    $profile = $this->withToken($token)->postJson($endpoint, $payload)->assertCreated()->assertJsonPath('enabled', false)->json();
    auth()->forgetGuards();
    $this->getJson($endpoint)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $profile['id']);
    auth()->forgetGuards();
    $this->patchJson($endpoint.'/'.$profile['id'], array_replace($payload, ['sip_port' => 15678]))
        ->assertOk()->assertJsonPath('sip_port', 15678)->assertJsonPath('enabled', false);
    auth()->forgetGuards();
    $this->getJson($endpoint.'/'.$profile['id'].'/status')->assertOk()->assertJsonPath('running', false)->assertJsonPath('status', 'not_loaded');
    auth()->forgetGuards();
    $this->getJson($endpoint.'/'.$foreign->id.'/status')->assertNotFound();
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/device-provisions')->assertForbidden();
});

it('rotates scoped phone provisioning downloads without changing the assigned SIP credential', function () {
    $tenantId = $this->admin->tenant_id;
    $extension = Extension::factory()->create(['tenant_id' => $tenantId, 'number' => '5718', 'enabled' => true]);
    $before = $extension->getRawOriginal('sip_password');
    $foreign = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'number' => '5719', 'enabled' => true]);
    $foreignProvision = DeviceProvision::create(['tenant_id' => $foreign->tenant_id, 'extension_id' => $foreign->id,
        'device_type' => 'generic', 'provision_token_hash' => DeviceProvision::generateToken()['hash']]);

    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/provisioning', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $token = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token)->abilities)->toBe(['mobile', 'mobile.provisioning.manage']);

    $endpoint = '/api/mobile/v1/device-provisions';
    auth()->forgetGuards();
    $this->withToken($token)->postJson($endpoint, ['device_type' => 'generic', 'extension_id' => $foreign->id])
        ->assertUnprocessable()->assertJsonValidationErrors('extension_id');
    auth()->forgetGuards();
    $created = $this->postJson($endpoint, ['device_type' => 'generic', 'extension_id' => $extension->id])->assertCreated();
    expect($created->headers->get('Cache-Control'))->toContain('no-store');
    $originalPath = parse_url($created->json('provisioning_url'), PHP_URL_PATH);
    $id = $created->json('provision.id');
    $this->get($originalPath)->assertOk()->assertSee('<username>5718</username>', false);

    auth()->forgetGuards();
    $this->getJson($endpoint)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.extension.number', '5718')
        ->assertJsonMissingPath('data.0.provision_token_hash')->assertJsonMissingPath('data.0.token')
        ->assertJsonCount(1, 'extensions');
    auth()->forgetGuards();
    $this->postJson($endpoint.'/'.$foreignProvision->id.'/regenerate-token')->assertNotFound();
    auth()->forgetGuards();
    $rotated = $this->postJson($endpoint.'/'.$id.'/regenerate-token')->assertOk();
    expect($rotated->headers->get('Cache-Control'))->toContain('no-store');
    $this->get($originalPath)->assertNotFound();
    $this->get(parse_url($rotated->json('provisioning_url'), PHP_URL_PATH))->assertOk();
    expect($extension->fresh()->getRawOriginal('sip_password'))->toBe($before);
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/sip-profiles')->assertForbidden();
});

it('enrolls native consultation independently and redacts switch fields from the call list', function () {
    $tenantId = $this->admin->tenant_id;
    $call = (string) \Illuminate\Support\Str::uuid();
    $peer = (string) \Illuminate\Support\Str::uuid();
    Extension::factory()->create(['tenant_id' => $tenantId, 'number' => '6101', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'number' => '6102', 'enabled' => true]);
    $calls = Mockery::mock(ActiveCallService::class);
    $calls->shouldReceive('getCallsForTenant')->once()->with($tenantId, true)->andReturn([
        ['uuid' => $call, 'b_uuid' => $peer, 'cid_num' => '6101', 'dest' => '6103', 'application_data' => 'synthetic-switch-field'],
    ]);
    app()->instance(ActiveCallService::class, $calls);

    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/calls', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $token = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token)->abilities)->toBe(['mobile', 'mobile.calls.manage']);

    auth()->forgetGuards();
    $this->withToken($token)->getJson('/api/mobile/v1/operator/calls')->assertOk()
        ->assertJsonPath('calls.0.id', $call)->assertJsonPath('calls.0.peer_id', $peer)
        ->assertJsonMissingPath('calls.0.application_data')->assertJsonCount(1, 'extensions');
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/device-provisions')->assertForbidden();
    auth()->forgetGuards();
    $this->postJson('/api/v1/calls/'.$call.'/consultations', ['extension_id' => fake()->uuid()])->assertForbidden();
});

it('enrolls a read-only recording grant and limits playback to the owning tenant', function () {
    $tenant = Tenant::findOrFail($this->admin->tenant_id);
    $tenant->update(['settings' => ['recording_retention_days' => 30]]);
    $foreign = Tenant::factory()->create();
    $root = sys_get_temp_dir().'/nx-mobile-recordings-'.\Illuminate\Support\Str::uuid();
    config(['nexvary.freeswitch.recordings_dir' => $root]);

    $makeRecording = static function (string $tenantId, int $age) use ($root) {
        $uuid = \Illuminate\Support\Str::uuid()->toString();
        $directory = "{$root}/{$tenantId}";
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $path = "{$directory}/{$uuid}.wav";
        file_put_contents($path, 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1));

        return \App\Models\CallRecord::create([
            'tenant_id' => $tenantId, 'uuid' => $uuid, 'recording_path' => $path, 'direction' => 'internal',
            'caller_id_number' => '1001', 'destination_number' => '1002',
            'started_at' => now()->subDays($age), 'ended_at' => now()->subDays($age),
        ]);
    };
    try {
        $local = $makeRecording($tenant->id, 1);
        $expired = $makeRecording($tenant->id, 31);
        $unrelated = $makeRecording($foreign->id, 1);
        $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/recordings', [
            'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
        ])->assertOk();
        $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
        auth('web')->logout();
        auth()->forgetGuards();
        $token = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
        expect(\Laravel\Sanctum\PersonalAccessToken::findToken($token)->abilities)->toBe(['mobile', 'mobile.recordings.read']);

        $endpoint = '/api/mobile/v1/recordings';
        auth()->forgetGuards();
        $this->withToken($token)->getJson($endpoint)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $local->id)->assertJsonMissingPath('data.0.recording_path');
        auth()->forgetGuards();
        $search = $endpoint.'/search';
        foreach (['1002', $local->started_at->format('Y-m-d')] as $term) {
            $this->postJson($search, ['term' => $term, 'page' => 1])->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $local->id)->assertJsonMissingPath('data.0.recording_path');
            auth()->forgetGuards();
        }
        $this->postJson($search, ['term' => '1002', 'page' => 2])->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($search, ['term' => '%', 'page' => 1])->assertUnprocessable();
        $this->postJson($search, ['term' => '2026-02-30', 'page' => 1])->assertUnprocessable();
        auth()->forgetGuards();
        $response = $this->get($endpoint.'/'.$local->id.'/media?download=1')->assertOk()
            ->assertHeader('Content-Type', 'audio/wav')->assertHeader('Cache-Control', 'no-store, private');
        expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;');
        auth()->forgetGuards();
        $this->get($endpoint.'/'.$local->id.'/media', ['Range' => 'bytes=0-3'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-3/48')->assertHeader('Cache-Control', 'no-store, private');
        auth()->forgetGuards();
        $this->get($endpoint.'/'.$expired->id.'/media?download=1')->assertNotFound();
        auth()->forgetGuards();
        $this->get($endpoint.'/'.$unrelated->id.'/media?download=1')->assertNotFound();
        auth()->forgetGuards();
        $this->getJson('/api/mobile/v1/operator/calls')->assertForbidden();
        auth()->forgetGuards();
        $standard = $this->admin->createToken('synthetic-standard-mobile', ['mobile'])->plainTextToken;
        $this->withToken($standard)->getJson($endpoint)->assertForbidden();
        auth()->forgetGuards();
        $this->withToken($standard)->postJson($endpoint.'/search', ['term'=>'1002', 'page'=>1])->assertForbidden();
        auth()->forgetGuards();
        $unrelatedGrant = $this->admin->createToken('synthetic-extension-grant', ['mobile', 'mobile.extensions.manage'])->plainTextToken;
        $this->withToken($unrelatedGrant)->getJson($endpoint.'/'.$local->id.'/media?download=1')->assertForbidden();
        expect(is_file($local->recording_path))->toBeTrue()->and(is_file($unrelated->recording_path))->toBeTrue();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
});

it('issues and revokes a tenant billing grant independently of switch management mode', function () {
    config(['nexvary.freeswitch.fusionpbx' => true]);
    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/billing', [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $device = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    $stored = \Laravel\Sanctum\PersonalAccessToken::findToken($device);
    expect($stored->abilities)->toBe(['mobile', 'mobile.billing.manage']);

    auth()->forgetGuards();
    $this->withToken($device)->getJson('/api/mobile/v1/billing/accounts')->assertOk();
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/devices')->assertForbidden();
    $this->admin->forceFill(['mfa_enabled' => false])->save();
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/billing/accounts')->assertUnauthorized();
});

it('exchanges a scoped call-flow grant and applies the same draft and publication boundaries on mobile', function () {
    $base = '/api/mobile/v1/call-flows';
    $password = 'synthetic-web-password';
    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/call-flows', [
        'current_password' => $password, 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $mobile = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($mobile)->abilities)->toBe(['mobile', 'mobile.call-flows.manage']);
    $standard = $this->admin->createToken('synthetic ordinary mobile scope', ['mobile'])->plainTextToken;
    auth()->forgetGuards();
    $this->withToken($standard)->getJson($base)->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($mobile);

    $created = $this->postJson($base, ['name' => 'Native draft workflow'])->assertCreated()->json();
    $url = $base.'/'.$created['id'];
    $this->getJson($base)->assertOk()->assertJsonCount(1, 'data');
    $this->postJson($url.'/preview')->assertOk()->assertJsonPath('destination', 'hangup');
    $this->postJson($url.'/revisions', ['version' => 1])->assertOk();
    $this->getJson($url.'/revisions/1')->assertOk()->assertJsonPath('graph.start', 'start');
    $foreignAdmin = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id])
        ->assignRole(Role::findOrCreate('admin', 'web'));
    $foreign = app(\App\Services\PBX\Flow\FlowDrafts::class)->create($foreignAdmin->tenant_id, $foreignAdmin, 'Foreign flow');
    $this->getJson($base.'/'.$foreign->id)->assertNotFound();
    $request = ['version' => 1, 'rollback' => false, 'operation' => (string) \Illuminate\Support\Str::uuid(),
        'current_password' => $password, 'code' => $this->otp->getCurrentOtp($this->secret)];
    $this->postJson($url.'/publication', array_replace($request, ['current_password' => 'synthetic-invalid']))
        ->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->postJson($url.'/publication', array_replace($request, ['code' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson($base.'/'.$foreign->id.'/publication', $request)->assertNotFound();

    config(['nexvary.freeswitch.fusionpbx' => true]);
    auth()->forgetGuards();
    $this->getJson($base)->assertForbidden();
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $this->admin->forceFill(['mfa_enabled' => false])->save();
    auth()->forgetGuards();
    $this->getJson($base)->assertUnauthorized();
});

it('requires a tenant for mobile directory and communication reads and scopes every result', function () {
    $base = '/api/mobile/v1';
    $foreign = Tenant::factory()->create();
    $ownExtension = Extension::factory()->create(['tenant_id' => $this->admin->tenant_id, 'number' => '4101', 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '4101', 'enabled' => true]);
    $records = collect([$this->admin->tenant_id, $foreign->id])->map(fn ($tenantId) => \App\Models\CallRecord::create([
        'tenant_id' => $tenantId, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'direction' => 'internal',
        'caller_id_number' => '4101', 'destination_number' => '4102', 'started_at' => now(),
    ]));
    $threads = collect([$this->admin->tenant_id, $foreign->id])->map(fn ($tenantId, $index) => \App\Models\SmsConversation::create([
        'tenant_id' => $tenantId, 'did_number' => '+1202555013'.(6 + $index), 'contact_number' => '+12025550174', 'status' => 'open',
    ]));
    $this->mock(\App\Services\PBX\FreeSwitchService::class)->shouldReceive('getRegistrations')->once()->andReturn([]);
    $member = $this->admin->createToken('synthetic tenant data reader', ['mobile'])->plainTextToken;
    $this->withToken($member)->getJson($base.'/extensions')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownExtension->id)->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson($base.'/calls?per_page=0')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $records[0]->id)->assertJsonPath('per_page', 1);
    $this->getJson($base.'/sms')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $threads[0]->id);
    $this->getJson($base.'/sms/'.$threads[1]->id)->assertNotFound();
    $this->getJson($base.'/sms/'.$threads[0]->id)->assertOk()->assertJsonPath('conversation.id', $threads[0]->id);

    $owner = User::factory()->withAuthenticator()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $ownerToken = $owner->createToken('synthetic platform reader', ['mobile'])->plainTextToken;
    auth()->forgetGuards();
    $this->withToken($ownerToken);
    foreach (['/extensions', '/calls', '/calls/active', '/sms', '/sms/'.$threads[0]->id] as $endpoint) {
        $this->getJson($base.$endpoint)->assertForbidden();
    }
});

it('uses the same isolated mailbox, read, playback and deletion policy with a dedicated mobile grant', function () {
    $base = '/api/mobile/v1/voicemail';
    $pair = $this->actingAs($this->admin)->postJson('/settings/devices/pair/voicemail', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairToken = json_decode($pair->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $mobile = $this->withToken($pairToken)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($mobile)->abilities)->toBe(['mobile', 'mobile.voicemail.manage']);
    $standard = $this->admin->createToken('synthetic plain mobile grant', ['mobile'])->plainTextToken;
    auth()->forgetGuards();
    $this->withToken($standard)->getJson($base)->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($mobile);

    $tenant = Tenant::findOrFail($this->admin->tenant_id);
    $box = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '3101', 'voicemail_enabled' => true]);
    $outside = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'number' => '3101', 'voicemail_enabled' => true]);
    $message = \Illuminate\Support\Str::uuid()->toString();
    $domain = $tenant->sipDomain();
    $root = sys_get_temp_dir().'/native-voicemail-'.\Illuminate\Support\Str::uuid();
    $path = "$root/$domain/3101/sample.wav";
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1));
    config(['nexvary.freeswitch.voicemail_dir' => $root]);
    $readEpoch = 0;
    $existing = true;
    $switch = $this->mock(\App\Services\PBX\FreeSwitchService::class);
    $switch->shouldReceive('api')->with("vm_list 3101@{$domain} xml")->andReturnUsing(
        function () use (&$existing, &$readEpoch, $path, $domain, $message): string {
            if (!$existing) {
                return '<voicemail/>';
            }


            return <<<XML
            <voicemail><message><created_epoch>1796169600</created_epoch><read_epoch>{$readEpoch}</read_epoch>
            <username>3101</username><domain>{$domain}</domain><folder>inbox</folder><path>{$path}</path>
            <uuid>{$message}</uuid><cid-name>Synthetic</cid-name><cid-number>12025550100</cid-number><message-len>2</message-len></message></voicemail>
            XML;
        },
    );
    $switch->shouldReceive('api')->with("vm_read 3101@{$domain} read {$message}")->once()
        ->andReturnUsing(function () use (&$readEpoch) {
            $readEpoch = 1796169601;

            return '+OK';
        });
    $switch->shouldReceive('api')->with("vm_delete 3101@{$domain} {$message}")->once()
        ->andReturnUsing(function () use (&$existing) {
            $existing = false;

            return '+OK';
        });

    try {
        $this->getJson($base)->assertOk()->assertJsonCount(1, 'mailboxes.data')->assertJsonPath('mailboxes.data.0.unread_count', 1);
        $this->getJson($base.'/'.$box->id)->assertOk()->assertJsonPath('messages.0.id', $message)->assertJsonMissingPath('messages.0.path');
        $this->getJson($base.'/'.$outside->id.'/'.$message.'/audio?download=1')->assertNotFound();
        $target = $base.'/'.$box->id.'/'.$message;
        $response = $this->get($target.'/audio?download=1')->assertOk()
            ->assertHeader('Content-Type', 'audio/wav')->assertHeader('Cache-Control', 'no-store, private');
        expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;');
        auth()->forgetGuards();
        $this->get($target.'/audio', ['Range' => 'bytes=0-7'])->assertStatus(206)->assertHeader('Cache-Control', 'no-store, private');
        $this->patchJson($target.'/read', ['read' => true])->assertOk()->assertJsonPath('saved', true);
        $this->getJson($base.'/'.$box->id)->assertOk()->assertJsonPath('messages.0.read', true);
        $this->deleteJson($target)->assertOk()->assertJsonPath('saved', true);
        $this->getJson($base.'/'.$box->id)->assertOk()->assertJsonCount(0, 'messages');
        $this->admin->forceFill(['mfa_enabled' => false])->save();
        auth()->forgetGuards();
        $this->getJson($base)->assertUnauthorized();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
});

it('matches Android management controls to explicit grants and preserves extensions on denied writes', function (
    array $abilities, bool $admin, bool $canManage, int $status
) {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $tenant = $this->admin->tenant_id;
    $local = Extension::factory()->create(['tenant_id' => $tenant, 'number' => '1101', 'forward_enabled' => false]);
    $other = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'forward_enabled' => false]);
    if (!$admin) {
        $this->admin->removeRole('admin');
    }
    $token = $this->admin->createToken('synthetic-device', $abilities);
    $service = Mockery::mock(App\Services\PBX\ExtensionService::class);
    $service->shouldNotReceive('setForward');
    $this->app->instance(App\Services\PBX\ExtensionService::class, $service);
    $pbx = Mockery::mock(App\Services\PBX\FreeSwitchService::class);
    $pbx->shouldReceive('getRegistrations')->zeroOrMoreTimes()->andReturn([]);
    $pbx->shouldReceive('healthCheck')->zeroOrMoreTimes()->andReturn(['status' => 'up']);
    $this->app->instance(App\Services\PBX\FreeSwitchService::class, $pbx);

    $list = $this->withToken($token->plainTextToken)->getJson('/api/mobile/v1/extensions');
    $list->assertStatus($status);
    if ($status === 200) {
        $list->assertJsonPath('can_manage', $canManage)->assertJsonPath('can_manage_routing', $canManage)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $local->id);
        auth()->forgetGuards();
        $this->getJson('/api/mobile/v1/status?include=details')->assertOk()
            ->assertJsonPath('capabilities.call_management', false)
            ->assertJsonPath('capabilities.billing_management', false)
            ->assertJsonPath('capabilities.device_management', in_array('mobile.admin', $abilities, true));
    }

    auth()->forgetGuards();
    $this->postJson("/api/mobile/v1/extensions/{$other->id}/forward", ['enabled' => true, 'number' => '1102'])
        ->assertStatus($status === 401 ? 401 : 404);
    auth()->forgetGuards();
    if (!$canManage) {
        $this->postJson("/api/mobile/v1/extensions/{$local->id}/forward", ['enabled' => true, 'number' => '1102'])
            ->assertStatus($status === 401 ? 401 : 403);
    }
    $this->assertDatabaseHas('extensions', ['id' => $local->id, 'forward_enabled' => false]);
    $this->assertDatabaseHas('extensions', ['id' => $other->id, 'forward_enabled' => false]);
})->with([
    'unscoped bearer' => [['*'], true, false, 403],
    'read-only pairing' => [['mobile'], true, false, 200],
    'read-only pairing with wildcard' => [['mobile', '*'], true, false, 200],
    'scoped device with an unrelated grant' => [['mobile', 'mobile.trunks.manage'], true, false, 200],
    'downgraded role' => [['mobile', 'mobile.extensions.manage'], false, false, 401],
    'explicit extension scope' => [['mobile', 'mobile.extensions.manage'], true, true, 200],
    'explicit legacy mobile administrator' => [['mobile', 'mobile.admin'], true, true, 200],
]);

it('pairs the SMS sending scope independently and denies unrelated privileged routes', function () {
    $grant = $this->actingAs($this->admin)->postJson('/settings/devices/pair/sms', [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($grant->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $device = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    $stored = \Laravel\Sanctum\PersonalAccessToken::findToken($device);
    expect($stored->abilities)->toBe(['mobile', 'mobile.sms.send']);
    auth()->forgetGuards();
    $this->withToken($device)->getJson('/api/mobile/v1/devices')->assertForbidden();
    auth()->forgetGuards();
    $this->getJson('/api/mobile/v1/sms')->assertOk()->assertJsonPath('senders', []);
});

it('limits standard mobile tokens to a fixed 30 days without granting any management', function () {
    $this->freezeTime();
    $qr = $this->actingAs($this->admin)->postJson('/settings/devices/pair')->assertOk()->json('pairing_token');
    auth('web')->logout();
    auth()->forgetGuards();
    $reply = $this->withToken($qr)->postJson($this->exchange, $this->device)->assertOk();
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($reply->json('token'));
    expect($token->abilities)->toBe(['mobile'])
        ->and($token->expires_at->timestamp)->toBe(now()->timestamp + 30 * 86400);
    $this->travel(30)->days();
    auth()->forgetGuards();
    $this->withToken($reply->json('token'))->getJson('/api/mobile/v1/extensions')->assertUnauthorized();
});

it('bounds a combined mobile grant to the issuing role, tenant, mode and hour', function (string $mode) {
    $this->freezeTime();
    $owner = $mode === 'owner';
    config(['nexvary.freeswitch.fusionpbx' => $mode === 'managed']);
    $user = $this->admin;
    if ($owner) {
        $user->forceFill(['tenant_id' => null, 'system_owner' => 1])->save();
        $user->syncRoles([Role::findOrCreate('superadmin', 'web')]);
    }
    $url = '/settings/devices/pair/console';
    $input = ['current_password' => 'synthetic-web-password'];
    $this->actingAs($user)->postJson($url, ['current_password' => 'wrong'] + $input)->assertUnprocessable();
    $response = $this->postJson($url, $input)->assertOk();
    $qr = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    $qrToken = \Laravel\Sanctum\PersonalAccessToken::findToken($qr);
    expect($qrToken->abilities)->not->toContain('mobile')
        ->and($qrToken->expires_at->timestamp)->toBe(now()->timestamp + 300);
    auth('web')->logout();
    auth()->forgetGuards();
    $issued = $this->withToken($qr)->postJson($this->exchange, $this->device)->assertOk();
    $secret = $issued->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($secret);
    expect($token->expires_at->timestamp)->toBe(now()->timestamp + 3600)
        ->and($token->abilities)->toContain('mobile.devices.manage', 'mobile.console.manage')
        ->and(array_intersect(['mobile.admin', '*'], $token->abilities))->toBe([])
        ->and(in_array('mobile.sms.send', $token->abilities, true))->toBe(!$owner)
        ->and(in_array('mobile.owner.tools', $token->abilities, true))->toBe($owner)
        ->and(in_array('mobile.owner.sessions', $token->abilities, true))->toBe($owner)
        ->and(in_array('mobile.organizations.manage', $token->abilities, true))->toBe($owner)
        ->and(in_array('mobile.billing.manage', $token->abilities, true))->toBe(!$owner);
    foreach (['mobile.extensions.manage', 'mobile.trunks.manage', 'mobile.recordings.read', 'mobile.voicemail.manage', 'mobile.queues.manage', 'mobile.fax.manage'] as $ability) {
        expect(in_array($ability, $token->abilities, true))->toBe($mode === 'tenant');
    }
    auth()->forgetGuards();
    $this->withToken($qr)->postJson($this->exchange, $this->device)->assertUnauthorized();
    auth()->forgetGuards();
    $this->withToken($secret)->getJson('/api/mobile/v1/devices')->assertOk();
    $this->getJson('/api/mobile/v1/status?include=details')->assertOk()
        ->assertJsonPath('capabilities.owner_tools', $owner);
    $this->getJson('/api/mobile/v1/owner/overview')->assertStatus($owner ? 200 : 403);
    if ($owner) {
        $user->forceFill(['system_owner' => null])->save();
    } elseif ($mode === 'managed') {
        config(['nexvary.freeswitch.fusionpbx' => false]);
    } else {
        $user->forceFill(['tenant_id' => Tenant::factory()->create()->id])->save();
    }
    auth()->forgetGuards();
    $this->withToken($secret)->getJson('/api/mobile/v1/devices')->assertUnauthorized();
})->with(['tenant', 'managed', 'owner']);

it('rejects a combined QR after reassignment and excludes unbound non-owners', function () {
    $url = '/settings/devices/pair/console';
    $input = ['current_password' => 'synthetic-web-password'];
    $response = $this->actingAs($this->admin)->postJson($url, $input)->assertOk();
    $qr = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $this->admin->forceFill(['tenant_id' => Tenant::factory()->create()->id])->save();
    $this->withToken($qr)->postJson($this->exchange, $this->device)->assertForbidden();
    auth()->forgetGuards();
    $this->admin->forceFill(['tenant_id' => null])->save();
    $this->admin->syncRoles([Role::findOrCreate('superadmin', 'web')]);
    $this->actingAs($this->admin)->postJson($url, $input)->assertForbidden();
});

it('keeps a trusted device independent of QR lifetime and revokes it immediately', function () {
    $this->freezeTime();
    $url = '/settings/devices/pair/console';
    $input = ['current_password' => 'synthetic-web-password'];
    $this->actingAs($this->admin)->postJson($url, $input + ['duration_hours' => 721])->assertUnprocessable();
    $response = $this->postJson($url, $input + ['duration_hours' => 720])->assertOk();
    $qr = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $secret = $this->withToken($qr)->postJson($this->exchange, $this->device + ['duration_hours' => 1])->assertOk()->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($secret);
    expect($token->expires_at->timestamp)->toBe(now()->timestamp + 720 * 3600);
    $this->travel(2)->hours();
    $paths = ['devices', 'extensions', 'trunks', 'queues', 'fax', 'fax/jobs', 'recordings', 'voicemail', 'billing/accounts'];
    foreach ($paths as $path) {
        auth()->forgetGuards();
        $this->withToken($secret)->getJson('/api/mobile/v1/'.$path)->assertOk();
    }
    $token->delete();
    foreach ($paths as $path) {
        auth()->forgetGuards();
        $this->withToken($secret)->getJson('/api/mobile/v1/'.$path)->assertUnauthorized();
    }
});

it('projects only the chosen active organization for an owner console request', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $user = $this->admin;
    $user->forceFill(['tenant_id' => null, 'system_owner' => 1])->save();
    $user->syncRoles([Role::findOrCreate('superadmin', 'web')]);
    $tenant = Tenant::factory()->create(['status' => 'active', 'name' => 'Synthetic Selected']);
    $owned = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => false]);
    $foreign = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'enabled' => false]);
    $abilities = \App\Services\Mobile\ManagementScope::consoleAbilities($user);
    $secret = $user->createToken('device-owner', $abilities, now()->addHour())->plainTextToken;
    $base = '/api/mobile/v1/';
    $status = $base.'status?include=details';
    $choices = $this->withToken($secret)->getJson($status)->assertOk()
        ->assertJsonPath('capabilities.extension_access', false)->json('capabilities.management_organizations');
    $context = collect($choices)->firstWhere('name', $tenant->name)['context'];
    $this->withHeader('X-CX-Organization', $context)->getJson($status)->assertOk()
        ->assertJsonPath('capabilities.owner_tools', true)->assertJsonPath('capabilities.gateway_access', true)
        ->assertJsonPath('capabilities.queues_management', true)
        ->assertJsonPath('capabilities.fax_management', true);
    $this->getJson($base.'extensions')->assertOk()->assertJsonPath('can_manage', true)
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $owned->id);
    $this->postJson($base.'extensions/'.$foreign->id.'/enabled', ['enabled' => true])->assertNotFound();
    expect((bool) $foreign->fresh()->enabled)->toBeFalse();
    $this->getJson($base.'trunks')->assertOk();
    $this->getJson($base.'owner/overview')->assertOk();
    expect($user->fresh()->tenant_id)->toBeNull();
    auth()->forgetGuards();
    $other = $user->createToken('device-other', $abilities, now()->addHour())->plainTextToken;
    $this->withToken($other)->getJson($base.'extensions')->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($secret)->withHeader('X-CX-Organization', $context.'x')->getJson($base.'trunks')->assertForbidden();
    $tenant->increment('access_generation');
    $this->withHeader('X-CX-Organization', $context)->getJson($base.'extensions')->assertForbidden();
    $this->getJson($status)->assertOk()->assertJsonPath('capabilities.gateway_access', false);
});

it('restricts mobile queue membership and login to an explicit MFA grant and one tenant', function () {
    $base = '/api/mobile/v1/queues';
    $pair = $this->actingAs($this->admin)->postJson('/settings/devices/pair/queues', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairToken = json_decode($pair->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $mobile = $this->withToken($pairToken)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($mobile)->abilities)->toBe(['mobile', 'mobile.queues.manage']);
    $standard = $this->admin->createToken('synthetic plain mobile grant', ['mobile'])->plainTextToken;
    auth()->forgetGuards();
    $this->withToken($standard)->getJson($base)->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($mobile);

    $tenant = Tenant::findOrFail($this->admin->tenant_id);
    $queue = \App\Models\CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Support',
        'strategy' => 'managed-round-robin', 'enabled' => true]);
    $ext = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $agent = \App\Models\CallAgent::factory()->create(['tenant_id' => $tenant->id,
        'extension_id' => $ext->id, 'enabled' => true, 'status' => 'available', 'skill_level' => 3]);
    $foreign = \App\Models\CallAgent::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $this->mock(\App\Services\PBX\QueueProvisioningService::class)->shouldReceive('provision')->times(7);
    $url = $base.'/'.$queue->id;
    $this->getJson($base)->assertOk()->assertJsonCount(1, 'agents.data')->assertJsonPath('queues.data.0.managed', true);
    $this->putJson($url.'/members/'.$foreign->id, ['assigned' => true])->assertNotFound();
    $member = $url.'/members/'.$agent->id;
    $this->putJson($member, ['assigned' => true])->assertOk();
    $this->putJson($member, ['assigned' => true])->assertOk();
    $this->getJson($base)->assertOk()->assertJsonPath('queues.data.0.members.0.available', false);
    $this->patchJson($url.'/agents/'.$agent->id, ['available' => true])->assertOk();
    $this->getJson($base)->assertOk()->assertJsonPath('queues.data.0.members.0.available', true);
    foreach (['busy', 'break', 'paused'] as $state) {
        $this->patchJson($url.'/agents/'.$agent->id, ['available' => false, 'state' => $state])->assertOk();
        $this->getJson($base)->assertOk()->assertJsonPath('queues.data.0.members.0.state', $state);
    }
    $this->patchJson($url.'/agents/'.$agent->id, ['available' => true, 'state' => 'break'])->assertUnprocessable();
    $this->patchJson($url.'/agents/'.$agent->id, ['available' => false])->assertOk();
    $this->getJson($base)->assertOk()->assertJsonPath('queues.data.0.members.0.state', 'logged_out');
    $this->putJson($member, ['assigned' => false])->assertOk();
    $this->getJson($base)->assertOk()->assertJsonCount(0, 'queues.data.0.members');
});

it('isolates mobile fax receipts and rejects mobile external submissions', function () {
    $base = '/api/mobile/v1/fax';
    $pair = $this->actingAs($this->admin)->postJson('/settings/devices/pair/fax', [
        'current_password' => 'synthetic-web-password', 'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairToken = json_decode($pair->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $mobile = $this->withToken($pairToken)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($mobile)->abilities)->toBe(['mobile', 'mobile.fax.manage']);
    $standard = $this->admin->createToken('synthetic plain mobile grant', ['mobile'])->plainTextToken;
    auth()->forgetGuards();
    $this->withToken($standard)->getJson($base)->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($mobile);

    $tenant = Tenant::findOrFail($this->admin->tenant_id);
    $a = \App\Models\PbxFaxInbox::create(['tenant_id' => $tenant->id, 'name' => 'My inbox']);
    $b = \App\Models\PbxFaxInbox::create(['tenant_id' => Tenant::factory()->create()->id, 'name' => 'Private']);
    $this->getJson($base)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
    $this->getJson($base.'/inboxes/'.$a->id)->assertOk();
    $this->getJson($base.'/inboxes/'.$b->id)->assertNotFound();
    $this->getJson($base.'/jobs?filter=scheduled')->assertOk()->assertJsonCount(0, 'jobs.data');
    $this->getJson($base.'/jobs?filter=all')->assertUnprocessable();
    $this->postJson($base.'/jobs', ['external' => true, 'destination' => '+12025550123'])
        ->assertUnprocessable()->assertJsonValidationErrors(['destination', 'external']);
    $this->getJson('/api/mobile/v1/queues')->assertForbidden();
});

it('preserves earlier console sessions without granting new modules', function (bool $owner) {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $user = $this->admin;
    if ($owner) {
        $user->forceFill(['tenant_id' => null, 'system_owner' => 1])->save();
        $user->syncRoles([Role::findOrCreate('superadmin', 'web')]);
        $tenant = Tenant::factory()->create(['status' => 'active']);
    }
    $abilities = \App\Services\Mobile\ManagementScope::consoleAbilities($user, legacy: true);
    $secret = $user->createToken('device-legacy', $abilities, now()->addHour())->plainTextToken;
    $url = '/api/mobile/v1/status?include=details';
    $this->withToken($secret);
    if ($owner) {
        $choices = $this->getJson($url)->assertOk()->json('capabilities.management_organizations');
        $this->withHeader('X-CX-Organization', collect($choices)->firstWhere('name', $tenant->name)['context']);
    }
    $this->getJson($url)->assertOk()->assertJsonPath('capabilities.gateway_access', true)
        ->assertJsonPath('capabilities.queues_management', false)
        ->assertJsonPath('capabilities.fax_management', false);
})->with([true, false]);

it('renews only a live owned console grant and consumes the recovery factor once', function () {
    $this->freezeTime();
    $user = $this->admin;
    $user->forceFill(['mfa_recovery_codes' => [Hash::make('ABCD-EFGH-1234')]])->save();
    $abilities = \App\Services\Mobile\ManagementScope::consoleAbilities($user, legacy: true);
    $device = $user->createToken('device-old', $abilities, now()->addHour())->accessToken;
    $other = $user->createToken('device-second', $abilities, now()->addHour())->accessToken;
    $url = fn ($token) => '/settings/devices/'.$token->id.'/renew';
    $input = ['current_password' => 'synthetic-web-password', 'code' => 'abcdefgh1234'];
    $this->actingAs($user)->postJson($url($device), $input)->assertOk();
    expect($device->refresh()->abilities)->toBe($abilities)
        ->and($device->expires_at->timestamp)->toBe(now()->addDays(7)->timestamp);
    $this->postJson($url($other), $input)->assertUnprocessable();
    $this->travel(2)->hours();
    $this->postJson($url($other), $input)->assertNotFound();
    $device->delete();
    $this->postJson($url($device), $input)->assertNotFound();
});

it('denies renewal of a foreign or single-module device', function () {
    $user = $this->admin;
    $foreign = User::factory()->create()->createToken('device-other', ['mobile'], now()->addHour())->accessToken;
    $limited = $user->createToken('device-limited', ['mobile', 'mobile.fax.manage'], now()->addHour())->accessToken;
    $input = ['current_password' => 'synthetic-web-password', 'code' => '123456'];
    $this->actingAs($user)->postJson('/settings/devices/'.$foreign->id.'/renew', $input)->assertNotFound();
    $this->postJson('/settings/devices/'.$limited->id.'/renew', $input)->assertForbidden();
});
