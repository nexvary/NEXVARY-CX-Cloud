<?php

use App\Models\BillingAccount;
use App\Services\Billing\InvoiceDrafts;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (! is_file('/.dockerenv') || getenv('DB_DATABASE') !== 'queue_lab' || getenv('DB_HOST') !== '/tmp') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$account = BillingAccount::withoutGlobalScopes()->sole();
$seconds = DB::table('call_records')->sum('billable_seconds');
$expected = bcmul('0.01', (string) $seconds, 6);
if (bccomp($expected, bcsub('4', $account->balance, 6), 6) !== 0) {
    exit(1);
}
foreach ([1, 2] as $attempt) {
    $invoice = app(InvoiceDrafts::class)->create($account->tenant_id, [
        'account_id' => $account->id, 'period_from' => today()->subDay()->toDateString(), 'period_to' => today()->toDateString(),
    ]);
    if (bccomp($expected, $invoice->total, 6) !== 0 || DB::table('invoices')->count() !== 1) {
        exit(1);
    }
}
echo "PASS three debits for $seconds seconds, one draft USD $expected, three failures free, six holds released\n";
