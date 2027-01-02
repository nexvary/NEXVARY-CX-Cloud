<?php

use App\Models\BillingAccount;
use App\Models\CallRecord;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\InvoiceDrafts;
use App\Services\Billing\InvoiceMail;
use App\Services\Billing\RatingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('rechecks grants, retries temporary SMTP replies, stops permanent failures and delivers a matching invoice PDF once', function () {
    $this->travelTo(now('UTC')->setTime(12, 0));
    $owner = Tenant::factory()->create(['timezone' => 'UTC']);
    $role = Role::findOrCreate('admin', 'web');
    $actor = User::factory()->create(['tenant_id' => $owner->id, 'email' => 'invoice-admin@example.test'])->assignRole($role);
    $user = User::factory()->create(['tenant_id' => $owner->id, 'email' => 'invoice-owner@example.test'])->assignRole($role);
    $other = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'email' => 'outside@example.test'])->assignRole($role);
    $table = RateTable::create(['name' => 'Mail fixture', 'currency' => 'GBP', 'enabled' => true]);
    $table->rates()->create(['prefix' => '44', 'rate_per_minute' => '0.36']);
    $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Mail account',
        'currency' => 'GBP', 'rate_table_id' => $table->id, 'enabled' => true]);
    CallRecord::create(['uuid' => (string) Str::uuid(), 'tenant_id' => $owner->id, 'billing_account_id' => $account->id,
        'direction' => 'outbound', 'caller_id_number' => '1001', 'destination_number' => '+441234',
        'started_at' => now()->subMinute(), 'ended_at' => now(), 'billable_seconds' => 60, 'duration_seconds' => 60]);
    expect(app(RatingEngine::class)->rateUnratedCalls($account))->toBe(1);
    $drafts = app(InvoiceDrafts::class);
    $day = now()->toDateString();
    $draft = $drafts->create($owner->id, ['account_id' => $account->id, 'period_from' => $day, 'period_to' => $day]);
    $service = app(InvoiceMail::class);
    $queue = fn ($parent = null) => $service->enqueue($owner->id, $draft->id, $actor->id, $user->id, $parent);
    expect(fn () => $queue())->toThrow(HttpException::class);
    $bill = $drafts->issue($owner->id, $draft->id, now()->addWeek()->toDateString());
    expect(fn () => $service->enqueue($owner->id, $bill->id, $actor->id, $other->id))->toThrow(HttpException::class);
    $deliver = function ($id, $smtp, $expected) use ($service, $bill) {
        $sink = new Process(['python3', base_path('tests/fixtures/invoice_smtp.py'), $smtp, $bill->invoice_number]);
        $sink->setTimeout(20)->start();
        try {
            expect($sink->waitUntil(fn ($type, $text) => $type === 'out' && str_contains($text, "\n")))->toBeTrue();
            if ($expected === 'sent') {
                expect($service->dispatchDue((int) $sink->getOutput()))->toBe(['sent' => 1])
                    ->and($service->dispatchDue((int) $sink->getOutput()))->toBe([]);
                $result = DB::table('invoice_mail_outbox')->where('id', $id)->value('state');
            } else {
                $result = $service->deliver($id, (int) $sink->getOutput());
            }
            expect($sink->wait())->toBe(0, $sink->getErrorOutput());
            expect($result)->toBe($expected);
            if ($smtp === '250') {
                expect(trim($sink->getOutput()))->toEndWith('verified-invoice');
            }
        } finally {
            $sink->stop(1);
        }
    };
    $id = $queue();
    expect($queue())->toBe($id);
    $deliver($id, '451', 'retry');
    expect($service->deliver($id, 1025))->toBe('idle');
    expect($service->dispatchDue(1025))->toBe([]);
    $this->travel(2)->minutes();
    $deliver($id, '250', 'sent');
    expect($service->deliver($id, 1025))->toBe('idle');
    $second = $queue($id);
    expect($queue($id))->toBe($second);
    $deliver($second, '550', 'rejected');
    $this->travel(10)->minutes();
    expect($service->deliver($second, 1025))->toBe('idle');
    $third = $queue($second);
    $user->removeRole($role);
    expect($service->deliver($third, 1025))->toBe('revoked')
        ->and(DB::table('invoice_mail_outbox')->where('state', 'sent')->count())->toBe(1);
    $this->assertDatabaseCount('invoice_mail_outbox', 3);
});
