<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false]);
    $role = Role::findOrCreate('admin', 'web');
    $this->tenant = Tenant::factory()->create();
    $this->foreign = Tenant::factory()->create();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole($role);
    $this->box = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '4101', 'voicemail_enabled' => true]);
    $this->other = Extension::factory()->create(['tenant_id' => $this->foreign->id, 'number' => '4101', 'voicemail_enabled' => true]);
    $this->message = Str::uuid()->toString();
    $this->own = $this->box->number.'@'.$this->tenant->sipDomain();
    $this->xml = function (string $domain): string {
        return <<<XML
        <voicemail><message><created_epoch>1796169600</created_epoch><read_epoch>0</read_epoch>
        <username>4101</username><domain>{$domain}</domain><folder>inbox</folder>
        <path>/private/synthetic/media.wav</path><uuid>{$this->message}</uuid><cid-name>Synthetic caller</cid-name>
        <cid-number>12025550100</cid-number><message-len>9</message-len></message></voicemail>
        XML;
    };
});

it('lists actual scoped counters and verifies deletion of only the selected mailbox message', function () {
    $mail = ($this->xml)($this->tenant->sipDomain());
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(4)->andReturn($mail, $mail, $mail, '<voicemail/>');
    $switch->shouldReceive('api')->with('vm_delete '.$this->own.' '.$this->message)->once()->andReturn('+OK');
    $box = route('pbx.voicemail.show', $this->box->id);

    $this->actingAs($this->admin)->get(route('pbx.voicemail.index'))->assertInertia(fn ($page) => $page
        ->component('PBX/Voicemail/Index')->has('mailboxes.data', 1)->where('mailboxes.data.0.message_count', 1)
        ->where('mailboxes.data.0.unread_count', 1)->where('unavailable', false));
    $this->get($box)->assertInertia(fn ($page) => $page->component('PBX/Voicemail/Messages')
        ->where('mailbox.id', $this->box->id)->where('messages.0.id', $this->message)
        ->where('messages.0.duration_seconds', 9)->where('messages.0.read', false)->missing('messages.0.path'));
    $this->get(route('pbx.voicemail.show', $this->other->id))->assertNotFound();
    $this->deleteJson(route('pbx.voicemail.destroy', [$this->other->id, $this->message]))->assertNotFound();
    $this->delete(route('pbx.voicemail.destroy', [$this->box->id, $this->message]))->assertRedirect($box)
        ->assertSessionHas('success', __('voicemail.deleted'));
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->admin->id, 'action' => 'voicemail.message.deleted']);
});

it('does not report an unconfirmed deletion or display a false zero when the mailbox is unavailable', function () {
    $mail = ($this->xml)($this->tenant->sipDomain());
    $unexpected = ($this->xml)($this->foreign->sipDomain());
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(4)->andReturn(false, $unexpected, $mail, $mail);
    $switch->shouldReceive('api')->with('vm_delete '.$this->own.' '.$this->message)->once()->andReturn(false);
    $this->actingAs($this->admin)->get(route('pbx.voicemail.index'))->assertInertia(fn ($page) => $page
        ->where('mailboxes.data.0.message_count', null)->where('mailboxes.data.0.unread_count', null)->where('unavailable', true));
    $this->get(route('pbx.voicemail.show', $this->box->id))->assertServiceUnavailable();
    $this->deleteJson(route('pbx.voicemail.destroy', [$this->box->id, $this->message]))->assertServiceUnavailable();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->admin->id, 'action' => 'voicemail.message.delete_requested']);
    $this->assertDatabaseMissing('audit_logs', ['user_id' => $this->admin->id, 'action' => 'voicemail.message.deleted']);
});

