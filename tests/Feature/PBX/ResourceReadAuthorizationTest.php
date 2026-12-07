<?php

use App\Models\CallAgent;
use App\Models\CallBlacklist;
use App\Models\DeviceProvision;
use App\Models\DialplanRule;
use App\Models\InboundRoute;
use App\Models\IvrMenu;
use App\Models\MohClass;
use App\Models\NumberTranslation;
use App\Models\OutboundRoute;
use App\Models\RingGroup;
use App\Models\SipProfile;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\RingGroupProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('authorizes declared PBX resource reads and never publishes configuration from a view', function (
    string $route, string $model, string $component, string $property,
) {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $own = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create(['tenant_id' => $own->id])->assignRole($role);
    $foreignAdmin = User::factory()->create(['tenant_id' => $other->id])->assignRole($role);
    $member = User::factory()->create(['tenant_id' => $own->id]);
    $resource = $model::factory()->create(['tenant_id' => $own->id]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect', 'api', 'bgapi');
    $this->mock(FusionPbxConfigService::class);

    foreach (['show', 'edit'] as $view) {
        $url = route("pbx.{$route}.{$view}", $resource);
        $this->actingAs($member)->getJson($url)->assertForbidden();
        $this->actingAs($foreignAdmin)->getJson($url)->assertNotFound();
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->component($component)->where("{$property}.id", $resource->id));
    }
})->with([
    'agent' => ['agents', CallAgent::class, 'PBX/Agents/Form', 'agent'],
    'blacklist' => ['blacklist', CallBlacklist::class, 'PBX/Blacklist/Form', 'entry'],
    'device' => ['device-provisions', DeviceProvision::class, 'PBX/DeviceProvisions/Form', 'provision'],
    'dialplan' => ['dialplan-rules', DialplanRule::class, 'PBX/DialplanRules/Form', 'rule'],
    'number translation' => ['number-translations', NumberTranslation::class, 'PBX/NumberTranslations/Form', 'translation'],
    'ring group' => ['ring-groups', RingGroup::class, 'PBX/RingGroups/Form', 'ringGroup'],
    'SIP profile' => ['sip-profiles', SipProfile::class, 'PBX/SipProfiles/Form', 'profile'],
]);

it('limits platform routing configuration to the selected tenant', function (
    string $route, string $model, string $service, string $collection, array $fields,
) {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $selected = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])
        ->assignRole(Role::findOrCreate('superadmin', 'web'));
    $foreign = $model::factory()->create(['tenant_id' => $other->id] + $fields);
    $provisioning = $this->mock($service);
    $provisioning->shouldReceive('provision')->twice()
        ->withArgs(fn ($resource) => $resource->tenant_id === $selected->id);
    $provisioning->shouldReceive('deprovision')->once()
        ->withArgs(fn ($resource) => $resource->tenant_id === $selected->id);

    $this->actingAs($owner)->getJson(route("pbx.{$route}.index"))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $selected->id]);
    $this->get(route("pbx.{$route}.index"))->assertInertia(fn ($page) => $page->has("{$collection}.data", 0));
    $this->get(route("pbx.{$route}.create"))->assertOk();
    $this->getJson(route("pbx.{$route}.show", $foreign))->assertNotFound();
    $this->getJson(route("pbx.{$route}.edit", $foreign))->assertNotFound();
    $this->patchJson(route("pbx.{$route}.update", $foreign), $fields)->assertNotFound();
    $this->deleteJson(route("pbx.{$route}.destroy", $foreign))->assertNotFound();

    $this->post(route("pbx.{$route}.store"), $fields)->assertRedirect(route("pbx.{$route}.index"));
    $resource = $model::forTenant($selected->id)->sole();
    $this->get(route("pbx.{$route}.show", $resource))->assertOk();
    $this->get(route("pbx.{$route}.edit", $resource))->assertOk();
    $this->patch(route("pbx.{$route}.update", $resource), $fields)->assertRedirect();
    $this->delete(route("pbx.{$route}.destroy", $resource))->assertRedirect();
    expect($model::forTenant($selected->id)->exists())->toBeFalse();
    expect($model::forTenant($other->id)->findOrFail($foreign->id)->name)->toBe($fields['name']);
})->with([
    'IVR' => ['ivr', IvrMenu::class, IvrProvisioningService::class, 'menus', ['name' => 'Main menu']],
    'ring groups' => ['ring-groups', RingGroup::class, RingGroupProvisioningService::class, 'ringGroups', [
        'name' => 'Support', 'strategy' => 'simultaneous', 'extension' => '3271',
    ]],
]);

