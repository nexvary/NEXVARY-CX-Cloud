<?php

use App\Models\CallFreeze;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\PbxFaxJob;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/nexvary-fax-outbox-'.Str::uuid();
    File::ensureDirectoryExists($this->root, 0770);
    $renderer = "$this->root/gs";
    File::put($renderer, '');
    chmod($renderer, 0700);

    $this->secret = Str::random(30);
    config([
        'nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.manage_tenant_xml' => true,
        'nexvary.freeswitch.fax_dir' => $this->root, 'nexvary.freeswitch.fax_pdf_renderer' => $renderer,
        'nexvary.freeswitch.fax_outbox_enabled' => true, 'nexvary.freeswitch.cdr_secret' => $this->secret,
    ]);
    $this->tenant = Tenant::factory()->create();
    $this->foreign = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole($role);
    $this->other = User::factory()->create(['tenant_id' => $this->foreign->id])->assignRole($role);
    $this->extension = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '4580']);
    $this->domain = Domain::create(['tenant_id' => $this->tenant->id, 'name' => 'fax-source.pbx.test', 'type' => 'sip', 'enabled' => true])->name;
    $this->pdf = fn () => UploadedFile::fake()->createWithContent('example.pdf', "%PDF-1.4\n% Fixture\n");

    Process::fake(function ($process) use ($renderer) {
        expect($process->command[0])->toBe($renderer)
            ->and($process->command)->toContain('-dSAFER', '-dPDFFitPage', '-dLastPage=51', '-sDEVICE=tiffg3');
        $flag = collect($process->command)->first(fn (string $arg) => str_starts_with($arg, '-sOutputFile='));
        File::put(substr($flag, strlen('-sOutputFile=')), "II*\0".pack('VvV', 8, 0, 0));

        return Process::result();
    })->preventStrayProcesses();

    $this->sendCdr = function (string $job, string $channel, string $status, int $pages) {
        $body = <<<XML
        <cdr><variables><uuid>{$channel}</uuid><direction>outbound</direction><domain_name>{$this->domain}</domain_name>
        <start_epoch>1795944952</start_epoch><end_epoch>1795944959</end_epoch><answer_epoch>1795944952</answer_epoch>
        <duration>7</duration><billsec>7</billsec><nexvary_fax_job>{$job}</nexvary_fax_job>
        <fax_success>{$status}</fax_success><fax_document_transferred_pages>{$pages}</fax_document_transferred_pages>
        </variables></cdr>
        XML;

        return $this->call('POST', route('webhooks.freeswitch.cdr'), [], [], [], [
            'CONTENT_TYPE' => 'text/xml', 'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('nexvary:'.$this->secret),
        ], $body);
    };
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('queues only local eligible targets and settles delivery from the authenticated switch result', function () {
    $foreignExtension = Extension::factory()->create(['tenant_id' => $this->foreign->id, 'number' => '4580']);
    $store = route('pbx.fax.outbox.store');
    $this->actingAs($this->admin)->postJson($store, ['extension_id' => $foreignExtension->id, 'document' => ($this->pdf)()])
        ->assertUnprocessable()->assertJsonValidationErrors('extension_id');
    Process::assertNothingRan();
    $this->post($store, ['extension_id' => $this->extension->id, 'document' => ($this->pdf)()])->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $file = "$this->root/{$this->tenant->id}/outbox/{$job->id}.tiff";
    expect($job->state)->toBe('queued')->and($job->pages)->toBe(1)->and(fileperms($file) & 0777)->toBe(0660);

    $freeze = CallFreeze::create(['scope' => 'tenant', 'tenant_id' => $this->tenant->id, 'reason' => 'Synthetic freeze',
        'activated_by' => $this->admin->id, 'activated_at' => now(), 'active' => true]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('hasSofiaContact', 'api');
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('queued');
    $freeze->update(['active' => false]);
    $this->travel(3)->minutes();

    $used = null;
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('hasSofiaContact')->with('4580', $this->domain)->once()->andReturn(true);
    $switch->shouldReceive('api')->once()->andReturnUsing(function ($command) use ($job, $file, &$used): string {
        expect($command)->toContain('absolute_codec_string=PCMU', "nexvary_fax_job={$job->id}", "user/4580@{$this->domain} &txfax({$file})");
        preg_match('/origination_uuid=([a-f0-9-]{36})/', $command, $bits);
        $used = $bits[1];

        return '+OK '.$used;
    });
    auth()->forgetGuards();
    expect(auth()->user())->toBeNull();
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('submitted');
    ($this->sendCdr)($job->id, Str::uuid()->toString(), '1', 1)->assertOk();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('submitted');
    ($this->sendCdr)($job->id, $used, '1', 1)->assertOk();
    ($this->sendCdr)($job->id, $used, '0', 0)->assertOk();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('delivered');
    $confirmed = $job->fresh()->load('attempts');
    expect($confirmed->confirmedAt())->not->toBeNull();
    $this->actingAs($this->admin)->get(route('pbx.fax.outbox'))->assertInertia(fn ($page) => $page
        ->where('jobs.data.0.confirmed_at', $confirmed->confirmedAt())->missing('jobs.data.0.tenant_id'));
    $watch = ['X-Fax-Watch' => $job->id, 'X-Inertia' => 'true',
        'X-Inertia-Partial-Component' => 'PBX/Fax/Outbox', 'X-Inertia-Partial-Data' => 'jobs,watchScope'];
    $page = route('pbx.fax.outbox', ['state' => 'queued', 'page' => 2]);
    $this->get($page, $watch)->assertOk()->assertJsonPath('props.jobs.data.0.state', 'delivered')
        ->assertJsonPath('props.jobs.data.0.confirmed_at', $confirmed->confirmedAt())
        ->assertJsonPath('props.jobs.data.0.attempts.0.pages', 1)->assertJsonMissingPath('props.contacts');
    $this->actingAs($this->other)->get($page, $watch)->assertOk()->assertJsonCount(0, 'props.jobs.data');
    $this->actingAs($this->admin);
    $confirmed->attempts->first()->result_code = 2;
    expect($confirmed->confirmedAt())->toBeNull();
    $confirmed->attempts->first()->result_code = 0;
    $confirmed->pages++;
    expect($confirmed->confirmedAt())->toBeNull();
    $this->assertDatabaseHas("fax_attempts", ["job_id" => $job->id, "call_uuid" => $used, "state" => "delivered", "pages" => 1]);

    $this->actingAs($this->other)->get(route('pbx.fax.outbox'))->assertInertia(fn ($page) => $page
        ->has('jobs.data', 0)->has('extensions', 1)->where('extensions.0.id', $foreignExtension->id));
    $this->postJson(route('pbx.fax.outbox.retry', $job->id))->assertNotFound();
});

it('allows a scoped explicit retry after failure and holds an ambiguous switch result', function () {
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('hasSofiaContact')->twice()->andReturn(true);
    $switch->shouldReceive('api')->twice()->andReturn('-ERR USER_BUSY', false);
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    $failed = PbxFaxJob::forTenant($this->tenant->id)->sole();
    expect($failed->state)->toBe('failed')->and($failed->call_uuid)->not->toBeNull();

    $retry = route('pbx.fax.outbox.retry', $job->id);
    $this->post($retry)->assertRedirect(route('pbx.fax.outbox'));
    $this->postJson($retry)->assertConflict();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->admin->id, 'action' => 'fax.job.retry']);
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    $uncertain = PbxFaxJob::forTenant($this->tenant->id)->sole();
    expect($uncertain->state)->toBe('uncertain')->and($uncertain->call_uuid)->not->toBe($failed->call_uuid);
    ($this->sendCdr)($job->id, $failed->call_uuid, '1', 1)->assertOk();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('uncertain');
    $this->postJson($retry)->assertConflict();
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect(DB::table('pbx_fax_jobs')->count())->toBe(1);
});

