<?php

use App\Models\CallAgent;
use App\Models\CallBlacklist;
use App\Models\DeviceProvision;
use App\Models\DialplanRule;
use App\Models\IvrMenu;
use App\Models\NumberTranslation;
use App\Models\RingGroup;
use App\Models\SipProfile;
use App\Models\Tenant;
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
