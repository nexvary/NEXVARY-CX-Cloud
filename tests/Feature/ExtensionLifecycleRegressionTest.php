<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ExtensionService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->tenant = Tenant::factory()->create();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->extension = Extension::factory()->create([
        'tenant_id' => $this->tenant->id,
        'number' => '1001',
        'sip_password' => hash('sha256', 'synthetic-old-password'),
        'enabled' => true,
    ]);
    $this->confDir = sys_get_temp_dir() . '/nx-extension-test-' . Str::uuid();
    $this->configWriter = new FusionPbxConfigService($this->confDir);
    app()->instance(FusionPbxConfigService::class, $this->configWriter);
    $this->fs = Mockery::mock(FreeSwitchService::class);
    app()->instance(FreeSwitchService::class, $this->fs);
    $this->domain = $this->tenant->sipDomain();
    $this->endpoint = '/pbx/extensions/' . $this->extension->id . '/enabled';
    $this->fs->shouldReceive('extensionDirectoryContains')->andReturnUsing(
        fn (string $number, string $domain) => File::exists("{$this->confDir}/directory/{$domain}/{$number}.xml")
    )->byDefault();
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-old-password', $this->domain);
});

afterEach(function () {
    File::deleteDirectory($this->confDir);
});

it('keeps managed tenant configuration traversable under a restrictive umask', function (bool $existing) {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $otherTenant = Tenant::factory()->create();
    $extension = Extension::factory()->create(['tenant_id' => $otherTenant->id, 'number' => '1001']);
    $domain = $otherTenant->sipDomain();

    foreach (['directory', 'dialplan'] as $directory) {
        $parent = "{$this->confDir}/{$directory}";
        File::ensureDirectoryExists($parent);
        chmod($parent, 02770);
        if ($existing) {
            mkdir("{$parent}/{$domain}", 0700);
            chmod("{$parent}/{$domain}", 02700);
        }
    }

    $previous = umask(0077);
    try {
        $this->configWriter->writeExtensionConfig($extension, 'synthetic-directory-fixture', $domain);
    } finally {
        umask($previous);
    }

    clearstatcache();
    foreach (['directory', 'dialplan'] as $directory) {
        expect(fileperms("{$this->confDir}/{$directory}/{$domain}") & 07777)->toBe(02770);
    }
    expect(fileperms("{$this->confDir}/directory/{$domain}/1001.xml") & 0777)->toBe(0640);
})->with(['new directory' => false, 'existing restricted directory' => true]);

it('enables direct pickup on a managed extension while preserving DND and tenant scope', function () {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-old-password', $this->domain);
    $other = Extension::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'number' => '1001']);
    $this->fs->shouldReceive('reloadDialplan')->times(4)->andReturn(true);

    $this->actingAs($this->admin)->patchJson('/pbx/extensions/'.$other->id, ['direct_pickup_enabled' => true])->assertNotFound();
    $this->patch('/pbx/extensions/'.$this->extension->id, ['direct_pickup_enabled' => true])->assertRedirect();
    $this->extension->refresh();
    expect($other->fresh()->direct_pickup_enabled)->toBeFalse()
        ->and($this->extension->direct_pickup_enabled)->toBeTrue();
    $marker = 'name="nexvary_direct_pickup_target" value="'.$this->extension->id.'"';
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toContain($marker);
    $dialplan = File::get("{$this->confDir}/dialplan/{$this->domain}/zz-nexvary-direct-pickup.xml");
    expect($dialplan)->toContain($this->domain, 'Channel-Call-State: RINGING', '${sip_auth_realm}');

    $extensions = app(ExtensionService::class);
    $extensions->setDnd($this->extension, true);
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->not->toContain($marker);
    $extensions->setDnd($this->extension, false);
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toContain($marker);
    $this->patch('/pbx/extensions/'.$this->extension->id, ['direct_pickup_enabled' => false])->assertRedirect();
    expect($this->extension->fresh()->direct_pickup_enabled)->toBeFalse()
        ->and($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->not->toContain($marker);
});