function prepareFaxCarrier($tenant): array
{
    config(['nexvary.freeswitch.fax_external_enabled' => true]);
    $tenant->update(['settings' => ['outbound_policy' => ['allowed_prefixes' => ['1202'], 'maximum_seconds' => 120]]]);
    $trunk = \App\Models\Trunk::create(['tenant_id' => $tenant->id, 'name' => 'Test gateway',
        'auth_mode' => 'ip', 'sip_host' => 'fax.example.test', 'caller_id_number' => '+12025550112', 'enabled' => true]);
    $route = \App\Models\OutboundRoute::create(['tenant_id' => $tenant->id, 'trunk_id' => $trunk->id,
        'name' => 'Test fax route', 'dial_pattern' => '[+]([0-9]+)', 'priority' => 1, 'enabled' => true]);

    return [$route, $trunk];
}

it('routes an external PDF through the authorized gateway and requires the authenticated page result', function () {
    [$route, $trunk] = prepareFaxCarrier($this->tenant);
    $input = ['extension_id' => $this->extension->id, 'destination' => '+12025550123', 'external' => '1'];
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), $input + ['document' => ($this->pdf)()])
        ->assertRedirect()->assertSessionHasNoErrors();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    expect($job->extension_id)->toBeNull()->and($job->fax_source_id)->toBe($this->extension->id);
    $this->mock(FreeSwitchService::class)->shouldReceive('bgapi')->once()->andReturnUsing(function ($command) use ($trunk, $job) {
        expect($command)->toContain("sofia/gateway/nexvary-{$trunk->id}/12025550123 &txfax(",
            "nexvary_fax_job={$job->id}", 'sched_hangup +120', 'origination_caller_id_number=+12025550112');

        return '+OK Job-UUID: '.Str::uuid();
    });
    auth()->forgetGuards();
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    expect($job->state)->toBe('submitted');
    $this->assertDatabaseHas('outbound_call_reservations', ['call_uuid' => $job->call_uuid, 'destination' => $input['destination']]);
    $body = <<<XML
    <cdr><variables><uuid>{$job->call_uuid}</uuid><direction>outbound</direction><domain_name>{$this->domain}</domain_name>
    <start_epoch>1795944952</start_epoch><end_epoch>1795944959</end_epoch><answer_epoch>1795944952</answer_epoch>
    <duration>7</duration><billsec>7</billsec><nexvary_fax_job>{$job->id}</nexvary_fax_job>
    <nexvary_gateway_id>{$trunk->id}</nexvary_gateway_id><nexvary_managed_outbound>true</nexvary_managed_outbound>
    <nexvary_admission_attempted>true</nexvary_admission_attempted>
    <fax_success>1</fax_success><fax_document_transferred_pages>1</fax_document_transferred_pages>
    </variables></cdr>
    XML;
    $headers = ['CONTENT_TYPE' => 'text/xml', 'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('nexvary:'.$this->secret)];
    $this->call('POST', route('webhooks.freeswitch.cdr'), [], [], [], $headers, str_replace($trunk->id, Str::uuid(), $body))->assertStatus(422);
    $this->call('POST', route('webhooks.freeswitch.cdr'), [], [], [], $headers, $body)->assertOk();
    $this->assertDatabaseHas('call_records', ['uuid' => $job->call_uuid, 'trunk_id' => $trunk->id,
        'extension_id' => $this->extension->id, 'destination_number' => $input['destination']]);
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('delivered');
    expect(DB::table('outbound_call_reservations')->where('call_uuid', $job->call_uuid)->value('ended_at'))->not->toBeNull();
});

