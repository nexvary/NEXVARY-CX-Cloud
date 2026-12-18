<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Services\PBX\FusionPbxConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class OutboundBillingLimits
{
    public function __construct(private readonly BillingBudget $budget) {}

    public function forTenant(string $tenantId): array
    {
        if (!config('nexvary.billing.enforce_outbound_limits')) {
            return [];
        }

        $accounts = BillingAccount::forTenant($tenantId)
            ->where(fn (Builder $query) => $query->where('type', 'prepaid')->orWhere('enabled', false)
                ->orWhereNotNull('monthly_limit')->orWhereNotNull('daily_limit')->orWhereNotNull('credit_limit'))
            ->whereHas('extensions', fn (Builder $query) => $query->forTenant($tenantId)->where('enabled', true))
            ->with(['extensions' => fn ($query) => $query->forTenant($tenantId)->where('enabled', true)
                ->select('extensions.id', 'extensions.billing_account_id', 'extensions.number')])
            ->orderBy('id')->get();
        $within = [];
        $blocked = [];
        foreach ($accounts as $account) {
            $numbers = $account->extensions->pluck('number')
                ->filter(fn (string $number) => preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $number))->all();
            if ($this->budget->assess($account)['status'] === 'within') {
                $within = [...$within, ...$numbers];
            } else {
                $blocked = [...$blocked, ...$numbers];
            }
        }
        sort($within, SORT_STRING);
        sort($blocked, SORT_STRING);
        $minute = CarbonImmutable::now('UTC')->startOfMinute();

        return [
            'within' => array_values(array_unique($within)),
            'blocked' => array_values(array_unique($blocked)),
            'valid_minutes' => [$minute->format('YmdHi'), $minute->addMinute()->format('YmdHi'), $minute->addMinutes(2)->format('YmdHi')],
        ];
    }
}
