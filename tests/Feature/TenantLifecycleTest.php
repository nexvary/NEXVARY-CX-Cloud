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
    config(['nexvary.installed' => true, 'nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->tenant = Tenant::factory()->create(['slug' => 'mission-tenant']);
    $this->owner = User::factory()->withAuthenticator()->create(['tenant_id' => null]);
    $this->owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $this->member = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->member->assignRole(Role::findOrCreate('admin', 'web'));
    $this->extension = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '1001', 'enabled' => true]);
    $this->directory = sys_get_temp_dir().'/nx-tenant-'.Str::uuid();
    $this->configWriter = new FusionPbxConfigService($this->directory);
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-tenant-password', $this->tenant->sipDomain());
    app()->instance(FusionPbxConfigService::class, $this->configWriter);
    $this->switch = Mockery::mock(FreeSwitchService::class);
    $this->switch->shouldReceive('reloadDialplan')->andReturn(true)->byDefault();
    $this->switch->shouldReceive('tenantDialplanMatches')->andReturn(true)->byDefault();
    $this->switch->shouldReceive('extensionDirectoryContains')->andReturnUsing(fn () => !str_contains(
        File::get("{$this->directory}/directory/mission-tenant.pbx.xml"), '<users/>'
    ))->byDefault();
    $this->switch->shouldReceive('tenantRegistrationNumbers')->andReturn([])->byDefault();
    $this->switch->shouldReceive('hasSofiaContact')->andReturn(false)->byDefault();
    app()->instance(FreeSwitchService::class, $this->switch);
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

it('fences a tenant on web and restores or retires it through the owner mobile API', function () {
    $memberToken = $this->member->createToken('before-suspension', ['mobile']);
    $ownerToken = $this->owner->createToken('organization-owner', ['mobile', 'mobile.organizations.manage']);
    $other = Tenant::factory()->create();
    $domain = $this->tenant->sipDomain();
    $otherExtension = Extension::factory()->create(['tenant_id' => $other->id, 'number' => '1001']);
    $this->configWriter->writeExtensionConfig($otherExtension, 'synthetic-other-password', $other->sipDomain());
    $otherConfig = File::get("{$this->directory}/dialplan/{$other->sipDomain()}.xml");
    $sipConfig = $this->configWriter->snapshotExtensionConfig($this->extension, $domain);
    $web = "/settings/organization/tenants/{$this->tenant->id}/lifecycle";
    $mobile = "/api/mobile/v1/organizations/{$this->tenant->id}/lifecycle";

    $this->actingAs($this->member)->postJson($web, ['action' => 'suspend'])->assertForbidden();
    $this->switch->shouldReceive('tenantRegistrationNumbers')->andReturn(['1001'])->byDefault();
    $this->switch->shouldReceive('hasSofiaContact')->andReturn(true, false, false, false);
    $this->switch->shouldReceive('revokeRegistrations')->once()->with('1001', $domain)->andReturn(true);
    $this->actingAs($this->owner)->post($web, ['action' => 'suspend'])->assertRedirect('/settings/organization');
    expect($this->tenant->fresh()->status)->toBe('suspended');
    expect((int) $this->tenant->fresh()->access_generation)->toBe(1);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $memberToken->accessToken->id]);
    expect(File::get("{$this->directory}/dialplan/{$domain}.xml"))->toContain('CALL_REJECTED');

    auth()->guard('web')->logout();
    auth()->forgetGuards();
    $this->withToken($ownerToken->plainTextToken)->postJson($mobile, ['action' => 'reactivate'])
        ->assertOk()->assertJsonPath('data.status', 'active');
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $domain))->toBe($sipConfig);
    $this->postJson($mobile, ['action' => 'suspend'])->assertOk();
    $this->postJson($mobile, ['action' => 'decommission', 'confirmation' => 'wrong', 'current_password' => 'password'])
        ->assertUnprocessable();
    $this->postJson($mobile, ['action' => 'decommission', 'confirmation' => $this->tenant->slug, 'current_password' => 'password'])
        ->assertOk()->assertJsonPath('data.status', 'decommissioned');
    $this->postJson($mobile, ['action' => 'reactivate'])->assertConflict();
    $this->assertDatabaseHas('extensions', ['id' => $this->extension->id, 'enabled' => true]);
    $this->assertDatabaseHas('audit_logs', ['model_id' => $this->tenant->id, 'action' => 'tenant.lifecycle.decommissioned']);
    expect(File::get("{$this->directory}/dialplan/{$other->sipDomain()}.xml"))->toBe($otherConfig);
});

it('recovers interrupted activation and refuses to replace a manually managed manifest', function () {
    $web = "/settings/organization/tenants/{$this->tenant->id}/lifecycle";
    $this->switch->shouldReceive('reloadDialplan')->andReturn(false, true);
    $this->actingAs($this->owner)->postJson($web, ['action' => 'suspend'])->assertServiceUnavailable();
    expect($this->tenant->fresh()->status)->toBe('suspending');
    $this->artisan('nexvary:pbx:recover-tenants')->assertSuccessful();
    expect($this->tenant->fresh()->status)->toBe('suspended');

    $path = "{$this->directory}/directory/mission-tenant.pbx.xml";
    File::put($path, '<include><!-- operator-owned --></include>');
    $this->postJson($web, ['action' => 'reactivate'])->assertConflict();
    expect(File::get($path))->toBe('<include><!-- operator-owned --></include>');
    expect($this->tenant->fresh()->status)->toBe('suspended');
});
