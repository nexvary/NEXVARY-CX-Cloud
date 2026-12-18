<?php

use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\ManagedQueueProvisioningService;
use App\Services\PBX\QueueProvisioningService;
use App\Services\PBX\QueueReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->tenant = Tenant::factory()->create();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($this->admin);
    $this->queue = CallQueue::create(['tenant_id' => $this->tenant->id, 'name' => 'Support',
        'extension' => '7810', 'strategy' => 'managed-round-robin', 'enabled' => true,
        'timeout' => 60, 'no_agent_seconds' => 12, 'max_waiters' => 4]);
});

it('publishes paused agents without losing membership or priority', function (int $size) {
    $tenant = $this->tenant->id;
    for ($i = 0; $i < $size; $i++) {
        $ext = Extension::factory()->create(['tenant_id' => $tenant, 'enabled' => true, 'number' => (string) (3200 + $i)]);
        $agent = CallAgent::factory()->create(['tenant_id' => $tenant, 'extension_id' => $ext->id,
            'enabled' => true, 'status' => 'available', 'skill_level' => 5]);
        $this->queue->agents()->attach($agent->id, ['tenant_id' => $tenant, 'priority' => $i + 1]);
    }
    $this->mock(QueueProvisioningService::class)->shouldReceive('provision')->times(5);
    $url = route('pbx.queues.agent-availability', [$this->queue, $agent]);
    $this->patchJson($url, ['available' => true, 'state' => 'busy'])->assertUnprocessable();
    foreach (['available', 'busy', 'logged_out', 'break', 'paused'] as $state) {
        $this->patchJson($url, ['available' => $state === 'available', 'state' => $state])->assertOk();
        expect($this->queue->agents()->find($agent->id)->pivot->status)->toBe($state);
    }
    $this->queue->timeout = 73;
    $this->queue->moh_sound = 'local_stream://support';
    $service = app(ManagedQueueProvisioningService::class);
    $xml = (new ReflectionMethod($service, 'renderDefinitions'))->invoke($service, $this->queue, 'test.example', 'test');
    expect(substr_count($xml['agents'], '<agent '))->toBe($size)
        ->and($xml['agents'])->toContain('status="Logged Out"')
        ->and($xml['tiers'])->toContain('position="'.$size.'"')
        ->and($xml['queues'])->toContain('name="max-wait-time-with-no-agent" value="12"',
            'name="max-wait-time" value="73"', 'name="moh-sound" value="local_stream://support"');
    $this->queue->moh_sound = '../tenant/unauthorized.wav';
    $safe = (new ReflectionMethod($service, 'renderDefinitions'))->invoke($service, $this->queue, 'test.example', 'test');
    expect($safe['queues'])->toContain('name="moh-sound" value="local_stream://default"')->not->toContain('unauthorized.wav');
})->with([2, 5, 10]);

it('schedules once, protects pending work and isolates organizations', function () {
    $base = '/pbx/queues/'.$this->queue->id;
    DB::statement("SET LOCAL TIME ZONE 'Africa/Cairo'");
    $body = ['destination' => '3201', 'due' => now()->addHour()->toIso8601String()];
    $this->postJson($base.'/callbacks', ['due' => now()->subHour()->toIso8601String()] + $body)->assertUnprocessable();
    $this->postJson($base.'/callbacks', $body)->assertCreated();
    $this->postJson($base.'/callbacks', $body)->assertConflict();
    $this->deleteJson($base)->assertConflict();
    $id = $this->getJson($base.'/report')->assertOk()->assertJsonCount(1, 'callbacks')->json('callbacks.0.id');
    $reported = $this->getJson($base.'/report')->json('callbacks.0.due');
    expect(strtotime($reported))->toBe(strtotime($body['due']));
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id])->assignRole('admin');
    $this->actingAs($other)->getJson($base.'/report')->assertNotFound();
    $this->patchJson($base.'/callbacks/'.$id)->assertNotFound();
    $this->actingAs($this->admin)->patchJson($base.'/callbacks/'.$id)->assertNotFound();
    $this->patchJson($base.'/callbacks/'.$id.'/claim')->assertOk();
    $this->patchJson($base.'/callbacks/'.$id.'/claim')->assertConflict();
    $this->getJson($base.'/report')->assertJsonPath('callbacks.0.claim', 'mine');
    $this->travel(11)->minutes();
    $this->patchJson($base.'/callbacks/'.$id)->assertNotFound();
    $this->patchJson($base.'/callbacks/'.$id.'/claim')->assertOk();
    $this->patchJson($base.'/callbacks/'.$id)->assertOk();
    $this->patchJson($base.'/callbacks/'.$id)->assertNotFound();
    $this->getJson($base.'/report')->assertJsonCount(0, 'callbacks');
});

