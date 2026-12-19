<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class TenantContext
{
    public static function id(Request $request, string $message, bool $allowPlatform = true): string
    {
        $tenantId = self::selectedId($request, $allowPlatform);
        abort_if($tenantId === null, 403, $message);

        return $tenantId;
    }

    public static function selectedId(Request $request, bool $allowPlatform = true): ?string
    {
        $actor = $request->user();
        if ($actor?->tenant_id !== null) {
            return $actor->tenant_id;
        }

        if (!$allowPlatform || !$actor?->isPlatformAdministrator() || !$request->hasSession()) {
            return null;
        }

        $selection = $request->session()->get('admin_selected_tenant_id');
        $active = Tenant::query()->where('status', 'active');
        if ($selection === null) {
            $available = $active->limit(2)->pluck('id');

            return $available->count() === 1 ? $available->sole() : null;
        }

        return is_string($selection) && Str::isUuid($selection) && $active->whereKey($selection)->exists()
            ? $selection : null;
    }
}
