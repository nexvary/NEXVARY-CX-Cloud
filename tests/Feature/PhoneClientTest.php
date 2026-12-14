<?php

use App\Models\Extension;
use App\Models\OutboundRoute;
use App\Models\SipProfile;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Models\User;
use App\Services\PBX\ConfigValidationService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['slug' => 'synthetic']);
    config(['nexvary.installed' => true, 'nexvary.freeswitch.fusionpbx' => false,
        'nexvary.phone_tenant' => $this->tenant->id]);
    $this->url = 'https://localhost/api/mobile/v1/phone';
    $this->password = Str::random(20);
    $line = fn ($number, $tenant = null) => Extension::factory()->create([
        'tenant_id' => $tenant ?? $this->tenant->id, 'number' => $number, 'description' => "Desk $number",
        'sip_password' => hash('sha256', $this->password),
    ]);
    $this->a = $line('109');
    $this->b = $line('110');
    $this->c = $line('112');
    $this->other = $line('111', Tenant::factory()->create()->id);
    $this->login = function ($extension) {
        $response = $this->postJson("$this->url/login", ['number' => $extension->number, 'password' => $this->password]);
        $response->assertOk()->assertJsonPath('realm', 'synthetic.pbx')->assertJsonMissingPath('sip_password');
        $this->withToken($response->json('token'));
    };
});

it('confines the phone directory to its installed tenant and exposes only safe fields', function () {
    $this->mock(FreeSwitchService::class)->shouldReceive('tenantRegistrationNumbers')
        ->once()->with('synthetic.pbx')->andReturn(['109']);
    $this->getJson("$this->url/directory")->assertUnauthorized();
    $this->postJson("$this->url/login", ['number' => '111', 'password' => $this->password])->assertUnauthorized();
    ($this->login)($this->a);
    $this->getJson("$this->url/directory")->assertOk()->assertJsonCount(3, 'lines')
        ->assertJsonPath('lines.0.online', true)->assertJsonPath('lines.1.online', false)
        ->assertJsonMissingPath('lines.0.sip_password')->assertJsonMissing(['number' => '111']);
    $this->postJson("$this->url/logout")->assertOk();
    $this->getJson("$this->url/directory")->assertUnauthorized();
});

it('refuses misconfigured installations, HTTP, disabled lines and stale sessions', function () {
    $login = ['number' => '109', 'password' => $this->password];
    $this->postJson(str_replace('https:', 'http:', "$this->url/login"), $login)->assertNotFound();
    ($this->login)($this->a);
    $this->a->update(['sip_password' => hash('sha256', Str::random(22))]);
    $this->getJson("$this->url/directory")->assertUnauthorized();
    ($this->login)($this->b);
    $this->b->update(['enabled' => false]);
    $this->getJson("$this->url/directory")->assertUnauthorized();
    ($this->login)($this->c);
    $this->travel(31)->days();
    $this->getJson("$this->url/directory")->assertUnauthorized();
    config(['nexvary.phone_tenant' => null]);
    $this->postJson("$this->url/login", $login)->assertNotFound();
});

it('separates internal, forwarded and E164 destinations and previews the matching trunk', function () {
    ($this->login)($this->a);
    $preview = fn ($number, $mode) => $this->postJson("$this->url/preview", compact('number', 'mode'));
    $preview('110', 'internal')->assertOk()->assertJsonPath('label', 'Desk 110');
    $preview('111', 'internal')->assertNotFound();
    $this->b->update(['forward_enabled' => true]);
    $preview('110', 'internal')->assertNotFound();
    $preview('110', 'external')->assertUnprocessable();
    $preview('+12025550100', 'internal')->assertUnprocessable();
    $preview('+12025550100', 'external')->assertNotFound();
    $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Demo', 'sip_host' => 'test.invalid', 'enabled' => true]);
    $route = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Synthetic', 'dial_pattern' => '^\\+(1[0-9]{10})$',
        'enabled' => true, 'trunk_id' => $trunk->id]);
    $preview('+12025550100', 'external')->assertOk()->assertJsonPath('label', 'Demo')->assertJsonMissingPath('sip_host');
    $route->update(['allowed_roles' => ['admin']]);
    $preview('+12025550100', 'external')->assertForbidden();
});

