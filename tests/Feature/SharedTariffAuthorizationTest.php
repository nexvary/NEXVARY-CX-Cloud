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
    foreach ([$line, 'GBP,45,Overflow,999999.999999,0,86400,0,1', 'GBP,45,=1+1,1,0,1,1,1', 'USD,45,Other,1,0,1,1,1', 'GBP,45,Other,0.0000001,0,1,1,1'] as $bad) {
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

it('round trips UTC tariff windows separately while rejecting overlaps, unknown prefixes and live edits', function () {
    $table = RateTable::create(['name' => 'Synthetic', 'currency' => 'GBP', 'enabled' => false]);
    $table->rates()->create(['prefix' => '0044', 'rate_per_minute' => '0.12', 'enabled' => true]);
    $url = route('billing.rates.import', $table).'?schedule=1';
    $header = "currency,prefix,rate_per_minute,connection_fee,billing_increment,minimum_duration,effective_from_utc,effective_until_utc,iso_weekday,from_minute,until_minute\r\n";
    $line = 'GBP,0044,0.123456,0.001000,6,30,2031-02-01T00:00,2031-03-01T00:00,1,540,1020';
    $second = 'GBP,0044,0.300000,0.000000,60,60,2031-02-01T00:00,,,1020,1440';
    $upload = fn ($body) => ['csv' => \Illuminate\Http\UploadedFile::fake()->createWithContent('versions.csv', $header.$body."\r\n")];
    $this->actingAs($this->tenantAdmin)->post($url, $upload($line))->assertForbidden();
    $this->get($url)->assertForbidden();
    $this->actingAs($this->owner);
    foreach (['GBP' => 'EUR', '0044' => '44', '1020' => '1019', '2031-02-01' => '2031-02-29', '0.300000' => '=2+2'] as $old => $new) {
        $this->post($url, $upload($line."\n".str_replace((string) $old, $new, $second)))->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('billing_rate_versions', 0);
    }
    $table->update(['enabled' => true]);
    $this->post($url, $upload($line))->assertSessionHasErrors('csv');
    $table->update(['enabled' => false]);
    $this->post($url, $upload($line."\n".$second))->assertRedirect();
    $this->get($url)->assertOk()->assertContent($header.$line."\r\n".$second."\r\n");
    $this->post($url, $upload($line))->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('billing_rate_versions', 2);
    $archive = \Illuminate\Support\Facades\DB::table('tariff_archives')->where('rate_table_id', $table->id)->sole();
    $this->get(route('billing.rates.archive', $archive->id))->assertOk()->assertContent($header.$line."\n".$second."\r\n");
    $migration = require database_path('migrations/2026_12_28_000001_tariff_archives.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Preserve tariff archives before rollback.');
    $this->assertDatabaseHas('tariff_archives', ['id' => $archive->id, 'sha256' => $archive->sha256]);
});

it('accepts exactly five thousand CSV entries and rejects overflow before importing', function () {
    $table = RateTable::create(['name' => 'Boundary', 'currency' => 'USD', 'enabled' => false]);
    $url = route('billing.rates.import', $table);
    $body = \App\Services\Billing\RateCsv::HEADER."\r\n";
    for ($n = 10000; $n < 15000; $n++) {
        $body .= "USD,$n,Rate,0.100000,0.000000,1,1,1\r\n";
    }
    $upload = fn ($csv) => ['csv' => \Illuminate\Http\UploadedFile::fake()->createWithContent('base.csv', $csv)];
    $this->actingAs($this->owner)->post($url, $upload($body.'USD,15000,Rate,0.1,0,1,1,1'))->assertSessionHasErrors('csv');
    expect($table->rates()->count())->toBe(0);
    $this->post($url, $upload($body))->assertRedirect();
    $this->get($url)->assertOk()->assertContent($body);
});

it('retains the exact base import across retirement and checks access and digest', function () {
    $table = RateTable::create(['name' => 'Archive', 'currency' => 'GBP', 'enabled' => false]);
    $source = \App\Services\Billing\RateCsv::HEADER."\r\nGBP,44,London,0.12,0,6,30,1\r\n";
    $this->actingAs($this->owner)->post(route('billing.rates.import', $table), [
        'csv' => \Illuminate\Http\UploadedFile::fake()->createWithContent('rates.csv', $source),
    ])->assertRedirect();
    $archive = \Illuminate\Support\Facades\DB::table('tariff_archives')->where('rate_table_id', $table->id);
    $row = $archive->sole();
    expect($row->actor_id)->toBe($this->owner->id)->and($row->sha256)->toBe(hash('sha256', $source))
        ->and($row->first_enabled_at)->toBeNull();
    $url = route('billing.rates.archive', $row->id);
    $this->patch(route('billing.rates.update', $table), [
        'name' => 'Archive', 'currency' => 'GBP', 'enabled' => true,
    ])->assertRedirect();
    expect($archive->first()->first_enabled_at)->not->toBeNull();
    $this->actingAs($this->tenantAdmin)->get($url)->assertForbidden();
    $this->actingAs($this->owner)->delete(route('billing.rates.destroy', $table))->assertRedirect();
    expect($table->fresh())->toBeNull();
    foreach (['update', 'retire'] as $event) {
        $versions = \Illuminate\Support\Facades\DB::table('audit_logs')->where('user_id', $this->owner->id)
            ->where('action', 'billing.rates.'.$event)->pluck('new_values')
            ->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR));
        expect($versions->contains(fn ($version) => ($version['table'] ?? null) === $table->id
            && ($version['archives'][0]['sha256'] ?? null) === $row->sha256
            && !empty($version['effective_at'])))->toBeTrue();
    }
    $this->get($url)->assertOk()->assertContent($source);
    $archive->update(['source_csv' => 'changed']);
    $this->get($url)->assertStatus(409);
});