it('measures SLA from member bridge epochs and excludes foreign and agent legs', function () {
    $name = rawurlencode("nexvary-q-{$this->queue->id}@{$this->tenant->sipDomain()}");
    foreach ([['answered', 20], ['answered', 21], ['TIMEOUT', 60], ['BREAK_OUT', 3]] as [$reason, $seconds]) {
        $vars = new SimpleXMLElement("<variables><cc_side>member</cc_side><cc_queue>$name</cc_queue>
            <cc_queue_joined_epoch>100</cc_queue_joined_epoch><cc_cancel_reason>$reason</cc_cancel_reason></variables>");
        if ($reason === 'answered') {
            $vars->cc_agent_bridged = 'true';
            $vars->cc_queue_answered_epoch = 100 + $seconds;
        } else {
            $vars->cc_queue_canceled_epoch = 100 + $seconds;
        }
        $fields = QueueReport::fields($this->tenant, $vars, 200);
        DB::table('call_records')->insert($fields + ['id' => Str::uuid(), 'uuid' => Str::uuid(),
            'tenant_id' => $this->tenant->id, 'direction' => 'internal', 'caller_id_number' => '3201',
            'destination_number' => '7810', 'started_at' => now()->subMinutes(2), 'ended_at' => now()]);
    }
    expect(QueueReport::summary($this->queue))->toEqual(['answered' => 2, 'missed' => 2,
        'abandoned' => 1, 'wait' => 26, 'sla' => 25]);
    expect(QueueReport::talk($this->queue)['mean'])->toEqual(79.5);
    expect(QueueReport::talk($this->queue)['asa'])->toEqual(20.5);
    $this->queue->sla_seconds = 21;
    expect(QueueReport::summary($this->queue)['sla'])->toEqual(50);
    expect(QueueReport::fields(Tenant::factory()->create(), $vars, 200))->toBe([]);
    $vars->cc_side = 'agent';
    expect(QueueReport::fields($this->tenant, $vars, 200))->toBe([]);
});

it('routes an open window to a stable tenant queue id and holidays to the extension', function () {
    $hours = new App\Models\BusinessHours(['tenant_id' => $this->tenant->id, 'timezone' => 'UTC',
        'schedule' => [['day' => '1-5', 'open_time' => '09:00', 'close_time' => '17:00']],
        'holidays' => ['2027-01-01'], 'open_destination' => 'Q:7810', 'closed_destination' => '3201']);
    $hours->id = (string) Str::uuid();
    $xml = (new App\Services\PBX\BusinessHoursDialplan())->render($hours, 'test.example');
    expect($xml)->toContain($this->queue->id.' XML test.example', 'user/3201@test.example', 'holiday-2027-01-01');
});

it('limits overflow to enabled tenant destinations and stops a second hop', function () {
    $service = app(QueueProvisioningService::class);
    $render = fn () => (new ReflectionMethod($service, 'renderDialplanXml'))->invoke($service, $this->queue, $this->tenant->sipDomain());
    $box = Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '3200', 'enabled' => true, 'voicemail_enabled' => true]);
    $this->queue->fill(['overflow_type' => 'voicemail', 'overflow_extension' => '3200']);
    expect($render())->toContain('application="voicemail"', 'nexvary_overflow_used');
    $xml = $render();
    preg_match('/field="\$\{cc_cancel_reason\}" expression="([^"]+)" break="on-false"/', $xml, $guard);
    foreach (['TIMEOUT', 'NO_AGENT_TIMEOUT', 'FULL', 'BREAK_OUT', 'ORIGINATOR_CANCEL', '', 'TIMEOUT_OTHER'] as $cause) {
        expect((bool) preg_match('~'.$guard[1].'~D', $cause))->toBe(in_array($cause, ['TIMEOUT', 'NO_AGENT_TIMEOUT', 'FULL'], true));
    }
    expect(substr_count($xml, 'application="voicemail"'))->toBe(1);
    $box->update(['voicemail_enabled' => false]);
    expect($render())->not->toContain('application="voicemail"');
    $this->queue->fill(['overflow_type' => 'queue', 'overflow_id' => $this->queue->id]);
    expect($render())->not->toContain('nexvary_overflow_used');
    $second = $this->queue->replicate();
    $second->fill(['extension' => '7811', 'name' => 'Second'])->save();
    $this->queue->overflow_id = $second->id;
    expect($render())->toContain($second->id.' XML '.$this->tenant->sipDomain());
    $menu = \App\Models\IvrMenu::create(['tenant_id' => $this->tenant->id, 'name' => 'Menu', 'enabled' => true]);
    $this->queue->fill(['overflow_type' => 'ivr', 'overflow_id' => $menu->id]);
    expect($render())->toContain($menu->id.' XML '.$this->tenant->sipDomain());
});

