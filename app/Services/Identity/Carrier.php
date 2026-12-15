<?php

namespace App\Services\Identity;

use App\Models\Trunk;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

final class Carrier
{
    public const PROFILES = [
        'Telnyx'=>['identity'=>'PAI','inventory'=>'active-did','privacy'=>'EG-mobile','enabled'=>true],
        'Twilio'=>['identity'=>'owned-or-verified'],
        'VoIP.ms'=>['identity'=>'owned-or-verified'],
        'DIDWW'=>['identity'=>'trunk-allowlist'],
        'Vonage'=>['identity'=>'PAI-From'],
        'Bandwidth'=>['destination'=>'E164'],
        'Flowroute'=>['display'=>'CNAM'],
        'Wavix'=>[], 'QuestBlue'=>['identity'=>'From'], 'Sinch'=>[], 'Generic SIP'=>[],
    ];

    public static function capabilities(string $name): array
    {
        return (self::PROFILES[$name] ?? []) + ['enabled'=>false,'field'=>false,'identity'=>null,
            'inventory'=>null,'privacy'=>null,'display'=>null,'destination'=>null,'providerCdr'=>null];
    }

    public static function adapter(Trunk $gateway): ?string
    {
        $key = strtolower((string) ($gateway->preset_key ?: $gateway->provider));
        foreach (self::PROFILES as $name=>$profile) {
            if ($key === strtolower($name) && !empty($profile['enabled'])) {
                return $name;
            }
        }
        return null;
    }

    public static function destination(string $input, ?string $region = null): ?array
    {
        if (!preg_match('/\A\+?[0-9]{6,15}\z/', $input)
            || ($region !== null && !preg_match('/\A[A-Z]{2}\z/', $region))) {
            return null;
        }
        $util = PhoneNumberUtil::getInstance();
        $number = $region === null ? '+'.ltrim($input,'+') : $input;
        try {
            $parsed = $util->parse($number, $region);
        } catch (NumberParseException) {
            return null;
        }
        $cc = $util->getRegionCodeForNumber($parsed);
        $normalized = $util->format($parsed, PhoneNumberFormat::E164);
        if (!$cc || $cc === '001' || !$util->isValidNumberForRegion($parsed,$cc)
            || (str_starts_with($number,'+') && $normalized !== $number)
            || (!str_starts_with($number,'+') && $cc !== $region)) {
            return null;
        }
        $type = $util->getNumberType($parsed);
        return ['e164'=>$normalized,'country'=>$cc,'type'=>$type->name,
            'countryGroup'=>match ($cc) {
                'AE','BH','KW','OM','QA','SA'=>'GCC',
                'AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT',
                'NL','PL','PT','RO','SK','SI','ES','SE','IS','LI','NO'=>'EEA',
                default=>null,
            },
            'privateCandidate'=>$cc === 'EG' && $type === PhoneNumberType::MOBILE
                && preg_match('/^\+201[0125][0-9]{8}$/D',$normalized) === 1];
    }

    public static function rejection(string $name, int $code, ?string $reason): ?string
    {
        return $name === 'Telnyx' && $code === 403 && $reason === 'D35' ? 'invalid_origin' : null;
    }
}