it('fails closed for disabled, malformed, foreign and changed fax destinations', function () {
    $this->actingAs($this->admin);
    $send = fn ($number) => $this->postJson(route('pbx.fax.outbox.store'), ['extension_id' => $this->extension->id,
        'destination' => $number, 'external' => true, 'document' => ($this->pdf)()]);
    $send('+12025550123')->assertUnprocessable();
    [$route, $trunk] = prepareFaxCarrier($this->tenant);
    $send('')->assertUnprocessable();
    $send('+12025550123,extra')->assertUnprocessable();
    $trunk->update(['tenant_id' => $this->foreign->id]);
    $send('+12025550123')->assertUnprocessable();
    $trunk->update(['tenant_id' => $this->tenant->id]);
    Process::assertNothingRan();
    $send('+12025550123')->assertRedirect();
    $route->update(['enabled' => false]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('bgapi', 'api');
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('failed');
    $this->assertDatabaseCount('outbound_call_reservations', 0);
});

it('honors a gateway freeze and never dials a number denied by outbound admission', function () {
    [, $trunk] = prepareFaxCarrier($this->tenant);
    $this->actingAs($this->admin);
    $send = fn () => $this->postJson(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'external' => true, 'destination' => '+12025550121', 'document' => ($this->pdf)(),
    ]);
    $freeze = \App\Models\CallFreeze::create(['scope' => 'gateway', 'tenant_id' => $this->tenant->id,
        'trunk_id' => $trunk->id, 'reason' => 'Synthetic freeze', 'activated_at' => now(), 'active' => true,
        'activated_by' => $this->admin->id]);
    $send()->assertUnprocessable();
    $freeze->update(['active' => false]);
    $send()->assertRedirect();
    $this->tenant->update(['settings' => ['outbound_policy' => ['denied_prefixes' => ['1202'], 'maximum_seconds' => 120]]]);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('bgapi', 'api');
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('failed');
    $this->assertDatabaseCount('outbound_call_reservations', 0);
});

