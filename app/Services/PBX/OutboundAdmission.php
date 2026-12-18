<?php

namespace App\Services\PBX;

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\Billing\BillingBudget;
use App\Services\Billing\RatingEngine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class OutboundAdmission
{
    public const POLICY = 'outbound_policy';

    public const DENIAL_ACTION_PREFIX = 'outbound.policy.denied.';

    public const DENIAL_REASONS = ['destination', 'concurrency', 'spending'];

    public function __construct(private readonly BillingBudget $budget, private readonly RatingEngine $rating) {}

    public static function credential(string $tenant): ?string
    {
        $secret = (string) config('nexvary.freeswitch.admission_secret');

        // Native installs already protect CDR delivery. Derive a separate admission
        // key only when no explicit setting exists. Never pass the root to the switch.
        if (config('nexvary.freeswitch.admission_secret') === null && self::nativeDefaults()) {
            $secret = hash_hkdf('sha256', app('encrypter')->getKey(), 32, 'nexvary/native-admission/v1');
        }

        return strlen($secret) >= 32 ? hash_hmac('sha256', 'outbound-admission:'.$tenant, $secret) : null;
    }

    private static function nativeDefaults(): bool
    {
        return !PbxMode::fusionPbx() && config('nexvary.freeswitch.manage_tenant_xml')
            && filled(config('nexvary.freeswitch.cdr_secret'))
            && str_starts_with((string) config('app.url'), 'https://');
    }

    public static function url(): ?string
    {
        $base = (string) config('nexvary.freeswitch.admission_url');
        if (config('nexvary.freeswitch.admission_url') === null && self::nativeDefaults()) {
            $base = (string) config('app.url');
        }
        if (!preg_match('~\A(?:https://[a-zA-Z0-9.-]+|http://127\.0\.0\.1)(?::[0-9]{1,5})?/?\z~', $base)) {
            return null;
        }

        return rtrim($base, '/').'/webhooks/freeswitch/outbound-admission';
    }

    /** A positive result is the remaining maximum call duration. */
    public function admit(string $tenantId, string $uuid, string $realm, string $number, string $destination, ?string $managedRealm = null, array $intent = []): int|string
    {
        return DB::transaction(function () use ($tenantId, $uuid, $realm, $number, $destination, $managedRealm, $intent) {
            $tenant = Tenant::query()->whereKey($tenantId)->where('status', 'active')->lockForUpdate()->first();
            $policy = $tenant?->settings[self::POLICY] ?? null;
            $extension = $tenant && $realm === ($managedRealm ?? $tenant->sipDomain())
                ? Extension::forTenant($tenantId)->where('number', $number)->where('enabled', true)->first()
                : null;
            if ($extension === null || $policy === null) {
                return 'unavailable';
            }

            // A UUID retry can reuse its original hold only for the same policy,
            // line funding source and switch intent. Keep caller identity out of storage.
            $binding = hash_hmac('sha256', json_encode([
                $tenantId, $uuid, $managedRealm, $extension->billing_account_id, $policy, $intent,
            ], JSON_THROW_ON_ERROR), app('encrypter')->getKey());
            $reservations = DB::table('outbound_call_reservations')->where('tenant_id', $tenantId);
            $existing = (clone $reservations)->where('call_uuid', $uuid)->first();
            if ($existing !== null) {
                $remaining = CarbonImmutable::parse($existing->expires_at)->timestamp - now()->timestamp;

                return $existing->ended_at === null && $existing->hold_released_at === null
                    && hash_equals($binding, (string) $existing->admission_binding)
                    && $existing->extension_id === $extension->id
                    && $existing->destination === $destination && $remaining > 0 ? $remaining : 'duplicate';
            }

            $digits = ltrim($destination, '+');
            $allowed = $policy['allowed_prefixes'] ?? [];
            if ($this->startsWithPrefix($digits, $policy['denied_prefixes'] ?? []) || ($allowed !== [] && !$this->startsWithPrefix($digits, $allowed))) {
                return $this->recordPolicyDenial($tenantId, $uuid, 'destination');
            }
            $limit = $policy['concurrent_limit'] ?? null;
            if ($limit !== null && (clone $reservations)->whereNull('ended_at')->count() >= $limit) {
                return $this->recordPolicyDenial($tenantId, $uuid, 'concurrency');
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
                    return $this->recordPolicyDenial($tenantId, $uuid, 'spending');
                }
            }

            // A CDR may precede a timed-out or retried admission request.
            if (DB::table('call_records')->where('tenant_id', $tenantId)->where('uuid', $uuid)->exists()) {
                return 'duplicate';
            }
            DB::table('outbound_call_reservations')->insert([
                'tenant_id' => $tenantId, 'call_uuid' => $uuid, 'extension_id' => $extension->id,
                'billing_account_id' => $account?->id, 'destination' => $destination,
                'admission_binding' => $binding,
                'reserved_amount' => $quote['amount'] ?? '0',
                'rate' => $quote === null ? null : json_encode($quote, JSON_THROW_ON_ERROR),
                'expires_at' => now()->addSeconds($seconds),
            ]);

            return $seconds;
        });
    }

    private function recordPolicyDenial(string $tenantId, string $callId, string $reason): string
    {
        // The switch may retry a policy decision. Record each reason once per tenant and call.
        $action = self::DENIAL_ACTION_PREFIX.$reason;
        $eventId = Uuid::uuid5($tenantId, $action.':'.$callId)->toString();
        $now = now();

        $recorded = DB::table('audit_logs')->insertOrIgnore([
            'id' => $eventId,
            'tenant_id' => $tenantId,
            'action' => $action,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($recorded && FraudAlertDelivery::recipient() !== null) {
            DB::table('fraud_alert_deliveries')->insert(['event_id' => $eventId, 'available_at' => $now]);
        }

        return $reason;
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
        $held = $this->budget->reserved($account);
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
