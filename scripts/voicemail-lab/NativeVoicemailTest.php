<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\Flow\FlowCompiler;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\VoicemailEmail;
use App\Services\PBX\VoicemailMailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;
use Tests\TestCase;

if (! is_file('/.dockerenv') || getenv('CX_VM_LAB') !== 'ephemeral' || getenv('DB_DATABASE') !== 'cx_vm_test'
    || getenv('DB_HOST') !== '/tmp' || getenv('DB_PORT') !== '55791') {
    throw new RuntimeException('Use scripts/voicemail-lab/run.sh');
}

uses(TestCase::class, RefreshDatabase::class);

// A dedicated ESL connection observes switch-generated events independently of CX's command socket.
function voicemailFrame($socket): array
{
    $headers = [];
    while (($line = fgets($socket, 4096)) !== false && trim($line) !== '') {
        [$key, $value] = explode(': ', trim($line), 2);
        $headers[$key] = $value;
    }
    if ($line === false) {
        throw new RuntimeException('No FreeSWITCH event before timeout');
    }
    if (isset($headers['Content-Length'])) {
        $length = (int) $headers['Content-Length'];
        expect($length)->toBeBetween(1, 65536);

        return json_decode(stream_get_contents($socket, $length), true, flags: JSON_THROW_ON_ERROR);
    }

    return $headers;
}

