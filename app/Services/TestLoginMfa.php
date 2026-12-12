<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TestLoginMfa
{
    public const SETTING = 'security.test_login_mfa';
    public const SESSION = 'test_login_mfa_window';

    public static function isolated(?Request $request = null): bool
    {
        if (!app()->environment(['testing', 'qa']) || config('app.env') !== app()->environment()) {
            return false;
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host)
            && (in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true) || str_ends_with($host, '.test'))
            && ($request === null || $request->getHost() === $host);
    }

    public static function current(Request $request): ?string
    {
        if (!self::isolated($request)) {
            return null;
        }

        $window = DB::table('organization_settings')->where('key', self::SETTING)->first(['id', 'value']);
        if (!$window || ($window->value !== 'active' && !self::inGracePeriod($window->value))) {
            return null;
        }

        return $window->id;
    }

    private static function inGracePeriod(?string $ended): bool
    {
        if (!is_string($ended) || !preg_match('/\A[1-9][0-9]{9}\z/', $ended)) {
            return false;
        }

        $now = now('UTC');

        return (int) $ended <= $now->timestamp
            && $now->lt($now->copy()->setTimestamp((int) $ended)->addMonthNoOverflow());
    }
}
