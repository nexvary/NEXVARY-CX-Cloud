<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Tenant;
use Illuminate\Support\Str;

final class QueueSnapshot
{
    public function __construct(private readonly FreeSwitchService $switch) {}

    public function read(CallQueue $queue, bool $includeAgents = false): array
    {
        PbxMode::requireLocalManagement();
        abort_unless($queue->enabled && $queue->usesManagedAgents() && Str::isUuid($queue->id), 409);
        $domain = Tenant::findOrFail($queue->tenant_id)->sipDomain();
        abort_unless(preg_match('/\A[a-zA-Z0-9._-]{1,253}\z/D', $domain), 503);
        $name = "nexvary-q-{$queue->id}@{$domain}";
        $stats = $this->counts($name);
        if ($includeAgents) {
            $stats += $this->agentCounts($queue, $name);
        }

        return $stats;
    }

    private function rows(string $section, string $name, array $columns): \Generator
    {
        $result = $this->switch->api("callcenter_config queue list {$section} {$name}");
        abort_unless(is_string($result) && strlen($result) <= 2097152, 503);

        $lines = preg_split('/\r?\n/', trim($result), -1, PREG_SPLIT_NO_EMPTY);
        abort_unless(array_pop($lines) === '+OK', 503);
        if (!$lines) {
            return;
        }
        $header = explode('|', array_shift($lines));
        abort_if(count($header) !== count(array_unique($header))
            || array_diff($columns, $header), 503);
        foreach ($lines as $line) {
            $values = explode('|', $line);
            abort_unless(count($values) === count($header), 503);
            yield array_combine($header, $values);
        }
    }

    private function agentCounts(CallQueue $queue, string $name): array
    {
        $assigned = $queue->agents()->where('call_agents.tenant_id', $queue->tenant_id)
            ->wherePivot('tenant_id', $queue->tenant_id)->pluck('call_agents.id');
        $members = [];
        foreach ($assigned as $id) {
            $members["nx-q-{$queue->id}-{$id}"] = true;
        }
        $tiers = [];
        foreach ($this->rows('tiers', $name, ['queue', 'agent', 'state']) as $row) {
            $agent = $row['agent'];
            abort_unless($row['queue'] === $name && isset($members[$agent]) && !isset($tiers[$agent]), 503);
            $tiers[$agent] = $row['state'];
        }

        $stats = ['available_agents' => 0, 'busy_agents' => 0, 'wrap_up_agents' => 0];
        $numeric = ['last_bridge_end', 'wrap_up_time', 'ready_time', 'external_calls_count'];
        foreach ($this->rows('agents', $name, ['name', 'status', 'state', ...$numeric]) as $row) {
            $agent = $row['name'];
            abort_unless(isset($tiers[$agent])
                && in_array($row['status'], ['Logged Out', 'Available', 'Available (On Demand)', 'On Break'], true)
                && in_array($row['state'], ['Waiting', 'Receiving', 'Reserved', 'Idle', 'In a queue call'], true), 503);
            foreach ($numeric as $field) {
                abort_unless(ctype_digit($row[$field]), 503);
            }
            // Match mod_callcenter's strict wrap-up boundary, including zero seconds.
            $now ??= now()->timestamp;
            if (in_array($row['state'], ['Receiving', 'Reserved', 'In a queue call'], true)
                || (int) $row['external_calls_count'] > 0) {
                $stats['busy_agents']++;
            } elseif ($row['state'] === 'Waiting' && in_array($row['status'], ['Available', 'Available (On Demand)'], true)
                && in_array($tiers[$agent], ['Ready', 'No Answer'], true)
            ) {
                if ((int) $row['last_bridge_end'] >= $now - (int) $row['wrap_up_time']) {
                    $stats['wrap_up_agents']++;
                } elseif ((int) $row['ready_time'] <= $now) {
                    $stats['available_agents']++;
                }
            }
            unset($tiers[$agent]);
        }
        abort_if($tiers !== [], 503);

        return $stats;
    }

    private function counts(string $name): array
    {
        $stats = ['waiting' => 0, 'active' => 0, 'longest_seconds' => 0];
        $seen = [];
        foreach ($this->rows('members', $name, ['queue', 'uuid', 'state', 'joined_epoch']) as $row) {
            $now ??= now()->timestamp;
            // UUID text casing does not identify a different caller.
            $row['uuid'] = strtolower($row['uuid']);
            abort_unless($row['queue'] === $name && Str::isUuid($row['uuid']) && !isset($seen[$row['uuid']]), 503);
            $seen[$row['uuid']] = true;
            if ($row['state'] === 'Abandoned') {
                continue;
            }
            if ($row['state'] === 'Answered') {
                $stats['active']++;
                continue;
            }
            abort_unless(in_array($row['state'], ['Waiting', 'Trying'], true) && ctype_digit($row['joined_epoch']), 503);
            $joined = (int) $row['joined_epoch'];
            abort_unless($joined > 0 && $joined <= $now + 1, 503);
            $stats['waiting']++;
            $stats['longest_seconds'] = max($stats['longest_seconds'], $now - $joined);
        }

        return $stats;
    }
}
