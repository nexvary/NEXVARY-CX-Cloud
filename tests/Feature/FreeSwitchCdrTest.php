<?php

use App\Models\CallRecord;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\Trunk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

function cdrPost(string $xml, ?string $authorization = null, bool $encoded = false)
{
    $headers = ['CONTENT_TYPE' => $encoded ? 'application/x-www-form-urlencoded' : 'text/xml'];
    if ($authorization !== null) {
        $headers['HTTP_AUTHORIZATION'] = $authorization;
    }

    return test()->call('POST', route('webhooks.freeswitch.cdr'), $encoded ? ['cdr' => $xml] : [],
        [], [], $headers, $encoded ? http_build_query(['cdr' => $xml]) : $xml);
}

it('requires configured Basic authentication before parsing CDRs', function () {
    $credentials = 'Basic '.base64_encode('nexvary:local-test-cdr');
    config(['nexvary.freeswitch.cdr_secret' => null]);
    cdrPost('<cdr/>', $credentials)->assertServiceUnavailable();
    config(['nexvary.freeswitch.cdr_secret' => 'local-test-cdr']);
    cdrPost('<cdr/>')->assertUnauthorized();
    cdrPost('<cdr/>', 'Basic invalid')->assertUnauthorized();
    cdrPost('<cdr/>', 'Basic '.base64_encode('other:local-test-cdr'))->assertUnauthorized();
    cdrPost('<cdr/>', $credentials)->assertBadRequest();
});

it('stores a scoped CDR once and accepts raw XML and encoded retries', function () {
    config(['nexvary.freeswitch.cdr_secret' => 'local-test-cdr']);
    $credentials = 'Basic '.base64_encode('nexvary:local-test-cdr');
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $domain = Domain::create(['tenant_id' => $tenant->id, 'name' => 'cdr-a.pbx.test', 'type' => 'sip', 'enabled' => true]);
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1001']);
    Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '1001']);
    $foreignTrunk = Trunk::create(['tenant_id' => $foreign->id, 'name' => 'Foreign lab trunk', 'sip_host' => 'registrar.example.test']);
    $uuid = (string) Str::uuid();

    $xml = <<<XML
    <cdr>
      <variables>
        <uuid>{$uuid}</uuid><direction>outbound</direction><domain_name>{$domain->name}</domain_name>
        <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944959</end_epoch>
        <duration>7</duration><billsec>7</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
        <nexvary_gateway_id>{$foreignTrunk->id}</nexvary_gateway_id>
      </variables>
      <callflow><caller_profile><caller_id_name>Reception</caller_id_name><caller_id_number>1001</caller_id_number>
        <destination_number>1002</destination_number></caller_profile></callflow>
    </cdr>
    XML;
    cdrPost(str_replace('</variables>', "<nexvary_tenant_id>{$foreign->id}</nexvary_tenant_id></variables>", $xml), $credentials)
        ->assertUnprocessable();
    cdrPost(str_replace($domain->name, 'unknown.pbx.test', $xml), $credentials)->assertUnprocessable();
    foreach (['', '<answer_epoch>0</answer_epoch>', '<answer_epoch>1795944958</answer_epoch>',
        '<answer_epoch>1795944952</answer_epoch><answer_epoch>0</answer_epoch>'] as $invalid) {
        cdrPost(str_replace('<answer_epoch>1795944952</answer_epoch>', $invalid, $xml), $credentials)->assertUnprocessable();
    }
    expect(CallRecord::forTenant($tenant->id)->exists())->toBeFalse();
    cdrPost($xml, $credentials)->assertOk();
    cdrPost($xml, $credentials, encoded: true)->assertOk();
    $record = CallRecord::forTenant($tenant->id)->sole();
    expect($record->uuid)->toBe($uuid)->and($record->extension_id)->toBe($extension->id)
        ->and($record->trunk_id)->toBeNull()->and($record->billable_seconds)->toBe(7)
        ->and($record->destination_number)->toBe('1002');
    expect(CallRecord::forTenant($foreign->id)->exists())->toBeFalse();
});

