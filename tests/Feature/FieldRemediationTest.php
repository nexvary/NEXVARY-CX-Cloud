<?php

use App\Models\User;
use App\Jobs\SendAccountRecoveryMail;
use App\Services\EngineeringMfaLease;
use App\Services\Mail\ManagedSmtp;
use App\Services\Mail\NotificationQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(fn () => config(['nexvary.installed' => true]));

function fieldOwner(): array
{
    $totp = new Google2FA();
    $secret = $totp->generateSecretKey();
    $user = User::factory()->create([
        'tenant_id' => null, 'mfa_enabled' => true, 'mfa_generation' => 0,
        'mfa_secret' => Crypt::encryptString($secret),
        'password' => Hash::make('field-example-owner-password'),
    ]);
    $user->forceFill(['system_owner' => 1])->saveOrFail();
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));

    return [$user, $totp->getCurrentOtp($secret)];
}

it('uses a dedicated encrypted connection for managed recovery mail and preserves the default elsewhere', function () {
    Bus::fake();
    config(['queue.managed_notifications' => true, 'nexvary.freeswitch.fusionpbx' => true]);
    NotificationQueue::recovery('first-user', 'synthetic-token');
    Bus::assertDispatched(SendAccountRecoveryMail::class, fn ($job) => $job->userId === 'first-user'
        && $job->connection === 'managed-notifications' && $job instanceof \Illuminate\Contracts\Queue\ShouldBeEncrypted);

    config(['nexvary.freeswitch.fusionpbx' => false]);
    NotificationQueue::recovery('second-user', 'synthetic-token');
    Bus::assertDispatched(SendAccountRecoveryMail::class, fn ($job) => $job->userId === 'second-user' && $job->connection === null);
});

it('rejects unapproved operations and reused second factors before contacting the managed runner', function () {
    [$owner, $code] = fieldOwner();
    $credentials = ['password' => 'field-example-owner-password', 'code' => $code];
    $this->actingAs($owner)->postJson('/settings/operations/managed', $credentials + ['action' => 'restart-freeswitch'])
        ->assertUnprocessable()->assertJsonValidationErrors('action');
    $this->postJson('/settings/operations/managed', $credentials + ['action' => 'backup'])->assertStatus(503);
    $this->postJson('/settings/operations/managed', $credentials + ['action' => 'backup'])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->assertDatabaseCount('audit_logs', 1);
});

it('keeps platform MFA mandatory and follows the same policy in the UI', function () {
    [$owner] = fieldOwner();
    $this->actingAs($owner)->get('/settings/mfa/enroll')
        ->assertInertia(fn (Assert $page) => $page->component('Settings/MfaSetup')->where('can_disable', false));
    $this->post('/settings/mfa/disable', [])->assertForbidden();
});

it('requires real MFA before issuing a short lease and rejects proxy and expired leases', function () {
    config(['nexvary.engineering_mfa_lease' => true, 'app.url' => 'http://localhost']);
    [$owner, $code] = fieldOwner();
    $credentials = ['email' => $owner->email, 'password' => 'field-example-owner-password'];
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
    $this->post('http://localhost/login', $credentials)->assertRedirect(route('mfa'));
    $verified = $this->post('http://localhost/mfa', ['code' => $code, 'trust_engineering' => true]);
    $verified->assertRedirect(route('dashboard'))->assertCookie(EngineeringMfaLease::COOKIE);
    $lease = $verified->getCookie(EngineeringMfaLease::COOKIE)->getValue();
    $this->get('/mfa')->assertRedirect(route('dashboard'));
    $this->post('/logout');
    $this->withCookie(EngineeringMfaLease::COOKIE, $lease)
        ->post('http://localhost/login', $credentials)->assertRedirect(route('dashboard'))
        ->assertSessionHas(EngineeringMfaLease::SESSION);
    $this->assertDatabaseHas('audit_logs', ['user_id' => $owner->id, 'action' => 'mfa.engineering_lease_used']);
    $this->post('/logout');
    $this->withHeader('X-Forwarded-For', '127.0.0.1')
        ->post('http://localhost/login', $credentials)->assertRedirect(route('mfa'));
    $this->flushHeaders()->post('/logout');
    $this->travel(11)->minutes();
    $this->post('http://localhost/login', $credentials)->assertRedirect(route('mfa'));
});

