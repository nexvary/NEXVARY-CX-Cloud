<?php

namespace App\Services\Billing;

use App\Models\RateTable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RateCsv
{
    public const HEADER = 'currency,prefix,description,rate_per_minute,connection_fee,billing_increment,minimum_duration,enabled';

    // Flat UTF-8 records. Reject spreadsheet formulas, control characters and ambiguous quoting.
    private function valid(array $fields, string $currency): bool
    {
        return count($fields) === 8 && preg_match('/^[A-Z]{3}$/D', $currency) && $fields[0] === $currency
            && preg_match('/^[0-9]{0,20}$/D', $fields[1])
            && preg_match('/^(?:[\p{L}\p{N}][\p{L}\p{M}\p{N} .()_\/-]{0,254})?$/uD', $fields[2])
            && preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,6})?$/D', $fields[3])
            && preg_match('/^[0-9]{1,4}(?:\.[0-9]{1,6})?$/D', $fields[4])
            && preg_match('/^[1-9][0-9]{0,4}$/D', $fields[5]) && (int) $fields[5] <= 86400
            && preg_match('/^[0-9]{1,5}$/D', $fields[6]) && (int) $fields[6] <= 86400
            && in_array($fields[7], ['0', '1'], true);
    }

    private function firstChargeFits(string $minute, string $fee, int $step, int $minimum): bool
    {
        return CallPricing::fits(CallPricing::amount(CallPricing::seconds(1, $step, $minimum), $minute, $fee));
    }

    private function invalid(int $line): never
    {
        throw ValidationException::withMessages(['csv' => __('billing_accounts.invalid_csv', ['line' => $line])]);
    }

    public function import(RateTable $table, UploadedFile $file, string $actor, ?string $reason = null): void
    {
        $this->importData($table, $file->get(), $actor, $reason ?: 'CSV import');
    }

    private function importData(RateTable $table, string $data, string $actor, string $reason = 'Archive recovery'): void
    {
        $lines = explode("\n", rtrim(str_replace("\r\n", "\n", $data), "\n"));
        if (array_shift($lines) !== self::HEADER || !$lines || count($lines) > 5000) {
            $this->invalid(1);
        }
        $rows = [];
        foreach ($lines as $index => $line) {
            $fields = explode(',', $line);
            if (str_starts_with($fields[1] ?? '', 'country:')) {
                $prefix = DestinationCountries::PREFIXES[substr($fields[1], 8)] ?? null;
                if ($prefix === null) {
                    $this->invalid($index + 2);
                }
                $fields[1] = $prefix;
            }
            if (!$this->valid($fields, $table->currency) || isset($rows[$fields[1]])
                || !$this->firstChargeFits($fields[3], $fields[4], (int) $fields[5], (int) $fields[6])) {
                $this->invalid($index + 2);
            }
            [, $prefix, $label, $minute, $fee, $step, $minimum, $enabled] = $fields;
            $rows[$prefix] = [
                'id' => (string) Str::uuid(), 'rate_table_id' => $table->id, 'prefix' => $prefix,
                'description' => $label, 'rate_per_minute' => $minute, 'connection_fee' => $fee,
                'billing_increment' => (int) $step, 'minimum_duration' => (int) $minimum,
                'enabled' => $enabled === '1', 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::transaction(function () use ($table, $rows, $actor, $data, $reason) {
            $current = RateTable::lockForUpdate()->findOrFail($table->id);
            if ($current->enabled || $current->currency !== $table->currency || $current->rates()->exists()) {
                throw ValidationException::withMessages(['csv' => __('billing_accounts.csv_draft')]);
            }
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('rates')->insert($chunk);
            }
            $this->archive($current, $actor, $data);
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $actor, 'action' => 'billing.rates.import',
                'new_values' => json_encode(['table' => $table->id, 'rows' => count($rows), 'reason' => $reason,
                    'sha256' => hash('sha256', $data)], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    private function archive(RateTable $current, string $actor, string $data): void
    {
        DB::table('tariff_archives')->insert([
            'id' => (string) Str::uuid(), 'rate_table_id' => $current->id,
            'actor_id' => $actor, 'currency' => $current->currency, 'imported_at' => now(),
            'sha256' => hash('sha256', $data), 'source_csv' => $data,
        ]);
    }

    /** Restore to a fresh disabled table only, including the original base for scheduled imports. */
    public function restore(string $archiveId, string $actor): RateTable
    {
        return DB::transaction(function () use ($archiveId, $actor) {
            $archive = DB::table('tariff_archives')->where('id', $archiveId)->first();
            abort_unless($archive, 404);
            abort_unless(hash_equals($archive->sha256, hash('sha256', $archive->source_csv)), 409);
            $schedule = str_starts_with($archive->source_csv, self::WINDOWS);
            $base = $archive;
            if ($schedule) {
                $bases = DB::table('tariff_archives')->where('rate_table_id', $archive->rate_table_id)
                    ->where('currency', $archive->currency)->where('imported_at', '<=', $archive->imported_at)
                    ->get()->filter(fn ($row) => str_starts_with($row->source_csv, self::HEADER));
                abort_unless($bases->count() === 1, 409);
                $base = $bases->first();
                abort_unless(hash_equals($base->sha256, hash('sha256', $base->source_csv)), 409);
            }
            $draft = RateTable::create(['name' => 'Restored '.Str::uuid(), 'currency' => $archive->currency, 'enabled' => false]);
            $this->importData($draft, $base->source_csv, $actor);
            if ($schedule) {
                $this->importWindowData($draft, $archive->source_csv, $actor);
            }
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $actor, 'action' => 'billing.rates.restore',
                'new_values' => json_encode(['table' => $draft->id, 'archive' => $archiveId,
                    'base' => $base->id, 'sha256' => $archive->sha256], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $draft;
        });
    }

    public function export(RateTable $table): string
    {
        $csv = self::HEADER."\r\n";
        $seen = [];
        foreach ($table->rates()->orderBy('prefix')->limit(5001)->cursor() as $row) {
            $fields = [$table->currency, $row->prefix, $row->description ?? '', $row->rate_per_minute,
                $row->connection_fee, (string) $row->billing_increment, (string) $row->minimum_duration, $row->enabled ? '1' : '0'];
            abort_if(count($seen) >= 5000 || isset($seen[$row->prefix]) || !$this->valid($fields, $table->currency), 422);
            $seen[$row->prefix] = true;
            $csv .= implode(',', $fields)."\r\n";
        }

        return $csv;
    }

    private const WINDOWS = 'currency,prefix,rate_per_minute,connection_fee,billing_increment,minimum_duration,effective_from_utc,effective_until_utc,iso_weekday,from_minute,until_minute';

    private function utc(string $value, int $line): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date->format('Y') === '0000') {
            $this->invalid($line);
        }

        return $date->format('Y-m-d H:i:s');
    }

    public function importWindows(RateTable $table, UploadedFile $file, string $actor, ?string $reason = null): void
    {
        $this->importWindowData($table, $file->get(), $actor, $reason ?: 'CSV import');
    }

    private function importWindowData(RateTable $table, string $data, string $actor, string $reason = 'Archive recovery'): void
    {
        $lines = explode("\n", rtrim(str_replace("\r\n", "\n", $data), "\n"));
        if (array_shift($lines) !== self::WINDOWS || !$lines || count($lines) > 5000) {
            $this->invalid(1);
        }
        DB::transaction(function () use ($table, $actor, $data, $lines, $reason) {
            $current = RateTable::lockForUpdate()->findOrFail($table->id);
            $rates = $current->rates()->lockForUpdate()->get(['prefix', 'id']);
            $ids = $rates->pluck('id', 'prefix');
            if ($current->enabled || $ids->count() !== $rates->count()
                || DB::table('billing_rate_versions')->whereIn('rate_id', $ids->values())->exists()) {
                $this->invalid(1);
            }
            $rows = [];
            foreach ($lines as $index => $line) {
                $fields = explode(',', $line);
                if (count($fields) !== 11) {
                    $this->invalid($index + 2);
                }
                [$currency, $prefix, $minute, $fee, $step, $minimum, $start, $end, $day, $from, $until] = $fields;
                if (!$this->valid([$currency, $prefix, '', $minute, $fee, $step, $minimum, '1'], $current->currency)
                    || !$this->firstChargeFits($minute, $fee, (int) $step, (int) $minimum)
                    || !$ids->has($prefix) || !preg_match('/^[1-7]?$/D', $day)
                    || !preg_match('/^[0-9]{1,4}$/D', $from) || !preg_match('/^[0-9]{1,4}$/D', $until)
                    || (int) $from >= (int) $until || (int) $until > 1440 || ($end !== '' && $end <= $start)) {
                    $this->invalid($index + 2);
                }
                $rows[] = [
                    'id' => (string) Str::uuid(), 'rate_id' => $ids[$prefix], 'currency' => $currency,
                    'rate_per_minute' => $minute, 'connection_fee' => $fee,
                    'billing_increment' => (int) $step, 'minimum_duration' => (int) $minimum,
                    'effective_from' => $this->utc($start, $index + 2),
                    'effective_until' => $end === '' ? null : $this->utc($end, $index + 2),
                    'iso_weekday' => $day === '' ? null : (int) $day,
                    'from_minute' => (int) $from, 'until_minute' => (int) $until, 'created_at' => now('UTC'),
                ];
            }
            // Later versions supersede earlier starts. Only equal starts can tie.
            $last = [];
            $starts = array_column($rows, 'from_minute');
            asort($starts);
            foreach ($starts as $index => $start) {
                $row = $rows[$index];
                $key = $row['rate_id'].'/'.$row['effective_from'];
                foreach ($row['iso_weekday'] ? [$row['iso_weekday']] : range(1, 7) as $weekday) {
                    if (($last[$key][$weekday] ?? 0) > $start) {
                        $this->invalid($index + 2);
                    }
                    $last[$key][$weekday] = $row['until_minute'];
                }
            }
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('billing_rate_versions')->insert($chunk);
            }
            $this->archive($current, $actor, $data);
            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $actor, 'action' => 'billing.windows.import',
                'new_values' => json_encode(['table' => $table->id, 'rows' => count($rows), 'reason' => $reason,
                    'sha256' => hash('sha256', $data)], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function exportWindows(RateTable $table): string
    {
        $rows = DB::table('billing_rate_versions as v')->join('rates as r', 'v.rate_id', '=', 'r.id')
            ->where('r.rate_table_id', $table->id)->orderBy('r.prefix')->orderBy('v.effective_from')
            ->orderBy('v.from_minute')->orderBy('v.iso_weekday')->limit(5001)->get(['r.prefix', 'v.*']);
        abort_if($rows->count() > 5000, 422);
        $csv = self::WINDOWS."\r\n";
        foreach ($rows as $row) {
            abort_unless($this->valid([$row->currency, $row->prefix, '', $row->rate_per_minute,
                $row->connection_fee, (string) $row->billing_increment, (string) $row->minimum_duration, '1'], $table->currency), 422);
            $format = static fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value, 'UTC')->format('Y-m-d\TH:i') : '';
            $csv .= implode(',', [$row->currency, $row->prefix, $row->rate_per_minute, $row->connection_fee,
                $row->billing_increment, $row->minimum_duration, $format($row->effective_from), $format($row->effective_until),
                $row->iso_weekday, $row->from_minute, $row->until_minute])."\r\n";
        }

        return $csv;
    }
}
