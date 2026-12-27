<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Services\Billing\DestinationCountries;
use App\Services\Billing\ProfitReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UsageReportController extends Controller
{
    public function __invoke(Request $request): Response|JsonResponse
    {
        $dates = validator([
            'from' => $request->query('from', now()->startOfMonth()->toDateString()),
            'to' => $request->query('to', today()->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();

        $group = $request->validate(['group' => ['sometimes', 'in:destination,extension,gateway,direction,country,top_destination']])['group'] ?? 'destination';
        $start = Carbon::parse($dates['from'])->startOfDay();
        $end = Carbon::parse($dates['to'])->startOfDay()->addDay();
        $previous = $start->copy()->subDays((int) $start->diffInDays($end));
        $summary = [];
        $user = $request->user();
        $tenantId = $user->tenant_id ?? ($user->hasRole('superadmin') ? $request->session()->get('admin_selected_tenant_id') : null);

        $canViewCosts = $tenantId && $user->can('billing.view-costs');
        if ($request->query('view') === 'profit') {
            abort_unless($canViewCosts, 403);
            $filters = $request->validate(['account_id' => ['sometimes', 'uuid'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
            $accounts = BillingAccount::forTenant($tenantId)->orderBy('currency')->orderBy('name')->orderBy('id')
                ->get(['id', 'tenant_id', 'name', 'currency']);
            $account = isset($filters['account_id']) ? $accounts->find($filters['account_id']) : $accounts->first();
            abort_if(isset($filters['account_id']) && !$account, 404);
            $profit = $account ? app(ProfitReport::class)->period($account, $dates['from'], $dates['to'], (int) ($filters['page'] ?? 1)) : null;
            if ($request->expectsJson() && !$request->header('X-Inertia')) {
                return response()->json($profit);
            }

            return Inertia::render('Billing/Reports', [
                'period' => $dates + ['group' => $group], 'usage' => null, 'canViewCosts' => true,
                'profit' => $profit, 'accounts' => $accounts,
            ]);
        }

        $usage = null;
        $traffic = [];
        if ($tenantId && $group === 'direction') {
            $traffic = DB::table('call_records as c')
                ->where('c.tenant_id', $tenantId)->whereNotNull('c.ended_at')
                ->where('c.started_at', '>=', $start)->where('c.started_at', '<', $end)
                ->select('c.direction')
                ->selectRaw('COUNT(*) AS calls, SUM(c.billable_seconds) AS seconds')
                ->selectRaw('COUNT(*) FILTER (WHERE NOT EXISTS (
                    SELECT 1 FROM call_charges ch JOIN billing_accounts a ON a.id = ch.billing_account_id
                    WHERE ch.call_record_id = c.id AND a.tenant_id = c.tenant_id
                )) AS unrated')
                ->groupBy('c.direction')->orderBy('c.direction')->get();
        }
        if ($tenantId) {
            $base = DB::table('call_charges as charge')
                ->join('billing_accounts as account', 'account.id', '=', 'charge.billing_account_id')
                ->join('call_records as call', 'call.id', '=', 'charge.call_record_id')
                ->where('account.tenant_id', $tenantId)
                ->where('call.tenant_id', $tenantId)
                ->where('charge.rated_at', '<', $end);
            $current = (clone $base)->where('charge.rated_at', '>=', $start);
            $prior = (clone $base)->where('charge.rated_at', '>=', $previous)->where('charge.rated_at', '<', $start);
            $total = fn ($query) => (clone $query)->select('charge.currency')
                ->selectRaw('SUM(charge.billable_seconds) AS seconds, CAST(SUM(charge.amount) AS TEXT) AS amount')
                ->groupBy('charge.currency')->get()->keyBy('currency');
            $now = $total($current);
            $before = $total($prior);
            foreach ($now->keys()->merge($before->keys())->unique()->sort() as $currency) {
                $summary[] = [
                    'currency' => $currency,
                    'minutes' => bcdiv((string) ($now[$currency]->seconds ?? 0), '60', 3),
                    'amount' => $now[$currency]->amount ?? '0.000000',
                    'previous' => $before[$currency]->amount ?? '0.000000',
                ];
            }
            if ($group === 'country') {
                $current->leftJoinLateral(DestinationCountries::matchCharge(), 'country');
            }
            $column = match ($group) {
                'country' => 'country.iso',
                'extension' => 'call.extension_id',
                'gateway' => 'call.trunk_id',
                'direction' => 'call.direction',
                default => 'charge.destination',
            };
            $byAccount = $current->select('account.id as account_id', 'account.name as account_name',
                $column.' as destination', 'charge.currency')
                ->selectRaw('COUNT(*) AS calls, SUM(charge.billable_seconds) AS billable_seconds, SUM(charge.amount) AS amount')
                ->groupBy('account.id', 'account.name', $column, 'charge.currency');
            if (in_array($group, ['extension', 'country', 'top_destination'], true)) {
                // Rank each known value once per currency. Keep unattributed calls separate by account.
                $usage = DB::query()->fromSub($byAccount, 'parts')
                    ->select('destination', 'currency')
                    ->selectRaw("SUM(calls)::bigint AS calls, SUM(billable_seconds)::bigint AS billable_seconds,
                        SUM(amount)::text AS amount,
                        json_agg(json_build_object('id', account_id, 'name', account_name, 'amount', amount::text)
                            ORDER BY account_id) AS accounts")
                    ->groupBy('currency', 'destination')
                    ->groupByRaw('CASE WHEN destination IS NULL THEN account_id END')
                    ->orderBy('currency')->orderByRaw('SUM(amount) DESC')->orderBy('destination')
                    ->orderByRaw('CASE WHEN destination IS NULL THEN account_id END');
            } else {
                $usage = $byAccount->orderBy('charge.currency')->orderByRaw('SUM(charge.amount) DESC')
                    ->orderBy('account.id')->orderBy($column);
            }
            $usage = $usage->paginate(25)->appends($dates + ['group' => $group]);
            if (in_array($group, ['gateway', 'extension', 'country', 'top_destination'], true)) {
                $gateway = $group === 'gateway';
                $lookup = in_array($group, ['gateway', 'extension'], true);
                $names = !$lookup ? [] : DB::table($gateway ? 'trunks' : 'extensions')->where('tenant_id', $tenantId)
                    ->whereIn('id', $usage->pluck('destination')->filter())->pluck($gateway ? 'name' : 'number', 'id');
                $usage->through(function ($row) use ($names, $gateway, $lookup) {
                    if (!$gateway) {
                        $row->accounts = json_decode($row->accounts, true, flags: JSON_THROW_ON_ERROR);
                        $row->account_id = count($row->accounts) === 1 ? $row->accounts[0]['id'] : null;
                        $row->account_name = count($row->accounts) === 1 ? $row->accounts[0]['name'] : null;
                    }
                    if ($lookup) {
                        $row->destination = $names[$row->destination] ?? null;
                    }

                    return $row;
                });
            }
        }

        return Inertia::render('Billing/Reports', [
            'period' => $dates + ['group' => $group],
            'summary' => $summary,
            'previous' => [$previous->toDateString(), $start->copy()->subDay()->toDateString()],
            'traffic' => $traffic, 'usage' => $usage, 'canViewCosts' => $canViewCosts,
        ]);
    }
}
