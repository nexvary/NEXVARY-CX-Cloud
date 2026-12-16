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
    $log = \Illuminate\Support\Facades\Log::spy();
    $this->postJson("$this->url/preview", $payload)->assertNotFound();
    $accepted = $preview()->assertOk()->assertJsonPath('target', $payload['number'])->assertJsonPath('dial', '12025550100')
        ->assertJsonPath('route', $route->id)->assertJsonPath('id', $trunk->id);
    $log->shouldHaveReceived('info')->with('phone.preview.approved', [
        'request_id' => $accepted->headers->get('X-Request-ID'), 'status' => 200, 'dial_format' => 'digits',
    ])->once();
    $route->update(['trunk_prefix' => '999']);
    $preview()->assertForbidden();
    $route->update(['trunk_prefix' => '', 'allowed_roles' => ['admin']]);
    $preview()->assertForbidden();
    $route->update(['allowed_roles' => []]);
    $direct = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Direct', 'dial_pattern' => '^\+1[0-9]{10}$',
        'enabled' => true, 'trunk_id' => $trunk->id, 'allowed_roles' => ['admin']]);
    $preview()->assertForbidden();
    $direct->update(['allowed_roles' => []]);
    $plus = $preview()->assertOk()->assertJsonPath('dial', $payload['number'])->assertJsonPath('route', $direct->id);
    $log->shouldHaveReceived('info')->with('phone.preview.approved', [
        'request_id' => $plus->headers->get('X-Request-ID'), 'status' => 200, 'dial_format' => 'e164',
    ])->once();
    $log->shouldHaveReceived('info')->twice();
    $direct->update(['enabled' => false]);
    Extension::factory()->create(['tenant_id' => $this->tenant->id, 'number' => '12025550100']);
    $preview()->assertStatus(409);
});

