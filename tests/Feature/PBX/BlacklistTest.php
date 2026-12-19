<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

use App\Models\CallBlacklist;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\BlacklistService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user   = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->config = Mockery::mock(FusionPbxConfigService::class)->makePartial();
    $this->config->shouldReceive('reconcileBlacklistDialplan')->andReturn(null)->byDefault();
    $this->service = new BlacklistService($this->config, Mockery::mock(FreeSwitchService::class));
});

it('creates a blacklist entry and writes dialplan', function () {
    $this->config->shouldReceive('reconcileBlacklistDialplan')->once()
        ->withArgs(function ($domain, $id, $xml) {
            $document = new DOMDocument();
            $document->loadXML($xml);
            $xpath = new DOMXPath($document);
            return $domain === $this->tenant->sipDomain()
                && $xpath->evaluate('string(//condition/@expression)') === '\\A\\+15550001234\\z'
                && $xpath->evaluate('string(//action/@data)') === 'CALL_REJECTED'
                && $xpath->evaluate('count(//action)') === 1.0;
        })->andReturn(null);

    $entry = $this->service->create([
        'tenant_id'    => $this->tenant->id,
        'pattern'      => '+15550001234',
        'pattern_type' => 'exact',
        'direction'    => 'inbound',
        'enabled'      => true,
    ]);

    expect($entry->pattern)->toBe('+15550001234');
    expect(CallBlacklist::withoutGlobalScopes()->count())->toBe(1);
});

it('removes dialplan when disabled', function () {
    $this->config->shouldReceive('reconcileBlacklistDialplan')
        ->with($this->tenant->sipDomain(), Mockery::type('string'), null, Mockery::type(Closure::class))
        ->once()->andReturn(null);

    $entry = $this->service->create([
        'tenant_id'    => $this->tenant->id,
        'pattern'      => '+15550000000',
        'pattern_type' => 'exact',
        'direction'    => 'inbound',
        'enabled'      => true,
    ]);

    $this->service->update($entry, ['enabled' => false]);
});

it('deletes entry and removes dialplan', function () {
    $this->config->shouldReceive('reconcileBlacklistDialplan')
        ->with($this->tenant->sipDomain(), Mockery::type('string'), null, Mockery::type(Closure::class))
        ->once()->andReturn(null);

    $entry = $this->service->create([
        'tenant_id'    => $this->tenant->id,
        'pattern'      => '+15550000001',
        'pattern_type' => 'exact',
        'direction'    => 'inbound',
        'enabled'      => true,
    ]);

    $this->service->delete($entry);
    expect(CallBlacklist::forTenant($this->tenant->id)->count())->toBe(0);
});

it('rejects invalid regex and rolls back a failed switch reload', function () {
    $payload = [
        'tenant_id' => $this->tenant->id,
        'pattern' => '[0-9',
        'pattern_type' => 'regex',
        'direction' => 'both',
        'enabled' => true,
    ];
    expect(fn () => $this->service->create($payload))->toThrow(Illuminate\Validation\ValidationException::class);
    $this->config->shouldReceive('reconcileBlacklistDialplan')->once()
        ->andThrow(new Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException());
    expect(fn () => $this->service->create(array_replace($payload, ['pattern' => '^100[12]$'])))
        ->toThrow(Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException::class)
        ->and(CallBlacklist::forTenant($this->tenant->id)->count())->toBe(0);
});

it('denies cross-tenant access', function () {
    $other = Tenant::factory()->create();
    $entry = CallBlacklist::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($this->user)
        ->delete(route('pbx.blacklist.destroy', $entry))
        ->assertStatus(404);
});
