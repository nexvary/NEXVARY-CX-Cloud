<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // Override default (not installed) so dashboard routes pass EnsureInstalled
    config(['nexvary.installed' => true]);
});

it('redirects unauthenticated users to login', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('shows dashboard for authenticated admin', function () {
    $user = User::factory()->create();
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
    $user->assignRole('superadmin');

    $this->actingAs($user)->get('/dashboard')->assertOk();
});

it('includes call records from the migrated schema', function () {
    // User and CallRecord must share a tenant so TenantScope returns the record.
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);

    // Create the CallRecord with the same tenant so TenantScope sees it.
    $call = \App\Models\CallRecord::withoutGlobalScopes()->create([
        'uuid'               => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id'          => $tenant->id,
        'caller_id_number'   => '1001',
        'destination_number' => '1002',
        'direction'          => 'internal',
        'duration_seconds'   => 25,
        'started_at'         => now(),
    ]);

    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->component('Dashboard/Index')
        ->where('stats.calls_today', 1)
        ->where('recent_calls.0.id', $call->id)
        ->where('recent_calls.0.destination_number', '1002')
        ->where('recent_calls.0.duration_seconds', 25));
});

it('counts calls once at hour boundaries and keeps organization data out of an unbound dashboard', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    foreach ([$tenant, $other] as $organization) {
        \App\Models\CallRecord::withoutGlobalScopes()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id' => $organization->id,
            'direction' => 'internal',
            'caller_id_number' => '1001',
            'destination_number' => '1002',
            'duration_seconds' => 25,
            'started_at' => now()->startOfDay()->addHours(11),
        ]);
    }

    $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]))
        ->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('organization_selected', true)
            ->where('stats.calls_today', 1)
            ->where('call_volume_chart.10.calls', 0)
            ->where('call_volume_chart.11.calls', 1)
            ->has('recent_calls', 1)
            ->missing('server'));

    $platform = User::factory()->create(['tenant_id' => null]);
    $platform->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin', 'web'));
    $this->actingAs($platform)->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('organization_selected', false)
        ->where('stats.calls_today', null)
        ->has('recent_calls', 0)
        ->has('trunks', 0));
    $this->getJson('/dashboard/metrics')->assertJsonPath('calls_1h', null);

    $this->post('/admin/select-tenant', ['tenant_id' => $tenant->id])->assertRedirect();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('organization_selected', true)->where('stats.calls_today', 1)->has('recent_calls', 1));
    $this->getJson('/dashboard/metrics')->assertJsonPath('calls_1h', 1);
    \App\Models\CallRecord::forTenant($tenant->id)->update(['started_at' => now()->addMinute()]);
    $this->getJson('/dashboard/metrics')->assertJsonPath('calls_1h', 0);

    $tenant->update(['status' => 'suspended']);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('organization_selected', false)->where('stats.calls_today', null));
    $this->getJson('/dashboard/metrics')->assertJsonPath('calls_1h', null);
});

it('enforces administrator permissions on configuration pages and writes', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/admin')->assertForbidden();
    $this->post('/admin/contacts', ['first_name' => 'Restricted'])->assertForbidden();
    $role = \Spatie\Permission\Models\Role::findOrCreate('superadmin', 'web');
    $user->assignRole($role);
    $this->get('/admin')->assertOk();

    // Superadmin must select a tenant before saving tenant-scoped records.
    $this->post('/admin/contacts', ['first_name' => 'Customer', 'email' => 'ok@example.test'])
        ->assertSessionHasErrors('tenant');
    $this->assertDatabaseMissing('contacts', ['email' => 'ok@example.test']);

    // After selecting a tenant the save succeeds and uses the correct tenant_id.
    $tenant = \App\Models\Tenant::factory()->create();
    $this->post('/admin/select-tenant', ['tenant_id' => $tenant->id]);
    $this->post('/admin/contacts', ['first_name' => 'Customer', 'email' => 'bad'])->assertSessionHasErrors('email');
    $this->post('/admin/contacts', ['first_name' => 'Customer', 'email' => 'ok@example.test'])
        ->assertRedirect('/admin/contacts');
    $this->assertDatabaseHas('contacts', ['email' => 'ok@example.test', 'tenant_id' => $tenant->id]);
});

