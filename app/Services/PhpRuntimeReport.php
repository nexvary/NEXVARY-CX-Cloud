<?php

namespace App\Services;

use Symfony\Component\Process\Process;

final class PhpRuntimeReport
{
    public static function report(): array
    {
        $series = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $support = ['8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31'][$series] ?? null;
        $report = [
            'version' => PHP_VERSION, 'sapi' => PHP_SAPI, 'support' => $support,
            'warning' => $support === null || now()->addMonths(6)->toDateString() >= $support,
            'installed' => null, 'candidate' => null,
        ];
        if (PHP_SAPI !== 'fpm-fcgi' || !is_executable('/usr/bin/apt-cache')) {
            return $report;
        }

        try {
            // Local package indexes only. Do not refresh or modify packages from a web request.
            $process = new Process(['/usr/bin/apt-cache', 'policy', "php$series-fpm"], '/', ['LC_ALL' => 'C']);
            $process->setTimeout(2)->mustRun();
            foreach (['Installed', 'Candidate'] as $label) {
                if (preg_match("/^ +$label: ([0-9][a-zA-Z0-9.:+~-]{0,125})$/m", $process->getOutput(), $matches)) {
                    $report[strtolower($label)] = $matches[1];
                }
            }
        } catch (\Throwable) {
            // Missing APT data must never hide the update controls.
        }

        return $report;
    }
}
