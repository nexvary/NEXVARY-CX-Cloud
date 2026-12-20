<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Tenant;
use App\Services\Billing\BillingLedger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

// Import deliberately defective history into an isolated test transaction. Never edit posted rows.
function ledgerHistory(string $defect): BillingAccount
{
    $tenant = Tenant::factory()->create();
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'History', 'type' => 'prepaid',
        'balance' => '9.800000', 'currency' => 'GBP', 'enabled' => true]);
    $call = CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+44222',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'duration_seconds' => 60, 'billable_seconds' => 60]);
    $charge = (string) Str::uuid();
    DB::table('call_charges')->insert(['id' => $charge, 'call_record_id' => $call->id, 'billing_account_id' => $account->id,
        'rate_id' => Str::uuid(), 'rate_table_id' => Str::uuid(), 'destination' => '+44222', 'prefix_matched' => '44',
        'duration_seconds' => 60, 'billable_seconds' => 60, 'rate_per_minute' => '1.20', 'amount' => '1.20',
        'currency' => 'GBP', 'rated_at' => $defect === 'legacy' ? now()->subDay() : now()]);
    $original = (string) Str::uuid();
    foreach ([
        ['opening', '10.000000', '10.000000'],
        ['call_debit', '-1.200000', $defect === 'intermediate' ? '8.700000' : '8.800000'],
        ['adjustment', '0.500000', '9.300000'],
        ['reversal', $defect === 'unequal' ? '-0.400000' : '-0.500000', $defect === 'unequal' ? '8.900000' : '8.800000'],
        ['adjustment', $defect === 'unequal' ? '0.900000' : '1.000000', '9.800000'],
    ] as $i => [$kind, $amount, $balance]) {
        if ($i === 1 && in_array($defect, ['missing', 'legacy'], true)) {
            $kind = 'adjustment';
        }
        if (!$i && $defect === 'opening') {
            $kind = 'adjustment';
        }
        DB::table('billing_ledger_entries')->insert([
            'id' => $i === 2 ? $original : Str::uuid(), 'billing_account_id' => $account->id,
            'tenant_id' => $i === 2 && $defect === 'tenant' ? Tenant::factory()->create()->id : $tenant->id,
            'currency' => $i === 3 && $defect === 'currency' ? 'USD' : 'GBP',
            'sequence' => $i + 1 + (int) ($defect === 'gap' && $i >= 3), 'created_at' => now(),
            'kind' => $kind, 'amount' => $amount, 'balance_after' => $balance,
            'call_charge_id' => $kind === 'call_debit' ? $charge : null, 'call_uuid' => $kind === 'call_debit' ? $call->uuid : null,
            'operation_id' => in_array($kind, ['adjustment', 'reversal']) ? Str::uuid() : null,
            'reverses_id' => $kind === 'reversal' && $defect !== 'orphan' ? $original : null,
        ]);
    }

    return $account;
}

it('checks every running balance even when totals agree', function (string $defect) {
    $result = app(BillingLedger::class)->reconcile(ledgerHistory($defect));
    if ($defect === 'intermediate') {
        expect($result['ledger_total'])->toBe('9.800000');
    }
    expect($result['status'])->toBe(in_array($defect, ['valid', 'legacy']) ? 'balanced' : 'mismatch')
        ->and($result['legacy_charges'])->toBe((int) ($defect === 'legacy'));
})->with(['intermediate', 'valid', 'opening', 'gap', 'tenant', 'currency', 'orphan', 'unequal', 'legacy', 'missing']);

it('rejects direct changes to posted entries', function (string $sql) {
    $account = ledgerHistory('valid');
    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'append-only');
    expect($account->ledgerEntries()->count())->toBe(5);
})->with(['UPDATE billing_ledger_entries SET amount = 0', 'DELETE FROM billing_ledger_entries', 'TRUNCATE billing_ledger_entries CASCADE']);

it('rejects a cross-account reversal even when the original has the right amount', function () {
    $source = ledgerHistory('orphan');
    $target = ledgerHistory('valid');
    $original = $source->ledgerEntries()->where('sequence', 3)->sole();
    DB::table('billing_ledger_entries')->insert(['id' => Str::uuid(), 'tenant_id' => $target->tenant_id,
        'billing_account_id' => $target->id, 'sequence' => 6, 'kind' => 'reversal', 'currency' => 'GBP',
        'amount' => '-0.500000', 'balance_after' => '9.300000', 'operation_id' => Str::uuid(),
        'reverses_id' => $original->id, 'created_at' => now()]);
    $target->update(['balance' => '9.300000']);
    expect(app(BillingLedger::class)->reconcile($target)['status'])->toBe('mismatch');
});
