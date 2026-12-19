<?php

use App\Models\SipProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\SipProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

function makeSipProfileAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

// ── CRUD ──────────────────────────────────────────────────────────────────────

it('creates a SIP profile record', function () {
    [, $user] = makeSipProfileAdmin();

    $response = $this->actingAs($user)->post('/pbx/sip-profiles', [
        'name'         => 'Internal Profile',
        'type'         => 'internal',
        'sip_port'     => 5060,
        'codecs'       => ['PCMU', 'PCMA', 'G722'],
        'nat_enabled'  => false,
        'rtp_timeout'  => 300,
        'rtp_hold_timeout' => 1800,
        'tls_enabled'  => false,
        'srtp_mode'    => 'disabled',
    ]);

    $response->assertRedirect('/pbx/sip-profiles');
    $this->assertDatabaseHas('sip_profiles', [
        'name'     => 'Internal Profile',
        'type'     => 'internal',
        'sip_port' => 5060,
    ]);
});

// ── Activate ──────────────────────────────────────────────────────────────────

it('activate writes config and returns activated status on ESL success', function () {
    [$tenant, $user] = makeSipProfileAdmin();

    $profile = SipProfile::factory()->create([
        'tenant_id' => $tenant->id,
        'type'      => 'internal',
        'enabled'   => false,
    ]);

    $service = Mockery::mock(SipProfileService::class);
    $service->shouldReceive('activate')
            ->once()
            ->with(Mockery::on(fn ($p) => $p->id === $profile->id))
            ->andReturn(['activated' => true, 'status' => 'activated', 'profile' => 'nexvary-internal-' . $profile->id]);
    app()->instance(SipProfileService::class, $service);

    $response = $this->actingAs($user)->post('/pbx/sip-profiles/' . $profile->id . '/activate');
    $response->assertOk()->assertJsonPath('activated', true);
});

it('activate returns 503 when ESL is unavailable', function () {
    [$tenant, $user] = makeSipProfileAdmin();

    $profile = SipProfile::factory()->create([
        'tenant_id' => $tenant->id,
        'type'      => 'internal',
        'enabled'   => false,
    ]);

    $service = Mockery::mock(SipProfileService::class);
    $service->shouldReceive('activate')
            ->once()
            ->andReturn(['activated' => false, 'status' => 'esl_unavailable']);
    app()->instance(SipProfileService::class, $service);

    $response = $this->actingAs($user)->post('/pbx/sip-profiles/' . $profile->id . '/activate');
    $response->assertStatus(503)->assertJsonPath('activated', false);
});

// ── Deactivate ────────────────────────────────────────────────────────────────

it('deactivate stops the profile and removes the config file', function () {
    [$tenant, $user] = makeSipProfileAdmin();

    $profile = SipProfile::factory()->create([
        'tenant_id' => $tenant->id,
        'type'      => 'internal',
        'enabled'   => true,
    ]);

    $service = Mockery::mock(SipProfileService::class);
    $service->shouldReceive('deactivate')
            ->once()
            ->andReturn(['status' => 'deactivated', 'profile' => 'nexvary-internal-' . $profile->id]);
    app()->instance(SipProfileService::class, $service);

    $response = $this->actingAs($user)->post('/pbx/sip-profiles/' . $profile->id . '/deactivate');
    $response->assertOk()->assertJsonPath('status', 'deactivated');
});

// ── Tenant isolation ──────────────────────────────────────────────────────────

it('cannot activate a SIP profile belonging to another tenant', function () {
    [, $user]        = makeSipProfileAdmin();
    $otherTenant     = Tenant::factory()->create();

    $profile = SipProfile::factory()->create([
        'tenant_id' => $otherTenant->id,
        'type'      => 'internal',
    ]);

    $response = $this->actingAs($user)->post('/pbx/sip-profiles/' . $profile->id . '/activate');
    $response->assertNotFound();
});