it('reports a final fax result once to the verified sender and filters only that tenant history', function ($state) {
    config(['nexvary.freeswitch.fax_email_enabled' => true, 'mail.default' => 'array']);
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'report' => true, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $job->update(['state' => 'uncertain']);
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('0 sent, 0 failed');
    $job->update(['state' => $state]);
    $archive = route('pbx.fax.outbox', ['state' => 'archive', 'reference' => $job->id]);
    $this->get($archive)->assertInertia(fn ($page) => $page->has('jobs.data', 1)->where('jobs.data.0.id', $job->id));
    $url = route('pbx.fax.outbox', ['state' => $state, 'reference' => $job->id]);
    $this->get($url)->assertInertia(fn ($page) => $page->has('jobs.data', 1)
        ->where('jobs.data.0.actor', $this->admin->name)->missing('jobs.data.0.report_fingerprint'));
    $this->actingAs($this->other)->get($url)->assertInertia(fn ($page) => $page->has('jobs.data', 0));
    auth()->forgetGuards();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('1 sent, 0 failed');
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('0 sent, 0 failed');
    $messages = \Illuminate\Support\Facades\Mail::getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages->first()->getOriginalMessage()->getTo()[0]->getAddress())->toBe($this->admin->email);
})->with(['delivered', 'failed']);

it('defers delivery and rejects a repeated document for the same target', function () {
    $this->freezeTime();
    $this->actingAs($this->admin);
    $post = fn ($minutes) => $this->postJson(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(), 'delay' => $minutes,
    ]);
    $post(43201)->assertUnprocessable();
    $post(60)->assertRedirect();
    $post(0)->assertUnprocessable()->assertJsonValidationErrors('document');
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    expect($job->available_at->timestamp)->toBe(now()->addHour()->timestamp)
        ->and(app(\App\Services\PBX\FaxOutbox::class)->dispatch())->toBe(0);
});

it('blocks a duplicate internal transmission after a partial or contradictory CDR', function (string $status, int $pages) {
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $uuid = Str::uuid()->toString();
    $job->update(['state' => 'submitted', 'call_uuid' => $uuid, 'pages' => 2]);
    ($this->sendCdr)($job->id, $uuid, $status, $pages)->assertOk();
    expect($job->fresh()->state)->toBe('uncertain');
    $this->actingAs($this->admin)->postJson(route('pbx.fax.outbox.retry', $job->id))->assertConflict();
})->with([['1', 1], ['0', 1], ['1', 0]]);