it('does not allow a pending second factor on the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['mfa_pending' => true])->get('/dashboard')->assertRedirect('/mfa');
});

it('creates and invalidates login sessions and records audit events', function () {
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
    $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'login']);
    $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'logout']);
});

it('saves trunk and extension drafts without enabling SIP', function () {
    // Tenant admin users need a valid tenant_id; without one the controller aborts 403.
    $tenant = \App\Models\Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $this->actingAs($user)->post('/admin/trunks/draft', [
        'name' => 'Local trunk', 'sip_host' => '127.0.0.1', 'sip_port' => 5060,
    ])->assertRedirect('/admin/trunks');
    $this->post('/admin/extensions/draft', ['number' => '1001', 'description' => 'Reception'])
        ->assertRedirect('/admin/extensions');
    $this->assertDatabaseHas('trunks', ['name' => 'Local trunk', 'register' => false, 'enabled' => false, 'tenant_id' => $tenant->id]);
    $this->assertDatabaseHas('extensions', ['number' => '1001', 'enabled' => false, 'tenant_id' => $tenant->id]);
    $this->post('/admin/extensions/draft', ['number' => '1001'])->assertSessionHasErrors('number');
});

it('reconciles selected organization metrics with persisted records and marks a failed live reading', function () {
    config(['nexvary.freeswitch.fusionpbx' => false]);
    $this->travelTo(now()->startOfDay()->addHours(12));
    $selected = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    $platform = User::factory()->create(['tenant_id' => null]);
    $platform->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin', 'web'));

    foreach ([$selected, $other] as $organization) {
        $tenant = $organization->id;
        \App\Models\Extension::factory()->create(['tenant_id' => $tenant]);
        \App\Models\Trunk::create(['tenant_id' => $tenant, 'name' => 'Enabled synthetic route', 'sip_host' => 'lab.example.test', 'enabled' => true]);
        \App\Models\Ticket::create(['tenant_id' => $tenant, 'subject' => 'Synthetic conversation', 'description' => 'Fixture', 'created_by' => $platform->id, 'status' => 'open']);
        \App\Models\SmsConversation::create(['tenant_id' => $tenant, 'did_number' => $organization->is($selected) ? '2025550180' : '2025550181',
            'contact_number' => '2025550175', 'status' => 'new']);
        \App\Models\CallRecord::create(['tenant_id' => $tenant, 'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'caller_id_number' => '1101', 'destination_number' => '1102', 'direction' => 'internal',
            'duration_seconds' => 120, 'started_at' => now()->subMinutes(15), 'answered_at' => now()->subMinutes(15)]);
    }
    \App\Models\Trunk::create(['tenant_id' => $selected->id, 'name' => 'Disabled synthetic route', 'sip_host' => 'lab.example.test', 'enabled' => false]);
    \App\Models\Ticket::create(['tenant_id' => $selected->id, 'subject' => 'Closed synthetic conversation', 'description' => 'Fixture', 'created_by' => $platform->id, 'status' => 'closed']);

    $future = \App\Models\CallRecord::create([
        'tenant_id' => $selected->id, 'uuid' => (string) \Illuminate\Support\Str::uuid(),
        'caller_id_number' => '1101', 'destination_number' => '1102', 'direction' => 'internal',
        'duration_seconds' => 999, 'started_at' => now()->addMinutes(30),
    ]);
    \App\Models\CallRecord::forTenant($other->id)->delete();
    $serviceMonitor = Mockery::mock(\App\Services\PBX\PbxServiceMonitor::class);
    $serviceMonitor->shouldReceive('redisHealthy')->twice()->andReturn(true, false);
    $this->app->instance(\App\Services\PBX\PbxServiceMonitor::class, $serviceMonitor);

    $switch = Mockery::mock(\App\Services\PBX\FreeSwitchService::class);
    $switch->shouldReceive('getStatus')->times(3)->andReturn(['connected' => true]);
    $switch->shouldReceive('disconnect')->times(3);
    $calls = Mockery::mock(\App\Services\PBX\ActiveCallService::class);
    $calls->shouldReceive('readCallCountForTenant')->with($selected->id)->twice()->andReturn(null, 0);
    $calls->shouldReceive('readCallCountForTenant')->with($other->id)->once()->andReturn(1);
    $this->app->instance(\App\Services\PBX\FreeSwitchService::class, $switch);
    $this->app->instance(\App\Services\PBX\ActiveCallService::class, $calls);

    $this->actingAs($platform)->post('/admin/select-tenant', ['tenant_id' => $selected->id])->assertRedirect();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('stats.extensions', 1)
        ->where('stats.trunks', 2)
        ->where('stats.available_trunks', 1)
        ->where('stats.open_tickets', 1)
        ->where('stats.unread_sms', 1)
        ->where('stats.calls_today', 1)
        ->where('stats.today_call_minutes', 2)
        ->where('stats.active_calls', null)
        ->where('call_volume_chart.11.answered', 1)
        ->where('call_volume_chart.12.calls', 0)
        ->where('services.redis', true)
        ->has('recent_calls', 1)
        ->where('recent_calls.0.id', fn ($id) => $id !== $future->id));
    $this->getJson('/dashboard/metrics')->assertOk()->assertJsonPath('active_calls', 0)
        ->assertJsonPath('calls_1h', 1);
    $this->post('/admin/select-tenant', ['tenant_id' => $other->id])->assertRedirect();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('stats.calls_today', 0)
        ->where('stats.today_call_minutes', 0)
        ->where('stats.trunks', 1)
        ->where('stats.active_calls', 1)
        ->where('services.redis', false)
        ->has('recent_calls', 0));
});