it('prunes only expired unencumbered records for the selected tenant after explicit application', function () {
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $makeRecord = fn ($tenantId, array $overrides = []) => CallRecord::create($overrides + [
        'tenant_id' => $tenantId, 'uuid' => (string) Str::uuid(), 'direction' => 'outbound',
        'caller_id_number' => '1001', 'destination_number' => '1002',
        'started_at' => now()->subDays(45), 'ended_at' => now()->subDays(45),
    ]);
    $expired = $makeRecord($tenant->id);
    $recording = $makeRecord($tenant->id, ['recording_path' => '/recordings/synthetic.wav']);
    $billed = $makeRecord($tenant->id, ['billing_account_id' => (string) Str::uuid()]);
    $active = $makeRecord($tenant->id, ['ended_at' => null]);
    $recent = $makeRecord($tenant->id, ['started_at' => now(), 'ended_at' => now()]);
    $other = $makeRecord($foreign->id);

    $args = ['tenant' => $tenant->id, '--days' => '30'];
    $this->artisan('nexvary:pbx:prune-cdr', $args)->expectsOutput('1 call records qualify for retention cleanup.')->assertSuccessful();
    expect($expired->fresh())->not->toBeNull();
    $this->artisan('nexvary:pbx:prune-cdr', $args + ['--apply' => true])->expectsOutput('Pruned 1 expired call records.')->assertSuccessful();
    expect($expired->fresh())->toBeNull();
    foreach ([$recording, $billed, $active, $recent, $other] as $protected) {
        expect($protected->fresh())->not->toBeNull();
    }
});

it('renders a protected native CDR configuration with explicit TLS verification', function () {
    $root = sys_get_temp_dir().'/nexvary-cdr-'.Str::uuid();
    $fs = Illuminate\Support\Facades\File::class;
    $fs::ensureDirectoryExists($root, 0700);
    $ca = "$root/fixture-ca.pem";
    file_put_contents($ca, 'fixture path for configuration rendering');
    $path = "$root/autoload_configs/xml_cdr.conf.xml";

    config([
        'app.url' => 'https://native.pbx.test',
        'nexvary.freeswitch.cdr_secret' => 'synthetic-configuration-test',
        'nexvary.freeswitch.conf_dir' => $root,
    ]);

    try {
        $this->artisan('nexvary:pbx:write-cdr-config', [
            '--ca-file' => $ca,
            '--error-directory' => "$root/spool",
        ])->doesntExpectOutput('synthetic-configuration-test')->assertSuccessful();

        $settings = [];
        foreach (simplexml_load_file($path)->settings->param as $parameter) {
            $settings[(string) $parameter['name']] = (string) $parameter['value'];
        }
        expect(fileperms($path) & 0777)->toBe(0640)
            ->and($settings['url'])->toBe('https://native.pbx.test/webhooks/freeswitch/cdr')
            ->and($settings['ssl-cacert-file'])->toBe($ca)
            ->and($settings['enable-cacert-check'])->toBe('true')
            ->and($settings['enable-ssl-verifyhost'])->toBe('true')
            ->and($settings['err-log-dir'])->toBe("$root/spool")
            ->and($settings['cred'])->toBe('nexvary:synthetic-configuration-test');

        $original = file_get_contents($path);
        config(['app.url' => 'http://native.pbx.test']);
        expect(fn () => app(App\Services\PBX\FusionPbxConfigService::class)->writeCdrConfig(config('app.url'), 'fixture'))
            ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
        expect(file_get_contents($path))->toBe($original);
    } finally {
        $fs::deleteDirectory($root);
    }
});