it('prevents retransmission on ambiguous zero-page reports', function (string $extra) {
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $uuid = (string) Str::uuid();
    $job->update(['state' => 'submitted', 'call_uuid' => $uuid, 'pages' => 2]);
    $xml = simplexml_load_string("<variables><nexvary_fax_job>{$job->id}</nexvary_fax_job><fax_success>0</fax_success>
        <fax_document_transferred_pages>0</fax_document_transferred_pages>
        {$extra}</variables>");
    app(\App\Services\PBX\FaxOutbox::class)->finish($this->tenant, $uuid, time(), $xml);
    expect($job->fresh()->state)->toBe('uncertain');
    $this->postJson(route('pbx.fax.outbox.retry', $job->id))->assertConflict();
})->with([
    '<fax_document_transferred_pages>1</fax_document_transferred_pages>',
    '<nexvary_fax_job>'.Str::uuid().'</nexvary_fax_job>',
]);

it('holds conflicting fax reports in either order until complete delivery', function (int $first, int $second) {
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $uuid = (string) Str::uuid();
    $job->update(['state' => 'submitted', 'call_uuid' => $uuid, 'pages' => 2]);
    foreach ([$first, $second, 0] as $pages) {
        ($this->sendCdr)($job->id, $uuid, '0', $pages)->assertOk();
    }
    expect($job->fresh()->state)->toBe('uncertain');
    $this->postJson(route('pbx.fax.outbox.retry', $job->id))->assertConflict();
    ($this->sendCdr)($job->id, $uuid, '1', 2)->assertOk();
    expect($job->fresh()->state)->toBe('delivered');
})->with([[0, 1], [1, 0]]);

it('moves a scheduled mobile submission into the sending filter at its deadline in one tenant', function () {
    $this->freezeTime();
    $base = '/api/mobile/v1/fax/jobs';
    $pair = function (User $user) {
        $otp = new \PragmaRX\Google2FA\Google2FA();
        $secret = $otp->generateSecretKey();
        $user->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('synthetic-web-password'),
            'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret), 'mfa_enabled' => true])->save();
        $pairing = $this->actingAs($user)->postJson('/settings/devices/pair/fax', [
            'current_password' => 'synthetic-web-password', 'code' => $otp->getCurrentOtp($secret),
        ])->assertOk();
        $qr = json_decode($pairing->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
        auth('web')->logout();
        auth()->forgetGuards();
        $token = $this->withToken($qr)->postJson('/api/mobile/v1/pair/exchange', [
            'device_name' => 'Scheduled fax', 'device_id' => (string) Str::uuid(),
        ])->assertOk()->json('token');
        auth()->forgetGuards();

        return $token;
    };
    $device = $pair($this->admin);
    $foreign = $pair($this->other);
    $submit = fn () => $this->withToken($device)->postJson($base, [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(), 'delay' => 1,
    ]);
    $id = $submit()->assertAccepted()->json('id');
    auth()->forgetGuards();
    $submit()->assertUnprocessable()->assertJsonValidationErrors('document');
    $list = function (string $token, string $filter) use ($base) {
        auth()->forgetGuards();

        return $this->withToken($token)->getJson($base.'?filter='.$filter)->assertOk();
    };
    $list($foreign, 'scheduled')->assertJsonCount(0, 'jobs.data');
    $list($device, 'scheduled')->assertJsonCount(1, 'jobs.data')->assertJsonPath('jobs.data.0.id', $id)->assertJsonPath('jobs.data.0.delayed', true);
    $list($device, 'sending')->assertJsonCount(0, 'jobs.data');
    $this->travel(60)->seconds();
    $list($device, 'scheduled')->assertJsonCount(0, 'jobs.data');
    $list($device, 'sending')->assertJsonPath('jobs.data.0.id', $id)->assertJsonPath('jobs.data.0.delayed', false);
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    foreach (['submitted' => 'sending', 'failed' => 'failed', 'uncertain' => 'uncertain', 'delivered' => 'delivered'] as $state => $filter) {
        $job->update(['state' => $state]);
        $list($device, $filter)->assertJsonPath('jobs.data.0.id', $id)->assertJsonPath('jobs.data.0.retryable', $state === 'failed');
        $list($foreign, $filter)->assertJsonCount(0, 'jobs.data');
        $list($device, 'archive')->assertJsonCount(in_array($state, ['delivered', 'failed'], true) ? 1 : 0, 'jobs.data');
        $list($foreign, 'archive')->assertJsonCount(0, 'jobs.data');
    }
});

it('rechecks the assigned tenant user on role-restricted outbound routes', function () {
    [$route] = prepareFaxCarrier($this->tenant);
    $route->update(['allowed_roles' => ['admin']]);
    $resolve = fn () => app(\App\Services\PBX\FaxRoute::class)
        ->resolve($this->tenant, $this->admin, $this->extension, '+12025550123');
    $owner = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->extension->update(['user_id' => $owner->id]);
    expect($resolve())->toBeNull();
    $owner->assignRole('admin');
    expect($resolve()['route'])->toBe($route->id);
    $owner->update(['active' => false]);
    expect($resolve())->toBeNull();
    $owner->forceFill(['active' => true, 'deleted_at' => now()])->save();
    expect($resolve())->toBeNull();
    $this->extension->update(['user_id' => $this->other->id]);
    expect($resolve())->toBeNull();
    $this->extension->update(['user_id' => null]);
    expect($resolve())->toBeNull();
});

it('blocks re-upload and retry despite TIFF metadata changing between renders', function () {
    $this->freezeTime();
    // Ghostscript embeds the rendering time in each TIFF directory.
    $stamp = 0;
    Process::fake(function ($process) use (&$stamp) {
        $flag = collect($process->command)->first(fn ($arg) => str_starts_with($arg, '-sOutputFile='));
        File::put(substr($flag, strlen('-sOutputFile=')), "II*\0".pack('VvV', 8, 0, 0).(++$stamp));

        return Process::result();
    });
    $this->actingAs($this->admin);
    $submit = fn ($extension) => $this->postJson(route('pbx.fax.outbox.store'), [
        'extension_id' => $extension->id, 'document' => ($this->pdf)(),
    ]);
    $submit($this->extension)->assertRedirect();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    $job->update(['state' => 'uncertain']);
    $this->travel(1)->day();
    $submit($this->extension)->assertUnprocessable()->assertJsonValidationErrors('document');
    expect($job->toArray())->not->toHaveKey('source_sha256');
    $submit(Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '4581']))->assertRedirect();

    $job->update(['state' => 'failed']);
    $submit($this->extension)->assertRedirect();
    $replacement = PbxFaxJob::forTenant($this->tenant->id)->where('extension_id', $this->extension->id)
        ->where('state', 'queued')->sole();
    expect($replacement->source_sha256)->toBe(hash('sha256', "%PDF-1.4\n% Fixture\n"))
        ->and($replacement->sha256)->not->toBe($job->sha256);
    $replacement->update(['state' => 'uncertain']);
    $this->travel(1)->day();
    $this->postJson(route('pbx.fax.outbox.retry', $job->id))->assertConflict();
    expect($job->fresh()->state)->toBe('failed');
});