it('streams only a confirmed local mailbox WAV with byte ranges and guards the source path', function () {
    $base = sys_get_temp_dir().'/voicemail-audio-'.Str::uuid();
    $root = "$base/default";
    $path = "$root/{$this->tenant->sipDomain()}/4101/local-message.wav";
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
    config(['nexvary.freeswitch.voicemail_dir' => $root]);
    $wave = 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1);
    file_put_contents($path, $wave);
    $entry = ($this->xml)($this->tenant->sipDomain());
    $local = str_replace('/private/synthetic/media.wav', $path, $entry);
    $outside = "$base/other.wav";
    file_put_contents($outside, $wave);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(4)
        ->andReturn($local, str_replace('/private/synthetic/media.wav', $outside, $entry), $local, $local);
    $target = route('pbx.voicemail.audio', [$this->box->id, $this->message]);

    try {
        $this->actingAs($this->admin)->get($target, ['Range' => 'bytes=0-7'])
            ->assertStatus(206)->assertHeader('Content-Type', 'audio/wav')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Range', 'bytes 0-7/48');
        $this->get(route('pbx.voicemail.audio', [$this->other->id, $this->message]))->assertNotFound();
        $this->get($target)->assertNotFound();
        unlink($path);
        symlink($outside, $path);
        $this->get($target)->assertNotFound();
        unlink($path);
        link($outside, $path);
        $this->get($target)->assertNotFound();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($base);
    }
});

it('changes read state only for a selected voicemail and confirms the state afterward', function () {
    $unread = ($this->xml)($this->tenant->sipDomain());
    $read = str_replace('<read_epoch>0</read_epoch>', '<read_epoch>1796169601</read_epoch>', $unread);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(5)->andReturn($unread, $read, $read, $read, $unread);
    $switch->shouldReceive('api')->with('vm_read '.$this->own.' read '.$this->message)->once()->andReturn('+OK');
    $switch->shouldReceive('api')->with('vm_read '.$this->own.' unread '.$this->message)->once()->andReturn('+OK');
    $target = route('pbx.voicemail.read', [$this->box->id, $this->message]);
    $this->actingAs($this->admin)->patch($target, ['read' => true])->assertRedirect(route('pbx.voicemail.show', $this->box->id));
    $this->patch($target, ['read' => true])->assertRedirect();
    $this->patch($target, ['read' => false])->assertRedirect();
});

it('refuses listing and deletion when the switch repeats a message identity', function () {
    $mail = ($this->xml)($this->tenant->sipDomain());
    $other = str_replace([$this->message, 'media.wav'], [strtoupper($this->message), 'other.wav'], $mail);
    $duplicate = str_replace('</voicemail><voicemail>', '', $mail.$other);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->twice()->andReturn($duplicate);
    $this->actingAs($this->admin)->get(route('pbx.voicemail.show', $this->box->id))->assertServiceUnavailable();
    $this->deleteJson(route('pbx.voicemail.destroy', [$this->box->id, $this->message]))->assertServiceUnavailable();
    $this->assertDatabaseMissing('audit_logs', ['action' => 'voicemail.message.delete_requested']);
});

it('refuses conflicting message state before any mailbox mutation', function (string $field) {
    $mail = str_replace('</message>', $field.'</message>', ($this->xml)($this->tenant->sipDomain()));
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->once()->andReturn($mail);
    $this->actingAs($this->admin)->deleteJson(route('pbx.voicemail.destroy', [$this->box->id, $this->message]))
        ->assertServiceUnavailable();
    $this->assertDatabaseMissing('audit_logs', ['action' => 'voicemail.message.delete_requested']);
})->with(['<read_epoch>1796169601</read_epoch>', '<cid-number>other</cid-number>']);

it('excludes deleted mailboxes before querying the switch even with an old URL', function () {
    $this->box->forceFill(['deleted_at' => now()])->save();
    $this->mock(FreeSwitchService::class)->shouldNotReceive('api');
    $this->actingAs($this->admin)->get(route('pbx.voicemail.index'))->assertInertia(fn ($page) => $page
        ->has('mailboxes.data', 0));
    $this->get(route('pbx.voicemail.show', $this->box->id))->assertNotFound();
    $this->get(route('pbx.voicemail.audio', [$this->box->id, $this->message]))->assertNotFound();
    $this->patchJson(route('pbx.voicemail.read', [$this->box->id, $this->message]), ['read' => true])->assertNotFound();
    $this->deleteJson(route('pbx.voicemail.destroy', [$this->box->id, $this->message]))->assertNotFound();
});

