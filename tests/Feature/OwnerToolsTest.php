<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Mobile\ManagementScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->freezeTime();
    $this->owner = User::factory()->withAuthenticator()->create(['tenant_id' => null, 'system_owner' => 1]);
    $this->owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $this->base = '/api/mobile/v1/owner/';
    $this->phone = fn () => $this->owner->createToken('device-synthetic',
        ManagementScope::consoleAbilities($this->owner), now()->addHour())->plainTextToken;
});

it('only runs the fixed owner check and audits the three bounded results', function () {
    $this->withToken(($this->phone)())->getJson($this->base.'overview')
        ->assertOk()->assertJsonPath('access_until', now()->addHour()->timestamp)
        ->assertJsonPath('browsers.count', 0)->assertJsonPath('browsers.next_expiry', null);
    $this->postJson($this->base.'quick-check', ['action' => 'update'])->assertUnprocessable();
    $this->postJson($this->base.'quick-check', ['preset' => 'tls-certificate'])->assertUnprocessable();
    $reply = $this->postJson($this->base.'quick-check')->assertOk()
        ->assertJsonPath('preset', 'quick')->assertJsonCount(3, 'checks')
        ->assertJsonPath('checks.0.id', 'system-health')
        ->assertJsonPath('checks.1.id', 'network-baseline')
        ->assertJsonPath('checks.2.id', 'file-permissions');
    expect($reply->headers->get('Cache-Control'))->toContain('no-store');
    $this->assertDatabaseHas('audit_logs', ['action' => 'operations.diagnostic.run', 'user_id' => $this->owner->id]);
    $this->assertDatabaseMissing('audit_logs', ['action' => 'operations.managed.requested']);
});

it('requires a current owner console on every mobile operation', function (string $kind) {
    $actor = $this->owner;
    if ($kind === 'tenant') {
        $actor = User::factory()->withAuthenticator()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
    }
    $abilities = match ($kind) {
        'standard' => ['mobile'],
        'legacy' => ['mobile', 'mobile.admin'],
        'device' => ['mobile', 'mobile.devices.manage'],
        'tenant' => ManagementScope::consoleAbilities($actor),
    };
    $this->withToken($actor->createToken('device-synthetic', $abilities, now()->addHour())->plainTextToken);
    $this->getJson($this->base.'overview')->assertForbidden();
    $this->postJson($this->base.'quick-check')->assertForbidden();
    $this->postJson($this->base.'forget-browsers')->assertForbidden();
})->with(['tenant', 'legacy', 'standard', 'device']);

it('only forgets the owner browser grants confirmed on the same phone, without exposing digests', function () {
    $other = User::factory()->create();
    $digest = hash('sha256', 'first');
    $insert = function ($id, $key, $days) {
        DB::table('mfa_devices')->insert(['user_id' => $id, 'digest' => $key, 'expires_at' => now()->addDays($days)->timestamp]);
    };
    $insert($this->owner->id, $digest, 15);
    $insert($this->owner->id, hash('sha256', 'expired'), -1);
    $insert($other->id, hash('sha256', 'another user'), 5);
    $first = ($this->phone)();
    $url = $this->base.'forget-browsers';
    $summary = $this->withToken($first)->getJson($this->base.'overview')->assertOk()
        ->assertJsonPath('browsers.count', 1)->assertJsonPath('browsers.next_expiry', now()->addDays(15)->timestamp);
    expect($summary->getContent())->not->toContain($digest);
    $revision = $summary->json('browsers.revision');
    $this->postJson($url, [])->assertUnprocessable();
    auth()->forgetGuards();
    $this->withToken(($this->phone)())->postJson($url, ['revision' => $revision])->assertConflict();
    auth()->forgetGuards();
    $insert($this->owner->id, hash('sha256', 'new'), 30);
    $this->withToken($first)->postJson($url, ['revision' => $revision])->assertConflict();
    $fresh = $this->getJson($this->base.'overview')->assertJsonPath('browsers.count', 2)->json('browsers.revision');
    $this->postJson($url, ['revision' => $fresh])->assertOk()->assertJsonPath('revoked', true);
    $this->postJson($url, ['revision' => $fresh])->assertConflict();
    $this->assertDatabaseHas('mfa_devices', ['user_id' => $other->id]);
    $this->assertDatabaseMissing('mfa_devices', ['user_id' => $this->owner->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.devices_revoked', 'user_id' => $this->owner->id]);
    $this->travel(61)->minutes();
    auth()->forgetGuards();
    $this->getJson($this->base.'overview')->assertUnauthorized();
});
