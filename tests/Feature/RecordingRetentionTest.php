<?php

use App\Models\CallRecord;
use App\Models\RecordingDeletion;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/nx-retention-'.Str::uuid();
    config(['nexvary.installed' => true, 'nexvary.freeswitch.recordings_dir' => $this->root]);
    $this->tenant = Tenant::factory()->create();
    $this->foreign = Tenant::factory()->create();
    $this->owner = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->foreignOwner = User::factory()->create(['tenant_id' => $this->foreign->id]);
    $this->staff = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $role = Role::findOrCreate('admin', 'web');
    $this->owner->assignRole($role);
    $this->foreignOwner->assignRole($role);

    $this->makeRecording = function (Tenant $tenant, int $age) {
        $uuid = Str::uuid()->toString();
        $directory = "{$this->root}/{$tenant->id}";
        File::ensureDirectoryExists($directory, 0700);
        $path = "{$directory}/{$uuid}.wav";
        file_put_contents($path, 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1));

        return CallRecord::create([
            'tenant_id' => $tenant->id,
            'uuid' => $uuid,
            'recording_path' => $path,
            'direction' => 'inbound',
            'caller_id_number' => '1001',
            'destination_number' => '1002',
            'started_at' => now()->subDays($age)->subMinute(),
            'ended_at' => now()->subDays($age),
        ]);
    };
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('applies tenant retention before file cleanup and keeps an idempotent audit entry', function () {
    $expired = ($this->makeRecording)($this->tenant, 40);
    $recent = ($this->makeRecording)($this->tenant, 20);
    $foreign = ($this->makeRecording)($this->foreign, 40);

    $this->actingAs($this->staff)->patchJson(route('call_center.recordings.retention'), ['days' => 30])->assertForbidden();
    $this->actingAs($this->owner)->patch(route('call_center.recordings.retention'), ['days' => 30])->assertRedirect();
    $this->get(route('call_center.recordings.media', $expired))->assertNotFound();
    $this->get(route('call_center.recordings.media', $recent))->assertOk();
    $this->get(route('call_center.recordings.media', $recent), ['Range' => 'bytes=0-3'])
        ->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-3/48');
    expect(File::exists($expired->recording_path))->toBeTrue();

    $this->artisan('nexvary:pbx:purge-recordings')->assertSuccessful();
    $this->artisan('nexvary:pbx:purge-recordings')->assertSuccessful();
    $audit = RecordingDeletion::sole();
    expect(File::exists($expired->recording_path))->toBeFalse()
        ->and(File::exists($recent->recording_path))->toBeTrue()
        ->and(File::exists($foreign->recording_path))->toBeTrue()
        ->and($expired->fresh()->recording_path)->toBeNull()
        ->and($audit->record_id)->toBe($expired->id)
        ->and($audit->reason)->toBe('retention')
        ->and($audit->requested_by)->toBeNull()
        ->and($audit->attempts)->toBe(1)
        ->and($audit->completed_at)->not->toBeNull();
});

it('audits authorized deletion and retries safe removal without following a symlink', function () {
    $record = ($this->makeRecording)($this->tenant, 0);
    $path = $record->recording_path;
    $outside = "{$this->root}/protected.wav";
    rename($path, $outside);
    symlink($outside, $path);
    $url = route('call_center.recordings.delete', $record);

    $this->actingAs($this->staff)->deleteJson($url)->assertForbidden();
    $this->actingAs($this->foreignOwner)->deleteJson($url)->assertNotFound();
    $this->assertDatabaseCount('recording_deletions', 0);
    $this->assertDatabaseHas('call_records', ['id' => $record->id, 'recording_path' => $path]);
    expect(is_link($path))->toBeTrue()->and(File::exists($outside))->toBeTrue();
    $this->actingAs($this->owner)->deleteJson($url)->assertAccepted()->assertJson(['status' => 'pending']);
    $this->get(route('call_center.recordings.media', $record))->assertNotFound();
    $this->artisan('nexvary:pbx:purge-recordings')->assertFailed();

    $audit = RecordingDeletion::sole();
    expect($audit->requested_by)->toBe($this->owner->id)
        ->and($audit->reason)->toBe('manual')
        ->and($audit->last_failed_at)->not->toBeNull()
        ->and($audit->completed_at)->toBeNull()
        ->and(File::exists($outside))->toBeTrue()
        ->and($record->fresh()->recording_path)->toBe($path);

    unlink($path);
    $this->artisan('nexvary:pbx:purge-recordings')->assertSuccessful();
    $this->deleteJson($url)->assertOk()->assertJson(['status' => 'deleted']);
    expect($audit->fresh()->attempts)->toBe(2)
        ->and($audit->fresh()->completed_at)->not->toBeNull()
        ->and(File::exists($outside))->toBeTrue()
        ->and($record->fresh()->recording_path)->toBeNull();
});


