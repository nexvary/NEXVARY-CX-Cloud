<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\CRM\CrmTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $search = trim($filters['search'] ?? '');
        $query = Contact::forTenant($tenantId)->latest();
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn ($q) => $q->whereLike('name', $pattern)
                ->orWhereLike('email', $pattern)->orWhereLike('phone', $pattern)->orWhereLike('company', $pattern));
        }

        return Inertia::render('CRM/Contacts/Index', [
            'contacts' => $query->paginate(30)->withQueryString(),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->tenantId($request);

        return Inertia::render('CRM/Contacts/Form', ['contact' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        Contact::create($this->validated($request) + ['tenant_id' => $this->tenantId($request)]);

        return redirect()->route('crm.contacts.index')->with('success', __('messages.contact_created'));
    }

    public function show(Request $request, Contact $contact): Response
    {
        $this->authorizeContact($request, $contact);
        $contact->load([
            'tickets' => fn ($tickets) => $tickets->visibleTo($request->user())
                ->where('tenant_id', $contact->tenant_id)->latest()->limit(20)
                ->select(['id', 'contact_id', 'subject', 'status']),
            'smsConversations' => fn ($threads) => $threads->where('tenant_id', $contact->tenant_id)
                ->latest('last_message_at')->limit(20)->select(['id', 'contact_id', 'contact_number', 'status']),
        ]);

        return Inertia::render('CRM/Contacts/Show', compact('contact'));
    }

    public function edit(Request $request, Contact $contact): Response
    {
        $this->authorizeContact($request, $contact);

        return Inertia::render('CRM/Contacts/Form', compact('contact'));
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $this->authorizeContact($request, $contact);
        $contact->update($this->validated($request));

        return redirect()->route('crm.contacts.index')->with('success', __('messages.contact_updated'));
    }

    public function destroy(Request $request, Contact $contact): RedirectResponse
    {
        $this->authorizeContact($request, $contact);
        $contact->delete();

        return redirect()->route('crm.contacts.index')->with('success', __('messages.contact_deleted'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'distinct', 'max:64'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
    }

    private function tenantId(Request $request): string
    {
        return CrmTenant::id($request, __('contacts.tenant_required'));
    }

    private function authorizeContact(Request $request, Contact $contact): void
    {
        abort_unless($contact->tenant_id === $this->tenantId($request), 404);
    }
}
