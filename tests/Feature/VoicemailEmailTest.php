<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config([
        'nexvary.installed' => true,
        'nexvary.freeswitch.fusionpbx' => false,
        'nexvary.freeswitch.voicemail_email' => true,
        'mail.default' => 'array',
    ]);
    $this->tenant = Tenant::factory()->create();
    $this->box = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '4351']);
    $this->user = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'locale' => 'ar',
        'email' => 'mailbox-owner@example.test',
    ])->assignRole(Role::findOrCreate('admin', 'web'));
    $this->box->update(['user_id' => $this->user->id]);
    $this->target = route('pbx.voicemail.email', $this->box->id);
    $this->identity = $this->box->number.'@'.$this->tenant->sipDomain();
    $this->entry = function (string $id, int $time, int $read = 0): string {
        $domain = $this->tenant->sipDomain();

        return <<<XML
        <message><created_epoch>{$time}</created_epoch><read_epoch>{$read}</read_epoch>
        <username>4351</username><domain>{$domain}</domain><folder>inbox</folder>
        <path>/private/synthetic/notice.wav</path><uuid>{$id}</uuid><cid-name>Synthetic caller</cid-name>
        <cid-number>12025550100</cid-number><message-len>15</message-len></message>
        XML;
    };
});

it('delivers a private localized notice through the in-memory mail transport once after opt-in', function () {
    $this->freezeSecond();
    $earlier = Str::uuid()->toString();
    $alreadyRead = Str::uuid()->toString();
    $fresh = Str::uuid()->toString();
    $start = now()->timestamp;
    $xml = '<voicemail>'.($this->entry)($earlier, $start - 15).($this->entry)($alreadyRead, $start + 1, $start + 2)
        .($this->entry)($fresh, $start + 2).'</voicemail>';
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->identity.' xml')->times(3)->andReturn($xml);

    $this->actingAs($this->user)->patch($this->target, ['enabled' => true, 'email' => 'other@example.test'])->assertRedirect();
    $this->get(route('pbx.voicemail.show', $this->box->id))
        ->assertInertia(fn ($page) => $page->where('emailNotifications.enabled', true)->missing('emailNotifications.email'));
    auth()->forgetGuards();
    expect(auth()->user())->toBeNull();
    $this->travel(5)->seconds();
    $this->artisan('nexvary:pbx:dispatch-voicemail-email')->expectsOutputToContain('1 sent, 0 failed')->assertSuccessful();
    $this->artisan('nexvary:pbx:dispatch-voicemail-email')->expectsOutputToContain('0 sent, 0 failed')->assertSuccessful();
    $deliveries = Mail::getSymfonyTransport()->messages();
    expect($deliveries)->toHaveCount(1);
    $email = $deliveries->first()->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe($this->user->email)
        ->and($email->getSubject())->toBe(__('voicemail.email_subject', [], 'ar'))
        ->and($email->getTextBody())->toBe(__('voicemail.email_body', [], 'ar'))
        ->and($email->getAttachments())->toBe([]);
    $this->assertDatabaseHas('voicemail_email_deliveries', ['extension_id' => $this->box->id, 'message_id' => $fresh, 'state' => 'sent']);
    $this->assertDatabaseCount('voicemail_email_deliveries', 1);
});

it('requires the verified tenant mailbox owner and invalidates consent after verification or address changes', function () {
    $colleague = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole('admin');
    $otherTenant = Tenant::factory()->create();
    $otherBox = Extension::factory()->create(['tenant_id' => $otherTenant->id, 'number' => $this->box->number]);

    $this->actingAs($colleague)->patchJson($this->target, ['enabled' => true])->assertForbidden();
    $this->actingAs($this->user)->patchJson(route('pbx.voicemail.email', $otherBox->id), ['enabled' => true])->assertNotFound();
    $this->user->forceFill(['email_verified_at' => null])->save();
    $this->patchJson($this->target, ['enabled' => true])->assertForbidden();
    $this->user->forceFill(['email_verified_at' => now()])->save();
    $this->patch($this->target, ['enabled' => true])->assertRedirect();
    $this->user->update(['email' => 'new-address@example.test']);
    $this->mock(FreeSwitchService::class)->shouldNotReceive('api');
    $this->artisan('nexvary:pbx:dispatch-voicemail-email')->expectsOutputToContain('0 sent')->assertSuccessful();
    $this->patch($this->target, ['enabled' => false])->assertRedirect();
    $this->assertDatabaseCount('voicemail_email_preferences', 0);
});

