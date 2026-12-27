<?php

namespace App\Services\Billing;

class CurrencyService
{
    public function minorUnits(string $currency): int
    {
        return match (strtoupper($currency)) {
            'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF',
            'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
            'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
            'CLF', 'UYW' => 4,
            default => 2,
        };
    }

    /**
     * Format an amount string to the given decimal places for a currency.
     */
    public function format(string $amount, string $currency = 'USD', int $decimals = 6): string
    {
        // BCMath truncates at the requested scale. Add a signed half-unit first.
        $halfUnit = $decimals === 0 ? '0.5' : '0.'.str_repeat('0', $decimals).'5';
        return bcadd($amount, str_starts_with($amount, '-') ? '-'.$halfUnit : $halfUnit, $decimals);
    }

    /**
     * Convert an amount from one currency to another using a fixed rate.
     * Returns the amount unchanged when no conversion is needed.
     */
    public function convert(string $amount, string $from, string $to, string $rate = '1'): string
    {
        if ($from === $to) {
            return $amount;
        }

        return bcmul($amount, $rate, 10);
    }
}
