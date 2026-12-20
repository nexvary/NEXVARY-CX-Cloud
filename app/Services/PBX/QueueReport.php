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
        // Retain the base CDR but never attribute an ambiguous leg to an agent or SLA.
        foreach (['cc_side', 'cc_queue', 'nexvary_queue_full', 'cc_cancel_reason', 'cc_agent',
            'cc_agent_bridged', 'cc_queue_joined_epoch', 'cc_queue_answered_epoch',
            'cc_queue_canceled_epoch', 'cc_queue_terminated_epoch'] as $field) {
            if (count($vars->{$field}) > 1) {
                return [];
            }
        }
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

    /** Called only for a newly inserted authenticated CDR, in the same transaction. */
    public static function requestCallback(Tenant $tenant, \SimpleXMLElement $vars, array $record): void
    {
        if (($record['queue_result'] ?? null) !== 'abandoned' || $record['phone_private']
            || count($vars->cc_exit_key) !== 1 || count($vars->cc_cancel_reason) !== 1
            || count($vars->caller_id_number) !== 1 || count($vars->nexvary_callback_prompt) !== 1
            || count($vars->cc_agent_bridged) > 1 || count($vars->cc_queue) !== 1
            || $record['direction'] !== 'inbound' || (string) $vars->cc_cancel_reason !== 'EXIT_WITH_KEY'
            || (string) $vars->cc_exit_key !== '9' || (string) $vars->cc_agent_bridged === 'true'
            || !preg_match('/^\+?[0-9]{1,20}$/D', rawurldecode((string) $vars->nexvary_inbound_did))
            || !preg_match('/^\+?[0-9]{7,15}$/D', $record['caller_id_number'])
            || $record['caller_id_number'] !== rawurldecode((string) $vars->caller_id_number)) {
            return;
        }

        $queue = CallQueue::forTenant($tenant->id)->lockForUpdate()->find($record['queue_id']);
        if (!$queue?->enabled || !$queue->acceptsCallbackKey($tenant->fresh())
            || (string) $vars->nexvary_callback_prompt !== $queue->welcome_sound) {
            return;
        }
        $destination = $record['caller_id_number'];
        if (DB::table('queue_callbacks')->where('tenant_id', $tenant->id)->where('queue_id', $queue->id)
            ->where('destination', $destination)->whereNull('completed_at')->exists()) {
            return;
        }
        DB::table('queue_callbacks')->insertOrIgnore([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id,
            'queue_id' => $queue->id, 'destination' => $destination, 'due_at' => now()->addMinute()->toIso8601String(),
        ]);
    }

    public static function talk(CallQueue $queue): array
    {
        $calls = DB::table('call_records')->where('call_records.tenant_id', $queue->tenant_id)->where('queue_id', $queue->id)
            ->where('ended_at', '>=', now()->subDay())->where('queue_result', 'answered');
        $means = (clone $calls)->selectRaw('AVG(queue_talk) AS talk, AVG(queue_wait) AS asa')->first();

        return ['seconds' => $queue->sla_seconds ?? 20, 'mean' => $means->talk === null ? null : round($means->talk, 1),
            'asa' => $means->asa === null ? null : round($means->asa, 1),
            'agents' => $calls->join('call_agents as a', 'a.id', '=', 'queue_agent_id')
                ->where('a.tenant_id', $queue->tenant_id)->groupBy('a.id', 'a.name')
                ->selectRaw('a.name, COUNT(*) AS answered, ROUND(AVG(queue_talk), 1) AS talk,
                    ROUND(AVG(queue_wait), 1) AS wait,
                    ROUND(100.0 * SUM(CASE WHEN queue_wait <= ? THEN 1 ELSE 0 END) / COUNT(*), 1) AS sla',
                    [$queue->sla_seconds ?? 20])->orderBy('a.name')->get()];
    }

    public static function history(CallQueue $queue, string $interval): array
    {
        $monthly = $interval === 'month';
        $end = now('UTC');
        $start = $monthly ? $end->copy()->startOfMonth()->subMonths(11) : $end->copy()->startOfDay()->subDays(30);
        $length = $monthly ? 7 : 10;
        $rows = DB::table('call_records')->where('tenant_id', $queue->tenant_id)->where('queue_id', $queue->id)
            ->whereBetween('ended_at', [$start, $end])
            ->selectRaw("substr(CAST(ended_at AS TEXT), 1, {$length}) AS period, COUNT(*) AS offered,
                COUNT(CASE WHEN queue_result = 'answered' THEN 1 END) AS answered,
                AVG(CASE WHEN queue_result = 'answered' THEN queue_wait END) AS asa,
                COUNT(CASE WHEN queue_result = 'answered' AND queue_wait <= ? THEN 1 END) AS within_sla",
                [$queue->sla_seconds ?? 20])->groupBy('period')->get()->keyBy('period');

        $history = [];
        while ($start <= $end) {
            $label = $start->format($monthly ? 'Y-m' : 'Y-m-d');
            $row = $rows->get($label);
            $offered = (int) ($row->offered ?? 0);
            $answered = (int) ($row->answered ?? 0);
            $history[] = ['period' => $label, 'answered' => $answered, 'missed' => $offered - $answered,
                'asa' => isset($row->asa) ? round($row->asa, 1) : null,
                'sla' => $offered ? round(100 * $row->within_sla / $offered, 1) : null];
            $monthly ? $start->addMonth() : $start->addDay();
        }

        return $history;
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