it('refuses contradictory mailbox identity or media fields in a switch entry', function (string $field) {
    $xml = str_replace('</message>', "<$field>conflict</$field></message>", ($this->xml)($this->tenant->sipDomain()));
    $this->mock(FreeSwitchService::class)->shouldReceive('api')->with('vm_list '.$this->own.' xml')
        ->once()->andReturn($xml);
    $this->actingAs($this->admin)->getJson(route('pbx.voicemail.show', $this->box->id))->assertServiceUnavailable();
})->with(['domain', 'username', 'folder', 'uuid', 'path']);

it('guards fallback with managed identity and never expires unread messages', function () {
    $this->actingAs($this->admin);
    $this->box->forceFill(['enabled' => true, 'dnd_enabled' => false, 'forward_enabled' => false, 'follow_me_destinations' => null])->save();
    $mail = app(\App\Services\PBX\VoicemailMailbox::class);
    $xml = $mail->fallback($this->tenant, $this->box);
    expect(simplexml_load_string($xml))->not->toBeFalse();
    expect($xml)->toContain($this->box->id, 'USER_BUSY,NO_ANSWER,NO_USER_RESPONSE,USER_NOT_REGISTERED', 'default '.$this->tenant->sipDomain().' 4101');
    $policy = ['vm_fallback' => false, 'vm_prompt_id' => null, 'vm_retention_days' => 3, 'vm_max_messages' => 10];
    $this->patchJson(route('pbx.voicemail.policy', $this->other->id), $policy)->assertNotFound();
    $this->patch(route('pbx.voicemail.policy', $this->box->id), $policy)->assertRedirect();
    $this->travelTo(now()->addYears(2));
    $raw = ($this->xml)($this->tenant->sipDomain());
    $read = str_replace('<read_epoch>0', '<read_epoch>1796169700', $raw);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(4)->andReturn($raw, $read, $read, '<voicemail/>');
    $switch->shouldReceive('api')->with('vm_delete '.$this->own.' '.$this->message)->once()->andReturn('+OK');
    $this->artisan('nexvary:pbx:expire-voicemail')->assertSuccessful();
    $this->artisan('nexvary:pbx:expire-voicemail')->assertSuccessful();
});

it('rejects stale read and delete requests before issuing a switch command', function () {
    $unread = ($this->xml)($this->tenant->sipDomain());
    $read = str_replace('<read_epoch>0</read_epoch>', '<read_epoch>1796169601</read_epoch>', $unread);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(3)->andReturn($unread, $read, $read);
    $revision = app(\App\Services\PBX\VoicemailMailbox::class)->messages($this->tenant, $this->box)[0]['revision'];
    $args = [$this->box->id, $this->message];
    $this->actingAs($this->admin)->patchJson(route('pbx.voicemail.read', $args), ['read' => false, 'revision' => $revision])->assertConflict();
    $this->deleteJson(route('pbx.voicemail.destroy', $args), ['revision' => $revision])->assertConflict();
    $this->assertDatabaseMissing('audit_logs', ['action' => 'voicemail.message.delete_requested']);
});

