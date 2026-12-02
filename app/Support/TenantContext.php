<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class TenantContext
{
    public static function id(Request $request, string $message, bool $allowPlatform = true): string
    {
        $actor = $request->user();
        if ($actor->tenant_id !== null) {
            return $actor->tenant_id;
        }

        abort_unless($allowPlatform && $actor->isPlatformAdministrator() && $request->hasSession(), 403, $message);
        $selection = $request->session()->get('admin_selected_tenant_id');
        $active = Tenant::query()->where('status', 'active');
        if ($selection === null) {
            $available = $active->limit(2)->pluck('id');
            abort_unless($available->count() === 1, 403, $message);

            return $available->sole();
        }

        abort_unless(is_string($selection) && Str::isUuid($selection) && $active->whereKey($selection)->exists(), 403, $message);

        return $selection;
    }
}
