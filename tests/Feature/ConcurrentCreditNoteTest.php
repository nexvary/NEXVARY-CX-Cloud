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
if ($isolated) {
    uses(TestCase::class, RebuildTestDatabase::class);
    afterEach(function () {
        $this->truncateDatabaseTables();
    });
}

it('serializes invoice credit approvals and reconciles a restored logical copy without new postings', function () {
    $owner = Tenant::factory()->create(['timezone' => 'UTC']);
    $actor = App\Models\User::factory()->create(['tenant_id' => $owner->id])
        ->assignRole(Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $table = RateTable::create(['name' => 'Correction', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.36']);
    $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Corrected',
        'currency' => 'GBP', 'balance' => '1', 'rate_table_id' => $table->id, 'enabled' => true]);
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $drafts = app(InvoiceDrafts::class);
    $draft = $drafts->create($owner->id, ['account_id' => $account->id,
        'period_from' => now()->subDay()->toDateString(), 'period_to' => now()->toDateString()]);
    $invoice = $drafts->issue($owner->id, $draft->id, now()->addWeek()->toDateString());
    $debit = $account->ledgerEntries()->where('kind', 'call_debit')->sole();
    $ledger = app(App\Services\Billing\BillingLedger::class);
    foreach (['0.12', '0.24'] as $delta) {
        $ledger->refundUsage($account, $debit->id, (string) Str::uuid(), $actor->id, $delta, 'Correction');
    }
    $refunds = $account->ledgerEntries()->where('refund_of', $debit->id)->orderBy('sequence')->pluck('id');
    $viewer = App\Models\User::factory()->create(['tenant_id' => $owner->id]);
    try {
        app(App\Services\Billing\InvoiceCredits::class)->approve($owner->id, $invoice->id, $refunds[0], $viewer->id);
        $this->fail('Non-admin approval allowed');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        expect($e->getStatusCode())->toBe(403);
    }
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
    app(App\Services\Billing\InvoiceCredits::class)->approve($argv[2], $argv[3], $argv[4], $argv[5]);
    PHP;
    $label = 'credit-'.Str::uuid();
    $workers = [];
    try {
        DB::transaction(function () use ($owner, $invoice, $worker, $label, $actor, $refunds, &$workers) {
            Invoice::lockForUpdate()->findOrFail($invoice->id);
            foreach ([$refunds[0], $refunds[1], $refunds[0]] as $refund) {
                $process = new Process([PHP_BINARY, '-r', $worker, $label, $owner->id, $invoice->id, $refund, $actor->id], base_path());
                $process->setTimeout(30)->start();
                $workers[] = $process;
            }
            $until = microtime(true) + 15;
            do {
                usleep(50000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name', $label)->where('wait_event_type', 'Lock')->count();
            } while ($waiting !== 3 && microtime(true) < $until);
            expect($waiting)->toBe(3);
        });
        foreach ($workers as $process) {
            expect($process->wait())->toBe(0, $process->getErrorOutput());
        }
    } finally {
        foreach ($workers as $process) {
            $process->stop(1);
        }
    }

    $verify = function () use ($account, $invoice, $owner, $ledger) {
        expect(DB::table('invoice_credit_notes')->count())->toBe(2)
            ->and(DB::table('invoice_credit_notes')->sum('total'))->toBe('0.360000')
            ->and($account->refresh()->balance)->toBe('1.000000')
            ->and($ledger->reconcile($account)['status'])->toBe('balanced')
            ->and(app(App\Services\Billing\InvoiceReceipts::class)->outstanding($invoice->refresh(), $owner->id))->toBe('0.00');
    };
    $verify();
    // Round-trip the fixture's financial rows into session-only copies. No live table is rewritten.
    DB::transaction(function () use ($verify) {
        foreach (['billing_accounts', 'call_records', 'call_charges', 'billing_ledger_entries', 'billing_invoice_entries',
            'invoices', 'invoice_credit_notes', 'invoice_receipts'] as $name) {
            $snapshot = DB::selectOne("SELECT coalesce(json_agg(t), '[]'::json) AS data FROM public.{$name} t")->data;
            DB::statement("CREATE TEMP TABLE {$name} ON COMMIT DROP AS TABLE public.{$name} WITH NO DATA");
            DB::statement("INSERT INTO pg_temp.{$name} SELECT * FROM json_populate_recordset(NULL::public.{$name}, ?::json)", [$snapshot]);
        }
        $verify();
    });
})->skip(!$isolated, 'Requires the disposable PostgreSQL CI service');