it('rolls back a direct pickup opt-in when the switch rejects the reload', function () {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-old-password', $this->domain);
    $previousXml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(false, true);

    $this->actingAs($this->admin)->patchJson('/pbx/extensions/'.$this->extension->id, ['direct_pickup_enabled' => true])
        ->assertStatus(503);
    expect($this->extension->fresh()->direct_pickup_enabled)->toBeFalse()
        ->and($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($previousXml);
});

it('disables and re-enables with a replacement password without touching another domain', function () {
    $otherDomain = 'other-test.invalid';
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-other-password', $otherDomain);
    $otherXml = $this->configWriter->snapshotExtensionConfig($this->extension, $otherDomain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(true);

    $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])
        ->assertOk()->assertJson(['enabled' => false]);
    expect($this->extension->fresh()->enabled)->toBeFalse();
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBeNull();

    $this->postJson($this->endpoint, ['enabled' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('sip_password');
    $this->postJson($this->endpoint, ['enabled' => true, 'sip_password' => 'synthetic-new-password'])
        ->assertOk()->assertJson(['enabled' => true]);
    expect($this->extension->fresh()->enabled)->toBeTrue();
    expect($this->extension->fresh()->sip_password)->toBe(hash('sha256', 'synthetic-new-password'));
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))
        ->toContain('synthetic-new-password');
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $otherDomain))->toBe($otherXml);
});

it('keeps extension state intact while another process holds the configuration lock', function () {
    $oldXml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $oldHash = $this->extension->getRawOriginal('sip_password');
    $input = new InputStream();
    $holder = new Process([
        PHP_BINARY,
        '-r',
        <<<'PHP'
        $lock = fopen($argv[1], 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            exit(1);
        }
        echo "locked\n";
        fflush(STDOUT);
        fgets(STDIN);
        fclose($lock);
        PHP,
        "{$this->confDir}/directory/.nexvary-extension.lock",
    ], input: $input, timeout: 20);
    $holder->start();

    try {
        expect($holder->waitUntil(fn ($type, $output) => str_contains($output, 'locked')))->toBeTrue();

        $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])->assertStatus(503);
        $extension = $this->extension->fresh();
        expect($extension->enabled)->toBeTrue()
            ->and($extension->getRawOriginal('sip_password'))->toBe($oldHash)
            ->and($this->configWriter->snapshotExtensionConfig($extension, $this->domain))->toBe($oldXml)
            ->and($this->configWriter->hasPendingExtensionOperation())->toBeFalse();
    } finally {
        $input->write("\n");
        $input->close();
        $holder->wait();
    }

    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(true);
    $this->postJson($this->endpoint, ['enabled' => false])->assertOk()->assertJson(['enabled' => false]);
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBeNull();
});

it('restores the original directory entry when disable reload fails', function () {
    $oldXml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(false, true);

    $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])->assertStatus(503);
    expect($this->extension->fresh()->enabled)->toBeTrue();
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($oldXml);
});

