<?php

use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.install_secret' => str_repeat('x', 32), 'session.secure' => false]);
});

it('redirects the login page to setup when not installed', function () {
    $this->get('/login')->assertRedirect('/setup');
});

it('keeps post-install login attempts separate from guest setup requests', function () {
    for ($request = 0; $request < 8; $request++) {
        $this->get('/setup')->assertOk();
    }

    config(['nexvary.installed' => true]);
    $admin = User::factory()->create();
    $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/dashboard');
});

it('renders the wizard without exposing provisioned passwords', function () {
    config(['database.connections.pgsql.password' => 'secret-database-value']);

    $this->get('/setup')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Install/Wizard')
        ->where('setupEnabled', true)
        ->missing('database.password')
        ->missing('redis.password'));
});

it('requires the provisioned setup key for actions', function () {
    $this->postJson('/setup/readiness')->assertForbidden();
    $this->postJson('/setup/complete', [], ['X-Setup-Token' => 'incorrect'])->assertForbidden();
});

it('blocks account creation when connection or account fields are invalid', function () {
    $this->postJson('/setup/complete', [], ['X-Setup-Token' => str_repeat('x', 32)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['database', 'redis', 'admin.name', 'admin.email', 'admin.password', 'locale']);
    $this->assertDatabaseCount('users', 0);
});

it('restricts setup permanently after initialization', function () {
    config(['nexvary.installed' => true]);

    $this->get('/setup')->assertNotFound();
    $this->postJson('/setup/complete', [], ['X-Setup-Token' => str_repeat('x', 32)])->assertNotFound();
});

it('returns a failed FreeSWITCH result from the injected service', function () {
    $this->mock(FreeSwitchService::class, function ($mock) {
        $mock->shouldReceive('probe')->once()->andReturn(false);
        $mock->shouldReceive('disconnect')->once();
    });

    $this->postJson('/setup/connection/freeswitch', [], ['X-Setup-Token' => str_repeat('x', 32)])
        ->assertOk()->assertExactJson(['ok' => false]);
});

it('rejects invalid service ports before trying to connect', function () {
    $this->postJson('/setup/connection/redis', ['redis' => ['host' => '127.0.0.1', 'port' => 70000]],
        ['X-Setup-Token' => str_repeat('x', 32)])
        ->assertUnprocessable()->assertJsonValidationErrors('redis.port');
});

it('admits preconfigured managed setup only for an isolated local database and rejects override fields', function () {
    config([
        'nexvary.fusionpbx_preconfigured_setup' => true,
        'nexvary.freeswitch.fusionpbx' => true,
        'nexvary.freeswitch.manage_tenant_xml' => false,
        'database.connections.pgsql.database' => 'nexvary_cx_clean_fixture',
        'database.connections.pgsql.username' => 'nexvary_cx_clean_fixture',
        'database.connections.pgsql.host' => '127.0.0.1',
        'database.connections.pgsql.url' => null,
        'database.connections.pgsql.password' => 'not-for-browser',
    ]);
    $this->get('/setup')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('preconfiguredFusionPbx', true)->missing('database.password'));
    $this->postJson('/setup/connection/database', [], ['X-Setup-Token' => str_repeat('x', 32)])->assertNotFound();
    $this->postJson('/setup/complete', ['database' => ['name' => 'nexvary_lab'], 'redis' => ['host' => 'elsewhere']],
        ['X-Setup-Token' => str_repeat('x', 32)])->assertUnprocessable()
        ->assertJsonValidationErrors(['database', 'redis']);
    config(['database.connections.pgsql.database' => 'nexvary_lab']);
    $this->get('/setup')->assertInertia(fn (Assert $page) => $page->where('preconfiguredFusionPbx', false));
});
