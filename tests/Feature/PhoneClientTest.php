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
    $first = $preview()->assertOk()->assertJsonPath('estimate', '0.063000 GBP')
        ->assertJsonPath('incrementSeconds', 6)->assertJsonMissingPath('balance')->assertDontSee($account->id);
    $review = $first->json('tariffReview');
    expect($review)->toMatch('/^[a-f0-9]{64}$/');
    $preview()->assertJsonPath('tariffReview', $review);
    DB::table('rates')->where('rate_table_id', $table->id)->update(['billing_increment' => 30]);
    $changed = $preview()->assertJsonPath('estimate', '0.063000 GBP')->assertJsonPath('incrementSeconds', 30);
    expect($changed->json('tariffReview'))->not->toBe($review);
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
    $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Private test', 'provider' => 'telnyx',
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
    foreach (['lines' => $this->a->id, 'routes' => $route->id] as $field => $id) {
        $invalid = [$field => ['disabled' => $id]] + $policy;
        $this->tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 60],
            'outbound_identity_v1' => [$trunk->id => $invalid]]]);
        $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'privacy_denied');
    }
    foreach (['signalwire', 'generic'] as $provider) {
        $trunk->update(['provider' => $provider]);
        $unsupported = $policy;
        $unsupported['binding'] = \App\Services\PBX\CallerPrivacy::binding($trunk);
        $this->tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 60],
            'outbound_identity_v1' => [$trunk->id => $unsupported]]]);
        $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'privacy_unsupported');
    }
    $trunk->update(['provider' => 'telnyx']);
    $this->tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 60],
        'outbound_identity_v1' => [$trunk->id => $policy]]]);
    foreach ([false, true, false, true] as $requested) {
        $response = $preview($requested)->assertOk()->assertJsonMissingPath('number');
        expect($response->json('privacy') ?? false)->toBe($requested);
    }
    ($this->login)($this->b);
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'privacy_denied');
    $preview(false)->assertOk();
    $this->tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 60],
        'outbound_identity_v1' => [$trunk->id => ['lines' => 'invalid'] + $policy]]]);
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'privacy_denied');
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
    $this->tenant->update(['settings' => ['outbound_policy' => ['reserve_spending' => true]]]);
    $this->postJson($url, $draft)->assertOk()->assertJsonPath('error', 'tariff_unavailable');
    $this->tenant->update(['settings' => []]);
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
        $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Test', 'provider' => 'telnyx', 'sip_host' => 'lab.invalid',
            'enabled' => true, 'caller_id_number' => '+12025550100']);
        $route = OutboundRoute::create(['tenant_id' => $this->tenant->id, 'name' => 'Allowed', 'enabled' => true,
            'dial_pattern' => '2010[0-9]{8}', 'trunk_id' => $trunk->id]);
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, ['maximum_seconds' => 3600] + $body)->assertConflict();
        $review = $this->get(route('pbx.sip-center'))->assertOk()->viewData('page')['props']['gateways'][0]['review'];
        $policy = ['review' => $review, 'confirmed' => true, 'mode' => 'telnyx', 'number' => $trunk->caller_id_number,
            'lines' => [$this->a->id], 'routes' => [$route->id]];
        $path = route('pbx.sip-policy', $trunk);
        $this->patchJson($path, ['review' => str_repeat('0', 64)] + $policy)->assertConflict();
        $this->patchJson($path, ['lines' => [$this->other->id]] + $policy)->assertUnprocessable();
        $this->patchJson($path, $policy)->assertOk()->assertJsonPath('saved', true);
        $settings = $this->tenant->refresh()->settings;
        expect($settings['outbound_policy']['maximum_seconds'])->toBe(90)
            ->and($settings['outbound_policy']['reserve_spending'])->toBeTrue()
            ->and($settings['outbound_identity_v1'][$trunk->id]['lines'])->toBe([$this->a->id]);
        ($this->login)($this->a);
        $rates = \App\Models\RateTable::create(['name' => 'Review', 'currency' => 'USD', 'enabled' => true]);
        $rates->rates()->create(['prefix' => '2010', 'rate_per_minute' => '0.60']);
        $wallet = \App\Models\BillingAccount::create(['tenant_id' => $this->tenant->id, 'name' => 'Review',
            'type' => 'prepaid', 'currency' => 'USD', 'balance' => '2.00', 'rate_table_id' => $rates->id, 'enabled' => true]);
        $this->a->forceFill(['billing_account_id' => $wallet->id])->save();
        foreach ([false, true, false] as $private) {
            $quote = $this->postJson("$this->url/preview", ['mode' => 'external', 'number' => '+201000000000',
                'flexible' => true, 'privacy' => $private])->assertOk()->assertJsonPath('route', $route->id);
            expect($quote->json('privacy') ?? false)->toBe($private);
        }
        $trunk->update(['sip_host' => 'changed.invalid']);
        $this->patchJson($path, $policy)->assertConflict();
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
    $start = \App\Models\CallRecord::forTenant($this->tenant->id)->min('started_at');
    $epoch = strtotime($start);
    $this->getJson("$endpoint?from=$epoch&until=".($epoch + 60))->assertOk()->assertJsonCount(2, 'calls')
        ->assertDontSee('12025550100');
    $this->getJson("$endpoint?from=0&until=$epoch")->assertOk()->assertJsonCount(0, 'calls');
    $this->getJson("$endpoint?from=$epoch")->assertUnprocessable();
    $this->getJson("$endpoint?from=$epoch&until=$epoch")->assertUnprocessable();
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