it('dispatches a scheduled fax exactly once at its deadline', function () {
    $this->freezeTime();
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(), 'delay' => 60,
    ])->assertRedirect();
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('hasSofiaContact')->once()->andReturn(true);
    $switch->shouldReceive('api')->once()->andReturnUsing(function ($command) {
        preg_match('/origination_uuid=([a-f0-9-]{36})/', $command, $parts);

        return '+OK '.$parts[1];
    });
    $outbox = app(\App\Services\PBX\FaxOutbox::class);
    $this->travel(3599)->seconds();
    expect($outbox->dispatch())->toBe(0);
    $this->travel(1)->second();
    expect($outbox->dispatch())->toBe(1)->and($outbox->dispatch())->toBe(0)
        ->and(PbxFaxJob::forTenant($this->tenant->id)->sole()->state)->toBe('submitted');
});

it('keeps encrypted drafts private even between administrators and never dispatches them', function () {
    $this->actingAs($this->admin)->post('/pbx/fax/drafts', ['document' => ($this->pdf)()])->assertRedirect();
    $row = DB::table('fax_drafts')->sole();
    expect($row->document)->not->toContain('%PDF-');
    $url = '/pbx/fax/drafts/'.$row->id;
    $this->get($url)->assertOk()->assertDownload('draft.pdf');
    foreach ([$this->other, User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole('admin')] as $actor) {
        $this->actingAs($actor)->get($url)->assertNotFound();
        $this->delete($url)->assertNotFound();
    }
    $this->actingAs($this->admin)->delete($url)->assertRedirect();
    expect(DB::table('fax_drafts')->count())->toBe(0)
        ->and(DB::table('pbx_fax_jobs')->count())->toBe(0);
});

