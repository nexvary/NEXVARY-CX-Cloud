<?php

use App\Services\Billing\BridgeReconciliation;
use App\Services\Billing\SupplierTariffs;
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

it('does not charge setup or usage for an unbridged consultation leg', function () {
    $snapshot = (string) Str::uuid();
    $gateway = (string) Str::uuid();
    $consult = ['original' => $this->root, 'parent' => $this->legs[0]['id'], 'id' => (string) Str::uuid(),
        'gateway' => $gateway, 'snapshot' => $snapshot, 'kind' => 'consult', 'start' => 110,
        'answer' => 115, 'bridge' => 120, 'end' => 140, 'media_seconds' => 20];
    $terms = $this->terms + [$snapshot => ['currency' => 'GBP', 'gateway' => $gateway,
        'sell' => ['minute' => '1.00', 'setup' => '8.00', 'minimum' => 1, 'increment' => 1],
        'buy' => ['minute' => '0.50', 'setup' => '3.00', 'minimum' => 1, 'increment' => 1]]];

    $result = $this->engine->compare($this->root, 'GBP', [$this->legs[0], $consult], $terms);

    expect($result['legs'][$consult['id']]['seconds'])->toBe(0)
        ->and($result['legs'][$consult['id']]['sell'])->toBe('0.000000')
        ->and($result['legs'][$consult['id']]['buy'])->toBe('0.000000')
        ->and($result['totals']['retail'])->toBe('0.600000')
        ->and($result['totals']['wholesale'])->toBe('0.300000');
});

it('prices supplier legs with the gateway contract and keeps missing costs unknown', function () {
    $path = tempnam(sys_get_temp_dir(), 'supplier-');
    file_put_contents($path, "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n"
        .$this->legs[0]['gateway'].",44,GBP,0.30,0,1,1\n"
        .$this->legs[1]['gateway'].",44,GBP,0.45,0,1,1\n");
    try {
        $first = ['destination' => '+44222'] + $this->legs[0];
        $first['media_seconds'] = 60;
        $second = ['destination' => '+44222', 'parent' => $first['id'], 'kind' => 'transfer',
            'bridge' => 150, 'end' => 190, 'media_seconds' => 40] + $this->legs[1];
        // 10 seconds overlap is removed from retail, but supplier records retain each provider's actual duration.
        $contract = $this->terms;
        foreach ($contract as &$row) {
            unset($row['buy']);
        }
        unset($row);
        $service = new SupplierTariffs($path, 'GBP');
        $result = $this->engine->compare($this->root, 'GBP', [$second, $first], $contract, $service);

        expect($result['supplier_status'])->toBe('priced')
            ->and($result['legs'][$first['id']]['buy'])->toBe('0.300000')
            ->and($result['legs'][$second['id']]['seconds'])->toBe(30)
            ->and($result['legs'][$second['id']]['buy'])->toBe('0.300000')
            ->and($result['totals']['wholesale'])->toBe('0.600000');

        $unknown = $this->engine->compare($this->root, 'GBP', [$first], [
            $first['snapshot'] => ['currency' => 'GBP', 'gateway' => $first['gateway'],
                'sell' => ['minute' => '0.60', 'setup' => '0', 'minimum' => 1, 'increment' => 1]],
        ]);
        expect($unknown['supplier_status'])->toBe('not_configured')
            ->and($unknown['totals']['wholesale'])->toBeNull()
            ->and($unknown['totals']['gross'])->toBeNull();
    } finally {
        unlink($path);
    }
});

it('keeps the parent interval when a simultaneous transfer sorts first by UUID', function () {
    $first = ['id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'] + $this->legs[0];
    $next = ['id' => '00000000-0000-4000-8000-000000000001', 'parent' => $first['id'],
        'kind' => 'transfer', 'end' => 180, 'media_seconds' => 80] + $this->legs[1];
    $result = $this->engine->compare($this->root, 'GBP', [$next, $first, $next], $this->terms);
    expect($result['legs'][$first['id']]['seconds'])->toBe(60)
        ->and($result['legs'][$next['id']]['seconds'])->toBe(20)
        ->and($result['totals']['retail'])->toBe('1.000000')
        ->and($result['totals']['wholesale'])->toBe('0.400000');
});

it('limits an explicit failure fee to its own contract and side', function (string $cause) {
    $leg = ['kind' => 'failure', 'cause' => $cause, 'bridge' => 0, 'answer' => 0, 'media_seconds' => 0] + $this->legs[0];
    $totals = $this->engine->compare($this->root, 'GBP', [$leg, $leg], $this->terms)['totals'];
    expect($totals['retail'])->toBe('0.000000')
        ->and($totals['wholesale'])->toBe($cause === 'busy' ? '0.020000' : '0.000000');
    $immediate = ['end' => 100, 'media_seconds' => 0] + $this->legs[1];
    expect($this->engine->compare($this->root, 'GBP', [$immediate], $this->terms)['totals']['retail'])->toBe('0.000000');
})->with(['busy', 'rejected', 'no_answer', 'timeout', 'cancelled', 'network', 'gateway', 'authentication', 'early_media']);
