<?php

use App\Models\BillingAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingLedger;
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

it('serializes reversals with adjustments and reads only the committed statement', function () {
    $tenant = Tenant::factory()->create(['timezone' => 'UTC']);
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Concurrent',
        'currency' => 'GBP', 'type' => 'prepaid', 'balance' => '10', 'enabled' => true]);
    $ledger = app(BillingLedger::class);
    $ledger->postAdjustment($account, Str::uuid(), $actor->id, '0.5', 'Initial');
    $original = $account->ledgerEntries()->where('kind', 'adjustment')->sole();
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    $account = App\Models\BillingAccount::forTenant($argv[2])->findOrFail($argv[3]);
    $ledger = app(App\Services\Billing\BillingLedger::class);
    if ($argv[4] === 'reverse') {
        $ledger->reverseAdjustment($account, $argv[5], $argv[6], $argv[7], 'Reversal');
    } elseif ($argv[4] === 'adjust') {
        $ledger->postAdjustment($account, $argv[6], $argv[7], '1', 'Concurrent');
    } else {
        $period = ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString()];
        $report = app(App\Services\Billing\AccountStatement::class)->read($account, $period, 'UTC', 1, null);
        echo $report['closing']['balance'];
    }
    PHP;
    $operation = (string) Str::uuid();
    foreach ([['reverse', 'adjust'], ['reverse', 'reverse'], ['reader']] as $actions) {
        $label = 'ledger-'.Str::uuid();
        $workers = [];
        try {
            DB::transaction(function () use ($tenant, $account, $actions, $worker, $operation, $actor, $original, $ledger, $label, &$workers) {
                BillingAccount::forTenant($tenant->id)->lockForUpdate()->findOrFail($account->id);
                foreach ($actions as $action) {
                    $process = new Process([PHP_BINARY, '-r', $worker, $label, $tenant->id, $account->id, $action,
                        $original->id, $action === 'reverse' ? $operation : (string) Str::uuid(), $actor->id], base_path());
                    $process->setTimeout(30)->start();
                    $workers[] = $process;
                }
                $until = microtime(true) + 15;
                do {
                    usleep(50000);
                    DB::select('SELECT pg_stat_clear_snapshot()');
                    $waiting = DB::table('pg_stat_activity')->where('application_name', $label)->where('wait_event_type', 'Lock')->count();
                } while ($waiting !== count($actions) && microtime(true) < $until);
                expect($waiting)->toBe(count($actions));
                if ($actions === ['reader']) {
                    $ledger->postAdjustment($account, Str::uuid(), $actor->id, '-0.10', 'Late credit correction');
                }
            });
            foreach ($workers as $process) {
                expect($process->wait())->toBe(0, $process->getErrorOutput());
                if ($actions === ['reader']) {
                    expect(trim($process->getOutput()))->toBe('10.900000');
                }
            }
        } finally {
            foreach ($workers as $process) {
                $process->stop(1);
            }
        }
    }
    expect($account->ledgerEntries()->where('reverses_id', $original->id)->count())->toBe(1)
        ->and($account->ledgerEntries()->count())->toBe(5)
        ->and($ledger->reconcile($account->refresh())['status'])->toBe('balanced');
})->skip(!$isolated, 'Requires the disposable PostgreSQL CI service');

it('reconciles one thousand competing posting attempts in four independent database sessions', function () {
    $tenant = Tenant::factory()->create();
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Batch',
        'currency' => 'GBP', 'type' => 'prepaid', 'balance' => '10', 'enabled' => true]);
    $ids = array_map(fn () => (string) Str::uuid(), range(1, 250));
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $account = App\Models\BillingAccount::forTenant($argv[1])->findOrFail($argv[2]);
    $ledger = app(App\Services\Billing\BillingLedger::class);
    foreach (explode(',', $argv[4]) as $operation) {
        $ledger->postAdjustment($account, $operation, $argv[3], '-0.01', 'Concurrent test debit');
    }
    PHP;
    $workers = [];
    try {
        for ($i = 0; $i < 4; $i++) {
            shuffle($ids);
            $process = new Process([PHP_BINARY, '-r', $worker, $tenant->id, $account->id, $actor->id, implode(',', $ids)], base_path());
            $process->setTimeout(90)->start();
            $workers[] = $process;
        }
        foreach ($workers as $process) {
            expect($process->wait())->toBe(0, $process->getErrorOutput());
        }
    } finally {
        foreach ($workers as $process) {
            $process->stop(1);
        }
    }
    expect($account->refresh()->balance)->toBe('7.500000')
        ->and($account->ledgerEntries()->where('kind', 'adjustment')->count())->toBe(250)
        ->and(app(BillingLedger::class)->reconcile($account)['status'])->toBe('balanced');
})->skip(!$isolated, 'Requires the disposable PostgreSQL CI service');

