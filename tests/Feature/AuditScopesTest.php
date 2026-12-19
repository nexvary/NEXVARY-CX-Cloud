<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('retains the organization recorded at the event and exports only safe metadata', function () {
    config(['nexvary.installed' => true]);
    $first = Tenant::factory()->create();
    $second = Tenant::factory()->create();
    $role = Role::findOrCreate('admin', 'web');
    $owner = User::factory()->create(['tenant_id' => $first->id])->assignRole($role);
    $moved = User::factory()->create(['tenant_id' => $first->id])->assignRole($role);
    $other = User::factory()->create(['tenant_id' => $second->id])->assignRole($role);
    $platform = User::factory()->create(['tenant_id' => null])->assignRole(Role::findOrCreate('superadmin', 'web'));
    $event = function (?Tenant $tenant, string $action, int $seconds) use ($moved): void {
        DB::table('audit_logs')->insert([
            'id' => Str::uuid()->toString(), 'user_id' => $moved->id, 'tenant_id' => $tenant?->id,
            'action' => $action, 'new_values' => json_encode(['private' => 'synthetic confidential payload']),
            'ip_address' => '192.0.2.19', 'created_at' => now()->subSeconds($seconds), 'updated_at' => now(),
        ]);
    };
    $event($first, 'mailbox.policy.changed', 20);
    $event($first, '=formula-like-event', 10);
    $event($second, 'another.organization.event', 30);
    $event(null, 'historical.event', 40);
    $moved->update(['tenant_id' => $second->id]);

    $view = route('admin.show', 'security');
    $export = route('admin.audit.export');
    $this->actingAs($owner)->get($view)->assertInertia(fn ($page) => $page
        ->component('Admin/Guide')->where('auditExportAvailable', true)->has('records.data', 2)
        ->where('records.data.0.action', 'event')->where('records.data.1.action', 'mailbox.policy.changed')
        ->missing('records.data.1.new_values')->missing('records.data.1.ip_address'));
    $csv = $this->get($export)->assertOk()->assertDownload('audit-events.csv')
        ->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
    expect($csv)->toStartWith("action,created_at\n")->toContain('mailbox.policy.changed')
        ->not->toContain('another.organization.event', 'historical.event', 'confidential payload', '192.0.2.19', '=formula-like-event');
    $this->actingAs($other)->get($view)->assertInertia(fn ($page) => $page
        ->has('records.data', 1)->where('records.data.0.action', 'another.organization.event'));
    $this->actingAs($platform)->get($view)->assertInertia(fn ($page) => $page
        ->where('auditExportAvailable', false)->has('records.data', 1)->where('records.data.0.action', 'historical.event'));
    $this->get($export)->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $first->id])->get($export)->assertOk();

    $first->update(['status' => 'suspended']);
    $this->get($view)->assertNotFound();
    $this->get($export)->assertForbidden();
    $this->postJson(route('admin.select_tenant'), ['tenant_id' => $first->id])
        ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    $this->assertDatabaseCount('audit_logs', 4);
});
