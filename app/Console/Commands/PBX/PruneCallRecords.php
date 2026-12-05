<?php

namespace App\Console\Commands\PBX;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PruneCallRecords extends Command
{
    protected $signature = 'nexvary:pbx:prune-cdr
        {tenant : Tenant UUID}
        {--days= : Retain completed call records for at least this many days}
        {--apply : Delete eligible records; otherwise report the count only}';

    protected $description = 'Prune expired call records with no linked recording, billing account or charge';

    public function handle(): int
    {
        $tenantId = $this->argument('tenant');
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);
        if ($days === false || !Str::isUuid($tenantId) || !Tenant::whereKey($tenantId)->exists()) {
            $this->error('An existing tenant UUID and a retention interval in days are required.');

            return self::FAILURE;
        }

        $eligible = DB::table('call_records')
            ->where('tenant_id', $tenantId)
            ->where('ended_at', '<', now()->subDays($days))
            ->whereNull('recording_path')
            ->whereNull('billing_account_id')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('call_charges')->whereColumn('call_charges.call_record_id', 'call_records.id');
            });

        if ($this->option('apply')) {
            $this->info('Pruned '.$eligible->delete().' expired call records.');
        } else {
            $this->info($eligible->count().' call records qualify for retention cleanup.');
        }

        return self::SUCCESS;
    }
}
