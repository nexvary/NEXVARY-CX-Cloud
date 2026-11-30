<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallQueue;
use App\Models\Did;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\Tenant;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\InboundNumberPolicy;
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
    ) {}

    public function index(): Response
    {
        return Inertia::render('PBX/DIDs/Index', [
            'dids' => Did::with('trunk')->latest()->paginate(25),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('PBX/DIDs/Form');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $request->user()->tenant_id;

        $validated = $request->validate([
            // DID numbers are globally unique — a public telephone number must not
            // be assigned to two tenants. The DB has a global unique constraint on
            // dids.number; this validation gives a friendly 422 before it trips.
            'number'           => ['required', 'string', 'unique:dids,number'],
            'description'      => ['nullable', 'string'],
            // Trunk must belong to the same tenant
            'trunk_id'         => ['nullable', 'uuid',
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'destination_type' => ['nullable', 'string', 'in:extension,ivr,queue,ring_group,voicemail'],
            'destination_id'   => ['nullable', 'uuid'],
            'enabled'          => ['boolean'],
        ]);

        DB::transaction(function () use ($validated) {
            $did = Did::create($validated)->refresh();
            $this->applyDialplan($did);
        });

        return redirect()->route('pbx.dids.index')
                         ->with('success', __('messages.did_created'));
    }

    public function show(Did $did): Response
    {
        return Inertia::render('PBX/DIDs/Form', ['did' => $did->load('trunk'), 'readonly' => true]);
    }

    public function edit(Did $did): Response
    {
        return Inertia::render('PBX/DIDs/Form', ['did' => $did->load('trunk')]);
    }

    public function update(Request $request, Did $did): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $request->user()->tenant_id;

        $validated = $request->validate([
            'number'           => ['required', 'string',
                Rule::unique('dids', 'number')->ignore($did->id),
            ],
            'description'      => ['nullable', 'string'],
            'trunk_id'         => ['nullable', 'uuid',
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'destination_type' => ['nullable', 'string', 'in:extension,ivr,queue,ring_group,voicemail'],
            'destination_id'   => ['nullable', 'uuid'],
            'enabled'          => ['boolean'],
        ]);

        DB::transaction(function () use ($did, $validated) {
            $current = Did::lockForUpdate()->findOrFail($did->id);
            $current->update($validated);
            $this->applyDialplan($current);
        });

        return redirect()->route('pbx.dids.index')
                         ->with('success', __('messages.did_updated'));
    }

    public function destroy(Did $did): \Illuminate\Http\RedirectResponse
    {
        DB::transaction(function () use ($did) {
            $current = Did::lockForUpdate()->findOrFail($did->id);
            $this->config->reconcileInboundRoute(['id' => $current->id], false, $this->pbx->reloadDialplan(...));
            $current->delete();
        });

        return redirect()->route('pbx.dids.index')
                         ->with('success', __('messages.did_deleted'));
    }

    private function applyDialplan(Did $did): void
    {
        if (!$did->enabled || !$did->destination_type) {
            $this->config->reconcileInboundRoute(['id' => $did->id], false, $this->pbx->reloadDialplan(...));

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

        $this->config->reconcileInboundRoute([
            'id' => $did->id,
            'did' => $number,
            'destination' => $destination,
            'domain' => $tenant->sipDomain(),
            'accept_e164_prefix' => true,
        ], true, $this->pbx->reloadDialplan(...));
    }

    private function resolveDestination(Did $did, Tenant $tenant): string
    {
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
