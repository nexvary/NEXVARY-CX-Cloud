<?php

use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\InvoiceDrafts;
use App\Services\PBX\OutboundRouteProvisioningService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
abort_unless($app->environment('ci', 'testing'), 403);
$stage = $argv[1] ?? '';
set_exception_handler(static function (Throwable $error) use ($stage): never {
    fprintf(STDERR, "A→B acceptance failed at %s (%s line %d)\n", $stage, $error::class, $error->getLine());
    exit(1);
});
$run = $argv[2] ?? '';
abort_unless(preg_match('/\A[0-9a-f]{12}\z/', $run), 422);
$tenant = Tenant::where('slug', 'ci-tenant-a')->sole();
$actor = User::where('email', "synthetic-gateway-freeze-{$run}@example.test")
    ->where('tenant_id', $tenant->id)->firstOrFail();
$account = BillingAccount::forTenant($tenant->id)->where('name', "Synthetic admission {$run}")->firstOrFail();
$selected = App\Models\OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} selected")->sole();
$alternate = App\Models\OutboundRoute::forTenant($tenant->id)->where('name', "Synthetic gateway freeze {$run} alternate")->sole();
$path = config('nexvary.billing.supplier_tariffs');
abort_unless(is_string($path) && $path !== '' && !is_link($path), 500);

if ($stage === 'setup') {
    $account->update(['monthly_limit' => null]);
    // Keep the original number on the first route until A has answered. The
    // transfer step then atomically moves that same number to gateway B.
    DB::transaction(function () use ($alternate, $tenant): void {
        $routes = app(OutboundRouteProvisioningService::class);
        $routes->lock($tenant->sipDomain());
        $alternate->update(['dial_pattern' => '201000000001']);
        $routes->reconcile($tenant->id, $tenant->sipDomain());
    });
    $retail = RateTable::create(['name' => "Synthetic transfer B {$run}", 'currency' => 'GBP', 'enabled' => true]);
    $retail->rates()->create(['prefix' => '2010', 'rate_per_minute' => '1.20',
        'minimum_duration' => 0, 'billing_increment' => 1, 'enabled' => true]);
    $starts = now('UTC')->startOfMinute()->subMinute();
    DB::table('gateway_retail_windows')->insert([
        'id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'billing_account_id' => $account->id,
        'source_table_id' => $account->rate_table_id, 'trunk_id' => $alternate->trunk_id,
        'rate_table_id' => $retail->id, 'fit_balance' => true,
        'starts_at' => $starts, 'ends_at' => $starts->copy()->addDays(2), 'created_at' => now('UTC'),
    ]);
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    abort_unless(file_put_contents($path, "gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds\n"
        .$selected->trunk_id.",2010,GBP,0.30,0,1,1\n"
        .$alternate->trunk_id.",2010,GBP,0.45,0,1,1\n") !== false, 500);
    echo $selected->trunk_id.' '.$alternate->trunk_id.PHP_EOL;
    exit;
}

if ($stage === 'consult-ended') {
    $root = $argv[3];
    $consult = $argv[4];
    $scope = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
        ->where('billing_account_id', $account->id);
    $live = (clone $scope)->where('call_uuid', $root)->whereNull('hold_released_at')->sole();
    $attempt = (clone $scope)->where('call_uuid', $consult)->whereNotNull('hold_released_at')->sole();
    $record = DB::table('call_records')->where('tenant_id', $tenant->id)
        ->where('billing_account_id', $account->id)->where('uuid', $consult)->sole();
    abort_unless($attempt->extension_id === $live->extension_id && $attempt->destination === '201000000001'
        && $record->trunk_id === $alternate->trunk_id && $record->billable_seconds === 0
        && $record->answered_at === null && $record->started_at >= substr($live->reserved_at, 0, 19)
        && !$record->billable && $account->balance === '10.000000'
        && !DB::table('billing_ledger_entries')->where('billing_account_id', $account->id)->where('kind', 'call_debit')->exists()
        && !DB::table('call_charges')->where('billing_account_id', $account->id)->exists(), 409);
    echo "PASS consultation overlapped active A, no answer, hold released, zero usage and debits\n";
    exit;
}