it('serves WAV media only to the owning tenant administrator and rejects a linked file', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $ownAdmin = App\Models\User::factory()->create(['tenant_id' => $tenant->id]);
    $otherAdmin = App\Models\User::factory()->create(['tenant_id' => $foreign->id]);
    $staff = App\Models\User::factory()->create(['tenant_id' => $tenant->id]);
    $role = Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
    $ownAdmin->assignRole($role);
    $otherAdmin->assignRole($role);
    $uuid = (string) Str::uuid();
    $root = sys_get_temp_dir().'/nexvary-recordings-'.Str::uuid();
    $path = "{$root}/{$tenant->id}/{$uuid}.wav";
    $files = Illuminate\Support\Facades\File::class;
    $files::ensureDirectoryExists(dirname($path), 0700);
    file_put_contents($path, 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1));
    config(['nexvary.freeswitch.recordings_dir' => $root]);
    $record = CallRecord::create([
        'tenant_id' => $tenant->id, 'uuid' => $uuid, 'recording_path' => $path, 'direction' => 'outbound',
        'caller_id_number' => '1001', 'destination_number' => '1002', 'started_at' => now(), 'ended_at' => now(),
    ]);
    $url = route('call_center.recordings.media', $record->id);

    try {
        $this->actingAs($staff)->get($url)->assertForbidden();
        $this->actingAs($otherAdmin)->get($url)->assertNotFound();
        $this->actingAs($ownAdmin)->get($url)->assertOk()
            ->assertHeader('Content-Type', 'audio/wav')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url.'?download=1')->assertDownload("{$uuid}.wav");
        expect($record->toArray())->not->toHaveKey('recording_path');

        $elsewhere = "{$root}/outside.wav";
        rename($path, $elsewhere);
        symlink($elsewhere, $path);
        $this->get($url)->assertNotFound();
        unlink($path);

        file_put_contents($path, 'mislabelled');
        $this->get($url)->assertNotFound();
    } finally {
        $files::deleteDirectory($root);
    }
});

it('assigns future outbound CDRs to the extension account without moving posted calls', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.cdr_secret' => $secret = Str::random(28)]);
    $credentials = 'Basic '.base64_encode('nexvary:'.$secret);
    $tenant = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $actor = \App\Models\User::factory()->create(['tenant_id' => $tenant->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $domain = Domain::create(['tenant_id' => $tenant->id, 'name' => 'assigned-cdr.example.test', 'type' => 'sip', 'enabled' => true]);
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1001', 'enabled' => true]);
    $external = Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '1001', 'enabled' => true]);
    $rate = \App\Models\RateTable::create(['name' => 'Synthetic assignment', 'currency' => 'USD']);
    \Illuminate\Support\Facades\DB::table('rates')->insert([
        'id' => (string) Str::uuid(), 'rate_table_id' => $rate->id, 'prefix' => '1202', 'rate_per_minute' => '0.060000',
    ]);
    $accounts = collect(['First account', 'Second account'])->map(fn ($name) => \App\Models\BillingAccount::create([
        'tenant_id' => $tenant->id, 'name' => $name, 'currency' => 'USD', 'rate_table_id' => $rate->id, 'enabled' => true,
    ]));
    $this->actingAs($actor)->patch(route('billing.accounts.extensions', $accounts[0]), [
        'extension_id' => $external->id, 'assigned' => true,
    ])->assertSessionHasErrors('extension_id');
    $this->patch(route('billing.accounts.extensions', $accounts[0]), [
        'extension_id' => $extension->id, 'assigned' => true,
    ])->assertRedirect();
    expect($extension->refresh()->billing_account_id)->toBe($accounts[0]->id);
    $this->get(route('billing.accounts.show', $accounts[0]))->assertInertia(fn ($page) => $page
        ->has('assigned_extensions', 1)->where('assigned_extensions.0.id', $extension->id)->has('extensions', 1));

    $build = fn ($uuid) => <<<XML
    <cdr><variables>
      <uuid>{$uuid}</uuid><direction>outbound</direction><domain_name>{$domain->name}</domain_name>
      <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944958</end_epoch>
      <duration>6</duration><billsec>6</billsec>
    </variables><callflow><caller_profile><caller_id_number>1001</caller_id_number>
      <destination_number>+12025550100</destination_number></caller_profile></callflow></cdr>
    XML;
    $old = (string) Str::uuid();
    cdrPost($build($old), $credentials)->assertOk();
    expect(CallRecord::forTenant($tenant->id)->where('uuid', $old)->sole()->billing_account_id)->toBe($accounts[0]->id);
    expect(app(\App\Services\Billing\RatingEngine::class)->rateUnratedCalls($accounts[0]))->toBe(1);

    $this->patch(route('billing.accounts.extensions', $accounts[1]), [
        'extension_id' => $extension->id, 'assigned' => true,
    ])->assertRedirect();
    cdrPost($build($old), $credentials)->assertOk();
    expect(CallRecord::forTenant($tenant->id)->where('uuid', $old)->sole()->billing_account_id)->toBe($accounts[0]->id);
    $next = (string) Str::uuid();
    cdrPost($build($next), $credentials)->assertOk();
    expect(CallRecord::forTenant($tenant->id)->where('uuid', $next)->sole()->billing_account_id)->toBe($accounts[1]->id);

    $this->patch(route('billing.accounts.extensions', $accounts[1]), [
        'extension_id' => $extension->id, 'assigned' => false,
    ])->assertRedirect();
    expect($extension->refresh()->billing_account_id)->toBeNull();
});