it('rolls back failed activation and rejects credential edits on a disabled extension', function () {
    $this->extension->update(['enabled' => false]);
    $this->configWriter->deleteExtensionConfig($this->extension, $this->domain);
    $oldHash = $this->extension->sip_password;
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(false, true);

    $this->actingAs($this->admin)->patchJson('/pbx/extensions/' . $this->extension->id, [
        'sip_password' => 'synthetic-new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('sip_password');

    $this->postJson($this->endpoint, ['enabled' => true, 'sip_password' => 'synthetic-new-password'])
        ->assertStatus(503);
    expect($this->extension->fresh()->enabled)->toBeFalse();
    expect($this->extension->fresh()->sip_password)->toBe($oldHash);
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBeNull();
});

it('requires mobile admin ability and denies another tenant extension', function () {
    $other = Tenant::factory()->create();
    $foreign = Extension::factory()->create(['tenant_id' => $other->id]);
    $endpoint = '/api/mobile/v1/extensions/';
    $readToken = $this->admin->createToken('read-test', ['mobile'])->plainTextToken;
    $adminToken = $this->admin->createToken('admin-test', ['mobile', 'mobile.admin'])->plainTextToken;

    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(true);
    $this->withToken($readToken)->postJson($endpoint . $this->extension->id . '/enabled', ['enabled' => false])
        ->assertForbidden();
    auth()->forgetGuards();
    $this->withToken($adminToken)->postJson($endpoint . $foreign->id . '/enabled', ['enabled' => false])
        ->assertNotFound();
    auth()->forgetGuards();
    $this->withToken($adminToken)->postJson($endpoint . $this->extension->id . '/enabled', ['enabled' => false])
        ->assertOk()->assertJson(['enabled' => false]);
    expect($this->extension->fresh()->enabled)->toBeFalse();
});

it('restores the credential and keeps an enabled extension if registration revocation fails', function () {
    $xml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(false);

    $this->actingAs($this->admin)->patchJson('/pbx/extensions/' . $this->extension->id, [
        'sip_password' => 'synthetic-rotation-password',
    ])->assertStatus(503);

    expect($this->extension->fresh()->sip_password)->toBe(hash('sha256', 'synthetic-old-password'));
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($xml);
});

it('uses current persisted state when a stale request tries to rotate a disabled extension', function () {
    $this->actingAs($this->admin);
    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(true);
    $service = app(ExtensionService::class);

    $service->setEnabled($this->extension, false);
    expect($this->extension->enabled)->toBeTrue();

    expect(fn () => $service->update($this->extension, ['sip_password' => 'synthetic-stale-password']))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect($this->extension->fresh()->enabled)->toBeFalse();
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBeNull();
});

it('persists escaped XML, restricts its mode, and withholds credentials from Inertia responses', function () {
    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $password = '  example & < > " \' password  ';
    $number = '6002';

    $this->actingAs($this->admin)->post('/pbx/extensions', [
        'number' => $number, 'sip_password' => $password, 'description' => 'Sales "Support"',
    ])->assertRedirect('/pbx/extensions');

    $extension = Extension::where('number', $number)->firstOrFail();
    $path = "{$this->confDir}/directory/{$this->domain}/{$number}.xml";
    expect(fileperms($path) & 0777)->toBe(0640);
    expect(fileperms("{$this->confDir}/directory/.nexvary-extension.lock") & 0777)->toBe(0660);
    $xml = simplexml_load_file($path);
    expect((string) $xml->xpath('//param[@name="password"]')[0]['value'])->toBe($password);
    expect((string) $xml->xpath('//variable[@name="effective_caller_id_name"]')[0]['value'])->toBe('Sales "Support"');

    $this->get('/pbx/extensions/' . $extension->id . '/edit')->assertOk()
        ->assertInertia(fn ($page) => $page->component('PBX/Extensions/Form')
            ->missing('extension.sip_password')->missing('extension.voicemail_pin'));
});

it('rolls back failed creation and deletion through the normal extension routes', function () {
    $xml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->times(4)->andReturn(false, true, false, true);

    $this->actingAs($this->admin)->postJson('/pbx/extensions', ['number' => '6002'])->assertStatus(503);
    $this->assertDatabaseMissing('extensions', ['number' => '6002']);
    expect(File::exists("{$this->confDir}/directory/{$this->domain}/6002.xml"))->toBeFalse();

    $this->deleteJson('/pbx/extensions/' . $this->extension->id)->assertStatus(503);
    $this->assertDatabaseHas('extensions', ['id' => $this->extension->id]);
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($xml);
});

it('prevents invalid extension identifiers from entering configuration paths', function () {
    $this->actingAs($this->admin)->postJson('/pbx/extensions', ['number' => '../outside'])
        ->assertUnprocessable()->assertJsonValidationErrors('number');
});

it('reports mobile registrations only for the exact enabled tenant SIP account', function () {
    $token = $this->admin->createToken('read-status-test', ['mobile'])->plainTextToken;
    $this->fs->shouldReceive('getRegistrations')->times(3)->andReturn(
        [['reg_user' => '1001', 'realm' => 'other.test']],
        [['reg_user' => '1001', 'realm' => $this->domain]]
    );
    $this->fs->shouldReceive('hasSofiaContact')->twice()->with('1001', $this->domain)->andReturn(true, false);

    $this->withToken($token)->getJson('/api/mobile/v1/extensions')
        ->assertOk()->assertJsonPath('data.0.registered', false);
    $this->getJson('/api/mobile/v1/extensions')
        ->assertOk()->assertJsonPath('data.0.registered', true);
    $this->getJson('/api/mobile/v1/extensions')
        ->assertOk()->assertJsonPath('data.0.registered', false);
});

it('reports a revoked Sofia contact as unregistered even while the core snapshot is stale', function () {
    $this->fs->shouldReceive('connect')->once()->andReturn(true);
    $this->fs->shouldReceive('hasSofiaContact')->once()->with('1001', $this->domain)->andReturn(false);
    $this->fs->shouldNotReceive('getRegistrations');
    $this->fs->shouldReceive('disconnect')->once();

    $this->actingAs($this->admin)->getJson('/pbx/extensions/'.$this->extension->id.'/status')
        ->assertOk()->assertJson(['registered' => false, 'status' => 'not_registered']);
});

it('rolls back a new account when FreeSWITCH does not see it after reloading XML', function () {
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $this->fs->shouldReceive('extensionDirectoryContains')->once()->with('6002', $this->domain)->andReturn(false);

    $this->actingAs($this->admin)->postJson('/pbx/extensions', ['number' => '6002'])
        ->assertStatus(503);
    $this->assertDatabaseMissing('extensions', ['number' => '6002']);
    expect(File::exists("{$this->confDir}/directory/{$this->domain}/6002.xml"))->toBeFalse();
});

it('preserves the extension when another FreeSWITCH include still exposes it after removal', function () {
    $xml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $this->fs->shouldReceive('extensionDirectoryContains')->once()->with('1001', $this->domain)->andReturn(true);
    $this->fs->shouldNotReceive('revokeRegistrations');

    $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])->assertStatus(503);
    expect($this->extension->fresh()->enabled)->toBeTrue();
    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($xml);
});

