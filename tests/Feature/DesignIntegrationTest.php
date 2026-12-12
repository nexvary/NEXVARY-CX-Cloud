<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(fn () => config(['nexvary.installed' => true]));

function designActor(bool $owner = false): User
{
    $user = User::factory()->create(['tenant_id' => null, 'mfa_generation' => 0]);
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));
    if ($owner) {
        $user->forceFill(['system_owner' => 1])->saveOrFail();
    }

    return $user;
}

it('returns a live UTC timestamp and enforces owner-only diagnostics and release access', function () {
    $actor = designActor();
    $this->actingAs($actor)->getJson('/settings/clock')->assertOk()->assertJsonStructure(['timestampMs', 'timeZone']);
    $this->getJson('/settings/operations/releases?channel=development')->assertForbidden();
    $this->postJson('/settings/operations/diagnostics', [])->assertForbidden();

    $actor = designActor(true);
    $scope = ['organization' => 'platform', 'workspace' => 'cx-cloud'];
    $this->actingAs($actor)->postJson('/settings/operations/diagnostics', $scope + ['operation' => 'capabilities'])
        ->assertOk()->assertJsonPath('agent', [])->assertJsonFragment(['quick']);
    $payload = $scope + ['operation' => 'run', 'mode' => 'local'];
    $this->postJson('/settings/operations/diagnostics', $payload + ['preset' => 'cat /etc/shadow'])->assertUnprocessable();
    $this->postJson('/settings/operations/diagnostics', $payload + ['preset' => 'system-health'])
        ->assertOk()->assertJsonPath('scope', 'local')->assertJsonPath('checks.0.id', 'system-health');
    $this->assertDatabaseHas('audit_logs', ['user_id' => $actor->id, 'action' => 'operations.diagnostic.run']);
});

it('reports no local HTTPS certificate for a non-HTTPS installation', function () {
    config(['app.url' => 'http://example.test']);
    $this->actingAs(designActor(true))->postJson('/settings/operations/diagnostics', [
        'organization' => 'platform', 'workspace' => 'cx-cloud',
        'operation' => 'run', 'mode' => 'local', 'preset' => 'tls-certificate',
    ])->assertOk()
        ->assertJsonPath('checks.0.status', 'unavailable')
        ->assertJsonPath('checks.0.evidence.certificateValidDays', null);
});

it('shows actual repository releases without presenting public archives as signed updates', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.github.com/repos/nexvary/NEXVARY-CX-Cloud/releases*' => Http::response([[
        'tag_name' => 'engineering-fixture',
        'draft' => false,
        'prerelease' => true,
        'published_at' => '2026-12-07T20:00:00Z',
        'body' => 'Engineering notes',
        'assets' => [['name' => 'nexvary-cx-test.tar.gz', 'browser_download_url' => 'https://untrusted.example/test']],
    ]])]);

    $this->actingAs(designActor(true))->getJson('/settings/operations/releases?channel=development')
        ->assertOk()->assertJsonPath('available', 'engineering-fixture')
        ->assertJsonPath('downloadUrl', 'https://github.com/nexvary/NEXVARY-CX-Cloud/releases/download/engineering-fixture/nexvary-cx-test.tar.gz')
        ->assertJsonPath('stages', []);
});

it('restricts session revocation to a different browser session of the same account', function () {
    $actor = designActor(true);
    $other = designActor();
    $current = (string) Str::uuid();
    $own = (string) Str::uuid();
    $foreign = (string) Str::uuid();
    foreach ([$current => $actor, $own => $actor, $foreign => $other] as $id => $user) {
        DB::table('platform_browser_sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'generation' => $user->mfa_generation,
            'device' => 'Test browser', 'last_seen_at' => now(),
        ]);
    }

    $this->actingAs($actor)->withSession(['platform_browser_session' => $current]);
    $this->get('/profile')->assertOk();
    $this->deleteJson('/profile/sessions/' . $current)->assertUnprocessable();
    $this->deleteJson('/profile/sessions/' . $foreign)->assertNotFound();
    $this->deleteJson('/profile/sessions/' . $own)->assertOk();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $actor->id, 'action' => 'account.session.revoked', 'model_id' => $own]);
    expect(DB::table('platform_browser_sessions')->where('id', $foreign)->value('revoked_at'))->toBeNull();
});

