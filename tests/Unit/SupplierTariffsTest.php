<?php

use App\Services\Billing\SupplierTariffs;

it('rates the exact gateway and longest prefix independently in micro-units', function () {
    $path = tempnam(sys_get_temp_dir(), 'supplier');
    try {
        $gateway = '12345678-1234-4abc-9134-123456789012';
        file_put_contents($path, "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n"
            ."unassigned,12,GBP,0.000030,0.000001,0,1\n"
            ."$gateway,12,GBP,0.06,0.002,10,6\n"
            ."$gateway,1202,GBP,0.000029,0,1,1\n");
        $rates = new SupplierTariffs($path, 'GBP');
        expect($rates->expected(null, '+1202', 1))->toBe('0.000002')
            ->and($rates->expected($gateway, '+1202', 1))->toBe('0.000000')
            ->and($rates->expected($gateway, '121', 0))->toBe('0.000000')
            ->and($rates->expected($gateway, '121', 1))->toBe('0.012000')
            ->and($rates->expected($gateway, '121', 10))->toBe('0.012000')
            ->and($rates->expected($gateway, '121', 11))->toBe('0.018000')
            ->and($rates->expected($gateway, '121', 16))->toBe('0.018000')
            ->and($rates->expected($gateway, '121', 17))->toBe('0.024000')
            ->and($rates->expected($gateway, '1202x', 1))->toBeNull()
            ->and($rates->expected($gateway, '44', 1))->toBeNull();
    } finally {
        unlink($path);
    }
});

it('keeps legacy supplier blocks distinct from explicit elapsed contracts', function () {
    $path = tempnam(sys_get_temp_dir(), 'terms');
    try {
        $header = 'gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds';
        $row = 'unassigned,44,USD,0.60,0,30,60';
        file_put_contents($path, "$header\n$row\n");
        $legacy = new SupplierTariffs($path, 'USD');
        file_put_contents($path, "$header,rounding_policy\n$row,elapsed\n");
        $elapsed = new SupplierTariffs($path, 'USD');
        expect($elapsed->expected(null, '+44123', 31))->toBe('0.600000')
            ->and($legacy->expected(null, '+44123', 31))->toBe('0.900000')
            ->and($legacy->fingerprint())->not->toBe($elapsed->fingerprint());
        file_put_contents($path, "$header,rounding_policy\n$row,unknown\n");
        expect(fn () => new SupplierTariffs($path, 'USD'))->toThrow(InvalidArgumentException::class);
    } finally {
        unlink($path);
    }
});
