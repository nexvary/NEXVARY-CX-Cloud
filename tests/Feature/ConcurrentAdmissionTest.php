<?php

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use Tests\RebuildTestDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

// This test needs committed fixtures visible to two independent PHP processes.
// Only register the destructive database trait on the disposable CI service.
$isolated = getenv('GITHUB_ACTIONS') === 'true' && getenv('DB_HOST') === '127.0.0.1'
    && getenv('DB_DATABASE') === 'nexvary_cx_test' && getenv('DB_CONNECTION') === 'pgsql'
    && !getenv('DB_URL') && !getenv('DATABASE_URL');
if ($isolated) {
    uses(Tests\TestCase::class, RebuildTestDatabase::class);
    afterEach(function () {
        // Workers commit outside the parent transaction. Do not leak the sole
        // tenant into subsequent tests that rely on an empty installation.
        $this->truncateDatabaseTables();
    });
}

it('serializes two simultaneous reservations against the last funded minute', function (bool $monthly) {
    $tenant = Tenant::factory()->create(['settings' => ['outbound_policy' => [
        'maximum_seconds' => 60, 'reserve_spending' => true,
    ]]]);
    $table = RateTable::create(['name' => 'Concurrent synthetic', 'currency' => 'USD', 'enabled' => true]);
    $table->rates()->create(['prefix' => '1202', 'rate_per_minute' => '0.25']);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'One minute', 'type' => 'prepaid',
        'currency' => 'USD', 'balance' => $monthly ? '10.00' : '0.25', 'monthly_limit' => $monthly ? '0.25' : null, 'rate_table_id' => $table->id, 'enabled' => true]);
    Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true, 'number' => '4101'])
        ->forceFill(['billing_account_id' => $account->id])->saveOrFail();

    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    echo app(App\Services\PBX\OutboundAdmission::class)->admit($argv[2], $argv[3], $argv[4], '4101', '+12025550123');
    PHP;
    $label = 'cx-test-'.Str::uuid();
    $workers = [];
    try {
        DB::transaction(function () use ($tenant, $label, $worker, &$workers) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ([1, 2] as $index) {
                $process = new Process([PHP_BINARY, '-r', $worker, $label, $tenant->id, (string) Str::uuid(), $tenant->sipDomain()], base_path());
                $process->setTimeout(30)->start();
                $workers[] = $process;
            }
            $until = microtime(true) + 15;
            do {
                usleep(50000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name', $label)->where('wait_event_type', 'Lock')->count();
            } while ($waiting !== 2 && microtime(true) < $until);
            expect($waiting)->toBe(2);
        });
        $results = [];
        foreach ($workers as $process) {
            expect($process->wait())->toBe(0);
            $results[] = trim($process->getOutput());
        }
        sort($results);
        expect($results)->toBe(['60', 'spending']);
        $reservation = DB::table('outbound_call_reservations')->where('billing_account_id', $account->id)->sole();
        expect((string) $reservation->reserved_amount)->toBe('0.250000')
            ->and($reservation->hold_released_at)->toBeNull()
            ->and($account->fresh()->balance)->toBe($monthly ? '10.000000' : '0.250000')
            ->and(DB::table('billing_ledger_entries')->where('kind', 'call_debit')->count())->toBe(0);
    } finally {
        foreach ($workers as $process) {
            $process->stop(1);
        }
    }
})->with(['prepaid' => false, 'monthly cap' => true])->skip(!$isolated, 'Requires the disposable PostgreSQL CI service');

it('serializes two recording starts against a single remaining capture slot', function () {
    $tenant = Tenant::factory()->create(['status' => 'active', 'settings' => [
        'recording_quota_mib' => 1, 'recording_consent' => ['active' => true],
    ]]);
    $root = sys_get_temp_dir().'/nx-record-race-'.Str::uuid();
    mkdir($root.'/'.$tenant->id, 0700, true);
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    config(['nexvary.freeswitch.recordings_dir' => $argv[4]]);
    echo app(App\Services\PBX\RecordingQuota::class)->reserve($argv[2], $argv[3]);
    PHP;
    $label = 'cx-test-'.Str::uuid();
    $workers = [];
    try {
        DB::transaction(function () use ($root, $tenant, $label, $worker, &$workers) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ([1, 2] as $index) {
                $process = new Process([PHP_BINARY, '-r', $worker, $label, $tenant->id, (string) Str::uuid(), $root], base_path());
                $process->setTimeout(30)->start();
                $workers[] = $process;
            }
            $until = microtime(true) + 15;
            do {
                usleep(50000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name', $label)->where('wait_event_type', 'Lock')->count();
            } while ($waiting !== 2 && microtime(true) < $until);
            expect($waiting)->toBe(2);
        });
        $results = [];
        foreach ($workers as $process) {
            expect($process->wait())->toBe(0);
            $results[] = trim($process->getOutput());
        }
        sort($results);
        expect($results)->toBe(['0', '14'])
            ->and($tenant->fresh()->settings['recording_capacity_holds'])->toHaveCount(1);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($root);
        foreach ($workers as $process) {
            $process->stop(1);
        }
    }
})->skip(!$isolated, 'Requires the disposable PostgreSQL CI service');