it('explains only known failed fax attempts in Arabic and English', function () {
    $attempt = new \App\Models\FaxAttempt();
    $attempt->forceFill(['state' => 'failed', 'result_code' => 6, 'tenant_id' => $this->tenant->id]);
    expect($attempt->toArray()['reason'])->toBe(['en' => 'Modem training failed', 'ar' => 'تعذر ضبط المودم'])
        ->and($attempt->toArray())->not->toHaveKey('tenant_id');
    $attempt->state = 'delivered';
    expect($attempt->reason)->toBeNull();
    $attempt->forceFill(['state' => 'uncertain', 'result_code' => 98986]);
    expect($attempt->reason)->toBeNull();
});

it('reschedules only definitive internal pre-answer failures at two and ten minutes and stops after three attempts', function () {
    config(['nexvary.freeswitch.fax_internal_retry' => true]);
    $this->freezeSecond();
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('hasSofiaContact')->times(3)->andReturn(true);
    $switch->shouldReceive('api')->times(3)->andReturn('-ERR USER_BUSY', '-ERR NO_ANSWER', '-ERR USER_BUSY');
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    foreach ([2, 10] as $minutes) {
        $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
        expect($job->refresh()->state)->toBe('queued')->and($job->available_at->equalTo(now()->addMinutes($minutes)))->toBeTrue();
        $channel = $job->call_uuid;
        $this->travel($minutes * 60 - 1)->seconds();
        $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
        expect($job->refresh()->call_uuid)->toBe($channel);
        $this->travel(1)->seconds();
    }
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    $this->travel(1)->day();
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect($job->refresh()->state)->toBe('failed')->and($job->attempts()->distinct()->count('call_uuid'))->toBe(3);
});

it('cancels an automatic retry on late conflicting transmission evidence', function () {
    config(['nexvary.freeswitch.fax_internal_retry' => true]);
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('hasSofiaContact')->once()->andReturn(true);
    $switch->shouldReceive('api')->once()->andReturn('-ERR USER_BUSY');
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    expect($job->state)->toBe('queued');
    ($this->sendCdr)($job->id, $job->call_uuid, '0', 1)->assertOk();
    $this->travel(1)->hour();
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect($job->refresh()->state)->toBe('uncertain')->and($job->attempts()->count())->toBe(1);
});

it('stops automatic fax dispatch after rejection, lost acknowledgements, worker death or revoked access', function (string $scenario) {
    config(['nexvary.freeswitch.fax_internal_retry' => true]);
    $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ])->assertRedirect();
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('hasSofiaContact')->once()->andReturn(true);
    $switch->shouldReceive('api')->once()->andReturnUsing(function () use ($scenario) {
        if ($scenario === 'crash') {
            // Recover while the submitting worker is stalled, then deliver its old response.
            $this->travel(11)->minutes();
            expect(app(\App\Services\PBX\FaxOutbox::class)->dispatch())->toBe(0);
        }

        return match ($scenario) {
            'reject' => '-ERR CALL_REJECTED',
            'timeout' => false,
            default => '-ERR USER_BUSY',
        };
    });
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    $job = PbxFaxJob::forTenant($this->tenant->id)->sole();
    if ($scenario === 'revoked') {
        expect($job->state)->toBe('queued');
        $this->admin->removeRole('admin');
    }
    $this->travel(1)->day();
    $this->artisan('nexvary:pbx:dispatch-fax')->assertSuccessful();
    expect($job->refresh()->state)->toBe(in_array($scenario, ['reject', 'revoked']) ? 'failed' : 'uncertain')
        ->and($job->attempts()->count())->toBe(1);
})->with(['reject', 'timeout', 'crash', 'revoked']);