it('saves, archives, trashes and restores without reviving stale revisions or deleting audio', function () {
    $raw = ($this->xml)($this->tenant->sipDomain());
    $read = str_replace('<read_epoch>0', '<read_epoch>1796169610', $raw);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->andReturn($raw, $raw, $read);
    $switch->shouldReceive('api')->with('vm_read '.$this->own.' read '.$this->message)->once()->andReturn('+OK');
    $service = app(\App\Services\PBX\VoicemailMailbox::class);
    $lookup = fn () => $service->messages($this->tenant, $this->box)[0];
    $old = $lookup()['revision'];
    $args = [$this->box->id, $this->message];
    $move = route('pbx.voicemail.folder', $args);
    $this->actingAs($this->admin);
    $this->patchJson(route('pbx.voicemail.folder', [$this->other->id, $this->message]), ['folder' => 'saved', 'revision' => $old])->assertNotFound();
    $this->patchJson($move, ['folder' => 'trash'])->assertUnprocessable();
    $this->patchJson($move, ['folder' => 'saved', 'revision' => $old])->assertRedirect();
    $saved = $lookup();
    expect($saved['folder'])->toBe('saved')->and($saved['read'])->toBeTrue();
    $this->patchJson($move, ['folder' => 'trash', 'revision' => $old])->assertConflict();
    $this->deleteJson(route('pbx.voicemail.destroy', $args))->assertConflict();
    foreach (['archive', 'trash', 'inbox', 'saved'] as $folder) {
        $this->patchJson($move, ['folder' => $folder, 'revision' => $lookup()['revision']])->assertRedirect();
        expect($lookup()['folder'])->toBe($folder);
    }
    $this->patchJson($move, ['folder' => 'trash', 'revision' => $saved['revision']])->assertConflict();
    $this->assertDatabaseCount('voicemail_folders', 1);
});

it('checks the shared mailbox grant at every read, management and audio request', function () {
    $member = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $foreign = User::factory()->create(['tenant_id' => $this->foreign->id]);
    $url = '/shared-voicemail/'.$this->box->id;
    $share = '/pbx/voicemail/'.$this->box->id.'/share';
    $grant = ['email' => $member->email, 'access' => 'listen'];
    $this->actingAs($member)->get($url)->assertNotFound();
    $this->patchJson($share, $grant)->assertForbidden();
    $this->actingAs($this->admin)->patchJson($share, ['email' => $foreign->email] + $grant)->assertUnprocessable();
    $this->patch($share, $grant)->assertRedirect();
    $unread = ($this->xml)($this->tenant->sipDomain());
    $read = str_replace('>0</read_epoch>', '>1796169610</read_epoch>', $unread);
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->times(3)->andReturn($unread, $unread, $read);
    $switch->shouldReceive('api')->with('vm_read '.$this->own.' read '.$this->message)->once()->andReturn('+OK');
    $this->actingAs($member)->get('/shared-voicemail')->assertInertia(fn ($p) => $p->has('boxes', 1));
    $view = $this->get($url)->assertInertia(fn ($p) => $p->where('manage', false)->missing('policy')->missing('mailbox.voicemail_pin'));
    $move = $url.'/'.$this->message.'/folder';
    $data = ['folder' => 'saved', 'revision' => $view->inertiaProps('messages.0.revision')];
    $this->patchJson($move, $data)->assertForbidden();
    $this->actingAs($this->admin)->patch($share, ['access' => 'manage'] + $grant)->assertRedirect();
    $this->actingAs($member)->patch($move, $data)->assertRedirect($url);
    $this->actingAs($this->admin)->patch($share, ['access' => 'revoke'] + $grant)->assertRedirect();
    $this->actingAs($member)->get($url)->assertNotFound();
    $this->get($url.'/'.$this->message.'/audio')->assertNotFound();
    $this->patchJson($move, $data)->assertNotFound();
    $this->get('/shared-voicemail')->assertInertia(fn ($p) => $p->has('boxes', 0));
});

