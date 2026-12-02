<?php

namespace App\Services\CRM;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class CrmTenant
{
    public static function id(Request $request, string $message): string
    {
        $actor = $request->user();
        if ($actor->tenant_id !== null) {
            return $actor->tenant_id;
        }

        abort_unless($actor->isPlatformAdministrator(), 403);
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