if ($stage === 'move-route-to-b') {
    DB::transaction(function () use ($tenant, $selected, $alternate, $account): void {
        $routes = app(OutboundRouteProvisioningService::class);
        $routes->lock($tenant->sipDomain());
        $selected->update(['dial_pattern' => '5842']);
        $alternate->update(['dial_pattern' => '201000000000']);
        $routes->reconcile($tenant->id, $tenant->sipDomain());
        abort_unless($account->fresh()->enabled, 500);
    });
    exit;
}

if ($stage === 'pending') {
    $hold = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
        ->where('billing_account_id', $account->id)->where('call_uuid', $argv[3])->sole();
    $rate = json_decode($hold->rate, true, flags: JSON_THROW_ON_ERROR);
    abort_unless($hold->hold_released_at === null && $hold->ended_at !== null
        && $rate['bridge_state'] === App\Services\PBX\SwitchBridgeTree::PENDING_BRIDGE
        && $account->balance === '10.000000' && !DB::table('call_charges')->where('billing_account_id', $account->id)->exists(), 409);
    echo "PASS delayed suppliers: root pending without debit\n";
    exit;
}

if ($stage === 'replay') {
    $uuid = $argv[3] ?? '';
    $cdrPath = $argv[4] ?? '';
    abort_unless(Str::isUuid($uuid) && $cdrPath !== '' && stream_is_local($cdrPath)
        && is_file($cdrPath) && !is_link($cdrPath) && filesize($cdrPath) <= 4000000, 422);
    $raw = file_get_contents($cdrPath);
    $xml = $raw === false ? false : simplexml_load_string($raw, options: LIBXML_NONET);
    abort_unless($xml && (string) $xml->variables->uuid === $uuid, 422);
    // The harness is an isolated CLI test process. Enable structured exception
    // details here only so a failed acceptance replay has a useful diagnostic.
    config(['app.debug' => true]);
    app('log')->setDefaultDriver('single');
    $request = Request::create('/webhooks/freeswitch/cdr', 'POST', server: [
        'PHP_AUTH_USER' => 'nexvary', 'PHP_AUTH_PW' => config('nexvary.freeswitch.cdr_secret'),
        'CONTENT_TYPE' => 'application/xml', 'HTTP_ACCEPT' => 'application/json',
    ], content: $raw);
    $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    if (! $response->isSuccessful()) {
        $payload = json_decode($response->getContent(), true);
        $reason = is_string($payload['message'] ?? null)
            ? preg_replace('/[^A-Za-z0-9 _.,:-]/', '?', substr($payload['message'], 0, 160))
            : 'no structured diagnostic';
        fwrite(STDERR, 'Authenticated raw CDR replay returned HTTP '.$response->getStatusCode().': '.$reason.PHP_EOL);
        if (is_string($payload['exception'] ?? null)) {
            $exception = preg_replace('/[^A-Za-z0-9_\\\\]/', '?', substr($payload['exception'], 0, 120));
            $detail = is_string($payload['message'] ?? null)
                ? preg_replace('/[^A-Za-z0-9 _.,:;()\\-]/', '?', substr($payload['message'], 0, 180)) : '';
            fwrite(STDERR, 'Sanitized exception: '.$exception.($detail !== '' ? ': '.$detail : '').PHP_EOL);
        }
        $logPath = storage_path('logs/laravel.log');
        if (is_file($logPath) && !is_link($logPath) && filesize($logPath) <= 16_000_000) {
            $log = file_get_contents($logPath);
            if (is_string($log) && preg_match_all('/(?:local|testing|production)\\.ERROR: ([^\\r\\n]+)/', $log, $matches)
                && $matches[1] !== []) {
                $message = preg_replace('/\\s*\\{.*$/', '', end($matches[1]));
                $message = preg_replace('/[^A-Za-z0-9 _.,:;()\\-]/', '?', substr((string) $message, 0, 180));
                fwrite(STDERR, 'Sanitized Laravel exception: '.$message.PHP_EOL);
            }
        }
        exit(1);
    }
    echo "PASS authenticated raw CDR replay {$uuid}".PHP_EOL;
    exit;
}

