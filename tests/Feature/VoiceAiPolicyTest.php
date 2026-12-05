<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('defaults to off and isolates policy updates by the authenticated organization', function () {
    config(['nexvary.installed' => true]);
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $admin = Role::findOrCreate('admin', 'web');
    $user = User::factory()->create(['tenant_id' => $a->id])->assignRole($admin);
    $foreign = User::factory()->create(['tenant_id' => $b->id])->assignRole($admin);
    $member = User::factory()->create(['tenant_id' => $a->id]);
    $valid = ['opted_in' => true, 'monthly_limit_cents' => 2500, 'retention_days' => 7];
    $default = ['opted_in' => false, 'monthly_limit_cents' => 0, 'retention_days' => 30];

    $this->actingAs($user)->get(route('voice-ai'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('VoiceAi/Index')->where('policy', $default));
    $this->patchJson(route('voice-ai.update'), ['opted_in' => true, 'monthly_limit_cents' => '-1', 'retention_days' => 91])
        ->assertUnprocessable()->assertJsonValidationErrors(['monthly_limit_cents', 'retention_days']);
    $this->patch(route('voice-ai.update'), $valid + ['tenant_id' => $b->id])
        ->assertRedirect(route('voice-ai'));
    $this->get(route('voice-ai'))->assertInertia(fn ($page) => $page->where('policy', $valid));
    $this->assertDatabaseHas('voice_ai_policies', ['tenant_id' => $a->id] + $valid);
    $this->assertDatabaseMissing('voice_ai_policies', ['tenant_id' => $b->id]);
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => $a->id, 'action' => 'voice_ai.policy.updated']);
    $this->patch(route('voice-ai.update'), $valid)->assertRedirect(route('voice-ai'));
    $this->assertDatabaseCount('audit_logs', 1);

    $this->actingAs($foreign)->get(route('voice-ai'))->assertInertia(fn ($page) => $page->where('policy', $default));
    $this->actingAs($member)->get(route('voice-ai'))->assertForbidden();
    $this->patch(route('voice-ai.update'), $valid)->assertForbidden();

    $platformRole = Role::findOrCreate('superadmin', 'web');
    $scopedOwner = User::factory()->create(['tenant_id' => $a->id])->assignRole($platformRole);
    $platform = User::factory()->create(['tenant_id' => null])->assignRole($platformRole);
    $this->actingAs($scopedOwner)->get('/admin/voice')->assertForbidden();
    $this->actingAs($platform)->get(route('voice-ai'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $a->id])->get(route('voice-ai'))
        ->assertInertia(fn ($page) => $page->where('policy', $valid));
});

it('purges finished attributed content using each organization retention without touching metadata', function () {
    config(['nexvary.installed' => true]);
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    DB::table('voice_ai_policies')->insert(['tenant_id' => $a->id, 'opted_in' => false, 'monthly_limit_cents' => 0, 'retention_days' => 7]);
    $this->freezeTime();
    $make = function (?string $tenant, ?int $days, string $status = 'ended'): string {
        $id = Str::uuid()->toString();
        DB::table('ai_sessions')->insert(['id' => $id, 'tenant_id' => $tenant, 'call_uuid' => Str::uuid()->toString(),
            'status' => $status, 'provider' => 'local-fixture', 'model' => 'synthetic',
            'conversation' => json_encode(['Synthetic utterance']), 'summary' => 'Synthetic summary',
            'cost_usd' => '0.125000', 'created_at' => now()->subMonths(2), 'finished_at' => $days === null ? null : now()->subDays($days)]);
        return $id;
    };
    $expired = $make($a->id, 7);
    $transferred = $make($a->id, 8, 'transferred');
    $defaultExpired = $make($b->id, 31);
    $recent = $make($a->id, 6);
    $foreign = $make($b->id, 8);
    $active = $make($a->id, 8, 'active');
    $unattributed = $make(null, 40);
    $unfinished = $make($a->id, null);
    $b->delete();

    $this->artisan('nexvary:voice-ai:purge-content')->assertSuccessful();
    $this->artisan('nexvary:voice-ai:purge-content')->assertSuccessful();
    foreach ([$expired, $transferred, $defaultExpired] as $id) {
        $this->assertDatabaseHas('ai_sessions', ['id' => $id, 'conversation' => null, 'summary' => null, 'cost_usd' => '0.125000']);
    }
    foreach ([$recent, $foreign, $active, $unattributed, $unfinished] as $id) {
        $this->assertDatabaseHas('ai_sessions', ['id' => $id, 'summary' => 'Synthetic summary']);
    }
});
