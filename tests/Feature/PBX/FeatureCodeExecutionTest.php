<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ExtensionService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->fs     = Mockery::mock(FreeSwitchService::class);
    $this->config = Mockery::mock(FusionPbxConfigService::class);
    $this->config->shouldReceive('withExtensionLock')->andReturnUsing(fn (Closure $operation) => $operation());
    $this->config->shouldReceive('snapshotExtensionConfig')->andReturn(null);
    $this->config->shouldReceive('readPendingExtensionOperation')->andReturn(null)->byDefault();
    $this->config->shouldReceive('recordExtensionOperation')->andReturn(null)->byDefault();
    $this->config->shouldReceive('clearExtensionOperation')->andReturn(null)->byDefault();
    $this->service = new ExtensionService($this->config, $this->fs);
});

it('setDnd writes dnd_enabled to database', function () {
    $ext = Extension::factory()->create([
        'tenant_id'  => $this->tenant->id,
        'dnd_enabled'=> false,
    ]);

    $this->service->setDnd($ext, true);

    expect($ext->fresh()->dnd_enabled)->toBeTrue();
});

it('setForward enables forwarding and stores destination', function () {
    $ext = Extension::factory()->create([
        'tenant_id'       => $this->tenant->id,
        'forward_enabled' => false,
    ]);

    $this->service->setForward($ext, '+15551234567');

    $ext->refresh();
    expect($ext->forward_enabled)->toBeTrue();
    expect($ext->forward_destination)->toBe('+15551234567');
});

it('setForward with null disables forwarding', function () {
    $ext = Extension::factory()->create([
        'tenant_id'          => $this->tenant->id,
        'forward_enabled'    => true,
        'forward_destination'=> '1002',
    ]);

    $this->service->setForward($ext, null);

    $ext->refresh();
    expect($ext->forward_enabled)->toBeFalse();
    expect($ext->forward_destination)->toBeNull();
});

it('accepts ordered local Follow Me and rejects cross-tenant or cyclic routing', function () {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->actingAs($this->user);
    $factory = Extension::factory()->state(['tenant_id' => $this->tenant->id, 'enabled' => true]);
    $source = $factory->create(['number' => '1001']);
    $first = $factory->create(['number' => '1002']);
    $factory->create(['number' => '1003']);
    Extension::factory()->create(['number' => '1004', 'tenant_id' => Tenant::factory()->create()->id, 'enabled' => true]);

    expect($this->service->setForward($source, null, ['1003', '1002'])->follow_me_destinations)
        ->toBe(['1003', '1002']);
    expect(fn () => $this->service->setForward($source, '1004'))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect(fn () => $this->service->setForward($first, '1001'))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});
