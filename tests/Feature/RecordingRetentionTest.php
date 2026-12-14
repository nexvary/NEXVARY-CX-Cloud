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
    $url = '/call-center/recordings';
    $this->actingAs($this->owner)->get($url.'?number=1001&uuid='.$first->uuid)->assertInertia(fn ($page) => $page
        ->has('records.data', 1)->where('records.data.0.id', $first->id)->missing('records.data.0.recording_path'));
    $this->get($url.'?from='.now()->subDays(5)->toDateString())->assertInertia(fn ($page) => $page->has('records.data', 1));
    $this->get($url.'?number=1003')->assertInertia(fn ($page) => $page->has('records.data', 0));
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
