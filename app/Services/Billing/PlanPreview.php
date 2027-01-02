<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Opt-in shadow subscription. No effect on live statements, balances, or admission. */
final class PlanPreview
{
    private const TRANSITIONS = [
        'create' => ['none' => 'draft', 'cancelled' => 'draft'],
        'activate' => ['draft' => 'active'],
        'suspend' => ['active' => 'suspended'],
        'resume' => ['suspended' => 'active'],
        'change' => ['active' => 'active', 'suspended' => 'suspended', 'draft' => 'draft'],
        'cancel' => ['draft' => 'cancelled', 'active' => 'cancelled', 'suspended' => 'cancelled'],
    ];

    private function lock(string $tenant, string $account): array
    {
        $owner = BillingAccount::forTenant($tenant)->lockForUpdate()->find($account);
        $zone = Tenant::whereKey($tenant)->value('timezone');
        if (!$owner || !$owner->enabled || !in_array($zone, \DateTimeZone::listIdentifiers(), true)) {
            throw new DomainException('Active account and explicit IANA timezone required.');
        }

        return [$owner->currency, $zone];
    }

    public function transition(string $tenant, string $account, string $operation, string $action,
        ?string $plan = null, ?string $monthly = null): object
    {
        if (!Str::isUuid($operation) || !isset(self::TRANSITIONS[$action])) {
            throw new DomainException('Invalid operation.');
        }
        if (in_array($action, ['create', 'change'], true)) {
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $plan ?? '') || !preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,6})?$/D', $monthly ?? '')) {
                throw new DomainException('Invalid plan or fee.');
            }
        } elseif ($monthly !== null || $plan !== null) {
            throw new DomainException('Unexpected terms.');
        }

        return DB::transaction(function () use ($tenant, $account, $operation, $action, $plan, $monthly) {
            [$currency, $zone] = $this->lock($tenant, $account);
            $scope = ['tenant_id' => $tenant, 'account_id' => $account];
            $events = DB::table('plan_preview_events')->where($scope);
            $existing = (clone $events)->where('operation', $operation)->first();
            if ($existing) {
                if ($existing->action !== $action || ($plan !== null && ($existing->plan !== $plan
                    || bccomp($existing->monthly, $monthly, 6) !== 0))) {
                    throw new DomainException('Conflicting operation.');
                }

                return $existing;
            }
            $last = (clone $events)->latest('id')->first();
            $state = self::TRANSITIONS[$action][$last->state ?? 'none'] ?? null;
            $now = now('UTC')->timestamp;
            if (!$state || ($last && ($last->epoch > $now || $last->currency !== $currency || $last->timezone !== $zone))) {
                throw new DomainException('Invalid state, clock, currency or timezone transition.');
            }
            $id = DB::table('plan_preview_events')->insertGetId($scope + [
                'operation' => $operation, 'epoch' => $now, 'currency' => $currency, 'timezone' => $zone,
                'action' => $action, 'state' => $state, 'plan' => $plan ?? $last->plan, 'monthly' => $monthly ?? $last->monthly,
            ]);

            return $events->where('id', $id)->first();
        }, 3);
    }

    /** Close one local calendar month in arrears. State carries forward, with one draft per period. */
    public function renew(string $tenant, string $account, string $month): object
    {
        if (!preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month)) {
            throw new DomainException('Expected YYYY-MM.');
        }

        return DB::transaction(function () use ($tenant, $account, $month) {
            [$currency, $zone] = $this->lock($tenant, $account);
            $scope = ['tenant_id' => $tenant, 'account_id' => $account];
            $key = $scope + ['month' => $month];
            $saved = DB::table('plan_preview_months')->where($key)->first();
            if ($saved) {
                if ($saved->currency !== $currency || $saved->timezone !== $zone) {
                    throw new DomainException('Account terms changed.');
                }
                return $saved;
            }
            $start = CarbonImmutable::parse($month.'-01 00:00:00', $zone);
            $end = $start->addMonth()->startOfMonth()->timestamp;
            $span = $end - $start->timestamp;
            if ($end > now('UTC')->timestamp) {
                throw new DomainException('Month still open.');
            }
            $events = DB::table('plan_preview_events')->where($scope)->where('epoch', '<', $end);
            $prior = (clone $events)->where('epoch', '<', $start->timestamp)->latest('id')->first();
            $changes = $events->where('epoch', '>=', $start->timestamp)->orderBy('id')->get();
            if ($prior) {
                $changes->prepend($prior);
            }
            if ($changes->isEmpty() || ($changes->count() === 1 && $prior?->state === 'cancelled')) {
                throw new DomainException('No subscription for this month.');
            }
            $active = 0;
            $weighted = '0';
            foreach ($changes as $i => $event) {
                if ($event->currency !== $currency || $event->timezone !== $zone) {
                    throw new DomainException('Account terms changed.');
                }
                if ($event->state === 'active') {
                    $seconds = ($changes[$i + 1]->epoch ?? $end) - max($start->timestamp, $event->epoch);
                    $active += $seconds;
                    $weighted = bcadd($weighted, bcmul($event->monthly, (string) $seconds, 6), 6);
                }
            }
            $amount = app(CurrencyService::class)->format(bcdiv($weighted, (string) $span, 12), $currency, 6);
            DB::table('plan_preview_months')->insert($key + [
                'currency' => $currency, 'timezone' => $zone, 'period_seconds' => $span,
                'active_seconds' => $active, 'amount' => $amount, 'generated_at' => now('UTC'),
            ]);

            return DB::table('plan_preview_months')->where($key)->first();
        }, 3);
    }
}