$phoneJourney = function () {
    config(['nexvary.freeswitch.admission_url' => 'http://127.0.0.1',
        'nexvary.freeswitch.admission_secret' => str_repeat('s', 32)]);
    $trunk = Trunk::create(['tenant_id' => $this->tenant->id, 'name' => 'Private test', 'provider' => 'telnyx',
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
    $this->tenant->update(['settings' => ['outbound_policy' => ['maximum_seconds' => 60, 'reserve_spending' => true],
        'outbound_identity_v1' => [$trunk->id => $policy]]]);
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'tariff_unavailable');
    $rates = \App\Models\RateTable::create(['name' => 'Lab', 'currency' => 'USD', 'enabled' => true]);
    $rates->rates()->create(['prefix' => '2010', 'rate_per_minute' => '0.60']);
    $account = \App\Models\BillingAccount::create(['tenant_id' => $this->tenant->id, 'name' => 'Lab',
        'type' => 'prepaid', 'currency' => 'USD', 'balance' => '0.60', 'rate_table_id' => $rates->id, 'enabled' => true]);
    $this->a->forceFill(['billing_account_id' => $account->id])->save();
    ($this->login)($this->a);
    $quote = $preview(true)->assertOk()->assertJsonPath('privacy', true)->assertJsonPath('estimate', '0.600000 USD');
    $tenant = $this->tenant->id;
    $uuid = (string) Str::uuid();
    $realm = $this->tenant->sipDomain();
    $dial = $quote->json('dial');
    $admit = fn ($call, $privacy = '1') => $this->call('POST', route('webhooks.freeswitch.outbound_admission'), [
        'tenant' => $tenant, 'token' => \App\Services\PBX\OutboundAdmission::credential($tenant),
        'realm' => $realm, 'extension' => $this->a->number, 'call' => $call, 'destination' => $dial,
        'gateway' => $quote->json('id'), 'route' => $quote->json('route'), 'privacy' => $privacy,
    ], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $secret = Str::random(48);
    config(['nexvary.freeswitch.cdr_secret' => $secret]);
    \App\Models\Domain::create(['tenant_id' => $tenant, 'name' => $realm, 'type' => 'sip', 'enabled' => true]);
    $this->freezeTime();
    $end = now()->timestamp;
    $start = $end - 60;
    $xml = <<<XML
<cdr><variables>
  <uuid>{$uuid}</uuid><domain_name>{$realm}</domain_name>
  <nexvary_tenant_id>{$tenant}</nexvary_tenant_id><nexvary_managed_outbound>true</nexvary_managed_outbound>
  <nexvary_admission_attempted>true</nexvary_admission_attempted><sip_auth_realm>{$realm}</sip_auth_realm>
  <sip_auth_username>109</sip_auth_username><destination_number>{$dial}</destination_number>
  <start_epoch>{$start}</start_epoch><answer_epoch>{$start}</answer_epoch><end_epoch>{$end}</end_epoch>
  <duration>60</duration><billsec>60</billsec><hangup_cause>NORMAL_CLEARING</hangup_cause>
</variables></cdr>
XML;
    return [$account, $rates, $admit, $uuid, $xml, $secret, $tenant, $preview];
};

it('reviews a private call through reservation, replayed CDR and one draft invoice', function () use ($phoneJourney) {
    [$account, $rates, $admit, $uuid, $xml, $secret, $tenant] = $phoneJourney->call($this);
    $actual = Trunk::create(['tenant_id' => $tenant, 'name' => 'Final leg', 'sip_host' => 'final.invalid']);
    $xml = str_replace('</variables>', "<nexvary_gateway_id>{$actual->id}</nexvary_gateway_id></variables>", $xml);
    // An already answered caller leg rang for two seconds before the gateway refused.
    $failed = (string) Str::uuid();
    $admit($failed)->assertOk();
    $refusal = str_replace([$uuid, 'NORMAL_CLEARING', '<billsec>60</billsec>'], [$failed, 'INVALID_NUMBER_FORMAT',
        '<billsec>2</billsec><bridge_epoch>0</bridge_epoch><originate_disposition>CALL_REJECTED</originate_disposition>'], $xml);
    foreach ([1, 2] as $attempt) {
        $this->call('POST', '/webhooks/freeswitch/cdr', server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
        ], content: $refusal)->assertOk();
    }
    $this->assertDatabaseHas('call_records', ['uuid' => $failed, 'billable_seconds' => 0, 'answered_at' => null]);
    $this->assertDatabaseCount('call_charges', 0);
    expect(app(\App\Services\Billing\BillingBudget::class)->reserved($account))->toBe('0.000000');
    $admit($uuid)->assertOk()->assertSee('NX-ADMIT:');
    $admit($uuid)->assertOk();
    $admit($uuid, '0')->assertForbidden();
    $admit((string) Str::uuid())->assertForbidden()->assertContent('NX-DENY:spending');
    $budget = app(\App\Services\Billing\BillingBudget::class);
    expect($budget->reserved($account))->toBe('0.600000');
    $rates->rates()->update(['rate_per_minute' => '1.00']);
    $draft = fn () => app(\App\Services\Billing\InvoiceDrafts::class)->create($tenant, [
        'account_id' => $account->id, 'period_from' => today()->toDateString(), 'period_to' => today()->toDateString(),
    ]);
    foreach ([1, 2] as $attempt) {
        $this->call('POST', '/webhooks/freeswitch/cdr', server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
        ], content: $xml)->assertOk();
        expect((string) $draft()->total)->toBe('0.60');
    }
    $this->getJson("$this->url/calls")->assertOk()->assertJsonCount(2, 'calls')
        ->assertJsonFragment(['settlement' => 'posted', 'cost' => '0.600000 USD', 'gateway' => 'Final leg'])
        ->assertJsonFragment(['cause' => 'INVALID_NUMBER_FORMAT'])
        ->assertDontSee('final.invalid')->assertDontSee($actual->id)
        ->assertJsonFragment(['settlement' => 'nonbillable', 'status' => 'failed'])
        ->assertDontSee($account->id)->assertDontSee('rate_per_minute');
    ($this->login)($this->b);
    $this->getJson("$this->url/calls")->assertOk()->assertJsonCount(0, 'calls');
    expect($budget->reserved($account))->toBe('0.000000')
        ->and(bccomp($account->fresh()->balance, '0', 6))->toBe(0)
        ->and(DB::table('billing_invoice_entries')->count())->toBe(1)
        ->and(DB::table('billing_ledger_entries')->where('call_uuid', $uuid)->sole()->amount)->toBe('-0.600000');
});

