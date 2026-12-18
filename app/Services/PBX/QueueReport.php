<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class QueueReport
{
    // Only the member leg carries the caller's actual time in queue.
    public static function fields(Tenant $tenant, \SimpleXMLElement $vars, int $end): array
    {
        $full = (string) $vars->nexvary_queue_full !== '' && (string) $vars->cc_cancel_reason === 'FULL';
        if ((!$full && (string) $vars->cc_side !== 'member')
            || !preg_match('/\Anexvary-q-([a-f0-9-]{36})@(.+)\z/', rawurldecode((string) ($full ? $vars->nexvary_queue_full : $vars->cc_queue)), $match)
            || $match[2] !== $tenant->sipDomain() || !\Illuminate\Support\Str::isUuid($match[1])
            || !CallQueue::forTenant($tenant->id)->whereKey($match[1])->exists()) {
            return [];
        }
        if ($full) {
            return ['queue_id' => $match[1], 'queue_wait' => 0, 'queue_result' => 'full'];
        }
        $joined = (int) $vars->cc_queue_joined_epoch;
        $answer = (int) $vars->cc_queue_answered_epoch;
        $answered = $answer > 0 && (string) $vars->cc_agent_bridged === 'true';
        $left = $answered ? $answer : ((int) $vars->cc_queue_canceled_epoch ?: $end);
        if ($joined <= 0 || $left < $joined || $left > $end + 1) {
            return [];
        }

        $extra = [];
        if ($answered) {
            $stop = (int) $vars->cc_queue_terminated_epoch ?: $end;
            if ($stop >= $answer && $stop <= $end) {
                $extra['queue_talk'] = $stop - $answer;
            }
            $agent = rawurldecode((string) $vars->cc_agent);
            $prefix = "nx-q-{$match[1]}-";
            $id = substr($agent, strlen($prefix));
            if (str_starts_with($agent, $prefix) && \Illuminate\Support\Str::isUuid($id)
                && DB::table('call_queue_memberships')->where('tenant_id', $tenant->id)
                    ->where('call_queue_id', $match[1])->where('call_agent_id', $id)->exists()) {
                $extra['queue_agent_id'] = $id;
            }
        }

        return $extra + [
            'queue_id' => $match[1],
            'queue_wait' => $left - $joined,
            'queue_result' => $answered ? 'answered' : match ((string) $vars->cc_cancel_reason) {
                'TIMEOUT' => 'timeout',
                'NO_AGENT_TIMEOUT' => 'no_agent',
                default => 'abandoned',
            },
        ];
    }

    public static function talk(CallQueue $queue): array
    {
        $calls = DB::table('call_records')->where('call_records.tenant_id', $queue->tenant_id)->where('queue_id', $queue->id)
            ->where('ended_at', '>=', now()->subDay())->where('queue_result', 'answered');
        $mean = (clone $calls)->avg('queue_talk');

        return ['seconds' => $queue->sla_seconds ?? 20, 'mean' => $mean === null ? null : round($mean, 1),
            'agents' => $calls->join('call_agents as a', 'a.id', '=', 'queue_agent_id')
                ->where('a.tenant_id', $queue->tenant_id)->groupBy('a.id', 'a.name')
                ->selectRaw('a.name, COUNT(*) AS answered, ROUND(AVG(queue_talk), 1) AS talk,
                    ROUND(AVG(queue_wait), 1) AS wait,
                    ROUND(100.0 * SUM(CASE WHEN queue_wait <= ? THEN 1 ELSE 0 END) / COUNT(*), 1) AS sla',
                    [$queue->sla_seconds ?? 20])->orderBy('a.name')->get()];
    }

    public static function summary(CallQueue $queue): array
    {
        $row = DB::table('call_records')->where('call_records.tenant_id', $queue->tenant_id)->where('queue_id', $queue->id)
            ->where('ended_at', '>=', now()->subDay())
            ->selectRaw("COUNT(*) AS offered, AVG(queue_wait) AS mean_wait,
                COUNT(CASE WHEN queue_result = 'answered' THEN 1 END) AS answered,
                COUNT(CASE WHEN queue_result = 'abandoned' THEN 1 END) AS abandoned,
                COUNT(CASE WHEN queue_result = 'answered' AND queue_wait <= ? THEN 1 END) AS within_sla", [$queue->sla_seconds ?? 20])
            ->first();

        return [
            'answered' => (int) $row->answered,
            'missed' => $row->offered - $row->answered,
            'abandoned' => (int) $row->abandoned,
            'wait' => $row->offered ? round($row->mean_wait, 1) : null,
            'sla' => $row->offered ? round(100 * $row->within_sla / $row->offered, 1) : null,
        ];
    }
}
