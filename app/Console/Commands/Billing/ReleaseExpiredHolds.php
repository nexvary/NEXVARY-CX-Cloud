<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReleaseExpiredHolds extends Command
{
    protected $signature = 'nexvary:billing:release-expired-holds';
    protected $description = 'Release reservations five minutes after the switch deadline when no CDR arrived';

    public function handle(): int
    {
        $expired = DB::table('outbound_call_reservations as r')
            ->whereNull('r.ended_at')->whereNull('r.hold_released_at')
            ->where('r.expires_at', '<=', now()->subMinutes(5))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('call_records as c')
                ->whereColumn('c.tenant_id', 'r.tenant_id')->whereRaw('c.uuid = r.call_uuid::text'));

        $count = 0;
        foreach ((clone $expired)->orderBy('r.expires_at')->limit(500)->get() as $row) {
            $count += DB::transaction(function () use ($row, $expired) {
                // Serialize with admission and CDR ingestion. Never invent a hangup time.
                Tenant::lockForUpdate()->findOrFail($row->tenant_id);
                if ($row->billing_account_id !== null) {
                    BillingAccount::forTenant($row->tenant_id)->lockForUpdate()->findOrFail($row->billing_account_id);
                }

                return (clone $expired)->where('r.tenant_id', $row->tenant_id)
                    ->where('r.call_uuid', $row->call_uuid)->update(['hold_released_at' => now()]);
            }, 3);
        }
        $this->info("Released {$count} overdue reservations.");

        return self::SUCCESS;
    }
}
