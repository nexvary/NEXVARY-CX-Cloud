<?php

namespace App\Console\Commands\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ScheduleRate extends Command
{
    protected $signature = 'nexvary:billing:schedule-rate {rate : Existing enabled prefix rate UUID}
        {currency : Table currency} {start : Future UTC YYYY-MM-DDTHH:MM}
        {minute : Price per minute} {setup : Connection fee} {increment : Billing step in seconds}
        {minimum : Minimum billed seconds} {--end= : Exclusive UTC YYYY-MM-DDTHH:MM}
        {--weekday= : ISO day 1 to 7, omitted for every day}
        {--from=00:00 : Inclusive UTC time} {--until=24:00 : Exclusive UTC time}';

    protected $description = 'Append a future tariff version. Latest applicable start wins. Split overnight windows at midnight.';

    public function handle(): int
    {
        $data = $this->arguments() + $this->options();
        $time = 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
        $validator = Validator::make($data, [
            'rate' => ['required', 'uuid'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/D'],
            'start' => ['required', 'date_format:Y-m-d\\TH:i'],
            'end' => ['nullable', 'date_format:Y-m-d\\TH:i'],
            'minute' => ['required', 'regex:/^[0-9]{1,6}(?:\.[0-9]{1,6})?$/D'],
            'setup' => ['required', 'regex:/^[0-9]{1,4}(?:\.[0-9]{1,6})?$/D'],
            'increment' => ['required', 'integer', 'between:1,86400'],
            'minimum' => ['required', 'integer', 'between:0,86400'],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'from' => ['required', $time],
            'until' => ['required', $data['until'] === '24:00' ? 'string' : $time],
        ]);
        if ($validator->fails() || $data['from'] >= $data['until']
            || ($data['end'] !== null && $data['end'] <= $data['start'])
            || ($this->input->hasParameterOption('--end') && !$data['end'])
            || ($this->input->hasParameterOption('--weekday') && !$data['weekday'])) {
            $this->error('Invalid rate or UTC window. See --help.');

            return self::INVALID;
        }
        $toMinute = static fn (string $clock): int => (int) substr($clock, 0, 2) * 60 + (int) substr($clock, 3);
        $start = CarbonImmutable::parse($data['start'], 'UTC');
        $from = $toMinute($data['from']);
        $until = $toMinute($data['until']);

        return DB::transaction(function () use ($data, $start, $from, $until) {
            $rate = DB::table('rates as r')->join('rate_tables as t', 't.id', '=', 'r.rate_table_id')
                ->where('r.id', $data['rate'])->where('t.currency', $data['currency'])
                ->where('r.enabled', true)->where('t.enabled', true)->lockForUpdate()->first(['r.id']);
            if (!$rate || !$start->isFuture()) {
                $this->error('Expected an enabled rate in the requested currency and a future start.');

                return self::FAILURE;
            }
            $collision = DB::table('billing_rate_versions')->where('rate_id', $rate->id)
                ->where('effective_from', $start)->where('from_minute', '<', $until)->where('until_minute', '>', $from)
                ->when($data['weekday'] !== null, fn ($query) => $query->where(fn ($scope) =>
                    $scope->whereNull('iso_weekday')->orWhere('iso_weekday', $data['weekday'])));
            if ($collision->exists()) {
                $this->error('Overlapping windows with the same effective start.');

                return self::FAILURE;
            }
            DB::table('billing_rate_versions')->insert([
                'id' => (string) Str::uuid(), 'rate_id' => $rate->id, 'currency' => $data['currency'],
                'effective_from' => $start, 'effective_until' => $data['end'] ? CarbonImmutable::parse($data['end'], 'UTC') : null,
                'iso_weekday' => $data['weekday'], 'from_minute' => $from, 'until_minute' => $until,
                'rate_per_minute' => $data['minute'], 'connection_fee' => $data['setup'],
                'billing_increment' => $data['increment'], 'minimum_duration' => $data['minimum'], 'created_at' => now('UTC'),
            ]);

            return self::SUCCESS;
        });
    }
}
