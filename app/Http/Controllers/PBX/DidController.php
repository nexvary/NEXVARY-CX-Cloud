<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallQueue;
use App\Models\Did;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\InboundNumberPolicy;
use App\Services\PBX\ManagedFusionPbxGateway;
use App\Services\PBX\PbxMode;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DidController extends Controller
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $pbx,
        private readonly ManagedFusionPbxGateway $managed,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/DIDs/Index', [
            'dids' => Did::forTenant($this->tenantId($request))->latest()->paginate(25),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        $validated = $request->validate([
            // DID numbers are globally unique — a public telephone number must not
            // be assigned to two tenants. The DB has a global unique constraint on
            // dids.number; this validation gives a friendly 422 before it trips.
            'number'           => ['required', 'string', 'max:30', 'unique:dids,number'],
            'description'      => ['nullable', 'string', 'max:255'],
            // Trunk must belong to the same tenant
            'trunk_id'         => ['nullable', 'uuid',
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'destination_type' => ['nullable', 'string', 'in:extension,ivr,queue,ring_group,voicemail'],
            'destination_id'   => ['nullable', 'uuid'],
            'enabled'          => ['boolean'],
        ]);

        DB::transaction(function () use ($tenantId, $validated) {
            $did = Did::create(['tenant_id' => $tenantId] + $validated)->refresh();
            $this->applyDialplan($did);
        });

        return redirect()->route('pbx.dids.index')
                         ->with('success', __('messages.did_created'));
    }

    public function show(Request $request, Did $did): Response
    {
        return $this->form($request, $did, true);
    }

    public function edit(Request $request, Did $did): Response
    {
        return $this->form($request, $did);
    }

    public function update(Request $request, Did $did): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request, $did);

        $validated = $request->validate([
            'number'           => ['required', 'string', 'max:30',
                Rule::unique('dids', 'number')->ignore($did->id),
            ],
            'description'      => ['nullable', 'string', 'max:255'],
            'trunk_id'         => ['nullable', 'uuid',
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'destination_type' => ['nullable', 'string', 'in:extension,ivr,queue,ring_group,voicemail'],
            'destination_id'   => ['nullable', 'uuid'],
            'enabled'          => ['boolean'],
        ]);

        DB::transaction(function () use ($did, $validated) {
            $current = Did::forTenant($did->tenant_id)->lockForUpdate()->findOrFail($did->id);
            $current->update($validated);
            $this->applyDialplan($current);
        });

        return redirect()->route('pbx.dids.index')
                         ->with('success', __('messages.did_updated'));
    }

    public function destroy(Request $request, Did $did): \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
    {
        $this->tenantId($request, $did);
        DB::transaction(function () use ($did) {
            $current = Did::forTenant($did->tenant_id)->lockForUpdate()->findOrFail($did->id);
            $this->removeDialplan($current);
            $current->delete();
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('pbx.dids.index')
                         ->with('success', __('messages.did_deleted'));
    }

    private function form(Request $request, ?Did $did = null, bool $readonly = false): Response
    {
        $tenantId = $this->tenantId($request, $did);
        $destinations = PbxMode::fusionPbx() ? ['extension' => $this->managed->inboundExtensions($tenantId)] : $this->localDestinations($tenantId);

        return Inertia::render('PBX/DIDs/Form', [
            'did' => $did,
            'readonly' => $readonly,
            'trunks' => Trunk::forTenant($tenantId)->orderBy('name')->get(['id', 'name']),
            'destinations' => $destinations,
        ]);
    }

    private function localDestinations(string $tenantId): array
    {
        $destinations = [];
        foreach (['extension' => Extension::class, 'ivr' => IvrMenu::class, 'queue' => CallQueue::class, 'ring_group' => RingGroup::class] as $type => $model) {
            $label = $type === 'extension' ? 'number' : 'name';
            $destinations[$type] = $model::forTenant($tenantId)->where('enabled', true)->orderBy($label)
                ->get(['id', $label])->map(fn ($destination) => [
                    'id' => $destination->id, 'name' => $destination->{$label},
                ]);
        }

        return $destinations;
    }

    private function tenantId(Request $request, ?Did $did = null): string
    {
        $tenantId = TenantContext::id($request, 'DID configuration requires a tenant context.');
        abort_if($did !== null && $did->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function applyDialplan(Did $did): void
    {
        if (!$did->enabled || !$did->destination_type) {
            $this->removeDialplan($did);

            return;
        }

        $tenant = Tenant::find($did->tenant_id);
        $number = preg_replace('/\D/', '', $did->number);
        if (!$tenant?->isActive() || !preg_match('/\A[0-9]{3,20}\z/', $number)
            || !preg_match('/\A\+?[0-9(). -]+\z/', $did->number)) {
            throw ValidationException::withMessages(['number' => __('Choose a numeric DID and an active tenant context.')]);
        }
        InboundNumberPolicy::assertAvailable($number, $did->id, 'number');
        $destination = $this->resolveDestination($did, $tenant);

        if (PbxMode::fusionPbx()) {
            $this->managed->inbound($tenant->id, $did->id, [
                'enabled' => true, 'number' => $number, 'destination' => $destination, 'trunk' => $did->trunk_id,
            ]);

            return;
        }

        $this->config->reconcileInboundRoute([
            'id' => $did->id,
            'did' => $number,
            'destination' => $destination,
            'domain' => $tenant->sipDomain(),
            'accept_e164_prefix' => true,
        ], true, $this->pbx->reloadDialplan(...));
    }

    private function removeDialplan(Did $did): void
    {
        if (PbxMode::fusionPbx()) {
            $this->managed->inbound($did->tenant_id, $did->id, ['enabled' => false]);

            return;
        }
        $this->config->reconcileInboundRoute(['id' => $did->id], false, $this->pbx->reloadDialplan(...));
    }

    private function resolveDestination(Did $did, Tenant $tenant): string
    {
        if (PbxMode::fusionPbx()) {
            $extensions = $did->destination_type === 'extension' ? $this->managed->inboundExtensions($tenant->id) : [];
            $destination = collect($extensions)->firstWhere('id', $did->destination_id);
            if (!$destination) {
                throw ValidationException::withMessages(['destination_id' => __('Choose an enabled FusionPBX extension in this organization.')]);
            }

            return $destination['name'];
        }
        $model = match ($did->destination_type) {
            'extension' => Extension::class,
            'ivr' => IvrMenu::class,
            'queue' => CallQueue::class,
            'ring_group' => RingGroup::class,
            default => null,
        };
        $field = $model === Extension::class ? 'number' : 'id';
        $destination = $model && $did->destination_id
            ? $model::forTenant($tenant->id)->whereKey($did->destination_id)->where('enabled', true)->value($field)
            : null;
        if (!$destination || ($field === 'number' && !preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $destination))) {
            throw ValidationException::withMessages(['destination_id' => __('Choose an enabled destination in this organization.')]);
        }

        return $destination;
    }
}
