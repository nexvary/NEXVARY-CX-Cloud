<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Tenant;
use Illuminate\Support\Str;

final class QueueSnapshot
{
    public function __construct(private readonly FreeSwitchService $switch) {}

    public function read(CallQueue $queue): array
    {
        PbxMode::requireLocalManagement();
        abort_unless($queue->enabled && $queue->usesManagedAgents() && Str::isUuid($queue->id), 409);
        $domain = Tenant::findOrFail($queue->tenant_id)->sipDomain();
        abort_unless(preg_match('/\A[a-zA-Z0-9._-]{1,253}\z/D', $domain), 503);
        $name = "nexvary-q-{$queue->id}@{$domain}";
        $result = $this->switch->api("callcenter_config queue list members {$name}");
        abort_unless(is_string($result) && strlen($result) <= 2097152, 503);

        return $this->counts($result, $name, now()->timestamp);
    }

    private function counts(string $result, string $name, int $now): array
    {
        $lines = preg_split('/\r?\n/', trim($result), -1, PREG_SPLIT_NO_EMPTY);
        abort_unless(array_pop($lines) === '+OK', 503);
        $stats = ['waiting' => 0, 'active' => 0, 'longest_seconds' => 0];
        if (!$lines) {
            return $stats;
        }
        $header = explode('|', array_shift($lines));
        abort_if(count($header) !== count(array_unique($header))
            || array_diff(['queue', 'uuid', 'state', 'joined_epoch'], $header), 503);
        $seen = [];
        foreach ($lines as $line) {
            $values = explode('|', $line);
            abort_unless(count($values) === count($header), 503);
            $row = array_combine($header, $values);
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