it('rotates the credential of a legacy tenant entry with matching ownership evidence', function () {
    $path = "{$this->confDir}/directory/{$this->domain}/1001.xml";
    $legacy = preg_replace('/^<!-- NEXVARY extension ID: .* -->\R/m', '', File::get($path));
    File::put($path, $legacy);
    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(true);

    $this->actingAs($this->admin)->postJson($this->endpoint, [
        'enabled' => true,
        'sip_password' => 'synthetic-replacement-password',
    ])->assertOk();

    expect(File::get($path))->toContain('NEXVARY extension ID: ' . $this->extension->id);
});

it('refuses to remove an existing directory entry with conflicting ownership', function (string $conflict) {
    $path = "{$this->confDir}/directory/{$this->domain}/1001.xml";
    $xml = File::get($path);
    $conflictingXml = match ($conflict) {
        'record' => str_replace($this->extension->id, (string) Str::uuid(), $xml),
        'legacy credential' => str_replace(
            'synthetic-old-password',
            'synthetic-foreign-password',
            preg_replace('/^<!-- NEXVARY extension ID: .* -->\R/m', '', $xml)
        ),
    };
    File::put($path, $conflictingXml);
    $this->fs->shouldNotReceive('reloadDialplan');
    $this->fs->shouldNotReceive('revokeRegistrations');

    $this->actingAs($this->admin)->postJson($this->endpoint, ['enabled' => false])->assertConflict();

    expect($this->extension->fresh()->enabled)->toBeTrue();
    expect(File::get($path))->toBe($conflictingXml);
})->with(['record', 'legacy credential']);

