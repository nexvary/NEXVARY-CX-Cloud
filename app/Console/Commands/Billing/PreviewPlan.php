<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\BundlePreview;
use App\Services\Billing\PlanPreview;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class PreviewPlan extends Command
{
    protected $signature = 'nexvary:billing:plan-preview {tenant} {account} {action} {reference}
        {--plan=} {--monthly=} {--digits=} {--minutes=} {--start=} {--end=} {--priority=10} {--seconds=}';

    protected $description = 'Non-posting trial: create/activate/suspend/resume/change/cancel, renew YYYY-MM, grant/reserve/settle UUID';

    private function integer(string $name): int
    {
        $raw = $this->option($name);
        if (!preg_match('/^[0-9]{1,11}$/D', $raw ?? '')) {
            throw new \DomainException('Expected unsigned integer option.');
        }

        return (int) $raw;
    }

    public function handle(PlanPreview $plans, BundlePreview $bundles): int
    {
        $tenant = $this->argument('tenant');
        $account = $this->argument('account');
        $ref = $this->argument('reference');
        $action = $this->argument('action');
        if (!Str::isUuid($tenant) || !Str::isUuid($account)) {
            return self::INVALID;
        }
        try {
            $row = match ($action) {
                'renew' => $plans->renew($tenant, $account, $ref),
                'grant' => $bundles->grant($tenant, $account, $ref, $this->option('digits') ?? '',
                    $this->integer('minutes'), $this->integer('start'), $this->integer('end'), $this->integer('priority')),
                'reserve' => $bundles->reserve($tenant, $account, $ref, $this->option('digits') ?? '', $this->integer('seconds')),
                'settle' => $bundles->settle($tenant, $account, $ref, $this->integer('seconds')),
                default => $plans->transition($tenant, $account, $ref, $action, $this->option('plan'), $this->option('monthly')),
            };
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->line('PREVIEW_ONLY '.json_encode(array_intersect_key((array) $row, array_flip([
            'state', 'monthly', 'currency', 'amount', 'active_seconds', 'available_seconds', 'held_seconds', 'used_seconds', 'overage',
        ])), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