it('binds the callback key to a tenant welcome clip without replacing other settings', function () {
    $this->tenant->update(['settings' => ['keep' => 'yes']]);
    $this->mock(QueueProvisioningService::class)->shouldReceive('provision')->twice();
    $url = route('pbx.queues.update', $this->queue);
    $fields = $this->queue->only(['name', 'extension', 'strategy', 'timeout', 'enabled']);
    $this->patchJson($url, $fields + ['callback_key' => true])->assertUnprocessable()->assertJsonValidationErrors('callback_key');
    $prompt = \App\Models\PbxAnnouncement::create(['tenant_id' => $this->tenant->id, 'name' => 'Key nine',
        'duration_ms' => 1000, 'sha256' => hash('sha256', 'synthetic'), 'enabled' => true]);
    $this->patch($url, $fields + ['callback_key' => true, 'welcome_sound' => $prompt->id])->assertRedirect();
    expect($this->queue->fresh()->acceptsCallbackKey($this->tenant->fresh()))->toBeTrue();
    $this->patch($url, $fields + ['callback_key' => false])->assertRedirect();
    expect($this->queue->fresh()->acceptsCallbackKey($this->tenant->fresh()))->toBeFalse()
        ->and($this->tenant->fresh()->settings['keep'])->toBe('yes');
});

it('does not report a queue answer from contradictory bridge evidence', function (string $extra) {
    $name = rawurlencode("nexvary-q-{$this->queue->id}@{$this->tenant->sipDomain()}");
    $vars = new SimpleXMLElement("<variables><cc_side>member</cc_side><cc_queue>$name</cc_queue>
        <cc_queue_joined_epoch>100</cc_queue_joined_epoch><cc_agent_bridged>true</cc_agent_bridged>
        <cc_queue_answered_epoch>110</cc_queue_answered_epoch>$extra</variables>");
    expect(QueueReport::fields($this->tenant, $vars, 200))->toBe([]);
})->with([
    '<cc_agent_bridged>false</cc_agent_bridged>',
    '<cc_queue_answered_epoch>0</cc_queue_answered_epoch>',
    '<cc_side>agent</cc_side>',
]);
