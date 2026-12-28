<?php

use App\Models\BillingAccount;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\BundlePreview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\RebuildTestDatabase;

$isolated = getenv('GITHUB_ACTIONS') === 'true' && getenv('DB_HOST') === '127.0.0.1'
    && getenv('DB_DATABASE') === 'nexvary_cx_test' && getenv('DB_CONNECTION') === 'pgsql'
    && !getenv('DB_URL') && !getenv('DATABASE_URL');
if ($isolated) {
    uses(Tests\TestCase::class, RebuildTestDatabase::class);
    afterEach(function () {
        $this->truncateDatabaseTables();
    });
}

it('serializes two queued PostgreSQL sessions competing for the final included minute', function () {
    $tenant = Tenant::factory()->create();
    $table = RateTable::create(['name' => 'Trial', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.60', 'minimum_duration' => 1, 'billing_increment' => 1]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Trial', 'currency' => 'GBP',
        'type' => 'prepaid', 'balance' => '10', 'rate_table_id' => $table->id, 'enabled' => true]);
    $preview = app(BundlePreview::class);
    $preview->grant($tenant->id, $account->id, (string) Str::uuid(), '44', 1, now()->timestamp, now()->timestamp + 180, 10);
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    app(App\Services\Billing\BundlePreview::class)->reserve($argv[2], $argv[3], $argv[4], '44123', 60);
    PHP;
    $calls = [(string) Str::uuid(), (string) Str::uuid()];
    $workers = [];
    $label = 'preview-'.Str::uuid();
    try {
        DB::transaction(function () use ($tenant, $account, $worker, $calls, $label, &$workers) {
            BillingAccount::forTenant($tenant->id)->lockForUpdate()->findOrFail($account->id);
            foreach ($calls as $call) {
                $process = new Process([PHP_BINARY, '-r', $worker, $label, $tenant->id, $account->id, $call], base_path());
                $process->setTimeout(30)->start();
                $workers[] = $process;
            }
            $deadline = microtime(true) + 15;
            do {
                usleep(50000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name', $label)->where('wait_event_type', 'Lock')->count();
            } while ($waiting !== 2 && microtime(true) < $deadline);
            expect($waiting)->toBe(2);
        });
        foreach ($workers as $process) {
            expect($process->wait())->toBe(0, $process->getErrorOutput());
        }
    } finally {
        foreach ($workers as $process) {
            $process->stop(1);
        }
    }
    $costs = [];
    foreach ($calls as $call) {
        $costs[] = $preview->settle($tenant->id, $account->id, $call, 60)->overage;
    }
    sort($costs);
    expect($costs)->toBe(['0.000000', '0.600000'])
        ->and((int) DB::table('bundle_preview_grants')->sole()->available_seconds)->toBe(0);
})->skip(!$isolated, 'Requires disposable PostgreSQL CI');