it('preserves the active listener and its XML when Sofia rejects an edit', function (bool $secure, bool $minimal = false) {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    [$tenant, $user] = makeSipProfileAdmin();
    $profile = SipProfile::factory()->create([
        'tenant_id' => $tenant->id, 'type' => 'internal', 'sip_port' => 15670, 'sip_ip' => '127.0.0.1',
        'tls_enabled' => $secure, 'srtp_mode' => $secure ? 'mandatory' : 'disabled',
    ]);
    $directory = sys_get_temp_dir().'/sip-profiles-'.Illuminate\Support\Str::uuid();
    $managed = "{$directory}/sip_profiles/nexvary";
    Illuminate\Support\Facades\File::ensureDirectoryExists($managed);
    $writer = new App\Services\PBX\FusionPbxConfigService($directory);
    $name = $writer->sipProfileName($profile);
    $path = "{$managed}/{$name}.xml";
    $domain = $tenant->sipDomain();
    $port = null;
    $activeCalls = 0;
    $status = static function () use (&$port, $name, $domain, $secure): string {
        if ($port === null) {
            return 'Invalid Profile!';
        }

        $bind = $secure
            ? '<tls-bind-url>sips:mod_sofia@127.0.0.1:'.($port + 1).'</tls-bind-url>'
            : "<bind-url>sip:mod_sofia@127.0.0.1:{$port}</bind-url>";

        return "<profile><profile-info><name>{$name}</name><context>{$domain}</context>"
            ."<challenge-realm>{$domain}</challenge-realm><sip-ip>127.0.0.1</sip-ip>"
            .$bind.'</profile-info></profile>';
    };
    $fs = Mockery::mock(FreeSwitchService::class);
    $fs->shouldReceive('connect')->andReturn(true);
    $fs->shouldReceive('disconnect');
    $fs->shouldReceive('api')->andReturnUsing(function (string $command) use (&$port, &$activeCalls, $name, $path, $status) {
        if ($command === "sofia xmlstatus profile {$name}") {
            return $status();
        }
        if ($command === 'sofia xmlstatus') {
            return $port === null ? '<profiles/>' : "<profiles><profile><name>{$name}</name>"
                ."<data>sip:mod_sofia@127.0.0.1:{$port}</data><state>RUNNING ({$activeCalls})</state></profile></profiles>";
        }
        if ($command === "sofia profile {$name} start" || $command === "sofia profile {$name} restart") {
            $document = simplexml_load_file($path);
            $candidate = (int) $document->xpath('//param[@name="sip-port"]')[0]['value'];
            $port = $candidate === 15673 ? null : $candidate;

            return "Reload XML [Success]\n".(str_ends_with($command, 'restart') ? "restarting: {$name}" : "{$name} started successfully");
        }
        if ($command === "sofia profile {$name} stop") {
            $port = null;

            return "Reload XML [Success]\nstopping: {$name}";
        }
        if ($command === 'reloadxml') {
            return '+OK [Success]';
        }

        throw new LogicException("Unexpected ESL command: {$command}");
    });
    $this->app->instance(SipProfileService::class, new SipProfileService($fs, $writer));
    $base = '/pbx/sip-profiles/'.$profile->id;
    $settings = [
        'name' => 'Managed', 'type' => 'internal', 'sip_ip' => '127.0.0.1',
        'rtp_timeout' => 300, 'rtp_hold_timeout' => 1800,
        'srtp_mode' => $secure ? 'mandatory' : 'disabled',
    ];

    try {
        $this->actingAs($user)->postJson($base.'/activate')->assertOk();
        expect($port)->toBe(15670);
        expect(fileperms($path) & 0777)->toBe(0640);
        $media = $writer->snapshotSipProfileMediaPolicy($profile, $domain);
        if ($secure) {
            expect($media)->toContain($name, 'rtp_secure_media=mandatory', '488 Not Acceptable Here');
        } else {
            expect($media)->toBeNull();
        }
        $this->patchJson($base, $settings + ['sip_port' => 15672])->assertRedirect('/pbx/sip-profiles');
        expect($port)->toBe(15672);
        $before = file_get_contents($path);

        $this->patchJson($base, $settings + ['sip_port' => 15673])->assertStatus(503);
        expect($port)->toBe(15672);
        expect(file_get_contents($path))->toBe($before);
        expect($writer->snapshotSipProfileMediaPolicy($profile, $domain))->toBe($media);
        $this->assertDatabaseHas('sip_profiles', ['id' => $profile->id, 'enabled' => true, 'sip_port' => 15672]);

        $committed = $profile->fresh();
        $pending = [
            'id' => (string) \Illuminate\Support\Str::uuid(), 'profile_id' => $profile->id,
            'tenant_id' => $tenant->id, 'type' => $committed->type, 'domain' => $domain,
            'previous_id' => $committed->getRawOriginal('pbx_operation_id'),
            'snapshot' => $before, 'media_snapshot' => $media, 'was_running' => true, 'deleting' => false, 'runtime_changed' => true,
        ];
        $writer->recordSipProfileOperation($pending);
        $journal = "$managed/.nexvary-profile-operation";
        expect(fileperms($journal) & 0777)->toBe(0640)
            ->and(file_get_contents($journal))->not->toContain($name)->not->toContain($domain);
        $replacement = clone $committed;
        $replacement->sip_port = 15674;
        $writer->restoreSipProfile($replacement, $writer->renderSipProfileXml($replacement, $domain));
        $port = 15674;
        $activeCalls = 1;
        $service = app(SipProfileService::class);
        expect(fn () => $service->recoverPendingOperation())->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'The SIP profile is in use.');
        expect($writer->hasPendingSipProfileOperation())->toBeTrue()->and($port)->toBe(15674);
        $this->postJson($base.'/deactivate')->assertStatus(503);
        $activeCalls = 0;
        $this->artisan('nexvary:pbx:recover-sip-profile')->assertSuccessful();
        expect($writer->hasPendingSipProfileOperation())->toBeFalse()->and($port)->toBe(15672)
            ->and(file_get_contents($path))->toBe($before)->and($writer->snapshotSipProfileMediaPolicy($profile, $domain))->toBe($media);

        $writer->recordSipProfileOperation($pending);
        $committed->forceFill(['pbx_operation_id' => $pending['id']])->saveOrFail();
        $this->artisan('nexvary:pbx:recover-sip-profile')->assertSuccessful();
        expect($writer->hasPendingSipProfileOperation())->toBeFalse()->and(file_get_contents($path))->toBe($before);

        $this->postJson($base.'/deactivate')->assertOk();
        expect($port)->toBeNull();
        expect(is_file($path))->toBeFalse();
        expect($writer->snapshotSipProfileMediaPolicy($profile, $domain))->toBeNull();
        if ($minimal) {
            $this->deleteJson($base, [], ['Prefer' => 'return=minimal'])
                ->assertNoContent()->assertHeader('Preference-Applied', 'return=minimal');
        } else {
            $this->deleteJson($base)->assertRedirect('/pbx/sip-profiles');
        }
        $this->assertModelMissing($profile);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($directory);
    }
})->with(['plain profile' => [false], 'mandatory secure profile' => [true], 'minimal JSON confirmation' => [false, true]]);