it('matches web recording controls to media authorization without exposing storage paths', function () {
    $record = ($this->makeRecording)($this->tenant, 0);
    $foreign = ($this->makeRecording)($this->foreign, 0);
    $listing = route('call_center.recordings');
    $media = route('call_center.recordings.media', $record);
    $before = $this->tenant->fresh()->settings;
    $switch = $this->mock(\App\Services\PBX\FreeSwitchService::class);
    $switch->shouldNotReceive('connect', 'api', 'bgapi');

    $this->actingAs($this->staff)->get($listing)->assertInertia(fn ($page) => $page
        ->where('can_access_media', false)->where('recording_retention_days', null)
        ->where('recording_consent', null)->has('records.data', 1)
        ->where('records.data.0.id', $record->id)->missing('records.data.0.recording_path'));
    $this->getJson($media)->assertForbidden();
    $this->patchJson(route('call_center.recordings.retention'), ['days' => 1])->assertForbidden();
    $this->actingAs($this->foreignOwner)->getJson($media)->assertNotFound();
    $this->assertTrue($this->tenant->fresh()->settings === $before);
    $this->assertDatabaseCount('recording_deletions', 0);
    expect(File::exists($record->recording_path))->toBeTrue()
        ->and(File::exists($foreign->recording_path))->toBeTrue();

    $this->actingAs($this->owner)->get($listing)->assertInertia(fn ($page) => $page
        ->where('can_access_media', true)->has('records.data', 1)
        ->where('records.data.0.id', $record->id)->missing('records.data.0.recording_path'));
    $this->get($media, ['Range' => 'bytes=0-3'])->assertStatus(206)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('call_center.recordings.media', [$record, 'download' => 1]))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename='.$record->uuid.'.wav');
    $this->getJson(route('call_center.recordings.media', $foreign))->assertNotFound();
});

it('isolates holds and blocks manual and automated removal without extending playback access', function () {
    $call = ($this->makeRecording)($this->tenant, 40);
    $url = route('call_center.recordings.hold', $call);
    $this->actingAs($this->staff)->patchJson($url, ['enabled' => true])->assertForbidden();
    $this->actingAs($this->foreignOwner)->patchJson($url, ['enabled' => true])->assertNotFound();
    $this->actingAs($this->owner)->patch($url, ['enabled' => true])->assertRedirect();
    $this->deleteJson(route('call_center.recordings.delete', $call))->assertStatus(409);
    $this->patch(route('call_center.recordings.retention'), ['days' => 30])->assertRedirect();
    $this->artisan('nexvary:pbx:purge-recordings')->assertSuccessful();
    expect(is_file($call->recording_path))->toBeTrue();
    $this->get(route('call_center.recordings.media', $call))->assertNotFound();
    $this->patch($url, ['enabled' => false])->assertRedirect();
    $this->assertDatabaseHas('recording_access_events', ['record_id' => $call->id, 'action' => 'release']);
    $this->artisan('nexvary:pbx:purge-recordings')->assertSuccessful();
    expect(is_file($call->recording_path))->toBeFalse();
});

it('filters recordings and exports only a complete authorized selection with per-record auditing', function () {
    $first = ($this->makeRecording)($this->tenant, 1);
    $second = ($this->makeRecording)($this->tenant, 10);
    $foreign = ($this->makeRecording)($this->foreign, 1);
    $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
    $url = '/call-center/recordings';
    $this->actingAs($this->owner)->get($url.'?number=1001&uuid='.$first->uuid)->assertInertia(fn ($page) => $page
        ->has('records.data', 1)->where('records.data.0.id', $first->id)->missing('records.data.0.recording_path'));
    $this->get($url.'?from='.now()->subDays(5)->toDateString())->assertInertia(fn ($page) => $page->has('records.data', 1));
    $this->get($url.'?number=1003')->assertInertia(fn ($page) => $page->has('records.data', 0));
    $first->update(['duration_seconds' => 45]);
    $foreign->update(['duration_seconds' => 45]);
    $second->update(['duration_seconds' => 0, 'direction' => 'outbound']);
    $this->get($url.'?direction=inbound&min_seconds=45&max_seconds=45')->assertInertia(fn ($page) => $page
        ->has('records.data', 1)->where('records.data.0.id', $first->id));
    $this->get($url.'?direction=outbound&max_seconds=0')->assertInertia(fn ($page) => $page
        ->has('records.data', 1)->where('records.data.0.id', $second->id));
    $this->getJson($url.'?min_seconds=5&max_seconds=4&direction=other')->assertUnprocessable()
        ->assertJsonValidationErrors(['direction', 'max_seconds']);
    $url .= '/archive';
    $ids = [$first->id, $second->id];
    $this->actingAs($this->staff)->postJson($url, compact('ids'))->assertForbidden();
    $this->actingAs($this->owner)->postJson($url, ['ids' => [$first->id, $foreign->id]])->assertNotFound();
    $this->postJson($url, ['ids' => [$first->id, $first->id]])->assertUnprocessable();
    $this->assertDatabaseCount('recording_access_events', 0);
    $result = $this->postJson($url, compact('ids'))->assertOk()->assertDownload('recordings.zip');
    $file = $result->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive();
    try {
        expect($zip->open($file))->toBeTrue()->and($zip->numFiles)->toBe(2);
        foreach ($ids as $id) {
            expect($zip->getFromName($id.'.wav'))->toStartWith('RIFF');
            $this->assertDatabaseHas('recording_access_events', ['record_id' => $id, 'action' => 'download']);
        }
        $zip->close();
    } finally {
        @unlink($file);
    }
});