it('stores SMTP credentials encrypted and applies secure transport only for an allowlisted host', function () {
    config(['nexvary.smtp_admin_hosts' => 'smtp.example.test']);
    [$owner, $code] = fieldOwner();
    $settings = [
        'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'starttls',
        'username' => 'support', 'smtp_password' => 'dummy-mail-only;', 'from_address' => 'support@example.test',
        'from_name' => 'Support', 'reply_to' => 'tickets@example.test',
        'password' => 'field-example-owner-password', 'code' => $code,
    ];
    $this->actingAs($owner)->putJson('/email', array_replace($settings, ['host' => 'other.example.test']))
        ->assertUnprocessable()->assertJsonValidationErrors('host');
    $this->put('/email', $settings)->assertRedirect('/email');
    expect(DB::table('organization_settings')->where('key', 'platform.smtp.encrypted.v1')->value('value'))
        ->not->toContain($settings['smtp_password']);
    ManagedSmtp::apply();
    expect(config('mail.mailers.smtp.require_tls'))->toBeTrue();
    expect(config('mail.mailers.smtp.password'))->toBe($settings['smtp_password']);
    $this->get('/email')->assertInertia(fn (Assert $page) => $page->component('Settings/Email')
        ->where('configured', true)->missing('settings.smtp_password'));
});

it('restricts managed PBX email preferences to the stepped-up owner', function () {
    config(['nexvary.freeswitch.fusionpbx' => true]);
    [$owner, $code] = fieldOwner();
    $administrator = User::factory()->create(['tenant_id' => null]);
    $administrator->assignRole(Role::findOrCreate('superadmin', 'web'));
    $settings = ['outages' => true, 'recoveries' => false, 'security' => true, 'password' => 'field-example-owner-password', 'code' => $code];
    $this->actingAs($administrator)->putJson('/email/notifications', $settings)->assertForbidden();
    $this->actingAs($owner)->putJson('/email/notifications', array_replace($settings, ['password' => 'incorrect']))
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->put('/email/notifications', $settings)->assertRedirect('/email');
    $this->get('/email')->assertInertia(fn (Assert $page) => $page->component('Settings/Email')
        ->where('pbxNotifications', ['outages' => true, 'recoveries' => false, 'security' => true]));
    expect(\App\Services\PBX\FraudAlertDelivery::recipient())->toBe($owner->email);
    $this->assertDatabaseHas('audit_logs', ['action' => 'email.pbx_notifications.configured', 'user_id' => $owner->id]);
});

it('retries PBX service email once and keeps the receipt across scheduler invocations', function () {
    config(['nexvary.freeswitch.fusionpbx' => true, 'mail.default' => 'smtp']);
    [$owner] = fieldOwner();
    \App\Services\Mail\PbxHealthNotifications::configure($owner, true, false);
    $event = [
        'id' => (string) \Illuminate\Support\Str::uuid(), 'service' => 'freeswitch',
        'opened_at' => now()->toIso8601String(), 'recovered_at' => now()->toIso8601String(),
    ];
    $monitor = Mockery::mock(\App\Services\PBX\PbxServiceMonitor::class);
    $monitor->shouldReceive('latest')->andReturn(['history' => [$event]]);
    \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()
        ->andThrow(new \Symfony\Component\Mailer\Exception\TransportException('Synthetic temporary rejection'));
    \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->andReturnUsing(function ($body, $mail) use ($owner, $event) {
        $message = new \Illuminate\Mail\Message(new \Symfony\Component\Mime\Email);
        $mail($message);
        $email = $message->getSymfonyMessage();
        expect($email->getTo()[0]->getAddress())->toBe($owner->email);
        expect($email->getHeaders()->get('Message-ID')->getBodyAsString())->toBe('<'.$event['id'].'.outages@alerts.nexvary.invalid>');

        return new stdClass;
    });
    (new \App\Services\Mail\PbxHealthNotifications)->dispatch($monitor);
    (new \App\Services\Mail\PbxHealthNotifications)->dispatch($monitor);
    $this->travel(2)->minutes();
    (new \App\Services\Mail\PbxHealthNotifications)->dispatch($monitor);
    $this->travel(10)->minutes();
    (new \App\Services\Mail\PbxHealthNotifications)->dispatch($monitor);
});

