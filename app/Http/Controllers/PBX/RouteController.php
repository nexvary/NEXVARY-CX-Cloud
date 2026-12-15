<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\BusinessHours;
use App\Models\DayNightMode;
use App\Models\InboundRoute;
use App\Models\OutboundRoute;
use App\Models\PbxFlow;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\InboundNumberPolicy;
use App\Services\PBX\ManagedFusionPbxGateway;
use App\Services\PBX\OutboundRouteProvisioningService;
use App\Services\PBX\PbxMode;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Handles both inbound and outbound routes.
 * Route type (inbound|outbound) is determined by which named route was matched.
 *
 * Inbound routes:  dialplan/public context — match DID, transfer into tenant domain context.
 * Outbound routes: dialplan/{domain} context — match dialed number, bridge via gateway.
 */
class RouteController extends Controller
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $pbx,
        private readonly OutboundRouteProvisioningService $outbound,
        private readonly ManagedFusionPbxGateway $managed,
    ) {}

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function routeType(Request $request): string
    {
        return str_contains($request->route()->getName() ?? '', 'inbound') ? 'inbound' : 'outbound';
    }

    private function tenantId(Request $request): string
    {
        return TenantContext::id($request, 'PBX routes require a tenant context.');
    }

    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request): Response
    {
        $type = $this->routeType($request);
        $tenantId = $this->tenantId($request);

        if ($type === 'inbound') {
            $routes = InboundRoute::forTenant($tenantId)->with('trunk')->orderBy('priority')->get();
        } else {
            $routes = OutboundRoute::forTenant($tenantId)->with('trunk')->orderBy('priority')->get();
        }

        return Inertia::render('PBX/Routes/Index', [
            'type'   => $type,
            'routes' => $routes,
            'trunks' => $this->trunks($tenantId),
        ]);
    }

    // ── Create form ───────────────────────────────────────────────────────────

    public function create(Request $request): Response
    {
        $type = $this->routeType($request);
        $tenantId = $this->tenantId($request);

        return Inertia::render('PBX/Routes/Form', [
            'type'   => $type,
            'managedInbound' => $type === 'inbound' && PbxMode::fusionPbx(),
            'managedOutbound' => $type === 'outbound' && PbxMode::fusionPbx(),
            'canScope' => $type === 'outbound' && !PbxMode::fusionPbx()
                && isset(Tenant::findOrFail($tenantId)->settings[\App\Services\PBX\OutboundAdmission::POLICY]),
            'trunks' => $this->trunks($tenantId),
            ...($type === 'inbound' ? $this->inboundChoices($tenantId) : []),
        ]);
    }

    // ── Store ─────────────────────────────────────────────────────────────────

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $type   = $this->routeType($request);
        $tenant = Tenant::findOrFail($this->tenantId($request));

        if ($type === 'inbound') {
            return $this->storeInbound($request, $tenant);
        }

        return $this->storeOutbound($request, $tenant);
    }

    private function storeInbound(Request $request, Tenant $tenant): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $tenant->id;
        $domain = $tenant->sipDomain();

        $validated = $request->validate([
            'did'              => ['nullable', 'string', 'max:30',
                Rule::unique('inbound_routes', 'did')->where('tenant_id', $tenantId),
            ],
            'name'             => ['required', 'string', 'max:100'],
            'destination_type' => ['required', 'string', 'in:extension,ivr,queue,ring_group,voicemail,business_hours,day_night,workflow'],
            'destination'      => ['required', 'string', 'max:100'],
            // Trunk must belong to the same tenant — prevents using another tenant's gateway
            'trunk_id'         => ['nullable', 'uuid',
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'priority'         => ['integer', 'min:1', 'max:999'],
            'enabled'          => ['boolean'],
        ]);

        DB::transaction(function () use ($validated, $domain, $tenantId) {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $route = InboundRoute::create(['tenant_id' => $tenantId] + $validated)->refresh();
            $this->validateInboundDestination($route, $domain);
            $this->reconcileInbound($route, $domain, (bool) $route->enabled);
        });

        return redirect()->route('pbx.inbound_routes.index')
                         ->with('success', __('messages.route_created'));
    }

    private function storeOutbound(Request $request, Tenant $tenant): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $tenant->id;
        $domain = $tenant->sipDomain();

        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:100',
                Rule::unique('outbound_routes', 'name')->where('tenant_id', $tenantId),
            ],
            // Validate regex is syntactically safe; reject patterns with no meaning
            'dial_pattern' => ['required', 'string', 'max:200',
                function ($attr, $val, $fail) {
                    if (@preg_match('/^(?:' . $val . ')$/', '') === false) {
                        $fail('The dial pattern is not a valid regular expression.');
                    }
                },
            ],
            // Trunk must belong to the same tenant — prevents using another tenant's gateway
            'trunk_id'     => ['nullable', 'uuid',
                Rule::requiredIf(PbxMode::fusionPbx() && $request->boolean('enabled', true)),
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'trunk_prefix' => ['nullable', 'string', 'max:20',
                ...(PbxMode::fusionPbx() ? ['regex:/\A\+?[0-9]+\z/D'] : []),
            ],
            'scope' => ['nullable', 'in:admin,agent,supervisor'],
            'priority'     => ['integer', 'min:1', 'max:999'],
            'enabled'      => ['boolean'],
        ]);

        DB::transaction(function () use ($validated, $domain, $tenantId) {
            $this->outbound->lock($domain);
            if (!empty($validated['scope'])) {
                abort_if(PbxMode::fusionPbx() || !isset(Tenant::findOrFail($tenantId)->settings[\App\Services\PBX\OutboundAdmission::POLICY]), 409);
                $validated['allowed_roles'] = [$validated['scope']];
            }
            unset($validated['scope']);
            $route = OutboundRoute::create(['tenant_id' => $tenantId] + $validated);
            $this->outbound->reconcile($route->tenant_id, $domain, [$route->id]);
        });

        return redirect()->route('pbx.outbound_routes.index')
                         ->with('success', __('messages.route_created'));
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, string $id): Response
    {
        $route = $this->findRoute($request, $id);

        return Inertia::render('PBX/Routes/Form', [
            'type'     => $this->routeType($request),
            'managedInbound' => $route instanceof InboundRoute && PbxMode::fusionPbx(),
            'managedOutbound' => $route instanceof OutboundRoute && PbxMode::fusionPbx(),
            'route'    => $route->load('trunk'),
            'readonly' => true,
            'trunks'   => $this->trunks($route->tenant_id),
            ...($route instanceof InboundRoute ? $this->inboundChoices($route->tenant_id) : []),
        ]);
    }

    // ── Edit ──────────────────────────────────────────────────────────────────

    public function edit(Request $request, string $id): Response
    {
        $route = $this->findRoute($request, $id);

        return Inertia::render('PBX/Routes/Form', [
            'type'   => $this->routeType($request),
            'managedInbound' => $route instanceof InboundRoute && PbxMode::fusionPbx(),
            'managedOutbound' => $route instanceof OutboundRoute && PbxMode::fusionPbx(),
            'route'  => $route->load('trunk'),
            ...($route instanceof InboundRoute ? $this->inboundChoices($route->tenant_id) : []),
            'trunks' => $this->trunks($route->tenant_id),
        ]);
    }

    // ── Update ────────────────────────────────────────────────────────────────

    public function update(Request $request, string $id): \Illuminate\Http\RedirectResponse
    {
        $type   = $this->routeType($request);
        $route  = $this->findRoute($request, $id);
        $domain = Tenant::findOrFail($route->tenant_id)->sipDomain();

        if ($type === 'inbound') {
            return $this->updateInbound($request, $route, $domain);
        }
        return $this->updateOutbound($request, $route, $domain);
    }

    private function updateInbound(Request $request, InboundRoute $route, string $domain): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $route->tenant_id;

        $validated = $request->validate([
            'did'              => ['nullable', 'string', 'max:30',
                Rule::unique('inbound_routes', 'did')
                    ->where('tenant_id', $tenantId)
                    ->ignore($route->id),
            ],
            'name'             => ['required', 'string', 'max:100'],
            'destination_type' => ['required', 'string', 'in:extension,ivr,queue,ring_group,voicemail,business_hours,day_night,workflow'],
            'destination'      => ['required', 'string', 'max:100'],
            'trunk_id'         => ['nullable', 'uuid',
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'priority'         => ['integer', 'min:1', 'max:999'],
            'enabled'          => ['boolean'],
        ]);

        DB::transaction(function () use ($route, $validated, $domain) {
            Tenant::query()->lockForUpdate()->findOrFail($route->tenant_id);
            $route = InboundRoute::forTenant($route->tenant_id)->lockForUpdate()->findOrFail($route->id);
            $route->update($validated);
            $this->validateInboundDestination($route, $domain);
            $this->reconcileInbound($route, $domain, (bool) $route->enabled);
        });

        return redirect()->route('pbx.inbound_routes.index')
                         ->with('success', __('messages.route_updated'));
    }

    private function updateOutbound(Request $request, OutboundRoute $route, string $domain): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $route->tenant_id;

        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:100',
                Rule::unique('outbound_routes', 'name')
                    ->where('tenant_id', $tenantId)
                    ->ignore($route->id),
            ],
            'dial_pattern' => ['required', 'string', 'max:200',
                function ($attr, $val, $fail) {
                    if (@preg_match('/^(?:' . $val . ')$/', '') === false) {
                        $fail('The dial pattern is not a valid regular expression.');
                    }
                },
            ],
            'trunk_id'     => ['nullable', 'uuid',
                Rule::requiredIf(PbxMode::fusionPbx() && $request->boolean('enabled', true)),
                Rule::exists('trunks', 'id')->where('tenant_id', $tenantId),
            ],
            'trunk_prefix' => ['nullable', 'string', 'max:20',
                ...(PbxMode::fusionPbx() ? ['regex:/\A\+?[0-9]+\z/D'] : []),
            ],
            'priority'     => ['integer', 'min:1', 'max:999'],
            'enabled'      => ['boolean'],
        ]);

        DB::transaction(function () use ($route, $validated, $domain) {
            $this->outbound->lock($domain);
            $route = OutboundRoute::forTenant($route->tenant_id)->lockForUpdate()->findOrFail($route->id);
            $route->update($validated);
            $this->outbound->reconcile($route->tenant_id, $domain, [$route->id]);
        });

        return redirect()->route('pbx.outbound_routes.index')
                         ->with('success', __('messages.route_updated'));
    }

    // ── Destroy ───────────────────────────────────────────────────────────────

    public function destroy(Request $request, string $id): HttpResponse|\Illuminate\Http\RedirectResponse
    {
        $type   = $this->routeType($request);
        $route  = $this->findRoute($request, $id);
        $domain = Tenant::findOrFail($route->tenant_id)->sipDomain();

        DB::transaction(function () use ($route, $domain) {
            if ($route instanceof OutboundRoute) {
                $this->outbound->lock($domain);
            }
            $route = $route->newQuery()->forTenant($route->tenant_id)->lockForUpdate()->findOrFail($route->id);
            $route->delete();
            if ($route instanceof InboundRoute) {
                $this->reconcileInbound($route, $domain, false);
            } else {
                $this->outbound->reconcile($route->tenant_id, $domain, [$route->id]);
            }
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route("pbx.{$type}_routes.index")
                         ->with('success', __('messages.route_deleted'));
    }

    private function reconcileInbound(InboundRoute $route, string $domain, bool $enabled): void
    {
        $did = preg_replace('/\D/', '', $route->did ?? '');
        if ($enabled && $did !== '') {
            InboundNumberPolicy::assertAvailable($did, $route->id, 'did');
        }

        if (PbxMode::fusionPbx()) {
            if ($enabled && ($route->destination_type !== 'extension' || !is_string($route->did)
                || !preg_match('/\A\+?[0-9(). -]+\z/D', $route->did) || !preg_match('/\A[0-9]{3,20}\z/D', $did))) {
                throw ValidationException::withMessages(['destination' => __('Choose a numeric DID and an enabled FusionPBX extension.')]);
            }
            $this->managed->inbound($route->tenant_id, $route->id, [
                'enabled' => $enabled, 'number' => $did, 'destination' => $route->destination,
                'priority' => (int) $route->priority, 'trunk' => $route->trunk_id,
            ]);

            return;
        }

        $this->config->reconcileInboundRoute([
            'id'          => $route->id,
            'did'         => $did,
            'destination' => $route->destination,
            'domain'      => $domain,
        ] + ($route->destination_type === 'workflow' ? ['workflow' => true] : []), $enabled, $this->pbx->reloadDialplan(...));
    }

    private function trunks(string $tenantId)
    {
        return Trunk::forTenant($tenantId)->orderBy('name')->get(['id', 'name', 'sip_host', 'enabled']);
    }

    private function inboundChoices(?string $tenantId): array
    {
        if ($tenantId === null) {
            return [];
        }

        return [
            'schedules' => BusinessHours::forTenant($tenantId)->routable()->orderBy('name')->get(['id', 'name']),
            'dayNightModes' => DayNightMode::forTenant($tenantId)->routable()->orderBy('name')->get(['id', 'name']),
            'workflows' => PbxFlow::forTenant($tenantId)->routable(Tenant::findOrFail($tenantId)->sipDomain())
                ->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function validateInboundDestination(InboundRoute $route, string $domain): void
    {
        $model = match ($route->destination_type) {
            'business_hours' => BusinessHours::class,
            'day_night' => DayNightMode::class,
            'workflow' => PbxFlow::class,
            default => null,
        };
        if ($model === null) {
            return;
        }

        $destinations = $model::forTenant($route->tenant_id)->whereKey($route->destination);
        if ($route->enabled) {
            if ($model === PbxFlow::class) {
                $destinations->routable($domain);
            } else {
                $destinations->routable();
            }
        }
        if (!Str::isUuid($route->destination) || !$destinations->exists()) {
            throw ValidationException::withMessages(['destination' => __($model === PbxFlow::class
                ? 'pbx_flow.unpublished_destination' : 'business_hours.schedule_unavailable')]);
        }
    }

    // ── Route model binding ───────────────────────────────────────────────────

    private function findRoute(Request $request, string $id): InboundRoute|OutboundRoute
    {
        $type = $this->routeType($request);

        $tenantId = $this->tenantId($request);

        if ($type === 'inbound') {
            return InboundRoute::forTenant($tenantId)->findOrFail($id);
        }

        return OutboundRoute::forTenant($tenantId)->findOrFail($id);
    }
}
