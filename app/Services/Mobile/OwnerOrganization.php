<?php

namespace App\Services\Mobile;

use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\PbxMode;
use Illuminate\Http\Request;

final class OwnerOrganization
{
    public static function allowed(User $user): bool
    {
        return $user->isSystemOwner() && $user->tokenHasExplicitAbility(ManagementScope::OWNER_TOOLS)
            && ManagementScope::matchesConsole($user, $user->currentAccessToken()->abilities);
    }

    private static function context(User $user, Tenant $tenant): string
    {
        $binding = [$user->currentAccessToken()->getKey(), $tenant->id, (int) $tenant->access_generation, PbxMode::fusionPbx()];

        return $tenant->id.'.'.hash_hmac('sha256', json_encode($binding, JSON_THROW_ON_ERROR), config('app.key'));
    }

    public static function choices(User $user): array
    {
        if (!self::allowed($user)) {
            return [];
        }

        return Tenant::where('status', 'active')->orderBy('name')->get(['name', 'id', 'access_generation'])
            ->map(fn (Tenant $tenant) => ['name' => $tenant->name, 'context' => self::context($user, $tenant)])->all();
    }

    public static function scoped(Request $request): ?User
    {
        $owner = $request->user();
        $selection = $request->header('X-CX-Organization', '');
        if (!self::allowed($owner) || !preg_match('/\A([a-f0-9-]{36})\.[a-f0-9]{64}\z/', $selection, $match)
            || !\Illuminate\Support\Str::isUuid($match[1])) {
            return null;
        }
        $tenant = Tenant::where('status', 'active')->find($match[1]);
        if (!$tenant || !hash_equals(self::context($owner, $tenant), $selection)) {
            return null;
        }

        // Project only this request into the selected organization. Never persist a reassignment.
        $actor = clone $owner;
        $actor->tenant_id = $tenant->id;
        $token = clone $owner->currentAccessToken();
        $token->abilities = ['mobile'];
        $legacy = $owner->currentAccessToken()->abilities === ManagementScope::consoleAbilities($owner, legacy: true);
        foreach (ManagementScope::consoleScopes($actor, $legacy) as $scope) {
            if ($scope !== ManagementScope::Devices) {
                $token->abilities = [...$token->abilities, $scope->ability()];
            }
        }

        return $actor->withAccessToken($token);
    }
}
