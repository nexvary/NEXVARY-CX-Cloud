<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class VerifyClient extends Command
{
    protected $signature = 'nexvary:verify:client {tenant} {--disable}';
    protected $description = 'Set a dedicated email verification credential from private stdin or disable the client';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        if (!Str::isUuid($tenant) || !Tenant::query()->whereKey($tenant)->exists()) {
            return self::INVALID;
        }
        $key = 'verify.email.v1.'.$tenant;
        if ($this->option('disable')) {
            DB::table('organization_settings')->where('key', $key)->delete();

            return self::SUCCESS;
        }
        if (stream_isatty(STDIN)) {
            return self::INVALID;
        }
        $input = rtrim((string) stream_get_contents(STDIN, 67), "\r\n");
        if (!preg_match('/\A[0-9a-f]{64}\z/', $input)) {
            return self::INVALID;
        }
        DB::table('organization_settings')->upsert([[
            'id' => Str::uuid(), 'key' => $key, 'group' => 'verify', 'type' => 'digest',
            'value' => hash('sha256', $input), 'created_at' => now(), 'updated_at' => now(),
        ]], ['key'], ['value', 'updated_at']);

        return self::SUCCESS;
    }
}
