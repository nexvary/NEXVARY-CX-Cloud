<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\IvrMenu;
use App\Models\CallQueue;
use App\Models\RingGroup;
use App\Models\IvrEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\RingGroupProvisioningService;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config = Mockery::mock(FusionPbxConfigService::class)->makePartial();
    $this->fs     = Mockery::mock(FreeSwitchService::class);
    $this->fs->shouldReceive('connect')->andReturn(false)->byDefault();
    $this->fs->shouldReceive('reloadDialplan')->andReturn(false)->byDefault();
    $this->service = new IvrProvisioningService($this->config, $this->fs, new RingGroupProvisioningService($this->config, $this->fs));
});

it('publishes ring group and queue choices only for eligible destinations in the current tenant', function (string $action, string $model) {
    config(['nexvary.installed' => true]);
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin'));
    $this->app->instance(IvrProvisioningService::class, $this->service);
    $create = fn (Tenant $tenant, string $number, bool $enabled) => $model::create([
        'tenant_id' => $tenant->id, 'name' => "Destination {$number}", 'extension' => $number, 'enabled' => $enabled,
    ]);
    $own = $create($this->tenant, '5401', true);
    $disabled = $create($this->tenant, '5402', false);
    $foreign = $create(Tenant::factory()->create(), '5401', true);
    $menu = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id, 'enabled' => true]);
    $prop = $action === 'queue' ? 'queues' : 'ringGroups';
    $this->actingAs($this->user)->get(route('pbx.ivr.edit', $menu))->assertInertia(
        fn ($page) => $page->has($prop, 1)->where("{$prop}.0.id", $own->id)
    );

    $patch = fn (string $id) => $this->patchJson(route('pbx.ivr.update', $menu), [
        'name' => $menu->name,
        'entries' => [['digit' => '1', 'action' => $action, 'param' => $id]],
    ]);
    $patch($disabled->id)->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch($foreign->id)->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch('5401')->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');

    $domain = $this->tenant->sipDomain();
    if ($action === 'ring_group') {
        $this->config->shouldReceive('reconcileRingGroupDialplan')->once()->ordered()->withArgs(
            fn ($site, $id, $xml) => $site === $domain && $id === $own->id && str_contains($xml, preg_quote($id, '~'))
        );
    }
    $this->config->shouldReceive('reconcileIvrDialplan')->once()->ordered()->withArgs(
        fn ($site, $id, $settings) => $site === $domain && $id === $menu->id
            && $settings['entries'] === [['digit' => '1', 'action' => 'menu-exec-app', 'param' => "transfer {$own->id} XML {$domain}"]]
    );
    $patch($own->id)->assertRedirect('/pbx/ivr');
    expect($menu->entries()->sole()->param)->toBe($own->id);
})->with([
    'ring group' => ['ring_group', RingGroup::class],
    'queue' => ['queue', CallQueue::class],
]);

it('writes IVR config on provision', function () {
    $menu = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config->shouldReceive('reconcileIvrDialplan')
        ->with($this->tenant->sipDomain(), $menu->id, Mockery::type('array'), Mockery::type(Closure::class))
        ->once()->andReturn(null);
    $this->service->provision($menu);
});

it('removes IVR config on deprovision', function () {
    $menu = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config->shouldReceive('reconcileIvrDialplan')
        ->with($this->tenant->sipDomain(), $menu->id, null, Mockery::type(Closure::class))
        ->once()->andReturn(null);
    $this->service->deprovision($menu);
});

it('cross-tenant admin cannot modify another tenant IVR', function () {
    $other = Tenant::factory()->create();
    $menu  = IvrMenu::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($this->user)
        ->delete(route('pbx.ivr.destroy', $menu))
        ->assertStatus(404);
});

it('publishes a tenant submenu and rejects cycles, foreign and disabled destinations', function () {
    config(['nexvary.installed' => true]);
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin'));
    $this->app->instance(IvrProvisioningService::class, $this->service);
    $this->config->shouldReceive('reconcileIvrDialplan')->once()->withArgs(function ($domain, $id, $settings) {
        return $domain === $this->tenant->sipDomain()
            && $id === $this->parentMenu->id
            && $settings['entries'] === [[
                'digit' => '1', 'action' => 'menu-exec-app',
                'param' => "transfer {$this->childMenu->id} XML {$domain}",
            ]];
    });
    $this->parentMenu = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id, 'enabled' => true]);
    $this->childMenu = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id, 'enabled' => true]);
    $disabled = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id, 'enabled' => false]);
    $foreign = IvrMenu::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'enabled' => true]);

    $routeTo = fn (IvrMenu $destination) => [
        'entries' => [['digit' => '1', 'action' => 'ivr', 'param' => $destination->id]],
    ];
    $patch = fn (IvrMenu $source, array $data) => $this->actingAs($this->user)
        ->patchJson(route('pbx.ivr.update', $source), ['name' => $source->name] + $data);

    $patch($this->parentMenu, $routeTo($this->childMenu))->assertRedirect('/pbx/ivr');
    $patch($this->childMenu, $routeTo($this->parentMenu))->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch($this->parentMenu, $routeTo($this->parentMenu))->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch($this->parentMenu, ['entries' => [['digit' => '1', 'action' => 'ivr', 'param' => 'not-a-uuid']]])
        ->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch($this->parentMenu, $routeTo($foreign))->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch($this->parentMenu, $routeTo($disabled))->assertUnprocessable()->assertJsonValidationErrors('entries.0.param');
    $patch($this->childMenu, ['enabled' => 0])->assertUnprocessable()->assertJsonValidationErrors('enabled');
    $this->deleteJson(route('pbx.ivr.destroy', $this->childMenu))->assertUnprocessable()->assertJsonValidationErrors('enabled');

    expect($this->parentMenu->entries()->sole()->param)->toBe($this->childMenu->id);
    expect($this->childMenu->fresh()->enabled)->toBeTrue();
    expect($this->childMenu->entries()->count())->toBe(0);
});

it('accepts Arabic prompt paths and keeps the tenant routing scope', function () {
    config(['nexvary.installed' => true]);
    $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin'));
    $this->app->instance(IvrProvisioningService::class, $this->service);
    $menu = IvrMenu::factory()->create(['tenant_id' => $this->tenant->id, 'greeting_file' => null, 'enabled' => true]);
    $route = route('pbx.ivr.update', $menu);
    $settings = ['name' => $menu->name, 'prompt_locale' => 'ar'];

    $this->actingAs($this->user)->patchJson($route, $settings)
        ->assertUnprocessable()->assertJsonValidationErrors('greeting_file');
    $this->patchJson($route, $settings + ['greeting_file' => '../outside.wav'])
        ->assertUnprocessable()->assertJsonValidationErrors('greeting_file');

    $this->config->shouldReceive('reconcileIvrDialplan')->once()->withArgs(
        fn ($domain, $id, $params) => $domain === $this->tenant->sipDomain() && $id === $menu->id
            && $params['prompt_locale'] === 'ar' && $params['greeting_file'] === 'ivr/welcome.wav'
            && $params['invalid_file'] === 'ivr/invalid.wav' && $params['exit_file'] === 'ivr/goodbye.wav'
    );
    $this->patchJson($route, $settings + [
        'greeting_file' => 'ivr/welcome.wav', 'invalid_file' => 'ivr/invalid.wav', 'exit_file' => 'ivr/goodbye.wav',
    ])->assertRedirect('/pbx/ivr');
    expect($menu->fresh()->prompt_locale)->toBe('ar');
});