it('keeps unaffected cards readable when dashboard sources fail and restores their counts on retry', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    \App\Models\Ticket::create([
        'tenant_id' => $tenant->id, 'subject' => 'Synthetic ticket', 'description' => 'Fixture',
        'created_by' => $user->id, 'status' => 'open',
    ]);
    \App\Models\CallRecord::create([
        'tenant_id' => $tenant->id, 'uuid' => (string) \Illuminate\Support\Str::uuid(),
        'caller_id_number' => '1101', 'destination_number' => '1102', 'direction' => 'internal',
        'duration_seconds' => 120, 'started_at' => now(),
    ]);
    $connection = \Illuminate\Support\Facades\DB::connection();
    $failing = true;
    $connection->beforeExecuting(function (string $sql, array $bindings) use ($connection, &$failing): void {
        if ($failing && (str_contains($sql, '"call_records"') || str_contains($sql, '"trunks"'))) {
            throw new \Illuminate\Database\QueryException($connection->getName(), $sql, $bindings, new \PDOException('Synthetic read failure'));
        }
    });

    $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
        ->where('stats.calls_today', null)->where('stats.today_call_minutes', null)
        ->where('stats.open_tickets', 1)->where('stats.unread_sms', 0)
        ->where('trunks', null)->has('recent_calls', 0)->has('call_volume_chart', 0));
    $this->getJson('/dashboard/metrics')->assertOk()->assertJsonPath('calls_1h', null);

    $failing = false;
    $this->get('/dashboard')->assertInertia(fn ($page) => $page
        ->where('stats.calls_today', 1)->where('stats.today_call_minutes', 2)
        ->where('stats.open_tickets', 1)->has('trunks', 0)->has('recent_calls', 1));
    $this->getJson('/dashboard/metrics')->assertOk()->assertJsonPath('calls_1h', 1);
});