it('applies the owner-configured idle limit to tracked browser devices', function () {
    [$owner, $code] = fieldOwner();
    $this->actingAs($owner)->patch('/profile/session-policy', [
        'minutes' => 15, 'password' => 'field-example-owner-password', 'code' => $code,
    ])->assertRedirect('/profile');
    $this->assertDatabaseHas('audit_logs', ['action' => 'account.session.policy_updated', 'user_id' => $owner->id]);
    $device = (string) \Illuminate\Support\Str::uuid();
    DB::table('platform_browser_sessions')->insert([
        'id' => $device, 'user_id' => $owner->id, 'device' => 'Idle fixture',
        'generation' => 0, 'last_seen_at' => now()->subMinutes(16),
    ]);
    $this->withSession(['platform_browser_session' => $device])->getJson('/profile')->assertUnauthorized();
});

it('keeps SMTP validation on the email page and only reuses a secret on the same endpoint', function () {
    config(['nexvary.smtp_admin_hosts' => 'smtp.example.test']);
    [$owner, $code] = fieldOwner();
    $input = ['host' => 'smtp.example.test', 'port' => 465, 'encryption' => 'smtps',
        'username' => 'owner', 'from_name' => 'Office', 'from_address' => 'office@example.test',
        'password' => 'field-example-owner-password', 'code' => $code];
    $this->actingAs($owner)->from('/')->put('/email', $input)->assertRedirect('/email')
        ->assertSessionHasErrors('smtp_password');
    expect(ManagedSmtp::read())->toBeNull();
    $this->put('/email', array_replace($input, ['port' => '465', 'smtp_password' => 'synthetic-only']))->assertSessionHasNoErrors();
    $this->get('/email')->assertInertia(fn (Assert $page) => $page->where('settings.port', 465)
        ->where('hasSecret', true)->missing('settings.smtp_password'));
    $this->put('/email', $input)->assertSessionHasNoErrors();
    $this->putJson('/email', array_replace($input, ['port' => 587, 'encryption' => 'starttls']))
        ->assertUnprocessable()->assertJsonValidationErrors('smtp_password');
    expect(ManagedSmtp::read()['smtp_password'])->toBe('synthetic-only');
});

it('verifies an independent native notification address and ignores recipient injection during tests', function () {
    [$owner, $code] = fieldOwner();
    DB::table('users')->where('id', $owner->id)->update(['uses_native_owner_login' => true, 'email' => null]);
    $owner->refresh();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => 'office@example.test']);
    $pin = null;
    \Illuminate\Support\Facades\Mail::shouldReceive('raw')->twice()->andReturnUsing(function ($body, $builder) use (&$pin) {
        $message = new \Illuminate\Mail\Message(new \Symfony\Component\Mime\Email);
        $builder($message);
        expect($message->getSymfonyMessage()->getTo()[0]->getAddress())->toBe('verified@example.test');
        if (preg_match('/[0-9]{8}/', $body, $matches)) {
            $pin = $matches[0];
        }

        return new stdClass;
    });
    $credentials = ['password' => 'field-example-owner-password', 'code' => $code];
    $this->actingAs($owner)->post('/email/mailbox', $credentials + ['address' => 'verified@example.test'])
        ->assertRedirect('/email')->assertSessionHasNoErrors();
    expect($pin)->not->toBeNull();
    $this->from('/')->post('/email/mailbox', ['pin' => '00000000'])->assertRedirect('/email')->assertSessionHasErrors('pin');
    expect(\App\Services\Mail\OwnerMailbox::recipient($owner))->toBeNull();
    $this->post('/email/mailbox', ['pin' => $pin])->assertRedirect('/email')->assertSessionHasNoErrors();
    $this->postJson('/email/mailbox', ['pin' => $pin])->assertUnprocessable();
    $this->post('/email/test', $credentials + ['recipient' => 'other@example.test'])->assertSessionHas('success');
    expect($owner->fresh()->email)->toBeNull()->and($owner->fresh()->nativeOwnerLogin())->toBe('nexvary.com');
});