it('isolates platform route records and gateway choices by selected organization', function (string $resource, string $model, array $fields) {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $gateway = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Own gateway', 'sip_host' => 'own.example.test']);
    Trunk::create(['tenant_id' => $other->id, 'name' => 'Other gateway', 'sip_host' => 'other.example.test']);
    $own = $model::create(['tenant_id' => $tenant->id, 'name' => 'Own route'] + $fields);
    $foreign = $model::create(['tenant_id' => $other->id, 'name' => 'Other route'] + $fields);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('api', 'reloadDialplan');

    $this->actingAs($owner)->getJson(route("pbx.{$resource}.index"))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $tenant->id]);
    $this->get(route("pbx.{$resource}.index"))->assertInertia(fn ($page) => $page
        ->has('routes', 1)->where('routes.0.id', $own->id)
        ->has('trunks', 1)->where('trunks.0.id', $gateway->id));
    $this->get(route("pbx.{$resource}.edit", $own))->assertOk();
    $this->getJson(route("pbx.{$resource}.show", $foreign))->assertNotFound();
    $this->patchJson(route("pbx.{$resource}.update", $foreign), [])->assertNotFound();
    $this->deleteJson(route("pbx.{$resource}.destroy", $foreign))->assertNotFound();
})->with([
    'inbound' => ['inbound_routes', InboundRoute::class, ['destination_type' => 'extension', 'destination' => '1012']],
    'outbound' => ['outbound_routes', OutboundRoute::class, ['dial_pattern' => '^99[0-9]+$']],
]);

it('applies the selected organization to gateway and SIP profile configuration', function (
    string $resource, string $collection, string $model, array $fields, string $statusRoute,
) {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $foreign = $model::create(['tenant_id' => $other->id] + $fields);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect', 'api');

    $this->actingAs($owner)->getJson(route("pbx.{$resource}.index"))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $tenant->id]);
    $this->get(route("pbx.{$resource}.index"))->assertInertia(fn ($page) => $page->has($collection, 0));
    $this->getJson(route("pbx.{$resource}.edit", $foreign))->assertNotFound();
    $this->patchJson(route("pbx.{$resource}.update", $foreign), [])->assertNotFound();
    $this->deleteJson(route("pbx.{$resource}.destroy", $foreign))->assertNotFound();
    $this->getJson(route($statusRoute, $foreign))->assertNotFound();

    $this->post(route("pbx.{$resource}.store"), $fields)->assertRedirect();
    $created = $model::forTenant($tenant->id)->sole();
    expect($created->name)->toBe($fields['name'])->and($created->enabled)->toBeFalse();
})->with([
    'gateway' => ['trunks', 'trunks.data', Trunk::class, [
        'name' => 'Synthetic IP gateway', 'auth_mode' => 'ip_acl', 'sip_host' => 'gateway.example.test',
    ], 'pbx.trunks.health'],
    'SIP profile' => ['sip-profiles', 'profiles', SipProfile::class, [
        'name' => 'Synthetic internal profile', 'type' => 'internal',
    ], 'pbx.sip_profiles.status'],
]);

it('contains tenant dialplan resources and music on hold within the selected organization', function (
    string $resource, string $collection, string $model,
) {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $selectedRecord = $model::factory()->create(['tenant_id' => $tenant->id]);
    $foreign = $model::factory()->create(['tenant_id' => $other->id]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('connect', 'api', 'reloadDialplan');

    $this->actingAs($owner)->getJson(route("pbx.{$resource}.index"))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $tenant->id]);
    $this->get(route("pbx.{$resource}.index"))->assertInertia(fn ($page) => $page
        ->has($collection, 1)->where("{$collection}.0.id", $selectedRecord->id));
    $this->patchJson(route("pbx.{$resource}.update", $foreign), [])->assertNotFound();
    $this->deleteJson(route("pbx.{$resource}.destroy", $foreign))->assertNotFound();
})->with([
    'blacklist' => ['blacklist', 'entries', CallBlacklist::class],
    'music on hold' => ['moh', 'classes', MohClass::class],
    'number translation' => ['number-translations', 'translations', NumberTranslation::class],
    'dialplan rule' => ['dialplan-rules', 'rules', DialplanRule::class],
]);

it('requires a selected organization for platform device provisioning and its one-time token', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $selected = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])
        ->assignRole(Role::findOrCreate('superadmin', 'web'));
    $device = DeviceProvision::factory()->create(['tenant_id' => $selected->id]);
    $foreign = DeviceProvision::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($owner)->getJson(route('pbx.device-provisions.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $selected->id]);
    $this->get(route('pbx.device-provisions.index'))->assertInertia(fn ($page) => $page
        ->has('provisions', 1)->where('provisions.0.id', $device->id)->where('provisionToken', null));
    $this->getJson(route('pbx.device-provisions.show', $foreign))->assertNotFound();
    $this->patchJson(route('pbx.device-provisions.update', $foreign), [])->assertNotFound();
    $this->deleteJson(route('pbx.device-provisions.destroy', $foreign))->assertNotFound();
    $this->postJson(route('pbx.device-provisions.regenerate', $foreign))->assertNotFound();

    $this->post(route('pbx.device-provisions.store'), ['device_type' => 'generic'])
        ->assertRedirect(route('pbx.device-provisions.index'))
        ->assertSessionHas('provision_token')->assertSessionHas('provision_token_tenant', $selected->id);
    $this->withSession(['admin_selected_tenant_id' => $other->id]);
    $this->get(route('pbx.device-provisions.index'))->assertInertia(fn ($page) => $page
        ->has('provisions', 1)->where('provisions.0.id', $foreign->id)->where('provisionToken', null));
    $this->assertDatabaseHas('device_provisions', ['id' => $device->id, 'tenant_id' => $selected->id]);
});