it('creates tenant manifests on a managed volume and preserves existing operator XML', function () {
    $directoryPath = "{$this->confDir}/directory/{$this->domain}.xml";
    $dialplanPath = "{$this->confDir}/dialplan/{$this->domain}.xml";
    expect(File::exists($directoryPath))->toBeFalse();
    expect(File::exists($dialplanPath))->toBeFalse();

    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-old-password', $this->domain);

    $directory = simplexml_load_file($directoryPath);
    $dialplan = simplexml_load_file($dialplanPath);
    expect((string) $directory->domain['name'])->toBe($this->domain);
    expect((string) $directory->domain->users->{'X-PRE-PROCESS'}['data'])->toBe($this->domain . '/*.xml');
    expect((string) $dialplan->context['name'])->toBe($this->domain);
    expect((string) $dialplan->context->extension->condition->action['data'])->toBe('user/$1@' . $this->domain);

    $custom = "<include><!-- existing operator XML --></include>\n";
    File::put($dialplanPath, $custom);
    $this->configWriter->writeExtensionConfig($this->extension, 'synthetic-old-password', $this->domain);
    expect(File::get($dialplanPath))->toBe($custom);
});

it('restores the old XML from an interrupted operation that did not commit', function () {
    $snapshot = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->configWriter->recordExtensionOperation([
        'id' => (string) Str::uuid(),
        'extension_id' => $this->extension->id,
        'tenant_id' => $this->tenant->id,
        'number' => $this->extension->number,
        'domain' => $this->domain,
        'snapshot' => $snapshot,
        'previous_id' => null,
        'creating' => false,
        'deleting' => false,
        'present' => true,
        'revoke_on_rollback' => true,
    ]);
    $journal = "{$this->confDir}/directory/.nexvary-extension-operation";
    expect(File::get($journal))->not->toContain('synthetic-old-password');
    $this->configWriter->writeExtensionConfig($this->extension, 'uncommitted-synthetic-password', $this->domain);
    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);
    $this->fs->shouldReceive('revokeRegistrations')->once()->with('1001', $this->domain)->andReturn(true);

    $this->artisan('nexvary:pbx:recover-extension')->assertSuccessful();

    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))->toBe($snapshot);
    expect(File::exists($journal))->toBeFalse();
});

it('keeps the applied XML when a worker exited after the database committed', function () {
    $id = (string) Str::uuid();
    $snapshot = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    $this->configWriter->recordExtensionOperation([
        'id' => $id,
        'extension_id' => $this->extension->id,
        'tenant_id' => $this->tenant->id,
        'number' => $this->extension->number,
        'domain' => $this->domain,
        'snapshot' => $snapshot,
        'previous_id' => null,
        'creating' => false,
        'deleting' => false,
        'present' => true,
        'revoke_on_rollback' => true,
    ]);
    $this->configWriter->writeExtensionConfig($this->extension, 'committed-synthetic-password', $this->domain);
    $this->extension->forceFill(['pbx_operation_id' => $id])->save();
    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->artisan('nexvary:pbx:recover-extension')->assertSuccessful();

    expect($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain))
        ->toContain('committed-synthetic-password');
    expect($this->configWriter->hasPendingExtensionOperation())->toBeFalse();
});

it('reports matching shared files from a copy without exposing credentials or changing files', function () {
    $copy = $this->confDir . '-inventory';
    File::ensureDirectoryExists("$copy/default");
    $xml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);
    File::put("$copy/default/1001.xml", $xml);
    File::put("$copy/unknown.xml", '<include><user id="9999"/></include>');

    try {
        expect(\Illuminate\Support\Facades\Artisan::call('nexvary:pbx:inventory-legacy-extensions', ['directory' => $copy]))->toBe(0);
        $result = json_decode(\Illuminate\Support\Facades\Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        expect($result)->toBe([
            ['path' => 'default/1001.xml', 'status' => 'matched', 'extension_id' => $this->extension->id],
            ['path' => 'unknown.xml', 'status' => 'needs_review'],
        ]);
        expect(File::get("$copy/default/1001.xml"))->toBe($xml);
    } finally {
        File::deleteDirectory($copy);
    }
});