it('rejects a SIP listener already assigned to another tenant', function () {
    [$tenant, $user] = makeSipProfileAdmin();
    $other = Tenant::factory()->create();
    $profile = SipProfile::factory()->create(['tenant_id' => $tenant->id, 'sip_port' => 15672]);
    SipProfile::factory()->create([
        'tenant_id' => $other->id, 'enabled' => true, 'sip_port' => 15671, 'tls_enabled' => true, 'tls_port' => 15672,
    ]);
    $directory = sys_get_temp_dir().'/sip-profiles-'.Illuminate\Support\Str::uuid();
    Illuminate\Support\Facades\File::ensureDirectoryExists("{$directory}/sip_profiles/nexvary");
    $writer = new App\Services\PBX\FusionPbxConfigService($directory);
    $fs = Mockery::mock(FreeSwitchService::class);
    $fs->shouldReceive('connect')->once()->andReturn(true);
    $fs->shouldReceive('disconnect')->once();
    $fs->shouldReceive('api')->with('sofia xmlstatus profile '.$writer->sipProfileName($profile))->once()->andReturn('Invalid Profile!');
    $fs->shouldReceive('api')->with('sofia xmlstatus')->once()->andReturn('<profiles/>');
    $this->app->instance(SipProfileService::class, new SipProfileService($fs, $writer));

    try {
        $this->actingAs($user)->postJson('/pbx/sip-profiles/'.$profile->id.'/activate')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sip_port');
        $this->assertDatabaseHas('sip_profiles', ['id' => $profile->id, 'enabled' => false]);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($directory);
    }
});
