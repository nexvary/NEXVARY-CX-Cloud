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

    private bool $dated;

    public function __construct(string $path, string $currency)
    {
        if ($path === '' || !stream_is_local($path) || !is_file($path) || is_link($path)
            || !is_readable($path) || filesize($path) > 16000000) {
            throw new InvalidArgumentException('Invalid local tariff file.');
        }
        $file = new SplFileObject($path, 'rb');
        $file->setMaxLineLen(512);
        $header = rtrim($file->fgets(), "\r\n");
        $this->dated = $header === self::HEADER.',rounding_policy,from_utc,until_utc';
        $explicit = $this->dated || $header === self::HEADER.',rounding_policy';
        if (!$explicit && $header !== self::HEADER) {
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
            if (++$count > 50000 || count($row) !== ($this->dated ? 10 : ($explicit ? 8 : 7))
                || ($explicit && !in_array($row[7], ['elapsed', 'after_minimum'], true)) || ($gateway !== 'unassigned' && !Str::isUuid($gateway))
                || !preg_match('/^[0-9]{1,29}$/D', $row[1]) || $row[2] !== $currency
                || !preg_match($amount, $row[3]) || !preg_match($amount, $row[4])
                || !preg_match('/^[0-9]{1,6}$/D', $row[5]) || !preg_match('/^[1-9][0-9]{0,5}$/D', $row[6])
                || (!$this->dated && isset($this->rates[$gateway][$row[1]]))) {
                throw new InvalidArgumentException('Invalid or duplicate tariff at row '.($count + 1));
            }
            if ($this->dated) {
                $from = self::utcDay($row[8]);
                $until = self::utcDay($row[9]);
                if ($until <= $from || isset($this->rates[$gateway][$row[1]][$from])) {
                    throw new InvalidArgumentException('Invalid or repeated effective date.');
                }
                $this->rates[$gateway][$row[1]][$from] = [$row[3], $row[4], (int) $row[5], (int) $row[6], $row[7], $until];
                continue;
            }
            $this->rates[$gateway][$row[1]] = [$row[3], $row[4], (int) $row[5], (int) $row[6]];
            if ($explicit) {
                $this->rates[$gateway][$row[1]][] = $row[7];
            }
        }
        if ($this->dated) {
            foreach ($this->rates as &$prefixes) {
                foreach ($prefixes as &$versions) {
                    ksort($versions);
                    $end = null;
                    foreach ($versions as $start => $terms) {
                        if ($end !== null && $start < $end) {
                            throw new InvalidArgumentException('Overlapping supplier contracts.');
                        }
                        $end = $terms[5];
                    }
                }
                unset($versions);
            }
            unset($prefixes);
        }
        if (!$count) {
            throw new InvalidArgumentException('Empty tariff file.');
        }
    }

    private static function utcDay(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Expected a UTC calendar date.');
        }

        return $value;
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

    public function expected(?string $gateway, ?string $destination, int $seconds, ?string $utcDay = null): ?string
    {
        if (!preg_match('/^\+?([0-9]{1,29})$/D', $destination ?? '', $digits) || $seconds < 0) {
            return null;
        }
        if ($this->dated) {
            $utcDay = self::utcDay($utcDay ?? '');
        }
        $rates = $this->rates[strtolower($gateway ?? 'unassigned')] ?? [];
        for ($prefix = $digits[1]; $prefix !== ''; $prefix = substr($prefix, 0, -1)) {
            if (!isset($rates[$prefix])) {
                continue;
            }
            $terms = $rates[$prefix];
            if ($this->dated) {
                $active = null;
                foreach ($terms as $from => $version) {
                    if ($from > $utcDay) {
                        break;
                    }
                    if ($utcDay < $version[5]) {
                        $active = $version;
                        break;
                    }
                }
                if ($active === null) {
                    continue;
                }
                $terms = $active;
            }
            if ($seconds === 0) {
                return '0.000000';
            }
            [$minute, $setup, $minimum, $step] = $terms;
            // Seven-column historical contracts always used an initial minimum block.
            $policy = $terms[4] ?? 'after_minimum';
            $units = CallPricing::seconds($seconds, $step, $minimum, $policy);

            return CallPricing::amount($units, $minute, $setup);
        }

        return null;
    }
}