it('stores a SIP deposit, plays and emails the same signal once, and updates native MWI', function () {
    config(['mail.default' => 'array', 'nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false, 'nexvary.freeswitch.voicemail_email' => true]);
    $cap = (int) getenv('CX_VM_TEST_CAP');
    if ($cap) {
        config(['nexvary.freeswitch.voicemail_max_seconds' => $cap]);
    }
    $tenant = Tenant::factory()->create(['slug' => 'vm-lab']);
    $password = Str::random(32);
    $owner = User::factory()->create(['password' => bcrypt($password), 'tenant_id' => $tenant->id, 'email' => 'mailbox-owner@example.test'])
        ->assignRole(Role::findOrCreate('admin', 'web'));
    $box = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => '4101', 'voicemail_pin' => (string) random_int(100000, 999999), 'user_id' => $owner->id])->refresh();
    $this->actingAs($owner)->patch(route('pbx.voicemail.email', $box->id), ['enabled' => true, 'attach' => true])->assertRedirect();

    $ready = function () {
        $switch = FreeSwitchService::make();
        for ($attempt = 0; $attempt < 40; $attempt++) {
            $status = (string) $switch->api('sofia status');
            if (preg_match('/caller.*RUNNING/', $status) && preg_match('/recipient.*RUNNING/', $status)) {
                break;
            }
            sleep(1);
        }
        expect($attempt)->toBeLessThan(40);
        return $switch;
    };
    $switch = $ready();
    $root = '/usr/local/var/lib/freeswitch/storage/fs';
    $domain = $tenant->sipDomain();
    config(['nexvary.freeswitch.manage_tenant_xml' => true, 'nexvary.freeswitch.conf_dir' => $root]);
    (new FusionPbxConfigService($root))->writeExtensionConfig($box, Str::random(36), $domain);
    $name = 'Synthetic mailbox';
    $flow = $this->postJson('/pbx/flow-data', ['name' => $name])->assertCreated()->json('id');
    $url = '/pbx/flow-data/'.$flow;
    $graph = [
        'version' => 1, 'start' => 'start', 'nodes' => [
            ['id' => 'start', 'type' => 'trigger', 'next' => 'mailbox'],
            ['id' => 'mailbox', 'type' => 'voicemail', 'resource' => $box->id],
        ],
    ];
    $this->patchJson($url, ['version' => 1, 'name' => $name, 'graph' => $graph])->assertOk();
    $this->postJson($url.'/revisions', ['version' => 2])->assertOk();
    $this->postJson($url.'/publication', [
        'version' => 2, 'operation' => (string) Str::uuid(), 'rollback' => false, 'current_password' => $password,
    ])->assertOk()->assertJsonPath('state', 'applied');
    expect(trim($switch->api('user_data 4101@vm-lab.pbx var nexvary_extension_id')))->toBe($box->id);
    $subscribe = function () {
        $events = stream_socket_client('tcp://127.0.0.1:8021');
        stream_set_timeout($events, 165);
        expect(voicemailFrame($events)['Content-Type'])->toBe('auth/request');
        fwrite($events, 'auth '.config('nexvary.freeswitch.esl_password')."\n\n");
        expect(voicemailFrame($events)['Reply-Text'])->toStartWith('+OK');
        fwrite($events, "event json MESSAGE_WAITING\n\n");
        expect(voicemailFrame($events)['Reply-Text'])->toStartWith('+OK');
        $mwi = function (string $waiting, string $counts) use (&$events) {
            expect(voicemailFrame($events))->toMatchArray([
                'Event-Name' => 'MESSAGE_WAITING', 'MWI-Message-Account' => '4101@vm-lab.pbx',
                'MWI-Messages-Waiting' => $waiting, 'MWI-Voice-Message' => $counts,
            ]);
        };
        return [$events, $mwi];
    };
    [$events, $mwi] = $subscribe();
    $mailbox = app(VoicemailMailbox::class);
    expect($mailbox->messages($tenant, $box))->toBe([]);
    sleep(1); // consent must precede the switch's whole-second creation timestamp
    $result = $switch->api('originate {origination_caller_id_number=4102,send_silence_when_idle=-1,playback_timer_name=soft,timer_name=soft,absolute_codec_string=PCMU}'
        .'sofia/caller/'.FlowCompiler::entry($flow).'@127.0.0.1:5082 &playback(/usr/local/var/lib/freeswitch/storage/caller.wav)');
    expect(trim($result))->toStartWith('+OK');
    $mwi('yes', '1/0');
    $message = collect($mailbox->messages($tenant, $box))->sole();
    expect($message['read'])->toBeFalse()->and($message['caller_number'])->toBe('4102')
        ->and($message['duration_seconds'])->toBeGreaterThan(3);
    $id = $message['id'];
    $path = $mailbox->audioPath($tenant, $box, $id);
    $nativeDigest = hash_file("sha256", $path);
    $this->get(route('pbx.voicemail.show', $box->id))->assertInertia(fn ($page) => $page
        ->where('messages.0.id', $id)->where('messages.0.read', false)->missing('messages.0.path'));
    $audio = route('pbx.voicemail.audio', [$box->id, $id]);
    $response = $this->get($audio)->assertOk()->assertHeader('Content-Type', 'audio/wav')->assertHeader('Cache-Control', 'no-store, private');
    ob_start();
    $response->baseResponse->sendContent();
    $bytes = ob_get_clean();
    if ($cap) {
        $frames = new Process(['python3', '-c', <<<'PY'
import io, sys, wave
with wave.open(io.BytesIO(sys.stdin.buffer.read())) as clipped, wave.open(sys.argv[1]) as raw:
    assert raw.getparams()[:3] == clipped.getparams()[:3] == (1, 2, 8000)
    allowed = int(sys.argv[2]) * raw.getframerate()
    if sys.argv[3] == 'short':
        assert 3 * raw.getframerate() < raw.getnframes() < allowed
    else:
        assert raw.getnframes() == allowed
    assert raw.getnframes() == clipped.getnframes()
    assert raw.readframes(allowed) == clipped.readframes(allowed)
    print('V12 raw_frames=%d delivered_frames=%d rate=8000' % (raw.getnframes(), clipped.getnframes()))
PY, $path, (string) $cap, getenv('CX_VM_SHORT') === '1' ? 'short' : 'limit']);
        $frames->setInput($bytes)->mustRun();
        file_put_contents('/tmp/verified-frames', $frames->getOutput());
        expect($message['duration_seconds'])->toBeLessThanOrEqual($cap);
    } else {
        expect(hash('sha256', $bytes))->toBe(hash_file('sha256', $path));
    }
    $tone = new Process(['python3', '-c', <<<'PY'
import io, math, struct, sys, wave
with wave.open(io.BytesIO(sys.stdin.buffer.read())) as audio:
    assert audio.getparams()[:3] == (1, 2, 8000)
    audio.setpos(audio.getnframes() // 2)
    samples = struct.unpack('<8000h', audio.readframes(8000))
    def energy(f):
        return abs(sum(x * math.e ** (2j * math.pi * f * i / 8000) for i, x in enumerate(samples)))
    assert energy(770) > max(1e7, 10 * energy(440))
PY]);
    $tone->setInput($bytes)->mustRun();

    auth()->forgetGuards();
    $receiver = new Process(['python3', base_path('tests/fixtures/voicemail_smtp.py')]);
    $receiver->setTimeout(15)->start();
    try {
        expect($receiver->waitUntil(fn ($type, $text) => $type === 'out' && str_contains($text, "\n")))->toBeTrue();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => [
            'transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => (int) $receiver->getOutput(), 'timeout' => 5,
        ]]);
        $worker = app(VoicemailEmail::class);
        expect($worker->dispatch())->toBe(['sent' => 1, 'failed' => 0, 'unavailable' => 0]);
        expect($receiver->wait())->toBe(0)->and(trim($receiver->getOutput()))->toEndWith(hash('sha256', $bytes));
        expect($worker->dispatch())->toBe(['sent' => 0, 'failed' => 0, 'unavailable' => 0]);
    } finally {
        $receiver->stop(1);
    }
    $owner->forceFill(['mfa_enabled' => true, 'mfa_secret' => encrypt(bin2hex(random_bytes(16)))])->save();
    $mobile = $owner->createToken('synthetic lab', ['mobile', 'mobile.voicemail.manage'], now()->addMinutes(5))->plainTextToken;
    $base = '/api/mobile/v1/voicemail';
    $this->withToken($mobile)->getJson($base)->assertOk()->assertJsonPath('mailboxes.data.0.unread_count', 1);
    $this->getJson($base.'/'.$box->id)->assertOk()->assertJsonMissingPath('messages.0.path')
        ->assertJsonPath('messages.0.caller_number', '4102')->assertJsonPath('messages.0.caller_name', '4102')
        ->assertJsonPath('messages.0.id', $id)->assertJsonPath('messages.0.created_at', $message['created_at'])
        ->assertJsonPath('messages.0.duration_seconds', $message['duration_seconds']);
    $this->get($base.'/'.$box->id.'/'.$id.'/audio', ['Range' => 'bytes=0-7'])->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-7/'.strlen($bytes));
    $endpoint = $base.'/'.$box->id.'/'.$id;
    $this->patchJson($endpoint.'/folder', ['folder' => 'saved', 'revision' => $message['revision']])->assertOk();
    $mwi('no', '0/1');
    $this->getJson($base)->assertJsonPath('mailboxes.data.0.saved_count', 1)->assertJsonPath('mailboxes.data.0.unread_count', 0);
    $saved = $this->getJson($base.'/'.$box->id)->assertJsonPath('messages.0.folder', 'saved')->json('messages.0.revision');
    $this->patchJson($endpoint.'/read', ['read' => false, 'revision' => $message['revision']])->assertConflict();
    // Verify every mobile transition against native media before restarting the service.
    foreach (['archive', 'trash', 'inbox', 'saved'] as $folder) {
        $this->patchJson($endpoint.'/folder', ['folder' => $folder, 'revision' => $saved])->assertOk();
        $saved = $this->getJson($base.'/'.$box->id)->assertJsonPath('messages.0.folder', $folder)->json('messages.0.revision');
    }
    fclose($events);
    $switch->api('fsctl shutdown');
    for ($i = 0; $i < 30 && !file_exists($root.'/restarting'); $i++) {
        sleep(1);
    }
    expect($i)->toBeLessThan(30);
    $switch = $ready();
    [$events, $mwi] = $subscribe();
    app()->instance(FreeSwitchService::class, $switch);
    auth()->forgetGuards();
    $this->withToken($mobile)->getJson($base)->assertOk()->assertJsonPath('mailboxes.data.0.read_count', 0)
        ->assertJsonPath('mailboxes.data.0.saved_count', 1)->assertJsonPath('mailboxes.data.0.unread_count', 0);
    $this->getJson($base.'/'.$box->id)->assertJsonPath('messages.0.revision', $saved);
    $this->withoutToken();
    auth()->forgetGuards();
    $foreign = Tenant::factory()->create();
    Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => '4101']);
    $admin = User::factory()->create(['tenant_id' => $foreign->id])->assignRole('admin');
    $this->actingAs($admin)->get($audio)->assertNotFound();
    $read = route('pbx.voicemail.read', [$box->id, $id]);
    $this->actingAs($owner);
    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    $share = route('pbx.voicemail.share', $box->id);
    $shared = '/shared-voicemail/'.$box->id.'/'.$id;
    $this->patch($share, ['email' => $member->email, 'access' => 'listen'])->assertRedirect();
    $this->actingAs($member)->get($shared.'/audio', ['Range' => 'bytes=0-7'])->assertStatus(206);
    $this->patchJson($shared.'/folder', ['folder' => 'trash', 'revision' => $saved])->assertForbidden();
    $this->actingAs($owner)->patch($share, ['email' => $member->email, 'access' => 'revoke'])->assertRedirect();
    $this->actingAs($member)->get($shared.'/audio')->assertNotFound();
    $this->actingAs($owner);
    $move = route('pbx.voicemail.folder', [$box->id, $id]);
    $this->patch($move, ['folder' => 'archive', 'revision' => $saved])->assertRedirect();
    $this->deleteJson(route('pbx.voicemail.destroy', [$box->id, $id]), ['revision' => $saved])->assertConflict();
    foreach (['trash', 'inbox'] as $folder) {
        $current = app(VoicemailMailbox::class)->messages($tenant, $box)[0];
        $this->patch($move, ['folder' => $folder, 'revision' => $current['revision']])->assertRedirect();
        expect(app(VoicemailMailbox::class)->messages($tenant, $box)[0]['folder'])->toBe($folder);
    }
    expect(hash_file('sha256', $mailbox->audioPath($tenant, $box, $id)))->toBe($nativeDigest);
    $this->patch($read, ['read' => false])->assertRedirect();
    $mwi('yes', '1/0');
    $this->delete(route('pbx.voicemail.destroy', [$box->id, $id]))->assertRedirect();
    $mwi('no', '0/0');
    fclose($events);
    $this->get($audio)->assertNotFound();
    expect($mailbox->messages($tenant, $box))->toBe([]);
});
