<?php

namespace App\Services\Billing;

use Illuminate\Support\Str;
use InvalidArgumentException;
use SplFileObject;

/** Independent supplier contract for one account and UTC statement day. */
final class SupplierTariffs
{
    private const HEADER = 'gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds';

    private array $rates = [];

    public function __construct(string $path, string $currency)
    {
        if ($path === '' || !stream_is_local($path) || !is_file($path) || is_link($path)
            || !is_readable($path) || filesize($path) > 16000000) {
            throw new InvalidArgumentException('Invalid local tariff file.');
        }
        $file = new SplFileObject($path, 'rb');
        $file->setMaxLineLen(512);
        if (rtrim($file->fgets(), "\r\n") !== self::HEADER) {
            throw new InvalidArgumentException('Expected '.self::HEADER);
        }
        $amount = '/^[0-9]{1,12}(?:\.[0-9]{1,6})?$/D';
        $count = 0;
        while (!$file->eof()) {
            $line = rtrim($file->fgets(), "\r\n");
            if ($line === '' && $file->eof()) {
                break;
            }
            $row = str_getcsv($line, ',', '"', '');
            $gateway = strtolower($row[0] ?? '');
            if (++$count > 50000 || count($row) !== 7 || ($gateway !== 'unassigned' && !Str::isUuid($gateway))
                || !preg_match('/^[0-9]{1,29}$/D', $row[1]) || $row[2] !== $currency
                || !preg_match($amount, $row[3]) || !preg_match($amount, $row[4])
                || !preg_match('/^[0-9]{1,6}$/D', $row[5]) || !preg_match('/^[1-9][0-9]{0,5}$/D', $row[6])
                || isset($this->rates[$gateway][$row[1]])) {
                throw new InvalidArgumentException('Invalid or duplicate tariff at row '.($count + 1));
            }
            $this->rates[$gateway][$row[1]] = [$row[3], $row[4], (int) $row[5], (int) $row[6]];
        }
        if (!$count) {
            throw new InvalidArgumentException('Empty tariff file.');
        }
    }

    public function fingerprint(): string
    {
        $rates = $this->rates;
        ksort($rates);
        foreach ($rates as &$prefixes) {
            ksort($prefixes);
        }

        return hash('sha256', json_encode($rates, JSON_THROW_ON_ERROR));
    }

    public function expected(?string $gateway, ?string $destination, int $seconds): ?string
    {
        if (!preg_match('/^\+?([0-9]{1,29})$/D', $destination ?? '', $digits) || $seconds < 0) {
            return null;
        }
        $rates = $this->rates[strtolower($gateway ?? 'unassigned')] ?? [];
        for ($prefix = $digits[1]; $prefix !== ''; $prefix = substr($prefix, 0, -1)) {
            if (!isset($rates[$prefix])) {
                continue;
            }
            if ($seconds === 0) {
                return '0.000000';
            }
            [$minute, $setup, $minimum, $step] = $rates[$prefix];
            // First minimum block, then whole additional increments. Round once in micro-units.
            $extra = max(0, $seconds - $minimum);
            $units = $minimum + intdiv($extra + $step - 1, $step) * $step;
            $product = bcmul(bcmul($minute, '1000000', 0), (string) $units, 0);
            $micros = bcdiv(bcadd($product, '30', 0), '60', 0);

            return bcadd($setup, bcdiv($micros, '1000000', 6), 6);
        }

        return null;
    }
}
