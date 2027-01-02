<?php

use App\Models\Domain;
use App\Models\PbxFaxInbox;
use App\Models\PbxFaxReceipt;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\Flow\FlowCompiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->faxRoot = sys_get_temp_dir().'/nexvary-fax-fixture-'.Str::uuid();
    File::ensureDirectoryExists($this->faxRoot, 0770);
    $this->secret = Str::random(28);
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.cdr_secret' => $this->secret,
        'nexvary.freeswitch.fax_dir' => $this->faxRoot]);
    $this->tenant = Tenant::factory()->create();
    $this->other = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $this->actor = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole($role);
    $this->otherActor = User::factory()->create(['tenant_id' => $this->other->id])->assignRole($role);
    $this->domain = Domain::create(['tenant_id' => $this->tenant->id, 'name' => 'fax-owner.pbx.test', 'type' => 'sip', 'enabled' => true])->name;
    $this->postCdr = function (string $call, string $inbox, int $result, int $pages, bool $signed = true) {
        $xml = <<<XML
        <cdr><variables>
          <uuid>{$call}</uuid><direction>inbound</direction><domain_name>{$this->domain}</domain_name>
          <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944959</end_epoch>
          <duration>7</duration><billsec>7</billsec><nexvary_fax_inbox>{$inbox}</nexvary_fax_inbox>
          <fax_success>{$result}</fax_success><fax_document_transferred_pages>{$pages}</fax_document_transferred_pages>
          <fax_filename>/private/synthetic/ignored.tiff</fax_filename>
        </variables></cdr>
        XML;
        $headers = ['CONTENT_TYPE' => 'text/xml'];
        if ($signed) {
            $headers['HTTP_AUTHORIZATION'] = 'Basic '.base64_encode('nexvary:'.$this->secret);
        }

        return $this->call('POST', route('webhooks.freeswitch.cdr'), [], [], [], $headers, $xml);
    };
});

afterEach(function () {
    File::deleteDirectory($this->faxRoot);
});

