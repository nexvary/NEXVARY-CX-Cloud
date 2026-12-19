<?php

use App\Jobs\SendAccountRecoveryMail;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'mail.default' => 'smtp']);
});

// ── Forgot password ───────────────────────────────────────────────────────────

it('POST /forgot-password always returns sent status (prevents user enumeration)', function () {
    Notification::fake();

    $this->post('/forgot-password', ['email' => 'nonexistent@example.test'])
         ->assertRedirect()
         ->assertSessionHas('status');
});

it('shows the reset request result in the guest browser locale', function () {
    Notification::fake();

    $this->withHeader('Accept-Language', 'ar-EG,ar;q=0.9,en;q=0.8')
        ->from('/forgot-password')->followingRedirects()
        ->post('/forgot-password', ['email' => 'missing-account@example.test'])
        ->assertInertia(fn ($page) => $page->component('Auth/ForgotPassword')
            ->where('locale', 'ar')->has('status'));
});

it('sends a password reset notification to a registered user', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'alice@example.test']);

    $this->post('/forgot-password', ['email' => 'alice@example.test'])
         ->assertRedirect();

    Notification::assertSentTo($user, ResetPassword::class);
});

it('queues the account recovery notification and discards replaced tokens', function () {
    Queue::fake();
    Notification::fake();
    $user = User::factory()->create(['locale' => 'ar']);

    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
    $pending = Queue::pushed(SendAccountRecoveryMail::class)->sole();
    expect($pending)->toBeInstanceOf(\Illuminate\Contracts\Queue\ShouldBeEncrypted::class);

    Password::broker()->createToken($user);
    $pending->handle();

    Notification::assertNothingSent();
    $this->assertDatabaseHas('audit_logs', [
        'model_id' => $user->id, 'action' => 'email.account_recovery.discarded',
    ]);
});

it('never sends an account recovery token through the log transport', function () {
    config(['mail.default' => 'log']);
    Queue::fake();
    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
    Queue::assertNothingPushed();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
});

it('POST /forgot-password rejects an invalid email format', function () {
    $this->post('/forgot-password', ['email' => 'not-an-email'])
         ->assertSessionHasErrors('email');
});

// ── Reset password ────────────────────────────────────────────────────────────

it('valid reset token changes the password and redirects to login', function () {
    $newPassword = 'Reset!'.bin2hex(random_bytes(8));
    Notification::fake();
    $user = User::factory()->create(['email' => 'bob@example.test']);

    $token = Password::createToken($user);

    $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => 'bob@example.test',
            'password'              => $newPassword,
            'password_confirmation' => $newPassword,
        ])
        ->assertRedirect('/login');

    // Password was updated
    $user->refresh();
    expect(Hash::check($newPassword, $user->password))->toBeTrue();
});

it('invalid reset token returns an error', function () {
    $newPassword = 'Reset!'.bin2hex(random_bytes(8));
    $user = User::factory()->create(['email' => 'carol@example.test']);

    $this->post('/reset-password', [
            'token'                 => 'this-is-not-a-valid-token',
            'email'                 => 'carol@example.test',
            'password'              => $newPassword,
            'password_confirmation' => $newPassword,
        ])
        ->assertSessionHasErrors('email');
});

it('reset token is single-use — a second attempt with the same token fails', function () {
    $newPassword = 'Reset!'.bin2hex(random_bytes(8));
    Notification::fake();
    $user = User::factory()->create(['email' => 'dave@example.test']);
    $token = Password::createToken($user);

    // First use — success
    $this->post('/reset-password', [
        'token'                 => $token,
        'email'                 => 'dave@example.test',
        'password'              => 'FirstNewPass1',
        'password_confirmation' => 'FirstNewPass1',
    ])->assertRedirect('/login');

    // Second use — same token now invalid
    $this->post('/reset-password', [
        'token'                 => $token,
        'email'                 => 'dave@example.test',
        'password'              => $newPassword,
        'password_confirmation' => $newPassword,
    ])->assertSessionHasErrors('email');
});

it('password must be at least 10 characters', function () {
    $user = User::factory()->create(['email' => 'eve@example.test']);
    $token = Password::createToken($user);

    $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => 'eve@example.test',
            'password'              => 'Short1',
            'password_confirmation' => 'Short1',
        ])
        ->assertSessionHasErrors('password');
});

it('password confirmation mismatch fails', function () {
    $user = User::factory()->create(['email' => 'fay@example.test']);
    $token = Password::createToken($user);

    $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => 'fay@example.test',
            'password'              => 'NewStrongPass1',
            'password_confirmation' => 'DifferentPass1',
        ])
        ->assertSessionHasErrors('password');
});

it('reset regenerates remember_token to invalidate remember-me sessions', function () {
    $newPassword = 'Reset!'.bin2hex(random_bytes(8));
    Notification::fake();
    $user = User::factory()->create(['email' => 'grace@example.test']);
    $originalRemember = $user->remember_token;
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token'                 => $token,
        'email'                 => 'grace@example.test',
        'password'              => $newPassword,
        'password_confirmation' => $newPassword,
    ]);

    $user->refresh();
    expect($user->remember_token)->not->toBe($originalRemember);
});

// ── Token revocation on reset ─────────────────────────────────────────────────

it('reset revokes all existing mobile API tokens', function () {
    $user  = User::factory()->create(['password' => \Illuminate\Support\Facades\Hash::make('OldPassword1!')]);
    $token = $user->createToken('device-abc', ['mobile']);

    $response = Password::broker()->createToken($user);

    $this->post('/reset-password', [
        'token'                 => $response,
        'email'                 => $user->email,
        'password'              => 'NewPassword1!',
        'password_confirmation' => 'NewPassword1!',
    ]);

    // All Sanctum tokens should be gone after a password reset.
    expect($user->tokens()->count())->toBe(0);
});

it('old bearer token is rejected after a password reset', function () {
    config(['nexvary.installed' => true]);
    $user  = User::factory()->create(['password' => \Illuminate\Support\Facades\Hash::make('OldPassword1!')]);
    $plain = $user->createToken('device-xyz', ['mobile'])->plainTextToken;

    $response = Password::broker()->createToken($user);

    $this->post('/reset-password', [
        'token'                 => $response,
        'email'                 => $user->email,
        'password'              => 'NewPassword2!',
        'password_confirmation' => 'NewPassword2!',
    ]);

    // The old token should no longer authenticate the user.
    $this->withToken($plain)
         ->getJson('/api/mobile/v1/status')
         ->assertUnauthorized();
});
