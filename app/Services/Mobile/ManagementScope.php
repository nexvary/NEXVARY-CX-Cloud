<?php

namespace App\Services\Mobile;

use App\Models\User;
use App\Services\PBX\PbxMode;

enum ManagementScope: string
{
    // Only issued within an owner console exchange, never by a standalone pairing.
    public const OWNER_TOOLS = 'mobile.owner.tools';
    public const OWNER_SESSIONS = 'mobile.owner.sessions';

    case Console = 'console';
    case Extensions = 'extensions';
    case Trunks = 'trunks';
    case Organizations = 'organizations';
    case Devices = 'devices';
    case RingGroups = 'ring-groups';
    case Ivr = 'ivr';
    case SipProfiles = 'sip-profiles';
    case Provisioning = 'provisioning';
    case Calls = 'calls';
    case Recordings = 'recordings';
    case Sms = 'sms';
    case Billing = 'billing';
    case CallFlows = 'call-flows';
    case Fax = 'fax';
    case Queues = 'queues';
    case Voicemail = 'voicemail';

    /** @return list<self> Explicitly reviewed grants only. */
    public static function consoleScopes(User $user, bool $legacy = false): array
    {
        if (!$user->mfa_enabled || blank($user->mfa_secret) || !$user->hasAnyRole(['admin', 'superadmin'])) {
            return [];
        }
        if ($user->tenant_id === null) {
            return $user->isSystemOwner() ? [self::Devices, self::Organizations] : [];
        }

        $common = [self::Devices, self::Billing, self::Sms];

        return PbxMode::fusionPbx() ? $common : [
            ...$common, self::Extensions, self::Trunks, self::RingGroups, self::Ivr,
            self::SipProfiles, self::Provisioning, self::Calls, self::Recordings,
            self::Voicemail, self::CallFlows,
            ...($legacy ? [] : [self::Queues, self::Fax]),
        ];
    }

    /** Bind the QR and the resulting grant to the same account, tenant and access policy. */
    public static function consoleBinding(User $user, bool $legacy = false): string
    {
        return 'mobile.console.bound.'.hash('sha256', json_encode([
            $user->getKey(), $user->tenant_id, (int) $user->mfa_generation, $user->password,
            $user->getRoleNames()->sort()->values()->all(), self::consoleScopes($user, $legacy),
            ...($legacy ? [] : ['unified-v2']),
            ...($user->isSystemOwner() ? [self::OWNER_TOOLS, self::OWNER_SESSIONS] : []),
        ], JSON_THROW_ON_ERROR));
    }

    public static function consoleAbilities(User $user, bool $legacy = false): array
    {
        $scopes = self::consoleScopes($user, $legacy);
        if (!$scopes) {
            return [];
        }

        return ['mobile', self::Console->ability(), self::consoleBinding($user, $legacy),
            ...($user->isSystemOwner() ? [self::OWNER_TOOLS, self::OWNER_SESSIONS] : []),
            ...array_map(fn (self $scope) => $scope->ability(), $scopes)];
    }

    // Existing devices retain their exact signed-in policy until re-enrollment.
    public static function matchesConsole(User $user, array $abilities): bool
    {
        return in_array(self::Console->ability(), $abilities, true)
            && ($abilities === self::consoleAbilities($user)
                || $abilities === self::consoleAbilities($user, legacy: true));
    }

    public function ability(): string
    {
        if ($this === self::Sms) {
            return 'mobile.sms.send';
        }

        return $this === self::Recordings ? 'mobile.recordings.read' : 'mobile.'.$this->value.'.manage';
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
        return in_array($this, [self::RingGroups, self::Ivr, self::SipProfiles, self::Provisioning, self::Calls, self::Recordings, self::CallFlows, self::Voicemail, self::Queues, self::Fax], true);
    }

    public static function tenantPbxAbilities(): array
    {
        return array_map(fn (self $scope) => $scope->ability(), array_filter(self::cases(), fn (self $scope) => $scope->requiresTenantPbx()));
    }
}