it('protects conversations and images and deduplicates retries without storing plaintext', function () {
    ($this->login)($this->a);
    $peer = $this->b->id;
    $picture = imagecreatetruecolor(12, 12);
    ob_start();
    imagejpeg($picture);
    $payload = ['text' => 'مرحباً', 'photo' => base64_encode(ob_get_clean()), 'nonce' => (string) Str::uuid()];
    $this->postJson("$this->url/chat/$peer", ['photo' => 'YQ=='] + $payload)->assertUnprocessable();
    $this->postJson("$this->url/chat/{$this->other->id}", $payload)->assertNotFound();
    $id = $this->postJson("$this->url/chat/$peer", $payload)->assertOk()->json('id');
    $this->postJson("$this->url/chat/$peer", $payload)->assertOk()->assertJsonPath('id', $id);
    $this->postJson("$this->url/chat/$peer", ['text' => 'other'] + $payload)->assertConflict();
    $row = DB::table('phone_messages')->sole();
    expect($row->body)->not->toContain($payload['text'])->and($row->photo)->not->toEqual($payload['photo']);
    ($this->login)($this->c);
    $this->getJson("$this->url/photo/$id")->assertNotFound();
    $this->getJson("$this->url/chat/{$this->a->id}")->assertOk()->assertJsonCount(0, 'messages');
    $this->getJson("$this->url/chat/$peer")->assertJsonCount(0, 'messages');
    ($this->login)($this->b);
    $this->getJson("$this->url/photo/$id")->assertOk()->assertJsonStructure(['photo']);
    $this->getJson("$this->url/chat/{$this->a->id}")->assertJsonPath('messages.0.mine', false)
        ->assertJsonPath('messages.0.text', $payload['text'])->assertJsonPath('messages.0.photo', true);
});

it('isolates photos and history across staff reassignment and invalidates revoked sessions', function () {
    $employee = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->a->update(['user_id' => $employee->id]);
    ($this->login)($this->a);
    $peer = $this->b->id;
    ob_start();
    imagejpeg(imagecreatetruecolor(12, 12));
    $packet = ['nonce' => (string) Str::uuid(), 'photo' => base64_encode(ob_get_clean())];
    $id = $this->postJson("$this->url/chat/$peer", $packet)->assertOk()->json('id');
    $original = $this->password;
    $this->password = Str::random(20);
    $this->a->update(['sip_password' => hash('sha256', $this->password)]);
    $this->getJson("$this->url/photo/$id")->assertUnauthorized();
    ($this->login)($this->a);
    $this->getJson("$this->url/photo/$id")->assertOk();
    $this->getJson("$this->url/chat/$peer")->assertJsonCount(1, 'messages');
    $employee->update(['active' => false]);
    $this->getJson("$this->url/photo/$id")->assertUnauthorized();
    $this->a->update(['user_id' => User::factory()->create(['tenant_id' => $this->tenant->id])->id]);
    ($this->login)($this->a);
    $this->getJson("$this->url/photo/$id")->assertNotFound();
    $this->getJson("$this->url/chat/$peer")->assertOk()->assertJsonCount(0, 'messages');
    $this->postJson("$this->url/chat/$peer", $packet)->assertConflict();
    $this->password = $original;
    ($this->login)($this->b);
    $this->getJson("$this->url/photo/$id")->assertNotFound();
    $this->getJson("$this->url/chat/{$this->a->id}")->assertOk()->assertJsonCount(0, 'messages');
    $this->tenant->increment('access_generation');
    $this->getJson("$this->url/chat/{$this->a->id}")->assertUnauthorized();
});

it('separates shared inboxes when the unassigned SIP credential changes', function () {
    ($this->login)($this->a);
    $peer = $this->b->id;
    $this->postJson("$this->url/chat/$peer", ['text' => 'desk', 'nonce' => (string) Str::uuid()])->assertOk();
    $this->password = Str::random(20);
    $this->b->update(['sip_password' => hash('sha256', $this->password)]);
    ($this->login)($this->b);
    $this->getJson("$this->url/chat/{$this->a->id}")->assertOk()->assertJsonCount(0, 'messages');
});

