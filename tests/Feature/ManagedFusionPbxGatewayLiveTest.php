<?php

use App\Data\SipProviderPresets;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\ManagedFusionPbxGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('drives a managed FusionPBX gateway through the CX web routes', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => true]);
    expect(ManagedFusionPbxGateway::available())->toBeTrue();
    $tenant = Tenant::factory()->create(['id' => 'c35368f9-144d-4b7d-9530-83bd039032f0']);
    $owner = User::factory()->create(['tenant_id' => $tenant->id]);
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $role = Role::findOrCreate('admin', 'web');
    $owner->assignRole($role);
    $other->assignRole($role);
    $this->actingAs($owner)->get('/settings/integrations')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/Integrations')
            ->where('fusionPbx', true)
            ->where('gatewayManagementAvailable', true)
            ->where('canAddGateway', true)
            ->has('sipProviders', 25));

    foreach (SipProviderPresets::documented() as $key => $preset) {
        $this->get('/pbx/trunks/create?preset='.rawurlencode($key))->assertOk()
            ->assertInertia(fn ($page) => $page->component('PBX/Trunks/Form')
                ->where('initialPresetKey', $key)
                ->where("presets.$key.key", $key)
                ->where("presets.$key.defaults", $preset['defaults']));
    }

    $credential = trim(file_get_contents('/qa/rotated.credential'));
    $form = [
        'name' => 'CX live scoped gateway', 'auth_mode' => 'credential', 'sip_host' => '127.0.0.1',
        'sip_port' => 5097, 'transport' => 'udp', 'username' => 'nexvary-gateway', 'realm' => 'nexvary-ci',
        'register' => true, 'sip_password' => $credential,
    ];

    $this->actingAs($owner)->post('/pbx/trunks', $form)->assertRedirect('/pbx/trunks');
    $trunk = Trunk::query()->where('name', $form['name'])->firstOrFail();
    expect(str_contains($trunk->getRawOriginal('sip_secret'), $credential))->toBeFalse();
    $this->actingAs($other)->deleteJson("/pbx/trunks/{$trunk->id}")->assertNotFound();
    $this->actingAs($owner)->postJson("/pbx/trunks/{$trunk->id}/activate")->assertOk()->assertJsonPath('enabled', true);
    for ($attempt = 0; $attempt < 15; $attempt++) {
        $state = $this->getJson("/pbx/trunks/{$trunk->id}/health")->json('status');
        if ($state === 'REGED') {
            break;
        }
        usleep(500000);
    }
    expect($state)->toBe('REGED');
    $this->putJson("/pbx/trunks/{$trunk->id}", array_replace($form, ['sip_host' => 'invalid host']))
        ->assertStatus(503);
    expect($trunk->fresh()->sip_host)->toBe('127.0.0.1');
    $this->postJson("/pbx/trunks/{$trunk->id}/deactivate")->assertOk()->assertJsonPath('enabled', false);
    $this->deleteJson("/pbx/trunks/{$trunk->id}")->assertOk();
    $this->assertDatabaseMissing('trunks', ['id' => $trunk->id]);
})->skip((getenv('CX_FUSION_GATEWAY_WEB_FIXTURE') !== 'isolated') || getenv('DB_DATABASE') !== 'cx_closure_gateway_web');
