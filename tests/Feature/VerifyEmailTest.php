<?php

use App\Mail\AddressChallenge;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true, 'nexvary.verify_email' => true, 'mail.default' => 'smtp',
        'mail.mailers.smtp.transport' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.invalid']);
    Mail::fake();
    $this->clientSecret = bin2hex(random_bytes(32));
    $this->payload = ['email' => 'test@example.org', 'purpose' => 'contact', 'language' => 'ar'];
    $this->verifyBase = function () {
        $tenant = Tenant::factory()->create();
        DB::table('organization_settings')->insert(['id' => Str::uuid(), 'key' => 'verify.email.v1.'.$tenant->id,
            'value' => hash('sha256', $this->clientSecret)]);

        return 'https://localhost/api/v1/verify/email/'.$tenant->id;
    };
    $this->baseVerify = ($this->verifyBase)();
    $this->withToken($this->clientSecret);
    $this->challenge = function () {
        $reply = $this->postJson($this->baseVerify.'/challenges', $this->payload)->assertStatus(202)
            ->assertJsonMissingPath('code')->assertJsonMissingPath('email');
        $mail = Mail::sent(AddressChallenge::class)->last();
        expect($mail->hasTo('test@example.org'))->toBeTrue();
        expect($mail->digits)->toMatch('/^[0-9]{6}$/');

        return $this->payload + ['challenge_id' => $reply->json('challenge_id'), 'code' => $mail->digits];
    };
});

it('isolates proof by tenant, exact mailbox and purpose and consumes it once without authenticating', function () {
    $data = ($this->challenge)();
    $other = ($this->verifyBase)();
    $this->postJson($other.'/confirm', $data)->assertUnprocessable();
    foreach ([['purpose' => 'signup'], ['email' => 'Test@example.org'], ['challenge_id' => (string) Str::uuid()]] as $change) {
        $this->postJson($this->baseVerify.'/confirm', $change + $data)->assertUnprocessable();
    }
    $this->postJson($this->baseVerify.'/confirm', $data)->assertOk()->assertExactJson(['verified' => true]);
    $this->postJson($this->baseVerify.'/confirm', $data)->assertUnprocessable();
    $this->assertGuest();
});

it('limits attempts, blocks rapid resend and expires codes', function () {
    $data = ($this->challenge)();
    $this->postJson($this->baseVerify.'/challenges', ['purpose' => 'signup'] + $this->payload)->assertStatus(429);
    $wrong = $data['code'] === '000000' ? '111111' : '000000';
    foreach (range(1, 5) as $unused) {
        $this->postJson($this->baseVerify.'/confirm', ['code' => $wrong] + $data)->assertUnprocessable();
    }
    $this->postJson($this->baseVerify.'/confirm', $data)->assertUnprocessable();
    $this->travel(61)->seconds();
    $next = ($this->challenge)();
    $this->travel(301)->seconds();
    $this->postJson($this->baseVerify.'/confirm', $next)->assertUnprocessable();
    Mail::assertSentCount(2);
});

it('replaces a prior code and rejects credential rotation and disabled clients', function () {
    $old = ($this->challenge)();
    $this->travel(61)->seconds();
    $current = ($this->challenge)();
    $this->postJson($this->baseVerify.'/confirm', $old)->assertUnprocessable();
    $new = bin2hex(random_bytes(32));
    DB::table('organization_settings')->where('key', 'like', 'verify.email.v1.%')->update(['value' => hash('sha256', $new)]);
    $this->postJson($this->baseVerify.'/confirm', $current)->assertUnauthorized();
    $this->withToken($new)->postJson($this->baseVerify.'/confirm', $current)->assertUnprocessable();
    config(['nexvary.verify_email' => false]);
    $this->postJson($this->baseVerify.'/challenges', $this->payload)->assertNotFound();
});

it('rejects administrative purposes, non-SMTP delivery, cleartext transport and unrelated credentials', function () {
    $endpoint = $this->baseVerify.'/challenges';
    $this->postJson($endpoint, ['purpose' => 'admin-login'] + $this->payload)->assertUnprocessable();
    $this->postJson(str_replace('https:', 'http:', $endpoint), $this->payload)->assertStatus(400);
    config(['mail.default' => 'log']);
    $this->postJson($endpoint, $this->payload)->assertStatus(503);
    $this->withToken(bin2hex(random_bytes(32)))->postJson($endpoint, $this->payload)->assertUnauthorized();
    Mail::assertNothingSent();
});

it('does not allow query parameters or leak a failed SMTP submission', function () {
    $endpoint = $this->baseVerify.'/challenges';
    $this->postJson($endpoint.'?purpose=contact', $this->payload)->assertStatus(400);
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Synthetic SMTP detail'));
    $this->postJson($endpoint, $this->payload)->assertStatus(503)->assertDontSee('Synthetic SMTP detail');
    $this->postJson($endpoint, $this->payload)->assertStatus(429);
});

it('refuses a competing confirmation while the scope is held and keeps the original expiry', function () {
    $data = ($this->challenge)();
    $tenant = basename($this->baseVerify);
    $address = hash_hmac('sha256', $tenant.'|'.$data['email'], config('app.key'));
    $scope = 'verify-email:'.hash_hmac('sha256', $address.'|'.$data['email'].'|contact|'.hash('sha256', $this->clientSecret), config('app.key'));
    $stored = \Illuminate\Support\Facades\Cache::get($scope);
    expect($stored)->not->toHaveKey('code')->not->toHaveKey('email')->and($stored['proof'])->toHaveLength(64);
    $lock = \Illuminate\Support\Facades\Cache::lock($scope.':mutex', 10);
    expect($lock->get())->toBeTrue();
    try {
        $this->postJson($this->baseVerify.'/confirm', $data)->assertUnprocessable();
    } finally {
        $lock->release();
    }
    $this->travel(299)->seconds();
    $this->postJson($this->baseVerify.'/confirm', ['code' => $data['code'] === '000000' ? '111111' : '000000'] + $data)
        ->assertUnprocessable();
    expect(\Illuminate\Support\Facades\Cache::get($scope)['expires'])->toBe($stored['expires']);
    $this->travel(2)->seconds();
    $this->postJson($this->baseVerify.'/confirm', $data)->assertUnprocessable();
});