it('preserves voice defaults and renders optional video in both directions over a secure listener', function () {
    $codecs = ['PCMA', 'VP8', 'H264'];
    expect(SipProfile::defaultCodecs())->not->toContain('VP8', 'H264');
    expect(ConfigValidationService::validateSipProfile(['codecs' => $codecs])['valid'])->toBeTrue();
    $profile = SipProfile::factory()->create([
        'tenant_id' => $this->tenant->id, 'type' => 'internal', 'sip_port' => 6090,
        'tls_port' => 6091, 'tls_enabled' => true, 'srtp_mode' => 'mandatory', 'codecs' => $codecs,
    ]);
    $xml = FusionPbxConfigService::make()->renderSipProfileXml($profile, $this->tenant->sipDomain());
    expect($xml)->toContain('name="inbound-codec-prefs" value="PCMA,VP8,H264"',
        'name="outbound-codec-prefs" value="PCMA,VP8,H264"', 'name="tls-sip-port" value="6091"',
        'name="require-secure-rtp" value="true"');
});

it('returns the configured secure port and orders recent conversations without exposing content to other lines', function () {
    config(['nexvary.freeswitch.tls_port' => 6091]);
    $credentials = ['number' => $this->a->number, 'password' => $this->password];
    $this->postJson("$this->url/login", $credentials)->assertOk()->assertJsonPath('tlsPort', 6091);
    $this->mock(FreeSwitchService::class)->shouldReceive('tenantRegistrationNumbers')->andReturn(['109', '110']);
    ($this->login)($this->a);
    $text = 'confidential synthetic test';
    $message = $this->postJson("$this->url/chat/{$this->b->id}", ['text' => $text, 'nonce' => (string) Str::uuid()])
        ->assertOk()->json('id');
    $this->getJson("$this->url/directory")->assertJsonPath('lines.1.latest', $message)
        ->assertJsonMissingPath('lines.1.sip_password')->assertDontSee($text);
    ($this->login)($this->b);
    $this->getJson("$this->url/directory")->assertJsonPath('lines.0.latest', $message);
    ($this->login)($this->c);
    $this->getJson("$this->url/directory")->assertJsonPath('lines.0.latest', null)->assertJsonPath('lines.1.latest', null);
    config(['nexvary.freeswitch.tls_port' => 0]);
    $this->postJson("$this->url/login", $credentials)->assertStatus(503);
});

it('negotiates the international dial string without replacing the reviewed destination', function () {
    ($this->login)($this->b);
    $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Lab', 'sip_host' => 'test.invalid', 'enabled' => true]);
    $route = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Digits', 'dial_pattern' => '^1[0-9]{10}$',
        'enabled' => true, 'trunk_id' => $trunk->id]);
    $payload = ['number' => '+12025550100', 'mode' => 'external'];
    $preview = fn () => $this->postJson("$this->url/preview", $payload + ['flexible' => true]);
    $this->postJson("$this->url/preview", $payload)->assertNotFound();
    $preview()->assertOk()->assertJsonPath('target', $payload['number'])->assertJsonPath('dial', '12025550100')
        ->assertJsonPath('route', $route->id)->assertJsonPath('id', $trunk->id);
    $route->update(['trunk_prefix' => '999']);
    $preview()->assertForbidden();
    $route->update(['trunk_prefix' => '', 'allowed_roles' => ['admin']]);
    $preview()->assertForbidden();
    $route->update(['allowed_roles' => []]);
    $direct = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Direct', 'dial_pattern' => '^\+1[0-9]{10}$',
        'enabled' => true, 'trunk_id' => $trunk->id, 'allowed_roles' => ['admin']]);
    $preview()->assertForbidden();
    $direct->update(['allowed_roles' => []]);
    $preview()->assertOk()->assertJsonPath('dial', $payload['number'])->assertJsonPath('route', $direct->id);
    $direct->update(['enabled' => false]);
    Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '12025550100']);
    $preview()->assertStatus(409);
});
