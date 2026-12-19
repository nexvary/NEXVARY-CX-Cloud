<?php

use App\Models\CallRecord;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(fn () => config(['nexvary.installed' => true]));

it('opens reports and exports filtered call records within the account tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    foreach ([
        [$tenant->id, '=match'],
        [$tenant->id, 'hidden-by-filter'],
        [Tenant::factory()->create()->id, 'match-other-tenant'],
    ] as [$tenantId, $caller]) {
        CallRecord::withoutGlobalScopes()->create([
            'uuid' => (string) Illuminate\Support\Str::uuid(),
            'tenant_id' => $tenantId,
            'caller_id_number' => $caller,
            'destination_number' => '1002',
            'direction' => 'internal',
            'started_at' => now(),
        ]);
    }

    $this->actingAs($user)->get('/reports')->assertRedirect('/call-center/records');
    $response = $this->get('/call-center/records/export?search=match')
        ->assertDownload('call-detail-records.csv');
    expect($response->streamedContent())->toContain("'=match")
        ->not->toContain('hidden-by-filter', 'match-other-tenant');
});

it('restricts PBX email information to the administrator', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/email')->assertForbidden();
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));
    $this->get('/email')->assertInertia(fn ($page) => $page->component('Settings/Email'));
});

it('restricts platform call reports and SMS to the selected active organization', function () {
    $selected = Tenant::factory()->create();
    $foreign = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => null])
        ->assignRole(Role::findOrCreate('superadmin', 'web'));
    foreach ([$selected, $foreign] as $index => $tenant) {
        $caller = 'fixture-caller-'.$index;
        CallRecord::withoutGlobalScopes()->create([
            'uuid' => (string) Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id,
            'caller_id_number' => $caller, 'destination_number' => '1002',
            'direction' => 'internal', 'started_at' => now(),
        ]);
        App\Models\SmsConversation::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id, 'did_number' => '+1555555010'.$index,
            'contact_number' => '+1555555020'.$index, 'status' => 'new',
        ]);
    }
    $foreignThread = App\Models\SmsConversation::forTenant($foreign->id)->sole();
    $this->actingAs($owner)->get('/call-center/records')->assertForbidden();
    $this->get('/call-center/records/export')->assertForbidden();
    $this->get('/sms')->assertForbidden();

    $this->withSession(['admin_selected_tenant_id' => $selected->id]);
    $this->get('/call-center/records')->assertInertia(fn ($page) => $page
        ->has('records.data', 1)->where('records.data.0.caller_id_number', 'fixture-caller-0'));
    expect($this->get('/call-center/records/export')->streamedContent())
        ->toContain('fixture-caller-0')->not->toContain('fixture-caller-1');
    $this->get('/sms')->assertInertia(fn ($page) => $page
        ->has('conversations.data', 1)->where('conversations.data.0.tenant_id', $selected->id));
    $this->get('/settings/security')->assertInertia(fn ($page) => $page
        ->component('Admin/Guide')->where('module', 'security')->where('auditExportAvailable', true));
    $this->get('/sms/'.$foreignThread->id)->assertNotFound();
    $this->postJson('/sms/'.$foreignThread->id, ['body' => 'Synthetic message'])->assertNotFound();
    config(['nexvary.telnyx.api_key' => 'synthetic-fixture']);
    App\Models\Did::create([
        'tenant_id' => $foreign->id, 'number' => $foreignThread->did_number,
        'sms_enabled' => true, 'enabled' => true,
    ]);
    $this->get('/sms')->assertInertia(fn ($page) => $page->where('senders', []));
    $this->postJson('/sms/new', [
        'from' => $foreignThread->did_number, 'to' => '+15555550300', 'body' => 'Synthetic message',
    ])->assertUnprocessable()->assertJsonValidationErrors('from');
    $this->assertDatabaseHas('sms_conversations', ['id' => $foreignThread->id, 'status' => 'new']);
    $this->assertDatabaseCount('sms_messages', 0);
});
