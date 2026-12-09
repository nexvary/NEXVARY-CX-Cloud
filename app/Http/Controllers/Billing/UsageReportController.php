<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UsageReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $dates = validator([
            'from' => $request->query('from', now()->startOfMonth()->toDateString()),
            'to' => $request->query('to', today()->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();

        $user = $request->user();
        $tenantId = $user->tenant_id ?? ($user->hasRole('superadmin') ? $request->session()->get('admin_selected_tenant_id') : null);

        $usage = null;
        if ($tenantId) {
            $usage = DB::table('call_charges as charge')
                ->join('billing_accounts as account', 'account.id', '=', 'charge.billing_account_id')
                ->join('call_records as call', 'call.id', '=', 'charge.call_record_id')
                ->where('account.tenant_id', $tenantId)
                ->where('call.tenant_id', $tenantId)
                ->where('charge.rated_at', '>=', Carbon::parse($dates['from'])->startOfDay())
                ->where('charge.rated_at', '<', Carbon::parse($dates['to'])->startOfDay()->addDay())
                ->select('account.id as account_id', 'account.name as account_name', 'charge.destination', 'charge.currency')
                ->selectRaw('COUNT(*) AS calls, SUM(charge.billable_seconds) AS billable_seconds, CAST(SUM(charge.amount) AS TEXT) AS amount')
                ->groupBy('account.id', 'account.name', 'charge.destination', 'charge.currency')
                ->orderBy('account.name')->orderBy('account.id')->orderBy('charge.destination')->orderBy('charge.currency')
                ->paginate(25)->appends($dates);
        }

        return Inertia::render('Billing/Reports', [
            'period' => $dates,
            'usage' => $usage,
        ]);
    }
}
