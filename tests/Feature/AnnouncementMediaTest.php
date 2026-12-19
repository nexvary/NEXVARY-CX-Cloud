<?php

use App\Models\PbxAnnouncement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\Flow\FlowCompiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/nexvary-announcement-'.Str::uuid();
    File::ensureDirectoryExists($this->root, 0770);
    config([
        'nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false,
        'nexvary.freeswitch.announcements_dir' => $this->root,
    ]);
    $this->tenant = Tenant::factory()->create();
    $this->foreign = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole($role);
    $this->otherAdmin = User::factory()->create(['tenant_id' => $this->foreign->id])->assignRole($role);
    $pcm = str_repeat("\x01\x00", 8000);
    $this->wave = 'RIFF'.pack('V', strlen($pcm) + 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
        .'data'.pack('V', strlen($pcm)).$pcm;
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('stores canonical WAV data privately and previews it only for the owner organization', function () {
    $name = 'مقدمة اختبار';
    $audio = UploadedFile::fake()->createWithContent('synthetic.wav', $this->wave);
    $this->actingAs($this->admin)->post(route('pbx.announcements.store'), [
        'name' => $name, 'audio' => $audio, 'tenant_id' => $this->foreign->id,
    ])->assertRedirect(route('pbx.announcements.index'));

    $entry = PbxAnnouncement::forTenant($this->tenant->id)->sole();
    $this->assertDatabaseCount('pbx_announcements', 1);
    expect($entry->duration_ms)->toBe(1000);
    $this->get(route('pbx.announcements.index'))->assertInertia(fn ($page) => $page
        ->component('PBX/Announcements/Index')->where('available', true)->has('announcements.data', 1)
        ->where('announcements.data.0.name', $name)->missing('announcements.data.0.sha256'));
    $path = "{$this->root}/{$this->tenant->id}/{$entry->id}.wav";
    expect(file_get_contents($path))->toBe($this->wave)
        ->and(fileperms($path) & 0777)->toBe(0660);

    $target = route('pbx.announcements.audio', $entry->id);
    $this->get($target, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Content-Type', 'audio/wav')->assertHeader('Content-Range', 'bytes 0-7/16044');
    $this->actingAs($this->otherAdmin)->get($target)->assertNotFound();
    $this->get(route('pbx.announcements.index'))->assertInertia(fn ($page) => $page->has('announcements.data', 0));

    $this->actingAs($this->admin);
    $outside = "{$this->root}/outside.wav";
    File::put($outside, $this->wave);
    File::put($path, substr_replace($this->wave, "\x7f", 100, 1));
    $this->get($target)->assertNotFound();
    unlink($path);
    symlink($outside, $path);
    $this->get($target)->assertNotFound();
});

it('rejects malformed audio, an unavailable root and cross-organization storage redirection', function () {
    $route = route('pbx.announcements.store');
    $this->actingAs($this->admin);
    $this->postJson($route, ['name' => 'Mislabeled', 'audio' => UploadedFile::fake()->createWithContent('x.wav', 'file contents')])
        ->assertUnprocessable()->assertJsonValidationErrors('audio');
    $this->postJson($route, ['name' => 'Invalid PCM', 'audio' => UploadedFile::fake()
        ->createWithContent('bad.wav', substr_replace($this->wave, "\x11", 20, 1))])
        ->assertUnprocessable()->assertJsonValidationErrors('audio');

    $audio = UploadedFile::fake()->createWithContent('fixture.wav', $this->wave);
    symlink($this->root, $this->root.'/'.$this->tenant->id);
    $this->postJson($route, ['name' => 'Redirected storage', 'audio' => $audio])->assertServiceUnavailable();
    config(['nexvary.freeswitch.announcements_dir' => $this->root.'/'.$this->tenant->id]);
    $this->postJson($route, ['name' => 'Missing storage', 'audio' => $audio])->assertServiceUnavailable();
    $this->assertDatabaseCount('pbx_announcements', 0);
});


it('selects announcements only within the tenant and compiles playback before the selected next action', function () {
    $store = route('pbx.announcements.store');
    $base = '/pbx/flow-data';
    $this->actingAs($this->admin)->post($store, [
        'name' => 'Own clip', 'audio' => UploadedFile::fake()->createWithContent('own.wav', $this->wave),
    ])->assertRedirect();
    $own = PbxAnnouncement::forTenant($this->tenant->id)->sole();
    $this->actingAs($this->otherAdmin)->post($store, [
        'name' => 'Foreign clip', 'audio' => UploadedFile::fake()->createWithContent('foreign.wav', $this->wave),
    ])->assertRedirect();
    $foreign = PbxAnnouncement::forTenant($this->foreign->id)->sole();
    $this->actingAs($this->admin)->getJson($base.'/resources?type=announcement')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id)->assertJsonPath('data.0.label', 'Own clip');
    $flow = $this->postJson($base, ['name' => 'Announcement workflow'])->assertCreated()->json('id');
    $graph = ['version' => 1, 'start' => 'start', 'nodes' => [
        ['id' => 'start', 'type' => 'trigger', 'next' => 'clip'],
        ['id' => 'clip', 'type' => 'announcement', 'resource' => $foreign->id, 'next' => 'end'],
        ['id' => 'end', 'type' => 'hangup'],
    ]];
    $draft = fn (array $nodes) => ['version' => 1, 'name' => 'Announcement workflow', 'graph' => $nodes];
    $this->patchJson($base.'/'.$flow, $draft($graph))->assertUnprocessable()
        ->assertJsonValidationErrors('graph.nodes.1.resource');
    $graph['nodes'][1]['resource'] = $own->id;
    $this->patchJson($base.'/'.$flow, $draft($graph))->assertOk();
    $this->postJson($base.'/'.$flow.'/preview', [])->assertOk()
        ->assertJsonPath('path', ['start', 'clip', 'end'])->assertJsonPath('destination', 'hangup');

    $domain = $this->tenant->sipDomain();
    $operation = Str::uuid()->toString();
    $compiler = app(FlowCompiler::class);
    $xml = simplexml_load_string($compiler->compile($this->tenant->id, $domain, $flow, 2, $operation, $graph)['xml']);
    $entry = FlowCompiler::entry($flow);
    $media = "$this->root/{$this->tenant->id}/{$own->id}.wav";
    $actions = $xml->xpath("//extension[@name='$entry-clip']/condition/action");
    expect(array_map(fn ($a) => (string) $a['application'], $actions))->toBe(['answer', 'playback', 'transfer'])
        ->and((string) $actions[1]['data'])->toBe($media)
        ->and((string) $actions[2]['data'])->toBe("$entry-end XML $domain");

    unlink($media);
    expect(fn () => $compiler->compile($this->tenant->id, $domain, $flow, 2, $operation, $graph))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
