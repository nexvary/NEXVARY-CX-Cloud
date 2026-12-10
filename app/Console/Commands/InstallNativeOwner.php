<?php

namespace App\Console\Commands;

use App\Services\Install\NativeOwnerInstallation;
use Illuminate\Console\Command;

class InstallNativeOwner extends Command
{
    protected $signature = 'nexvary:install-native-owner';

    protected $description = 'Provision the standalone first owner using a local installer credential on standard input';

    public function handle(NativeOwnerInstallation $installation): int
    {
        $input = fgets(STDIN, 67);
        if (!is_string($input) || !preg_match('/\A[0-9a-f]{64}\n\z/', $input)) {
            $this->error('The local installer credential is invalid.');

            return self::FAILURE;
        }

        if (!$installation->provision(substr($input, 0, 64))) {
            $this->error('The native owner could not be provisioned. Existing credentials were preserved.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
