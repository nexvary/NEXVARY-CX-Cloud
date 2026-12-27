<?php

use App\Models\BillingAccount;
use App\Models\Contact;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

// ── Shared helpers ────────────────────────────────────────────────────────────

function crmAdmin(): array
{
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('admin', 'web'));
    return [$tenant, $user];
}

// ── CRM — Contacts ────────────────────────────────────────────────────────────

it('admin can create a contact', function () {
    [, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/crm/contacts', [
            'name'  => 'Jane Doe',
            'email' => 'jane@example.test',
            'phone' => '+15555550100',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('contacts', ['email' => 'jane@example.test']);
});

it('contact belongs to the creating user tenant', function () {
    [$tenant, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/crm/contacts', ['name' => 'Bob', 'email' => 'bob@example.test']);

    $contact = Contact::first();
    expect($contact->tenant_id)->toBe($tenant->id);
});

it('contact index returns only own tenant records', function () {
    [$tenantA, $userA] = crmAdmin();
    [$tenantB, $userB] = crmAdmin();

    // Seed one contact per tenant directly
    \Illuminate\Support\Facades\DB::table('contacts')->insert([
        [
            'id'         => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'  => $tenantA->id,
            'name'       => 'Alice',
            'first_name' => 'Alice',
            'email'      => 'alice@a.test',
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ],
        [
            'id'         => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'  => $tenantB->id,
            'name'       => 'Bob',
            'first_name' => 'Bob',
            'email'      => 'bob@b.test',
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ],
    ]);

    $this->actingAs($userA)
        ->get('/crm/contacts')
        ->assertOk()
        ->assertInertia(fn ($page) =>
            $page->has('contacts.data', 1)
                 ->where('contacts.data.0.email', 'alice@a.test')
        );
});

it('tenant A cannot view or modify tenant B contact', function () {
    [$tenantA, $userA] = crmAdmin();
    [$tenantB, $userB] = crmAdmin();

    $bContact = Contact::create([
        'tenant_id' => $tenantB->id,
        'name'      => 'Bob',
        'email'     => 'bob@b.test',
    ]);

    // Route model binding applies BelongsToTenant scope → 404
    $this->actingAs($userA)
        ->get("/crm/contacts/{$bContact->id}")
        ->assertNotFound();
});

it('admin can delete a contact', function () {
    [, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/crm/contacts', ['name' => 'ToDelete', 'email' => 'del@example.test']);

    $contact = Contact::first();

    $this->actingAs($user)
        ->delete("/crm/contacts/{$contact->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('contacts', ['id' => $contact->id]);
});

it('contact name is required', function () {
    [, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/crm/contacts', ['email' => 'nada@example.test'])
        ->assertSessionHasErrors('name');
});

// ── Billing — Accounts ────────────────────────────────────────────────────────

it('admin can create a billing account', function () {
    [, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/billing/accounts', [
            'name'     => 'Main Account',
            'currency' => 'USD',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('billing_accounts', ['name' => 'Main Account', 'currency' => 'USD']);
});

it('billing account belongs to the creating user tenant', function () {
    [$tenant, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/billing/accounts', ['name' => 'Corp', 'currency' => 'GBP']);

    $account = BillingAccount::first();
    expect($account->tenant_id)->toBe($tenant->id);
});

it('billing account index returns only own tenant records', function () {
    [$tenantA, $userA] = crmAdmin();
    [$tenantB, $userB] = crmAdmin();

    \Illuminate\Support\Facades\DB::table('billing_accounts')->insert([
        [
            'id'           => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'    => $tenantA->id,
            'name'         => 'Account A',
            'currency'     => 'USD',
            'balance'      => 0,
            'credit_limit' => 0,
            'created_at'   => now()->toDateTimeString(),
            'updated_at'   => now()->toDateTimeString(),
        ],
        [
            'id'           => (string) \Illuminate\Support\Str::uuid(),
            'tenant_id'    => $tenantB->id,
            'name'         => 'Account B',
            'currency'     => 'EUR',
            'balance'      => 0,
            'credit_limit' => 0,
            'created_at'   => now()->toDateTimeString(),
            'updated_at'   => now()->toDateTimeString(),
        ],
    ]);

    $this->actingAs($userA)
        ->get('/billing/accounts')
        ->assertOk()
        ->assertInertia(fn ($page) =>
            $page->has('accounts.data', 1)
                 ->where('accounts.data.0.name', 'Account A')
        );
});

it('tenant A cannot view tenant B billing account', function () {
    [$tenantA, $userA] = crmAdmin();
    [$tenantB,]        = crmAdmin();

    $bAccount = BillingAccount::create([
        'tenant_id'    => $tenantB->id,
        'name'         => 'B Corp',
        'currency'     => 'EUR',
        'balance'      => 0,
        'credit_limit' => 0,
    ]);

    $this->actingAs($userA)
        ->get("/billing/accounts/{$bAccount->id}")
        ->assertNotFound();
});

it('non-admin cannot access billing routes', function () {
    $tenant = Tenant::factory()->create();
    $user   = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->assignRole(Role::findOrCreate('agent', 'web'));

    $this->actingAs($user)
        ->get('/billing/accounts')
        ->assertForbidden();
});

it('currency must be three characters', function () {
    [, $user] = crmAdmin();

    $this->actingAs($user)
        ->post('/billing/accounts', ['name' => 'Bad', 'currency' => 'US'])
        ->assertSessionHasErrors('currency');
});

it('loads scoped contact forms and activity and supports case-insensitive company search', function () {
    [$tenant, $actor] = crmAdmin();
    [$otherTenant] = crmAdmin();
    $this->actingAs($actor)->get(route('crm.contacts.create'))->assertInertia(fn ($page) => $page
        ->component('CRM/Contacts/Form')->where('contact', null));
    $this->post(route('crm.contacts.store'), [
        'name' => 'Synthetic contact', 'company' => 'Northwind Fixture', 'notes' => 'Synthetic notes',
        'tags' => ['support'], 'tenant_id' => $otherTenant->id,
    ])->assertRedirect(route('crm.contacts.index'));

    $contact = Contact::query()->sole();
    expect($contact->tenant_id)->toBe($tenant->id);
    $makeThread = fn (string $tenantId, string $number) => \App\Models\SmsConversation::create([
        'tenant_id' => $tenantId, 'contact_id' => $contact->id, 'did_number' => $number,
        'contact_number' => '+12025550151', 'status' => 'open',
    ]);
    $ownThread = $makeThread($tenant->id, '+12025550152');
    $makeThread($otherTenant->id, '+12025550153');

    $this->get(route('crm.contacts.show', $contact))->assertInertia(fn ($page) => $page
        ->component('CRM/Contacts/Show')->where('contact.notes', 'Synthetic notes')
        ->where('contact.tags', ['support'])->has('contact.sms_conversations', 1)
        ->where('contact.sms_conversations.0.id', $ownThread->id));
    $this->get(route('crm.contacts.edit', $contact))->assertInertia(fn ($page) => $page
        ->component('CRM/Contacts/Form')->where('contact.id', $contact->id));
    $this->patch(route('crm.contacts.update', $contact), ['name' => 'Renamed fixture', 'enabled' => false])
        ->assertRedirect(route('crm.contacts.index'));
    $this->get(route('crm.contacts.index', ['search' => 'northwind fixture']))->assertInertia(fn ($page) => $page
        ->has('contacts.data', 1)->where('contacts.data.0.name', 'Renamed fixture')
        ->where('contacts.data.0.enabled', false));
});

it('keeps the platform contact workflow inside its selected organization', function () {
    [$tenant] = crmAdmin();
    [$otherTenant] = crmAdmin();
    $other = Contact::create(['tenant_id' => $otherTenant->id, 'name' => 'Foreign contact']);
    $owner = User::factory()->create(['tenant_id' => null]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));

    $this->actingAs($owner)->get(route('crm.contacts.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $tenant->id])
        ->get(route('crm.contacts.index'))->assertInertia(fn ($page) => $page->has('contacts.data', 0));
    $this->get(route('crm.contacts.show', $other))->assertNotFound();
    $this->patch(route('crm.contacts.update', $other), ['name' => 'Foreign change'])->assertNotFound();
    $this->post(route('crm.contacts.store'), ['name' => 'Scoped platform contact'])->assertRedirect();
    expect(Contact::forTenant($tenant->id)->sole()->name)->toBe('Scoped platform contact');
});

it('imports contact CSV atomically and exports only its organization with spreadsheet-safe cells', function () {
    [$tenant, $actor] = crmAdmin();
    [$foreign] = crmAdmin();
    Contact::create(['tenant_id' => $foreign->id, 'name' => 'Foreign CSV fixture']);
    Contact::create(['tenant_id' => $tenant->id, 'name' => '=Synthetic formula text', 'phone' => '+12025550161']);
    $this->actingAs($actor);
    $file = fn (string $content) => \Illuminate\Http\UploadedFile::fake()->createWithContent('contacts.csv', $content);
    $header = "name,email,phone,company,notes,tags,enabled\n";
    $invalid = $header."Synthetic valid row,,+12025550162,Fixture,,[],1\nInvalid email,outside,,,,[],1\n";
    $this->post(route('crm.contacts.import'), ['file' => $file($invalid)])->assertSessionHasErrors('file');
    expect(Contact::forTenant($tenant->id)->count())->toBe(1);

    $valid = $header."جهة اتصال تجريبية,,+12025550162,Fixture,Message,[],0\n";
    $this->post(route('crm.contacts.import'), ['file' => $file($valid)])->assertRedirect(route('crm.contacts.index'));
    $imported = Contact::forTenant($tenant->id)->where('phone', '+12025550162')->sole();
    expect($imported->name)->toBe('جهة اتصال تجريبية')->and($imported->enabled)->toBeFalse();

    $export = $this->get(route('crm.contacts.export'))->assertOk()->assertDownload('contacts.csv')->streamedContent();
    expect(str_starts_with($export, "\xEF\xBB\xBF".$header))->toBeTrue();
    expect($export)->toContain("'=Synthetic formula text", "'+12025550161", $imported->name)->not->toContain('Foreign CSV fixture');
    $this->post(route('crm.contacts.import'), ['file' => $file($export)])->assertRedirect();
    expect(Contact::forTenant($tenant->id)->where('phone', '+12025550161')->pluck('name')->all())
        ->toBe(['=Synthetic formula text', '=Synthetic formula text']);
});

it('shows legacy messages and calls only for a unique phone within the contact organization', function () {
    [$tenant, $actor] = crmAdmin();
    [$foreign] = crmAdmin();
    $phone = '+12025550171';
    $contact = Contact::create(['tenant_id' => $tenant->id, 'name' => 'History fixture', 'phone' => $phone]);
    Contact::create(['tenant_id' => $foreign->id, 'name' => 'Foreign fixture', 'phone' => $phone]);
    $call = fn (string $tenantId) => \App\Models\CallRecord::create([
        'tenant_id' => $tenantId, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'direction' => 'inbound',
        'caller_id_number' => $phone, 'destination_number' => '1001', 'duration_seconds' => 12, 'started_at' => now(),
    ]);
    $own = $call($tenant->id);
    $call($foreign->id);
    $thread = \App\Models\SmsConversation::create([
        'tenant_id' => $tenant->id, 'did_number' => '+12025550172', 'contact_number' => $phone, 'status' => 'open',
    ]);
    \App\Models\SmsConversation::create([
        'tenant_id' => $foreign->id, 'did_number' => '+12025550173', 'contact_number' => $phone, 'status' => 'open',
    ]);
    $this->actingAs($actor)->get(route('crm.contacts.show', $contact))->assertInertia(fn ($page) => $page
        ->has('related_calls', 1)->where('related_calls.0.id', $own->id)
        ->has('contact.sms_conversations', 1)->where('contact.sms_conversations.0.id', $thread->id));
    Contact::create(['tenant_id' => $tenant->id, 'name' => 'Ambiguous fixture', 'phone' => $phone]);
    $this->get(route('crm.contacts.show', $contact))->assertInertia(fn ($page) => $page
        ->has('related_calls', 0)->has('contact.sms_conversations', 0));
    $this->patch(route('crm.contacts.update', $contact), ['name' => $contact->name, 'phone' => str_repeat('7', 31)])
        ->assertSessionHasErrors('phone');
});

it('supports scoped mobile contact search, creation, details and editing', function () {
    [$tenant, $actor] = crmAdmin();
    [$foreign] = crmAdmin();
    $outside = Contact::create(['tenant_id' => $foreign->id, 'name' => 'Foreign mobile fixture', 'company' => 'Shared fixture']);
    $this->getJson('/api/mobile/v1/crm/contacts')->assertUnauthorized();
    $this->withToken($actor->createToken('Fixture CRM', ['mobile'])->plainTextToken)
        ->getJson('/api/mobile/v1/status?include=details')->assertOk()->assertJsonPath('capabilities.crm_contacts', true);
    $own = $this->postJson('/api/mobile/v1/crm/contacts', [
        'name' => 'Native scoped fixture', 'phone' => '+12025550171', 'company' => 'Shared fixture',
        'notes' => 'Synthetic CRM note', 'tenant_id' => $foreign->id,
    ])->assertCreated()->assertJsonMissingPath('tenant_id')->json('id');
    expect(Contact::forTenant($tenant->id)->sole()->id)->toBe($own);
    $this->getJson('/api/mobile/v1/crm/contacts?search=shared%20fixture')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own)->assertJsonMissingPath('data.0.notes');
    $this->getJson('/api/mobile/v1/crm/contacts/'.$own)->assertOk()->assertJsonPath('notes', 'Synthetic CRM note');
    $this->patchJson('/api/mobile/v1/crm/contacts/'.$own, ['name' => 'Updated native fixture', 'phone' => '', 'enabled' => false])
        ->assertOk()->assertJsonPath('phone', null)->assertJsonPath('enabled', false);
    $this->getJson('/api/mobile/v1/crm/contacts/'.$outside->id)->assertNotFound();
    $this->patchJson('/api/mobile/v1/crm/contacts/'.$outside->id, ['name' => 'Foreign update'])->assertNotFound();
});

it('edits billing accounts with scoped contacts and matching enabled tariffs', function () {
    [$tenant, $actor] = crmAdmin();
    [$foreign] = crmAdmin();
    $own = Contact::create(['tenant_id' => $tenant->id, 'name' => 'Own billing contact']);
    $external = Contact::create(['tenant_id' => $foreign->id, 'name' => 'Foreign billing contact']);
    $usd = \App\Models\RateTable::create(['name' => 'Fixture USD rate', 'currency' => 'USD', 'enabled' => true]);
    $eur = \App\Models\RateTable::create(['name' => 'Fixture EUR rate', 'currency' => 'EUR', 'enabled' => true]);

    $this->actingAs($actor)->get(route('billing.accounts.create'))->assertInertia(fn ($page) => $page
        ->component('Billing/Accounts/Form')->has('contacts', 1)->where('contacts.0.id', $own->id));
    $input = ['name' => 'Billing account fixture', 'currency' => 'USD', 'credit_limit' => '18.270000',
        'rate_table_id' => $usd->id, 'contact_id' => $own->id];
    $this->post(route('billing.accounts.store'), array_replace($input, ['contact_id' => $external->id]))
        ->assertSessionHasErrors('contact_id');
    $this->post(route('billing.accounts.store'), array_replace($input, ['rate_table_id' => $eur->id]))
        ->assertSessionHasErrors('rate_table_id');
    $this->post(route('billing.accounts.store'), array_replace($input, ['credit_limit' => '18.271']))
        ->assertSessionHasErrors('credit_limit');
    $this->post(route('billing.accounts.store'), $input)->assertRedirect(route('billing.accounts.index'));
    $account = BillingAccount::forTenant($tenant->id)->sole();

    $this->get(route('billing.accounts.edit', $account))->assertInertia(fn ($page) => $page
        ->component('Billing/Accounts/Form')->where('account.credit_limit', '18.270000'));
    $account->update(['balance' => '8.253143']);
    $this->get(route('billing.accounts.show', $account))->assertInertia(fn ($page) => $page
        ->component('Billing/Accounts/Show')->where('account.balance', '8.253143')
        ->where('account.contact.name', $own->name)->where('account.rate_table.name', $usd->name));
    $this->patch(route('billing.accounts.update', $account), ['name' => $account->name, 'currency' => 'EUR'])
        ->assertSessionHasErrors('currency');
    $this->delete(route('billing.accounts.destroy', $account))->assertSessionHasErrors('account');
    $this->patch(route('billing.accounts.update', $account), [
        'name' => $account->name, 'currency' => 'USD', 'credit_limit' => '20.25', 'enabled' => false,
    ])->assertRedirect();
    expect($account->refresh()->balance)->toBe('8.253143')->and($account->credit_limit)->toBe('20.250000')
        ->and($account->enabled)->toBeFalse();
});

it('requires a platform organization before listing or managing its billing accounts', function () {
    [$tenant] = crmAdmin();
    [$foreign] = crmAdmin();
    $owner = User::factory()->create(['tenant_id' => null]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $other = BillingAccount::create(['tenant_id' => $foreign->id, 'name' => 'Foreign account fixture', 'currency' => 'USD']);
    $this->actingAs($owner)->get(route('billing.accounts.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $tenant->id])
        ->get(route('billing.accounts.index'))->assertInertia(fn ($page) => $page->has('accounts.data', 0));
    $this->get(route('billing.accounts.show', $other))->assertNotFound();
    $this->post(route('billing.accounts.store'), ['name' => 'Selected account fixture', 'currency' => 'USD'])
        ->assertRedirect();
    expect(BillingAccount::forTenant($tenant->id)->sole()->name)->toBe('Selected account fixture');
});

it('posts an adjustment once and reconciles the exact account balance', function () {
    [$tenant, $actor] = crmAdmin();
    [$foreign, $otherActor] = crmAdmin();
    $account = BillingAccount::create([
        'tenant_id' => $tenant->id, 'name' => 'Adjustment fixture', 'currency' => 'USD', 'balance' => '2.100000',
    ]);
    $other = BillingAccount::create(['tenant_id' => $foreign->id, 'name' => 'Foreign adjustment fixture', 'currency' => 'USD']);
    $input = ['operation_id' => (string) \Illuminate\Support\Str::uuid(),
        'amount' => '-0.123456', 'reason' => 'Synthetic correction'];
    $this->actingAs($otherActor)->post(route('billing.accounts.adjust', $account), $input)->assertNotFound();
    $this->actingAs($actor)->get(route('billing.accounts.show', $account))->assertInertia(fn ($page) => $page
        ->where('reconciliation.status', 'uninitialized'));
    $this->post(route('billing.accounts.adjust', $other), $input)->assertNotFound();
    $this->post(route('billing.accounts.adjust', $account), $input)->assertRedirect(route('billing.accounts.show', $account));
    $this->post(route('billing.accounts.adjust', $account), $input)->assertRedirect();
    $this->post(route('billing.accounts.adjust', $account), array_replace($input, ['amount' => '3.000000']))
        ->assertSessionHasErrors('amount');
    expect($account->refresh()->balance)->toBe('1.976544')->and($account->ledgerEntries()->count())->toBe(2);
    $this->get(route('billing.accounts.show', $account))->assertInertia(fn ($page) => $page
        ->where('reconciliation.status', 'balanced')->where('reconciliation.ledger_total', '1.976544')
        ->where('ledger.0.reason', 'Synthetic correction')->missing('ledger.0.recorded_by'));

    $account->update(['balance' => '2.000000']);
    $this->get(route('billing.accounts.show', $account))->assertInertia(fn ($page) => $page
        ->where('reconciliation.status', 'mismatch'));
    $this->post(route('billing.accounts.adjust', $account), array_replace($input, [
        'operation_id' => (string) \Illuminate\Support\Str::uuid(),
    ]))->assertSessionHasErrors('amount');
    expect($account->ledgerEntries()->count())->toBe(2);
});

it('suggests the selected tenant tariff per currency and freezes the confirmed choice on creation', function () {
    $owners = [crmAdmin(), crmAdmin()];
    foreach ($owners as $i => [$tenant]) {
        $table = App\Models\RateTable::create(['name' => "Plan $i", 'enabled' => true, 'currency' => 'USD']);
        $table->rates()->create(['prefix' => '44', 'rate_per_minute' => $i ? '0.30' : '0.60']);
        $tables[] = $table;
        $this->artisan('nexvary:billing:default-tariff', ['tenant' => $tenant->id, 'currency' => 'USD', 'table' => $table->id])->assertSuccessful();
    }
    foreach ($owners as $i => [$tenant, $user]) {
        $params = ['tenant' => $tenant->id, 'table' => $tables[$i]->id];
        $this->artisan('nexvary:billing:default-tariff', $params + ['currency' => 'GBP'])->assertFailed();
        $choice = $this->actingAs($user)->get('/billing/accounts/create')->assertOk()->inertiaProps('defaultTariffs');
        expect($choice)->toBe(['USD' => $tables[$i]->id]);
        $this->post('/billing/accounts', ['name' => 'New', 'currency' => 'USD', 'rate_table_id' => $choice['USD']])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->artisan('nexvary:billing:default-tariff', ['table' => 'clear', 'currency' => 'USD'] + $params)->assertSuccessful();
        expect($this->get('/billing/accounts/create')->inertiaProps('defaultTariffs'))->toBe([]);
        $account = BillingAccount::forTenant($tenant->id)->sole();
        expect(app(App\Services\Billing\RatingEngine::class)->quote($account, '+44123', 60)['amount'])
            ->toBe($i ? '0.300000' : '0.600000');
    }
});
