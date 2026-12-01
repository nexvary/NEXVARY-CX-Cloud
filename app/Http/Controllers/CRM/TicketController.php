<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        $filters = $request->validate(['status' => ['nullable', Rule::in([...array_keys(Ticket::STATUS_TRANSITIONS), 'pending'])]]);
        $status = $filters['status'] ?? null;

        $tickets = $this->visibleTickets($request->user(), $tenantId)
            ->with($this->summaryRelations($tenantId))
            ->when($status !== null, fn (Builder $query) => $query->whereIn(
                'status', in_array($status, ['pending', 'in_progress'], true) ? ['pending', 'in_progress'] : [$status]
            ))
            ->latest()
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Ticket $ticket) => $ticket->only('id', 'subject', 'status', 'priority', 'created_at', 'contact', 'assignee'));

        return Inertia::render('CRM/Tickets/Index', [
            'tickets' => $tickets,
            'filters' => ['status' => $status === 'pending' ? 'in_progress' : $status],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($this->tenantId($request));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $ticket = Ticket::create([
            ...$this->validateForm($request, $tenantId, requiredDescription: true),
            'tenant_id' => $tenantId,
            'created_by' => $request->user()->id,
            'status' => 'open',
        ]);

        return redirect()->route('crm.tickets.show', $ticket)->with('success', __('tickets.created'));
    }

    public function show(Request $request, string $ticket): Response
    {
        $tenantId = $this->tenantId($request);
        $actor = $request->user();
        $canManage = Ticket::canManage($actor);
        $record = $this->find($actor, $tenantId, $ticket)->load($this->summaryRelations($tenantId));
        $replies = $record->replies()
            ->when(! $canManage, fn ($query) => $query->where('internal', false))
            ->with(['user' => fn ($query) => $query->where('tenant_id', $tenantId)->select('id', 'name')])
            ->latest()
            ->paginate(30)
            ->through(fn ($reply) => $reply->only('id', 'body', 'internal', 'created_at', 'user'));

        return Inertia::render('CRM/Tickets/Show', [
            'ticket' => $record->only('id', 'subject', 'description', 'status', 'priority', 'contact', 'assignee'),
            'replies' => $replies,
            'can_manage' => $canManage,
            'status_options' => $record->availableStatuses($actor),
            'assignees' => $canManage ? $this->activeUsers($tenantId)->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function edit(Request $request, string $ticket): Response
    {
        $tenantId = $this->tenantId($request);
        $record = $this->find($request->user(), $tenantId, $ticket)->load($this->summaryRelations($tenantId));

        return $this->form($tenantId, $record);
    }

    public function update(Request $request, string $ticket): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $record = DB::transaction(function () use ($request, $tenantId, $ticket) {
            $record = $this->find($request->user(), $tenantId, $ticket, forUpdate: true);
            $record->update($this->validateForm($request, $tenantId, requiredDescription: false));

            return $record;
        });

        return redirect()->route('crm.tickets.show', $record)->with('success', __('tickets.updated'));
    }

    public function destroy(Request $request, string $ticket): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(Ticket::canManage($actor), 403);
        $this->find($actor, $this->tenantId($request), $ticket)->delete();

        return redirect()->route('crm.tickets.index')->with('success', __('tickets.archived'));
    }

    public function assign(Request $request, string $ticket): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        abort_unless(Ticket::canManage($actor), 403);
        $tenantId = $this->tenantId($request);
        $record = $this->find($actor, $tenantId, $ticket);
        $data = $request->validate([
            'user_id' => [
                'present', 'nullable', 'uuid',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId)->where('active', true)->whereNull('deleted_at'),
            ],
        ]);
        $record->update(['assigned_to' => $data['user_id']]);

        return $this->updated($request);
    }

    public function changeStatus(Request $request, string $ticket): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $actor = $request->user();
        $status = $request->validate(['status' => ['required', Rule::in(array_keys(Ticket::STATUS_TRANSITIONS))]])['status'];

        DB::transaction(function () use ($tenantId, $actor, $ticket, $status) {
            $record = $this->find($actor, $tenantId, $ticket, forUpdate: true);
            if ($record->status === $status) {
                return;
            }

            if (! in_array($status, $record->availableStatuses($actor), true)) {
                throw ValidationException::withMessages(['status' => __('tickets.invalid_transition')]);
            }

            $record->update([
                'status' => $status,
                'resolved_at' => match ($status) {
                    'resolved' => now(),
                    'closed' => $record->resolved_at,
                    default => null,
                },
                'closed_at' => $status === 'closed' ? now() : null,
            ]);
        });

        return $this->updated($request);
    }

    public function reply(Request $request, string $ticket): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $tenantId = $this->tenantId($request);
        DB::transaction(function () use ($request, $actor, $tenantId, $ticket) {
            $record = $this->find($actor, $tenantId, $ticket, forUpdate: true);
            $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'internal' => ['sometimes', 'boolean']]);
            abort_if(($data['internal'] ?? false) && ! Ticket::canManage($actor), 403);
            $record->replies()->create([
                'user_id' => $actor->id,
                'body' => $data['body'],
                'internal' => $data['internal'] ?? false,
            ]);
        });

        return $this->updated($request);
    }

    private function tenantId(Request $request): string
    {
        $actor = $request->user();
        if ($actor->tenant_id !== null) {
            return $actor->tenant_id;
        }

        abort_unless($actor->hasRole('superadmin'), 403);
        $selection = $request->session()->get('admin_selected_tenant_id');
        $activeTenants = Tenant::query()->where('status', 'active');
        if ($selection === null) {
            $available = $activeTenants->limit(2)->pluck('id');
            abort_unless($available->count() === 1, 403, __('tickets.tenant_required'));

            return $available->sole();
        }

        abort_unless(is_string($selection) && Str::isUuid($selection), 403, __('tickets.tenant_required'));
        abort_unless($activeTenants->whereKey($selection)->exists(), 403, __('tickets.tenant_required'));

        return $selection;
    }

    private function visibleTickets(User $actor, string $tenantId): Builder
    {
        return Ticket::forTenant($tenantId)->visibleTo($actor);
    }

    private function find(User $actor, string $tenantId, string $ticket, bool $forUpdate = false): Ticket
    {
        abort_unless(Str::isUuid($ticket), 404);

        return $this->visibleTickets($actor, $tenantId)
            ->when($forUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->findOrFail($ticket);
    }

    private function summaryRelations(string $tenantId): array
    {
        return [
            'contact' => fn ($query) => $query->where('tenant_id', $tenantId)->whereNull('deleted_at')->select('id', 'name'),
            'assignee' => fn ($query) => $query->where('tenant_id', $tenantId)->whereNull('deleted_at')->select('id', 'name'),
        ];
    }

    private function activeUsers(string $tenantId): Builder
    {
        return User::query()->where('tenant_id', $tenantId)->where('active', true)->whereNull('deleted_at');
    }

    private function form(string $tenantId, ?Ticket $ticket = null): Response
    {
        return Inertia::render('CRM/Tickets/Form', [
            'ticket' => $ticket?->only('id', 'subject', 'description', 'priority', 'contact'),
            'priorities' => Ticket::PRIORITIES,
            'contacts' => Contact::forTenant($tenantId)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validateForm(Request $request, string $tenantId, bool $requiredDescription): array
    {
        if (! $request->exists('description') && $request->exists('body')) {
            $request->merge(['description' => $request->input('body')]);
        }
        if ($request->input('priority') === 'medium') {
            $request->merge(['priority' => 'normal']);
        }

        return $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'description' => [$requiredDescription ? 'required' : 'sometimes', 'string', 'max:10000'],
            'priority' => ['required', Rule::in(Ticket::PRIORITIES)],
            'contact_id' => ['nullable', 'uuid', Rule::exists('contacts', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ]);
    }

    private function updated(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', __('tickets.updated'));
    }
}
