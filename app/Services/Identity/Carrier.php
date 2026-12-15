<?php

namespace App\Services\Identity;

use App\Models\Trunk;

final class Carrier
{
    // The adapter must have a reviewed bridge profile before it can be selected.
    public static function adapter(Trunk $gateway): ?string
    {
        return match (strtolower((string) ($gateway->preset_key ?: $gateway->provider))) {
            'telnyx' => 'Telnyx',
            default => null,
        };
    }

    public static function country(string $number): ?string
    {
        // Only an unambiguous, reviewed numbering plan may supply a country predicate.
        return preg_match('/^\+?201[0125][0-9]{8}$/D', $number) ? 'EG' : null;
    }
}
