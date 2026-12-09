<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config([
        'nexvary.installed' => true,
        'nexvary.freeswitch.fusionpbx' => true,
    ]);
});

function fusionPbxAdministrator(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));

    return $user;
}

it('restricts engine status to verified administrators', function () {
    $this->mock(FreeSwitchService::class)->shouldNotReceive('getStatus');

    $this->get('/settings/server')->assertRedirect('/login');
    $this->getJson('/api/pbx/status')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->get('/settings/server')->assertForbidden();
    $this->actingAs(fusionPbxAdministrator())->withSession(['mfa_pending' => true])
        ->get('/settings/server')->assertRedirect('/mfa');
});

it('keeps dashboard metrics available without exposing or querying live PBX data', function () {
    $service = $this->mock(FreeSwitchService::class);
    foreach (['getStatus', 'readChannels', 'readActiveCallCount', 'api', 'connect'] as $method) {
        $service->shouldNotReceive($method);
    }

    $this->actingAs(User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]))
        ->getJson('/dashboard/metrics')
        ->assertOk()
        ->assertExactJson(['calls_1h' => 0]);
});

it('limits live dashboard metrics to the current tenant and exports only safe switch status', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $ownUuid = (string) Str::uuid();
    $ownPeer = (string) Str::uuid();
    $foreignUuid = (string) Str::uuid();
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('connect')->twice()->andReturn(true);
    $service->shouldReceive('disconnect')->times(4);
    $service->shouldReceive('readChannels')->twice()->andReturn([['uuid' => $ownUuid], ['uuid' => $ownPeer], ['uuid' => $foreignUuid]]);
    $service->shouldReceive('api')->with("uuid_getvar {$ownUuid} domain_name")->twice()->andReturn($tenant->sipDomain());
    $service->shouldReceive('api')->with("uuid_getvar {$ownPeer} domain_name")->twice()->andReturn($tenant->sipDomain());
    $service->shouldReceive('api')->with("uuid_getvar {$ownUuid} signal_bond")->twice()->andReturn($ownPeer);
    $service->shouldReceive('api')->with("uuid_getvar {$ownPeer} signal_bond")->twice()->andReturn($ownUuid);
    $service->shouldReceive('api')->with("uuid_getvar {$foreignUuid} domain_name")->twice()->andReturn($other->sipDomain());
    $service->shouldReceive('getStatus')->twice()->andReturn([
        'connected' => true, 'version' => '1.10.11', 'raw' => 'private switch status', 'current_sessions' => 2,
    ]);

    $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]))
        ->getJson('/dashboard/metrics')
        ->assertOk()
        ->assertExactJson(['calls_1h' => 0, 'active_calls' => 1, 'pbx_status' => ['connected' => true, 'version' => '1.10.11']]);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->component('Dashboard/Index')->where('stats.active_calls', 1)->missing('pbx_health.raw'));
});

it('reports unknown active calls while the PBX is offline', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('connect', 'readChannels')->never();
    $service->shouldReceive('disconnect')->once();
    $service->shouldReceive('getStatus')->once()->andReturn(['connected' => false]);

    $this->actingAs(User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]))
        ->getJson('/dashboard/metrics')
        ->assertOk()->assertJsonPath('active_calls', null);
});

it('distinguishes an unavailable live call query from an observed idle switch', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('connect')->twice()->andReturn(true);
    $service->shouldReceive('disconnect')->times(4);
    $service->shouldReceive('getStatus')->twice()->andReturn(['connected' => true]);
    $service->shouldReceive('readChannels')->twice()->andReturn(null, []);

    $this->actingAs(User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]));
    $this->getJson('/dashboard/metrics')->assertOk()->assertJsonPath('active_calls', null);
    $this->getJson('/dashboard/metrics')->assertOk()->assertJsonPath('active_calls', 0);
});

it('blocks direct management requests before controllers can change the PBX', function () {
    $this->mock(FreeSwitchService::class)->shouldNotReceive('bgapi');
    $this->actingAs(fusionPbxAdministrator());

    $this->post('/settings/server/freeswitch/restart')->assertForbidden();
    $this->post('/pbx/extensions')->assertForbidden();
    $this->post('/pbx/inbound-routes')->assertForbidden();
    $this->post('/admin/extensions/draft')->assertForbidden();
    $this->post('/admin/call-freeze/tenant')->assertForbidden();
    $this->delete('/call-center/live/test-call')->assertForbidden();
    $this->getJson('/api/v1/calls')->assertForbidden();
    $this->getJson('/api/v1/calls/parking')->assertForbidden();
    $uuid = (string) Str::uuid();
    $this->postJson("/api/v1/calls/{$uuid}/hold")->assertForbidden();
    $this->deleteJson("/api/v1/calls/{$uuid}/hold")->assertForbidden();
    $this->postJson("/api/v1/calls/{$uuid}/transfer")->assertForbidden();
    $this->postJson("/api/v1/calls/{$uuid}/park")->assertForbidden();
    $this->postJson('/api/v1/calls/parking/101/pickup')->assertForbidden();
});

