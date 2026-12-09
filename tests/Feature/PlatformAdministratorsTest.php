<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

const PLATFORM_TEST_PASSWORD = 'Example-only credential 9237';

function platformAccount(bool $owner): array
{
    $totp = new Google2FA();
    $secret = $totp->generateSecretKey();
    $user = User::factory()->create([
        'tenant_id' => null, 'password' => Hash::make(PLATFORM_TEST_PASSWORD), 'mfa_enabled' => true,
        'mfa_secret' => Crypt::encryptString($secret),
    ]);
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));
    if ($owner) {
        $user->forceFill(['system_owner' => 1])->saveOrFail();
    }

    return [$user, $totp->getCurrentOtp($secret)];
}

beforeEach(function () {
    config(['nexvary.installed' => true, 'mail.default' => 'smtp', 'app.url' => 'https://example.test']);
    Notification::fake();
});

it('invites three separate administrators with single-use password setup and auditable identities', function () {
    [$owner, $code] = platformAccount(true);
    $path = '/settings/super-administrators';
    foreach (range(1, 3) as $number) {
        $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$number"]);
        $email = "audit-admin-$number@example.test";
        $this->actingAs($owner)->post($path, [
            'email' => $email, 'name' => "Admin $number",
            'current_password' => PLATFORM_TEST_PASSWORD, 'code' => $code,
            'system_owner' => 1, 'delegated' => true,
        ])->assertRedirect($path)->assertSessionHasNoErrors();
        $admin = User::where('email', $email)->firstOrFail();
        expect($admin->isPlatformAdministrator())->toBeTrue()
            ->and($admin->isSystemOwner())->toBeFalse()
            ->and($admin->canManagePlatformAdministrators())->toBeFalse()
            ->and($admin->mfa_enabled)->toBeFalse();
        Notification::assertSentTo($admin, ResetPassword::class);
        $invite = Notification::sent($admin, ResetPassword::class)->sole();
        $password = Str::random(25);
        $reset = [
            'email' => $email, 'token' => $invite->token,
            'password' => $password, 'password_confirmation' => $password,
        ];
        $this->post('/reset-password', $reset)->assertRedirect(route('login'))->assertSessionHasNoErrors();
        expect(Hash::check($password, $admin->fresh()->password))->toBeTrue();
        expect(\Illuminate\Support\Facades\Password::broker()->tokenExists($admin, $invite->token))->toBeFalse();
        if ($number === 1) {
            $this->post('/reset-password', $reset)->assertSessionHasErrors('email');
        }
    }
    $this->assertDatabaseCount('users', 4);
    expect(DB::table('audit_logs')->where('action', 'platform_admin.invited')->where('user_id', $owner->id)
        ->distinct()->count('model_id'))->toBe(3);
});

it('denies escalation and owner changes and revokes only the affected sessions on delegation or suspension', function () {
    [$owner, $ownerCode] = platformAccount(true);
    [$delegate, $delegateCode] = platformAccount(false);
    [$target] = platformAccount(false);
    [$other] = platformAccount(false);
    $path = '/settings/super-administrators';
    $ownerStepUp = ['current_password' => PLATFORM_TEST_PASSWORD, 'code' => $ownerCode];
    $delegateStepUp = ['current_password' => PLATFORM_TEST_PASSWORD, 'code' => $delegateCode];
    $update = ['name' => $target->name, 'email' => $target->email, 'active' => true];
    $this->actingAs($delegate)->get($path)->assertForbidden();
    $this->actingAs($delegate)->patch("$path/$delegate->id", $update + $delegateStepUp + ['delegated' => true])->assertForbidden();
    $this->actingAs($owner)->patch("$path/$owner->id",
        ['name' => $owner->name, 'email' => $owner->email, 'active' => false] + $ownerStepUp)->assertForbidden();
    $this->actingAs($owner)->delete("$path/$owner->id")->assertMethodNotAllowed();

    $this->actingAs($owner)->patch("$path/$delegate->id", [
        'name' => $delegate->name, 'email' => $delegate->email, 'active' => true, 'delegated' => true,
    ] + $ownerStepUp)->assertRedirect($path)->assertSessionHasNoErrors();
    $delegate->refresh();
    expect($delegate->mfa_generation)->toBe(1);
    $this->actingAs($delegate)->withSession(['mfa_generation' => 1])->patch("$path/$target->id",
        $update + $delegateStepUp + ['delegated' => true])->assertForbidden();

    $browser = (string) Str::uuid();
    DB::table('platform_browser_sessions')->insert([
        'id' => $browser, 'user_id' => $target->id, 'device' => 'Synthetic browser',
        'generation' => 0, 'last_seen_at' => now(),
    ]);
    $targetToken = $target->createToken('target device')->accessToken;
    $otherToken = $other->createToken('other device')->accessToken;
    $this->actingAs($delegate)->withSession(['mfa_generation' => 1])
        ->patch("$path/$target->id", array_replace($update + $delegateStepUp, ['active' => false]))
        ->assertRedirect($path)->assertSessionHasNoErrors();
    expect($target->fresh()->active)->toBeFalse()->and($target->fresh()->mfa_generation)->toBe(1);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $targetToken->id]);
    $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherToken->id]);
    expect(DB::table('platform_browser_sessions')->where('id', $browser)->value('revoked_at'))->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'platform_admin.updated', 'user_id' => $delegate->id, 'model_id' => $target->id,
    ]);
});

it('holds a new administrator in MFA enrollment and prevents disabling their authenticator', function () {
    $user = User::factory()->create([
        'tenant_id' => null, 'mfa_enabled' => false,
        'password' => Hash::make(PLATFORM_TEST_PASSWORD),
    ])->assignRole(Role::findOrCreate('superadmin', 'web'));

    $this->post('/login', ['email' => $user->email, 'password' => PLATFORM_TEST_PASSWORD])
        ->assertRedirect(route('settings.mfa.enroll'));
    $this->get('/dashboard')->assertRedirect(route('settings.mfa.enroll'));
    $this->get('/settings/mfa/enroll')->assertOk();
});

it('forbids disabling platform MFA after enrollment', function () {
    [$enrolled, $code] = platformAccount(false);
    $this->actingAs($enrolled)->post('/settings/mfa/disable', [
        'password' => PLATFORM_TEST_PASSWORD, 'code' => $code,
    ])->assertForbidden();
});
