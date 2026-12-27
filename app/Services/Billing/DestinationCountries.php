<?php

namespace App\Services\Billing;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DestinationCountries
{
    // Explicit billing zones. Never infer US or Canada from a bare NANP code.
    public const PREFIXES = [
        'BS' => '1242', 'BB' => '1246', 'BM' => '1441', 'AG' => '1268', 'GD' => '1473',
        'KW' => '965', 'SA' => '966', 'AE' => '971', 'BH' => '973', 'QA' => '974',
        'OM' => '968', 'JO' => '962', 'LB' => '961', 'SY' => '963', 'IQ' => '964',
        'YE' => '967', 'PS' => '970', 'EG' => '20', 'MA' => '212', 'TN' => '216',
        'DZ' => '213', 'LY' => '218', 'SD' => '249', 'TR' => '90', 'IN' => '91',
        'PK' => '92', 'BD' => '880', 'PH' => '63', 'GB' => '44', 'DE' => '49',
        'FR' => '33', 'ES' => '34', 'NL' => '31', 'CH' => '41', 'AT' => '43',
        'JP' => '81', 'CN' => '86', 'BR' => '55', 'ZA' => '27', 'MX' => '52',
    ];

    public static function matchCharge(): Builder
    {
        $rows = [];
        $bindings = [];
        foreach (self::PREFIXES as $country => $prefix) {
            $rows[] = '(?::text, ?::text)';
            array_push($bindings, $country, $prefix);
        }

        // Only canonical international forms are safe to classify without tenant dial rules.
        return DB::query()->fromRaw('(VALUES '.implode(',', $rows).') AS zones(iso, prefix)', $bindings)
            ->select('iso')
            ->whereRaw("charge.destination ~ '^([+]|00)[1-9][0-9]{1,14}$'")
            ->whereRaw("regexp_replace(charge.destination, '^([+]|00)', '') LIKE zones.prefix || '_%'")
            ->orderByRaw('length(zones.prefix) DESC')->limit(1);
    }
}
