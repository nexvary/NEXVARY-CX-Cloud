<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('lets the platform administrator change the selected organization hold and records the authorized change', function () {
    config(['nexvary.installed' => true]);
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $administrator = User::factory()->create(['tenant_id' => $a->id])->assignRole(Role::findOrCreate('admin', 'web'));
    $platform = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $update = route('admin.audit.retention');
    $valid = ['hold' => false, 'days' => 120, 'tenant_id' => $b->id];

    $this->actingAs($administrator)->patch($update, $valid)->assertForbidden();
    $this->get(route('admin.show', 'security'))->assertInertia(fn ($page) => $page->where('auditRetention', null));
    $this->actingAs($platform)->patch($update, $valid)->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $a->id])
        ->get(route('admin.show', 'security'))
        ->assertInertia(fn ($page) => $page->where('auditRetention', ['hold' => true, 'days' => 365]));
    $this->patchJson($update, ['hold' => false, 'days' => 29])->assertUnprocessable()->assertJsonValidationErrors('days');
    $this->patch($update, $valid)->assertRedirect(route('admin.show', 'security'));
    $this->patch($update, $valid)->assertRedirect(route('admin.show', 'security'));
    expect($a->fresh()->audit_details_hold)->toBeFalse()
        ->and($a->fresh()->audit_details_days)->toBe(120)
        ->and($b->fresh()->audit_details_hold)->toBeTrue();
    $this->assertDatabaseCount('audit_logs', 1);
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => $a->id, 'user_id' => $platform->id, 'action' => 'audit.details.retention_started']);
    $this->patch($update, ['hold' => true, 'days' => 120])->assertRedirect(route('admin.show', 'security'));
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => $a->id, 'action' => 'audit.details.hold']);
});

it('scrubs expired attributed event details only after the hold is released and preserves event metadata', function () {
    config(['nexvary.installed' => true]);
    $this->freezeTime();
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $actor = User::factory()->create(['tenant_id' => $a->id]);
    $make = function (?string $tenantId, int $days) use ($actor): string {
        $id = Str::uuid()->toString();
        DB::table('audit_logs')->insert(['id' => $id, 'tenant_id' => $tenantId, 'user_id' => $actor->id,
            'action' => 'synthetic.audit', 'old_values' => json_encode(['private notes']), 'new_values' => json_encode(['updated notes']),
            'user_agent' => 'Fixture client', 'ip_address' => '192.0.2.10', 'created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days)]);

        return $id;
    };
    $expired = $make($a->id, 30);
    $recent = $make($a->id, 29);
    $foreign = $make($b->id, 500);
    $unattributed = $make(null, 1000);

    $a->audit_details_days = 30;
    $a->save();
    $this->artisan('nexvary:audit:prune-details')->assertSuccessful();
    $this->assertDatabaseHas('audit_logs', ['id' => $expired, 'details_pruned_at' => null, 'user_agent' => 'Fixture client']);
    $a->audit_details_hold = false;
    $a->save();
    $this->artisan('nexvary:audit:prune-details')->assertSuccessful();
    $this->assertDatabaseHas('audit_logs', ['id' => $expired, 'tenant_id' => $a->id, 'user_id' => $actor->id, 'action' => 'synthetic.audit',
        'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30), 'details_pruned_at' => now(),
        'old_values' => null, 'new_values' => null, 'ip_address' => null, 'user_agent' => null]);

    $this->travel(1)->second();
    $this->artisan('nexvary:audit:prune-details')->assertSuccessful();
    $this->assertDatabaseHas('audit_logs', ['id' => $expired, 'details_pruned_at' => now()->subSecond()]);
    foreach ([$recent, $foreign, $unattributed] as $id) {
        $this->assertDatabaseHas('audit_logs', ['id' => $id, 'details_pruned_at' => null, 'user_agent' => 'Fixture client']);
    }
    $this->assertDatabaseCount('audit_logs', 4);
});
