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
