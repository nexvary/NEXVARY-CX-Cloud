<?php

namespace App\Console\Commands\Audit;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PruneAuditDetails extends Command
{
    protected $signature = 'nexvary:audit:prune-details';
    protected $description = 'Apply explicit organization retention to audit event details.';

    public function handle(): int
    {
        if (!config('nexvary.installed')) {
            return self::SUCCESS;
        }

        $now = now();
        $candidates = Tenant::withTrashed()->where('audit_details_hold', false)->select('id')->lazyById();
        foreach ($candidates as $candidate) {
            DB::transaction(function () use ($candidate, $now): void {
                $tenant = Tenant::withTrashed()->lockForUpdate()->find($candidate->id);
                if ($tenant === null || $tenant->audit_details_hold) {
                    return;
                }

                $expired = DB::table('audit_logs')->where('tenant_id', $tenant->id)
                    ->whereNull('details_pruned_at')->where('created_at', '<=', $now->copy()->subDays($tenant->audit_details_days))
                    ->where(fn (Builder $details) => $details->whereNotNull('old_values')->orWhereNotNull('new_values')
                        ->orWhereNotNull('ip_address')->orWhereNotNull('user_agent'))
                    ->orderBy('created_at')->orderBy('id')->limit(2500)->pluck('id');

                DB::table('audit_logs')->where('tenant_id', $tenant->id)->whereIn('id', $expired)->update([
                    'old_values' => null,
                    'new_values' => null,
                    'ip_address' => null,
                    'user_agent' => null,
                    'details_pruned_at' => $now,
                ]);
            });
        }

        return self::SUCCESS;
    }
}