it('serializes competing full and partial airtime credits with CDR replay after rollback', function () {
    $tenant = Tenant::factory()->create(['timezone' => 'UTC']);
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $table = App\Models\RateTable::create(['name' => 'Refund plan', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.36']);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Zero after use',
        'currency' => 'GBP', 'type' => 'prepaid', 'balance' => '0.36', 'rate_table_id' => $table->id, 'enabled' => true]);
    $call = App\Models\CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id,
        'billing_account_id' => $account->id, 'direction' => 'outbound', 'caller_id_number' => '1001',
        'destination_number' => '+441234', 'started_at' => now()->subMinute(), 'ended_at' => now(),
        'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(App\Services\Billing\RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $entry = $account->ledgerEntries()->where('kind', 'call_debit')->sole();
    $ledger = app(BillingLedger::class);
    $id = (string) Str::uuid();
    DB::beginTransaction();
    try {
        $ledger->refundUsage($account, $entry->id, $id, $actor->id, '0.36', 'Interrupted');
        expect($account->refresh()->balance)->toBe('0.360000');
    } finally {
        DB::rollBack();
    }
    expect($account->refresh()->balance)->toBe('0.000000');
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    $account = App\Models\BillingAccount::forTenant($argv[2])->findOrFail($argv[3]);
    if ($argv[6] === 'replay') {
        app(App\Services\Billing\RatingEngine::class)->settleReservation($argv[2], $argv[3], $argv[7]);
        echo 'replay';
    } else {
        try {
            app(App\Services\Billing\BillingLedger::class)->refundUsage($account, $argv[4], $argv[7], $argv[5], $argv[6], 'Usage');
            echo 'credited';
        } catch (DomainException $exception) {
            echo 'rejected';
        }
    }
    PHP;
    $label = 'refund-'.Str::uuid();
    $workers = [];
    try {
        DB::transaction(function () use ($account, $entry, $actor, $call, $worker, $label, &$workers) {
            BillingAccount::forTenant($account->tenant_id)->lockForUpdate()->findOrFail($account->id);
            foreach (['0.36', '0.20', 'replay'] as $action) {
                $process = new Process([PHP_BINARY, '-r', $worker, $label, $account->tenant_id, $account->id,
                    $entry->id, $actor->id, $action, $action === 'replay' ? $call->uuid : (string) Str::uuid()], base_path());
                $process->setTimeout(40)->start();
                $workers[] = $process;
            }
            $until = microtime(true) + 20;
            do {
                usleep(50000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name', $label)->where('wait_event_type', 'Lock')->count();
            } while ($waiting !== 3 && microtime(true) < $until);
            expect($waiting)->toBe(3);
        });
        $responses = [];
        foreach ($workers as $process) {
            expect($process->wait())->toBe(0, $process->getErrorOutput());
            $responses[] = trim($process->getOutput());
        }
        sort($responses);
        expect($responses)->toBe(['credited', 'rejected', 'replay']);
    } finally {
        foreach ($workers as $process) {
            $process->stop(1);
        }
    }
    $credit = $account->ledgerEntries()->where('refund_of', $entry->id)->sole();
    expect($account->refresh()->balance)->toBe($credit->amount)
        ->and($account->ledgerEntries()->where('kind', 'call_debit')->count())->toBe(1)
        ->and($ledger->reconcile($account)['status'])->toBe('balanced');
})->skip(!$isolated, 'Requires the disposable PostgreSQL CI service');
