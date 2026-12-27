<?php

namespace App\Console\Commands\Billing;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReviewCdrConflict extends Command
{
    protected $signature = 'nexvary:billing:review-cdr {tenant} {uuid} {--keep-original=} {--ticket=}';
    protected $description = 'Inspect conflicting durations and explicitly retain a posted debit after independent operator review';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        $uuid = $this->argument('uuid');
        if (!Str::isUuid($tenant) || !Str::isUuid($uuid)) {
            return self::INVALID;
        }

        return DB::transaction(function () use ($tenant, $uuid) {
            $call = DB::table('call_records')->where('tenant_id', $tenant)->where('uuid', $uuid)
                ->whereNotNull('ended_at')->lockForUpdate()->first();
            if (!$call) {
                return self::FAILURE;
            }
            $debit = DB::table('billing_ledger_entries as l')
                ->join('call_charges as p', 'l.call_charge_id', '=', 'p.id')
                ->where('p.call_record_id', $call->id)->where('p.billing_account_id', $call->billing_account_id)
                ->where('l.tenant_id', $tenant)->where('l.billing_account_id', $call->billing_account_id)
                ->where('l.call_uuid', $uuid)->where('l.kind', 'call_debit')
                ->whereColumn('l.currency', 'p.currency')->whereRaw('l.amount = -p.amount')->value('l.id');
            if (!$debit) {
                return self::FAILURE;
            }

            $key = ['tenant_id' => $tenant, 'call_record_id' => $call->id];
            $reports = DB::table('cdr_settlement_conflicts')->where($key)->orderBy('reported_end')
                ->orderBy('reported_seconds')->get();
            if ($reports->isEmpty()) {
                return self::FAILURE;
            }
            $keep = $this->option('keep-original');
            foreach ($reports as $report) {
                $review = $key + [
                    'reported_seconds' => $report->reported_seconds, 'reported_end' => $report->reported_end,
                    'accepted_seconds' => $call->billable_seconds, 'accepted_end' => $call->ended_at,
                    'debit_id' => $debit,
                ];
                $token = hash('sha256', json_encode($review, JSON_THROW_ON_ERROR));
                if ($keep === null) {
                    $this->line("Original {$call->billable_seconds}s {$call->ended_at} / reported {$report->reported_seconds}s {$report->reported_end} / {$token}");
                    continue;
                }
                if (!hash_equals($token, (string) $keep)) {
                    continue;
                }
                $ticket = (string) $this->option('ticket');
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D', $ticket)) {
                    return self::INVALID;
                }
                $operator = function_exists('posix_geteuid') ? 'uid-'.posix_geteuid() : null;
                if ($operator === null) {
                    return self::FAILURE;
                }
                DB::table('cdr_settlement_reviews')->insertOrIgnore($review + [
                    'ticket' => $ticket, 'operator' => $operator, 'reviewed_at' => now(),
                ]);

                return DB::table('cdr_settlement_reviews')->where($review)->where('ticket', $ticket)->exists()
                    ? self::SUCCESS : self::FAILURE;
            }

            return $keep === null ? self::SUCCESS : self::FAILURE;
        });
    }
}
