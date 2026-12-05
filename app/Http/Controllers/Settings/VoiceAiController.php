<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\VoiceAi\VoiceAiPolicy;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class VoiceAiController extends Controller
{
    public function index(Request $request, VoiceAiPolicy $policy): Response
    {
        $tenant = $this->activeTenant($request)->firstOrFail();

        return Inertia::render('VoiceAi/Index', ['policy' => $policy->forTenant($tenant->id)]);
    }

    public function update(Request $request, VoiceAiPolicy $policy): RedirectResponse
    {
        $data = $request->validate([
            'opted_in' => ['required', 'boolean'],
            'monthly_limit_cents' => ['required', 'integer', 'min:0', 'max:1000000'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        $new = [
            'opted_in' => (bool) $data['opted_in'],
            'monthly_limit_cents' => (int) $data['monthly_limit_cents'],
            'retention_days' => (int) $data['retention_days'],
        ];

        DB::transaction(function () use ($request, $policy, $new): void {
            $tenant = $this->activeTenant($request)->lockForUpdate()->firstOrFail();
            $previous = $policy->forTenant($tenant->id);
            if ($previous === $new) {
                return;
            }
            DB::table('voice_ai_policies')->updateOrInsert(['tenant_id' => $tenant->id], $new);
            DB::table('audit_logs')->insert([
                'id' => Str::uuid()->toString(),
                'tenant_id' => $tenant->id,
                'user_id' => $request->user()->id,
                'model_type' => Tenant::class,
                'model_id' => $tenant->id,
                'action' => 'voice_ai.policy.updated',
                'old_values' => json_encode($previous, JSON_THROW_ON_ERROR),
                'new_values' => json_encode($new, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return to_route('voice-ai')->with('success', __('voice_ai.saved'));
    }

    private function activeTenant(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        return Tenant::where('status', 'active')->whereKey(TenantContext::id($request, __('voice_ai.tenant')));
    }
}
