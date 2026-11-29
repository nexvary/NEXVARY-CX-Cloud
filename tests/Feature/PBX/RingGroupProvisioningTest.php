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
                && $xpath->evaluate('string(//condition[@field="destination_number"]/@expression)') === '^\\+5004$'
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