it('retains a sanitized provider status in call history without charging the caller', function (int $code) use ($phoneJourney) {
    [$account, $rates, $admit, $uuid, $xml, $secret] = $phoneJourney->call($this);
    $admit($uuid)->assertOk();
    $failed = str_replace(['NORMAL_CLEARING', '</variables>'], ['NETWORK_OUT_OF_ORDER',
        "<bridge_epoch>0</bridge_epoch><proto_specific_hangup_cause>sip:$code</proto_specific_hangup_cause>"
        ."<sip_term_status>$code</sip_term_status><sip_term_phrase>private.example.test</sip_term_phrase></variables>"], $xml);
    $this->call('POST', '/webhooks/freeswitch/cdr', server: [
        'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
    ], content: $failed)->assertOk();
    $this->getJson("$this->url/calls")->assertOk()->assertJsonFragment(['cause' => 'NETWORK_OUT_OF_ORDER', 'sipFailure' => $code])
        ->assertDontSee('private.example.test')->assertDontSee($account->id);
    expect(app(\App\Services\Billing\BillingBudget::class)->reserved($account))->toBe('0.000000');
    $this->assertDatabaseCount('call_charges', 0);
})->with([400, 401, 403, 404, 407, 408, 410, 415, 480, 483, 484, 486, 487, 488, 500, 502, 503, 504, 600, 603, 606]);

