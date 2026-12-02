<?php

namespace App\Services\Mobile;

enum ManagementScope: string
{
    case Extensions = 'extensions';
    case Trunks = 'trunks';
    case Organizations = 'organizations';
    case Devices = 'devices';
    case RingGroups = 'ring-groups';
    case Ivr = 'ivr';

    public function ability(): string
    {
        return 'mobile.'.$this->value.'.manage';
    }

    public function pairingAbility(): string
    {
        return 'mobile.pair.'.$this->value;
    }

    public static function abilities(): array
    {
        return array_map(fn (self $scope) => $scope->ability(), self::cases());
    }
}