it('attributes a managed outbound CDR against its authenticated extension and preserves the presented number', function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.cdr_secret' => $secret = Str::random(28)]);
    $tenant = Tenant::factory()->create();
    $domain = Domain::create(['tenant_id' => $tenant->id, 'name' => 'managed-cdr.pbx.test', 'type' => 'sip', 'enabled' => true]);
    $account = \App\Models\BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Authenticated account', 'currency' => 'USD']);
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1001', 'billing_account_id' => $account->id]);
    $uuid = Str::uuid();
    $xml = <<<XML
    <cdr><variables>
      <uuid>{$uuid}</uuid><direction>inbound</direction><nexvary_managed_outbound>true</nexvary_managed_outbound>
      <domain_name>{$domain->name}</domain_name><sip_auth_realm>{$domain->name}</sip_auth_realm><sip_auth_username>1001</sip_auth_username>
      <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944958</end_epoch>
      <duration>6</duration><billsec>6</billsec>
    </variables><callflow><caller_profile><caller_id_number>+12025550123</caller_id_number>
      <destination_number>+12025550100</destination_number></caller_profile></callflow></cdr>
    XML;
    cdrPost($xml, 'Basic '.base64_encode('nexvary:'.$secret))->assertOk();
    $record = CallRecord::forTenant($tenant->id)->sole();
    expect($record->direction)->toBe('outbound')->and($record->billing_account_id)->toBe($account->id)
        ->and($record->extension_id)->toBe($extension->id)->and($record->caller_id_number)->toBe('+12025550123');
});

it('records authenticated delivery outcomes and attributes a plain gateway call to its authenticated extension', function () {
    config(['nexvary.freeswitch.cdr_secret' => 'local-test-cdr']);
    $monitor = $this->mock(\App\Services\PBX\PbxServiceMonitor::class);
    $monitor->shouldReceive('recordCdrDelivery')->once()->with(false)->ordered();
    $monitor->shouldReceive('recordCdrDelivery')->once()->with(true)->ordered();

    $tenant = Tenant::factory()->create();
    $trunk = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Trunk', 'sip_host' => 'registrar.example.test']);
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '1001']);
    $domain = 'plain-cdr.pbx.test';
    Domain::create(['tenant_id' => $tenant->id, 'name' => $domain, 'type' => 'sip', 'enabled' => true]);
    $uuid = (string) Str::uuid();
    $credentials = 'Basic '.base64_encode('nexvary:local-test-cdr');
    $xml = <<<XML
    <cdr><call-stats><audio><inbound><media_packet_count>351</media_packet_count><mos>4.210</mos></inbound></audio></call-stats><variables>
      <uuid>{$uuid}</uuid><direction>inbound</direction><domain_name>{$domain}</domain_name>
      <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944959</end_epoch>
      <duration>7</duration><billsec>7</billsec><nexvary_gateway_id>{$trunk->id}</nexvary_gateway_id>
      <sip_auth_realm>{$domain}</sip_auth_realm><sip_auth_username>1001</sip_auth_username>
      <caller_id_number>15550100</caller_id_number><destination_number>15550101</destination_number>
    </variables></cdr>
    XML;

    cdrPost($xml)->assertUnauthorized();
    cdrPost('<cdr/>', $credentials)->assertBadRequest();
    cdrPost($xml, $credentials)->assertOk();
    $record = CallRecord::forTenant($tenant->id)->sole();
    expect($record->direction)->toBe('outbound')
        ->and($record->trunk_id)->toBe($trunk->id)
        ->and($record->extension_id)->toBe($extension->id)
        ->and($record->caller_id_number)->toBe('15550100')
        ->and((int) $record->caller_leg_media_packets)->toBe(351)
        ->and((float) $record->caller_leg_mos)->toBe(4.21);
});

