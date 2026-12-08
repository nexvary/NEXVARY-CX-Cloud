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
