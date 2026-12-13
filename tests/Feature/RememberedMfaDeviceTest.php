<?php

use App\Models\User;
use App\Services\RememberedMfaDevice as Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.url' => 'https://cx.test', 'session.domain' => '.cx.test']);
    $this->member = User::factory()->withAuthenticator()->create();
    $this->credentials = ['email' => $this->member->email, 'password' => 'password'];
    $this->challenge = [
        'code' => (new Google2FA)->getCurrentOtp(Crypt::decryptString($this->member->mfa_secret)),
        'remember_device' => true,
    ];
});

function rememberBrowser($test): string
{
    $test->post('https://cx.test/login', $test->credentials)->assertRedirect(route('mfa'));
    $test->get('https://cx.test/mfa')->assertInertia(fn (Assert $page) => $page->where('canRememberDevice', true));
    $response = $test->post('https://cx.test/mfa', $test->challenge)->assertRedirect(route('dashboard'));
    $cookie = $response->getCookie(Device::COOKIE);
    expect($cookie->isSecure())->toBeTrue()->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getDomain())->toBeNull()->and($cookie->getPath())->toBe('/')
        ->and($cookie->getSameSite())->toBe('strict');
    expect($cookie->getExpiresTime())->toBe((int) DB::table('mfa_devices')->value('expires_at'));
    $token = $cookie->getValue();
    expect($response->getCookie(Device::COOKIE, false)->getValue())->not->toBe($token)
        ->and(DB::table('mfa_devices')->value('digest'))->not->toBe($token);
    app("cookie")->flushQueuedCookies();
    $test->post('https://cx.test/logout');
    $test->withCookie(Device::COOKIE, $token);

    return $token;
}

it('remembers only after a password and does not slide the absolute deadline', function () {
    $this->freezeTime();
    rememberBrowser($this);
    expect((int) DB::table('mfa_devices')->value('expires_at'))->toBe(now()->timestamp + 30 * 86400);
    $this->post('https://cx.test/login', ['password' => 'wrong'] + $this->credentials)->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->travel(29)->days();
    $this->post('https://cx.test/login', $this->credentials)->assertRedirect(route('dashboard'))
        ->assertSessionHas(Device::SESSION)->assertSessionMissing('mfa_recovery_grant')
        ->assertSessionMissing('mfa_verified_generation')->assertCookieMissing(Device::COOKIE);
    $this->get('https://cx.test/settings/mfa/enroll')->assertOk();
    $this->travel(1)->day();
    $this->get('https://cx.test/settings/mfa/enroll')->assertRedirect(route('mfa'));
    $this->post('https://cx.test/logout');
    $this->post('https://cx.test/login', $this->credentials)->assertRedirect(route('mfa'));
});

it('rejects a remembered grant outside the issuing security context', function (string $change) {
    $token = rememberBrowser($this);
    $credentials = $this->credentials;
    match ($change) {
        'user' => $credentials['email'] = User::factory()->withAuthenticator()->create()->email,
        'password' => $this->member->update(['password' => $credentials['password'] = 'changed-on-test']),
        'generation' => $this->member->increment('mfa_generation'),
        'role' => $this->member->assignRole(Role::findOrCreate('admin', 'web')),
        'agent' => $this->withHeader('User-Agent', 'OtherBrowser'),
        'modified' => $this->withCookie(Device::COOKIE, strrev($token)),
        'wire' => $this->withUnencryptedCookie(Device::COOKIE, $token),
    };
    $this->post('https://cx.test/login', $credentials)->assertRedirect(route('mfa'));
})->with(['user', 'password', 'generation', 'role', 'agent', 'modified', 'wire']);

it('revokes the stored grant and challenges the remembered session again', function () {
    rememberBrowser($this);
    $this->post('https://cx.test/login', $this->credentials)->assertSessionHas(Device::SESSION);
    $this->post('https://cx.test/settings/mfa/forget-devices')->assertCookieExpired(Device::COOKIE);
    $this->assertDatabaseCount('mfa_devices', 0);
    $this->get('https://cx.test/settings/mfa/enroll')->assertRedirect(route('mfa'));
});

