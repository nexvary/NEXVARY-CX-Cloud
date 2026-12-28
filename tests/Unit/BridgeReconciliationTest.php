<?php

use App\Services\Billing\BridgeReconciliation;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->engine = new BridgeReconciliation();
    $this->terms = [];
    $this->legs = [];
    $this->root = (string) Str::uuid();
    $this->baseLeg = ['original' => $this->root, 'parent' => $this->root, 'start' => 90, 'answer' => 95,
        'bridge' => 100, 'end' => 160, 'media_seconds' => 60, 'kind' => 'bridge'];
    foreach (['0.60', '1.20'] as $i => $price) {
        $version = (string) Str::uuid();
        $gateway = (string) Str::uuid();
        $rate = ['minute' => $price, 'setup' => '0', 'minimum' => 1, 'increment' => 1];
        $this->terms[$version] = ['currency' => 'GBP', 'gateway' => $gateway, 'sell' => $rate,
            'buy' => ['minute' => '0.30', 'failure' => ['busy' => '0.02']] + $rate];
        $this->legs[$i] = ['gateway' => $gateway, 'snapshot' => $version, 'id' => (string) Str::uuid()] + $this->baseLeg;
    }
});

it('reconstructs transferred time, ignores consults, deduplicates replays and excludes ringing', function () {
    $first = $this->legs[0];
    $next = ['parent' => $first['id'], 'kind' => 'transfer', 'bridge' => 150, 'end' => 190, 'media_seconds' => 40] + $this->legs[1];
    $consult = ['kind' => 'consult', 'id' => (string) Str::uuid(), 'bridge' => 120, 'media_seconds' => 40] + $first;
    $result = $this->engine->compare($this->root, 'GBP', [$next, $first, $first, $consult], $this->terms);
    expect($result)->toBe($this->engine->compare($this->root, 'GBP', [$first, $consult, $next], $this->terms))
        ->and($result['legs'][$next['id']]['seconds'])->toBe(30)
        ->and($result['legs'][$consult['id']]['seconds'])->toBe(0)
        ->and($result['totals']['retail'])->toBe('1.200000')
        ->and($result['totals']['wholesale'])->toBe('0.450000');
    foreach ([['media_seconds' => 35], ['parent' => $next['id']], ['gateway' => $first['gateway']]] as $bad) {
        expect(fn () => $this->engine->compare($this->root, 'GBP', [$first, $bad + $next], $this->terms))->toThrow(InvalidArgumentException::class);
    }
});

it('limits an explicit failure fee to its own contract and side', function (string $cause) {
    $leg = ['kind' => 'failure', 'cause' => $cause, 'bridge' => 0, 'answer' => 0, 'media_seconds' => 0] + $this->legs[0];
    $totals = $this->engine->compare($this->root, 'GBP', [$leg, $leg], $this->terms)['totals'];
    expect($totals['retail'])->toBe('0.000000')
        ->and($totals['wholesale'])->toBe($cause === 'busy' ? '0.020000' : '0.000000');
    $immediate = ['end' => 100, 'media_seconds' => 0] + $this->legs[1];
    expect($this->engine->compare($this->root, 'GBP', [$immediate], $this->terms)['totals']['retail'])->toBe('0.000000');
})->with(['busy', 'rejected', 'no_answer', 'timeout', 'cancelled', 'network', 'gateway', 'authentication', 'early_media']);