it('enforces the configured WAV duration on ranges and downloads without mutating native media', function () {
    $root = sys_get_temp_dir().'/cx-limited-'.Str::uuid();
    $path = "$root/{$this->tenant->sipDomain()}/4101/message.wav";
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
    config(['nexvary.freeswitch.voicemail_dir' => $root, 'nexvary.freeswitch.voicemail_max_seconds' => '8']);
    $pcm = str_repeat("\x01\x02", 71840);
    $body = 'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($pcm)).$pcm;
    $raw = 'RIFF'.pack('V', strlen($body)).$body;
    file_put_contents($path, $raw);
    $entry = str_replace('/private/synthetic/media.wav', $path, ($this->xml)($this->tenant->sipDomain()));
    $switch = $this->mock(FreeSwitchService::class);
    $switch->shouldReceive('api')->with('vm_list '.$this->own.' xml')->twice()->andReturn($entry);
    $target = route('pbx.voicemail.audio', [$this->box->id, $this->message]);
    try {
        $this->actingAs($this->admin)->get($target, ['Range' => 'bytes=0-7'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-7/128044');
        $response = $this->get($target.'?download=1')->assertOk()->assertHeader('Content-Length', '128044');
        ob_start();
        $response->baseResponse->sendContent();
        $bytes = ob_get_clean();
        expect(substr($bytes, 44))->toBe(substr($pcm, 0, 128000))
            ->and(hash_file('sha256', $path))->toBe(hash('sha256', $raw));
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
});

it('previews two greetings and keeps the working version after a damaged replacement', function () {
    $root = sys_get_temp_dir().'/vm-clips-'.Str::uuid();
    mkdir($root, 0700);
    config(['nexvary.freeswitch.announcements_dir' => $root]);
    try {
        $this->actingAs($this->admin);
        $this->box->forceFill(['enabled' => true, 'dnd_enabled' => false, 'forward_enabled' => false, 'follow_me_destinations' => null])->save();
        $clips = [];
        foreach ([1, 2, 3] as $n) {
            $pcm = str_repeat(pack('v', $n), 16000);
            $wave = 'RIFF'.pack('V', strlen($pcm) + 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16)
                .'data'.pack('V', strlen($pcm)).$pcm;
            $this->post(route('pbx.announcements.store'), ['name' => "Version $n",
                'audio' => \Illuminate\Http\UploadedFile::fake()->createWithContent('greeting.wav', $wave)])->assertRedirect();
            $clip = \App\Models\PbxAnnouncement::forTenant($this->tenant->id)->where('name', "Version $n")->sole();
            $clips[] = $clip;
            $this->get(route('pbx.announcements.audio', $clip->id))->assertOk()->assertHeader('Content-Type', 'audio/wav');
        }
        $switch = $this->mock(\App\Services\PBX\FusionPbxConfigService::class);
        $switch->shouldReceive('reconcileMailbox')->times(3)->andReturnUsing(function ($extension, $domain, $xml) {
            expect($xml)->toContain('vm_skip_greeting=true', app(\App\Services\PBX\AnnouncementMedia::class)
                ->playback(\App\Models\PbxAnnouncement::forTenant($extension->tenant_id)->findOrFail($extension->vm_prompt_id)));
        });
        $apply = fn ($clip) => $this->patchJson(route('pbx.voicemail.policy', $this->box->id),
            ['vm_prompt_id' => $clip->id, 'vm_fallback' => true, 'vm_retention_days' => null, 'vm_max_messages' => null]);
        $apply($clips[0])->assertRedirect();
        $apply($clips[1])->assertRedirect();
        file_put_contents(app(\App\Services\PBX\AnnouncementMedia::class)->playback($clips[2]), 'damaged');
        $apply($clips[2])->assertNotFound();
        expect($this->box->refresh()->vm_prompt_id)->toBe($clips[1]->id);
        $apply($clips[0])->assertRedirect();
        expect($this->box->refresh()->vm_prompt_id)->toBe($clips[0]->id);
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
});

it('forwards one revocable message reference only to an authorized same-tenant member', function () {
    $recipient = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $foreign = User::factory()->create(['tenant_id' => $this->foreign->id]);
    $this->box->forceFill(['enabled' => true])->save();
    $box = $this->box->id;
    $share = "/pbx/voicemail/$box/share";
    $url = "/pbx/voicemail/$box/{$this->message}/forward";
    $view = "/shared-voicemail/$box";
    $xml = ($this->xml)($this->tenant->sipDomain());
    $this->mock(FreeSwitchService::class)->shouldReceive('api')->with('vm_list '.$this->own.' xml')
        ->times(5)->andReturn($xml);
    $this->actingAs($this->admin);
    $revision = app(\App\Services\PBX\VoicemailMailbox::class)->messages($this->tenant, $this->box)[0]['revision'];
    $input = ['email' => $recipient->email, 'revision' => $revision];
    $this->postJson($url, $input)->assertUnprocessable();
    $this->postJson($url, ['email' => $foreign->email] + $input)->assertUnprocessable();
    $this->patch($share, ['email' => $recipient->email, 'access' => 'listen'])->assertRedirect();
    $this->postJson($url, ['revision' => str_repeat('a', 64)] + $input)->assertConflict();
    $this->post($url, $input)->assertRedirect();
    $this->post($url, $input)->assertRedirect();
    expect(\Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'voicemail.forward')->count())->toBe(1);
    $this->actingAs($recipient)->get($view)->assertInertia(fn ($p) => $p->has('forwarded', 1)
        ->where('forwarded.0', $this->message)->has('messages', 1));
    $this->postJson($url, $input)->assertForbidden();
    $this->actingAs($this->admin)->patch($share, ['email' => $recipient->email, 'access' => 'revoke'])->assertRedirect();
    $this->actingAs($recipient)->get($view)->assertNotFound();
    $this->get("$view/{$this->message}/audio")->assertNotFound();
});

it('bounds native deposits across boxes and counts the stored bytes on release', function () {
    $tenant = $this->tenant;
    $domain = $tenant->sipDomain();
    $box = $this->box;
    $box->forceFill(['enabled' => true, 'dnd_enabled' => false, 'forward_enabled' => false, 'follow_me_destinations' => null])->save();
    $root = sys_get_temp_dir().'/vm-'.Str::uuid();
    $dir = $root.'/'.$domain.'/'.$box->number;
    mkdir($dir, 0700, true);
    config(['nexvary.freeswitch.voicemail_dir'=>$root,'nexvary.freeswitch.manage_tenant_xml'=>true,
        'nexvary.freeswitch.admission_url'=>'http://127.0.0.1', 'nexvary.freeswitch.voicemail_max_seconds'=>10]);
    $tenant->update(['settings'=>['voicemail_capacity'=>['tenant'=>['messages'=>1],
        'boxes'=>[$box->id=>['bytes'=>1985536]]]]]);
    $quota = app(\App\Services\PBX\MailboxCapacity::class);
    $token = $quota->credential($tenant->id, $box->id, $box->number, $domain);
    $call = (string) Str::uuid();
    $admit = fn ($id,$key) => $this->post('/webhooks/freeswitch/recording-reservation', [
        'tenant'=>$tenant->id,'box'=>$box->id,'call'=>$id,'token'=>$key]);
    try {
        $xml = app(\App\Services\PBX\VoicemailMailbox::class)->fallback($tenant, $box);
        expect($xml)->toContain('mailbox-capacity-')->not->toContain($token)->not->toContain('application="voicemail"');
        expect($quota->guard($box,$domain))->toContain('default '.$domain.' '.$box->number);
        $admit($call,'wrong')->assertForbidden();
        $admit($call,$token)->assertOk()->assertContent('NX-MAILBOX:1');
        $admit($call,$token)->assertForbidden();
        $admit((string) Str::uuid(),$token)->assertForbidden();
        file_put_contents($dir.'/partial.tmp','x');
        $quota->release($tenant,$call);
        $admit((string) Str::uuid(),$token)->assertForbidden();
        unlink($dir.'/partial.tmp');
        file_put_contents($dir.'/msg_1.wav','x');
        $admit((string) Str::uuid(),$token)->assertForbidden();
        unlink($dir.'/msg_1.wav');
        $admit((string) Str::uuid(),$token)->assertOk();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($root);
    }
});