it('restores retired CSVs only into disabled drafts and refuses damaged or foreign requests', function () {
    $table = RateTable::create(['name' => 'Legacy export', 'currency' => 'GBP', 'enabled' => false]);
    $source = \App\Services\Billing\RateCsv::HEADER."\r\nGBP,44,London,0.12,0,6,30,1\r\n";
    $this->actingAs($this->owner)->post(route('billing.rates.import', $table), [
        'csv' => \Illuminate\Http\UploadedFile::fake()->createWithContent('rates.csv', $source),
    ])->assertRedirect();
    $record = \Illuminate\Support\Facades\DB::table('tariff_archives')->where('rate_table_id', $table->id)->sole();
    $this->delete(route('billing.rates.destroy', $table))->assertRedirect();
    $url = route('billing.rates.restore', $record->id);
    $this->actingAs($this->tenantAdmin)->post($url)->assertForbidden();
    $response = $this->actingAs($this->owner)->post($url);
    $draft = RateTable::where('name', 'like', 'Restored %')->sole();
    $response->assertRedirect(route('billing.rates.show', $draft));
    expect($draft->enabled)->toBeFalse()->and($draft->rates()->sole()->prefix)->toBe('44');
    $this->assertDatabaseHas('tariff_archives', ['rate_table_id' => $draft->id, 'sha256' => $record->sha256]);
    $this->assertDatabaseHas('audit_logs', ['user_id' => $this->owner->id, 'action' => 'billing.rates.restore']);
    \Illuminate\Support\Facades\DB::table('tariff_archives')->where('id', $record->id)->update(['source_csv' => 'tampered']);
    $this->post($url)->assertStatus(409);
    expect(RateTable::where('name', 'like', 'Restored %')->count())->toBe(1);
});

it('recovers each retired price edition with its actor, effective date, reason and original digest', function () {
    $this->actingAs($this->owner);
    $history = [];
    foreach (['0.12', '0.15', '0.10'] as $i => $minute) {
        $this->travel(1)->days();
        $table = RateTable::create(['name' => 'Revision', 'currency' => 'GBP', 'enabled' => false]);
        $source = \App\Services\Billing\RateCsv::HEADER."\r\nGBP,44,London,{$minute},0,6,30,1\r\n";
        $this->post(route('billing.rates.import', $table), [
            'csv' => \Illuminate\Http\UploadedFile::fake()->createWithContent('rates.csv', $source),
            'reason' => "Period $i",
        ])->assertSessionHasNoErrors();
        $this->patch(route('billing.rates.update', $table), [
            'name' => 'Revision', 'currency' => 'GBP', 'enabled' => true,
        ])->assertSessionHasNoErrors();
        $history[$table->id] = [$source, $minute, now()->toDateTimeString(), "Period $i"];
        $this->delete(route('billing.rates.destroy', $table))->assertRedirect();
    }
    foreach ($history as $id => [$source, $minute, $date, $reason]) {
        $record = \Illuminate\Support\Facades\DB::table('tariff_archives')->where('rate_table_id', $id)->sole();
        $event = \Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'billing.rates.import')
            ->where('user_id', $this->owner->id)->where('new_values->table', $id)->sole();
        expect(json_decode($event->new_values, true)['reason'])->toBe($reason)
            ->and($record->actor_id)->toBe($this->owner->id)
            ->and($record->first_enabled_at)->toBe($date)
            ->and($record->sha256)->toBe(hash('sha256', $source));
        $draft = app(\App\Services\Billing\RateCsv::class)->restore($record->id, $this->owner->id);
        expect($draft->enabled)->toBeFalse()
            ->and(bccomp($draft->rates()->sole()->rate_per_minute, $minute, 6))->toBe(0);
        $this->get(route('billing.rates.archive', $record->id))->assertContent($source);
    }
});
