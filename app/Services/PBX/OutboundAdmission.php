<?php

namespace App\Services\PBX;

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\Billing\BillingBudget;
use App\Services\Billing\RatingEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OutboundAdmission
{
    public const POLICY = 'outbound_policy';

    public function __construct(private readonly BillingBudget $budget, private readonly RatingEngine $rating) {}

    public static function credential(string $tenant): ?string
    {
        $secret = (string) config('nexvary.freeswitch.admission_secret');

        return strlen($secret) >= 32 ? hash_hmac('sha256', 'outbound-admission:'.$tenant, $secret) : null;
    }

    public static function url(): ?string
    {
        $base = (string) config('nexvary.freeswitch.admission_url');
        if (!preg_match('~\A(?:https://[a-zA-Z0-9.-]+|http://127\.0\.0\.1)(?::[0-9]{1,5})?/?\z~', $base)) {
            return null;
        }

        return rtrim($base, '/').'/webhooks/freeswitch/outbound-admission';
    }

    /** A positive result is the remaining maximum call duration. */
    public function admit(string $tenantId, string $uuid, string $realm, string $number, string $destination): int|string
    {
        return DB::transaction(function () use ($tenantId, $uuid, $realm, $number, $destination) {
            $tenant = Tenant::query()->whereKey($tenantId)->where('status', 'active')->lockForUpdate()->first();
            $policy = $tenant?->settings[self::POLICY] ?? null;
            $extension = $tenant && $realm === $tenant->sipDomain()
                ? Extension::forTenant($tenantId)->where('number', $number)->where('enabled', true)->first()
                : null;
            if ($extension === null || $policy === null) {
                return 'unavailable';
            }

            $reservations = DB::table('outbound_call_reservations')->where('tenant_id', $tenantId);
            $existing = (clone $reservations)->where('call_uuid', $uuid)->first();
            if ($existing !== null) {
                $remaining = CarbonImmutable::parse($existing->expires_at)->timestamp - now()->timestamp;

                return $existing->ended_at === null && $existing->extension_id === $extension->id
                    && $existing->destination === $destination && $remaining > 0 ? $remaining : 'duplicate';
            }

            $digits = ltrim($destination, '+');
            $allowed = $policy['allowed_prefixes'] ?? [];
            if ($this->startsWithPrefix($digits, $policy['denied_prefixes'] ?? []) || ($allowed !== [] && !$this->startsWithPrefix($digits, $allowed))) {
                return 'destination';
            }
            $limit = $policy['concurrent_limit'] ?? null;
            if ($limit !== null && (clone $reservations)->whereNull('ended_at')->count() >= $limit) {
                return 'concurrency';
            }
            $seconds = (int) $policy['maximum_seconds'];
            $account = null;
            $quote = null;
            if ($policy['reserve_spending'] ?? false) {
                $account = $extension->billing_account_id === null ? null : BillingAccount::forTenant($tenantId)
                    ->whereKey($extension->billing_account_id)->where('enabled', true)->lockForUpdate()->first();
                $table = $account?->rateTable;
                $quote = $table?->enabled && $table->currency === $account->currency
                    ? $this->rating->quote($account, $destination, $seconds) : null;
                if ($quote === null || !$this->funded($account, $quote['amount'])) {
                    return 'spending';
                }
            }

            // A CDR may precede a timed-out or retried admission request.
            if (DB::table('call_records')->where('tenant_id', $tenantId)->where('uuid', $uuid)->exists()) {
                return 'duplicate';
            }
            DB::table('outbound_call_reservations')->insert([
                'tenant_id' => $tenantId, 'call_uuid' => $uuid, 'extension_id' => $extension->id,
                'billing_account_id' => $account?->id, 'destination' => $destination,
                'reserved_amount' => $quote['amount'] ?? '0',
                'rate' => $quote === null ? null : json_encode($quote, JSON_THROW_ON_ERROR),
                'expires_at' => now()->addSeconds($seconds),
            ]);

            return $seconds;
        });
    }

    private function startsWithPrefix(string $number, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($number, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function funded(BillingAccount $account, string $amount): bool
    {
        // Keep the decimal aggregate in the database's exact representation.
        $held = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->whereNull('hold_released_at')
            ->selectRaw('CAST(COALESCE(SUM(reserved_amount), 0) AS VARCHAR) AS total')->first()->total;
        $required = bcadd((string) $held, $amount, 6);
        $available = match (true) {
            $account->type === 'prepaid' => $account->balance,
            $account->credit_limit !== null => bcadd($account->balance, $account->credit_limit, 6),
            default => null,
        };
        $spend = $this->budget->assess($account)['daily_spend'];

        return ($available === null || bccomp($available, $required, 6) >= 0)
            && ($account->daily_limit === null || bccomp(bcadd($spend, $required, 6), $account->daily_limit, 6) <= 0);
    }
}
