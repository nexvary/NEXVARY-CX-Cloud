<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditRetentionController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $tenantId = TenantContext::id($request, __('audit.tenant'));
        $data = $request->validate(['hold' => ['required', 'boolean'], 'days' => ['required', 'integer', 'min:30', 'max:3650']]);
        $policy = ['hold' => (bool) $data['hold'], 'days' => (int) $data['days']];

        DB::transaction(function () use ($request, $tenantId, $policy): void {
            $tenant = Tenant::where('status', 'active')->lockForUpdate()->findOrFail($tenantId);
            $old = ['hold' => $tenant->audit_details_hold, 'days' => $tenant->audit_details_days];
            if ($old === $policy) {
                return;
            }

            $tenant->audit_details_hold = $policy['hold'];
            $tenant->audit_details_days = $policy['days'];
            $tenant->save();

            DB::table('audit_logs')->insert([
                'id' => Str::uuid()->toString(),
                'tenant_id' => $tenant->id,
                'user_id' => $request->user()->id,
                'model_type' => Tenant::class,
                'model_id' => $tenant->id,
                'action' => $policy['hold'] ? 'audit.details.hold' : 'audit.details.retention_started',
                'old_values' => json_encode($old, JSON_THROW_ON_ERROR),
                'new_values' => json_encode($policy, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return to_route('admin.show', 'security');
    }
}
