<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\Extension;
use App\Models\RateTable;
use App\Services\PBX\SwitchBridgeTree;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Telecom call rating engine.
 * Rates completed calls against configured rate tables.
 * Computes charges from answered time and marks each successfully posted call.
 */
class RatingEngine
{
    public function __construct(
        private readonly CurrencyService $currency,
        private readonly BillingLedger $ledger = new BillingLedger,
        private readonly BridgeReconciliation $bridges = new BridgeReconciliation,
        private readonly CallFinancialReconciliation $financial = new CallFinancialReconciliation,
    ) {}

    /**
     * Rate a single finalized call record against an account's rate table.
     * Returns a charge record (not persisted — caller decides).
     */
    public function rateCall(CallRecord $call, BillingAccount $account): array
    {
        return $this->priceRecord($call, $account, false);
    }

    private function priceRecord(CallRecord $call, BillingAccount $account, bool $allocated, ?array &$binding = null): array
    {
        if (! $call->billable || $account->tenant_id === null || $call->tenant_id !== $account->tenant_id) {
            return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency];
        }

        if ($call->billable_seconds < 1) {
            return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency, 'reason' => 'zero_duration'];
        }

        // Only settlePath may allocate a linked leg. Keep single-call previews from quoting its full duration.
        $hold = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('call_uuid', $call->uuid)->where('billing_account_id', $account->id)->value('rate');
        $snapshot = $hold === null ? null : json_decode($hold, true, flags: JSON_THROW_ON_ERROR);
        $binding = $snapshot;
        if (isset($snapshot['bridge_wait'])) {
            return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency, 'reason' => 'bridge_wait'];
        }
        if (! $allocated && isset($snapshot['serial_path'])) {
            return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency, 'reason' => 'serial_path'];
        }
        if (isset($snapshot['route_options'])) {
            $snapshot = $snapshot['route_options'][$call->trunk_id] ?? null;
            if (! $snapshot) {
                return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency, 'reason' => 'gateway_mismatch'];
            }
        }
        if (isset($snapshot['gateway_window_id']) && $snapshot['gateway_id'] !== $call->trunk_id) {
            // A differently routed call must be reconciled, not silently billed at the original price.
            return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency, 'reason' => 'gateway_mismatch'];
        }
        $quote = $snapshot === null ? $this->quote($account, $call->destination_number, $call->billable_seconds, $call->started_at, $call->extension_id, $call->trunk_id)
            : $snapshot;
        if ($quote === null) {
            return ['billable' => false, 'amount' => '0.000000', 'currency' => $account->currency, 'reason' => 'no_matching_rate'];
        }
        $actual = min($call->billable_seconds, (int) ($quote['maximum_seconds'] ?? $call->billable_seconds));
        $quote = isset($quote['included_seconds'])
            ? $this->price($quote, $actual)
            : $this->reconcileSingleLeg($call, $account->currency, $quote, $actual);

        return [
            'billable' => true,
            'call_record_id' => $call->id,
            'billing_account_id' => $account->id,
            'rate_table_id' => $quote['rate_table_id'],
            'rate_id' => $quote['id'],
            'rate_version_id' => $quote['rate_version_id'] ?? null,
            'minimum_duration' => $quote['minimum_duration'],
            'billing_increment' => $quote['billing_increment'],
            'destination' => $call->destination_number,
            'prefix_matched' => $quote['prefix'],
            'duration_seconds' => $call->duration_seconds,
            'billable_seconds' => $quote['billable_seconds'],
            'rate_per_minute' => $quote['rate_per_minute'],
            'connection_fee' => $quote['connection_fee'],
            'amount' => $quote['amount'],
            'currency' => $account->currency,
            'rated_at' => now()->toDateTimeString(),
        ];
    }

    /** Run the pure bridge comparison before the caller's existing transactional posting step. */
    private function reconcileSingleLeg(CallRecord $call, string $currency, array $rate, int $actualSeconds): array
    {
        // Do not manufacture leg identifiers or times for incomplete historical records.
        if (! Str::isUuid((string) $call->uuid) || ! Str::isUuid((string) $call->trunk_id) || ! Str::isUuid((string) $rate['id'])
            || ! Str::isUuid((string) $call->id) || $call->id === $call->uuid || ! $call->ended_at || ! $call->started_at
            || $actualSeconds > 86400 || $call->ended_at->timestamp - $call->started_at->timestamp > 86400
            || $call->ended_at->timestamp - $call->started_at->timestamp < $actualSeconds) {
            return $this->price($rate, $actualSeconds);
        }
        $original = $call->id;
        $snapshot = $rate['rate_version_id'] ?? $rate['id'];
        $gateway = $call->trunk_id;
        $end = $call->ended_at->timestamp;
        $start = $call->started_at->timestamp;
        $answer = $end - $actualSeconds;
        $terms = [
            'minute' => (string) $rate['rate_per_minute'],
            'setup' => (string) $rate['connection_fee'],
            'minimum' => (int) $rate['minimum_duration'],
            'increment' => (int) $rate['billing_increment'],
            'rounding' => $rate['rounding'] ?? 'elapsed',
        ];
        $events = [[
            'original' => $original, 'id' => $call->uuid, 'parent' => $original,
            'gateway' => $gateway, 'snapshot' => $snapshot, 'kind' => 'bridge',
            'start' => $start, 'answer' => $answer, 'bridge' => $answer,
            'end' => $end, 'media_seconds' => $actualSeconds,
        ]];
        $compared = $this->bridges->compare($original, $currency, $events, [$snapshot => [
            'currency' => $currency, 'gateway' => $gateway, 'sell' => $terms,
        ]]);
        $rate['billable_seconds'] = CallPricing::seconds($actualSeconds, $terms['increment'], $terms['minimum'], $terms['rounding']);
        $rate['amount'] = $compared['legs'][$call->uuid]['sell'];

        return $rate;
    }

    /** Retail estimate only. Admission still checks funding and reserves separately. */
    public function firstMinute(Extension $line, string $destination): ?string
    {
        return $this->retailReview($line, $destination)['estimate'] ?? null;
    }

    /** @return array{estimate:string,minimumSeconds:int,incrementSeconds:int,tariffReview:string,holdEstimate?:string,affordableSeconds?:int}|array{error:string}|null */
    public function retailReview(Extension $line, string $destination, ?int $holdSeconds = null, ?string $gatewayId = null): ?array
    {
        if (! $line->billing_account_id || ! $line->tenant_id) {
            return null;
        }
        $account = BillingAccount::forTenant($line->tenant_id)->where('enabled', true)
            ->with('rateTable')->find($line->billing_account_id);
        if (! $account?->rateTable?->enabled || $account->rateTable->currency !== $account->currency) {
            return null;
        }
        $rate = $this->quote($account, $destination, 60, extensionId: $line->id, gatewayId: $gatewayId);

        if ($rate === null) {
            return null;
        }

        $hold = [];
        if ($holdSeconds !== null) {
            if ($holdSeconds < 1) {
                return ['error' => 'tariff_unavailable'];
            }
            $review = $this->fundedQuote($account, $line, $rate, $holdSeconds);
            if ($review === null) {
                return ['error' => 'spending_unavailable'];
            }
            $holdSeconds = $review['maximum_seconds'];
            $hold['affordableSeconds'] = $holdSeconds;
            $amount = $review['amount'];
            $hold['holdEstimate'] = $amount.' '.$account->currency;
        }

        // A different account or tariff can yield the same first-minute total.
        // Bind repeat reviews without sending account or rate identifiers to the handset.
        $terms = [$holdSeconds, $line->tenant_id, $line->id, $account->id, $account->currency, $destination,
            $rate['id'], $rate['rate_version_id'] ?? null, $rate['rate_per_minute'], $rate['connection_fee'],
            $rate['minimum_duration'], $rate['billing_increment']];

        if (isset($rate['gateway_window_id'])) {
            $terms[] = [$rate['gateway_window_id'], $gatewayId];
        }

        return $hold + [
            'estimate' => $rate['amount'].' '.$account->currency,
            'minimumSeconds' => (int) $rate['minimum_duration'],
            'incrementSeconds' => (int) $rate['billing_increment'],
            'tariffReview' => hash_hmac('sha256', json_encode($terms, JSON_THROW_ON_ERROR), app('encrypter')->getKey()),
        ];
    }

    /** Diagnostic only. Never grants a call or changes a reservation. */
    public function affordableSeconds(Extension $line, string $destination, int $cap, ?string $gatewayId = null): ?int
    {
        if (! $line->enabled || ! $line->tenant_id || ! $line->billing_account_id || $cap < 1 || $cap > 86400) {
            return null;
        }

        return DB::transaction(function () use ($line, $destination, $cap, $gatewayId) {
            $account = BillingAccount::forTenant($line->tenant_id)->where('enabled', true)
                ->lockForUpdate()->find($line->billing_account_id);
            if (! $account?->rateTable?->enabled || $account->rateTable->currency !== $account->currency) {
                return null;
            }
            $rate = $this->quote($account, $destination, 1, extensionId: $line->id, gatewayId: $gatewayId);
            if (! $rate || bccomp($rate['rate_per_minute'], '0', 6) < 0 || bccomp($rate['connection_fee'], '0', 6) < 0) {
                return null;
            }

            return $this->fundedQuote($account, $line, ['fit_balance' => true] + $rate, $cap)['maximum_seconds'] ?? 0;
        }, 3);
    }

    /** Admission calls this under the account lock. Previews remain nonbinding. */
    public function fundedQuote(BillingAccount $account, Extension $line, array $rate, int $cap): ?array
    {
        if ($cap < 1 || bccomp($rate['rate_per_minute'], '0', 6) < 0 || bccomp($rate['connection_fee'], '0', 6) < 0) {
            return null;
        }
        $budget = app(BillingBudget::class);
        $full = $this->price(['maximum_seconds' => $cap] + $rate, $cap);
        if ($budget->funded($account, $full['amount'], $line)) {
            return $full;
        }
        if (! ($rate['fit_balance'] ?? false)) {
            return null;
        }
        $low = 0;
        $high = $cap - 1;
        while ($low < $high) {
            $seconds = intdiv($low + $high + 1, 2);
            if ($budget->funded($account, $this->price($rate, $seconds)['amount'], $line)) {
                $low = $seconds;
            } else {
                $high = $seconds - 1;
            }
        }

        return $low === 0 ? null : $this->price(['maximum_seconds' => $low] + $rate, $low);
    }

    public function quote(BillingAccount $account, string $destination, int $seconds, ?DateTimeInterface $startedAt = null, ?string $extensionId = null, ?string $gatewayId = null): ?array
    {
        if ($seconds < 1) {
            return null;
        }
        $table = $account->rateTable;
        if (! $table?->enabled || $table->currency !== $account->currency) {
            throw new RuntimeException("No enabled rate table in the account currency for {$account->id}");
        }
        $at = $startedAt ? CarbonImmutable::instance($startedAt)->utc() : CarbonImmutable::now('UTC');
        if ($extensionId && $account->tenant_id && $account->id) {
            $override = DB::table('extension_tariff_events')->where('tenant_id', $account->tenant_id)
                ->where('billing_account_id', $account->id)->where('extension_id', $extensionId)
                ->where('effective_at', '<=', $at)->latest('effective_at')->value('rate_table_id');
            if ($override !== null) {
                $table = RateTable::where('enabled', true)->where('currency', $account->currency)->find($override);
                if (! $table) {
                    return null;
                }
            }
        }
        $binding = [];
        if ($account->tenant_id && $account->id) {
            $windows = DB::table('gateway_retail_windows')->where('tenant_id', $account->tenant_id)
                ->where('billing_account_id', $account->id)->where('source_table_id', $table->id)
                ->where('starts_at', '<=', $at)->where('ends_at', '>', $at);
            if (! $gatewayId && $windows->exists()) {
                return null;
            }
            $window = $gatewayId ? $windows->where('trunk_id', $gatewayId)->first() : null;
            if ($window) {
                $table = RateTable::where('enabled', true)->where('currency', $account->currency)->find($window->rate_table_id);
                if (! $table) {
                    return null;
                }
                $binding = ['gateway_window_id' => $window->id, 'gateway_id' => $window->trunk_id,
                    'fit_balance' => (bool) $window->fit_balance];
            }
        }
        $rate = $this->findRate($table, $destination, $at);

        return $rate === null ? null : $this->price($binding + $rate + ['maximum_seconds' => $seconds], $seconds);
    }

    private function price(array $rate, int $seconds): array
    {
        $seconds = max(0, $seconds - ($rate['included_seconds'] ?? 0));
        $rate['billable_seconds'] = $this->computeBillableSeconds($seconds, $rate['billing_increment'], $rate['minimum_duration']);
        $rate['amount'] = $this->computeAmount($rate['billable_seconds'], $rate['rate_per_minute'], $rate['connection_fee']);

        return $rate;
    }

    public function settleReservation(string $tenantId, string $accountId, string $uuid): void
    {
        DB::transaction(function () use ($tenantId, $accountId, $uuid) {
            $account = BillingAccount::forTenant($tenantId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
            $raw = DB::table('outbound_call_reservations')->where('tenant_id', $tenantId)
                ->where('billing_account_id', $accountId)->where('call_uuid', $uuid)->value('rate');
            $snapshot = $raw ? json_decode($raw, true, flags: JSON_THROW_ON_ERROR) : [];
            if (isset($snapshot['bridge_wait']) && !isset($snapshot['route_options'])) {
                return;
            }
            $path = $snapshot['serial_path'] ?? null;
            if ($path !== null) {
                $this->settlePath($account, $path);
                $settled = CallRecord::forTenant($tenantId)->where('billing_account_id', $accountId)
                    ->whereIn('uuid', array_keys($path))->where('rated', false)->doesntExist();
                if ($settled) {
                    $this->markBridgeSettlement($tenantId, $accountId, array_keys($path));
                }

                return;
            }
            if (isset($snapshot['route_options'])) {
                $call = CallRecord::forTenant($tenantId)->where('uuid', $uuid)->where('billing_account_id', $accountId)
                    ->whereNotNull('ended_at')->lockForUpdate()->first();
                if ($call) {
                    $this->settleGatewayRoutePath($account, $call, $snapshot);
                }

                return;
            }
            $call = CallRecord::forTenant($tenantId)->where('uuid', $uuid)->where('billing_account_id', $accountId)
                ->whereNotNull('ended_at')->where('billable', true)->lockForUpdate()->firstOrFail();
            $this->post($account, $call);
            if ($call->fresh()->rated) {
                $this->markBridgeSettlement($tenantId, $accountId, [$uuid]);
            }
        });
    }

    /** Reconcile actual FreeSWITCH supplier B-legs under the single customer admission hold. */
    private function settleGatewayRoutePath(BillingAccount $account, CallRecord $root, array $snapshot): void
    {
        if (isset($snapshot['bridge_conflict']) || ($snapshot['bridge_state'] ?? null) === SwitchBridgeTree::CONFLICT_REVIEW) {
            return;
        }
        $options = $snapshot['route_options'] ?? [];
        if (!is_array($options) || count($options) < 2 || count($options) > 16) {
            return;
        }
        $routeIds = [];
        foreach ($options as $gateway => $quote) {
            if (!Str::isUuid((string) $gateway) || !is_array($quote)
                || ($quote['gateway_id'] ?? null) !== $gateway) {
                $snapshot['bridge_state'] = SwitchBridgeTree::CONFLICT_REVIEW;
                $snapshot['bridge_conflict'] = true;
                $this->saveReservationSnapshot($account, $root->uuid, $snapshot);

                return;
            }
            $routeIds[] = $gateway;
        }
        $rootPeers = json_decode((string) ($root->getAttribute('switch_bridge_peers') ?? '[]'), true);
        if (!is_array($rootPeers)) {
            $rootPeers = [];
        }
        // A failover admission can finish on one of its quoted gateways without
        // creating a transfer tree. In that case the authenticated final CDR is
        // the only supplier leg; wait for children only when switch evidence or
        // supplier CDRs show that a bridge tree actually exists.
        // Multiple independently admitted routes are transfer evidence even
        // when the root XML arrives before either supplier or lacks bridge_uuid.
        if (count($snapshot['admission_routes'] ?? []) < 2
            && $rootPeers === [] && in_array($root->trunk_id, $routeIds, true)
            && !DB::table('call_records')->where('tenant_id', $account->tenant_id)
                ->where('supplier_root_call_uuid', $root->uuid)->exists()) {
            $quote = $options[$root->trunk_id];
            if (($quote['gateway_id'] ?? null) === $root->trunk_id
                && $root->billing_account_id === $account->id
                && $root->destination_number === DB::table('outbound_call_reservations')
                    ->where('tenant_id', $account->tenant_id)->where('call_uuid', $root->uuid)
                    ->where('billing_account_id', $account->id)->value('destination')) {
                if ($root->billable && $root->billable_seconds > 0) {
                    $this->post($account, $root);
                } else {
                    $this->finish($account, $root);
                }
                unset($snapshot['bridge_wait'], $snapshot['bridge_conflict']);
                $snapshot['bridge_state'] = SwitchBridgeTree::SETTLED;
                $this->saveReservationSnapshot($account, $root->uuid, $snapshot);
            }

            return;
        }
        $legs = DB::table('call_records')->where('tenant_id', $account->tenant_id)
            ->where('supplier_root_call_uuid', $root->uuid)->whereIn('trunk_id', $routeIds)
            ->whereNotNull('ended_at')->orderBy('uuid')->get();
        $byGateway = $legs->groupBy('trunk_id');
        if ($byGateway->count() !== count($routeIds)
            || $byGateway->contains(fn ($rows) => $rows->count() !== 1)) {
            $snapshot['bridge_state'] = $legs->count() > count($routeIds)
                ? SwitchBridgeTree::CONFLICT_REVIEW : SwitchBridgeTree::PENDING_BRIDGE;
            if ($snapshot['bridge_state'] === SwitchBridgeTree::CONFLICT_REVIEW) {
                $snapshot['bridge_conflict'] = true;
            } else {
                $snapshot['bridge_wait'] = true;
            }
            $this->saveReservationSnapshot($account, $root->uuid, $snapshot);

            return;
        }
        $events = $contracts = [];
        foreach ($options as $gateway => $quote) {
            $leg = $byGateway[$gateway]->first();
            $peers = json_decode((string) ($leg->switch_bridge_peers ?? '[]'), true);
            if (!is_array($peers) || ($leg->tenant_id ?? null) !== $account->tenant_id
                || ($leg->supplier_root_call_uuid ?? null) !== $root->uuid
                || ($leg->billing_account_id !== null && $leg->billing_account_id !== $account->id)
                || $leg->destination_number !== $root->destination_number
                || (!in_array($root->uuid, $peers, true) && !in_array($leg->uuid, $rootPeers, true))) {
                $snapshot['bridge_state'] = SwitchBridgeTree::CONFLICT_REVIEW;
                $snapshot['bridge_conflict'] = true;
                $this->saveReservationSnapshot($account, $root->uuid, $snapshot);

                return;
            }
            $start = CarbonImmutable::parse($leg->started_at)->timestamp;
            $end = CarbonImmutable::parse($leg->ended_at)->timestamp;
            $seconds = (int) $leg->billable_seconds;
            $bridge = $end - $seconds;
            if ($start < 1 || $end < $start || $seconds < 0 || $seconds > $end - $start) {
                $snapshot['bridge_state'] = SwitchBridgeTree::CONFLICT_REVIEW;
                $snapshot['bridge_conflict'] = true;
                $this->saveReservationSnapshot($account, $root->uuid, $snapshot);

                return;
            }
            $events[] = [
                'id' => $leg->uuid, 'original' => $root->uuid, 'parent' => $root->uuid,
                'gateway' => $gateway, 'snapshot' => $leg->id,
                'kind' => $seconds > 0 ? 'bridge' : 'failure',
                'cause' => $seconds > 0 ? null : 'gateway',
                'destination' => $root->destination_number,
                'start' => $start, 'answer' => $seconds > 0 ? $bridge : 0,
                'bridge' => $seconds > 0 ? $bridge : 0, 'end' => $end,
                'media_seconds' => $seconds,
            ];
            $contracts[$leg->id] = [
                'gateway' => $gateway, 'currency' => $account->currency,
                'sell' => [
                    'minute' => (string) $quote['rate_per_minute'],
                    'setup' => (string) $quote['connection_fee'],
                    'minimum' => (int) $quote['minimum_duration'],
                    'increment' => (int) $quote['billing_increment'],
                    'rounding' => $quote['rounding'] ?? 'elapsed',
                ],
            ];
        }
        $tariffPath = config('nexvary.billing.supplier_tariffs');
        $supplierTariffs = is_string($tariffPath) && $tariffPath !== '' && is_file($tariffPath) && !is_link($tariffPath)
            ? new SupplierTariffs($tariffPath, $account->currency) : null;
        $review = $this->bridges->compare($root->uuid, $account->currency, $events, $contracts, $supplierTariffs);
        $allocatedSeconds = array_sum(array_column($review['legs'], 'seconds'));
        if ($root->rated) {
            return;
        }
        $reserved = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->where('call_uuid', $root->uuid)
            ->lockForUpdate()->value('reserved_amount');
        $total = $review['totals']['retail'];
        if ($reserved === null || bccomp($total, $reserved, 6) > 0
            || ($account->type === 'prepaid' && bccomp($total, $account->balance, 6) > 0)) {
            $snapshot['bridge_wait'] = true;
            $snapshot['bridge_state'] = SwitchBridgeTree::CONFLICT_REVIEW;
            $snapshot['bridge_conflict'] = 'gateway_path_exceeds_funding';
            $this->saveReservationSnapshot($account, $root->uuid, $snapshot);

            return;
        }
        // The final supplier can arrive after the root was marked pending.
        // priceRecord reloads the hold, so publish readiness under the same
        // account lock and transaction as the debit and audit. Roll it back
        // if posting fails; never leave an independently chargeable root.
        unset($snapshot['bridge_wait']);
        $snapshot['bridge_state'] = SwitchBridgeTree::READY_FOR_SETTLEMENT;
        $this->saveReservationSnapshot($account, $root->uuid, $snapshot);
        if ($allocatedSeconds === 0) {
            $this->finish($account, $root);
        } elseif (!$this->post($account, $root, $allocatedSeconds, $review['totals']['retail'])) {
            throw new DomainException('Incomplete gateway path settlement.');
        }
        $this->financial->persist($account, $root->uuid, $events, $review, $supplierTariffs);
        unset($snapshot['bridge_wait'], $snapshot['bridge_conflict']);
        $snapshot['bridge_state'] = SwitchBridgeTree::SETTLED;
        $this->saveReservationSnapshot($account, $root->uuid, $snapshot);
    }

    private function saveReservationSnapshot(BillingAccount $account, string $uuid, array $snapshot): void
    {
        DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->where('call_uuid', $uuid)
            ->update(['rate' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    }

    /** Account lock is held. Never post a partial tree as independent calls. */
    private function settlePath(BillingAccount $account, array $path): void
    {
        $holds = DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('billing_account_id', $account->id)->whereIn('call_uuid', array_keys($path))
            ->lockForUpdate()->get()->keyBy('call_uuid');
        $calls = CallRecord::forTenant($account->tenant_id)->where('billing_account_id', $account->id)
            ->whereIn('uuid', array_keys($path))->whereNotNull('ended_at')->lockForUpdate()->get()->keyBy('uuid');
        if ($calls->count() !== count($path) || $holds->count() !== count($path) || $calls->every('rated')) {
            return;
        }
        $root = $calls[array_key_first($path)]->id;
        $events = $contracts = [];
        foreach ($path as $uuid => $leg) {
            $call = $calls[$uuid];
            $hold = $holds[$uuid];
            $rate = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
            $linked = $rate['serial_path'] ?? null;
            if (isset($rate['route_options'])) {
                $rate = $rate['route_options'][$call->trunk_id] ?? [];
            }
            if (! $hold->ended_at || $call->rated || ! $rate || $linked !== $path
                || ($call->billable_seconds > 0 && $rate['gateway_id'] !== $call->trunk_id)
                || $hold->extension_id !== $call->extension_id || $hold->destination !== $call->destination_number) {
                throw new \DomainException('Inconsistent serial call evidence.');
            }
            $seconds = $call->billable_seconds;
            $end = $call->ended_at->timestamp;
            $answer = $call->answered_at?->timestamp;
            if ($seconds && (! $answer || $answer > $end - $seconds)) {
                throw new \DomainException('Missing bridge evidence.');
            }
            // Zero-length legs consume no interval and never infer a supplier fee.
            $events[] = ['id' => $uuid, 'original' => $root, 'parent' => $leg['parent'] ?? $root,
                'gateway' => $rate['gateway_id'], 'snapshot' => $call->id, 'kind' => $leg['kind'],
                'destination' => $call->destination_number,
                'start' => $call->started_at->timestamp, 'answer' => $seconds ? $answer : $end,
                'bridge' => $end - $seconds, 'end' => $end, 'media_seconds' => $seconds];
            $contracts[$call->id] = ['gateway' => $rate['gateway_id'], 'currency' => $account->currency,
                'sell' => ['minute' => $rate['rate_per_minute'], 'setup' => $rate['connection_fee'],
                    'minimum' => (int) $rate['minimum_duration'], 'increment' => (int) $rate['billing_increment']]];
        }
        $tariffPath = config('nexvary.billing.supplier_tariffs');
        $supplierTariffs = is_string($tariffPath) && $tariffPath !== '' && is_file($tariffPath) && !is_link($tariffPath)
            ? new SupplierTariffs($tariffPath, $account->currency) : null;
        $review = $this->bridges->compare($root, $account->currency, $events, $contracts, $supplierTariffs);
        foreach ($review['legs'] as $uuid => $leg) {
            $call = $calls[$uuid];
            if ($leg['seconds'] === 0) {
                $call->billable = false;
                $this->finish($account, $call);

                continue;
            }
            $call->billable = true;
            if (! $this->post($account, $call, $leg['seconds'])) {
                throw new \DomainException('Serial settlement incomplete.');
            }
        }
        $this->financial->persist($account, array_key_first($path), $events, $review, $supplierTariffs);
    }

    /**
     * Rate and persist all unrated calls for an account.
     * Returns count of calls rated.
     */
    public function rateUnratedCalls(BillingAccount $account): int
    {
        if ($account->tenant_id === null) {
            return 0;
        }

        return DB::transaction(function () use ($account) {
            $fresh = BillingAccount::forTenant($account->tenant_id)->whereKey($account->id)->lockForUpdate()->first();
            if (! $fresh?->enabled) {
                return 0;
            }

            $count = 0;
            CallRecord::forTenant($fresh->tenant_id)
                ->where('billing_account_id', $fresh->id)
                ->where('rated', false)
                ->where('billable', true)
                ->whereNotNull('ended_at')
                ->lockForUpdate()
                ->eachById(function (CallRecord $call) use ($fresh, &$count) {
                    $count += $this->post($fresh, $call);
                }, 200);

            return $count;
        });
    }

    private function post(BillingAccount $account, CallRecord $call, ?int $allocated = null, ?string $amountOverride = null): int
    {
        $inserted = 0;
        if (! $this->ledger->alreadyPosted($account, $call->uuid)) {
            $priced = clone $call;
            if ($allocated !== null) {
                $priced->billable_seconds = $allocated;
            }
            $charge = $this->priceRecord($priced, $account, $allocated !== null, $binding);
            if (! $charge['billable']) {
                return 0;
            }
            if (isset($binding['included_seconds'])) {
                if ($allocated !== null || $amountOverride !== null || isset($binding['serial_path'])) {
                    throw new DomainException('Bundle transfers require explicit review.');
                }
                $closed = app(BundlePreview::class)->settle($account->tenant_id, $account->id, $call->uuid,
                    min($call->billable_seconds, $binding['maximum_seconds']));
                if (bccomp($closed->overage, $charge['amount'], 6) !== 0) {
                    throw new DomainException('Bundle overage differs from the reserved tariff.');
                }
            }
            if ($amountOverride !== null) {
                if (!CallPricing::fits($amountOverride)) {
                    throw new DomainException('Invalid customer total for supplier path.');
                }
                $charge['amount'] = $amountOverride;
            }
            if (! CallPricing::fits($charge['amount']) || ! CallPricing::fits(bcsub($account->balance, $charge['amount'], 6))) {
                throw new \DomainException(__('billing_accounts.balance_range'));
            }
            unset($charge['billable']);
            $chargeId = (string) Str::uuid();
            $inserted = DB::table('call_charges')->insertOrIgnore($charge + [
                'id' => $chargeId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted === 0 && ! DB::table('call_charges')->where('call_record_id', $call->id)
                ->where('billing_account_id', $account->id)->exists()) {
                throw new RuntimeException('The existing charge belongs to a different billing account.');
            }
            if ($inserted === 1) {
                $this->ledger->postCallDebit($account, $chargeId, $call->uuid, $charge['amount']);
            }
        }
        $this->finish($account, $call);

        return $inserted;
    }

    private function finish(BillingAccount $account, CallRecord $call): void
    {
        $call->forceFill(['rated' => true, 'rated_at' => now()])->saveOrFail();
        DB::table('outbound_call_reservations')->where('tenant_id', $account->tenant_id)
            ->where('call_uuid', $call->uuid)->where('billing_account_id', $account->id)
            ->whereNotNull('ended_at')->whereNull('hold_released_at')->update(['hold_released_at' => now()]);
    }

    /** Mark accepted switch evidence settled only after the financial records commit. */
    private function markBridgeSettlement(string $tenantId, string $accountId, array $uuids): void
    {
        foreach (DB::table('outbound_call_reservations')->where('tenant_id', $tenantId)
            ->where('billing_account_id', $accountId)->whereIn('call_uuid', $uuids)->lockForUpdate()->get() as $hold) {
            $rate = $hold->rate ? json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR) : [];
            if (isset($rate['serial_path']) || isset($rate['bridge_state'])) {
                $rate['bridge_state'] = SwitchBridgeTree::SETTLED;
                DB::table('outbound_call_reservations')->where('tenant_id', $tenantId)
                    ->where('billing_account_id', $accountId)->where('call_uuid', $hold->call_uuid)
                    ->update(['rate' => json_encode($rate, JSON_THROW_ON_ERROR)]);
            }
        }
    }

    // ── Rate Lookup ───────────────────────────────────────────────────────────

    private function findRate(RateTable $table, string $number, CarbonImmutable $at): ?array
    {
        $number = preg_replace('/[^0-9]/', '', $number);
        $prefixes = [''];
        for ($length = 1, $maximum = min(strlen($number), 20); $length <= $maximum; $length++) {
            $prefixes[] = substr($number, 0, $length);
        }

        $rate = DB::table('rates')
            ->where('rate_table_id', $table->id)
            ->where('enabled', true)
            ->whereIn('prefix', $prefixes)
            ->orderByRaw('LENGTH(prefix) DESC')
            ->orderBy('id')
            ->first();

        if (! $rate) {
            return null;
        }

        return $this->effectiveTerms($rate, $table->currency, $at);
    }

    /** Compare one prefix at one instant, without publishing a version. */
    public function previewChange(object $rate, string $currency, CarbonImmutable $at, array $terms): array
    {
        $before = $this->effectiveTerms($rate, $currency, $at->utc());
        $rows = [];
        foreach ([0, 1, 29, 30, 31, 35, 36, 59, 60, 61, 119, 120, 121] as $seconds) {
            $old = $this->price($before, $seconds)['amount'];
            $new = $this->price($terms, $seconds)['amount'];
            $rows[] = [$seconds, $old, $new, bcsub($new, $old, 6)];
        }

        return $rows;
    }

    private function effectiveTerms(object $rate, string $currency, CarbonImmutable $at): array
    {
        // Versions override only the winning prefix. Unreserved delayed CDRs use the call start.
        $minute = $at->hour * 60 + $at->minute;
        $version = DB::table('billing_rate_versions')->where('rate_id', $rate->id)
            ->where('effective_from', '<=', $at)
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>', $at))
            ->where(fn ($q) => $q->whereNull('iso_weekday')->orWhere('iso_weekday', $at->dayOfWeekIso))
            ->where('from_minute', '<=', $minute)->where('until_minute', '>', $minute)
            ->orderByDesc('effective_from')->first();
        if (! $version) {
            return (array) $rate;
        }
        if ($version->currency !== $currency) {
            throw new RuntimeException('The scheduled tariff has a different currency.');
        }

        return [
            'rate_version_id' => $version->id,
            'rate_per_minute' => $version->rate_per_minute,
            'connection_fee' => $version->connection_fee,
            'billing_increment' => $version->billing_increment,
            'minimum_duration' => $version->minimum_duration,
        ] + (array) $rate;
    }

    // ── Billing Math ──────────────────────────────────────────────────────────

    private function computeBillableSeconds(
        int $actualSeconds,
        int $increment,
        int $minimum
    ): int {
        return CallPricing::seconds($actualSeconds, $increment, $minimum);
    }

    private function computeAmount(
        int $billableSeconds,
        string $ratePerMinute,
        string $connectionFee
    ): string {
        return CallPricing::amount($billableSeconds, $ratePerMinute, $connectionFee);
    }

    // ── Balance Management ────────────────────────────────────────────────────

    public function checkSpendingLimit(BillingAccount $account, string $estimatedCost): bool
    {
        return app(BillingBudget::class)->funded($account, $estimatedCost);
    }
}