it('activates and clears DND without changing credentials or revoking registrations', function () {
    $this->fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $this->fs->shouldNotReceive('revokeRegistrations');
    $endpoint = "/pbx/extensions/{$this->extension->id}/dnd";

    $this->actingAs($this->admin)->postJson($endpoint, ['enabled' => true])->assertOk();
    $xml = simplexml_load_string($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain));
    expect((string) $xml->xpath('//param[@name="dial-string"]/@value')[0])->toBe('error/USER_BUSY')
        ->and((string) $xml->xpath('//param[@name="password"]/@value')[0])->toBe('synthetic-old-password')
        ->and($this->extension->fresh()->dnd_enabled)->toBeTrue();

    $this->postJson($endpoint, [])->assertUnprocessable()->assertJsonValidationErrors('enabled');
    $this->postJson($endpoint, ['enabled' => false])->assertOk();
    $xml = simplexml_load_string($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain));
    expect($xml->xpath('//param[@name="dial-string"]'))->toBe([])
        ->and((string) $xml->xpath('//param[@name="password"]/@value')[0])->toBe('synthetic-old-password')
        ->and($this->extension->fresh()->dnd_enabled)->toBeFalse();
});

it('recompiles existing Follow Me rules with bounded legs and preserves DND and forward-all precedence', function () {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->actingAs($this->admin);
    $this->fs->shouldReceive('reloadDialplan')->times(5)->andReturn(true);
    foreach (['1002', '1003'] as $number) {
        Extension::factory()->create(['number' => $number, 'tenant_id' => $this->tenant->id, 'enabled' => true]);
    }
    $this->extension->update(['follow_me_destinations' => ['1002', '1003'], 'call_timeout' => 10]);
    $routing = app(ExtensionService::class);
    $dialString = function (): string {
        $xml = simplexml_load_string($this->configWriter->snapshotExtensionConfig($this->extension, $this->domain));
        return (string) ($xml->xpath('/include/user/params/param[@name="dial-string"]/@value')[0] ?? '');
    };

    $routing->setForward($this->extension, null, ['1002', '1003']);
    expect($dialString())->toBe('{originate_continue_on_timeout=true,ignore_early_media=true}'
        ."[leg_timeout=10]user/1002@{$this->domain}|[leg_timeout=10]user/1003@{$this->domain}");

    $routing->update($this->extension, ['call_timeout' => 20]);
    expect($dialString())->toContain("[leg_timeout=20]user/1002@{$this->domain}|[leg_timeout=20]user/1003@{$this->domain}");

    $routing->setForward($this->extension, '1003');
    expect($dialString())->toBe("user/1003@{$this->domain}");

    $routing->setDnd($this->extension, true);
    expect($dialString())->toBe('error/USER_BUSY');

    $routing->setDnd($this->extension, false);
    expect($dialString())->toBe("user/1003@{$this->domain}");
});

it('preserves legacy extension identity and routing through the billing-column migration', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The supported PostgreSQL migration is exercised in the PostgreSQL suite.');
    }

    $second = Tenant::factory()->create();
    $migration = require database_path('migrations/2026_12_01_192000_assign_billing_accounts_to_extensions.php');
    $migration->down();
    $legacy = Extension::factory()->create([
        'tenant_id' => $second->id,
        'number' => $this->extension->number,
        'forward_enabled' => true,
        'forward_destination' => '1999',
        'dnd_enabled' => true,
        'enabled' => false,
    ]);
    $snapshot = fn () => DB::table('extensions')->whereIn('tenant_id', [$this->tenant->id, $second->id])
        ->orderBy('id')->get(['id', 'tenant_id', 'number', 'forward_enabled', 'forward_destination', 'dnd_enabled', 'enabled'])
        ->map(fn ($row) => (array) $row)->all();
    $legacyRows = $snapshot();

    $migration->up();
    expect($snapshot())->toBe($legacyRows)
        ->and(DB::table('extensions')->whereIn('id', [$this->extension->id, $legacy->id])->whereNull('billing_account_id')->count())->toBe(2);

    $this->actingAs($this->admin)->get('/pbx/extensions')
        ->assertInertia(fn ($page) => $page->component('PBX/Extensions/Index')
            ->has('extensions.data', 1)->where('extensions.data.0.id', $this->extension->id));

    $migration->down();
    expect($snapshot())->toBe($legacyRows);
    $migration->up();
});

