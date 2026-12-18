<?php

use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
    $this->tenantAdmin = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $this->tenantAdmin->assignRole(Role::findOrCreate('admin', 'web'));
    $this->owner = User::factory()->withAuthenticator()->create(['tenant_id' => null]);
    $this->owner->assignRole(Role::findOrCreate('superadmin', 'web'));
});

it('keeps shared switch totals and monitoring detail outside the tenant mobile status', function () {
    $this->mock(FreeSwitchService::class)->shouldReceive('healthCheck')->once()->andReturn([
        'status' => 'ok', 'version' => 'synthetic version', 'active_calls' => 7, 'registrations' => 8,
    ]);
    $device = $this->tenantAdmin->createToken('tenant-status-fixture', ['mobile']);

    $this->withToken($device->plainTextToken)->getJson('/api/mobile/v1/status?include=details')
        ->assertOk()->assertJsonPath('services.freeswitch', 'ok')
        ->assertJsonPath('services.freeswitch_version', null)
        ->assertJsonPath('pbx.active_calls', 0)
        ->assertJsonPath('pbx.registrations', 0)
        ->assertJsonPath('capabilities.platform_diagnostics', false)
        ->assertJsonCount(0, 'monitoring.services');
});

it('allows tenant administrators to read shared tariffs and reserves standalone and guide writes for the platform', function () {
    $table = RateTable::create(['name' => 'Shared synthetic tariff', 'currency' => 'GBP']);
    $payload = ['name' => 'Updated synthetic tariff', 'currency' => 'EUR'];
    $draft = route('admin.draft.store', 'billing');

    $this->actingAs($this->tenantAdmin)->get(route('billing.rates.index'))->assertInertia(fn ($page) => $page
        ->component('Billing/Rates/Index')->where('can_manage', false)->has('tables.data', 1));
    $this->get(route('billing.rates.show', $table))->assertInertia(fn ($page) => $page
        ->component('Billing/Rates/Show')->where('table.currency', 'GBP'));
    $this->get(route('billing.rates.edit', $table))->assertForbidden();
    $this->patch(route('billing.rates.update', $table), $payload)->assertForbidden();
    $this->post($draft, $payload)->assertForbidden();

    $this->actingAs($this->owner)->get(route('billing.rates.edit', $table))->assertInertia(fn ($page) => $page
        ->component('Billing/Rates/Form')->where('table.id', $table->id));
    $this->patch(route('billing.rates.update', $table), $payload)->assertRedirect(route('billing.rates.index'));
    $this->assertDatabaseHas('rate_tables', ['id' => $table->id, 'name' => $payload['name'], 'currency' => 'EUR']);

    $this->post($draft, ['name' => 'Unpublished draft', 'currency' => 'GBP'])->assertRedirect();
    $this->assertDatabaseHas('rate_tables', ['name' => 'Unpublished draft', 'enabled' => false]);
});

it('keeps public health available and restricts detailed PBX diagnostics to the platform', function () {
    $this->mock(FreeSwitchService::class)->shouldReceive('healthCheck')->twice()->andReturn([
        'status' => 'ok', 'version' => 'synthetic version', 'active_calls' => 7,
    ]);
    $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
    $this->getJson('/api/pbx/status')->assertUnauthorized();

    $this->actingAs($this->tenantAdmin)->getJson('/api/pbx/status')->assertForbidden();
    $this->actingAs($this->owner)->getJson('/api/pbx/status')->assertOk()
        ->assertJsonPath('active_calls', 7);

    auth()->forgetGuards();
    foreach ([[$this->owner, ['mobile']], [$this->owner, ['*']], [$this->tenantAdmin, ['pbx.diagnostics.read']]] as [$actor, $abilities]) {
        $token = $actor->createToken('diagnostics fixture', $abilities)->plainTextToken;
        $this->withToken($token)->getJson('/api/pbx/status')->assertForbidden();
        auth()->forgetGuards();
    }
    $token = $this->owner->createToken('scoped diagnostics fixture', ['pbx.diagnostics.read'])->plainTextToken;
    $this->withToken($token)->getJson('/api/pbx/status')->assertOk()->assertJsonPath('active_calls', 7);
});

it('imports exact base rates only into an empty offline table and round trips safe UTF-8', function () {
    $table = RateTable::create(['name' => 'Synthetic', 'currency' => 'GBP', 'enabled' => false]);
    $endpoint = route('billing.rates.import', $table);
    $header = \App\Services\Billing\RateCsv::HEADER."\r\n";
    $line = 'GBP,44,تجربة,0.123456,0.001000,6,30,1';
    $upload = fn ($body) => ['csv' => \Illuminate\Http\UploadedFile::fake()->createWithContent('rates.csv', $header.$body."\r\n")];
    $this->actingAs($this->tenantAdmin)->post($endpoint, $upload($line))->assertForbidden();
    $this->get($endpoint)->assertForbidden();
    $this->actingAs($this->owner);
    foreach ([$line, 'GBP,45,=1+1,1,0,1,1,1', 'USD,45,Other,1,0,1,1,1', 'GBP,45,Other,0.0000001,0,1,1,1'] as $bad) {
        $this->post($endpoint, $upload($line."\n".$bad))->assertSessionHasErrors('csv');
        expect($table->rates()->count())->toBe(0);
    }
    $this->post($endpoint, $upload($line))->assertRedirect(route('billing.rates.show', $table));
    $this->get($endpoint)->assertOk()->assertContent($header.$line."\r\n");
    $this->post($endpoint, $upload($line))->assertSessionHasErrors('csv');
    expect($table->rates()->sole()->rate_per_minute)->toBe('0.123456');
    $this->assertDatabaseHas('audit_logs', ['action' => 'billing.rates.import', 'user_id' => $this->owner->id]);
    $table->rates()->update(['description' => '@unsafe']);
    $this->get($endpoint)->assertUnprocessable();
});
