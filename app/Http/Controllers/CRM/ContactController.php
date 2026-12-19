<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\CallRecord;
use App\Models\Contact;
use App\Models\SmsConversation;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    private const CSV_FIELDS = ['name', 'email', 'phone', 'company', 'notes', 'tags', 'enabled'];

    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        $search = $this->search($request);
        $query = $this->contactQuery($tenantId, $search);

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
        $tenantId = $contact->tenant_id;
        $phone = Contact::uniqueIdForPhone($tenantId, $contact->phone) === $contact->id ? $contact->phone : null;
        $contact->load(['tickets' => fn ($tickets) => $tickets->visibleTo($request->user())
            ->where('tenant_id', $tenantId)->latest()->limit(20)
            ->select(['id', 'contact_id', 'subject', 'status'])]);
        $threads = SmsConversation::forTenant($tenantId)->where(function ($query) use ($contact, $phone) {
            $query->where('contact_id', $contact->id);
            if ($phone !== null) {
                $query->orWhere(fn ($unassigned) => $unassigned->whereNull('contact_id')->where('contact_number', $phone));
            }
        })->latest('last_message_at')->limit(20)->get(['id', 'contact_number', 'status']);
        $contact->setRelation('smsConversations', $threads);
        $calls = $phone === null ? [] : CallRecord::forTenant($tenantId)
            ->where(fn ($q) => $q->where('caller_id_number', $phone)->orWhere('destination_number', $phone))
            ->latest('started_at')->limit(20)->get(['id', 'direction', 'started_at', 'duration_seconds']);

        return Inertia::render('CRM/Contacts/Show', ['contact' => $contact, 'related_calls' => $calls]);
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

    public function destroy(Request $request, Contact $contact): \Illuminate\Http\Response|RedirectResponse
    {
        $this->authorizeContact($request, $contact);
        $contact->delete();

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('crm.contacts.index')->with('success', __('messages.contact_deleted'));
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        $query = $this->contactQuery($this->mobileTenant($request), $this->search($request));

        return response()->json($query->paginate(25, ['id', 'name', 'company', 'enabled']));
    }

    public function mobileShow(Request $request, Contact $contact): JsonResponse
    {
        abort_unless($contact->tenant_id === $this->mobileTenant($request), 404);

        return response()->json($this->mobileFields($contact));
    }

    public function mobileStore(Request $request): JsonResponse
    {
        $contact = Contact::create($this->validated($request) + ['tenant_id' => $this->mobileTenant($request)]);

        return response()->json($this->mobileFields($contact->refresh()), 201);
    }

    public function mobileUpdate(Request $request, Contact $contact): JsonResponse
    {
        abort_unless($contact->tenant_id === $this->mobileTenant($request), 404);
        $contact->update($this->validated($request));

        return response()->json($this->mobileFields($contact));
    }

    private function mobileTenant(Request $request): string
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403);

        return $tenantId;
    }

    private function mobileFields(Contact $contact): array
    {
        return $contact->only(['id', 'name', 'email', 'phone', 'company', 'notes', 'enabled']);
    }

    private function search(Request $request): string
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return trim($filters['search'] ?? '');
    }

    private function contactQuery(string $tenantId, string $search): Builder
    {
        $query = Contact::forTenant($tenantId)->latest();
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn ($q) => $q->whereLike('name', $pattern)
                ->orWhereLike('email', $pattern)->orWhereLike('phone', $pattern)->orWhereLike('company', $pattern));
        }

        return $query;
    }

    public function export(Request $request): StreamedResponse
    {
        $tenantId = $this->tenantId($request);

        return response()->streamDownload(function () use ($tenantId): void {
            $output = fopen('php://output', 'wb');
            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, self::CSV_FIELDS, ',', '"', '');
                foreach (Contact::forTenant($tenantId)->lazyById() as $contact) {
                    fputcsv($output, [
                        $this->csvEscape($contact->name),
                        $this->csvEscape($contact->email),
                        $this->csvEscape($contact->phone),
                        $this->csvEscape($contact->company),
                        $this->csvEscape($contact->notes),
                        json_encode(array_values($contact->tags ?? []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        $contact->enabled ? '1' : '0',
                    ], ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, 'contacts.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public function import(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $data = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);
        $input = fopen($data['file']->getRealPath(), 'rb');
        if ($input === false) {
            throw ValidationException::withMessages(['file' => __('contacts.import_invalid')]);
        }
        try {
            $header = fgetcsv($input, 0, ',', '"', '');
            if (is_array($header) && isset($header[0]) && str_starts_with($header[0], "\xEF\xBB\xBF")) {
                $header[0] = substr($header[0], 3);
            }
            if ($header !== self::CSV_FIELDS) {
                throw ValidationException::withMessages(['file' => __('contacts.import_invalid')]);
            }

            $count = DB::transaction(function () use ($input, $tenantId): int {
                $count = 0;
                $rowNumber = 1;
                while (($row = fgetcsv($input, 0, ',', '"', '')) !== false) {
                    $rowNumber++;
                    if ($row === [null]) {
                        continue;
                    }
                    if ($count >= 1000 || count($row) !== count(self::CSV_FIELDS) || !mb_check_encoding($row, 'UTF-8')) {
                        throw ValidationException::withMessages(['file' => __('contacts.import_row', ['row' => $rowNumber])]);
                    }
                    $values = array_combine(self::CSV_FIELDS, $row);
                    $values['tags'] = $values['tags'] === '' ? [] : json_decode($values['tags'], true, 8);
                    $values['enabled'] = $values['enabled'] === '' ? true
                        : filter_var($values['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    foreach (['name', 'email', 'phone', 'company', 'notes'] as $key) {
                        $value = (string) $values[$key];
                        if (str_starts_with($value, "'") && $this->csvEscape(substr($value, 1)) === $value) {
                            $value = substr($value, 1);
                        }
                        $values[$key] = $value === '' ? null : $value;
                    }

                    $validator = Validator::make($values, $this->rules());
                    if (!is_array($values['tags']) || !array_is_list($values['tags']) || $validator->fails()) {
                        throw ValidationException::withMessages(['file' => __('contacts.import_row', ['row' => $rowNumber])]);
                    }
                    Contact::create($validator->validated() + ['tenant_id' => $tenantId]);
                    $count++;
                }
                if ($count === 0) {
                    throw ValidationException::withMessages(['file' => __('contacts.import_invalid')]);
                }

                return $count;
            });
        } finally {
            fclose($input);
        }

        return redirect()->route('crm.contacts.index')->with('success', __('contacts.imported', ['count' => $count]));
    }

    private function csvEscape(?string $value): string
    {
        $text = $value ?? '';

        return preg_match("~\\A(?:['\\t\\r\\n]|[ \\t]*[=+@-])~", $text) ? "'".$text : $text;
    }

    private function validated(Request $request): array
    {
        return $request->validate($this->rules());
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'distinct', 'max:64'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    private function tenantId(Request $request): string
    {
        return TenantContext::id($request, __('contacts.tenant_required'));
    }

    private function authorizeContact(Request $request, Contact $contact): void
    {
        abort_unless($contact->tenant_id === $this->tenantId($request), 404);
    }
}