it('reconciles six reviewed calls against the ledger, phone and one 13-cent draft', function () use ($phoneJourney) {
    [$account, $rates, $admit, $uuid, $xml, $secret, $tenant, $preview] = $phoneJourney->call($this);
    $account->update(['balance' => '4.00']);
    $rates->rates()->update(['minimum_duration' => 1, 'billing_increment' => 1]);
    foreach ([4, 4, 5, 0, 0, 0] as $index => $seconds) {
        $private = $index % 2 === 1;
        expect($preview($private)->assertOk()->json('privacy') ?? false)->toBe($private);
        $id = (string) Str::uuid();
        $admit($id, (string) (int) $private)->assertOk();
        $cause = [3 => 'CALL_REJECTED', 4 => 'USER_BUSY', 5 => 'RECOVERY_ON_TIMER_EXPIRE'][$index] ?? 'NORMAL_CLEARING';
        $bridge = $seconds ? now()->timestamp - $seconds : 0;
        $report = str_replace([$uuid, 'NORMAL_CLEARING', '</variables>'],
            [$id, $cause, "<bridge_epoch>{$bridge}</bridge_epoch></variables>"], $xml);
        foreach ([1, 2] as $attempt) {
            $this->call('POST', '/webhooks/freeswitch/cdr', server: [
                'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
            ], content: $report)->assertOk();
        }
        $this->assertDatabaseHas('call_records', ['uuid' => $id, 'billable_seconds' => $seconds]);
    }
    expect(DB::table('outbound_call_reservations')->whereNotNull('hold_released_at')->count())->toBe(6)
        ->and(DB::table('call_charges')->count())->toBe(3)
        ->and(bccomp(DB::table('billing_ledger_entries')->whereNotNull('call_uuid')->sum('amount'), '-0.13', 6))->toBe(0)
        ->and(bccomp($account->fresh()->balance, '3.87', 6))->toBe(0);
    foreach ([1, 2] as $attempt) {
        $draft = app(\App\Services\Billing\InvoiceDrafts::class)->create($tenant, [
            'account_id' => $account->id, 'period_from' => today()->subDay()->toDateString(), 'period_to' => today()->toDateString(),
        ]);
        expect((string) $draft->total)->toBe('0.13');
    }
    $this->assertDatabaseCount('invoices', 1);
    $calls = collect($this->getJson("$this->url/calls")->assertOk()->assertJsonCount(6, 'calls')->json('calls'));
    expect($calls->where('settlement', 'posted')->pluck('cost')->sort()->values()->all())
        ->toBe(['0.040000 USD', '0.040000 USD', '0.050000 USD'])
        ->and($calls->where('settlement', 'nonbillable')->count())->toBe(3);
});

it('previews the entire required hold without reserving and rejects a competing review', function () use ($phoneJourney) {
    [$account, $rates, $admit, $uuid, $xml, $secret, $tenant, $preview] = $phoneJourney->call($this);
    $preview(true)->assertOk()->assertJsonPath('holdEstimate', '0.600000 USD')->assertJsonPath('affordableSeconds', 60);
    $this->assertDatabaseCount('outbound_call_reservations', 0);
    $admit($uuid)->assertOk();
    foreach ([false, true] as $private) {
        $preview($private)->assertForbidden()->assertHeader('X-Preview-Error', 'spending_unavailable');
    }
    $this->assertDatabaseCount('outbound_call_reservations', 1);
    $this->assertDatabaseCount('call_charges', 0);
});

it('counts pending holds against a monthly limit even when prepaid funds remain', function () use ($phoneJourney) {
    [$account, $rates, $admit, $uuid, $xml, $secret, $tenant, $preview] = $phoneJourney->call($this);
    $account->update(['balance' => '5.00', 'monthly_limit' => '0.60']);
    $preview(false)->assertOk();
    $admit($uuid, '0')->assertOk();
    $preview(true)->assertForbidden()->assertHeader('X-Preview-Error', 'spending_unavailable');
    $admit((string) Str::uuid())->assertForbidden()->assertContent('NX-DENY:spending');
    $this->assertDatabaseCount('outbound_call_reservations', 1);
});