it('keeps the same delivery claim when the transport fails and accepts opt-out while paused', function () {
    $this->freezeSecond();
    $id = Str::uuid()->toString();
    $xml = '<voicemail>'.($this->entry)($id, now()->timestamp + 2).'</voicemail>';
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->identity.' xml')->twice()->andReturn($xml);

    $this->actingAs($this->user)->patch($this->target, ['enabled' => true])->assertRedirect();
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('Synthetic transport exception'));
    $this->travel(5)->seconds();
    $this->artisan('nexvary:pbx:dispatch-voicemail-email')->expectsOutputToContain('0 sent, 1 failed')->assertFailed();
    $this->artisan('nexvary:pbx:dispatch-voicemail-email')->expectsOutputToContain('0 sent, 0 failed')->assertSuccessful();
    $this->assertDatabaseHas('voicemail_email_deliveries', ['message_id' => $id, 'state' => 'failed']);

    config(['nexvary.freeswitch.voicemail_email' => false]);
    $this->patchJson($this->target, ['enabled' => true])->assertServiceUnavailable();
    $this->patch($this->target, ['enabled' => false])->assertRedirect();
    $this->artisan('nexvary:pbx:dispatch-voicemail-email')->expectsOutputToContain('0 sent')->assertSuccessful();
});

it('binds future WAV attachments to separate mailbox consent and a verified recipient', function (bool $smtp) {
    $this->freezeSecond();
    // The voicemail flag is a database default, absent on a newly inserted model.
    $this->box->refresh();
    $this->tenant->refresh();
    $this->user->refresh();
    $root = sys_get_temp_dir().'/voice-email-'.Str::uuid();
    config(['nexvary.freeswitch.voicemail_dir' => $root]);
    $directory = $root.'/'.$this->tenant->sipDomain().'/4351';
    mkdir($directory, 0700, true);
    $receiver = null;
    try {
        $path = $directory.'/notice.wav';
        $wav = 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1);
        file_put_contents($path, $wav);
        $this->actingAs($this->user)->patch($this->target, ['enabled' => true])->assertRedirect();
        $mail = app(\App\Services\PBX\VoicemailEmail::class);
        expect($mail->attaches($this->tenant, $this->box, $this->user))->toBeFalse();
        $this->travel(10)->seconds();
        $this->patch($this->target, ['enabled' => true, 'attach' => true])->assertRedirect();
        expect($mail->enabled($this->tenant, $this->box, $this->user))->toBeTrue()
            ->and($mail->attaches($this->tenant, $this->box, $this->user))->toBeTrue();
        $entries = ($this->entry)((string) Str::uuid(), now()->timestamp - 1)
            .($this->entry)((string) Str::uuid(), now()->timestamp + 1);
        $xml = '<voicemail>'.str_replace('/private/synthetic/notice.wav', $path, $entries).'</voicemail>';
        $this->mock(FreeSwitchService::class)->shouldReceive('api')->with('vm_list '.$this->identity.' xml')->twice()->andReturn($xml);
        $this->travel(3)->seconds();
        if ($smtp) {
            $receiver = new \Symfony\Component\Process\Process(['python3', base_path('tests/fixtures/voicemail_smtp.py')]);
            $receiver->setTimeout(15)->start();
            expect($receiver->waitUntil(fn ($type, $text) => $type === 'out' && str_contains($text, "\n")))->toBeTrue();
            $port = (int) trim($receiver->getOutput());
            expect($port)->toBeGreaterThan(1023);
            config(['mail.default' => 'voicemail_loopback', 'mail.mailers.voicemail_loopback' => [
                'transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => $port, 'timeout' => 5,
            ]]);
        }
        // Resolve after binding the synthetic switch so this worker cannot use the actual ESL client.
        $worker = new \App\Services\PBX\VoicemailEmail(new \App\Services\PBX\VoicemailMailbox(app(FreeSwitchService::class)));
        expect($worker->dispatch())->toBe(['sent' => 1, 'failed' => 0, 'unavailable' => 0]);
        if ($smtp) {
            expect($receiver->wait())->toBe(0);
            expect(trim($receiver->getOutput()))->toEndWith(hash('sha256', $wav));
        } else {
            $message = Mail::getSymfonyTransport()->messages()->sole()->getOriginalMessage();
            expect($message->getAttachments())->toHaveCount(1)
                ->and($message->getAttachments()[0]->getBody())->toBe($wav);
        }
        $this->patch($this->target, ['enabled' => true, 'attach' => false])->assertRedirect();
        expect($mail->attaches($this->tenant, $this->box, $this->user))->toBeFalse();
    } finally {
        $receiver?->stop(1);
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
})->with(['in-memory' => [false], 'loopback SMTP' => [true]]);