it('previews the same international route as the local FreeSWITCH projection', function () {
    ($this->login)($this->b);
    $tenant = $this->tenant;
    $gateway = Trunk::create(['tenant_id' => $tenant->id, 'name' => 'EG lab', 'sip_host' => 'eg.invalid', 'enabled' => true]);
    $route = OutboundRoute::create(['tenant_id' => $tenant->id, 'name' => 'EG digits', 'dial_pattern' => '^(2010[0-9]{8})$',
        'trunk_prefix' => '+', 'priority' => 10, 'enabled' => true, 'trunk_id' => $gateway->id]);
    $preview = fn ($number) => $this->postJson("$this->url/preview", ['mode' => 'external', 'number' => $number, 'flexible' => true]);
    $expected = ['dial' => '201000000000', 'label' => $gateway->name, 'id' => $gateway->id, 'route' => $route->id];
    $number = '+201000000000';
    $quote = $preview($number)->assertOk()->assertExactJson($expected + ['target' => $number])->json();
    $preview($expected['dial'])->assertOk()->assertExactJson($expected + ['target' => $expected['dial']]);
    $preview($number)->assertExactJson($quote);
    $dir = sys_get_temp_dir().'/phone-dialplan-'.Str::uuid();
    \Illuminate\Support\Facades\File::makeDirectory($dir);
    config(['nexvary.freeswitch.conf_dir' => $dir]);
    $this->mock(FreeSwitchService::class)->shouldReceive('reloadDialplan')->once()->andReturn(true);
    try {
        app(\App\Services\PBX\OutboundRouteProvisioningService::class)->reconcile($tenant->id, $tenant->sipDomain());
        $xml = simplexml_load_file("$dir/dialplan/{$tenant->sipDomain()}/nexvary-outbound-routes.xml");
        $condition = $xml->xpath("//extension[@name='nexvary-outbound-{$quote['route']}']/condition")[0];
        expect(preg_match('/'.$condition['expression'].'/D', $quote['dial'], $groups))->toBe(1);
        $bridge = (string) $condition->xpath("action[@application='bridge']")[0]['data'];
        expect(str_replace('$1', $groups[1], $bridge))->toBe("sofia/gateway/nexvary-{$quote['id']}/$number");
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
    $gateway->update(['enabled' => false]);
    $preview($number)->assertNotFound();
    $gateway->update(['enabled' => true]);
    $foreign = Trunk::create(['tenant_id' => $this->other->tenant_id, 'name' => 'Other', 'sip_host' => 'other.invalid', 'enabled' => true]);
    $route->update(['trunk_id' => $foreign->id]);
    $preview($number)->assertNotFound()->assertJsonMissing(['label' => 'Other']);
});

it('honours translations and refuses altered destinations, freezes, queues and blocked callers', function () {
    ($this->login)($this->b);
    $id = $this->tenant->id;
    $gateway = Trunk::create(['tenant_id' => $id, 'name' => 'Test', 'sip_host' => 'test.invalid', 'enabled' => true]);
    OutboundRoute::create(['tenant_id' => $id, 'name' => 'Digits', 'dial_pattern' => '^2010[0-9]{8}$',
        'enabled' => true, 'trunk_id' => $gateway->id]);
    $number = '+201000000000';
    $preview = fn () => $this->postJson("$this->url/preview", ['mode' => 'external', 'number' => $number, 'flexible' => true]);
    $translation = \App\Models\NumberTranslation::create(['tenant_id' => $id, 'name' => 'Strip plus', 'enabled' => true,
        'direction' => 'outbound', 'pattern' => '^\+(2010[0-9]{8})$', 'replace' => '$1']);
    $preview()->assertOk()->assertJsonPath('dial', $number)->assertJsonPath('id', $gateway->id);
    $translation->update(['add_prefix' => '9']);
    $preview()->assertForbidden();
    $translation->update(['enabled' => false]);
    $freeze = \App\Models\CallFreeze::create(['tenant_id' => $id, 'scope' => 'gateway', 'trunk_id' => $gateway->id,
        'reason' => 'Test', 'activated_by' => Str::uuid(), 'activated_at' => now(), 'active' => true]);
    $preview()->assertForbidden();
    $freeze->update(['scope' => 'tenant', 'trunk_id' => null]);
    $preview()->assertForbidden();
    $freeze->update(['active' => false]);
    foreach ([['denied_prefixes' => ['2010']], ['allowed_prefixes' => ['44']]] as $policy) {
        $this->tenant->update(['settings' => ['outbound_policy' => $policy]]);
        $preview()->assertForbidden();
    }
    $this->tenant->update(['settings' => []]);
    \App\Models\CallQueue::create(['tenant_id' => $id, 'name' => 'Queue', 'extension' => '201000000000']);
    $preview()->assertStatus(409);
    $this->mock(\App\Services\Billing\OutboundBillingLimits::class)->shouldReceive('forTenant')
        ->once()->with($id)->andReturn(['blocked' => ['110']]);
    $preview()->assertForbidden();
});

it('requires every digit of a literal route and never falls through a denied or unavailable gateway', function () {
    ($this->login)($this->b);
    $tenant = $this->tenant->id;
    $gateway = fn ($name) => Trunk::create(['tenant_id' => $tenant, 'name' => $name,
        'sip_host' => 'gateway.invalid', 'enabled' => true]);
    $primary = $gateway('Preferred');
    $secondary = $gateway('Backup');
    $route = fn ($trunk, $priority) => OutboundRoute::create(['tenant_id' => $tenant, 'name' => $trunk->name,
        'enabled' => true, 'dial_pattern' => '\\+12025550123', 'priority' => $priority, 'trunk_id' => $trunk->id]);
    $backup = $route($secondary, 20);
    $first = $route($primary, 10);
    $preview = fn ($number) => $this->postJson("$this->url/preview", ['number' => $number, 'mode' => 'external', 'flexible' => true]);
    foreach (['+12025550123', '12025550123'] as $input) {
        $preview($input)->assertOk()->assertExactJson(['target' => $input, 'dial' => '+12025550123',
            'id' => $primary->id, 'label' => $primary->name, 'route' => $first->id]);
    }
    $preview('+12025550124')->assertNotFound()->assertJsonMissingPath('label')
        ->assertHeader('X-Preview-Error', 'destination_unmatched');
    $first->update(['allowed_roles' => ['admin']]);
    $preview('+12025550123')->assertForbidden();
    $first->update(['allowed_roles' => []]);
    $primary->update(['enabled' => false]);
    $preview('+12025550123')->assertNotFound()->assertJsonMissingPath('label')
        ->assertHeader('X-Preview-Error', 'gateway_unavailable');
    $first->update(['enabled' => false]);
    $preview('+12025550123')->assertOk()->assertJsonPath('route', $backup->id)->assertJsonPath('id', $secondary->id);
    $this->travel(31)->days();
    $preview('+12025550123')->assertUnauthorized()->assertHeader('X-Preview-Error', 'session_invalid');
});

it('correlates failed previews without logging destinations, session data or client-supplied IDs', function () {
    ($this->login)($this->b);
    $this->withHeader('X-Request-ID', 'untrusted');
    $logger = \Illuminate\Support\Facades\Log::spy();
    $request = fn ($mode, $number) => $this->postJson("$this->url/preview", compact('mode', 'number') + ['flexible' => true]);
    $ok = $request('internal', '109')->assertOk()->assertHeaderMissing('X-Preview-Error');
    $missing = $request('external', '+12025550123')->assertNotFound()->assertHeader('X-Preview-Error', 'no_active_route');
    $id = $missing->headers->get('X-Request-ID');
    expect($id)->toMatch('/^[0-9a-f]{32}$/D')->not->toBe($ok->headers->get('X-Request-ID'));
    $logger->shouldHaveReceived('notice')->once()->with('phone.preview.failed', [
        'request_id' => $id, 'status' => 404, 'reason' => 'no_active_route',
    ]);
    $request('internal', '111')->assertNotFound()->assertHeader('X-Preview-Error', 'extension_unavailable');
    $request('external', '+invalid')->assertUnprocessable()->assertHeader('X-Preview-Error', 'invalid_request');
});

it('quotes the assigned retail tariff without posting a debit or exposing account details', function () {
    $id = $this->tenant->id;
    $table = \App\Models\RateTable::create(['name' => 'Synthetic retail', 'currency' => 'GBP', 'enabled' => true]);
    $account = \App\Models\BillingAccount::create(['tenant_id' => $id, 'name' => 'Synthetic', 'currency' => 'GBP',
        'balance' => '10.000000', 'rate_table_id' => $table->id, 'enabled' => true]);
    foreach (['1' => '1.000000', '1202' => '0.060000'] as $prefix => $rate) {
        DB::table('rates')->insert(['id' => (string) Str::uuid(), 'rate_table_id' => $table->id,
            'prefix' => $prefix, 'rate_per_minute' => $rate, 'connection_fee' => '0.003000', 'billing_increment' => 6]);
    }
    $this->b->forceFill(['billing_account_id' => $account->id])->save();
    $gateway = Trunk::create(['tenant_id' => $id, 'name' => 'Demo', 'sip_host' => 'gateway.invalid', 'enabled' => true]);
    OutboundRoute::create(['tenant_id' => $id, 'name' => 'Demo', 'enabled' => true,
        'dial_pattern' => '\\+12025550123', 'priority' => 10, 'trunk_id' => $gateway->id]);
    ($this->login)($this->b);
    $preview = fn () => $this->postJson("$this->url/preview", ['number' => '+12025550123', 'mode' => 'external', 'flexible' => true]);
    $preview()->assertOk()->assertJsonPath('estimate', '0.063000 GBP')->assertJsonMissingPath('balance');
    expect($account->fresh()->balance)->toBe('10.000000');
    $this->other->billing_account_id = $account->id;
    expect(app(\App\Services\Billing\RatingEngine::class)->firstMinute($this->other, '+12025550123'))->toBeNull();
    ($this->login)($this->a);
    $preview()->assertOk()->assertJsonMissingPath('estimate');
});

it('rechecks line roles between the Android quote and confirmation', function () {
    $tenant = $this->tenant->id;
    $user = User::factory()->create(['tenant_id' => $tenant]);
    $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $this->a->update(['user_id' => $user->id]);
    ($this->login)($this->a);
    $trunk = Trunk::create(['tenant_id' => $tenant, 'name' => 'Restricted', 'sip_host' => 'test.invalid', 'enabled' => true]);
    $route = OutboundRoute::create(['tenant_id' => $tenant, 'name' => 'Lab', 'dial_pattern' => '[+]12025550100',
        'enabled' => true, 'trunk_id' => $trunk->id, 'allowed_roles' => ['admin']]);
    $preview = fn () => $this->postJson("$this->url/preview", [
        'number' => '+12025550100', 'mode' => 'external', 'flexible' => true,
    ]);
    $preview()->assertOk()->assertJsonPath('route', $route->id);
    $user->removeRole('admin');
    $preview()->assertForbidden();
});

it('traces pre-controller refusals and conceals tenant configuration on preview 404', function () {
    $request = fn () => $this->postJson("$this->url/preview", [
        'mode' => 'external', 'number' => '+12025550123', 'flexible' => true,
    ]);
    $log = \Illuminate\Support\Facades\Log::spy();
    config(['nexvary.freeswitch.fusionpbx' => true]);
    $blocked = $request()->assertForbidden()->assertHeader('X-Preview-Error', 'call_denied');
    $previous = $blocked->headers->get('X-Request-ID');
    expect($previous)->toMatch('/^[0-9a-f]{32}$/D');
    config(['nexvary.freeswitch.fusionpbx' => false]);
    foreach (['invalid' => 'organization_unconfigured', (string) Str::uuid() => 'organization_unavailable'] as $tenant => $reason) {
        config(['nexvary.phone_tenant' => $tenant]);
        $response = $request()->assertNotFound()->assertHeader('X-Preview-Error', 'preview_unavailable')
            ->assertDontSee($tenant)->assertDontSee($reason);
        $id = $response->headers->get('X-Request-ID');
        expect($id)->toMatch('/^[0-9a-f]{32}$/D')->not->toBe($previous);
        $log->shouldHaveReceived('notice')->with('phone.preview.failed', [
            'request_id' => $id, 'status' => 404, 'reason' => $reason,
        ])->once();
        $previous = $id;
    }
});

it('keeps preview throttling in force and attaches a trace to its response', function () {
    ($this->login)($this->b);
    $preview = fn () => $this->postJson("$this->url/preview", ['mode' => 'internal', 'number' => '109']);
    for ($i = 0; $i < 60; $i++) {
        $preview()->assertOk();
    }
    $limited = $preview()->assertStatus(429)->assertHeader('Retry-After')
        ->assertHeader('X-Preview-Error', 'rate_limited');
    expect($limited->headers->get('X-Request-ID'))->toMatch('/^[0-9a-f]{32}$/D');
});

it('binds privacy to the approved gateway, route and authenticated line without revealing its number', function () {
    config(['nexvary.freeswitch.admission_url' => 'http://127.0.0.1',
        'nexvary.freeswitch.admission_secret' => str_repeat('s', 32)]);
    $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Private test',
        'sip_host' => 'test.invalid', 'enabled' => true, 'caller_id_number' => '+12025550100'])->refresh();
    $route = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Synthetic mobile',
        'dial_pattern' => '^2010[0-9]{8}$', 'enabled' => true, 'trunk_id' => $trunk->id]);
    ($this->login)($this->a);
    $preview = fn ($private) => $this->postJson("$this->url/preview", [
        'number' => '+201000000000', 'flexible' => true, 'mode' => 'external', 'privacy' => $private,
    ]);
    $preview(false)->assertOk();
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'privacy_unsupported');
    $policy = ['mode' => 'telnyx', 'binding' => \App\Services\PBX\CallerPrivacy::binding($trunk),
        'lines' => [$this->a->id], 'routes' => [$route->id]];
    $this->tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 60],
        'outbound_identity_v1' => [$trunk->id => $policy]]]);
    $preview(true)->assertOk()->assertJsonPath('privacy', true)->assertJsonMissingPath('number');
    ($this->login)($this->b);
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'privacy_denied');
    $preview(false)->assertOk();
    $trunk->update(['caller_id_number' => '+12025550101']);
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'identity_conflict');
});

