<?php

namespace App\Console\Commands\Billing;

use App\Models\Extension;
use App\Models\Tenant;
use App\Services\Billing\RatingEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class AffordableSeconds extends Command
{
    protected $signature = 'nexvary:billing:affordable-seconds {tenant} {extension} {destination}';
    protected $description = 'Estimate tariff-funded seconds under the configured cap without admitting a call';

    public function handle(RatingEngine $engine): int
    {
        $tenant = $this->argument('tenant');
        $extension = $this->argument('extension');
        $number = $this->argument('destination');
        if (!Str::isUuid($tenant) || !Str::isUuid($extension) || !preg_match('/^\+?[1-9][0-9]{1,14}$/D', $number)) {
            return self::INVALID;
        }
        $owner = Tenant::where('status', 'active')->findOrFail($tenant);
        $line = Extension::forTenant($tenant)->findOrFail($extension);
        $cap = (int) ($owner->settings['outbound_policy']['maximum_seconds'] ?? 0);
        $seconds = $engine->affordableSeconds($line, $number, $cap);
        if ($seconds === null) {
            $this->error('No active funding context, tariff or duration cap.');

            return self::FAILURE;
        }
        $this->line((string) $seconds);

        return self::SUCCESS;
    }
}