if ($stage === 'verify') {
    $must = static function (bool $condition, string $reason): void {
        if (! $condition) {
            fwrite(STDERR, 'A→B acceptance failed: '.$reason.PHP_EOL);
            exit(1);
        }
    };
    $rootUuid = $argv[3] ?? '';
    $aUuid = $argv[4] ?? '';
    $bUuid = $argv[5] ?? '';
    $rootRawPath = $argv[6] ?? '';
    $aRawPath = $argv[7] ?? '';
    $bRawPath = $argv[8] ?? '';
    $must(Str::isUuid($rootUuid) && Str::isUuid($aUuid) && Str::isUuid($bUuid)
        && count(array_unique([$rootUuid, $aUuid, $bUuid])) === 3, 'invalid call or supplier-leg identities');
    $rawLeg = static function (string $file, string $uuid) use ($must): array {
        $must(is_file($file) && !is_link($file) && filesize($file) <= 4000000, 'raw CDR file is missing or unsafe');
        $xml = simplexml_load_file($file, options: LIBXML_NONET);
        $must($xml && (string) $xml->variables->uuid === $uuid, 'raw CDR UUID does not match its SIP leg');
        $vars = $xml->variables;
        $must(ctype_digit((string) $vars->billsec) && (int) $vars->billsec > 0, 'raw CDR has no answered media seconds');

        // The webhook uses FreeSWITCH's caller profile when a channel-variable
        // destination is absent. Assert that same value from the raw CDR.
        $profile = $xml->callflow[0]->caller_profile ?? null;
        $destination = isset($vars->destination_number)
            ? rawurldecode((string) $vars->destination_number)
            : (string) ($profile?->destination_number ?? '');

        return ['seconds' => (int) $vars->billsec, 'destination' => $destination,
            'start' => (int) $vars->start_epoch, 'end' => (int) $vars->end_epoch];
    };
    $rawRoot = $rawLeg($rootRawPath, $rootUuid);
    $rawA = $rawLeg($aRawPath, $aUuid);
    $rawB = $rawLeg($bRawPath, $bUuid);
    $must(Str::isUuid($argv[9]) && is_file($argv[10]) && !is_link($argv[10]) && filesize($argv[10]) <= 4000000,
        'invalid consultation identity or XML file');
    $consult = simplexml_load_file($argv[10], options: LIBXML_NONET)->variables;
    $overlap = min($rawA['end'], (int) $consult->end_epoch)
        - max($rawA['end'] - $rawA['seconds'], (int) $consult->start_epoch);
    $must((string) $consult->uuid === $argv[9] && (string) $consult->billsec === '0'
        && (int) $consult->answer_epoch === 0 && (int) $consult->bridge_epoch === 0
        && (string) $consult->nexvary_gateway_id === $alternate->trunk_id && $overlap > 0,
        'consultation must overlap answered A without answer or bridge');
    echo "PASS raw consultation overlap={$overlap}s customer=0 supplier_usage=0\n";
    $calls = DB::table('call_records')->where('tenant_id', $tenant->id)
        ->whereIn('uuid', [$rootUuid, $aUuid, $bUuid])->get()->keyBy('uuid');
    $must($calls->count() === 3, 'the original call and both FreeSWITCH supplier CDRs were not ingested');
    $gatewayA = $selected->trunk_id;
    $gatewayB = $alternate->trunk_id;
    $rootCall = $calls[$rootUuid];
    $callA = $calls[$aUuid];
    $callB = $calls[$bUuid];
    $must($rootCall->billing_account_id === $account->id && $rootCall->rated,
        'the original customer call did not settle against its admitted account');
    $must($callA->trunk_id === $gatewayA, 'supplier A CDR does not match the admitted A gateway');
    $must($callB->trunk_id === $gatewayB, 'supplier B CDR does not match the admitted B gateway');
    $must($callA->supplier_root_call_uuid === $rootUuid && $callB->supplier_root_call_uuid === $rootUuid,
        'supplier CDRs are not bound to the original call');
    $must($rawRoot['destination'] === '' || $rawRoot['destination'] === $rootCall->destination_number,
        'the raw original-call CDR contains a conflicting destination');
    $digits = static fn (string $value): string => preg_replace('/\D+/', '', $value) ?? '';
    $must($rawA['destination'] === $callA->destination_number,
        'the raw gateway A CDR destination differs from its supplier record (raw digits '
            .$digits($rawA['destination']).', stored digits '.$digits((string) $callA->destination_number).')');
    $must($rawB['destination'] === $callB->destination_number,
        'the raw gateway B CDR destination differs from its supplier record (raw digits '
            .$digits($rawB['destination']).', stored digits '.$digits((string) $callB->destination_number).')');
    $must($rawA['destination'] === $rootCall->destination_number
        && $rawB['destination'] === $rootCall->destination_number,
        'supplier CDR destinations do not corroborate the root admission destination');
    $must((int) $callA->billable_seconds === $rawA['seconds'] && (int) $callB->billable_seconds === $rawB['seconds'],
        'saved supplier seconds differ from the raw FreeSWITCH CDRs');
    $holds = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
        ->where('billing_account_id', $account->id)->where('call_uuid', $rootUuid)->get();
    $must($holds->count() === 1 && $holds->every(fn ($hold) => $hold->hold_released_at !== null), 'the root reservation was not released');
    $audit = DB::table('call_financial_reconciliations')->where('tenant_id', $tenant->id)
        ->where('billing_account_id', $account->id)->where('root_call_uuid', $rootUuid)->get();
    $legs = $audit->where('record_type', 'leg')->keyBy('call_uuid');
    $pathTotal = $audit->firstWhere('record_type', 'path');
    $must($audit->count() === 3 && isset($legs[$aUuid], $legs[$bUuid]) && $pathTotal
        && $legs[$aUuid]->supplier_seconds === $rawA['seconds'] && $legs[$bUuid]->supplier_seconds === $rawB['seconds'],
        'auditable supplier/customer reconciliation rows do not match both raw CDRs');
    $charges = DB::table('call_charges')->where('billing_account_id', $account->id)
        ->where('call_record_id', $rootCall->id)->get();
    $debits = DB::table('billing_ledger_entries')->where('tenant_id', $tenant->id)
        ->where('billing_account_id', $account->id)->where('kind', 'call_debit')
        ->where('call_uuid', $rootUuid)->get();
    $must($charges->count() === 1 && $debits->count() === 1, 'expected one customer charge and one ledger debit for the original call');

    // Independently allocate customer intervals from raw CDR epochs and price
    // the two legs using exact decimals; do not reuse the billing engine output.
    $intervals = [
        ['uuid' => $aUuid, 'bridge' => $rawA['end'] - $rawA['seconds'], 'end' => $rawA['end']],
        ['uuid' => $bUuid, 'bridge' => $rawB['end'] - $rawB['seconds'], 'end' => $rawB['end']],
    ];
    usort($intervals, static fn (array $left, array $right): int => [$left['bridge'], $left['uuid']] <=> [$right['bridge'], $right['uuid']]);
    $customerSeconds = [];
    $cursor = 0;
    foreach ($intervals as $interval) {
        $from = min($interval['end'], max($interval['bridge'], $cursor));
        $customerSeconds[$interval['uuid']] = $interval['end'] - $from;
        $cursor = max($cursor, $interval['end']);
    }
    $moneyPerMinute = static fn (int $seconds, string $rate): string => bcdiv(bcmul((string) $seconds, $rate, 6), '60', 6);
    $buyA = $moneyPerMinute($rawA['seconds'], '0.30');
    $buyB = $moneyPerMinute($rawB['seconds'], '0.45');
    $sellA = $moneyPerMinute($customerSeconds[$aUuid], '0.60');
    $sellB = $moneyPerMinute($customerSeconds[$bUuid], '1.20');
    $buy = bcadd($buyA, $buyB, 6);
    $sell = bcadd($sellA, $sellB, 6);
    $gross = bcsub($sell, $buy, 6);
    $must($legs[$aUuid]->wholesale === $buyA && $legs[$bUuid]->wholesale === $buyB
        && (int) $legs[$aUuid]->customer_seconds === $customerSeconds[$aUuid]
        && (int) $legs[$bUuid]->customer_seconds === $customerSeconds[$bUuid]
        && $legs[$aUuid]->retail === $sellA && $legs[$bUuid]->retail === $sellB
        && $pathTotal->wholesale === $buy && $pathTotal->retail === $sell && $pathTotal->gross === $gross,
        'independent exact-decimal supplier, retail, or gross totals differ from saved reconciliation');
    $must($charges->sole()->amount === $sell, 'customer charge differs from independently priced A/B intervals');
    $account->refresh();
    $expectedBalance = bcsub('10.000000', $sell, 6);
    $debitSum = DB::table('billing_ledger_entries')->whereIn('id', $debits->pluck('id'))
        ->selectRaw('coalesce(sum(-amount), 0)::numeric(15,6) as total')->value('total');
    $must($account->balance === $expectedBalance && $debitSum === $sell, 'wallet closing balance differs from customer debits');

    $zone = InvoiceDrafts::timezone($tenant);
    $period = CarbonImmutable::parse($rootCall->started_at, 'UTC')->timezone($zone)->toDateString();
    $invoice = Invoice::query()->where('billing_account_id', $account->id)
        ->where('period_from', $period)->where('period_to', $period)->where('status', '!=', 'cancelled')->first();
    $invoiceService = app(InvoiceDrafts::class);
    $invoice ??= $invoiceService->create($tenant->id, [
        'account_id' => $account->id, 'period_from' => $period, 'period_to' => $period,
    ]);
    if ($invoice->status === 'draft') {
        $invoice = $invoiceService->issue($tenant->id, $invoice->id, now($zone)->addDay()->toDateString());
    }
    $invoiceEntries = DB::table('billing_invoice_entries')->where('invoice_id', $invoice->id)->count();
    $must($invoice->status === 'issued' && $invoiceEntries === 1
        && bccomp($invoice->subtotal, $sell, 6) === 0, 'issued invoice does not equal the single reconciled customer charge');

    $actor->assignRole(Role::findOrCreate('admin', 'web'));
    if (!$actor->mfa_enabled) {
        $actor->forceFill(['mfa_enabled' => true])->saveOrFail();
    }
    $grant = $actor->createToken('RC3 two gateway balance', ['mobile', 'mobile.billing.manage'], now()->addMinutes(5));
    auth()->forgetGuards();
    try {
        $request = Request::create('https://localhost/api/mobile/v1/billing/accounts/'.$account->id, 'GET', server: [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$grant->plainTextToken,
        ]);
        $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
        $must($response->getStatusCode() === 200
            && ($response->getData(true)['account']['balance'] ?? null) === $expectedBalance,
            'Mobile Balance API differs from wallet closing balance');
    } finally {
        $grant->accessToken->delete();
        auth()->forgetGuards();
    }
    $snapshot = [
        'root_uuid' => $rootUuid, 'balance' => $expectedBalance, 'calls' => $calls->count(),
        'debits' => $debits->count(), 'charges' => $charges->count(),
        'invoice_entries' => $invoiceEntries, 'invoice_number' => $invoice->invoice_number,
        'audit_rows' => $audit->count(), 'open_holds' => 0,
    ];
    $snapshotPath = storage_path("framework/testing/rc3-two-gateway-{$run}.json");
    if (!is_dir(dirname($snapshotPath))) {
        mkdir(dirname($snapshotPath), 0700, true);
    }
    abort_unless(file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR), LOCK_EX) !== false, 500);
    echo "PASS A→B raw CDR financial reconciliation; "
        .'A_seconds='.$rawA['seconds'].' B_seconds='.$rawB['seconds']
        .' A_customer_seconds='.$customerSeconds[$aUuid].' B_customer_seconds='.$customerSeconds[$bUuid]
        .' A_buy='.$buyA.' B_buy='.$buyB.' buy_total='.$buy
        .' A_sell='.$sellA.' B_sell='.$sellB.' sell_total='.$sell.' gross='.$gross
        .' opening=10.000000 closing='.$expectedBalance
        .' invoice='.$invoice->invoice_number.' debits=1 invoice_entries='.$invoiceEntries.PHP_EOL;
    exit;
}

