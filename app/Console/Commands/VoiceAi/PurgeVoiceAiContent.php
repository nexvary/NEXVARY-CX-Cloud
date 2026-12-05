<?php

namespace App\Console\Commands\VoiceAi;

use App\Models\Tenant;
use App\Services\VoiceAi\VoiceAiPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeVoiceAiContent extends Command
{
    protected $signature = 'nexvary:voice-ai:purge-content';
    protected $description = 'Apply organization retention to finished voice AI session content.';

    public function handle(VoiceAiPolicy $policy): int
    {
        if (!config('nexvary.installed')) {
            return self::SUCCESS;
        }

        $now = now();
        $tenants = DB::table('ai_sessions')->whereNotNull('tenant_id')->whereNotNull('finished_at')
            ->where(fn ($content) => $content->whereNotNull('conversation')->orWhereNotNull('summary'))
            ->select('tenant_id')->distinct()->lazyById(column: 'tenant_id');

        foreach ($tenants as $entry) {
            DB::transaction(function () use ($entry, $policy, $now): void {
                $tenant = Tenant::withTrashed()->lockForUpdate()->findOrFail($entry->tenant_id);
                $expiry = $now->copy()->subDays($policy->forTenant($tenant->id)['retention_days']);
                DB::table('ai_sessions')->where('tenant_id', $tenant->id)->where('finished_at', '<=', $expiry)
                    ->whereIn('status', ['ended', 'transferred'])
                    ->where(fn ($content) => $content->whereNotNull('conversation')->orWhereNotNull('summary'))
                    ->update(['conversation' => null, 'summary' => null]);
            });
        }

        return self::SUCCESS;
    }
}