it('isolates SIP diagnostics and verifies draft scope, storage and gateway selection', function () {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $home = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'SIP lab', 'sip_host' => 'lab.invalid', 'enabled' => true]);
    $away = Trunk::create(['tenant_id' => $this->other->tenant_id, 'name' => 'Other', 'sip_host' => 'away.invalid', 'enabled' => true]);
    $draft = ['name' => 'Egypt lab', 'trunk_id' => $home->id, 'extension' => '109', 'number' => '+201000000000',
        'dial_pattern' => '2010[0-9]{8}', 'priority' => 10, 'enabled' => true, 'privacy' => false];
    $url = route('pbx.sip-test');
    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id]))->postJson($url, $draft)->assertForbidden();
    $this->actingAs($admin)->get(route('pbx.sip-center'))->assertInertia(fn ($page) => $page
        ->component('PBX/SipCenter')->has('gateways', 1)->where('gateways.0.id', $home->id)->missing('gateways.0.password'));
    $this->postJson($url, ['trunk_id' => $away->id] + $draft)->assertNotFound();
    $this->postJson($url, ['extension' => '111'] + $draft)->assertNotFound();
    $this->postJson($url, ['scope' => 'admin'] + $draft)->assertOk()->assertJsonPath('error', 'line_denied');
    $this->postJson($url, ['privacy' => true] + $draft)->assertOk()->assertJsonPath('error', 'privacy_unsupported');
    $this->postJson($url, ['number' => '+201100000000'] + $draft)->assertOk()->assertJsonPath('error', 'unmatched');
    $this->postJson($url, $draft)->assertOk()->assertJsonPath('gateway', $home->name)->assertJsonPath('route', null);
    expect(OutboundRoute::forTenant($this->tenant->id)->count())->toBe(0);
    $dir = sys_get_temp_dir().'/sip-center-'.Str::uuid();
    \Illuminate\Support\Facades\File::makeDirectory($dir);
    config(['nexvary.freeswitch.conf_dir' => $dir]);
    $this->mock(FreeSwitchService::class)->shouldReceive('reloadDialplan')->once()->andReturn(true);
    try {
        $this->post(route('pbx.outbound_routes.store'), $draft)->assertRedirect(route('pbx.outbound_routes.index'));
        $saved = OutboundRoute::forTenant($this->tenant->id)->sole();
        expect($saved->dial_pattern)->toBe($draft['dial_pattern'])->and($saved->trunk_id)->toBe($home->id);
        $this->postJson($url, ['priority' => 20] + $draft)->assertOk()->assertJsonPath('route', $saved->name);
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
});

