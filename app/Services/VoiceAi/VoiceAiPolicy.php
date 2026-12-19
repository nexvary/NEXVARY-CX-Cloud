<?php

namespace App\Services\VoiceAi;

use Illuminate\Support\Facades\DB;

class VoiceAiPolicy
{
    public function forTenant(string $tenantId): array
    {
        $policy = DB::table('voice_ai_policies')->where('tenant_id', $tenantId)->first();

        return [
            'opted_in' => (bool) ($policy->opted_in ?? false),
            'monthly_limit_cents' => (int) ($policy->monthly_limit_cents ?? 0),
            'retention_days' => (int) ($policy->retention_days ?? 30),
        ];
    }
}