it('leaves extension state and switch configuration untouched when administration is denied', function (
    string $method, string $surface, string $action, array $payload,
) {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $owner = User::factory()->create(['tenant_id' => $this->tenant->id, 'mfa_enabled' => true]);
    $owner->assignRole(Role::findOrCreate('admin', 'web'));
    $member = User::factory()->create(['tenant_id' => $this->tenant->id, 'mfa_enabled' => true]);
    $foreignTenant = Tenant::factory()->create();
    $foreign = User::factory()->create(['tenant_id' => $foreignTenant->id, 'mfa_enabled' => true]);
    $foreign->assignRole(Role::findOrCreate('admin', 'web'));
    $prefix = $surface === 'mobile' ? '/api/mobile/v1/extensions' : '/pbx/extensions';
    $url = $prefix.'/'.$this->extension->id.$action;
    $snapshot = DB::table('extensions')->where('id', $this->extension->id)->first();
    $xml = $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain);

    // The controller may resolve the service but no denied request may invoke it.
    $this->app->instance(ExtensionService::class, Mockery::mock(ExtensionService::class));
    if ($surface === 'mobile') {
        $grant = ['mobile', 'mobile.extensions.manage'];
        $this->withToken($member->createToken('member-fixture', $grant)->plainTextToken)
            ->json($method, $url, $payload)->assertUnauthorized();
        auth()->forgetGuards();
        $this->withToken($owner->createToken('unrelated-fixture', ['mobile', 'mobile.trunks.manage'])->plainTextToken)
            ->json($method, $url, $payload)->assertForbidden();
        auth()->forgetGuards();
        $this->withToken($foreign->createToken('foreign-fixture', $grant)->plainTextToken)
            ->json($method, $url, $payload)->assertNotFound();
    } else {
        $this->actingAs($member)->json($method, $url, $payload)->assertForbidden();
        $this->actingAs($foreign)->json($method, $url, $payload)->assertNotFound();
    }

    $this->assertTrue($snapshot == DB::table('extensions')->where('id', $this->extension->id)->first());
    $this->assertTrue($xml === $this->configWriter->snapshotExtensionConfig($this->extension, $this->domain));
})->with([
    'web edit' => ['PATCH', 'web', '', ['description' => 'Synthetic edited extension']],
    'web remove' => ['DELETE', 'web', '', []],
    'web enablement' => ['POST', 'web', '/enabled', ['enabled' => false]],
    'web do not disturb' => ['POST', 'web', '/dnd', ['enabled' => true]],
    'web forwarding' => ['POST', 'web', '/forward', ['enabled' => true, 'number' => '1102']],
    'web registration status' => ['GET', 'web', '/status', []],
    'mobile enablement' => ['POST', 'mobile', '/enabled', ['enabled' => false]],
    'mobile forwarding' => ['POST', 'mobile', '/forward', ['enabled' => true, 'number' => '1102']],
]);

