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
        ->has('extensions', 1)->where('extensions.0.id', $extension->id)->missing('extensions.0.sip_password'));
    $issued = $this->postJson($url, ['extension_id' => $extension->id])->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('socket', 'wss://console.example.test:7443/rtc/register')
        ->assertJsonPath('address', 'sip:1101@'.$tenant->sipDomain())
        ->assertJsonMissingPath('ticket');
    $cookie = $issued->getCookie('__Host-nexvary-rtc', decrypt: false);
    expect($cookie->isSecure())->toBeTrue()->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')->and($cookie->getPath())->toBe('/');
    [$body, $signature] = explode('.', $cookie->getValue());
    $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    expect($claims['extension'])->toBe($extension->id)->and($claims['tenant'])->toBe($tenant->id)
        ->and($claims['exp'] - now()->timestamp)->toBeGreaterThan(0)->toBeLessThanOrEqual(120);
    expect(base64_decode(strtr($signature, '-_', '+/')))
        ->toBe(hash_hmac('sha256', $body, config('nexvary.webrtc.registration_signing_key'), true));

    $extension->update(['enabled' => false]);
    $this->postJson($url, ['extension_id' => $extension->id])->assertNotFound();
});
