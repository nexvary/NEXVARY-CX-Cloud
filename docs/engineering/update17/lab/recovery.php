<?php

use App\Models\{BillingAccount, CallRecord, Extension, Tenant, User};
use App\Services\Billing\{BillingLedger, InvoiceDrafts};
use App\Services\PBX\RecordingVault;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli' || !is_file('/.dockerenv') || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_DATABASE') !== ($argv[1] === 'seed' ? 'nexvary_cx_test' : 'restored_test')) {
    exit(2);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$ledger = app(BillingLedger::class);
$vault = app(RecordingVault::class);
$path = '/tmp/capture.wav';
$wave = 'RIFF'.pack('V', 32036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 2, 8000, 32000, 4, 16)
    .'data'.pack('V', 32000).str_repeat(pack('vv', 500, 350), 8000);
if ($argv[1] === 'seed') {
    $tenant = Tenant::factory()->create(['timezone' => 'UTC']);
    $actor = User::factory()->create(['tenant_id' => $tenant->id]);
    $line = Extension::factory()->create(['tenant_id' => $tenant->id]);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'type' => 'postpaid', 'currency' => 'USD',
        'enabled' => true, 'name' => 'Recovery', 'monthly_limit' => '15.77']);
    $ledger->postAdjustment($account, Str::uuid(), $actor->id, '2.01', 'Lab');
    $ledger->reverseAdjustment($account, $account->ledgerEntries()->where('kind', 'adjustment')->sole()->id, Str::uuid(), $actor->id, 'Lab reversal');
    $call = CallRecord::create(['tenant_id' => $tenant->id, 'uuid' => Str::uuid(), 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '101', 'destination_number' => '12025550123',
        'started_at' => now()->subSecond(), 'ended_at' => now(), 'duration_seconds' => 1, 'billable_seconds' => 1, 'recording_path' => $path]);
    DB::table('outbound_call_reservations')->insert(['tenant_id' => $tenant->id, 'billing_account_id' => $account->id,
        'extension_id' => $line->id, 'call_uuid' => Str::uuid(), 'destination' => '12025550124',
        'reserved_amount' => '0.25', 'expires_at' => now()->addMinute()]);
    DB::table('billing_ledger_entries')->insert(['id' => Str::uuid(), 'tenant_id' => $tenant->id,
        'billing_account_id' => $account->id, 'sequence' => 4, 'kind' => 'call_debit',
        'currency' => 'USD', 'amount' => '-1', 'balance_after' => '-1', 'created_at' => now()]);
    $account->forceFill(['balance' => '-1'])->save();
    app(InvoiceDrafts::class)->create($tenant->id, ['account_id' => $account->id,
        'period_from' => now()->subDay()->toDateString(), 'period_to' => now()->toDateString()]);
    file_put_contents($path, $wave);
    $vault->seal($call, $path);
    $call->forceFill(['recording_sealed_at' => now()])->save();
}
$rows = [];
foreach (['billing_accounts', 'billing_ledger_entries', 'invoices', 'billing_invoice_entries', 'outbound_call_reservations', 'call_records'] as $table) {
    $rows[$table] = DB::table($table)->orderBy($table === 'billing_ledger_entries' ? 'sequence' : DB::raw('1'))->get()->all();
}
$fingerprint = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR).hash_file('sha256', $path));
if ($argv[1] === 'seed') {
    file_put_contents('/tmp/receipt', $fingerprint);
} else {
    echo json_encode([array_map("count", $rows), $fingerprint === file_get_contents("/tmp/receipt")]).PHP_EOL;
    if ($fingerprint !== file_get_contents('/tmp/receipt') || array_values(array_map('count', $rows)) !== [1, 4, 1, 1, 1, 1]
        || $rows['billing_ledger_entries'][2]->reverses_id !== $rows['billing_ledger_entries'][1]->id
        || file_get_contents($vault->playback(CallRecord::forTenant($rows['call_records'][0]->tenant_id)->sole(), $path)) !== $wave) {
        throw new RuntimeException('Recovery discrepancy');
    }
    echo "PASS 6 populated tables, linked reversal, archived ciphertext, original key and stereo playback\n";
}
