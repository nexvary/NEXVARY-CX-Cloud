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
    case SipProfiles = 'sip-profiles';
    case Provisioning = 'provisioning';
    case Calls = 'calls';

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

    public function requiresTenantPbx(): bool
    {
        return in_array($this, [self::RingGroups, self::Ivr, self::SipProfiles, self::Provisioning, self::Calls], true);
    }

    public static function tenantPbxAbilities(): array
    {
        return array_map(fn (self $scope) => $scope->ability(), array_filter(self::cases(), fn (self $scope) => $scope->requiresTenantPbx()));
    }
}
