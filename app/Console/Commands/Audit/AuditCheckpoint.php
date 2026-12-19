<?php

namespace App\Console\Commands\Audit;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditCheckpoint extends Command
{
    protected $signature = 'nexvary:audit:checkpoint {tenant} {month : Completed UTC month in YYYY-MM format}
        {--expected= : Compare against a digest held outside the database}';
    protected $description = 'Generate or verify an organization audit metadata checkpoint for a completed UTC month.';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        $month = $this->argument('month');
        $expected = $this->option('expected');
        if (!Str::isUuid($tenant) || !preg_match('/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/', $month)
            || ($expected !== null && !preg_match('/\A[0-9a-f]{64}\z/i', $expected))) {
            $this->error('Provide an organization UUID, a completed UTC month and, when verifying, a SHA-256 digest.');

            return self::INVALID;
        }

        $tenant = strtolower($tenant);
        $from = CarbonImmutable::createFromFormat('!Y-m', $month, 'UTC');
        $until = $from->addMonth();
        if ($until->isAfter(now('UTC')) || !Tenant::withTrashed()->whereKey($tenant)->exists()) {
            $this->error('Choose a known organization and a completed UTC month.');

            return self::INVALID;
        }

        $scope = ['version' => 1, 'tenant' => $tenant, 'month' => $month];
        $digest = hash_init('sha256');
        hash_update($digest, json_encode($scope, JSON_THROW_ON_ERROR)."\n");
        $events = DB::table('audit_logs')->where('tenant_id', $tenant)
            ->where('created_at', '>=', $from)->where('created_at', '<', $until)
            ->orderBy('id')->select(['id', 'action', 'user_id', 'model_type', 'model_id', 'created_at'])->cursor();
        $count = 0;
        foreach ($events as $event) {
            hash_update($digest, json_encode($event, JSON_THROW_ON_ERROR)."\n");
            $count++;
        }
        $sha = hash_final($digest);

        if ($expected !== null) {
            if (!hash_equals(strtolower($expected), $sha)) {
                $this->error('Audit checkpoint mismatch.');

                return self::FAILURE;
            }
            $this->info('Audit checkpoint matches.');

            return self::SUCCESS;
        }

        $this->line(json_encode($scope + ['events' => $count, 'sha256' => $sha], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
