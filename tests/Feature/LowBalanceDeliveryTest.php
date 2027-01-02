<?php

use App\Models\BillingAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.timezone' => 'UTC']);
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->withAuthenticator()->create(['tenant_id' => $this->tenant->id])
        ->assignRole(Role::findOrCreate('admin', 'web'));
    $this->wallet = BillingAccount::create(['tenant_id' => $this->tenant->id, 'name' => 'Synthetic',
        'type' => 'prepaid', 'currency' => 'GBP', 'balance' => '10', 'enabled' => true]);
    $this->artisan('nexvary:billing:alerts', ['tenant' => $this->tenant->id, 'account' => $this->wallet->id,
        'currency' => 'GBP', 'low' => '5', 'hourly' => 'off'])->assertSuccessful();
    $this->device = fn ($name) => $this->owner->createToken($name, ['mobile', 'mobile.billing.manage'], now()->addHour());
    $this->postDelta = fn ($value) => app(BillingLedger::class)->postAdjustment($this->wallet,
        (string) Str::uuid(), $this->owner->id, $value, 'Synthetic balance transition');
    $this->receiver = function ($device, $path, $body = []) {
        auth()->forgetGuards();
        $base = '/api/mobile/v1/billing/accounts/'.$this->wallet->id.'/low-balance/';

        return $this->withToken($device->plainTextToken)->postJson($base.$path, $body);
    };
});

it('delivers a private event to each authorized receiver once per threshold crossing', function () {
    $a = ($this->device)('first');
    $b = ($this->device)('second');
    $send = $this->receiver;
    $send($a, 'claim')->assertOk()->assertExactJson(['lease' => null]);
    ($this->postDelta)('-5');
    $one = $send($a, 'claim')->assertOk()->json('lease');
    $two = $send($b, 'claim')->assertOk()->json('lease');
    expect(Str::isUuid($one))->toBeTrue()->and($two)->not->toBe($one);
    $send($a, "$two/receive")->assertNotFound();
    $send($a, "$one/result", ['state' => 'acknowledged'])->assertConflict();
    $first = $send($a, "$one/receive")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    expect(array_keys($first))->toBe(['event', 'kind'])->and($first['kind'])->toBe('low_balance');
    $send($a, "$one/receive")->assertConflict();
    $send($a, "$one/result", ['state' => 'acknowledged'])->assertOk();
    $send($a, "$one/result", ['state' => 'acknowledged'])->assertOk();
    $send($b, "$two/receive")->assertOk()->assertExactJson($first);
    $send($b, "$two/result", ['state' => 'failed'])->assertOk();
    $send($b, 'claim')->assertExactJson(['lease' => null]);
    $this->travel(61)->seconds();
    $send($a, 'claim')->assertExactJson(['lease' => null]);
    $retry = $send($b, 'claim')->assertOk()->json('lease');
    $send($b, "$retry/receive")->assertOk()->assertExactJson($first);
    $send($b, "$retry/result", ['state' => 'acknowledged'])->assertOk();
    ($this->postDelta)('1');
    $send($a, 'claim')->assertExactJson(['lease' => null]);
    ($this->postDelta)('-1');
    $new = $send($a, 'claim')->assertOk()->json('lease');
    expect($send($a, "$new/receive")->assertOk()->json('event'))->not->toBe($first['event']);
    $this->assertDatabaseCount('billing_alert_receipts', 4);
    $this->assertDatabaseHas('billing_alert_receipts', ['id' => $two, 'state' => 'failed']);
});

