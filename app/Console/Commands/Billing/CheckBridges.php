<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\BridgeReconciliation;
use Illuminate\Console\Command;

final class CheckBridges extends Command
{
    protected $signature = 'nexvary:billing:check-bridges {file : Local redacted bridge evidence JSON}';

    protected $description = 'Reconcile one serial call against supplied tariff snapshots without posting';

    public function handle(BridgeReconciliation $service): int
    {
        $path = $this->argument('file');
        try {
            if (!stream_is_local($path) || is_link($path) || !is_file($path) || filesize($path) > 4000000) {
                return self::FAILURE;
            }
            $data = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
            $result = $service->compare($data['original'], $data['currency'], $data['legs'], $data['contracts']);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Review rejected. No ledger entries changed.');

            return self::FAILURE;
        }
    }
}