it('updates only the active profile and keeps uploaded avatars account-scoped', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $actor = designActor();
    $other = designActor();
    $image = \Illuminate\Http\UploadedFile::fake()->createWithContent('avatar.png', base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgCJoDAAFEAO88F7G4AAAAAElFTkSuQmCC'
    ));

    $this->actingAs($actor)->patch('/profile', [
        'name' => 'Updated operator', 'locale' => 'ar', 'timezone' => 'Africa/Cairo',
        'email' => 'other@example.test', 'id' => $other->id,
    ])->assertRedirect('/profile');
    expect($actor->fresh()->only('name', 'locale', 'timezone', 'email'))->toBe([
        'name' => 'Updated operator', 'locale' => 'ar', 'timezone' => 'Africa/Cairo', 'email' => $actor->email,
    ]);
    $this->patchJson('/profile', ['name' => 'Operator', 'locale' => 'ar', 'timezone' => 'Unknown/Zone'])
        ->assertUnprocessable()->assertJsonValidationErrors('timezone');
    $this->post('/profile/avatar', ['avatar' => $image])->assertRedirect('/profile');
    $this->get('/profile/avatar')->assertOk()->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($other)->get('/profile/avatar?id='.$actor->id)->assertNotFound();
});

it('requires a current authenticator code before rotating the password and revoking sessions', function () {
    $totp = new \PragmaRX\Google2FA\Google2FA;
    $secret = $totp->generateSecretKey();
    $actor = designActor(true);
    $actor->forceFill([
        'password' => 'old fixture password', 'mfa_enabled' => true,
        'mfa_secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret),
    ])->saveOrFail();
    $session = (string) Str::uuid();
    DB::table('platform_browser_sessions')->insert([
        'id' => $session, 'user_id' => $actor->id, 'generation' => 0,
        'device' => 'Fixture browser', 'last_seen_at' => now(),
    ]);
    $data = [
        'current_password' => 'old fixture password', 'password' => 'new fixture password',
        'password_confirmation' => 'new fixture password',
    ];

    $this->actingAs($actor)->patchJson('/profile/password', $data)->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->patch('/profile/password', $data + ['code' => $totp->getCurrentOtp($secret)])->assertRedirect('/login');
    $this->assertGuest();
    expect(\Illuminate\Support\Facades\Hash::check($data['password'], $actor->fresh()->password))->toBeTrue();
    expect(DB::table('platform_browser_sessions')->where('id', $session)->value('revoked_at'))->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $actor->id, 'action' => 'account.password.changed']);
});

it('only offers complete, native application releases on the native owner panel', function () {
    $owner = designActor(true);
    $base = base_path();
    $release = fn ($tag, $files) => [
        'tag_name' => $tag, 'draft' => false, 'prerelease' => false,
        'published_at' => '2026-12-12T20:00:00Z',
        'assets' => array_map(fn ($name) => ['name' => $name], $files),
    ];
    $files = ['release.tar.gz', 'release.manifest', 'release.sig'];
    Http::preventStrayRequests();
    Http::fake(['https://api.github.com/repos/nexvary/NEXVARY-CX-Cloud/releases*' => Http::response([
        $release('managed', $files),
        $release('incomplete', ['native-app-v1', 'release.tar.gz']),
        $release('native', [...$files, 'native-app-v1']),
    ])]);
    try {
        app()->setBasePath('/var/www/nexvary-cx');
        $this->actingAs($owner)->getJson('/settings/operations/releases?channel=stable')
            ->assertOk()->assertJsonPath('available', 'native')
            ->assertJsonPath('managedReleases', ['native'])->assertJsonCount(1, 'releases');
    } finally {
        app()->setBasePath($base);
    }
});
