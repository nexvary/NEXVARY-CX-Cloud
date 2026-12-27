<?php

use App\Models\BillingAccount;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('tracks overdue balances and idempotent offline receipts and refunds without touching airtime', function () {
    config(['nexvary.installed' => true]);
    Http::fake();
    $this->travelTo(now('UTC')->setDate(2026, 5, 15)->setTime(20, 59));
    $tenant = Tenant::factory()->create(['timezone' => 'Asia/Kuwait']);
    $role = Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create(['tenant_id' => $tenant->id])->assignRole($role);
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id])->assignRole($role);
    $account = BillingAccount::create(['tenant_id' => $tenant->id, 'name' => 'Lab', 'currency' => 'KWD',
        'type' => 'postpaid', 'balance' => '2.000000', 'enabled' => true]);
    $invoice = Invoice::create(['invoice_number' => 'INV-LAB', 'billing_account_id' => $account->id, 'status' => 'issued',
        'period_from' => '2026-04-01', 'period_to' => '2026-04-30', 'currency' => 'KWD',
        'minor_units' => 3, 'subtotal' => '1.010', 'tax' => '0.030', 'total' => '1.040']);
    $invoice->forceFill(['due_date' => '2026-05-15'])->save();
    $path = route('billing.invoices.receipt', $invoice);
    $show = fn ($state, $amount) => $this->get(route('billing.invoices.show', $invoice))->assertInertia(
        fn ($page) => $page->where('invoice.status', $state)->where('invoice.outstanding', $amount)
    );
    $partial = ['reference' => 'PAY-001', 'currency' => 'KWD', 'amount' => '0.501'];
    $this->actingAs($other)->post($path, $partial)->assertNotFound();
    $this->actingAs($admin);
    $show('issued', '1.040');
    $this->travel(1)->minutes();
    $show('overdue', '1.040');
    $this->post($path, ['currency' => 'USD'] + $partial)->assertConflict();
    $this->post($path, ['amount' => '0.0001'] + $partial)->assertUnprocessable();
    $this->post($path, ['amount' => '1.041'] + $partial)->assertConflict();
    $this->post($path, $partial)->assertRedirect();
    $this->post($path, $partial)->assertRedirect();
    $this->post($path, ['amount' => '0.500'] + $partial)->assertConflict();
    $show('overdue', '0.539');
    $id = DB::table('invoice_receipts')->sole()->id;
    $this->post($path, ['reference' => 'PAY-002', 'amount' => '0.539'] + $partial)->assertRedirect();
    $show('paid', '0.000');
    expect($invoice->fresh()->paid_at)->not->toBeNull();
    $refund = ['reference' => 'REF-001', 'amount' => '0.300', 'refund_of' => $id] + $partial;
    $this->post($path, $refund)->assertRedirect();
    $this->post($path, $refund)->assertRedirect();
    $this->post($path, ['reference' => 'REF-002'] + $refund)->assertConflict();
    $show('overdue', '0.300');
    expect($invoice->fresh()->paid_at)->toBeNull()
        ->and(DB::table('invoice_receipts')->count())->toBe(3)
        ->and(DB::table('invoice_receipts')->sum('amount'))->toBe('0.740000')
        ->and($account->fresh()->balance)->toBe('2.000000')
        ->and($account->ledgerEntries()->count())->toBe(0);
    Http::assertNothingSent();
});
