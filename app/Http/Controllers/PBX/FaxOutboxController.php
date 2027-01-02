<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\FaxUsage;
use App\Services\PBX\FaxOutbox;
use App\Services\PBX\FaxEmailNotice;
use App\Services\PBX\FaxRoute;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class FaxOutboxController extends Controller
{
    public function __construct(private readonly FaxOutbox $outbox) {}

    private function drafts(Request $request): \Illuminate\Database\Query\Builder
    {
        return DB::table('fax_drafts')->where('tenant_id', $this->tenant($request)->id)
            ->where('actor_id', $request->user()->id);
    }

    private function contacts(Request $request): \Illuminate\Database\Query\Builder
    {
        return DB::table('fax_contacts')->where('tenant_id', $this->tenant($request)->id)
            ->where('actor_id', $request->user()->id);
    }

    public function saveContacts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contacts' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'contacts.*' => ['array:number,label'],
            'contacts.*.number' => ['required', 'string', 'regex:/^[0-9]{1,16}$/D', 'distinct:strict'],
            'contacts.*.label' => ['required', 'string', 'max:80', 'not_regex:/\\p{C}/u'],
        ]);
        $tenant = $this->tenant($request);
        DB::transaction(function () use ($request, $tenant, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($data['contacts'] as $index => $contact) {
                $line = Extension::forTenant($tenant->id)->where('number', $contact['number'])
                    ->where('enabled', true)->where('forward_enabled', false)->lockForUpdate()->first();
                if (! $line || ! empty($line->follow_me_destinations)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["contacts.$index.number" => __('fax.extension_unavailable')]);
                }
                $this->contacts($request)->updateOrInsert([
                    'tenant_id' => $tenant->id, 'actor_id' => $request->user()->id, 'extension_id' => $line->id,
                ], fn ($exists) => ['label' => Crypt::encryptString($contact['label'])]
                    + ($exists ? [] : ['id' => (string) Str::uuid()]));
            }
            abort_if($this->contacts($request)->count() > 500, 409);
        });

        return back();
    }

    public function removeContact(Request $request, string $contact): RedirectResponse
    {
        abort_unless($this->contacts($request)->where('id', $contact)->delete(), 404);

        return back();
    }

    public function draft(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $file = $request->validate(['document' => ['required', 'file', 'mimes:pdf', 'max:4096']])['document'];
        $id = (string) Str::uuid();
        $actor = $request->user()->id;
        $encrypted = Crypt::encryptString("{$tenant->id}:{$actor}:{$id}:".$file->get());
        DB::transaction(function () use ($tenant, $actor, $id, $encrypted, $request) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_if($this->drafts($request)->count() >= 10, 409);
            DB::table('fax_drafts')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor,
                'id' => $id, 'document' => $encrypted, 'created_at' => now()]);
        });

        return back();
    }

    public function retrieve(Request $request, string $draft): Response
    {
        $row = $this->drafts($request)->where('id', $draft)->firstOrFail();
        $prefix = "{$row->tenant_id}:{$row->actor_id}:{$row->id}:";
        $bytes = Crypt::decryptString($row->document);
        abort_unless(str_starts_with($bytes, $prefix.'%PDF-'), 404);

        return response(substr($bytes, strlen($prefix)), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="draft.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function discard(Request $request, string $draft): RedirectResponse
    {
        DB::transaction(function () use ($request, $draft) {
            $actor = $request->user();
            $tenant = $this->tenant($request);
            abort_unless($this->drafts($request)->where('id', $draft)->delete(), 404);
            DB::table('audit_logs')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id,
                'user_id' => $actor->id, 'action' => 'fax.draft.deleted', 'created_at' => now(), 'updated_at' => now(),
                'new_values' => json_encode(['draft_id' => $draft], JSON_THROW_ON_ERROR)]);
        });

        return back();
    }

    public function mobile(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $filter = $request->validate(['filter' => ['nullable', 'in:scheduled,sending,failed,delivered,uncertain,archive']])['filter'] ?? null;
        $asOf = now()->startOfSecond();
        $query = FaxUsage::jobs($tenant, $request->user()->id);
        if ($filter === 'scheduled') {
            $query->where('state', 'queued')->where('available_at', '>', $asOf);
        } elseif ($filter === 'sending') {
            $query->where(fn ($q) => $q->whereIn('state', ['dispatching', 'submitted'])->orWhere(fn ($q) => $q
                ->where('state', 'queued')->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', $asOf))));
        } elseif ($filter === 'archive') {
            $query->whereIn('state', ['delivered', 'failed']);
        } elseif ($filter !== null) {
            $query->where('state', $filter);
        }
        $jobs = $query->with(['attempts' => fn ($query) => $query->where('tenant_id', $tenant->id)])->orderByDesc('created_at')->orderByDesc('id')->paginate(30)
            ->through(fn ($job) => $job->only(['id', 'destination', 'pages', 'state', 'created_at', 'available_at']) + [
                'delayed' => $job->state === 'queued' && $job->available_at?->gt($asOf) === true,
                'attempts' => $job->attempts->values(),
                'confirmed_at' => $job->confirmedAt(),
                'retryable' => $job->state === 'failed' && $job->destination === null && $job->actor_id === $request->user()->id,
            ]);
        $available = $this->outbox->available();
        $lines = $available ? Extension::forTenant($tenant->id)->where('enabled', true)->where('forward_enabled', false)
            ->orderBy('number')->get(['id', 'number', 'follow_me_destinations'])
            ->filter(fn ($ext) => empty($ext->follow_me_destinations))->map->only(['id', 'number'])->values() : [];

        return response()->json(['jobs' => $jobs, 'lines' => $lines])->header('Cache-Control', 'private, no-store');
    }

    public function mobileStore(Request $request): Response
    {
        $data = $request->validate([
            'extension_id' => ['required', 'uuid'], 'document' => ['required', 'file', 'max:4096'],
            'delay' => ['nullable', 'integer', 'between:0,43200'],
            'destination' => ['prohibited'], 'external' => ['prohibited'],
        ]);
        $job = $this->outbox->queue($this->tenant($request), $request->user(), $data['extension_id'],
            $data['document'], null, false, (int) ($data['delay'] ?? 0));

        return response()->json(['id' => $job->id], 202)->header('Cache-Control', 'private, no-store');
    }

    public function mobileRetry(Request $request, string $job): Response
    {
        $tenant = $this->tenant($request);
        FaxUsage::jobs($tenant, $request->user()->id)->whereNull('destination')->where('actor_id', $request->user()->id)->findOrFail($job);
        $this->outbox->retry($tenant, $request->user(), $job);

        return response()->json(['id' => $job], 202)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $available = $this->outbox->available();
        $external = $available && app(FaxRoute::class)->enabled($tenant)
            && ($request->user()->isSystemOwner() || $request->user()->tenant_id === $tenant->id);
        $extensions = $available ? Extension::forTenant($tenant->id)->where('enabled', true)->where('forward_enabled', false)
            ->orderBy('number')->get(['id', 'number', 'description', 'follow_me_destinations'])
            ->filter(fn (Extension $extension) => empty($extension->follow_me_destinations))
            ->map(fn (Extension $extension) => $extension->only(['id', 'number', 'description']))->values() : [];
        $contacts = $this->contacts($request)->whereIn('extension_id', collect($extensions)->pluck('id'))
            ->get(['id', 'label', 'extension_id'])->map(fn ($row) => [
                'id' => $row->id, 'extension_id' => $row->extension_id, 'label' => Crypt::decryptString($row->label),
            ]);
        $canReport = app(FaxEmailNotice::class)->reportRecipient($tenant, $request->user()) !== null;
        $filters = $request->validate([
            'state' => ['nullable', 'in:queued,failed,uncertain,submitted,dispatching,delivered,archive'],
            'reference' => ['nullable', 'uuid'],
        ]);
        $state = $filters['state'] ?? null;
        $reference = $filters['reference'] ?? null;
        $watch = [];
        if ($request->hasHeader('X-Fax-Watch')) {
            $watch = explode(',', $request->header('X-Fax-Watch'));
            abort_if(count($watch) > 30 || ! collect($watch)->every(fn ($id) => Str::isUuid($id)), 422);
        }
        $jobs = FaxUsage::jobs($tenant, $request->user()->id)
            ->when($watch, fn ($query) => $query->whereIn('id', $watch))
            ->when($reference, fn ($query) => $query->where(fn ($match) => $match->where('id', $reference)->orWhere('call_uuid', $reference)))
            ->when(! $watch && $state, fn ($query) => $state === 'archive'
                ? $query->whereIn('state', ['delivered', 'failed'])
                : $query->where('state', $state))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(30, ['id', 'tenant_id', 'destination', 'pages', 'state', 'created_at', 'finished_at', 'available_at', 'actor_id', 'fax_trunk_id', 'call_uuid'], 'page', $watch ? 1 : null)->withQueryString();
        $names = \App\Models\User::where('tenant_id', $tenant->id)->whereIn('id', $jobs->pluck('actor_id'))->pluck('name', 'id');
        $gateways = \App\Models\Trunk::forTenant($tenant->id)->whereIn('id', $jobs->pluck('fax_trunk_id'))->pluck('name', 'id');
        $records = \Illuminate\Support\Facades\DB::table('call_records')->where('tenant_id', $tenant->id)
            ->whereIn('uuid', $jobs->pluck('call_uuid'))->pluck('uuid')->flip();
        $jobs->getCollection()->load(['attempts' => fn ($query) => $query->where('tenant_id', $tenant->id)]);
        $drafts = $this->drafts($request)->latest()->get(['id', 'created_at']);
        $jobs->through(fn ($job) => $job->only(['id', 'destination', 'pages', 'state', 'created_at', 'finished_at', 'available_at']) + [
            'actor' => $names[$job->actor_id] ?? ($request->user()->id === $job->actor_id ? $request->user()->name : null),
            'attempts' => $job->attempts->values(),
            'confirmed_at' => $job->confirmedAt(),
            'gateway' => $gateways[$job->fax_trunk_id] ?? null,
            'call' => isset($records[$job->call_uuid]) ? $job->call_uuid : null,
        ]);

        $watchScope = hash_hmac('sha256', $tenant->id.':'.$request->user()->id, config('app.key'));

        return Inertia::render('PBX/Fax/Outbox', compact('watchScope', 'contacts', 'drafts', 'available', 'external', 'extensions', 'jobs', 'state', 'reference', 'canReport'))
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'extension_id' => ['required', 'uuid'],
            'external' => ['sometimes', 'boolean'],
            'delay' => ['nullable', 'integer', 'between:0,43200'],
            'report' => ['sometimes', 'boolean'],
            'destination' => ['required_if:external,1,true', 'nullable', 'string', 'regex:'.FaxRoute::E164],
            'document' => ['required', 'file', 'max:4096'],
        ]);
        if (isset($data['destination']) && !$request->boolean('external')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['destination' => __('fax.route_unavailable')]);
        }
        $this->outbox->queue($this->tenant($request), $request->user(), $data['extension_id'], $data['document'], $data['destination'] ?? null, $request->boolean('report'), (int) ($data['delay'] ?? 0));

        return to_route('pbx.fax.outbox');
    }

    public function retry(Request $request, string $job): RedirectResponse
    {
        $this->outbox->retry($this->tenant($request), $request->user(), $job);

        return to_route('pbx.fax.outbox');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('fax.tenant')));
        $ability = match ($request->route()->getActionMethod()) {
            'index', 'mobile', 'retrieve' => 'read',
            'saveContacts', 'removeContact' => 'manage',
            'draft' => 'create',
            'discard' => 'delete',
            'store', 'mobileStore', 'retry', 'mobileRetry' => 'send',
            default => abort(403),
        };
        abort_unless(FaxUsage::allows($tenant, $request->user()->id, $ability), 403);

        return $tenant;
    }
}