it('refreshes managed mail workers and rejects incomplete legacy credentials', function () {
    config(['nexvary.smtp_admin_hosts' => 'smtp.example.test']);
    $input = ['host' => 'smtp.example.test', 'port' => 465, 'encryption' => 'smtps',
        'username' => 'owner', 'from_name' => 'Office', 'from_address' => 'office@example.test', 'reply_to' => null];
    ManagedSmtp::store($input + ['smtp_password' => null]);
    ManagedSmtp::apply();
    expect(ManagedSmtp::deliveryTransportConfigured())->toBeFalse();
    ManagedSmtp::store($input + ['smtp_password' => 'test-credential']);
    ManagedSmtp::apply();
    $old = app('mail.manager')->mailer('smtp');
    ManagedSmtp::store($input + ['smtp_password' => 'new-test-credential']);
    ManagedSmtp::apply();
    expect(app('mail.manager')->mailer('smtp'))->not->toBe($old);
    expect(config('mail.mailers.smtp.password'))->toBe('new-test-credential');
    config(['nexvary.smtp_admin_hosts' => '']);
    ManagedSmtp::apply();
    expect(ManagedSmtp::deliveryTransportConfigured())->toBeFalse();
});

it('consumes backup codes once across managed operations and SMTP', function () {
    [$owner] = fieldOwner();
    $owner->update(['mfa_recovery_codes' => [Hash::make('ABCD-1234-EFGH'), Hash::make('ABCD-5678-IJKL')]]);
    $credentials = ['password' => 'field-example-owner-password', 'code' => 'abcd-1234-efgh'];
    $this->actingAs($owner)->postJson('/settings/operations/managed', ['action' => 'backup'] + $credentials)
        ->assertStatus(503);
    expect($owner->fresh()->mfa_recovery_codes)->toHaveCount(1);
    config(['nexvary.smtp_admin_hosts' => 'smtp.example.test']);
    $settings = [
        'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'starttls',
        'username' => 'support', 'smtp_password' => 'dummy-mail-only;', 'from_address' => 'support@example.test',
        'from_name' => 'Support', 'reply_to' => 'tickets@example.test',
    ] + $credentials;
    $this->putJson('/email', $settings)->assertUnprocessable()->assertJsonValidationErrors('code');
    $settings['code'] = 'ABCD-5678-IJKL';
    $this->put('/email', $settings)->assertRedirect('/email')->assertSessionHasNoErrors();
    expect($owner->fresh()->mfa_recovery_codes)->toBe([]);
    $this->putJson('/email', $settings)->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('allows only the owner to opt in to one active local phone organization', function () {
    config(['nexvary.freeswitch.fusionpbx' => false, 'nexvary.phone_tenant' => null]);
    [$owner, $code] = fieldOwner();
    $tenant = \App\Models\Tenant::factory()->create();
    $password = \Illuminate\Support\Str::random(24);
    \App\Models\Extension::factory()->create(['number' => '110', 'tenant_id' => $tenant->id,
        'sip_password' => hash('sha256', $password)]);
    $url = 'https://localhost/settings/devices/phone-organization';
    $login = 'https://localhost/api/mobile/v1/phone/login';
    $data = ['organization' => $tenant->id, 'password' => 'field-example-owner-password', 'code' => $code];
    $line = ['number' => '110', 'password' => $password];
    $this->postJson($login, $line)->assertNotFound();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->actingAs($admin)->putJson($url, $data)->assertForbidden();
    $this->actingAs($owner)->putJson($url, $data)->assertOk();
    $this->postJson($login, $line)->assertOk();
    config(['nexvary.phone_tenant' => $tenant->id]);
    $this->putJson($url, $data)->assertForbidden();
});