it('never issues trust on HTTP, recovery, invalid input or an unchecked box', function (string $case) {
    $url = ($case === 'http' ? 'http' : 'https').'://cx.test';
    $input = $this->challenge;
    if ($case === 'recovery') {
        $input['code'] = 'RECOVER-123';
        $this->member->update(['mfa_recovery_codes' => [Hash::make($input['code'])]]);
    } elseif ($case === 'invalid') {
        $input['code'] = 'invalid';
    } elseif ($case === 'unchecked') {
        unset($input['remember_device']);
    }
    $this->post($url.'/login', $this->credentials)->assertRedirect(route('mfa'));
    $response = $this->post($url.'/mfa', $input)->assertCookieMissing(Device::COOKIE);
    $case === 'invalid' ? $response->assertSessionHasErrors('code') : $response->assertRedirect(route('dashboard'));
    $this->assertDatabaseCount('mfa_devices', 0);
})->with(['http', 'recovery', 'invalid', 'unchecked']);

it('keeps fresh step-up mandatory for a remembered native owner installing an update', function () {
    $this->member = User::factory()->create(['system_owner' => 1, 'uses_native_owner_login' => true,
        'mfa_enabled' => true, 'mfa_secret' => $this->member->mfa_secret]);
    $this->member->assignRole(Role::findOrCreate('superadmin', 'web'));
    $this->credentials = ['email' => User::NATIVE_OWNER_LOGIN, 'password' => 'password'];
    rememberBrowser($this);
    $this->post('https://cx.test/login', $this->credentials)->assertSessionHas(Device::SESSION);
    $this->postJson('https://cx.test/settings/operations/managed', ['action' => 'update'])
        ->assertUnprocessable()->assertJsonValidationErrors(['password', 'code']);
});

it('challenges an active remembered browser on its next request after mobile owner revocation', function () {
    $this->member->forceFill(['tenant_id' => null, 'system_owner' => 1])->save();
    $this->member->assignRole(Role::findOrCreate('superadmin', 'web'));
    rememberBrowser($this);
    $this->post('https://cx.test/login', $this->credentials)->assertSessionHas(Device::SESSION);
    $this->get('https://cx.test/settings/mfa/enroll')->assertOk();

    $sessionId = session()->getId();
    // Use the token as a separate API client, without a stateful web guard.
    $phone = $this->member->createToken('device-synthetic',
        \App\Services\Mobile\ManagementScope::consoleAbilities($this->member), now()->addHour());
    config(['sanctum.guard' => []]);
    auth()->forgetGuards();
    $overview = $this->withToken($phone->plainTextToken)->getJson('/api/mobile/v1/owner/overview')
        ->assertOk()->assertJsonPath('browsers.count', 1);
    $this->postJson('/api/mobile/v1/owner/forget-browsers', [
        'revision' => $overview->json('browsers.revision'),
    ])->assertOk();
    $this->getJson('/api/mobile/v1/owner/overview')->assertOk()->assertJsonPath('browsers.count', 0);

    $this->withoutHeader('Authorization');
    auth()->shouldUse('web');
    auth()->forgetGuards();
    $this->withCookie(config('session.cookie'), $sessionId);
    $this->get('https://cx.test/settings/mfa/enroll')->assertRedirect(route('mfa'))->assertSessionMissing(Device::SESSION);
});

it('signs out the selected web session but retains trust and phone pairing', function () {
    $this->member->forceFill(['tenant_id' => null, 'system_owner' => 1])->save();
    $this->member->assignRole(Role::findOrCreate('superadmin', 'web'));
    rememberBrowser($this);
    $this->post('https://cx.test/login', $this->credentials)->assertSessionHas(Device::SESSION);
    $this->get('https://cx.test/settings/mfa/enroll')->assertOk();

    $sessionId = session()->getId();
    // Use the token as a separate API client, without a stateful web guard.
    $phone = $this->member->createToken('device-synthetic',
        \App\Services\Mobile\ManagementScope::consoleAbilities($this->member), now()->addHour());
    config(['sanctum.guard' => []]);
    auth()->forgetGuards();
    $overview = $this->withToken($phone->plainTextToken)->getJson('/api/mobile/v1/owner/overview')
        ->assertOk()->assertJsonPath('browsers.count', 1);
    $this->postJson('/api/mobile/v1/owner/end-session', [
        'ref' => $overview->json('sessions.items.0.ref'),
    ])->assertOk();
    $this->getJson('/api/mobile/v1/owner/overview')->assertOk()->assertJsonPath('browsers.count', 1)->assertJsonCount(0, 'sessions.items');

    $this->withoutHeader('Authorization');
    auth()->shouldUse('web');
    auth()->forgetGuards();
    $this->withCookie(config('session.cookie'), $sessionId);
    $this->get('https://cx.test/settings/mfa/enroll')->assertRedirect(route('login'));
    $this->assertGuest();
});
