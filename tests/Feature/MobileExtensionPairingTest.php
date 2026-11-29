<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'app.url' => 'https://pbx.example.test']);
    $this->otp = new Google2FA();
    $this->secret = $this->otp->generateSecretKey();
    $this->admin = User::factory()->create([
        'tenant_id' => Tenant::factory()->create()->id,
        'password' => Hash::make('synthetic-web-password'),
        'mfa_secret' => Crypt::encryptString($this->secret),
        'mfa_enabled' => true,
    ]);
    $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->enrollment = '/settings/devices/pair/extensions';
    $this->exchange = '/api/mobile/v1/pair/exchange';
    $this->device = ['device_name' => 'Test device', 'device_id' => 'test-device'];
});

it('issues a single-use pairing and a short-lived token scoped to extensions', function () {
    $response = $this->actingAs($this->admin)->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $pairing = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];

    auth('web')->logout();
    auth()->forgetGuards();
    $issued = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk();
    expect($issued->headers->get('Cache-Control'))->toContain('no-store');
    $deviceToken = $issued->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($deviceToken);
    expect($token->abilities)->toBe(['mobile', 'mobile.extensions.manage']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.extensions.pairing_issued', 'user_id' => $this->admin->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.extensions.device_enrolled', 'user_id' => $this->admin->id]);
    expect($token->expires_at->isBetween(now()->addMinutes(58), now()->addHour()))->toBeTrue();

    auth()->forgetGuards();
    $this->postJson($this->exchange, $this->device)->assertUnauthorized();

    auth()->forgetGuards();
    $this->withToken($deviceToken)->getJson('/api/mobile/v1/devices')->assertForbidden();
});

it('requires step-up and administrator privileges for extension enrollment', function () {
    $code = $this->otp->getCurrentOtp($this->secret);
    $this->actingAs($this->admin)->postJson($this->enrollment, [
        'current_password' => 'wrong-password',
        'code' => $code,
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => '12345',
    ])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->admin->update(['mfa_enabled' => false]);
    $this->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => $code,
    ])->assertForbidden();
    $this->admin->removeRole('admin');
    $this->actingAs($this->admin)->postJson($this->enrollment, [
        'current_password' => 'synthetic-web-password',
        'code' => $code,
    ])->assertForbidden();
    expect($this->admin->tokens()->count())->toBe(0);
});

it('preserves read-only pairing and rejects web session token exchange', function () {
    $response = $this->actingAs($this->admin)
        ->postJson('/settings/devices/pair')->assertOk();
    $pairing = $response->json('pairing_token');
    $this->postJson($this->exchange, $this->device)->assertForbidden();
    auth('web')->logout();
    auth()->forgetGuards();

    $deviceToken = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    expect(\Laravel\Sanctum\PersonalAccessToken::findToken($deviceToken)->abilities)->toBe(['mobile']);
});

it('enrolls a gateway manager without granting extension or device administration', function () {
    $response = $this->actingAs($this->admin)->postJson('/settings/devices/pair/trunks', [
        'current_password' => 'synthetic-web-password',
        'code' => $this->otp->getCurrentOtp($this->secret),
    ])->assertOk();
    $pairing = json_decode($response->json('payload'), true, flags: JSON_THROW_ON_ERROR)['pairing_token'];
    auth('web')->logout();
    auth()->forgetGuards();
    $issued = $this->withToken($pairing)->postJson($this->exchange, $this->device)->assertOk()->json('token');
    $token = \Laravel\Sanctum\PersonalAccessToken::findToken($issued);
    expect($token->abilities)->toBe(['mobile', 'mobile.trunks.manage']);
});
