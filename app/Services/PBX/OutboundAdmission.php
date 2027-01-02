<?php

namespace App\Services\PBX;

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\Billing\BillingBudget;
use App\Services\Billing\BundlePreview;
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

            // Never map a real emergency number or waive a non-zero charge. This
            // isolated exercise requires an explicit zero-price route and loopback.
            $exercise = app()->environment('testing', 'ci') && ltrim($destination, '+') === '991800000000'
                && isset($policy['emergency_lab']);
            if ($exercise) {
                $profile = $policy['emergency_lab'];
                $country = $profile['country'] ?? '';
                $gateway = $intent[1] ?? null;
                if (!is_string($country) || !preg_match('/^[A-Z]{2}$/D', $country)
                    || ($profile['countries'][$country] ?? null) !== 'zero_tariff'
                    || !($policy['reserve_spending'] ?? false) || ($intent[0] ?? null) !== 'voice'
                    || !Uuid::isValid((string) $gateway) || ($profile['gateway'] ?? null) !== $gateway
                    || !Trunk::forTenant($tenantId)->whereKey($gateway)->where('enabled', true)
                        ->where('sip_host', '127.0.0.1')->exists()) {
                    return $this->recordPolicyDenial($tenantId, $uuid, 'destination');
                }
            }

            // A UUID retry can reuse its original hold only for the same policy,
            // line funding source and switch intent. Keep caller identity out of storage.
            $binding = hash_hmac('sha256', json_encode([
                $tenantId, $uuid, $managedRealm, $extension->billing_account_id, $policy, $intent,
            ], JSON_THROW_ON_ERROR), app('encrypter')->getKey());
            $identityBinding = hash_hmac('sha256', json_encode([
                $tenantId, $uuid, $managedRealm, $extension->billing_account_id, $policy, array_slice($intent, 3),
            ], JSON_THROW_ON_ERROR), app('encrypter')->getKey());
            $reservations = DB::table('outbound_call_reservations')->where('tenant_id', $tenantId);
            $existing = (clone $reservations)->where('call_uuid', $uuid)->lockForUpdate()->first();
            if ($existing !== null) {
                $remaining = CarbonImmutable::parse($existing->expires_at)->timestamp - now()->timestamp;
                if ($existing->ended_at !== null || $existing->hold_released_at !== null
                    || $existing->extension_id !== $extension->id || $existing->destination !== $destination
                    || $remaining <= 0) {
                    return 'duplicate';
                }
                if (hash_equals($binding, (string) $existing->admission_binding)) {
                    return $remaining;
                }
                if ($existing->admission_identity === null
                    || !hash_equals($identityBinding, (string) $existing->admission_identity)) {
                    return 'duplicate';
                }

                return $this->admitGatewayTransfer($tenantId, $uuid, $destination, $extension, $intent,
                    $existing, $binding, $identityBinding, $policy);
            }

            $digits = ltrim($destination, '+');
            $allowed = $policy['allowed_prefixes'] ?? [];
            if ($this->startsWithPrefix($digits, $policy['denied_prefixes'] ?? []) || ($allowed !== [] && !$this->startsWithPrefix($digits, $allowed))) {
                return $this->recordPolicyDenial($tenantId, $uuid, 'destination');
            }
            $limit = $policy['concurrent_limit'] ?? null;
            if ($limit !== null && (clone $reservations)->whereNull('ended_at')->whereNull('hold_released_at')->count() >= $limit) {
                return $this->recordPolicyDenial($tenantId, $uuid, 'concurrency');
            }
            $seconds = (int) $policy['maximum_seconds'];
            $account = null;
            $quote = null;
            if ($extension->daily_spending_limit !== null && !($policy['reserve_spending'] ?? false)) {
                return $this->recordPolicyDenial($tenantId, $uuid, 'spending');
            }
            if ($policy['reserve_spending'] ?? false) {
                $account = $extension->billing_account_id === null ? null : BillingAccount::forTenant($tenantId)
                    ->whereKey($extension->billing_account_id)->where('enabled', true)->lockForUpdate()->first();
                $table = $account?->rateTable;
                $quote = null;
                if ($table?->enabled && $table->currency === $account->currency) {
                    if (($intent[0] ?? null) === 'managed') {
                        $quote = $this->managedQuote($account, $extension, $destination, $seconds, $intent[1] ?? []);
                    } else {
                        $rate = $this->rating->quote($account, $destination, $seconds, extensionId: $extension->id,
                            gatewayId: ($intent[0] ?? null) === 'voice' ? ($intent[1] ?? null) : null);
                        if ($rate && app()->environment('testing', 'local', 'ci') && $account->type === 'prepaid'
                            && (config('nexvary.bundle_lab') === $tenantId.'/'.$account->id
                                || (app()->environment('ci') && config('nexvary.bundle_lab') === 'synthetic-loopback'
                                    && $tenant->slug === 'ci-tenant-a' && preg_match('/^Synthetic admission [0-9a-f]{12}$/D', $account->name)))
                            && ($intent[0] ?? null) === 'voice' && !isset($rate['gateway_window_id'])
                            && bccomp($rate['connection_fee'], '0', 6) === 0) {
                            $included = app(BundlePreview::class)->availableFor($account, ltrim($destination, '+'), $seconds);
                            if ($included > 0) {
                                $rate['included_seconds'] = $included;
                                $rate['fit_balance'] = true;
                            }
                        }
                        $quote = $rate ? $this->rating->fundedQuote($account, $extension, $rate, $seconds) : null;
                    }
                }
                if ($exercise && (!$quote || $quote['prefix'] !== $digits || isset($quote['included_seconds'])
                    || bccomp($quote['rate_per_minute'], '0', 6) !== 0 || bccomp($quote['connection_fee'], '0', 6) !== 0)) {
                    return $this->recordPolicyDenial($tenantId, $uuid, 'spending');
                }
                if ($quote === null || !$this->budget->funded($account, $quote['amount'], $extension)) {
                    return $this->recordPolicyDenial($tenantId, $uuid, 'spending');
                }
                $seconds = $quote['maximum_seconds'];
            }

            // A CDR may precede a timed-out or retried admission request.
            if (DB::table('call_records')->where('tenant_id', $tenantId)->where('uuid', $uuid)->exists()) {
                return 'duplicate';
            }
            if (isset($quote['included_seconds'])) {
                $bundle = app(BundlePreview::class)->reserve($tenantId, $account->id, $uuid, ltrim($destination, '+'), $seconds);
                $terms = json_decode($bundle->rate, true, flags: JSON_THROW_ON_ERROR);
                if ($bundle->held_seconds !== $quote['included_seconds'] || $terms['id'] !== $quote['id']
                    || ($terms['rate_version_id'] ?? null) !== ($quote['rate_version_id'] ?? null)) {
                    throw new \DomainException('Bundle allocation changed during admission.');
                }
            }
            if ($quote !== null && ($intent[0] ?? null) === 'voice' && isset($intent[1])) {
                $quote['gateway_id'] = $intent[1];
                if (Uuid::isValid((string) ($intent[2] ?? ''))) {
                    $quote['admission_routes'] = [$intent[2] => [
                        'gateway_id' => $intent[1], 'quote' => $quote,
                    ]];
                }
            }
            DB::table('outbound_call_reservations')->insert([
                'tenant_id' => $tenantId, 'call_uuid' => $uuid, 'extension_id' => $extension->id,
                'billing_account_id' => $account?->id, 'destination' => $destination,
                'admission_binding' => $binding, 'admission_identity' => $identityBinding,
                'reserved_amount' => $quote['amount'] ?? '0',
                'rate' => $quote === null ? null : json_encode($quote, JSON_THROW_ON_ERROR),
                'reserved_at' => now(),
                'expires_at' => now()->addSeconds($seconds),
            ]);

            return $seconds;
        });
    }

    /** Re-authorize another trusted gateway for the same live call and extend its hold atomically. */
    private function admitGatewayTransfer(string $tenantId, string $uuid, string $destination, Extension $extension,
        array $intent, object $existing, string $binding, string $identityBinding, array $policy): int|string
    {
        $gateway = $intent[1] ?? null;
        $routeId = $intent[2] ?? null;
        if (($intent[0] ?? null) !== 'voice' || !Uuid::isValid((string) $gateway) || !Uuid::isValid((string) $routeId)
            || $extension->billing_account_id === null || $existing->billing_account_id !== $extension->billing_account_id
            || $existing->rate === null) {
            return 'duplicate';
        }
        $account = BillingAccount::forTenant($tenantId)->whereKey($extension->billing_account_id)
            ->where('enabled', true)->lockForUpdate()->first();
        if (!$account) {
            return 'spending';
        }
        $snapshot = json_decode((string) $existing->rate, true, flags: JSON_THROW_ON_ERROR);
        if (isset($snapshot['included_seconds'])) {
            return 'duplicate';
        }
        $routes = $snapshot['admission_routes'] ?? null;
        if (!is_array($routes)) {
            return 'duplicate';
        }
        if (isset($routes[$routeId])) {
            if (($routes[$routeId]['gateway_id'] ?? null) !== $gateway) {
                return 'duplicate';
            }
            $quote = $routes[$routeId]['quote'];
        } else {
            $seconds = (int) ($policy['maximum_seconds'] ?? 0);
            $rate = $this->rating->quote($account, $destination, $seconds, extensionId: $extension->id, gatewayId: $gateway);
            $quote = $rate ? $this->rating->fundedQuote($account, $extension, $rate, $seconds) : null;
            if ($quote === null) {
                return 'spending';
            }
            $quote['gateway_id'] = $gateway;
            $routes[$routeId] = ['gateway_id' => $gateway, 'quote' => $quote];
        }
        $routeOptions = [];
        $reserved = '0.000000';
        $allowedSeconds = 86400;
        foreach ($routes as $route) {
            $routeGateway = $route['gateway_id'] ?? null;
            $routeQuote = $route['quote'] ?? null;
            if (!Uuid::isValid((string) $routeGateway) || !is_array($routeQuote)
                || (isset($routeOptions[$routeGateway]) && $routeOptions[$routeGateway] !== $routeQuote)) {
                return 'duplicate';
            }
            $routeOptions[$routeGateway] = $routeQuote;
            $reserved = bcadd($reserved, (string) ($routeQuote['amount'] ?? '0'), 6);
            $allowedSeconds = min($allowedSeconds, (int) ($routeQuote['maximum_seconds'] ?? 0));
        }
        if ($allowedSeconds < 1 || !$this->budget->funded($account, $reserved, $extension, $uuid)) {
            return 'spending';
        }
        $snapshot['admission_routes'] = $routes;
        $snapshot['route_options'] = $routeOptions;
        DB::table('outbound_call_reservations')->where('tenant_id', $tenantId)->where('call_uuid', $uuid)
            ->update(['admission_binding' => $binding, 'admission_identity' => $identityBinding,
                'reserved_amount' => $reserved, 'rate' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'expires_at' => now()->addSeconds($allowedSeconds)]);

        return $allowedSeconds;
    }

    /** Pre-answer failover uses one hold covering any of the authorized routes. */
    private function managedQuote(BillingAccount $account, Extension $line, string $destination, int $cap, array $targets): ?array
    {
        if (!$targets || count($targets) > 8) {
            return null;
        }
        $options = [];
        foreach (array_keys($targets) as $id) {
            if (!Uuid::isValid((string) $id)) {
                return null;
            }
            $rate = $this->rating->quote($account, $destination, $cap, extensionId: $line->id, gatewayId: $id);
            $option = $rate ? $this->rating->fundedQuote($account, $line, $rate, $cap) : null;
            if (!$option) {
                return null;
            }
            $option['gateway_id'] = $id;
            $options[$id] = $option;
        }
        // Keep existing non-windowed routes compatible with legacy CDRs.
        if (!array_column($options, 'gateway_window_id')) {
            return ['admitted_gateways' => array_keys($options)] + reset($options);
        }
        $duration = min(array_column($options, 'maximum_seconds'));
        $maximum = null;
        foreach ($options as $id => $rate) {
            unset($rate['maximum_seconds']);
            $option = $this->rating->fundedQuote($account, $line, $rate, $duration);
            if (!$option) {
                return null;
            }
            $options[$id] = $option;
            if ($maximum === null || bccomp($option['amount'], $maximum['amount'], 6) > 0) {
                $maximum = $option;
            }
        }
        return ['route_options' => $options] + $maximum;
    }

    /** Trusted server routing only. Bind pre-authorized legs before any CDR, parents first. */
    public function bindSerialPath(string $tenantId, string $accountId, array $legs): void
    {
        if (count($legs) < 2 || count($legs) > 32) {
            throw new \InvalidArgumentException('Invalid path size.');
        }
        DB::transaction(function () use ($tenantId, $accountId, $legs) {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            BillingAccount::forTenant($tenantId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
            $path = [];
            foreach ($legs as $uuid => $leg) {
                $parent = $leg['parent'] ?? null;
                $kind = $leg['kind'] ?? null;
                if (!Uuid::isValid((string) $uuid) || strtolower($uuid) !== $uuid
                    || (!$path ? ($parent !== null || $kind !== 'bridge') :
                        (!isset($path[$parent]) || $path[$parent]['kind'] === 'consult'
                            || !in_array($kind, ['transfer', 'forward', 'consult'], true)))) {
                    throw new \InvalidArgumentException('Invalid switch path.');
                }
                $path[$uuid] = ['parent' => $parent, 'kind' => $kind];
            }
            $query = DB::table('outbound_call_reservations')->where('tenant_id', $tenantId)
                ->where('billing_account_id', $accountId)->whereIn('call_uuid', array_keys($path));
            $holds = (clone $query)->lockForUpdate()->get();
            if ($holds->count() !== count($path) || $holds->pluck('extension_id')->unique()->count() !== 1
                || DB::table('call_records')->where('tenant_id', $tenantId)->whereIn('uuid', array_keys($path))->exists()) {
                throw new \DomainException('Incomplete or finalized switch path.');
            }
            foreach ($holds as $hold) {
                $rate = json_decode((string) $hold->rate, true, flags: JSON_THROW_ON_ERROR);
                if ($hold->ended_at || $hold->hold_released_at || isset($rate['bridge_wait']) || isset($rate['route_options']) || !isset($rate['gateway_id'])
                    || (isset($rate['serial_path']) && $rate['serial_path'] !== $path)) {
                    throw new \DomainException('Cannot relink this reservation.');
                }
                $rate['serial_path'] = $path;
                (clone $query)->where('call_uuid', $hold->call_uuid)->update(['rate' => json_encode($rate, JSON_THROW_ON_ERROR)]);
            }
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
}