it('serves the synthetic CDR tone once and refuses empty, ambiguous or damaged audio before auditing playback', function () {
    $secret = Str::random(48);
    config(['nexvary.freeswitch.cdr_secret' => $secret]);
    $domain = \App\Models\Domain::create(['tenant_id' => $this->tenant->id, 'name' => 'tone.pbx.test', 'type' => 'sip', 'enabled' => true]);
    $uuid = (string) Str::uuid();
    $dir = "{$this->root}/{$this->tenant->id}";
    File::ensureDirectoryExists($dir, 0700);
    $path = "$dir/$uuid.wav";
    $encoded = rawurlencode($path);
    $xml = <<<XML
    <cdr><variables>
    <uuid>{$uuid}</uuid><direction>inbound</direction><domain_name>{$domain->name}</domain_name>
    <start_epoch>1795944952</start_epoch><answer_epoch>1795944952</answer_epoch><end_epoch>1795944953</end_epoch>
    <duration>1</duration><billsec>1</billsec><caller_id_number>1001</caller_id_number>
    <destination_number>1002</destination_number><record_path>{$encoded}</record_path>
    </variables></cdr>
    XML;
    for ($i = 0; $i < 2; $i++) {
        $this->call('POST', route('webhooks.freeswitch.cdr'), server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
        ], content: $xml)->assertOk();
    }
    $call = CallRecord::forTenant($this->tenant->id)->sole();
    expect($call->uuid)->toBe($uuid)->and($call->recording_path)->toBe($path);
    $media = route('call_center.recordings.media', $call);
    // One second, 1 kHz at 8 kHz sample rate.
    $pcm = str_repeat(pack('v*', 0, 8485, 12000, 8485, 0, -8485, -12000, -8485), 1000);
    $fmt = 'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16);
    $data = fn (string $bytes) => 'data'.pack('V', strlen($bytes)).$bytes;
    $wave = fn (string $chunks) => 'RIFF'.pack('V', strlen($fmt.$chunks)).$fmt.$chunks;
    $audio = $wave($data($pcm));
    $this->actingAs($this->owner);
    foreach ([$wave($data('')), $wave($data(str_repeat("\0", 16000))), $wave($data($pcm).$data($pcm)),
        substr_replace($audio, pack('v', 65535), 20, 2), substr($audio, 0, -1), $wave($data($pcm).'JUNK'.pack('V', 12).'x')] as $bad) {
        file_put_contents($path, $bad);
        $this->get($media)->assertNotFound();
    }
    $this->assertDatabaseCount('recording_access_events', 0);
    file_put_contents($path, $audio);
    $this->actingAs($this->foreignOwner)->get($media)->assertNotFound();
    $response = $this->actingAs($this->owner)->get($media)->assertOk()->assertHeader('Content-Type', 'audio/wav');
    ob_start();
    $response->baseResponse->sendContent();
    $received = ob_get_clean();
    expect(hash('sha256', $received))->toBe(hash('sha256', $audio));
    $this->assertDatabaseHas('recording_access_events', ['record_id' => $call->id, 'action' => 'stream', 'actor_id' => $this->owner->id]);
});