it('keeps tenant-scoped mobile PBX administration read only in managed mode', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $token = $user->createToken('test mobile scopes', ['mobile', 'mobile.extensions.manage', 'mobile.trunks.manage'])->plainTextToken;

    $this->withToken($token)->getJson('/api/mobile/v1/extensions')->assertForbidden();
    $this->postJson("/api/mobile/v1/extensions/{$extension->id}/enabled", ['enabled' => false])->assertForbidden();
    $this->getJson('/api/mobile/v1/trunks')->assertForbidden();
    $this->postJson('/api/mobile/v1/trunks', ['name' => 'Test draft'])->assertForbidden();
    $this->assertDatabaseHas('extensions', ['id' => $extension->id, 'enabled' => true]);

    auth()->forgetGuards();
    $this->actingAs($user)->postJson('/settings/devices/pair/extensions')->assertForbidden();
    $this->postJson('/settings/devices/pair/trunks')->assertForbidden();
});

it('rejects managed-mode configuration locks and restoration before touching disk', function () {
    $root = sys_get_temp_dir() . '/nexvary-managed-' . Str::uuid();
    $writer = new FusionPbxConfigService($root);
    $operations = [
        fn () => $writer->withExtensionLock(fn () => null),
        fn () => $writer->withTrunkLock(new Trunk(), fn () => null),
        fn () => $writer->restoreTrunkConfig(new Trunk(), '<include/>'),
        fn () => $writer->clearExtensionOperation(),
    ];

    foreach ($operations as $operation) {
        expect($operation)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    }
    expect(file_exists($root))->toBeFalse();
});

it('blocks direct XML writes, reload commands and restart commands', function () {
    expect(fn () => app(FusionPbxConfigService::class)->writeCdrConfig('https://example.test', 'test'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

    $service = app(FreeSwitchService::class);
    expect($service->api('reloadxml'))->toBeFalse()
        ->and($service->bgapi('fsctl shutdown restart'))->toBeFalse();
});

it('shows the live call count then refreshes it after hangup', function () {
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('getStatus')->twice()->andReturn([
        'connected' => true, 'version' => '1.11.4', 'raw' => 'internal server details',
    ]);
    $service->shouldReceive('readActiveCallCount')->twice()->andReturn(1, 0);
    $service->shouldReceive('disconnect')->twice();

    $this->actingAs(fusionPbxAdministrator());
    foreach ([1, 0] as $count) {
        $this->get('/settings/server')->assertInertia(fn ($page) => $page
            ->component('Settings/Server')
            ->where('fusionPbx', true)
            ->where('pbx.connected', true)
            ->where('metrics.freeswitch', true)
            ->where('pbx.version', '1.11.4')
            ->where('pbx.active_calls', $count)
            ->missing('pbx.raw'));
    }
});

it('shows unavailable instead of zero when ESL cannot be reached', function () {
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('getStatus')->once()->andReturn(['connected' => false, 'status' => 'unreachable']);
    $service->shouldNotReceive('readActiveCallCount');
    $service->shouldReceive('disconnect')->once();

    $this->actingAs(fusionPbxAdministrator())->get('/settings/server')->assertInertia(fn ($page) => $page
        ->where('pbx.connected', false)
        ->where('pbx.status', 'unreachable')
        ->where('pbx.active_calls', null));
});

it('gives tenant administrators availability without host details or restart authority', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $tenantAdmin = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $tenantAdmin->assignRole(Role::findOrCreate('admin', 'web'));
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $other->assignRole('admin');
    $agent = User::factory()->create(['tenant_id' => $tenantAdmin->tenant_id]);
    $agent->assignRole(Role::findOrCreate('agent', 'web'));

    $service = $this->mock(FreeSwitchService::class);
    $service->shouldNotReceive('bgapi');
    $service->shouldReceive('getStatus')->twice()->andReturn([
        'connected' => true, 'raw' => 'private switch status', 'current_sessions' => 5, 'version' => '1.10.11',
    ]);
    $service->shouldReceive('disconnect')->twice();

    foreach ([$tenantAdmin, $other] as $actor) {
        $this->actingAs($actor)->get('/settings/server')->assertInertia(fn ($page) => $page
            ->where('canRestart', false)->where('pbx', ['connected' => true])->where('metrics.freeswitch', true)
            ->missing('metrics.host')->where('monitoring', null));
        $this->post('/settings/server/freeswitch/restart')->assertForbidden();
    }
    $this->actingAs($agent)->get('/settings/server')->assertForbidden();
    $this->post('/settings/server/freeswitch/restart')->assertForbidden();

    auth()->forgetGuards();
    $token = fusionPbxAdministrator()->createToken('diagnostics fixture', ['pbx.diagnostics.read'])->plainTextToken;
    $this->withToken($token)->postJson('/settings/server/freeswitch/restart')->assertUnauthorized();
});

it('reports an acknowledged standalone restart request to the installation owner', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('bgapi')->with('fsctl shutdown restart')->once()
        ->andReturn("Content-Type: command/reply\nReply-Text: +OK Job-UUID: ".Str::uuid()."\n\n");
    $service->shouldReceive('disconnect')->once();

    $this->actingAs(fusionPbxAdministrator())->post('/settings/server/freeswitch/restart')
        ->assertRedirect('/settings/server')
        ->assertSessionHas('success', 'FreeSWITCH accepted the restart request.');
});