it('stores one signed result, links only the scoped native artifact and audits downloads', function () {
    $this->actingAs($this->actor)->post(route('pbx.fax.store'), ['name' => 'Synthetic fax inbox', 'tenant_id' => $this->other->id])
        ->assertRedirect(route('pbx.fax.index'));
    $owned = PbxFaxInbox::forTenant($this->tenant->id)->sole();
    $this->post(route('pbx.fax.store'), ['name' => 'Second department'])->assertRedirect();
    $second = PbxFaxInbox::forTenant($this->tenant->id)->whereKeyNot($owned->id)->sole();
    $this->actingAs($this->otherActor)->post(route('pbx.fax.store'), ['name' => 'Foreign inbox'])->assertRedirect();
    $foreign = PbxFaxInbox::forTenant($this->other->id)->sole();
    auth()->forgetGuards();
    expect(auth()->user())->toBeNull();

    $call = Str::uuid()->toString();
    ($this->postCdr)($call, $owned->id, 1, 2, false)->assertUnauthorized();
    ($this->postCdr)($call, $foreign->id, 1, 2)->assertOk();
    $this->assertDatabaseCount('pbx_fax_receipts', 0);
    ($this->postCdr)($call, $owned->id, 1, 2)->assertOk();
    ($this->postCdr)($call, $owned->id, 0, 0)->assertOk();
    $this->assertDatabaseCount('pbx_fax_receipts', 1);
    $receipt = PbxFaxReceipt::forTenant($this->tenant->id)->sole();

    $page = route('pbx.fax.show', $owned->id);
    $download = route('pbx.fax.download', [$owned->id, $receipt->id]);
    $this->actingAs($this->actor)->get($page)->assertInertia(fn ($view) => $view
        ->component('PBX/Fax/Inbox')->where('receipts.data.0.received', true)
        ->where('receipts.data.0.pages', 2)->missing('receipts.data.0.call_uuid'));
    $day = $receipt->finished_at->utc()->toDateString();
    $this->get($page."?reference={$receipt->id}&result=received&from=$day&to=$day")
        ->assertInertia(fn ($view) => $view->has('receipts.data', 1)->where('receipts.data.0.id', $receipt->id));
    $this->get($page.'?result=failed')->assertInertia(fn ($view) => $view->has('receipts.data', 0));
    $this->getJson($page.'?from=2026-01-02&to=2026-01-01&reference=bad')->assertUnprocessable()
        ->assertJsonValidationErrors(['reference', 'to']);
    $this->get($download)->assertNotFound();
    $this->get(route('pbx.fax.show', $second->id))->assertInertia(fn ($view) => $view->has('receipts.data', 0));
    $this->get(route('pbx.fax.download', [$second->id, $receipt->id]))->assertNotFound();
    $artifact = "$this->faxRoot/{$this->tenant->id}/{$owned->id}/$call.tiff";
    expect(fileperms(dirname($artifact)) & 07777)->toBe(02770);
    $tiff = "II*\0".pack('V', 8).str_repeat("\0", 14);
    $outside = "$this->faxRoot/foreign.tiff";
    File::put($outside, $tiff);
    link($outside, $artifact);
    $this->get($download)->assertNotFound();
    $this->assertDatabaseCount('audit_logs', 0);
    unlink($artifact);
    File::put($artifact, $tiff);
    $this->get($download, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Content-Type', 'image/tiff')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->actor->id, 'action' => 'fax.document.download_requested']);
    $this->actingAs($this->otherActor)->get($page)->assertNotFound();
    $this->get($download)->assertNotFound();
    $this->actingAs($this->actor)->get(route('pbx.fax.download', [$foreign->id, $receipt->id]))->assertNotFound();
    unlink($artifact);
    symlink(__FILE__, $artifact);
    $this->get($download)->assertNotFound();
    $this->assertDatabaseCount('audit_logs', 1);
});

it('compiles only enabled scoped fax inboxes and hides failed documents', function () {
    $this->actingAs($this->actor)->post(route('pbx.fax.store'), ['name' => 'Fax application fixture'])->assertRedirect();
    $inbox = PbxFaxInbox::forTenant($this->tenant->id)->sole();
    $base = '/pbx/flow-data';
    $this->getJson($base.'/resources?type=fax')->assertOk()->assertJsonPath('data.0.id', $inbox->id);
    $failed = Str::uuid()->toString();
    ($this->postCdr)($failed, $inbox->id, 0, 0)->assertOk();
    $receipt = PbxFaxReceipt::forTenant($this->tenant->id)->sole();
    expect($receipt->received)->toBeFalse();
    $this->get(route('pbx.fax.download', [$inbox->id, $receipt->id]))->assertNotFound();

    $id = $this->postJson($base, ['name' => 'Fax workflow'])->assertCreated()->json('id');
    $graph = ['version' => 1, 'start' => 'start', 'nodes' => [
        ['id' => 'start', 'type' => 'trigger', 'next' => 'inbox'],
        ['id' => 'inbox', 'type' => 'fax', 'resource' => $inbox->id],
    ]];
    $payload = ['version' => 1, 'name' => 'Fax workflow', 'graph' => $graph];
    $this->patchJson($base.'/'.$id, $payload)->assertOk();
    $compiler = app(FlowCompiler::class);
    $revision = Str::uuid()->toString();
    $xml = $compiler->compile($this->tenant->id, $this->domain, $id, 2, $revision, $graph)['xml'];
    expect($xml)->toContain('nexvary_fax_inbox='.$inbox->id, 'application="rxfax"', '/${uuid}.tiff')
        ->toContain('fax_enable_t38=false', 'fax_enable_t38_request=false');

    $change = route('pbx.fax.update', $inbox->id);
    $this->actingAs($this->otherActor)->patchJson($change, ['t38_enabled' => true])->assertNotFound();
    $this->actingAs($this->actor)->patch($change, ['t38_enabled' => true])->assertRedirect(route('pbx.fax.show', $inbox->id));
    $next = $compiler->compile($this->tenant->id, $this->domain, $id, 2, Str::uuid()->toString(), $graph)['xml'];
    expect($next)->toContain('fax_enable_t38=true', 'fax_enable_t38_request=true', 'fax_enable_t38_insist=false');

    $inbox->update(['enabled' => false]);
    expect(fn () => $compiler->compile($this->tenant->id, $this->domain, $id, 2, $revision, $graph))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('converts only a scoped native TIFF and removes its generated PDF', function () {
    $this->actingAs($this->actor)->post(route('pbx.fax.store'), ['name' => 'Synthetic PDF fax inbox'])->assertRedirect();
    $box = PbxFaxInbox::forTenant($this->tenant->id)->sole();
    $call = Str::uuid()->toString();
    ($this->postCdr)($call, $box->id, 1, 1)->assertOk();
    $receipt = PbxFaxReceipt::forTenant($this->tenant->id)->sole();
    $url = route('pbx.fax.pdf', [$box->id, $receipt->id]);
    $fixture = "$this->faxRoot/{$this->tenant->id}/{$box->id}/$call.tiff";
    $tiff = "II*\0".pack('V', 8).str_repeat("\0", 14);
    File::put($fixture, $tiff);
    $this->get($url)->assertServiceUnavailable();

    $converter = "$this->faxRoot/tiff2pdf";
    File::put($converter, '');
    chmod($converter, 0700);
    config(['nexvary.freeswitch.fax_pdf_binary' => $converter]);
    $temp = null;
    $document = "%PDF-1.4\n% Synthetic receipt\n";
    Process::fake(function ($process) use ($converter, $fixture, $document, &$temp) {
        expect($process->command[0])->toBe($converter)->and($process->timeout)->toBe(30)
            ->and($process->command[1])->toBe('-o')->and($process->command[3])->toBe($fixture);
        $temp = $process->command[2];
        File::put($temp, $document);

        return Process::result();
    })->preventStrayProcesses();
    $this->actingAs($this->otherActor)->get($url)->assertNotFound();
    Process::assertNothingRan();

    $result = $this->actingAs($this->actor)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private')->assertDownload('fax-'.$receipt->id.'.pdf');
    expect(fileperms($temp) & 0777)->toBe(0600);
    ob_start();
    try {
        $result->baseResponse->sendContent();
        expect(ob_get_contents())->toBe($document);
    } finally {
        ob_end_clean();
    }
    expect($temp)->not->toBeFile()->and(File::get($fixture))->toBe($tiff);

    Process::fake(function ($process) use (&$temp) {
        $temp = $process->command[2];
        File::put($temp, 'Synthetic invalid conversion');

        return Process::result();
    });
    $this->get($url)->assertServiceUnavailable();
    expect($temp)->not->toBeFile();
});

it('sends one localized notice for a new fax only after a verified administrator opts in', function () {
    config(['nexvary.freeswitch.fax_email_enabled' => true, 'mail.default' => 'array']);
    $this->actor->update(['locale' => 'ar']);
    $this->freezeSecond();
    $this->actingAs($this->actor)->post(route('pbx.fax.store'), ['name' => 'Fax notices'])->assertRedirect();
    $box = PbxFaxInbox::forTenant($this->tenant->id)->sole();
    $url = route('pbx.fax.email', $box->id);
    ($this->postCdr)(Str::uuid()->toString(), $box->id, 1, 1)->assertOk();
    $this->actingAs($this->otherActor)->patchJson($url, ['enabled' => true])->assertNotFound();
    $this->actingAs($this->actor)->patch($url, ['enabled' => true, 'recipient' => 'outside@example.test'])->assertRedirect();
    $this->get(route('pbx.fax.show', $box->id))->assertInertia(fn ($page) => $page
        ->where('emailNotices.enabled', true)->missing('emailNotices.recipient'));
    auth()->forgetGuards();

    $this->travel(3)->seconds();
    ($this->postCdr)(Str::uuid()->toString(), $box->id, 1, 1)->assertOk();
    ($this->postCdr)(Str::uuid()->toString(), $box->id, 0, 0)->assertOk();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('1 sent, 0 failed')->assertSuccessful();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('0 sent, 0 failed')->assertSuccessful();
    $out = Mail::getSymfonyTransport()->messages();
    expect($out)->toHaveCount(1);
    $message = $out->first()->getOriginalMessage();
    expect($message->getTo()[0]->getAddress())->toBe($this->actor->email)
        ->and($message->getSubject())->toBe(__('fax.email_subject', [], 'ar'))
        ->and($message->getAttachments())->toBe([]);

    $this->actor->update(['email' => 'changed@example.test']);
    ($this->postCdr)(Str::uuid()->toString(), $box->id, 1, 1)->assertOk();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('0 sent, 0 failed')->assertSuccessful();
    config(['nexvary.freeswitch.fax_email_enabled' => false]);
    $this->actingAs($this->actor)->patch($url, ['enabled' => false])->assertRedirect();
    $this->assertDatabaseCount('fax_email_preferences', 0);
});

it('requires native owner mailbox confirmation and inbox consent again after an address change', function () {
    config(['nexvary.freeswitch.fax_email_enabled' => true, 'mail.default' => 'array']);
    $owner = User::factory()->create(['tenant_id' => null, 'system_owner' => 1, 'uses_native_owner_login' => true, 'email' => null]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $this->actingAs($owner)->withSession(['admin_selected_tenant_id' => $this->tenant->id])
        ->post(route('pbx.fax.store'), ['name' => 'Owner inbox'])->assertRedirect();
    $box = PbxFaxInbox::forTenant($this->tenant->id)->sole();
    $url = route('pbx.fax.email', $box->id);
    $this->patch($url, ['enabled' => true])->assertForbidden();
    \App\Services\Mail\OwnerMailbox::confirm($owner, 'fax@example.test');
    $this->patch($url, ['enabled' => true])->assertRedirect();
    auth()->forgetGuards();
    $this->travel(3)->seconds();
    ($this->postCdr)(Str::uuid()->toString(), $box->id, 1, 1)->assertOk();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('1 sent, 0 failed');
    expect(Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getTo()[0]->getAddress())
        ->toBe('fax@example.test');
    \App\Services\Mail\OwnerMailbox::confirm($owner, 'second@example.test');
    ($this->postCdr)(Str::uuid()->toString(), $box->id, 1, 1)->assertOk();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('0 sent, 0 failed');
});

it('attaches only future receipts after separate consent and removes the private PDF', function () {
    $this->freezeSecond();
    $converter = "$this->faxRoot/tiff2pdf";
    File::put($converter, '');
    chmod($converter, 0700);
    config(['nexvary.freeswitch.fax_email_enabled' => true, 'mail.default' => 'array',
        'nexvary.freeswitch.fax_pdf_binary' => $converter]);
    $this->actingAs($this->actor)->post(route('pbx.fax.store'), ['name' => 'Private'])->assertRedirect();
    $box = PbxFaxInbox::forTenant($this->tenant->id)->sole();
    $url = route('pbx.fax.email', $box->id);
    $this->patch($url, ['enabled' => true])->assertRedirect();
    $this->travel(2)->seconds();
    ($this->postCdr)((string) Str::uuid(), $box->id, 1, 1)->assertOk();
    $this->travel(2)->seconds();
    $this->actingAs($this->otherActor)->patchJson($url, ['enabled' => true, 'pdf' => true])->assertNotFound();
    $this->actingAs($this->actor)->patch($url, ['enabled' => true, 'pdf' => true])->assertRedirect();
    $this->travel(2)->seconds();
    $call = (string) Str::uuid();
    ($this->postCdr)($call, $box->id, 1, 1)->assertOk();
    $path = "$this->faxRoot/{$this->tenant->id}/{$box->id}/$call.tiff";
    File::put($path, "II*\0".str_repeat("\0", 20));
    $temp = null;
    Process::fake(function ($process) use ($path, &$temp) {
        expect($process->command[3])->toBe($path);
        $temp = $process->command[2];
        File::put($temp, "%PDF-1.4\n% Synthetic receipt\n");

        return Process::result();
    });
    auth()->forgetGuards();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('2 sent, 0 failed');
    $messages = Mail::getSymfonyTransport()->messages();
    expect($messages->first()->getOriginalMessage()->getAttachments())->toHaveCount(0)
        ->and($messages->last()->getOriginalMessage()->getAttachments())->toHaveCount(1)
        ->and($temp)->not->toBeFile();
    $this->artisan('nexvary:pbx:dispatch-fax-email')->expectsOutputToContain('0 sent, 0 failed');
});

it('scopes inboxes by department, tenant and explicit user restrictions', function () {
    $this->actingAs($this->actor);
    foreach (['North','South'] as $name) {
        $this->post(route('pbx.fax.store'), compact('name'))->assertRedirect();
    }
    $one = PbxFaxInbox::where('name', 'North')->sole();
    $two = PbxFaxInbox::where('name', 'South')->sole();
    $second = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole('admin');
    $a = (string) Str::uuid();
    $b = (string) Str::uuid();
    $this->tenant->update(['settings' => ['fax_limits' => [
        'memberships' => [$this->actor->id => $a, $second->id => $b],
        'inboxes' => [$one->id => $a, $two->id => $b]],
        'fax_permissions' => ['departments' => [$a => ['read'], $b => ['read','manage']],
            'users' => [$second->id => ['read']]]]]);
    $this->get(route('pbx.fax.show', $one))->assertOk();
    $this->get(route('pbx.fax.show', $two))->assertNotFound();
    $this->get(route('pbx.fax.download', [$one, Str::uuid()]))->assertForbidden();
    $this->actingAs($second)->get(route('pbx.fax.show', $one))->assertNotFound();
    $this->get(route('pbx.fax.show', $two))->assertOk();
    $this->post(route('pbx.fax.store'), ['name' => 'Extra'])->assertForbidden();
    $this->actingAs($this->otherActor)->get(route('pbx.fax.show', $one))->assertNotFound();
});
