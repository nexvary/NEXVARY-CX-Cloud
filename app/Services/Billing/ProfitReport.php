<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ProfitReport
{
    public function period(BillingAccount $account, string $from, string $to, int $page): array
    {
        $start = new DateTimeImmutable($from, new DateTimeZone('UTC'));
        $end = (new DateTimeImmutable($to, new DateTimeZone('UTC')))->modify('+1 day');
        $days = ProviderReconciliation::scope($account)->whereBetween('statement_day', [$from, $to])
            ->selectRaw('DISTINCT ON (statement_day) statement_day, calls_hash, summary, complete')
            ->orderBy('statement_day')->orderByDesc('revision')->get()->keyBy('statement_day');
        $hashes = $counts = [];
        foreach (ProviderReconciliation::calls($account, $start, $end)->cursor() as $call) {
            $date = substr($call->started_at, 0, 10);
            $hashes[$date] ??= hash_init('sha256');
            hash_update($hashes[$date], json_encode($call, JSON_THROW_ON_ERROR));
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }
        $groups = $reasons = [];
        $covered = 0;
        foreach ($days as $date => $day) {
            $summary = json_decode($day->summary, true, flags: JSON_THROW_ON_ERROR);
            $current = hash_final($hashes[$date] ?? hash_init('sha256'));
            if ($current !== $day->calls_hash) {
                $reasons['stale'] = ($reasons['stale'] ?? 0) + ($counts[$date] ?? 0);
                continue;
            }
            $covered += (int) $day->complete;
            foreach ($summary['reasons'] as $reason => $n) {
                $reasons[$reason] = ($reasons[$reason] ?? 0) + $n;
            }
            foreach ($summary['groups'] as $gateway => [$buy, $sell, $n]) {
                [$cost, $revenue, $calls] = $groups[$gateway] ?? ['0', '0', 0];
                $groups[$gateway] = [bcadd($cost, $buy, 6), bcadd($revenue, $sell, 6), $calls + $n];
            }
        }
        foreach ($counts as $date => $n) {
            if (!$days->has($date)) {
                $reasons['unpublished'] = ($reasons['unpublished'] ?? 0) + $n;
            }
        }

        $names = DB::table('trunks')->where('tenant_id', $account->tenant_id)
            ->whereIn('id', array_diff(array_keys($groups), ['unassigned']))->pluck('name', 'id');
        ksort($groups);
        $buy = $sell = '0.000000';
        $matched = 0;
        $rows = [];
        foreach ($groups as $gateway => [$cost, $revenue, $n]) {
            $buy = bcadd($buy, $cost, 6);
            $sell = bcadd($sell, $revenue, 6);
            $matched += $n;
            $rows[] = ['gateway' => $gateway, 'name' => $names[$gateway] ?? null, 'matched' => $n,
                'totals' => ProviderReconciliation::totals($cost, $revenue)];
        }
        $dayCount = $start->diff($end)->days;
        $complete = $matched > 0 && !$reasons && $covered === $dayCount;
        $totals = $matched ? ProviderReconciliation::totals($buy, $sell) : null;
        if (!$complete && $totals) {
            $totals['margin'] = null;
            foreach ($rows as $index => $row) {
                $rows[$index]['totals']['margin'] = null;
            }
        }

        return ['account_id' => $account->id, 'currency' => $account->currency, 'matched' => $matched,
            'excluded' => array_sum($reasons), 'reasons' => $reasons, 'complete' => $complete, 'totals' => $totals,
            'covered_days' => $covered, 'days' => $dayCount, 'has_data' => $days->isNotEmpty() || $counts !== [],
            'gateways' => (new LengthAwarePaginator(array_slice($rows, ($page - 1) * 25, 25), count($rows), 25, $page,
                ['path' => route('billing.reports')]))->appends(['view' => 'profit', 'account_id' => $account->id,
                    'from' => $from, 'to' => $to])->toArray()];
    }
}
