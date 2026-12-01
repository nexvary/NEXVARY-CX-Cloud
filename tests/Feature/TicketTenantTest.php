<?php

use App\Models\Contact;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['nexvary.installed' => true]);
});

function ticketActor(?Tenant $tenant, ?string $role = null): User
{
    $actor = User::factory()->create(['tenant_id' => $tenant?->id]);
    if ($role !== null) {
        $actor->assignRole(Role::findOrCreate($role, 'web'));
    }

    return $actor;
}

function storedTicket(Tenant $tenant, User $creator, array $attributes = []): Ticket
{
    return Ticket::create([
        'tenant_id' => $tenant->id,
        'created_by' => $creator->id,
        'subject' => 'Synthetic support ticket',
        'description' => 'Synthetic description',
        'status' => 'open',
        'priority' => 'normal',
        ...$attributes,
    ]);
}

it('opens only the selected tenant ticket records and selectors', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $adminA = ticketActor($a, 'admin');
    $adminB = ticketActor($b, 'admin');
    $owner = ticketActor(null, 'superadmin');
    $contactA = Contact::create(['tenant_id' => $a->id, 'name' => 'Contact A']);
    $contactB = Contact::create(['tenant_id' => $b->id, 'name' => 'Contact B']);
    $ticketA = storedTicket($a, $adminA, ['contact_id' => $contactA->id]);
    $ticketB = storedTicket($b, $adminB, ['contact_id' => $contactB->id]);
    storedTicket($b, $adminB, ['status' => 'pending']);

    $this->actingAs($adminA)->get(route('crm.tickets.index'))->assertInertia(fn ($page) => $page
        ->component('CRM/Tickets/Index')->has('tickets.data', 1)
        ->where('tickets.data.0.id', $ticketA->id)->where('tickets.data.0.contact.name', $contactA->name));
    $this->get(route('crm.tickets.create'))->assertInertia(fn ($page) => $page
        ->component('CRM/Tickets/Form')->has('contacts', 1)->where('contacts.0.id', $contactA->id));
    $this->get(route('crm.tickets.edit', $ticketA))->assertInertia(fn ($page) => $page
        ->component('CRM/Tickets/Form')->where('ticket.description', $ticketA->description));
    $this->get(route('crm.tickets.show', $ticketA))->assertInertia(fn ($page) => $page
        ->component('CRM/Tickets/Show')->has('assignees', 1)->where('assignees.0.id', $adminA->id));
    $this->get(route('crm.tickets.show', Str::uuid()))->assertNotFound();

    $this->actingAs($adminB)->get(route('crm.tickets.index', ['status' => 'in_progress']))->assertInertia(fn ($page) => $page
        ->has('tickets.data', 1)->where('tickets.data.0.status', 'pending'));
    expect(Ticket::visibleTo($adminB)->find($ticketA->id))->toBeNull();

    $this->actingAs($owner)->get(route('crm.tickets.index'))->assertForbidden();
    $this->withSession(['admin_selected_tenant_id' => $b->id])->get(route('crm.tickets.show', $ticketB))
        ->assertInertia(fn ($page) => $page->where('ticket.id', $ticketB->id));
});

it('persists schema fields and protects assignment, internal notes and archival', function () {
    $tenant = Tenant::factory()->create();
    $admin = ticketActor($tenant, 'admin');
    $agent = ticketActor($tenant, 'agent');
    $peer = ticketActor($tenant, 'agent');
    $contact = Contact::create(['tenant_id' => $tenant->id, 'name' => 'Synthetic contact']);
    $payload = [
        'subject' => 'Customer needs help', 'body' => 'Synthetic message',
        'priority' => 'medium', 'contact_id' => $contact->id,
    ];

    $this->actingAs($admin)->post(route('crm.tickets.store'), $payload)->assertRedirect();
    $ticket = Ticket::sole();
    $this->assertDatabaseHas('tickets', [
        'id' => $ticket->id, 'tenant_id' => $tenant->id, 'created_by' => $admin->id,
        'description' => $payload['body'], 'status' => 'open', 'priority' => 'normal',
        'contact_id' => $contact->id,
    ]);
    $this->patchJson(route('crm.tickets.assign', $ticket), ['user_id' => $agent->id])->assertOk();
    $this->patchJson(route('crm.tickets.assign', $ticket), ['user_id' => (string) Str::uuid()])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->postJson(route('crm.tickets.replies.store', $ticket), ['body' => 'Private note', 'internal' => true])->assertOk();

    $this->actingAs($peer)->get(route('crm.tickets.index'))->assertInertia(fn ($page) => $page->has('tickets.data', 0));
    $this->actingAs($agent)->get(route('crm.tickets.show', $ticket))->assertInertia(fn ($page) => $page
        ->where('can_manage', false)->has('replies.data', 0));
    $this->patchJson(route('crm.tickets.assign', $ticket), ['user_id' => null])->assertForbidden();
    $this->postJson(route('crm.tickets.replies.store', $ticket), ['body' => 'Open reply'])->assertOk();
    $this->postJson(route('crm.tickets.replies.store', $ticket), ['body' => 'Staff only', 'internal' => true])->assertForbidden();
    $this->delete(route('crm.tickets.destroy', $ticket))->assertForbidden();

    $this->actingAs($admin)->get(route('crm.tickets.show', $ticket))->assertInertia(fn ($page) => $page->has('replies.data', 2));
    $this->delete(route('crm.tickets.destroy', $ticket))->assertRedirect(route('crm.tickets.index'));
    $this->assertSoftDeleted($ticket);
    $this->assertDatabaseCount('ticket_replies', 2);
});

it('enforces the ticket transitions and preserves the resolution timestamp on close', function () {
    $tenant = Tenant::factory()->create();
    $admin = ticketActor($tenant, 'admin');
    $ticket = storedTicket($tenant, $admin);
    $statusUrl = route('crm.tickets.status', $ticket);

    $this->actingAs($admin)->patchJson($statusUrl, ['status' => 'closed'])->assertUnprocessable();
    $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'open', 'closed_at' => null]);
    $this->patchJson($statusUrl, ['status' => 'in_progress'])->assertOk();
    $this->patchJson($statusUrl, ['status' => 'resolved'])->assertOk();
    $resolved = $ticket->fresh()->resolved_at;
    expect($resolved)->not->toBeNull();
    $this->patchJson($statusUrl, ['status' => 'closed'])->assertOk();
    expect($ticket->fresh()->resolved_at->equalTo($resolved))->toBeTrue()
        ->and($ticket->fresh()->closed_at)->not->toBeNull();
    $this->patchJson($statusUrl, ['status' => 'open'])->assertOk();
    $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'status' => 'open', 'resolved_at' => null, 'closed_at' => null]);
});

it('keeps the mobile ticket count within the authenticated tenant and assigned work', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $adminA = ticketActor($a, 'admin');
    $adminB = ticketActor($b, 'admin');
    $agent = ticketActor($a, 'agent');
    storedTicket($a, $adminA, ['assigned_to' => $agent->id]);
    storedTicket($a, $adminA);
    storedTicket($b, $adminB);
    $this->mock(FreeSwitchService::class)->shouldReceive('healthCheck')->andReturn(['connected' => true]);

    $token = $agent->createToken('ticket-alert-fixture', ['mobile']);
    $this->withToken($token->plainTextToken)->getJson('/api/mobile/v1/alerts')->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('data.0.message', '1 open support ticket(s)');
});
