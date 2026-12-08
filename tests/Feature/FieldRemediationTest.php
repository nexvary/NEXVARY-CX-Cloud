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