it('withholds pending notifications after revocation, recovery and account disablement', function () {
    $send = $this->receiver;
    ($this->postDelta)('-6');
    $outside = User::factory()->withAuthenticator()->create(['tenant_id' => Tenant::factory()->create()->id])
        ->assignRole('admin')->createToken('other', ['mobile', 'mobile.billing.manage'], now()->addHour());
    $send($outside, 'claim')->assertNotFound();
    $send($this->owner->createToken('basic', ['mobile'], now()->addHour()), 'claim')->assertForbidden();
    $a = ($this->device)('removed');
    $b = ($this->device)('active');
    $one = $send($a, 'claim')->assertOk()->json('lease');
    $two = $send($b, 'claim')->assertOk()->json('lease');
    $a->accessToken->delete();
    $send($a, "$one/receive")->assertUnauthorized();
    $this->wallet->update(['enabled' => false]);
    $send($b, "$two/receive")->assertNotFound();
    $this->wallet->update(['enabled' => true]);
    ($this->postDelta)('2');
    $send($b, "$two/receive")->assertNotFound();
    $this->assertDatabaseMissing('billing_alert_receipts', ['state' => 'offered']);
});
it('refuses acknowledgement after the offered device loses its token', function () {
    ($this->postDelta)('-6');
    $send = $this->receiver;
    $a = ($this->device)('revoked-after-offer');
    $b = ($this->device)('eligible');
    $one = $send($a, 'claim')->assertOk()->json('lease');
    $event = $send($a, "$one/receive")->assertOk()->json('event');
    $a->accessToken->delete();
    $send($a, "$one/result", ['state' => 'acknowledged'])->assertUnauthorized();
    $send($b, "$one/result", ['state' => 'acknowledged'])->assertNotFound();
    $two = $send($b, 'claim')->assertOk()->json('lease');
    $send($b, "$two/receive")->assertOk()->assertJsonPath('event', $event);
    $send($b, "$two/result", ['state' => 'acknowledged'])->assertOk();
    $this->assertDatabaseMissing('billing_alert_receipts', ['id' => $one, 'state' => 'acknowledged']);
});

it('scopes opt-in outbox events, backs off, and revokes one device mid-delivery', function () {
    $a = ($this->device)('one');
    $b = ($this->device)('two');
    $send = function ($device, $action, $event = null, $topic = 'billing') {
        auth()->forgetGuards();

        return $this->withToken($device->plainTextToken)->postJson('/api/mobile/v1/notifications/'.$topic, array_filter(compact('action', 'event')));
    };
    $send($a, 'subscribe', null, 'fax')->assertForbidden();
    foreach ([$a, $b] as $device) {
        $send($device, 'subscribe')->assertOk();
    }
    ($this->postDelta)('-6');
    $publish = app(\App\Services\Notifications\DeviceOutbox::class);
    $publish->publish($this->tenant->id, null, 'low_balance', DB::table('billing_alerts')->value('id'));
    $publish->publish((string) Str::uuid(), null, 'low_balance', (string) Str::uuid());
    $this->assertDatabaseCount('device_outbox', 2);
    $payload = $send($a, 'poll')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    expect(array_keys($payload))->toBe(['event', 'kind'])->and($payload['kind'])->toBe('low_balance');
    $send($b, 'poll')->assertExactJson($payload);
    $send($b, 'revoke')->assertOk();
    $send($b, 'ack', $payload['event'])->assertForbidden();
    $send($a, 'poll')->assertExactJson(['event' => null]);
    $this->travel(31)->seconds();
    $send($a, 'poll')->assertExactJson($payload);
    $this->travel(31)->seconds();
    $send($a, 'poll')->assertExactJson(['event' => null]);
    $send($a, 'ack', $payload['event'])->assertOk();
    $send($a, 'ack', $payload['event'])->assertOk();
    $this->assertDatabaseHas('device_outbox', ['state' => 'acknowledged', 'attempts' => 2]);
    $this->assertDatabaseHas('device_outbox', ['state' => 'revoked', 'attempts' => 1]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'notification.revoke']);
});

it('withdraws stale offers on recharge and retires the outbox with a revoked installation', function () {
    $target = ($this->device)('device-target');
    $manager = $this->owner->createToken('device-manager', ['mobile', 'mobile.devices.manage'], now()->addHour());
    $url = '/api/mobile/v1/notifications/billing';
    $post = function ($action) use ($target, $url) {
        auth()->forgetGuards();

        return $this->withToken($target->plainTextToken)->postJson($url, compact('action'));
    };
    $post('subscribe')->assertOk();
    ($this->postDelta)('-6');
    $first = $post('poll')->assertOk()->json('event');
    ($this->postDelta)('2');
    $this->travel(31)->seconds();
    $post('poll')->assertExactJson(['event' => null]);
    $this->assertDatabaseHas('device_outbox', ['event_id' => $first, 'state' => 'resolved']);
    ($this->postDelta)('-1');
    $next = $post('poll')->assertOk()->json('event');
    expect($next)->not->toBe($first);
    auth()->forgetGuards();
    $this->withToken($manager->plainTextToken)->deleteJson('/api/mobile/v1/devices/'.$target->accessToken->id)->assertOk();
    $this->assertDatabaseHas('device_outbox', ['event_id' => $next, 'state' => 'revoked']);
    $post('poll')->assertUnauthorized();
});