it('seals completed audio, restores it with the application key and rejects swaps, tampering and plaintext downgrade', function () {
    $call = ($this->makeRecording)($this->tenant, 1);
    $foreign = ($this->makeRecording)($this->foreign, 1);
    $path = $call->recording_path;
    $sound = str_repeat(pack('vv', 1, 2), 35000);
    file_put_contents($path, 'RIFF'.pack('V', 36 + strlen($sound)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
        .'data'.pack('V', strlen($sound)).$sound);
    $original = file_get_contents($path);
    $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
    $sealed = file_get_contents($path);
    expect($sealed)->toStartWith("NXREC01\n")->not->toContain('RIFF');
    expect($call->refresh()->recording_sealed_at)->not->toBeNull();
    expect($call->recording_key_id)->toMatch("/^[a-f0-9]{32}$/")->and($call->toArray())->not->toHaveKey("recording_key_id");
    $media = route('call_center.recordings.media', $call);
    $this->actingAs($this->foreignOwner)->get($media)->assertNotFound();
    $this->actingAs($this->staff)->get($media)->assertForbidden();
    $this->actingAs($this->owner)->get($media, ['Range' => 'bytes=0-3'])->assertStatus(206);
    foreach ([$original, substr($sealed, 0, -1), file_get_contents($foreign->recording_path)] as $bad) {
        file_put_contents($path, $bad);
        $this->get($media)->assertNotFound();
    }
    file_put_contents($path, $sealed);
    $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
    $restored = app(\App\Services\PBX\RecordingService::class)->pathForPlayback($call);
    expect(file_get_contents($restored))->toBe($original);
});

it('withholds decodable audio until the call ends and recovers a seal interrupted before commit', function () {
    $call = ($this->makeRecording)($this->tenant, 1);
    $call->forceFill(['ended_at' => null])->save();
    $path = $call->recording_path;
    $original = file_get_contents($path);
    $media = route('call_center.recordings.media', $call);
    $this->actingAs($this->owner)->get($media, ['Range' => 'bytes=0-3'])->assertNotFound();
    $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
    expect(file_get_contents($path))->toBe($original);
    $call->forceFill(['ended_at' => now()->subDay()])->save();
    $lock = fopen($path, 'rb');
    try {
        expect(flock($lock, LOCK_EX | LOCK_NB))->toBeTrue();
        expect(fn () => app(\App\Services\PBX\RecordingVault::class)->seal($call, $path))
            ->toThrow(RuntimeException::class, 'Recording not ready');
        expect(file_get_contents($path))->toBe($original);
    } finally {
        fclose($lock);
    }
    // The atomic replacement succeeded, but the database transaction did not commit.
    app(\App\Services\PBX\RecordingVault::class)->seal($call, $path);
    $cipher = file_get_contents($path);
    expect($call->refresh()->recording_sealed_at)->toBeNull();
    $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
    expect($call->refresh()->recording_sealed_at)->not->toBeNull()
        ->and(file_get_contents($path))->toBe($cipher);
    $this->actingAs($this->foreignOwner)->get($media)->assertNotFound();
    $this->actingAs($this->owner)->get($media)->assertOk();
    expect(file_get_contents(app(\App\Services\PBX\RecordingService::class)->pathForPlayback($call)))->toBe($original);
});

it('requires an authorized recovery key and preserves stereo G.711 samples after key rotation', function () {
    $call = ($this->makeRecording)($this->tenant, 1);
    $path = $call->recording_path;
    $audio = str_repeat("\xff\x8e\x90\x7f", 4000);
    $chunks = 'WAVEfmt '.pack('VvvVVvvv', 18, 7, 2, 8000, 16000, 2, 8, 0)
        .'fact'.pack('VV', 4, 8000).'data'.pack('V', strlen($audio)).$audio;
    $wave = 'RIFF'.pack('V', strlen($chunks)).$chunks;
    file_put_contents($path, $wave);
    $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
    $media = route('call_center.recordings.media', $call);
    $original = app('encrypter');
    $rotated = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
    try {
        \Illuminate\Support\Facades\Crypt::swap($rotated);
        $vault = app(\App\Services\PBX\RecordingService::class);
        expect(fn () => $vault->pathForPlayback($call->refresh()))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $rotated->previousKeys([$original->getKey()]);
        $recovered = $vault->pathForPlayback($call);
        expect(file_get_contents($recovered))->toBe($wave)
            ->and(fileperms($recovered) & 0777)->toBe(0600);
        $this->actingAs($this->foreignOwner)->get($media)->assertNotFound();
        $this->actingAs($this->owner)->get($media)->assertOk();
    } finally {
        \Illuminate\Support\Facades\Crypt::swap($original);
    }
});

if (getenv('CX_CAPTURE_DIR')) {
    it('decodes restored switch media through the authenticated playback endpoint', function (string $file, string $codec) {
        $source = getenv('CX_CAPTURE_DIR').'/'.$file;
        $call = ($this->makeRecording)($this->tenant, 1);
        $path = $call->recording_path;
        $bytes = file_get_contents($source);
        file_put_contents($path, $bytes);
        $this->artisan('nexvary:pbx:seal-recordings')->assertSuccessful();
        expect(file_get_contents($path))->not->toBe($bytes);
        $copy = file_get_contents($path);
        unlink($path);
        file_put_contents($path, $copy);
        $media = route('call_center.recordings.media', $call);
        $this->actingAs($this->foreignOwner)->get($media)->assertNotFound();
        $response = $this->actingAs($this->owner)->get($media)->assertOk()->assertHeader('Content-Type', 'audio/wav');
        ob_start();
        $response->baseResponse->sendContent();
        $received = ob_get_clean();
        expect(hash('sha256', $received))->toBe(hash('sha256', $bytes));
        $restored = $this->root.'/restored.wav';
        file_put_contents($restored, $received);
        $info = new Symfony\Component\Process\Process(['ffprobe', '-v', 'error', '-show_streams', '-of', 'json', $restored]);
        $stream = json_decode($info->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR)['streams'][0];
        expect($stream['codec_name'])->toBe($codec)->and($stream['channels'])->toBe(1)
            ->and($stream['sample_rate'])->toBe('8000')->and((float) $stream['duration'])->toBeBetween(1.9, 2.2);
        $decode = new Symfony\Component\Process\Process(['ffmpeg', '-v', 'error', '-i', $restored, '-f', 's16le', '-']);
        $samples = unpack('v*', $decode->mustRun()->getOutput());
        $crossings = 0;
        $previous = false;
        foreach ($samples as $sample) {
            $positive = $sample > 0 && $sample < 32768;
            if (!$previous && $positive) {
                $crossings++;
            }
            $previous = $positive;
        }
        expect($crossings)->toBeBetween(1850, 2150);
    })->with([['pcm.wav', 'pcm_s16le'], ['mulaw.wav', 'pcm_mulaw']]);
}

if (getenv('CX_MINIO_ISOLATED') === 'yes') {
    it('recovers encrypted replica after outage and retries retention only after storage returns', function () {
        $service = app(\App\Services\PBX\RecordingService::class);
        $call = ($this->makeRecording)($this->tenant, 1);
        $path = $call->recording_path;
        $original = hash_file('sha256', $path);
        $service->seal($call);
        $sealed = hash_file('sha256', $path);
        $signal = function (string $state) {
            $dir = getenv('CX_MINIO_RUN');
            file_put_contents("$dir/$state", '');
            for ($i = 0; $i < 200; $i++) {
                if (file_exists("$dir/$state.ok")) {
                    return;
                }
                usleep(100000);
            }
            throw new RuntimeException('MinIO harness timeout');
        };
        $signal('down');
        expect(fn () => $service->replicate($call))->toThrow(RuntimeException::class);
        expect($call->refresh()->replica_verified_at)->toBeNull()->and(hash_file('sha256', $path))->toBe($sealed);
        $signal('up');
        $this->artisan('nexvary:pbx:lab-replica', ['tenant' => $call->tenant_id, 'uuid' => $call->uuid])->assertSuccessful();
        expect($call->refresh()->replica_verified_at)->not->toBeNull()->and($call->sealed_replica_sha256)->toBe($sealed);
        $service->replicate($call);
        unlink($path);
        $password = config('nexvary.recording_lab.password');
        config(['nexvary.recording_lab.password' => str_repeat('x', 32)]);
        expect(fn () => $service->replicate($call, true))->toThrow(RuntimeException::class);
        expect(file_exists($path))->toBeFalse();
        config(['nexvary.recording_lab.password' => $password]);
        $service->replicate($call, true);
        expect(hash_file('sha256', $path))->toBe($sealed);
        $this->actingAs($this->foreignOwner)->get(route('call_center.recordings.media', $call))->assertNotFound();
        $media = $service->pathForPlayback($call);
        expect(hash_file('sha256', $media))->toBe($original);
        $service->saveRetention($this->tenant, 30);
        $this->travel(31)->days();
        $deletion = $service->requestDeletion($this->tenant->id, $call->id, null);
        $signal('stop');
        expect($service->completeDeletion($deletion))->toBeFalse()->and(is_file($path))->toBeTrue();
        $signal('restart');
        expect($service->completeDeletion($deletion))->toBeTrue()->and(file_exists($path))->toBeFalse();
        expect(fn () => app(\App\Services\PBX\RecordingReplica::class)->restore($call, $path))->toThrow(RuntimeException::class);
    });
}