if ($stage === 'snapshot') {
    $snapshotPath = storage_path("framework/testing/rc3-two-gateway-{$run}.json");
    abort_unless(is_file($snapshotPath) && !is_link($snapshotPath), 404);
    $expected = json_decode(file_get_contents($snapshotPath), true, flags: JSON_THROW_ON_ERROR);
    $rootUuid = $expected['root_uuid'] ?? null;
    abort_unless(is_string($rootUuid) && Str::isUuid($rootUuid), 500);
    $current = [
        'root_uuid' => $rootUuid,
        'balance' => $account->fresh()->balance,
        'calls' => DB::table('call_records')->where('tenant_id', $tenant->id)
            ->where(fn ($query) => $query->where('uuid', $rootUuid)->orWhere('supplier_root_call_uuid', $rootUuid))->count(),
        'debits' => DB::table('billing_ledger_entries')->where('billing_account_id', $account->id)->where('kind', 'call_debit')->count(),
        'charges' => DB::table('call_charges')->where('billing_account_id', $account->id)->count(),
        'invoice_entries' => DB::table('billing_invoice_entries')->whereIn('invoice_id',
            Invoice::where('billing_account_id', $account->id)->pluck('id'))->count(),
        'invoice_number' => Invoice::where('billing_account_id', $account->id)->where('status', 'issued')->sole()->invoice_number,
        'audit_rows' => DB::table('call_financial_reconciliations')->where('billing_account_id', $account->id)->count(),
        'open_holds' => DB::table('outbound_call_reservations')->where('billing_account_id', $account->id)
            ->whereNull('hold_released_at')->count(),
    ];
    $invoice = Invoice::where('billing_account_id', $account->id)->where('status', 'issued')->sole();
    $debit = DB::table('billing_ledger_entries')->where('billing_account_id', $account->id)->where('kind', 'call_debit')->sole();
    $charge = DB::table('call_charges')->where('billing_account_id', $account->id)->sole();
    $rows = DB::table('call_financial_reconciliations')->where('billing_account_id', $account->id)->orderBy('id')->get();
    $retail = bcsub('10', $expected['balance'], 6);
    abort_unless($debit->call_uuid === $rootUuid && $debit->amount === '-'.$retail
        && $charge->amount === $retail && bccomp($invoice->subtotal, $retail, 6) === 0
        && $rows->where('record_type', 'path')->sole()->retail === $retail, 409);
    ksort($expected);
    ksort($current);
    abort_unless($expected === $current, 409);
    $current['audit_digest'] = hash('sha256', json_encode([$rows, $debit, $charge], JSON_THROW_ON_ERROR));
    echo json_encode($current, JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}

if ($stage === 'cleanup') {
    DB::table('gateway_retail_windows')->where('tenant_id', $tenant->id)->where('billing_account_id', $account->id)->delete();
    RateTable::where('name', "Synthetic transfer B {$run}")->delete();
    if (is_file($path) && !is_link($path)) {
        unlink($path);
    }
    $snapshotPath = storage_path("framework/testing/rc3-two-gateway-{$run}.json");
    if (is_file($snapshotPath) && !is_link($snapshotPath)) {
        unlink($snapshotPath);
    }
    exit;
}

abort(422);
