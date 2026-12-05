<?php

use App\Models\CallAgent;
use App\Models\CallBlacklist;
use App\Models\DeviceProvision;
use App\Models\DialplanRule;
use App\Models\NumberTranslation;
use App\Models\RingGroup;
use App\Models\SipProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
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