it('requires switch readiness and activates admission once before authorizing private routes', function () {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $body = ['organization' => $this->tenant->id, 'confirmed' => true, 'enabled' => true,
        'allowed_prefixes' => ['2010'], 'denied_prefixes' => ['20109'], 'maximum_seconds' => 90,
        'concurrent_limit' => 2, 'reserve_spending' => true];
    $url = route('pbx.sip-activate');
    $this->actingAs($user)->postJson($url, $body)->assertForbidden();
    $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $this->actingAs($user);
    $dir = sys_get_temp_dir().'/admission-'.Str::uuid();
    \Illuminate\Support\Facades\File::makeDirectory($dir);
    config(['nexvary.freeswitch.conf_dir' => $dir, 'nexvary.freeswitch.admission_url' => 'http://127.0.0.1',
        'nexvary.freeswitch.admission_secret' => Str::random(48), 'nexvary.freeswitch.cdr_secret' => null]);
    $fs = $this->mock(FreeSwitchService::class);
    $fs->shouldReceive('api')->andReturnUsing(fn ($cmd) => str_starts_with($cmd, 'curl ') ? 'NX-PROBE:'.substr($cmd, -32) : 'true');
    $fs->shouldReceive('reloadDialplan')->andReturn(true);
    try {
        $this->postJson($url, $body)->assertStatus(503);
        config(['nexvary.freeswitch.cdr_secret' => Str::random(48)]);
        $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Test', 'sip_host' => 'lab.invalid',
            'enabled' => true, 'caller_id_number' => '+12025550100']);
        $route = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Allowed', 'enabled' => true,
            'dial_pattern' => '2010[0-9]{8}', 'trunk_id' => $trunk->id]);
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, ['maximum_seconds' => 3600] + $body)->assertConflict();
        $policy = ['confirmed' => true, 'mode' => 'telnyx', 'number' => $trunk->caller_id_number,
            'lines' => [$this->a->id], 'routes' => [$route->id]];
        $path = route('pbx.sip-policy', $trunk);
        $this->patchJson($path, ['lines' => [$this->other->id]] + $policy)->assertUnprocessable();
        $this->patchJson($path, $policy)->assertOk()->assertJsonPath('saved', true);
        $settings = $this->tenant->refresh()->settings;
        expect($settings['outbound_policy']['maximum_seconds'])->toBe(90)
            ->and($settings['outbound_policy']['reserve_spending'])->toBeTrue()
            ->and($settings['outbound_identity_v1'][$trunk->id]['lines'])->toBe([$this->a->id]);
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
});