it('imports a private fax book atomically and queues the selected local line', function () {
    $store = route('pbx.fax.contacts.save');
    $entry = ['number' => '4580', 'label' => 'مختبر'];
    $this->actingAs($this->admin)->postJson($store, ['contacts' => [$entry, ['number' => '000', 'label' => 'Invalid']]])
        ->assertUnprocessable();
    $this->assertDatabaseCount('fax_contacts', 0);
    $this->postJson($store, ['contacts' => [$entry]])->assertRedirect();
    $entry['label'] = 'Reception';
    $this->postJson($store, ['contacts' => [$entry]])->assertRedirect();
    $contact = \Illuminate\Support\Facades\DB::table('fax_contacts')->sole();
    expect($contact->label)->not->toContain('Reception');
    $delete = route('pbx.fax.contacts.remove', $contact->id);
    foreach ([$this->other, User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole('admin')] as $actor) {
        $this->actingAs($actor)->get(route('pbx.fax.outbox'))->assertInertia(fn ($page) => $page->has('contacts', 0));
        $this->delete($delete)->assertNotFound();
    }
    $response = $this->actingAs($this->admin)->get(route('pbx.fax.outbox'));
    $response->assertInertia(fn ($page) => $page->has('contacts', 1)->where('contacts.0.label', 'Reception'));
    $this->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $response->inertiaProps('contacts.0.extension_id'), 'document' => ($this->pdf)(),
    ])->assertRedirect();
    expect(PbxFaxJob::forTenant($this->tenant->id)->sole()->extension_id)->toBe($this->extension->id);
    $this->delete($delete)->assertRedirect();
    $this->assertDatabaseCount('fax_contacts', 0);
});

it('commits a local mail claim with its fax job and fences a changed attachment on replay', function () {
    $service = app(\App\Services\PBX\FaxOutbox::class);
    $digest = hash('sha256', 'synthetic-mail-id');
    $job = $service->queue($this->tenant, $this->admin, $this->extension->id, ($this->pdf)(), mailDigest: $digest);
    $this->assertDatabaseHas('fax_mail_claims', ['job_id' => $job->id, 'digest' => $digest]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'fax.job.queued', 'tenant_id' => $this->tenant->id]);
    $changed = UploadedFile::fake()->createWithContent('changed.pdf', "%PDF-1.4\n% Changed\n");
    expect(fn () => $service->queue($this->tenant, $this->admin, $this->extension->id, $changed, mailDigest: $digest))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->assertDatabaseCount('pbx_fax_jobs', 1);
    $this->assertDatabaseCount('fax_mail_claims', 1);
});

it('enforces departmental fax limits and explicit user revocation before publishing', function () {
    $department = (string) Str::uuid();
    $rules = ['fax_limits' => ['memberships' => [$this->admin->id => $department],
        'departments' => [$department => ['month' => ['out' => 0]]]]];
    $this->tenant->update(['settings' => $rules]);
    $send = fn () => $this->actingAs($this->admin)->post(route('pbx.fax.outbox.store'), [
        'extension_id' => $this->extension->id, 'document' => ($this->pdf)(),
    ]);
    $send()->assertStatus(429);
    $this->tenant->update(['settings' => ['fax_permissions' => ['users' => [$this->admin->id => ['download']]]]]);
    $send()->assertForbidden();
    $this->assertDatabaseCount('fax_usage', 0);
    $this->tenant->update(['settings' => ['fax_limits' => ['tenant' => ['day' => ['out' => 1]]]]]);
    $send()->assertRedirect();
    $this->assertDatabaseCount('fax_usage', 1);
    $this->tenant->update(['settings' => ['fax_permissions' => []]]);
    app(\App\Services\PBX\FaxOutbox::class)->dispatch();
    $this->assertDatabaseHas('pbx_fax_jobs', ['state' => 'failed']);
});
