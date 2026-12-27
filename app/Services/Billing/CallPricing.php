<?php

namespace App\Services\Billing;

use InvalidArgumentException;

final class CallPricing
{
    public const LIMIT = '999999999.999999';

    public static function seconds(int $actual, int $step, int $minimum, string $policy = 'elapsed'): int
    {
        if (!in_array($policy, ['elapsed', 'after_minimum'], true) || $step < 0 || $minimum < 0) {
            throw new InvalidArgumentException('Invalid tariff terms');
        }
        if ($actual <= 0) {
            return 0;
        }
        if ($actual < $minimum || !$step) {
            return max($actual, $minimum);
        }
        $base = $policy === 'after_minimum' ? $minimum : 0;
        if ($actual === $base) {
            return $base;
        }
        $blocks = intdiv($actual - $base - 1, $step) + 1;
        if ($blocks > intdiv(PHP_INT_MAX - $base, $step)) {
            throw new \OverflowException('Billable duration exceeds integer capacity');
        }

        return $base + $blocks * $step;
    }

    public static function amount(int $seconds, string $minute, string $setup): string
    {
        if ($seconds <= 0) {
            return '0.000000';
        }
        // Exact nonnegative six-place prices. Round only once, at half a micro-unit.
        $product = bcmul(bcmul($minute, '1000000', 0), (string) $seconds, 0);
        $micros = bcdiv(bcadd($product, '30', 0), '60', 0);

        return bcadd($setup, bcdiv($micros, '1000000', 6), 6);
    }

    public static function fits(string $amount): bool
    {
        return bccomp($amount, self::LIMIT, 6) <= 0 && bccomp($amount, '-'.self::LIMIT, 6) >= 0;
    }
}
