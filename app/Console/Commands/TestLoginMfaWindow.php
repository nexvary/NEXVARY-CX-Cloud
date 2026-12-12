<?php

namespace App\Console\Commands;

use App\Services\TestLoginMfa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TestLoginMfaWindow extends Command
{
    protected $signature = 'nexvary:test-login-mfa {action : start, finish or restore}';

    protected $description = 'Control the temporary browser login MFA pause on an isolated test installation';

    public function handle(): int
    {
        if (!TestLoginMfa::isolated()) {
            $this->error('Requires a testing or qa application on loopback or a reserved .test host.');

            return self::FAILURE;
        }

        $settings = DB::table('organization_settings')->where('key', TestLoginMfa::SETTING);
        $now = now('UTC');
        switch ($this->argument('action')) {
            case 'start':
                if (!$settings->insertOrIgnore([
                    'id' => Str::uuid(), 'key' => TestLoginMfa::SETTING, 'group' => 'security',
                    'type' => 'string', 'value' => 'active', 'created_at' => $now, 'updated_at' => $now,
                ])) {
                    $this->error('A recorded window already exists. Its deadline was preserved.');

                    return self::FAILURE;
                }
                $this->info('Test login MFA paused. Run finish when project testing is declared complete.');
                break;
            case 'finish':
                if ($settings->where('value', 'active')->update([
                    'value' => (string) $now->timestamp, 'updated_at' => $now,
                ]) !== 1) {
                    $this->error('No active testing period. No deadline changed.');

                    return self::FAILURE;
                }
                $this->info('Normal MFA resumes at '.$now->addMonthNoOverflow()->toIso8601String());
                break;
            case 'restore':
                $settings->delete();
                $this->info('Normal MFA restored.');
                break;
            default:
                return self::INVALID;
        }

        return self::SUCCESS;
    }
}
