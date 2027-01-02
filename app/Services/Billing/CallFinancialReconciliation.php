<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\CallRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Immutable, idempotent record of the independent supplier and retail comparison. */
final class CallFinancialReconciliation
{
    public function persist(BillingAccount $account, string $rootUuid, array $events, array $review,
        ?SupplierTariffs $tariffs): void
    {
        $root = CallRecord::forTenant($account->tenant_id)->where('billing_account_id', $account->id)
            ->where('uuid', $rootUuid)->firstOrFail();
        $rootRecordId = $root->id;
        $tariffHash = $tariffs?->fingerprint();
        $eventsById = [];
        foreach ($events as $event) {
            $eventsById[$event['id']] = $event;
        }
        ksort($eventsById);
        $sourceHash = hash('sha256', json_encode([
            'root' => $rootUuid, 'events' => $eventsById, 'review' => $review, 'tariff' => $tariffHash,
        ], JSON_THROW_ON_ERROR));
        $rows = [];
        $supplierSeconds = 0;
        foreach ($review['legs'] as $uuid => $line) {
            $event = $eventsById[$uuid] ?? throw new RuntimeException('Reconciliation leg is missing its switch evidence.');
            $call = CallRecord::forTenant($account->tenant_id)->where('uuid', $uuid)->firstOrFail();
            if ($uuid !== $rootUuid) {
                // Supplier legs with an explicit root (the multi-route path) are
                // preferred. Older single-reservation bridge trees do not carry
                // that column, so accept them only when the switch reconciler has
                // already persisted the same-account, tenant-scoped serial path.
                $rootHold = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
                    ->where('call_uuid', $rootUuid)->where('billing_account_id', $account->id)->first();
                $rootRate = $rootHold?->rate ? json_decode($rootHold->rate, true, flags: JSON_THROW_ON_ERROR) : [];
                $path = $rootRate['serial_path'] ?? null;
                $childHold = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
                    ->where('call_uuid', $uuid)->where('billing_account_id', $account->id)->first();
                $childRate = $childHold?->rate ? json_decode($childHold->rate, true, flags: JSON_THROW_ON_ERROR) : [];
                $sameValidatedPath = is_array($path) && isset($path[$rootUuid], $path[$uuid])
                    && ($childRate['serial_path'] ?? null) === $path
                    && $rootHold?->destination === $call->destination_number
                    && $childHold?->destination === $call->destination_number
                    && $rootHold?->extension_id === $childHold?->extension_id
                    && $rootHold?->extension_id === $call->extension_id
                    && $call->billing_account_id === $account->id;
                if ($call->supplier_root_call_uuid !== $rootUuid && ! $sameValidatedPath) {
                    throw new RuntimeException('Supplier CDR leg is not bound to the billed root call.');
                }
            }
            $buy = $line['buy'];
            $sell = $line['sell'];
            $supplierSeconds += (int) $event['media_seconds'];
            $rows[] = [
                'id' => (string) Str::uuid(), 'tenant_id' => $account->tenant_id,
                'billing_account_id' => $account->id, 'root_call_record_id' => $rootRecordId,
                'call_record_id' => $call->id, 'root_call_uuid' => $rootUuid, 'call_uuid' => $uuid,
                'record_type' => 'leg', 'gateway_id' => $event['gateway'],
                'supplier_seconds' => (int) $event['media_seconds'], 'customer_seconds' => (int) $line['seconds'],
                'wholesale' => $buy, 'retail' => $sell,
                'gross' => $buy === null ? null : bcsub($sell, $buy, 6), 'currency' => $account->currency,
                'supplier_status' => $review['supplier_status'], 'tariff_hash' => $tariffHash,
                'source_hash' => $sourceHash, 'created_at' => now(),
            ];
        }
        $totals = $review['totals'];
        $rows[] = [
            'id' => (string) Str::uuid(), 'tenant_id' => $account->tenant_id,
            'billing_account_id' => $account->id, 'root_call_record_id' => $rootRecordId,
            'call_record_id' => $rootRecordId, 'root_call_uuid' => $rootUuid, 'call_uuid' => $rootUuid,
            'record_type' => 'path', 'gateway_id' => null, 'supplier_seconds' => $supplierSeconds,
            'customer_seconds' => array_sum(array_column($review['legs'], 'seconds')),
            'wholesale' => $totals['wholesale'], 'retail' => $totals['retail'], 'gross' => $totals['gross'],
            'currency' => $account->currency, 'supplier_status' => $review['supplier_status'],
            'tariff_hash' => $tariffHash, 'source_hash' => $sourceHash, 'created_at' => now(),
        ];

        foreach ($rows as $row) {
            $inserted = DB::table('call_financial_reconciliations')->insertOrIgnore($row);
            $saved = DB::table('call_financial_reconciliations')->where('tenant_id', $account->tenant_id)
                ->where('billing_account_id', $account->id)->where('root_call_uuid', $rootUuid)
                ->where('record_type', $row['record_type'])->where('call_uuid', $row['call_uuid'])->first();
            if (!$saved || ($inserted === 0 && ($saved->source_hash !== $sourceHash
                || $saved->call_record_id !== $row['call_record_id'] || $saved->gateway_id !== $row['gateway_id']
                || (int) $saved->supplier_seconds !== (int) $row['supplier_seconds']
                || (int) $saved->customer_seconds !== (int) $row['customer_seconds']
                || $saved->wholesale !== $row['wholesale'] || $saved->retail !== $row['retail']
                || $saved->gross !== $row['gross'] || $saved->currency !== $row['currency']))) {
                throw new RuntimeException('Conflicting duplicate call financial reconciliation.');
            }
        }
    }
}
