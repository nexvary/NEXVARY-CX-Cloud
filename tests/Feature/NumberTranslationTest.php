<?php

use App\Models\NumberTranslation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\NumberTranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

function makeTranslationAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

// ── Create ────────────────────────────────────────────────────────────────────

it('creates a number translation rule and writes the dialplan file', function () {
    [$tenant, $user] = makeTranslationAdmin();

    $service = Mockery::mock(NumberTranslationService::class);
    $service->shouldReceive('create')
            ->once()
            ->withArgs(fn ($data, $domain) => $data['name'] === 'Strip +1' && is_string($domain))
            ->andReturn(NumberTranslation::factory()->create([
                'tenant_id' => $tenant->id,
                'name'      => 'Strip +1',
                'pattern'   => '\+1(\d{10})',
                'replace'   => '$1',
            ]));
    app()->instance(NumberTranslationService::class, $service);

    $response = $this->actingAs($user)->post('/pbx/number-translations', [
        'name'             => 'Strip +1',
        'direction'        => 'outbound',
        'pattern'          => '\+1(\d{10})',
        'replace'          => '$1',
        'privacy_enabled'  => false,
        'priority'         => 100,
        'enabled'          => true,
    ]);

    $response->assertRedirect('/pbx/number-translations');
});

// ── Regex validation ──────────────────────────────────────────────────────────

it('rejects an invalid regex pattern', function () {
    [, $user] = makeTranslationAdmin();

    $response = $this->actingAs($user)->post('/pbx/number-translations', [
        'name'      => 'Bad Pattern',
        'direction' => 'inbound',
        'pattern'   => '[invalid',
        'replace'   => '$1',
        'priority'  => 100,
        'enabled'   => true,
    ]);

    $response->assertSessionHasErrors('pattern');
});

// ── Privacy flag ──────────────────────────────────────────────────────────────

it('privacy_enabled field is stored and returned', function () {
    [$tenant, $user] = makeTranslationAdmin();

    $service = Mockery::mock(NumberTranslationService::class);
    $service->shouldReceive('create')->once()->andReturn(
        NumberTranslation::factory()->create([
            'tenant_id'      => $tenant->id,
            'name'           => 'Private Call',
            'pattern'        => '\d+',
            'replace'        => '$0',
            'privacy_enabled'=> true,
        ])
    );
    app()->instance(NumberTranslationService::class, $service);

    $this->actingAs($user)->post('/pbx/number-translations', [
        'name'             => 'Private Call',
        'direction'        => 'outbound',
        'pattern'          => '\d+',
        'replace'          => '$0',
        'privacy_enabled'  => true,
        'priority'         => 100,
        'enabled'          => true,
    ])->assertRedirect();
});

// ── Cross-tenant isolation ────────────────────────────────────────────────────

it('cannot update a translation rule belonging to another tenant', function () {
    [, $user]    = makeTranslationAdmin();
    $other       = Tenant::factory()->create();
    $otherRule   = NumberTranslation::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($user)->patch('/pbx/number-translations/' . $otherRule->id, [
        'name'      => 'Hacked',
        'direction' => 'inbound',
        'pattern'   => '.*',
        'priority'  => 1,
        'enabled'   => true,
    ])->assertNotFound();
});

it('compiles enabled tenant rules in order and rolls back a replacement the switch declines', function () {
    [$tenant, $user] = makeTranslationAdmin();
    $foreign = NumberTranslation::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $directory = sys_get_temp_dir().'/number-translations-'.Str::uuid();
    $domain = $tenant->sipDomain();
    config(['nexvary.freeswitch.conf_dir' => $directory]);
    $switch = Mockery::mock(FreeSwitchService::class);
    $switch->shouldReceive('reloadDialplan')->times(6)->andReturn(true, true, true, false, true, true);
    app()->instance(FreeSwitchService::class, $switch);
    $this->actingAs($user);
    $url = '/pbx/number-translations';
    $path = "$directory/dialplan/$domain/01-nexvary-number-translations.xml";
    $base = ['name' => 'Capture subscriber digits', 'direction' => 'both', 'pattern' => '51(7002)',
        'replace' => '$1', 'strip_prefix' => '7', 'add_prefix' => '1', 'priority' => 20, 'enabled' => true];

    try {
        $disabled = NumberTranslation::factory()->create(['tenant_id' => $tenant->id, 'enabled' => false, 'priority' => 1]);
        $legacyPath = "$directory/dialplan/$domain/nexvary-translate-{$disabled->id}.xml";
        File::ensureDirectoryExists(dirname($legacyPath));
        File::put($legacyPath, '<include/>');
        $this->post($url, $base)->assertRedirect($url);
        $first = NumberTranslation::forTenant($tenant->id)->where('name', $base['name'])->sole();
        $this->post($url, array_replace($base, ['name' => 'Earlier outbound rules', 'direction' => 'outbound', 'priority' => 5, 'privacy_enabled' => true]))
            ->assertRedirect($url);
        $second = NumberTranslation::forTenant($tenant->id)->where('priority', 5)->sole();
        $this->post($url, ['name' => 'Rule without transformations', 'direction' => 'inbound', 'pattern' => '1000', 'enabled' => true])
            ->assertRedirect($url);
        $saved = NumberTranslation::forTenant($tenant->id)->where('pattern', '1000')->sole();
        expect($saved->replace)->toBe('$0')->and(File::exists($legacyPath))->toBeFalse();
        $before = File::get($path);
        $xml = simplexml_load_string($before);
        expect(array_map(fn ($row) => (string) $row['name'], $xml->xpath('/include/extension')))->toBe([
            'nexvary-inbound-number-source', "nexvary-translate-outbound-{$second->id}", "nexvary-translate-inbound-{$first->id}",
            "nexvary-translate-outbound-{$first->id}", "nexvary-translate-inbound-{$saved->id}",
        ])->and($before)->not->toContain($foreign->id)
            ->toContain('origination_caller_id_number=anonymous', 'origination_caller_id_name=Anonymous', 'sip_h_Privacy=id')
            ->toContain('nexvary_translation_candidate=$1', '${sip_req_user}', 'nexvary_inbound_did', 'destination_number', 'expression="^7(.*)$"');

        $this->patchJson($url.'/'.$first->id, array_replace($base, ['priority' => 2, 'strip_prefix' => '700']))
            ->assertServiceUnavailable();
        expect(File::get($path))->toBe($before)->and($first->fresh()->priority)->toBe(20)
            ->and($first->fresh()->strip_prefix)->toBe('7');

        $this->delete($url.'/'.$first->id)->assertRedirect($url);
        expect(File::get($path))->not->toContain($first->id);
    } finally {
        File::deleteDirectory($directory);
    }
});