it('accepts one visible key nine request on a signed inbound member CDR and never redials', function () {
    config(['nexvary.freeswitch.cdr_secret' => 'local-test-cdr']);
    $tenant = Tenant::factory()->create();
    $domain = Domain::create(['tenant_id' => $tenant->id, 'name' => 'callback.pbx.test', 'type' => 'sip', 'enabled' => true]);
    $prompt = (string) Str::uuid();
    $queue = \App\Models\CallQueue::create(['tenant_id' => $tenant->id, 'name' => 'Callback', 'enabled' => true,
        'strategy' => 'managed-round-robin', 'welcome_sound' => $prompt, 'extension' => '7801']);
    $tenant->update(['settings' => ['queue_callback_prompts' => [$queue->id => $prompt]]]);
    $post = function ($uuid, $extra = '', $key = '9') use ($queue, $domain, $prompt) {
        $xml = <<<XML
        <cdr><variables><uuid>{$uuid}</uuid><direction>inbound</direction><domain_name>{$domain->name}</domain_name>
        <start_epoch>1795944952</start_epoch><end_epoch>1795944959</end_epoch><duration>7</duration><billsec>0</billsec>
        <caller_id_number>12025550111</caller_id_number><destination_number>7801</destination_number>
        <nexvary_inbound_did>7000</nexvary_inbound_did><cc_side>member</cc_side>
        <cc_queue>nexvary-q-{$queue->id}@{$domain->name}</cc_queue><cc_queue_joined_epoch>1795944953</cc_queue_joined_epoch>
        <cc_cancel_reason>EXIT_WITH_KEY</cc_cancel_reason><cc_exit_key>{$key}</cc_exit_key>
        <nexvary_callback_prompt>{$prompt}</nexvary_callback_prompt>{$extra}</variables></cdr>
        XML;
        cdrPost($xml, 'Basic '.base64_encode('nexvary:local-test-cdr'))->assertOk();
    };
    $post(Str::uuid(), '<privacy_hide_number>true</privacy_hide_number>');
    $private = (string) Str::uuid();
    $post($private, '<sip_privacy>none</sip_privacy><sip_privacy>id</sip_privacy>');
    expect(CallRecord::forTenant($tenant->id)->where('uuid', $private)->firstOrFail()->phone_private)->toBeTrue();
    $post(Str::uuid(), '<cc_exit_key>8</cc_exit_key>');
    $post(Str::uuid(), '<cc_agent_bridged>true</cc_agent_bridged>');
    $post(Str::uuid(), '', '8');
    $this->assertDatabaseCount('queue_callbacks', 0);
    $id = Str::uuid();
    $post($id);
    $post(Str::uuid());
    $this->assertDatabaseCount('queue_callbacks', 1);
    $this->assertDatabaseHas('queue_callbacks', ['tenant_id' => $tenant->id, 'queue_id' => $queue->id, 'destination' => '12025550111']);
    \Illuminate\Support\Facades\DB::table('queue_callbacks')->update(['completed_at' => now()]);
    $post($id);
    $tenant->update(['settings' => []]);
    $post(Str::uuid());
    $this->assertDatabaseCount('queue_callbacks', 1);
});

it('rates only time after a managed voice bridge, preserving short answered calls', function () {
    config(['nexvary.freeswitch.cdr_secret' => 'local-test-cdr']);
    $tenant = Tenant::factory()->create();
    $uuid = (string) Str::uuid();
    $xml = <<<XML
    <cdr><variables><uuid>{$uuid}</uuid><nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id>
    <nexvary_managed_outbound>true</nexvary_managed_outbound>
    <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch>
    <bridge_epoch>1795944958</bridge_epoch><end_epoch>1795944959</end_epoch>
    <duration>7</duration><billsec>7</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
    </variables></cdr>
    XML;
    $credentials = 'Basic '.base64_encode('nexvary:local-test-cdr');
    cdrPost(str_replace('1795944958', '1795944960', $xml), $credentials)->assertUnprocessable();
    cdrPost($xml, $credentials)->assertOk();
    $call = CallRecord::forTenant($tenant->id)->sole();
    expect($call->billable_seconds)->toBe(1)->and($call->answered_at->timestamp)->toBe(1795944958);
});

