<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\IvrMenu;
use App\Models\IvrEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\IvrProvisioningService;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config = Mockery::mock(FusionPbxConfigService::class)->makePartial();
    $this->fs     = Mockery::mock(FreeSwitchService::class);
    $this->fs->shouldReceive('connect')->andReturn(false)->byDefault();
    $this->fs->shouldReceive('reloadDialplan')->andReturn(false)->byDefault();
    $this->service = new IvrProvisioningService($this->config, $this->fs);
});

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
