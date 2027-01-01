<?php

namespace App\Services\PBX;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FaxUsage
{
    // Extra restrictions only. Existing role and tenant checks still apply.
    public static function allows(Tenant $tenant, string $actor, string $action): bool
    {
        $policy = $tenant->settings['fax_permissions'] ?? null;
        if ($policy === null) {
            return true;
        }
        $department = $tenant->settings['fax_limits']['memberships'][$actor] ?? null;
        $rights = $policy['users'][$actor] ?? ($department ? ($policy['departments'][$department] ?? []) : []);

        return is_array($rights) && in_array($action, $rights, true);
    }

    // Null preserves the existing tenant-wide inbox model. Once department
    // mapping is configured, unassigned boxes and missing membership fail closed.
    public static function inboxes(Tenant $tenant, string $actor): ?array
    {
        $limits = $tenant->settings['fax_limits'] ?? [];
        if (!isset($limits['inboxes'])) {
            return null;
        }
        $group = $limits['memberships'][$actor] ?? null;
        if (!is_string($group) || !Str::isUuid($group) || !is_array($limits['inboxes'])) {
            return [];
        }

        return array_filter(array_keys($limits['inboxes'], $group, true), fn ($id) => Str::isUuid((string) $id));
    }

    public static function includes(Tenant $tenant, string $actor, string $box): bool
    {
        $ids = self::inboxes($tenant, $actor);

        return $ids === null || in_array($box, $ids, true);
    }

    public static function jobs(Tenant $tenant, string $actor): \Illuminate\Database\Eloquent\Builder
    {
        $jobs = \App\Models\PbxFaxJob::forTenant($tenant->id);
        $limits = $tenant->settings['fax_limits'] ?? [];
        if (!isset($limits['memberships'])) {
            return $jobs;
        }
        $department = $limits['memberships'][$actor] ?? null;
        if (!is_string($department) || !Str::isUuid($department)) {
            return $jobs->where('actor_id', $actor);
        }

        // Use the immutable submission department, not the sender's current team.
        return $jobs->whereIn('id', DB::table('fax_usage')->select('operation')->where('tenant_id', $tenant->id)
            ->where('direction', 'out')->where('department', $department));
    }

    // One committed document per operation, never one per transmission attempt.
    public static function record(Tenant $tenant, string $operation, ?string $actor, int $pages, int $bytes, ?string $inbox = null): void
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('Missing tenant transaction');
        }
        $limits = $tenant->settings['fax_limits'] ?? [];
        $direction = $inbox ? 'in' : 'out';
        $department = $inbox ? ($limits['inboxes'][$inbox] ?? null) : ($limits['memberships'][$actor] ?? null);
        $now = now('UTC');
        $rows = DB::table('fax_usage')->where('tenant_id', $tenant->id);
        if ((clone $rows)->where(compact('operation', 'direction'))->exists()) {
            return;
        }
        $groups = [[$rows, $limits['tenant'] ?? []]];
        if ($actor) {
            $groups[] = [(clone $rows)->where('actor', $actor), $limits['users'][$actor] ?? []];
        }
        if ($department && Str::isUuid($department)) {
            $groups[] = [(clone $rows)->where('department', $department), $limits['departments'][$department] ?? []];
        }
        $exceeded = false;
        foreach ($groups as [$scope,$rules]) {
            foreach (['day' => $now->copy()->startOfDay(), 'month' => $now->copy()->startOfMonth()] as $period => $start) {
                if (! isset($rules[$period])) {
                    continue;
                }
                $used = (clone $scope)->where('created_at', '>=', $start)->selectRaw('sum(pages) as pages,sum(bytes) as bytes,count(*) filter (where direction=?) as operations', [$direction])->first();
                foreach (['pages' => [$used->pages, $pages], 'bytes' => [$used->bytes, $bytes], $direction => [$used->operations, 1]] as $key => [$past,$extra]) {
                    $cap = $rules[$period][$key] ?? null;
                    if ($cap !== null && (! is_int($cap) || $past + $extra > $cap)) {
                        $exceeded = true;
                    }
                }
            }
        }
        // The switch has already received inbound pages. Preserve the receipt.
        abort_if(! $inbox && $exceeded, 429);
        DB::table('fax_usage')->insert(compact('operation', 'actor', 'department', 'direction', 'pages', 'bytes', 'exceeded') + ['tenant_id' => $tenant->id, 'created_at' => $now]);
    }
}