it('does not charge an answered caller on legacy gateway setup failure', function (string $cause, int $seconds) {
    config(['nexvary.freeswitch.cdr_secret' => 'local-test-cdr']);
    $tenant = Tenant::factory()->create();
    $uuid = (string) Str::uuid();
    $xml = <<<XML
    <cdr><variables><uuid>{$uuid}</uuid><nexvary_tenant_id>{$tenant->id}</nexvary_tenant_id>
    <nexvary_managed_outbound>true</nexvary_managed_outbound>
    <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch>
    <end_epoch>1795944959</end_epoch><duration>7</duration><billsec>7</billsec>
    <hangup_cause>{$cause}</hangup_cause></variables></cdr>
    XML;
    cdrPost($xml, 'Basic '.base64_encode('nexvary:local-test-cdr'))->assertOk();
    $call = CallRecord::forTenant($tenant->id)->sole();
    expect($call->billable_seconds)->toBe($seconds)
        ->and($call->answered_at === null)->toBe($seconds === 0);
})->with([
    ['RECOVERY_ON_TIMER_EXPIRE', 0], ['USER_BUSY', 0], ['CALL_REJECTED', 0],
    ['NETWORK_OUT_OF_ORDER', 0],
    ['NORMAL_TEMPORARY_FAILURE', 0],
    ['INVALID_NUMBER_FORMAT', 0],
    ['INCOMPATIBLE_DESTINATION', 0],
    ['GATEWAY_DOWN', 0],
    ['INVALID_GATEWAY', 0],
    ['DESTINATION_OUT_OF_ORDER', 0],
    ['NO_ROUTE_DESTINATION', 0],
    ['NORMAL_CIRCUIT_CONGESTION', 0],
    ['SWITCH_CONGESTION', 0],
    ['FACILITY_REJECTED', 0],
    ['NO_ANSWER', 0],
    ['USER_NOT_REGISTERED', 0],
    ['SUBSCRIBER_ABSENT', 0],
    ['ORIGINATOR_CANCEL', 0],
    ['NO_USER_RESPONSE', 0],
    ['NORMAL_CLEARING', 7],
]);

it('resolves mixed-case DNS names but rejects ambiguous tenant ownership before inserting a CDR', function () {
    $secret = Str::random(40);
    config(['nexvary.freeswitch.cdr_secret' => $secret]);
    $tenant = Tenant::factory()->create(['slug' => 'Mixed-Case-Tenant']);
    $other = Tenant::factory()->create();
    $send = function (string $domain, Tenant $owner) use ($secret) {
        $uuid = (string) Str::uuid();
        $xml = <<<XML
        <cdr><variables>
        <uuid>{$uuid}</uuid><domain_name>{$domain}</domain_name><direction>internal</direction>
        <nexvary_tenant_id>{$owner->id}</nexvary_tenant_id>
        <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944959</end_epoch>
        <duration>7</duration><billsec>7</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
        </variables></cdr>
        XML;

        return cdrPost($xml, 'Basic '.base64_encode('nexvary:'.$secret));
    };
    $send('mixed-case-tenant.pbx', $tenant)->assertSuccessful();
    Domain::create(['name' => 'Mixed.Example.Invalid', 'type' => 'sip', 'tenant_id' => $tenant->id, 'enabled' => true]);
    $send('MIXED.example.invalid', $tenant)->assertSuccessful();
    $send('mixed.example.invalid', $other)->assertUnprocessable();
    Domain::create(['name' => 'mixed.example.invalid', 'type' => 'sip', 'tenant_id' => $other->id, 'enabled' => true]);
    $send('mixed.example.invalid', $tenant)->assertUnprocessable();
    $send('mixed.example.invalid', $other)->assertUnprocessable();
    $this->assertDatabaseCount('call_records', 2);
});
