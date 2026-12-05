<?php

namespace App\Services\Operations;

use App\Models\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TenantDiagnostics
{
    public function snapshot(Tenant $tenant): array
    {
        $since = now()->subDay();
        $fax = DB::table('pbx_fax_jobs')->where('tenant_id', $tenant->id);
        $sms = DB::table('sms_messages as message')->join('sms_conversations as conversation', 'conversation.id', '=', 'message.conversation_id')
            ->where('conversation.tenant_id', $tenant->id)->where('message.direction', 'outbound');
        $workflows = DB::table('pbx_flow_publications as publication')->join('pbx_flows as flow', 'flow.id', '=', 'publication.pbx_flow_id')
            ->where('flow.tenant_id', $tenant->id);

        return [
            'collected_at' => now()->toIso8601String(),
            'fax' => $this->counts($fax, 'state', ['queued', 'dispatching', 'submitted', 'uncertain', 'failed'], 'updated_at', $since),
            'messaging' => $this->counts($sms, 'message.status', ['queued', 'sending', 'failed'], 'message.updated_at', $since),
            'workflows' => $this->counts($workflows, 'publication.state', ['pending', 'failed'], 'publication.updated_at', $since),
        ];
    }

    private function counts(Builder $query, string $state, array $states, string $updatedAt, \DateTimeInterface $since): array
    {
        $found = $query->whereIn($state, $states)
            ->where(fn (Builder $filter) => $filter->where($state, '<>', 'failed')->orWhere($updatedAt, '>=', $since))
            ->selectRaw("$state as status, count(*) as total")->groupBy($state)->pluck('total', 'status');

        return array_map(fn (string $value) => (int) $found->get($value, 0), array_combine($states, $states));
    }
}
