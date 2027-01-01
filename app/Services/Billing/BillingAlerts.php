<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BillingAlerts
{
    public function forAccount(BillingAccount $account): Builder
    {
        return DB::table('billing_alerts')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id);
    }

    // Called with the billing account locked. Never contact an external transport.
    public function evaluate(BillingAccount $account): void
    {
        $now = now();
        $active = $account->enabled && $account->currency === $account->alert_currency;
        foreach (['low' => 'low_threshold', 'spike' => 'hourly_threshold'] as $kind => $field) {
            $alerts = $this->forAccount($account)->where('kind', $kind);
            $threshold = $active ? $account->{$field} : null;
            $open = (clone $alerts)->whereNull('resolved_at')->first();
            if ($open && ($threshold === null || $open->currency !== $account->currency
                || bccomp($threshold, $open->threshold, 6) !== 0)) {
                (clone $alerts)->where('id', $open->id)->update(['resolved_at' => $now]);
                if ($kind === 'low') {
                    app(\App\Services\Notifications\DeviceOutbox::class)->closeLowBalance($account->tenant_id, $open->id);
                }
                $open = null;
            }
            if ($threshold === null) {
                continue;
            }
            $observed = $kind === 'low' ? $account->balance : $account->ledgerEntries()
                ->where('tenant_id', $account->tenant_id)->where('kind', 'call_debit')
                ->where('currency', $account->currency)->where('amount', '<', 0)
                ->where('created_at', '>', $now->copy()->subHour())->where('created_at', '<=', $now)
                ->selectRaw('CAST(COALESCE(SUM(ABS(amount)), 0) AS VARCHAR) AS total')->first()->total;
            $triggered = $kind === 'low' ? bccomp($observed, $threshold, 6) <= 0 : bccomp($observed, $threshold, 6) >= 0;
            if ($open && !$triggered) {
                $alerts->where('id', $open->id)->update(['resolved_at' => $now]);
                if ($kind === 'low') {
                    app(\App\Services\Notifications\DeviceOutbox::class)->closeLowBalance($account->tenant_id, $open->id);
                }
            }
            if ($kind === 'low' && $open && !$triggered && config('notify.enabled')) {
                app(\App\Services\Notifications\DeviceOutbox::class)->publish($account->tenant_id, null, 'balance_restored', $open->id);
            }
            if ($kind === 'low' && $open && $triggered && config('notify.enabled') && bccomp($account->balance, '0', 6) <= 0) {
                app(\App\Services\Notifications\DeviceOutbox::class)->publish($account->tenant_id, null, 'balance_exhausted', $open->id);
            }
            if ($open || !$triggered) {
                continue;
            }
            if ($kind === 'spike' && $alerts->where('currency', $account->currency)
                ->where('created_at', '>', $now->copy()->subHours(2))->exists()) {
                continue;
            }
            $event = (string) Str::uuid();
            DB::table('billing_alerts')->insert([
                'id' => $event, 'tenant_id' => $account->tenant_id,
                'billing_account_id' => $account->id, 'currency' => $account->currency,
                'kind' => $kind, 'threshold' => $threshold, 'observed' => $observed, 'created_at' => $now,
            ]);
            if ($kind === 'low') {
                app(\App\Services\Notifications\DeviceOutbox::class)->publish($account->tenant_id, null, 'low_balance', $event);
                if (config('notify.enabled') && bccomp($account->balance, '0', 6) <= 0) {
                    app(\App\Services\Notifications\DeviceOutbox::class)->publish($account->tenant_id, null, 'balance_exhausted', $event);
                }
            }
        }
    }
}