it('projects authenticated CDRs once per participant and never exposes withheld peers', function () {
    config(['nexvary.freeswitch.cdr_secret' => 'synthetic-cdr']);
    $post = function ($from, $to, $private, $cause, $auth = '') {
        $uuid = (string) Str::uuid();
        $start = time() - 30;
        $end = $start + 20;
        $xml = "<cdr><variables><uuid>$uuid</uuid><direction>inbound</direction><domain_name>synthetic.pbx</domain_name>"
            ."<nexvary_tenant_id>{$this->tenant->id}</nexvary_tenant_id><start_epoch>$start</start_epoch><end_epoch>$end</end_epoch>"
            ."<caller_id_number>$from</caller_id_number><caller_id_name>Protected Name</caller_id_name><destination_number>$to</destination_number>"
            ."<sip_auth_username>$auth</sip_auth_username><sip_auth_realm>synthetic.pbx</sip_auth_realm><sip_h_Privacy>$private</sip_h_Privacy>"
            ."<duration>20</duration><billsec>0</billsec><hangup_cause>$cause</hangup_cause></variables></cdr>";
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', route('webhooks.freeswitch.cdr'), [], [], [], [
                'CONTENT_TYPE' => 'text/xml', 'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('nexvary:synthetic-cdr'),
            ], $xml)->assertOk();
        }
    };
    $post('109', '110', '', 'NO_ANSWER', '109');
    $post('+12025550100', '110', 'id', 'CALL_REJECTED');
    $post('+12025550101', '109', '', 'NO_ANSWER');
    $endpoint = "$this->url/calls";
    $this->getJson($endpoint)->assertUnauthorized();
    ($this->login)($this->a);
    $this->getJson($endpoint)->assertOk()->assertJsonCount(2, 'calls')->assertJsonFragment(['number' => '110', 'outgoing' => true])
        ->assertJsonFragment(['number' => '+12025550101'])->assertJsonMissingPath('calls.0.tenant_id');
    ($this->login)($this->b);
    $this->getJson($endpoint)->assertOk()->assertJsonCount(2, 'calls')
        ->assertJsonFragment(['number' => '109', 'status' => 'missed'])
        ->assertJsonFragment(['number' => null, 'status' => 'failed'])
        ->assertDontSee('12025550100')->assertDontSee('12025550101')->assertDontSee('Protected Name');
    ($this->login)($this->c);
    $this->getJson($endpoint)->assertJsonCount(0, 'calls');
    $this->a->update(['sip_password' => hash('sha256', $this->password.'new')]);
    $this->a->update(['user_id' => User::factory()->create(['tenant_id' => $this->tenant->id])->id]);
    $this->a->update(['sip_password' => hash('sha256', $this->password)]);
    ($this->login)($this->a);
    $this->getJson($endpoint)->assertJsonCount(0, 'calls');
});

it('returns the admission choice only to its current originating phone scope', function () {
    $call = (string) Str::uuid();
    $tenant = $this->tenant->id;
    DB::table('call_records')->insert(['id'=>Str::uuid(),'uuid'=>$call,'tenant_id'=>$tenant,
        'direction'=>'outbound','caller_id_number'=>'109','destination_number'=>'+12025550100',
        'phone_origin'=>$this->a->phoneScope(),'phone_private'=>true,'started_at'=>now(),'ended_at'=>now()]);
    DB::table('caller_identity_decisions')->insert(['tenant_id'=>$tenant,'call_id'=>$call,'line'=>$this->a->id,
        'gateway'=>Str::uuid(),'route'=>Str::uuid(),'identity'=>Str::uuid(),'revision'=>1,'requested'=>'company',
        'correlation'=>Str::random(32),'privacy'=>true,'created_at'=>now()]);
    ($this->login)($this->a);
    $this->getJson("$this->url/calls")->assertOk()->assertJsonPath('calls.0.privateRequested',true)
        ->assertJsonPath('calls.0.choice','company')->assertJsonMissingPath('calls.0.gateway')
        ->assertJsonMissingPath('calls.0.correlation');
    $gateway = Trunk::create(['tenant_id'=>$tenant,'name'=>'Lab','provider'=>'telnyx','sip_host'=>'test.invalid',
        'enabled'=>true,'caller_id_number'=>'+12025550100']);
    DB::table('caller_identity_decisions')->where('call_id',$call)->update(['gateway'=>$gateway->id]);
    DB::table('call_records')->where('uuid',$call)->update(['trunk_id'=>$gateway->id]);
    $binding = ['ref'=>'first','line'=>$this->a->id,'connection'=>'lab','gateway'=>$gateway->id];
    $record = $binding+['tenant'=>$tenant,'at'=>time(),'seconds'=>12,'currency'=>'USD','cost'=>'0.01',
        'destinationHash'=>hash_hmac('sha256','12025550100',app('encrypter')->getKey())];
    $display = ['ref'=>'first','tenant'=>$tenant,'call'=>$call,'source'=>'recipient','at'=>time(),'state'=>'DIFFERENT_NUMBER_DISPLAYED'];
    $project = fn ($rows)=>\App\Services\Identity\CarrierEvidence::lab($tenant,$call,$binding,$rows,[$display]);
    expect($project([])['status'])->toBe('PROVIDER_RECORD_PENDING')
        ->and($project([$record,$record])['status'])->toBe('EXACT_MATCH');
    $project([$record]);
    $decision = \App\Services\Identity\Inspector::decisions($tenant,[])->first();
    expect($decision->carrier['differences'])->toBe(['seconds'])
        ->and($decision->verification['display'])->toBe('DIFFERENT_NUMBER_DISPLAYED')
        ->and($decision->verification['rewrite'])->toBeFalse()
        ->and(\App\Services\Identity\CarrierEvidence::projection($this->other->tenant_id,$call))->toBeNull()
        ->and(DB::table('call_charges')->count())->toBe(0);
    DB::table('caller_identity_decisions')->where('call_id',$call)->update(['line'=>$this->b->id]);
    $this->getJson("$this->url/calls")->assertOk()->assertJsonMissingPath('calls.0.choice');
    ($this->login)($this->b);
    $this->getJson("$this->url/calls")->assertOk()->assertJsonCount(0,'calls');
});

