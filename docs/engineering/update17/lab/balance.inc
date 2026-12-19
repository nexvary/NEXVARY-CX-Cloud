
it('renders the committed balance when another posting commits during account display', function () {
    config(['nexvary.installed' => true]);
    $tenant = Tenant::factory()->create();
    $actor = \App\Models\User::factory()->create(['tenant_id' => $tenant->id])
        ->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'enabled' => true, 'name' => 'Posting',
        'type' => 'prepaid', 'currency' => 'USD', 'balance' => '0']);
    $worker = <<<'CODE'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\DB::transaction(function () use ($argv) {
        $account = App\Models\BillingAccount::forTenant($argv[1])->findOrFail($argv[2]);
        app(App\Services\Billing\BillingLedger::class)->postAdjustment($account, $argv[3], $argv[4], '0.370001', 'Concurrent credit');
        echo 'uncommitted';
        fflush(STDOUT);
        usleep(1500000);
    });
    CODE;
    $process = new Process([PHP_BINARY, '-r', $worker, $tenant->id, $account->id, (string) Str::uuid(), $actor->id], base_path());
    try {
        $process->start();
        expect($process->waitUntil(fn ($type, $text) => str_contains($text, 'uncommitted')))->toBeTrue()
            ->and($account->refresh()->balance)->toBe('0.000000')->and($process->isRunning())->toBeTrue();
        $this->actingAs($actor)->get(route('billing.accounts.show', $account))->assertInertia(fn ($page) => $page
            ->where('account.balance', '0.370001')->where('ledger.0.balance_after', '0.370001')
            ->where('reconciliation.status', 'balanced')->where('reconciliation.ledger_total', '0.370001'));
        expect($process->wait())->toBe(0);
    } finally {
        $process->stop();
    }
})->skip(!$isolated, 'Requires a disposable PostgreSQL CI service');
