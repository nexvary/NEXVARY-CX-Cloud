<?php

namespace App\Console\Commands\Billing;

use App\Models\BillingAccount;
use App\Services\Billing\ProviderReconciliation;
use App\Services\Billing\SupplierTariffs;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ReconcileProvider extends Command
{
    protected $signature = 'nexvary:billing:reconcile {tenant} {account} {day : UTC date YYYY-MM-DD} {csv : Local provider statement} {--tariffs= : Local contracted rates for this account and UTC day} {--publish : Save an audited comparison, including exclusions} {--dispute=* : Exclude a disputed local UUID} {--resolve=* : Clear a prior dispute}';

    protected $description = 'Compare one account and UTC start day with provider UUID, answered seconds and wholesale amounts';

    protected $help = 'Use uuid,answered_seconds,currency,wholesale. To check the billed wholesale cost against an independent tariff calculation, append expected_wholesale to the header and supply the expected total for every call in the same currency. Use --tariffs for an independent calculation from gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds. Use a gateway UUID or unassigned. The minimum is followed by whole increments.';

    private const AMOUNT = '/^[0-9]{1,12}(?:\.[0-9]{1,6})?$/D';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        $account = $this->argument('account');
        $path = $this->argument('csv');
        $date = $this->argument('day');
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        if (!$day || $day->format('Y-m-d') !== $date || !Str::isUuid($tenant) || !Str::isUuid($account)
            || !stream_is_local($path) || !is_file($path) || is_link($path) || !is_readable($path) || filesize($path) > 16000000) {
            $this->error('Invalid scope, date or local statement.');

            return self::INVALID;
        }
        $owner = BillingAccount::forTenant($tenant)->find($account);
        if (!$owner) {
            return self::FAILURE;
        }
        $tariffs = null;
        if ($this->input->hasParameterOption('--tariffs')) {
            try {
                $tariffs = new SupplierTariffs((string) $this->option('tariffs'), $owner->currency);
            } catch (\InvalidArgumentException $error) {
                $this->error($error->getMessage());

                return self::INVALID;
            }
        }
        $file = new \SplFileObject($path, 'rb');
        $file->setMaxLineLen(512);
        $header = rtrim($file->fgets(), "\r\n");
        $columns = 'uuid,answered_seconds,currency,wholesale';
        $checkCosts = $header === $columns.',expected_wholesale';
        if (!$checkCosts && $header !== $columns) {
            $this->error('Expected '.$columns.' with optional trailing expected_wholesale');

            return self::INVALID;
        }
        // Equivalent decimal spellings must identify the same statement revision.
        $amount = static function (string $value): string {
            return rtrim(rtrim(bcadd($value, '0', 6), '0'), '.');
        };
        $rows = [];
        while (!$file->eof()) {
            $line = rtrim($file->fgets(), "\r\n");
            if ($line === '' && $file->eof()) {
                break;
            }
            $row = str_getcsv($line, ',', '"', '');
            $uuid = strtolower($row[0] ?? '');
            if (count($rows) >= 50000 || count($row) !== ($checkCosts ? 5 : 4) || !Str::isUuid($uuid) || isset($rows[$uuid])
                || !preg_match('/^[0-9]{1,9}$/D', $row[1]) || $row[2] !== $owner->currency
                || !preg_match(self::AMOUNT, $row[3]) || ($checkCosts && !preg_match(self::AMOUNT, $row[4]))) {
                $this->error('Invalid, duplicate or oversized statement at row '.(count($rows) + 2));

                return self::INVALID;
            }
            $rows[$uuid] = [(int) $row[1], $amount($row[3]), $checkCosts ? $amount($row[4]) : null];
        }
        try {
            $result = app(ProviderReconciliation::class)->compare($owner, $day, $rows, $tariffs,
                $this->option('publish'), array_map('strtolower', $this->option('dispute')), array_map('strtolower', $this->option('resolve')));
        } catch (\InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::INVALID;
        }
        ['groups' => $groups, 'count' => $count, 'missing' => $missing, 'extra' => $extra, 'different' => $different,
            'tariffDifferences' => $tariffDifferences, 'unpriced' => $unpriced, 'costMismatches' => $costMismatches] = $result;
        $this->line("matched=$count missing_provider=$missing missing_local=$extra mismatched=$different");
        if ($tariffs) {
            $this->line("tariff_mismatches=$tariffDifferences unpriced=$unpriced");
        }
        if ($checkCosts || $tariffs) {
            $this->line("wholesale_mismatches=$costMismatches");
        }
        if (!$result['complete']) {
            return self::FAILURE;
        }
        $purchases = $sales = '0.000000';
        ksort($groups);
        foreach ($groups as $gateway => [$buy, $sell]) {
            $purchases = bcadd($purchases, $buy, 6);
            $sales = bcadd($sales, $sell, 6);
            $this->line("$gateway {$owner->currency} wholesale=$buy retail=$sell gross=".bcsub($sell, $buy, 6));
            $this->line("$gateway margin_percent=".(ProviderReconciliation::totals($buy, $sell)['margin'] ?? 'n/a'));
        }
        $this->line("account {$owner->currency} wholesale=$purchases retail=$sales gross=".bcsub($sales, $purchases, 6)
            .' margin_percent='.(ProviderReconciliation::totals($purchases, $sales)['margin'] ?? 'n/a'));

        return self::SUCCESS;
    }
}