it('refuses pending, substituted, replayed and revoked identity choices before billing', function () {
    config(['nexvary.freeswitch.admission_url'=>'http://127.0.0.1',
        'nexvary.freeswitch.cdr_secret'=>Str::random(32), 'nexvary.freeswitch.admission_secret'=>Str::random(32)]);
    $org = $this->tenant;
    $excluded = Extension::factory()->create(['tenant_id'=>$org->id,'number'=>'111',
        'sip_password'=>hash('sha256',$this->password)]);
    $trunk = Trunk::create(['tenant_id'=>$org->id, 'provider'=>'telnyx', 'name'=>'Synthetic trunk',
        'sip_host'=>'test.invalid', 'enabled'=>true, 'caller_id_number'=>'+12025550100'])->refresh();
    $route = OutboundRoute::create(['tenant_id'=>$org->id, 'name'=>'Mobile', 'dial_pattern'=>'^2010[0-9]{8}$',
        'enabled'=>true, 'trunk_id'=>$trunk->id]);
    $org->update(['settings'=>['outbound_policy'=>['maximum_seconds'=>60,'reserve_spending'=>false],
        'outbound_identity_v1'=>[$trunk->id=>['mode'=>'telnyx', 'binding'=>\App\Services\PBX\CallerPrivacy::binding($trunk),
            'lines'=>[$this->a->id,$this->b->id], 'routes'=>[$route->id]]]]]);
    $admin = User::factory()->create();
    $owner = User::factory()->create();
    $change = fn ($action,$revision,$args) => \App\Services\Identity\Registry::change($org->id,
        $action === 'verify' ? $owner->id : $admin->id, $action === 'verify',
        ['operation'=>(string) Str::uuid(), 'revision'=>$revision, 'action'=>$action]+$args);
    $change('add',0,['number'=>'+12025550123', 'label'=>'Synthetic', 'until'=>'+1 day', 'private'=>true,
        'kind'=>'company','gateways'=>[$trunk->id], 'lines'=>[$this->a->id,$this->b->id], 'routes'=>[$route->id]]);
    $id = array_key_first(\App\Services\Identity\Registry::read($org->id)['pool']);
    ($this->login)($this->a);
    $request = ['mode'=>'external', 'flexible'=>true, 'number'=>'+201000000000','identity'=>$id];
    $this->postJson("$this->url/preview", $request)->assertForbidden();
    $change('verify',1,compact('id')+['reference'=>'test-only','until'=>'+1 day']);
    $change('active',2,compact('id'));
    $this->getJson("$this->url/identities")->assertOk()->assertJsonPath('items.0.id',$id);
    $preview = fn () => $this->postJson("$this->url/preview", $request)->assertOk()->assertJsonPath('caller','+12025550123')->json('ticket');
    $admit = fn ($token,$destination='201000000000') => \App\Services\Identity\Review::admit(
        app(\App\Services\PBX\OutboundAdmission::class), $org->id,(string) Str::uuid(),$org->sipDomain(),'109',
        $destination,$trunk->id,$route->id,false,$token);
    $ticket = $preview();
    // Two independent phone sessions. Logging out 110 invalidates its pending review only.
    ($this->login)($excluded);
    $this->postJson("$this->url/preview",$request)->assertForbidden();
    ($this->login)($this->b);
    $second = $preview();
    $this->postJson("$this->url/logout")->assertOk();
    expect(fn () => \App\Services\Identity\Review::admit(
        app(\App\Services\PBX\OutboundAdmission::class),$org->id,(string)Str::uuid(),$org->sipDomain(),'110',
        '201000000000',$trunk->id,$route->id,false,$second))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    ($this->login)($this->a);
    expect(fn () => $admit($ticket,'201000000001'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($admit($ticket))->toBe([60,'+12025550123']);
    expect(fn () => $admit($ticket))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $ticket = $preview();
    $this->postJson("$this->url/logout")->assertOk();
    expect(fn () => $admit($ticket))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    ($this->login)($this->a);
    $ticket = $preview();
    $change('suspended',3,compact('id'));
    expect(fn () => $admit($ticket))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(DB::table('caller_identity_decisions')->count())->toBe(1)
        ->and(DB::table('outbound_call_reservations')->count())->toBe(1);
    ($this->login)($this->b);
    $this->getJson("$this->url/identities")->assertOk()->assertJsonCount(0,'items');
    $admin->forceFill(['tenant_id'=>$org->id])->saveOrFail();
    $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
    $this->actingAs($admin)->getJson(route('cid.index'))->assertOk()
        ->assertJsonPath('decisions.data.0.identity',$id)
        ->assertJsonPath('decisions.data.0.actual',null)
        ->assertJsonCount(1,'decisions.data');
    $call = DB::table('caller_identity_decisions')->where('tenant_id',$org->id)->value('call_id');
    \App\Services\Identity\Inspector::observe($org->id,$call,"sip:403\r\nAuthorization: blocked");
    $this->getJson(route('cid.index',['sip'=>403]))->assertOk()->assertJsonCount(0,'decisions.data');
    \App\Services\Identity\Inspector::observe($org->id,$call,'sip%3A403');
    $this->getJson(route('cid.index',['sip'=>403]))->assertOk()->assertJsonPath('decisions.data.0.sip.code',403);
    expect(fn () => \App\Services\Identity\Inspector::lab($this->other->tenant_id,$call,'invalid'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => \App\Services\Identity\Inspector::lab($org->id,$call,'Authorization: blocked'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $prefix = \App\Services\Identity\Registry::checkpoint($org->id);
    $old = app('encrypter');
    $rotated = new \Illuminate\Encryption\Encrypter(random_bytes(32),'AES-256-CBC');
    $rotated->previousKeys($old->getAllKeys());
    \Illuminate\Support\Facades\Crypt::swap($rotated);
    try {
        $change('revoke',4,compact('id'));
        expect(\App\Services\Identity\Registry::checkpoint($org->id,$prefix)['revision'])->toBe(5);
    } finally {
        $old->previousKeys(array_merge(array_slice($old->getAllKeys(),1),[$rotated->getKey()]));
        \Illuminate\Support\Facades\Crypt::swap($old);
    }
    expect(fn () => $change('verify',5,['id'=>$id]+['until'=>'+1 day','reference'=>'test-only']))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $trunk->caller_id_number = '+12025550123';
    $settings = $org->settings;
    $settings['outbound_identity_v1'][$trunk->id]['binding'] = \App\Services\PBX\CallerPrivacy::binding($trunk);
    $org->settings = $settings;
    expect(\App\Services\PBX\CallerPrivacy::decision($org,$trunk,$route,$this->a,'201000000000',false))
        ->toBe(['error'=>'identity_conflict']);
    $anchor = \App\Services\Identity\Registry::checkpoint($org->id);
    expect($anchor['revision'])->toBe(5);
    $tail = DB::table('caller_identity_revisions')->where('tenant_id',$org->id)->where('revision',5);
    $saved = $tail->first();
    $tail->delete();
    expect(fn () => \App\Services\Identity\Registry::checkpoint($org->id,$anchor))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    DB::table('caller_identity_revisions')->insert((array)$saved);
    expect(\App\Services\Identity\Registry::checkpoint($org->id,$anchor))->toBe($anchor);
    DB::table('caller_identity_revisions')->where('tenant_id',$org->id)->where('revision',5)
        ->update(['action'=>'active']);
    expect(fn () => \App\Services\Identity\Registry::read($org->id))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('restricts identity management to tenant admins and requires MFA before mutations', function () {
    $admin = User::factory()->create(['tenant_id'=>$this->tenant->id,'mfa_enabled'=>false]);
    $this->actingAs($admin)->getJson(route('cid.index'))->assertForbidden();
    $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
    $this->actingAs($admin)->getJson(route('cid.index'))->assertOk()
        ->assertJsonPath('organization',$this->tenant->id)->assertJsonPath('revision',0);
    $this->postJson(route('cid.change'),['organization'=>$this->other->tenant_id])->assertConflict();
    $this->postJson(route('cid.change'),['organization'=>$this->tenant->id,'operation'=>(string) Str::uuid(),
        'action'=>'policy','privacy'=>'disabled','required'=>false,'confirmed'=>true,'revision'=>0])->assertUnprocessable();
    expect(DB::table('caller_identity_revisions')->count())->toBe(0);
});

it('commits an authenticated privacy policy once and rejects reuse of the second factor', function () {
    $otp = new \PragmaRX\Google2FA\Google2FA();
    $secret = $otp->generateSecretKey(32);
    $password = Str::random(32);
    $admin = User::factory()->create(['tenant_id'=>$this->tenant->id, 'mfa_enabled'=>true,
        'password'=>\Illuminate\Support\Facades\Hash::make($password)]);
    $admin->forceFill(['mfa_secret'=>\Illuminate\Support\Facades\Crypt::encryptString($secret)])->saveOrFail();
    $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
    $payload = ['organization'=>$this->tenant->id,'operation'=>(string) Str::uuid(),
        'action'=>'policy','privacy'=>'optional','required'=>false,'confirmed'=>true,'revision'=>0,
        'code'=>$otp->getCurrentOtp($secret),'current_password'=>$password];
    $this->actingAs($admin)->postJson(route('cid.change'),$payload)->assertOk()->assertJsonPath('revision',1);
    $this->postJson(route('cid.change'),$payload)->assertOk()->assertJsonPath('revision',1);
    $payload['operation'] = (string) Str::uuid();
    $payload['revision'] = 1;
    $this->postJson(route('cid.change'),$payload)->assertConflict();
    expect(\App\Services\Identity\Registry::read($this->tenant->id)['privacy'])->toBe('optional')
        ->and(DB::table('caller_identity_revisions')->count())->toBe(1);
});

it('reads a single active carrier inventory record without following redirects or accepting raw headers',function () {
    $endpoint='https://api.telnyx.com/v2/phone_numbers/123';
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Http::fake([$endpoint=>\Illuminate\Support\Facades\Http::sequence()
        ->push(['data'=>['id'=>'123','status'=>'active','phone_number'=>'+12025550123']])
        ->push(['data'=>['id'=>'999','status'=>'active','phone_number'=>'+12025550123']])
        ->push('',302,['Location'=>'https://test.invalid/'])]);
    $service = new \App\Services\Telnyx\TelnyxService(Str::random(32));
    expect($service->inventoryNumber('123'))->toBe('+12025550123')
        ->and($service->inventoryNumber('123'))->toBeNull()
        ->and($service->inventoryNumber('123'))->toBeNull()
        ->and($service->inventoryNumber("1\r\nFake:header"))->toBeNull();
    \Illuminate\Support\Facades\Http::assertSentCount(3);
});

it('binds CID browser authority to a persisted login, current roles and logout', function () {
    config(['nexvary.webrtc.browser_calling'=>true]);
    $user = User::factory()->create(['tenant_id'=>$this->tenant->id]);
    $this->a->forceFill(['user_id'=>$user->id])->saveOrFail();
    $this->post('/login',['email'=>$user->email,'password'=>'password'])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();
    $proof = \App\Services\Identity\Review::browserBinding($user,session()->getId());
    $check = fn () => \App\Services\Identity\Review::checkBrowser($proof,$this->a);
    $check();
    $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-cid','web'));
    expect($check)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $user->removeRole('test-cid');
    $check();
    $this->withCookie(config('session.cookie'),$proof['web'])->post('/logout')->assertRedirect('/login');
    $this->assertGuest('web');
    expect($check)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('finds a masked legacy outbound CDR without an admission or cross-tenant disclosure', function () {
    $tenant = $this->tenant->id;
    $admin = User::factory()->create(['tenant_id'=>$tenant]);
    $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
    $this->actingAs($admin);
    $call = (string) Str::uuid();
    $row = ['direction'=>'outbound','caller_id_number'=>'109','destination_number'=>'+12025550100',
        'phone_private'=>true,'started_at'=>'2026-12-15 19:39:42','duration_seconds'=>26,
        'billable_seconds'=>0,'hangup_cause'=>'NORMAL_CLEARING'];
    DB::table('call_records')->insert(['id'=>Str::uuid(),'uuid'=>$call,'tenant_id'=>$tenant]+$row);
    $foreign = (string) Str::uuid();
    DB::table('call_records')->insert(['id'=>Str::uuid(),'uuid'=>$foreign,'tenant_id'=>$this->other->tenant_id]+$row);
    $post = fn ($input) => $this->postJson(route('cid.history'),$input+['organization'=>$tenant]);
    $post(['day'=>'2026-12-15'])->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.call_id',$call)
        ->assertJsonPath('items.0.privacy',null)->assertJsonPath('items.0.masked',true)
        ->assertJsonPath('items.0.duration',26)->assertJsonPath('items.0.billable',0)->assertDontSee('2025550100');
    $gateway = Trunk::create(['tenant_id'=>$tenant,'name'=>'Lab','provider'=>'telnyx','sip_host'=>'test.invalid',
        'enabled'=>true,'caller_id_number'=>'+12025550100']);
    DB::table('call_records')->where('uuid',$call)->update(['trunk_id'=>$gateway->id]);
    \App\Services\Identity\Inspector::observeOutbound($tenant,$call,$gateway->id,
        ['Privacy'=>true,'From'=>false,'Authorization'=>true,'P-Asserted-Identity'=>'discard']);
    $post(['call_id'=>$call])->assertJsonPath('items.0.headers',['Privacy'=>true,'From'=>false])
        ->assertDontSee('discard')->assertDontSee('Authorization');
    $post(['call_id'=>$foreign])->assertJsonCount(0,'items');
    $post(['day'=>'2026-12-15','refresh'=>true])->assertStatus(422);
    $post(['organization'=>$this->other->tenant_id,'call_id'=>$foreign])->assertConflict();
    $post(['call_id'=>$call,'refresh'=>true])->assertJsonPath('items.0.carrier.status','SCOPE_REQUIRED');
});
