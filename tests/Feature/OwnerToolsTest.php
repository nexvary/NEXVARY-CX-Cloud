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
    $this->postJson($this->base.'end-session')->assertForbidden();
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

it('shows recent sessions for this owner only and binds a single revocation to the paired phone', function () {
    config(['session.lifetime' => 60]);
    $other = User::factory()->create();
    $insert = function ($user, int $age, int $offset = 0, bool $revoked = false) {
        $id = (string) \Illuminate\Support\Str::uuid();
        DB::table('platform_browser_sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'device' => 'Android Chrome/121 internal-example',
            'last_seen_at' => now()->subMinutes($age), 'generation' => (int) $user->mfa_generation + $offset,
            'revoked_at' => $revoked ? now() : null,
        ]);

        return $id;
    };
    $first = $insert($this->owner, 1);
    $second = $insert($this->owner, 2);
    $foreign = $insert($other, 0);
    $insert($this->owner, 60);
    $insert($this->owner, 0, 1);
    $insert($this->owner, 0, 0, true);
    $phone = ($this->phone)();
    $snapshot = $this->withToken($phone)->getJson($this->base.'overview')->assertOk()
        ->assertJsonPath('sessions.idle_minutes', 60)->assertJsonPath('sessions.more', false)
        ->assertJsonCount(2, 'sessions.items')->assertJsonPath('sessions.items.0.device', 'Chrome · Android')
        ->assertJsonPath('sessions.items.0.seen', now()->subMinute()->timestamp);
    expect($snapshot->getContent())->not->toContain($first, $second, $foreign, 'internal-example');
    $ref = $snapshot->json('sessions.items.0.ref');
    $url = $this->base.'end-session';
    $this->postJson($url, ['ref' => $first])->assertUnprocessable();
    $this->postJson($url, ['ref' => $ref, 'user' => $other->id])->assertUnprocessable();
    $this->postJson($url.'?ref='.$ref)->assertUnprocessable();
    auth()->forgetGuards();
    $this->withToken(($this->phone)())->postJson($url, ['ref' => $ref])->assertConflict();
    auth()->forgetGuards();
    $this->withToken($phone)->postJson($url, ['ref' => $ref])->assertOk()->assertJsonPath('revoked', true);
    $this->postJson($url, ['ref' => $ref])->assertConflict();
    $this->getJson($this->base.'overview')->assertOk()->assertJsonCount(1, 'sessions.items');
    $this->assertDatabaseHas('platform_browser_sessions', ['id' => $first, 'revoked_at' => now()]);
    foreach ([$second, $foreign] as $unaffected) {
        $this->assertDatabaseHas('platform_browser_sessions', ['id' => $unaffected, 'revoked_at' => null]);
    }
    $this->assertDatabaseHas('audit_logs', ['action' => 'account.session.revoked', 'model_id' => $first]);
    expect(DB::table('audit_logs')->where('action', 'account.session.revoked')->count())->toBe(1);
});

it('bounds the browser list and refuses a selection after the idle limit', function () {
    config(['session.lifetime' => 15]);
    for ($i = 0; $i < 21; $i++) {
        DB::table('platform_browser_sessions')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->owner->id, 'device' => 'Custom secret',
            'last_seen_at' => now()->subSeconds($i), 'generation' => (int) $this->owner->mfa_generation,
        ]);
    }
    $snapshot = $this->withToken(($this->phone)())->getJson($this->base.'overview')->assertOk()
        ->assertJsonPath('sessions.more', true)->assertJsonCount(20, 'sessions.items')
        ->assertJsonPath('sessions.items.0.device', '');
    $this->travel(15)->minutes();
    $this->postJson($this->base.'end-session', ['ref' => $snapshot->json('sessions.items.0.ref')])->assertConflict();
    $this->getJson($this->base.'overview')->assertJsonCount(0, 'sessions.items');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'account.session.revoked']);
});