it('carries a held minute across Cairo midnight once and settles at the original price', function () use ($phoneJourney) {
    $this->tenant->update(['timezone' => 'Africa/Cairo']);
    $end = \Carbon\CarbonImmutable::parse('2026-07-01 00:00:30', 'Africa/Cairo')->utc();
    $this->travelTo($end);
    [$account, $rates, $admit, $uuid, $xml, $secret, $tenant, $preview] = $phoneJourney->call($this);
    $this->travelTo($end->subMinute());
    $account->update(['balance' => '5.00', 'monthly_limit' => '0.00']);
    $preview(false)->assertForbidden();
    $admit((string) Str::uuid())->assertForbidden();
    $account->update(['monthly_limit' => null]);
    $preview(false)->assertOk();
    $account->update(['monthly_limit' => '0.60']);
    $admit($uuid)->assertOk();
    $this->travelTo($end->subSeconds(15));
    $admit($uuid)->assertOk();
    $admit((string) Str::uuid())->assertForbidden()->assertContent('NX-DENY:spending');
    $rates->rates()->update(['rate_per_minute' => '0.75']);
    $budget = app(\App\Services\Billing\BillingBudget::class);
    expect($budget->reserved($account))->toBe('0.600000');
    $this->travelTo($end);
    foreach ([1, 2] as $attempt) {
        $this->call('POST', '/webhooks/freeswitch/cdr', server: [
            'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
        ], content: $xml)->assertOk();
    }
    $admit($uuid)->assertForbidden();
    expect($budget->reserved($account))->toBe('0.000000')
        ->and($budget->assess($account->fresh(), true)['monthly_spend'])->toBe('0.600000')
        ->and($account->fresh()->balance)->toBe('4.400000');
    $preview(true)->assertForbidden();
    $account->refresh()->update(['monthly_limit' => '1.35']);
    $preview(true)->assertOk()->assertJsonPath('holdEstimate', '0.750000 USD');
    $admit((string) Str::uuid())->assertOk();
    $admit((string) Str::uuid())->assertForbidden();
    expect($budget->reserved($account))->toBe('0.750000');
});

it('reserves one included minute and releases it after failure before charging only excess once', function (int $step, string $balance) use ($phoneJourney) {
    [$account, $table, $admit, $uuid, $xml, $secret, $tenant] = $phoneJourney->call($this);
    $table->rates()->update(['billing_increment' => $step]);
    config(['nexvary.bundle_lab' => "$tenant/$account->id"]);
    $grant = (string) Str::uuid();
    app(\App\Services\Billing\BundlePreview::class)->grant($tenant, $account->id, $grant, '2010',
        1, now()->timestamp - 2, now()->timestamp + 600, 1);
    $free = fn () => DB::table('bundle_preview_grants')->where('id', $grant)->value('available_seconds');
    $send = fn ($body) => $this->call('POST', '/webhooks/freeswitch/cdr', server: [
        'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => $secret, 'CONTENT_TYPE' => 'application/xml',
    ], content: $body)->assertOk();
    $fail = (string) Str::uuid();
    $admit($fail)->assertOk();
    expect($free())->toBe(0);
    $send(str_replace([$uuid, 'NORMAL_CLEARING'], [$fail, 'USER_BUSY'], $xml));
    expect($free())->toBe(60);
    $admit($uuid)->assertOk();
    expect($free())->toBe(0);
    $body = str_replace('<billsec>60', '<billsec>40', $xml);
    $send($body);
    $send($body);
    expect($free())->toBe(20)->and($account->refresh()->balance)->toBe('0.600000');
    $next = (string) Str::uuid();
    $admit($next)->assertOk();
    $send(str_replace($uuid, $next, $xml));
    expect($free())->toBe(0)->and($account->refresh()->balance)->toBe($balance)
        ->and($account->ledgerEntries()->where('kind', 'call_debit')->where('amount', '<', 0)->count())->toBe(1)
        ->and(app(\App\Services\Billing\BillingBudget::class)->reserved($account))->toBe('0.000000');
    $day = now()->toDateString();
    $drafts = app(\App\Services\Billing\InvoiceDrafts::class);
    $draft = $drafts->create($tenant, ['account_id' => $account->id, 'period_from' => $day, 'period_to' => $day]);
    $bill = $drafts->issue($tenant, $draft->id, now()->addWeek()->toDateString());
    expect($bill->total)->toBe(bcsub('0.60', $balance, 2));
})->with([[1, '0.200000'], [60, '0.000000']]);
