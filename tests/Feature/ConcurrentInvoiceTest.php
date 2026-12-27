<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Invoice;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\RatingEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\RebuildTestDatabase;
use Tests\TestCase;

$isolated = getenv('GITHUB_ACTIONS') === 'true' && getenv('DB_HOST') === '127.0.0.1'
    && getenv('DB_DATABASE') === 'nexvary_cx_test' && getenv('DB_CONNECTION') === 'pgsql'
    && ! getenv('DB_URL') && ! getenv('DATABASE_URL');
$isolated = $isolated || (getenv('CX_DISPOSABLE_INVOICE_TEST') === '1'
    && getenv('DB_CONNECTION') === 'pgsql' && getenv('DB_DATABASE') === 'nexvary_cx_test'
    && str_starts_with((string) getenv('DB_HOST'), '/') && ! getenv('DB_URL') && ! getenv('DATABASE_URL'));
if ($isolated) {
    uses(TestCase::class, RebuildTestDatabase::class);
    afterEach(function () {
        $this->truncateDatabaseTables();
    });
}

it('serializes concurrent invoice issuance and keeps numbers unique across accounts', function () {
    $owner = Tenant::factory()->create(['timezone' => 'UTC']);
    $table = RateTable::create(['name' => 'Tax fixture', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.36']);
    $numbers = [];
    foreach (['One', 'Two'] as $name) {
        $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => $name,
            'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true]);
        $data = ['account_id' => $account->id, 'period_from' => now()->toDateString(), 'period_to' => now()->toDateString()];
        CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
            'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
            'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
        expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
        $invoice = app(InvoiceDrafts::class)->create($owner->id, $data);
        $label = 'issue-'.Str::uuid();
        $workers = [];
        $worker = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
        echo app(App\Services\Billing\InvoiceDrafts::class)->issue($argv[2], $argv[3], $argv[4])->invoice_number;
        PHP;
        try {
            DB::transaction(function () use ($owner, $invoice, $worker, $label, &$workers) {
                Invoice::lockForUpdate()->findOrFail($invoice->id);
                for ($i = 0; $i < 2; $i++) {
                    $process = new Process([PHP_BINARY, '-r', $worker, $label, $owner->id, $invoice->id,
                        now()->addWeek()->toDateString()], base_path());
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
            foreach ($workers as $process) {
                expect($process->wait())->toBe(0, $process->getErrorOutput());
                expect(trim($process->getOutput()))->toBe('INV-'.$invoice->id);
            }
            $numbers[] = $invoice->refresh()->invoice_number;
        } finally {
            foreach ($workers as $process) {
                $process->stop(1);
            }
        }
    }
    expect(array_unique($numbers))->toHaveCount(2);
})->skip(! $isolated, 'Requires a disposable PostgreSQL database');
