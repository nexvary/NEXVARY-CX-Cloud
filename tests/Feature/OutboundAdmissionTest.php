<?php

use App\Models\BillingAccount;
use App\Models\Extension;
use App\Models\RateTable;
use App\Models\Tenant;
use App\Services\PBX\OutboundAdmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('authenticates the switch tenant, applies policy to rewritten digits, and keeps one hold per call', function () {
    config(['nexvary.freeswitch.admission_secret' => Str::random(48)]);
    $policy = ['outbound_policy' => ['allowed_prefixes' => ['99'], 'denied_prefixes' => ['998'],
        'concurrent_limit' => 1, 'maximum_seconds' => 60, 'reserve_spending' => true]];
    $tenant = Tenant::factory()->create(['settings' => $policy]);
    $foreign = Tenant::factory()->create(['settings' => $policy]);
    $rate = RateTable::create(['name' => 'Synthetic allowance', 'currency' => 'USD', 'enabled' => true]);
    $rate->rates()->create(['prefix' => '99', 'rate_per_minute' => '0.25'])
        ->forceFill(['connection_fee' => '0.10'])->saveOrFail();
    $first = Extension::factory()->create(['tenant_id' => $tenant->id, 'number' => 'Sales-01', 'enabled' => true]);
    $second = Extension::factory()->create(['tenant_id' => $foreign->id, 'number' => 'Sales-01', 'enabled' => true]);
    foreach ([[$tenant, $first], [$foreign, $second]] as [$owner, $extension]) {
        $account = BillingAccount::create(['tenant_id' => $owner->id, 'name' => 'Synthetic balance', 'type' => 'prepaid',
            'currency' => 'USD', 'balance' => '2.00', 'rate_table_id' => $rate->id, 'enabled' => true]);
        $extension->forceFill(['billing_account_id' => $account->id])->save();
    }
    $uuid = (string) Str::uuid();
    $input = ['tenant' => $tenant->id, 'token' => OutboundAdmission::credential($tenant->id), 'realm' => $tenant->sipDomain(),
        'extension' => 'Sales-01', 'call' => $uuid, 'destination' => '+9911'];
    $post = fn (array $change = []) => $this->call('POST', route('webhooks.freeswitch.outbound_admission'), $change + $input,
        server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    $post(['tenant' => $foreign->id])->assertUnauthorized();
    $post(['realm' => $foreign->sipDomain()])->assertForbidden()->assertContent('NX-UNAVAILABLE');
    $post(['destination' => '+9981'])->assertForbidden()->assertContent('NX-DENY:destination');
    $post(['destination' => '8811'])->assertForbidden()->assertContent('NX-DENY:destination');
    $post()->assertOk()->assertSee('NX-ADMIT:');
    $post()->assertOk()->assertSee('NX-ADMIT:');
    $post(['destination' => '+9912'])->assertForbidden()->assertContent('NX-UNAVAILABLE');
    $post(['call' => (string) Str::uuid()])->assertForbidden()->assertContent('NX-DENY:concurrency');
    $post(['tenant' => $foreign->id, 'token' => OutboundAdmission::credential($foreign->id),
        'realm' => $foreign->sipDomain(), 'call' => (string) Str::uuid()])->assertOk();

    $local = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)->sole();
    expect($local->call_uuid)->toBe($uuid)->and($local->destination)->toBe('+9911')
        ->and((string) $local->reserved_amount)->toBe('0.350000');
    expect(DB::table('outbound_call_reservations')->where('tenant_id', $foreign->id)->count())->toBe(1);
});
