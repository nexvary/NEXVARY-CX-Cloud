<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->tenant = Tenant::factory()->create();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->extension = Extension::factory()->create([
        'tenant_id' => $this->tenant->id,
        'number' => '1001',
        'sip_password' => hash('sha256', 'synthetic-old-password'),
        'enabled' => true,
    ]);
    $this->confDir = sys_get_temp_dir() . '/nx-extension-test-' . Str::uuid();
    $this->configWriter = new FusionPbxConfigService($this->confDir);
    app()->instance(FusionPbxConfigService::class, $this->configWriter);
    $this->fs = Mockery::mock(FreeSwitchService::class);
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->domain = $this->tenant->sipDomain();
    $this->endpoint = '/pbx/extensions/' . $this->extension->id . '/enabled';
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-old-password', $this->domain);
});

afterEach(function () {
    File::deleteDirectory($this->confDir);
});

it('disables and re-enables with a replacement password without touching another domain', function () {
    $otherDomain = 'other-test.invalid';
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-other-password', $otherDomain);
    $otherXml = $this->configWriter->snapshotExtensionConfig($this->extension, $otherDomain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);

    $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])
        ->assertOk()->assertJson(['enabled' => false]);
    expect($this->extension->fresh()->enabled)->toBeFalse();
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBeNull();

    $this->postJson($this->endpoint, ['enabled' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('sip_password');
    $this->postJson($this->endpoint, ['enabled' => true, 'sip_password' => 'synthetic-new-password'])
        ->assertOk()->assertJson(['enabled' => true]);
    expect($this->extension->fresh()->enabled)->toBeTrue();
    expect($this->extension->fresh()->sip_password)->toBe(hash('sha256', 'synthetic-new-password'));
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))
        ->toContain('synthetic-new-password');
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $otherDomain))->toBe($otherXml);
});

it('restores the original directory entry when disable reload fails', function () {
    $oldXml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(false, true);

    $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])->assertStatus(503);
    expect($this->extension->fresh()->enabled)->toBeTrue();
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($oldXml);
});

it('rolls back failed activation and rejects credential edits on a disabled extension', function () {
    $this->extension->update(['enabled' => false]);
    $this->configWriter->deleteExtensionConfig($this->extension, $this->domain);
    $oldHash = $this->extension->sip_password;
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(false, true);

    $this->actingAs($this->admin)->patchJson('/pbx/extensions/' . $this->extension->id, [
        'sip_password' => 'synthetic-new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('sip_password');

    $this->postJson($this->endpoint, ['enabled' => true, 'sip_password' => 'synthetic-new-password'])
        ->assertStatus(503);
    expect($this->extension->fresh()->enabled)->toBeFalse();
    expect($this->extension->fresh()->sip_password)->toBe($oldHash);
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBeNull();
});

it('requires mobile admin ability and denies another tenant extension', function () {
    $other = Tenant::factory()->create();
    $foreign = Extension::factory()->create(['tenant_id' => $other->id]);
    $endpoint = '/api/mobile/v1/extensions/';
    $readToken = $this->admin->createToken('read-test', ['mobile'])->plainTextToken;
    $adminToken = $this->admin->createToken('admin-test', ['mobile', 'mobile.admin'])->plainTextToken;

    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->withToken($readToken)->postJson($endpoint . $this->extension->id . '/enabled', ['enabled' => false])
        ->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($adminToken)->postJson($endpoint . $foreign->id . '/enabled', ['enabled' => false])
        ->assertNotFound();
    auth()->forgetGuards();
    $this->withToken($adminToken)->postJson($endpoint . $this->extension->id . '/enabled', ['enabled' => false])
        ->assertOk()->assertJson(['enabled' => false]);
    expect($this->extension->fresh()->enabled)->toBeFalse();
});
