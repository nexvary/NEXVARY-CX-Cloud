<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\RingGroupProvisioningService;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config = Mockery::mock(FusionPbxConfigService::class)->makePartial();
    $this->fs     = Mockery::mock(FreeSwitchService::class);
    $this->fs->shouldReceive('connect')->andReturn(false)->byDefault();
    $this->fs->shouldReceive('reloadDialplan')->andReturn(false)->byDefault();
    $this->service = new RingGroupProvisioningService($this->config, $this->fs);
});

it('writes ring group dialplan on provision', function () {
    $rg = RingGroup::factory()->create([
        'tenant_id' => $this->tenant->id,
        'extension' => '5001',
        'strategy'  => 'simultaneous',
    ]);
    $this->config->shouldReceive('reconcileRingGroupDialplan')
        ->with($this->tenant->sipDomain(), $rg->id, Mockery::type('string'), Mockery::type(Closure::class))
        ->once()->andReturn(null);

    $this->service->provision($rg);
});

it('removes ring group dialplan on deprovision', function () {
    $rg = RingGroup::factory()->create([
        'tenant_id' => $this->tenant->id,
        'extension' => '5002',
    ]);
    $this->config->shouldReceive('reconcileRingGroupDialplan')
        ->with($this->tenant->sipDomain(), $rg->id, null, Mockery::type(Closure::class))
        ->once()->andReturn(null);

    $this->service->deprovision($rg);
});

it('renders simultaneous bridge dial string', function () {
    $rg = RingGroup::factory()->create([
        'tenant_id' => $this->tenant->id,
        'extension' => '5003',
        'strategy'  => 'simultaneous',
    ]);
    $rg->members()->createMany([['number' => '1001'], ['number' => '1002']]);

    $this->config->shouldReceive('reconcileRingGroupDialplan')->once()
        ->withArgs(function ($domain, $id, $xml) {
            return str_contains($xml, 'user/1001@') && str_contains($xml, ',[leg_timeout=30]user/1002@');
        })
        ->andReturn(null);

    $rg->load('members');
    $this->service->provision($rg);
});

it('publishes an escaped ring destination and applies ordered member priorities', function () {
    $group = RingGroup::factory()->create([
        'tenant_id' => $this->tenant->id, 'extension' => '+5004', 'strategy' => 'ordered', 'timeout' => 12,
    ]);
    $group->members()->createMany([
        ['number' => '1001', 'priority' => 1],
        ['number' => '1002', 'priority' => 0],
    ]);
    $domain = $this->tenant->sipDomain();
    $this->config->shouldReceive('reconcileRingGroupDialplan')->once()
        ->withArgs(function ($actualDomain, $id, $xml) use ($domain) {
            $document = new DOMDocument();
            $document->loadXML($xml);
            $xpath = new DOMXPath($document);
            return $actualDomain === $domain
                && $xpath->evaluate('string(//condition[@field="destination_number"]/@expression)') === '^(?:\\+5004|'.preg_quote($id, '~').')$'
                && $xpath->evaluate('string(//action[@application="bridge"]/@data)') === "[leg_timeout=12]user/1002@{$domain}|[leg_timeout=12]user/1001@{$domain}";
        })->andReturn(null);
    $this->service->provision($group);
});

it('cross-tenant admin cannot modify another tenant ring group', function () {
    $other = Tenant::factory()->create();
    $rg    = RingGroup::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($this->user)
        ->delete(route('pbx.ring-groups.destroy', $rg))
        ->assertStatus(404);
});