it('publishes owner-created extensions only in the selected organization', function () {
    $other = Tenant::factory()->create();
    $foreign = Extension::factory()->create(['tenant_id' => $other->id, 'number' => '4098']);
    $owner = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $this->fs->shouldReceive('reloadDialplan')->once()->andReturn(true);

    $this->actingAs($owner)->getJson(route('pbx.extensions.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $this->tenant->id]);
    $this->get(route('pbx.extensions.index'))->assertInertia(fn ($page) => $page
        ->has('extensions.data', 1)->where('extensions.data.0.id', $this->extension->id));
    $this->getJson(route('pbx.extensions.status', $foreign))->assertNotFound();
    $this->postJson(route('pbx.extensions.enabled', $foreign), ['enabled' => false])->assertNotFound();
    $this->deleteJson(route('pbx.extensions.destroy', $foreign))->assertNotFound();
    $this->post(route('pbx.extensions.store'), ['number' => '4098'])->assertRedirect();

    $created = Extension::forTenant($this->tenant->id)->where('number', '4098')->sole();
    expect($this->configWriter->snapshotExtensionConfig($created, $this->domain))->not->toBeNull()
        ->and($this->configWriter->snapshotExtensionConfig($foreign, $other->sipDomain()))->toBeNull();
});

it('provisions an eight digit private mailbox PIN only on creation', function () {
    config(['nexvary.freeswitch.manage_tenant_xml' => true]);
    $this->actingAs($this->admin);
    $this->fs->shouldReceive('reloadDialplan')->andReturn(true);
    $service = app(\App\Services\PBX\ExtensionService::class);
    $extension = $service->create(['number' => '6124'], $this->tenant->id);
    $pin = (string) $extension->voicemail_pin;
    expect($pin)->toMatch('/^[1-9][0-9]{7}$/D');
    expect($extension->toArray())->not->toHaveKey('voicemail_pin');
    $service->update($extension, ['description' => 'Mailbox']);
    expect((string) $extension->fresh()->voicemail_pin)->toBe($pin);
    $xml = $this->configWriter->snapshotExtensionConfig($extension, $this->domain);
    expect(str_contains($xml, 'name="vm-password" value="'.$pin.'"'))->toBeTrue();
});

it('rotates only the owned native mailbox after step-up and restores XML on failure', function (bool $reload) {
    config(['nexvary.freeswitch.manage_tenant_xml' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $otp = new \PragmaRX\Google2FA\Google2FA();
    $secret = $otp->generateSecretKey();
    $this->admin->forceFill(['password' => bcrypt('synthetic-password'), 'mfa_enabled' => true,
        'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret)])->save();
    $ext = $this->extension;
    $ext->update(['voicemail_enabled' => true, 'voicemail_pin' => 1234]);
    $this->configWriter->writeExtensionConfig($ext, 'synthetic-old-password', $this->domain);
    $before = $this->configWriter->snapshotExtensionConfig($ext, $this->domain);
    $url = route('pbx.voicemail.pin', $ext->id);
    $auth = ['current_password' => 'synthetic-password', 'code' => $otp->getCurrentOtp($secret)];
    $this->actingAs($this->admin)->postJson($url, $auth)->assertForbidden();
    $ext->update(['user_id' => $this->admin->id]);
    $this->postJson($url, ['code' => 'bad'] + $auth)->assertUnprocessable();
    $this->fs->shouldReceive('reloadDialplan')->andReturn($reload, true);
    $result = $this->postJson($url, $auth);
    $after = $this->configWriter->snapshotExtensionConfig($ext, $this->domain);
    if ($reload) {
        $result->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $pin = $result->json('pin');
        expect($ext->fresh()->getRawOriginal('voicemail_pin'))->toBeNull()
            ->and($ext->fresh()->toArray())->not->toHaveKey('mailbox_secret');
        $this->assertDatabaseHas('audit_logs', ['action' => 'mailbox.pin.rotated', 'user_id' => $ext->user_id]);
        expect($pin)->toMatch('/^[1-9][0-9]{7}$/D')->toBe((string) $ext->fresh()->voicemail_pin);
        expect(str_contains($after, 'name="vm-password" value="'.$pin.'"'))->toBeTrue();
    } else {
        $result->assertStatus(503)->assertJsonMissingPath('pin');
        expect((int) $ext->fresh()->voicemail_pin)->toBe(1234);
        expect($after === $before)->toBeTrue();
    }
    expect(str_contains($after, 'name="password" value="synthetic-old-password"'))->toBeTrue();
    expect($ext->fresh()->sip_password === $ext->sip_password)->toBeTrue();
})->with([true, false]);
