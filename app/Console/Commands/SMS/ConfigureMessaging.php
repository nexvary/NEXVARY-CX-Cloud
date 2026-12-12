<?php

namespace App\Console\Commands\SMS;

use App\Services\SMS\TenantMessaging;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ConfigureMessaging extends Command
{
    protected $signature = 'nexvary:sms:configure {tenant}';

    protected $description = 'Read one tenant messaging policy as JSON from redirected standard input';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        if (!Str::isUuid($tenant) || stream_isatty(STDIN)) {
            $this->error('Supply an organization UUID and redirect a protected policy file.');

            return self::INVALID;
        }

        try {
            $raw = stream_get_contents(STDIN, 65537);
            if ($raw === false || strlen($raw) > 65536) {
                return self::INVALID;
            }
            TenantMessaging::store($tenant, json_decode($raw, true, 8, JSON_THROW_ON_ERROR));
        } catch (\Throwable) {
            $this->error('Unable to save policy. Check the organization, active senders, rates and keys.');

            return self::FAILURE;
        }
        $this->info('Organization messaging policy saved.');

        return self::SUCCESS;
    }
}
