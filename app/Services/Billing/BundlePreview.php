<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Isolated quotas. A reservation pins eligibility until settlement, including across expiry. */
final class BundlePreview
{
    private function lock(string $tenant, string $account, string $operation): BillingAccount
    {
        if (!Str::isUuid($operation)) {
            throw new DomainException('A UUID is required.');
        }
        $owner = BillingAccount::forTenant($tenant)->lockForUpdate()->find($account);
        if (!$owner) {
            throw new DomainException('Unknown account.');
        }

        return $owner;
    }

    public function grant(string $tenant, string $account, string $id, string $prefix,
        int $minutes, int $start, int $end, int $priority): object
    {
        if (!preg_match('/^[0-9]{1,20}$/D', $prefix) || $minutes < 1 || $minutes > 1000000
            || $start < 0 || $end <= $start || $priority < 0 || $priority > 10000) {
            throw new DomainException('Invalid grant.');
        }

        return DB::transaction(function () use ($tenant, $account, $id, $prefix, $minutes, $start, $end, $priority) {
            $owner = $this->lock($tenant, $account, $id);
            $key = ['tenant_id' => $tenant, 'account_id' => $account, 'id' => $id];
            $grant = DB::table('bundle_preview_grants')->where($key);
            $terms = ['prefix' => $prefix, 'total_seconds' => $minutes * 60, 'priority' => $priority,
                'start_epoch' => $start, 'end_epoch' => $end];
            if ($grant->exists()) {
                if (!(clone $grant)->where($terms)->exists()) {
                    throw new DomainException('Conflicting grant.');
                }
            } else {
                if (!$owner->enabled || $end <= now('UTC')->timestamp) {
                    throw new DomainException('Inactive grant.');
                }
                $grant->insert($key + $terms + ['available_seconds' => $minutes * 60]);
            }

            return $grant->first();
        }, 3);
    }

    /** Caller holds the account lock. A grant expiring before insert must roll back. */
    public function availableFor(BillingAccount $owner, string $digits, int $cap): int
    {
        $now = now('UTC')->timestamp;
        $remaining = $cap;
        $grants = DB::table('bundle_preview_grants')->where('tenant_id', $owner->tenant_id)
            ->where('account_id', $owner->id)->where('start_epoch', '<=', $now)->where('end_epoch', '>', $now)
            ->where('available_seconds', '>', 0)->get(['prefix', 'available_seconds']);
        foreach ($grants as $grant) {
            if (str_starts_with($digits, $grant->prefix)) {
                $remaining -= min($remaining, $grant->available_seconds);
            }
        }

        return $cap - $remaining;
    }

    public function reserve(string $tenant, string $account, string $call, string $digits, int $cap): object
    {
        if (!preg_match('/^[0-9]{1,20}$/D', $digits) || $cap < 1 || $cap > 86400) {
            throw new DomainException('Invalid synthetic route or duration.');
        }

        return DB::transaction(function () use ($tenant, $account, $call, $digits, $cap) {
            $owner = $this->lock($tenant, $account, $call);
            $scope = ['tenant_id' => $tenant, 'account_id' => $account];
            $key = $scope + ['call_id' => $call];
            $binding = hash_hmac('sha256', $call.':'.$digits.':'.$cap, app('encrypter')->getKey());
            $existing = DB::table('bundle_preview_calls')->where($key)->first();
            if ($existing) {
                if (!hash_equals($existing->binding, $binding) || $existing->closed_at !== null) {
                    throw new DomainException('Conflicting or completed call.');
                }

                return $existing;
            }
            $quote = $owner->enabled ? app(RatingEngine::class)->quote($owner, $digits, $cap) : null;
            if (!$quote || !CallPricing::fits($quote['amount']) || bccomp($quote['connection_fee'], '0', 6) < 0
                || bccomp($quote['rate_per_minute'], '0', 6) < 0) {
                throw new DomainException('A valid account tariff is required.');
            }
            $now = now('UTC');
            $eligible = DB::table('bundle_preview_grants')->where($scope)
                ->where('start_epoch', '<=', $now->timestamp)->where('end_epoch', '>', $now->timestamp)
                ->where('available_seconds', '>', 0)->orderBy('priority')->orderBy('end_epoch')->orderBy('id')->get();
            $left = $cap;
            $allocations = [];
            foreach ($eligible as $grant) {
                if (!$left) {
                    break;
                }
                if (str_starts_with($digits, $grant->prefix)) {
                    $n = min($left, $grant->available_seconds);
                    if (DB::table('bundle_preview_grants')->where($scope)->where('id', $grant->id)
                        ->where('available_seconds', '>=', $n)->decrement('available_seconds', $n) !== 1) {
                        throw new DomainException('Grant conflict.');
                    }
                    $allocations[$grant->id] = $n;
                    $left -= $n;
                }
            }
            DB::table('bundle_preview_calls')->insert($key + [
                'binding' => $binding, 'currency' => $owner->currency, 'cap' => $cap, 'held_at' => $now,
                'held_seconds' => $cap - $left, 'allocations' => json_encode($allocations, JSON_THROW_ON_ERROR),
                'rate' => json_encode(array_intersect_key($quote, array_flip(['id', 'rate_version_id', 'rate_per_minute',
                    'connection_fee', 'billing_increment', 'minimum_duration'])), JSON_THROW_ON_ERROR),
            ]);

            return DB::table('bundle_preview_calls')->where($key)->first();
        }, 3);
    }

    public function settle(string $tenant, string $account, string $call, int $answered): object
    {
        return DB::transaction(function () use ($tenant, $account, $call, $answered) {
            $this->lock($tenant, $account, $call);
            $scope = ['tenant_id' => $tenant, 'account_id' => $account];
            $calls = DB::table('bundle_preview_calls')->where($scope)->where('call_id', $call);
            $row = (clone $calls)->first();
            if (!$row || $answered < 0 || $answered > $row->cap) {
                throw new DomainException('Missing reservation or invalid duration.');
            }
            if ($row->closed_at !== null) {
                if ((int) $row->answered_seconds !== $answered) {
                    throw new DomainException('Conflicting duration.');
                }

                return $row;
            }
            $left = $answered;
            foreach (json_decode($row->allocations, true, flags: JSON_THROW_ON_ERROR) as $id => $reserved) {
                $used = min($reserved, $left);
                $left -= $used;
                $unused = $reserved - $used;
                if ($unused && DB::table('bundle_preview_grants')->where($scope)->where('id', $id)
                    ->whereRaw('available_seconds + ? <= total_seconds', [$unused])->increment('available_seconds', $unused) !== 1) {
                    throw new DomainException('Grant restore failed.');
                }
            }
            $rate = json_decode($row->rate, true, flags: JSON_THROW_ON_ERROR);
            $units = CallPricing::seconds($left, $rate['billing_increment'], $rate['minimum_duration']);
            $changed = (clone $calls)->whereNull('closed_at')->update(['answered_seconds' => $answered, 'used_seconds' => $answered - $left,
                'overage' => CallPricing::amount($units, $rate['rate_per_minute'], $rate['connection_fee']),
                'closed_at' => now('UTC')]);

            if ($changed !== 1) {
                throw new DomainException('Reservation changed during settlement.');
            }

            return $calls->sole();
        }, 3);
    }
}
