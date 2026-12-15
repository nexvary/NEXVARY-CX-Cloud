<?php

use App\Services\Billing\RatingEngine;
use App\Services\Billing\CurrencyService;
use Tests\TestCase;

uses(TestCase::class);

function makeEngine(): RatingEngine
{
    return new RatingEngine(new CurrencyService());
}

function callPrivate(object $obj, string $method, array $args): mixed
{
    $ref = new \ReflectionMethod($obj, $method);
    return $ref->invoke($obj, ...$args);
}

it('computes billable seconds with 60s increments', function () {
    $engine = makeEngine();
    // 65 actual seconds, 60s billing increment → rounds up to 120s
    $result = callPrivate($engine, 'computeBillableSeconds', [65, 60, 0]);
    expect($result)->toBe(120);
});

it('respects minimum duration', function () {
    $engine = makeEngine();
    // 10 actual seconds, 6s increment → 12s billed, but minimum is 30s
    $result = callPrivate($engine, 'computeBillableSeconds', [10, 6, 30]);
    expect($result)->toBe(30);
});

it('computes amount with 6 decimal precision', function () {
    $engine = makeEngine();
    // 60s at $0.012000/min + $0.00 connection fee = $0.012000
    $result = callPrivate($engine, 'computeAmount', [60, '0.012000', '0.000000']);
    expect($result)->toBe('0.012000');
});

it('zero increment returns actual seconds unchanged', function () {
    $engine = makeEngine();
    $result = callPrivate($engine, 'computeBillableSeconds', [73, 0, 0]);
    expect($result)->toBe(73);
});

it('connection fee is added to call cost', function () {
    $engine = makeEngine();
    // 60s at $0.010000/min + $0.005000 connection fee = $0.015000
    $result = callPrivate($engine, 'computeAmount', [60, '0.010000', '0.005000']);
    expect($result)->toBe('0.015000');
});

it('rounds a half micro-unit using decimal arithmetic', function () {
    expect(callPrivate(makeEngine(), 'computeAmount', [1, '0.000030', '0.000000']))->toBe('0.000001')
        ->and(callPrivate(makeEngine(), 'computeAmount', [1, '0.000029', '0.000000']))->toBe('0.000000')
        ->and((new CurrencyService)->format('9007199254740993.000005'))->toBe('9007199254740993.000005');
});

it('prices synthetic minute boundaries without charging an unanswered call', function (int $seconds, int $units, string $amount) {
    $rate = ['billing_increment' => 60, 'minimum_duration' => 60,
        'rate_per_minute' => '0.012000', 'connection_fee' => '0.005000'];
    $quote = callPrivate(makeEngine(), 'price', [$rate, $seconds]);
    expect($quote['billable_seconds'])->toBe($units)
        ->and($quote['amount'])->toBe($amount);
})->with([
    [0, 0, '0.000000'], [1, 60, '0.017000'], [30, 60, '0.017000'],
    [59, 60, '0.017000'], [60, 60, '0.017000'], [61, 120, '0.029000'],
]);

it('reconciles interval quotes with an independent integer micro-unit calculator', function () {
    $engine = makeEngine();
    foreach ([[1, 1], [6, 30], [60, 60]] as [$step, $minimum]) {
        foreach ([1, 29, 30, 31, 12345, 999999] as $micros) {
            $rate = ['billing_increment' => $step, 'minimum_duration' => $minimum,
                'rate_per_minute' => sprintf('0.%06d', $micros), 'connection_fee' => '0.000017'];
            foreach ([0, 1, 5, 6, 7, 29, 30, 31, 59, 60, 61, 119, 120, 121, 3600] as $seconds) {
                $units = $seconds ? max($minimum, (int) ceil($seconds / $step) * $step) : 0;
                $amount = $units ? 17 + intdiv($units * $micros + 30, 60) : 0;
                $expected = sprintf('%d.%06d', intdiv($amount, 1000000), $amount % 1000000);
                $quote = callPrivate($engine, 'price', [$rate, $seconds]);
                expect($quote['billable_seconds'])->toBe($units)->and($quote['amount'])->toBe($expected);
            }
        }
    }
});
