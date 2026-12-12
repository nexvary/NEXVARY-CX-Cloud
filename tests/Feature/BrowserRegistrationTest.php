<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('issues a private time-limited browser registration cookie only for the assigned extension', function () {
    config(['nexvary.installed' => true, 'app.url' => 'https://console.example.test:7443',
        'nexvary.webrtc.registration_signing_key' => bin2hex(random_bytes(32))]);
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $owner = User::factory()->create(['tenant_id' => $tenant->id]);
    $other = User::factory()->create(['tenant_id' => $tenant->id]);
    $extension = Extension::factory()->create([
        'tenant_id' => $tenant->id, 'user_id' => $owner->id, 'number' => '1101', 'enabled' => true,
    ]);
    $foreign = Extension::factory()->create([
        'tenant_id' => Tenant::factory()->create()->id, 'user_id' => $owner->id, 'number' => '1101', 'enabled' => true,
    ]);
    $url = route('rtc.registration');

    $this->actingAs($owner)->postJson($url, ['extension_id' => $extension->id])->assertStatus(503);
    config(['nexvary.webrtc.browser_registration' => true]);
    $this->actingAs($other)->postJson($url, ['extension_id' => $extension->id])->assertNotFound();
    $this->actingAs($owner)->postJson($url, ['extension_id' => $foreign->id])->assertNotFound();
    $this->get(route('rtc.browser'))->assertInertia(fn ($page) => $page->component('CallCenter/BrowserRegistration')
        ->where('callQuality', false)->has('extensions', 1)->where('extensions.0.id', $extension->id)->missing('extensions.0.sip_password'));
    config(['nexvary.webrtc.call_quality' => true]);
    $this->get(route('rtc.browser'))->assertInertia(fn ($page) => $page->where('callQuality', true)
        ->has('extensions', 1)->missing('extensions.0.sip_password'));
    $issued = $this->postJson($url, ['extension_id' => $extension->id])->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('socket', 'wss://console.example.test:7443/rtc/register')
        ->assertJsonPath('address', 'sip:1101@'.$tenant->sipDomain())
        ->assertJsonPath('ice_servers', [])
        ->assertJsonPath('calls_enabled', false)
        ->assertJsonPath('incoming_enabled', false)
        ->assertJsonMissingPath('ticket');
    $cookie = $issued->getCookie('__Host-nexvary-rtc', decrypt: false);
    expect($cookie->isSecure())->toBeTrue()->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')->and($cookie->getPath())->toBe('/');
    [$body, $signature] = explode('.', $cookie->getValue());
    $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    expect($claims['extension'])->toBe($extension->id)->and($claims['tenant'])->toBe($tenant->id)
        ->and($claims['calls'])->toBeFalse()
        ->and($claims['exp'] - now()->timestamp)->toBeGreaterThan(0)->toBeLessThanOrEqual(120);
    expect(base64_decode(strtr($signature, '-_', '+/')))
        ->toBe(hash_hmac('sha256', $body, config('nexvary.webrtc.registration_signing_key'), true));

    $relaySecret = bin2hex(random_bytes(32));
    config(['nexvary.webrtc.turn' => 'turns:relay.example.test:5349?transport=tcp',
        'nexvary.webrtc.turn_rest_secret' => $relaySecret]);
    $turn = $this->postJson($url, ['extension_id' => $extension->id])->assertOk()
        ->assertJsonPath('ice_servers.0.urls', ['turns:relay.example.test:5349?transport=tcp'])->json('ice_servers.0');
    [$turnExpiry, $turnId] = explode(':', $turn['username']);
    expect((int) $turnExpiry - now()->timestamp)->toBeGreaterThan(0)->toBeLessThanOrEqual(120)
        ->and(\Illuminate\Support\Str::isUuid($turnId))->toBeTrue()
        ->and($turn['credential'])->toBe(base64_encode(hash_hmac('sha1', $turn['username'], $relaySecret, true)));
    $fresh = $this->postJson($url, ['extension_id' => $extension->id])->assertOk()->json('ice_servers.0.username');
    expect($fresh)->not->toBe($turn['username']);
    config(['nexvary.webrtc.turn' => 'turns:relay.example.test:5349?transport=udp']);
    $this->postJson($url, ['extension_id' => $extension->id])->assertOk()->assertJsonPath('ice_servers', []);

    config(['nexvary.webrtc.browser_calling' => true]);
    $enabled = $this->postJson($url, ['extension_id' => $extension->id])->assertOk()
        ->assertJsonPath('calls_enabled', true)->assertJsonPath('incoming_enabled', false)->getCookie('__Host-nexvary-rtc', decrypt: false);
    [$callClaims] = explode('.', $enabled->getValue());
    expect(json_decode(base64_decode(strtr($callClaims, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR)['calls'])
        ->toBeTrue();

    config(['nexvary.webrtc.browser_receiving' => true]);
    $this->postJson($url, ['extension_id' => $extension->id])->assertOk()->assertJsonPath('incoming_enabled', true);
    $this->actingAs($other)->postJson($url, ['extension_id' => $extension->id])->assertNotFound();
    $this->actingAs($owner);
    $extension->update(['enabled' => false]);
    $this->postJson($url, ['extension_id' => $extension->id])->assertNotFound();
});

it('checks the current browser session and extension before allowing an issued registration grant', function () {
    config([
        'nexvary.installed' => true,
        'nexvary.webrtc.browser_registration' => true,
        'nexvary.webrtc.registration_signing_key' => bin2hex(random_bytes(32)),
        'app.url' => 'https://console.example.test',
    ]);
    $tenant = Tenant::factory()->create(['status' => 'active']);
    $password = \Illuminate\Support\Str::random(25);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'password' => $password]);
    $extension = Extension::factory()->create([
        'tenant_id' => $tenant->id, 'user_id' => $user->id, 'number' => '1101', 'enabled' => true,
    ]);
    $sessionCookie = config('session.cookie');
    $login = $this->post(route('login.post'), ['email' => $user->email, 'password' => $password])->assertRedirect();
    $this->withCookie($sessionCookie, $login->getCookie($sessionCookie)->getValue())->withCredentials();
    $grant = $this->postJson(route('rtc.registration'), ['extension_id' => $extension->id])
        ->assertOk()->getCookie('__Host-nexvary-rtc', decrypt: false)->getValue();
    $url = route('api.rtc.grant');
    $this->getJson($url)->assertUnauthorized();
    $this->withToken($grant)->getJson($url)->assertNoContent();
    $this->withToken($grant.'x')->getJson($url)->assertUnauthorized();

    $extension->update(['enabled' => false]);
    $this->withToken($grant)->getJson($url)->assertForbidden();
    $extension->update(['enabled' => true]);
    $this->withToken($grant)->getJson($url)->assertNoContent();

    $this->post(route('logout'))->assertRedirect();
    $this->withToken($grant)->getJson($url)->assertForbidden();

    $this->travel(121)->seconds();
    $this->withToken($grant)->getJson($url)->assertUnauthorized();
});
