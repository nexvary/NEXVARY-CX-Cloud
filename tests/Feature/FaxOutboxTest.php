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
            ->and($process->command)->toContain('-dSAFER', '-dLastPage=51', '-sDEVICE=tiffg3');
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
