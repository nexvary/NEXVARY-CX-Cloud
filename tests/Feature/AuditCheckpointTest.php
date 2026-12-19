<?php

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('verifies selected historical audit metadata independently of retention and other organizations', function () {
    config(['nexvary.installed' => true]);
    $this->travelTo(now('UTC')->setDate(2026, 12, 2)->startOfDay());
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $row = function (?Tenant $tenant, string $date): string {
        $id = Str::uuid()->toString();
        DB::table('audit_logs')->insert(['id' => $id, 'tenant_id' => $tenant?->id, 'created_at' => $date,
            'action' => 'synthetic.checkpoint', 'new_values' => json_encode(['synthetic detail'])]);

        return $id;
    };
    $included = $row($a, '2026-11-01 00:00:00');
    $row($a, '2026-11-30 23:59:59');
    $row($a, '2026-12-01 00:00:00');
    $foreign = $row($b, '2026-11-01 00:00:00');
    $row(null, '2026-11-01 00:00:00');
    $args = ['tenant' => $a->id, 'month' => '2026-11'];

    expect(Artisan::call('nexvary:audit:checkpoint', $args))->toBe(0);
    $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($result)->toMatchArray(['version' => 1, 'tenant' => $a->id, 'month' => '2026-11', 'events' => 2]);
    expect($result['sha256'])->toMatch('/\A[0-9a-f]{64}\z/');
    $args['--expected'] = $result['sha256'];
    $this->artisan('nexvary:audit:checkpoint', array_replace($args, ['tenant' => strtoupper($a->id)]))
        ->expectsOutput('Audit checkpoint matches.')->assertSuccessful();

    DB::table('audit_logs')->where('id', $foreign)->update(['action' => 'synthetic.foreign.update']);
    $a->audit_details_hold = false;
    $a->audit_details_days = 30;
    $a->save();
    $this->artisan('nexvary:audit:prune-details')->assertSuccessful();
    $this->assertDatabaseHas('audit_logs', ['id' => $included, 'new_values' => null]);
    $this->artisan('nexvary:audit:checkpoint', $args)->expectsOutput('Audit checkpoint matches.')->assertSuccessful();

    DB::table('audit_logs')->where('id', $included)->update(['action' => 'synthetic.changed']);
    $this->artisan('nexvary:audit:checkpoint', $args)->expectsOutput('Audit checkpoint mismatch.')->assertFailed();
    DB::table('audit_logs')->where('id', $included)->update(['action' => 'synthetic.checkpoint']);
    DB::table('audit_logs')->where('id', $included)->delete();
    $this->artisan('nexvary:audit:checkpoint', $args)->expectsOutput('Audit checkpoint mismatch.')->assertFailed();
});

it('refuses a current month, malformed digest or unknown organization', function () {
    $this->travelTo(now('UTC')->setDate(2026, 12, 2)->startOfDay());
    $tenant = Tenant::factory()->create();
    foreach ([
        ['tenant' => $tenant->id, 'month' => '2026-12'],
        ['tenant' => $tenant->id, 'month' => '2026-13'],
        ['tenant' => $tenant->id, 'month' => '2026-11', '--expected' => 'bad-digest'],
        ['tenant' => Str::uuid()->toString(), 'month' => '2026-11'],
    ] as $args) {
        $this->artisan('nexvary:audit:checkpoint', $args)->assertExitCode(2);
    }
});