it('reports a missing or rejected restart acknowledgement as an error', function (string|false $reply) {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldReceive('bgapi')->with('fsctl shutdown restart')->once()->andReturn($reply);
    $service->shouldReceive('disconnect')->once();

    $this->actingAs(fusionPbxAdministrator())->post('/settings/server/freeswitch/restart')
        ->assertRedirect('/settings/server')->assertSessionHas('error')->assertSessionMissing('success');
})->with([false, "Reply-Text: -ERR command not accepted\n\n", "Reply-Text: +OK\n\n"]);

it('lets paired devices check server status without touching ESL in FusionPBX mode', function () {
    $service = $this->mock(FreeSwitchService::class);
    $service->shouldNotReceive('healthCheck');
    $service->shouldNotReceive('connect');

    $this->getJson('/api/mobile/v1/status')->assertUnauthorized();

    $user = User::factory()->create();
    $pair = $user->createToken('qr', ['mobile.pair'], now()->addMinutes(10))->plainTextToken;
    $response = $this->withToken($pair)->postJson('/api/mobile/v1/pair/exchange', [
        'device_name' => 'Test Android',
        'device_id' => 'test-device',
    ])->assertOk();

    app('auth')->forgetGuards();
    $this->withToken($response->json('token'))->getJson('/api/mobile/v1/status')
        ->assertOk()
        ->assertJsonPath('services.freeswitch', 'managed')
        ->assertJsonPath('services.freeswitch_version', null)
        ->assertExactJsonStructure([
            'server' => ['ram_percent', 'disk_percent', 'load_avg', 'uptime'],
            'services' => ['postgresql', 'freeswitch', 'freeswitch_version'],
            'pbx' => ['active_calls', 'registrations'],
            'checked_at',
        ])
        ->assertJsonPath('pbx.active_calls', 0)
        ->assertJsonPath('pbx.registrations', 0);

    $this->getJson('/api/mobile/v1/status?include=details')->assertOk()
        ->assertJsonPath('capabilities.organization_management', false)
        ->assertJsonPath('monitoring.mode', 'managed');
});

it('shows FusionPBX integration navigation only to administrators with a safe admin URL', function () {
    config(['nexvary.freeswitch.fusionpbx_admin_url' => 'https://pbx.example.test']);
    $this->actingAs(User::factory()->create())->get('/settings/integrations')->assertForbidden();
    $this->actingAs(fusionPbxAdministrator())->get('/settings/integrations')
        ->assertInertia(fn ($page) => $page->component('Settings/Integrations')
            ->where('fusionPbx', true)->where('gatewayManagementAvailable', false)->where('canAddGateway', false)
            ->where('fusionPbxAdminUrl', 'https://pbx.example.test')
            ->has('sipProviders', 25)
            ->has('sipProviders.0', fn ($provider) => $provider
                ->where('key', 'telnyx')->where('label', 'Telnyx')->has('docsUrl'))
            ->where('sipProviders.24.key', 'sinch'));
    config(['nexvary.freeswitch.fusionpbx_admin_url' => 'https://user:password@pbx.example.test']);
    $this->get('/settings/integrations')->assertInertia(fn ($page) => $page->where('fusionPbxAdminUrl', null));
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $this->get('/settings/integrations')->assertInertia(fn ($page) => $page
        ->where('fusionPbx', false)->where('gatewayManagementAvailable', true)->where('fusionPbxAdminUrl', null));
});