it('offers only eligible tenant destinations and rejects foreign and disabled fallbacks', function () {
    config(['nexvary.installed' => true]);
    $this->user->assignRole(Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $foreign = Tenant::factory()->create();
    $enabled = App\Models\Extension::factory()->create([
        'tenant_id' => $this->tenant->id, 'number' => '1001', 'enabled' => true, 'voicemail_enabled' => true,
    ]);
    App\Models\Extension::factory()->create([
        'tenant_id' => $this->tenant->id, 'number' => '1002', 'enabled' => true, 'voicemail_enabled' => false,
    ]);
    App\Models\Extension::factory()->create([
        'tenant_id' => $foreign->id, 'number' => '1003', 'enabled' => true, 'voicemail_enabled' => true,
    ]);
    $removed = App\Models\Extension::factory()->create([
        'tenant_id' => $this->tenant->id, 'number' => '1004', 'enabled' => true, 'voicemail_enabled' => true,
    ]);
    Illuminate\Support\Facades\DB::table('extensions')->where('id', $removed->id)->update(['deleted_at' => now()]);
    $menu = App\Models\IvrMenu::factory()->create(['tenant_id' => $this->tenant->id, 'enabled' => true]);
    $foreignMenu = App\Models\IvrMenu::factory()->create(['tenant_id' => $foreign->id, 'enabled' => true]);

    $this->actingAs($this->user)->get('/pbx/ring-groups/create')->assertInertia(fn ($page) => $page
        ->component('PBX/RingGroups/Form')
        ->has('fallbackOptions.extension', 2)
        ->has('fallbackOptions.voicemail', 1)->where('fallbackOptions.voicemail.0.value', $enabled->number)
        ->has('fallbackOptions.ivr', 1)->where('fallbackOptions.ivr.0.value', $menu->id));

    $payload = ['name' => 'Synthetic fallback', 'extension' => '5000', 'strategy' => 'ordered'];
    foreach ([
        ['ivr', $foreignMenu->id], ['voicemail', '1002'], ['extension', '1003'], ['voicemail', '1004'],
    ] as [$type, $destination]) {
        $this->postJson('/pbx/ring-groups', $payload + ['destination_type' => $type, 'destination' => $destination])
            ->assertUnprocessable()->assertJsonValidationErrors('destination');
    }
});

it('publishes only tenant mailboxes enabled for voicemail', function () {
    $domain = $this->tenant->sipDomain();
    $extension = App\Models\Extension::factory()->create([
        'tenant_id' => $this->tenant->id, 'number' => '1002', 'enabled' => true, 'voicemail_enabled' => true,
    ]);
    $group = RingGroup::factory()->create([
        'tenant_id' => $this->tenant->id, 'extension' => '5001',
        'destination' => $extension->number, 'destination_type' => 'voicemail',
    ]);

    $this->config->shouldReceive('reconcileRingGroupDialplan')->once()
        ->withArgs(fn ($actual, $id, $xml) => $actual === $domain
            && str_contains($xml, 'application="voicemail" data="default '.$domain.' 1002"'))
        ->andReturnNull();
    $this->service->provision($group);

    $extension->update(['voicemail_enabled' => false]);
    $this->config->shouldReceive('reconcileRingGroupDialplan')->once()
        ->withArgs(fn ($actual, $id, $xml) => !str_contains($xml, 'application="voicemail"')
            && str_contains($xml, 'application="hangup" data="NO_USER_RESPONSE"'))
        ->andReturnNull();
    $this->service->provision($group);
});

it('limits opt-in group pickup to authenticated tenant members', function () {
    $foreign = Tenant::factory()->create();
    foreach ([[$this->tenant, '1001', true], [$this->tenant, '1002', false], [$foreign, '1003', true]] as [$tenant, $number, $enabled]) {
        App\Models\Extension::factory()->create([
            'tenant_id' => $tenant->id, 'number' => $number, 'enabled' => $enabled,
        ]);
    }
    $group = RingGroup::factory()->create([
        'tenant_id' => $this->tenant->id, 'extension' => '5005', 'pickup_enabled' => true,
    ]);
    $group->members()->createMany([['number' => '1001'], ['number' => '1002'], ['number' => '1003']]);
    $domain = $this->tenant->sipDomain();
    $this->config->shouldReceive('reconcileRingGroupDialplan')->once()->withArgs(function ($scope, $id, $xml) use ($domain, $group) {
        $document = new DOMDocument();
        $document->loadXML($xml);
        $xpath = new DOMXPath($document);
        $route = '//extension[@name="nexvary-pickup-'.$group->id.'"]';
        return $scope === $domain
            && str_contains($xpath->evaluate('string(//action[@application="bridge"]/@data)'), "pickup/nexvary-{$group->id}@{$domain}")
            && $xpath->evaluate('string('.$route.'/condition[@field="${sip_auth_username}"]/@expression)') === '^(?:1001)$'
            && $xpath->evaluate('string('.$route.'/condition[@field="${sip_auth_realm}"]/@expression)') === '^'.preg_quote($domain, '~').'$'
            && $xpath->evaluate('string('.$route.'//action[@application="pickup"]/@data)') === "nexvary-{$group->id}@{$domain}";
    })->andReturnNull();

    $this->service->provision($group);
});
