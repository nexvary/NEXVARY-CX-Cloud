<?php
namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\DeviceProvision;
use App\Models\Extension;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class DeviceProvisionController extends Controller
{
    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        $tokenTenant = $request->session()->pull('provision_token_tenant');
        $token = $request->session()->pull('provision_token');
        Inertia::encryptHistory();

        $response = Inertia::render('PBX/DeviceProvisions/Index', [
            'provisions' => DeviceProvision::forTenant($tenantId)->with([
                'extension' => fn ($query) => $query->where('tenant_id', $tenantId)->select('id', 'number', 'description'),
            ])->latest()->get(),
            'provisionToken' => $tokenTenant === $tenantId ? $token : null,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function create(Request $request): \Inertia\Response
    {
        return Inertia::render('PBX/DeviceProvisions/Form', [
            'extensions'  => $this->extensions($this->tenantId($request)),
            'deviceTypes' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $provisions = DeviceProvision::forTenant($tenantId)->with('extension:id,number,description')
            ->latest()->orderBy('id')->paginate(25);
        $provisions->through($this->mobileProvision(...));

        return response()->json($provisions->toArray() + [
            'extensions' => $this->extensions($tenantId), 'device_types' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $this->validateProvision($request, $tenantId);
        $validated['tenant_id'] = $tenantId;
        ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();
        $validated['provision_token_hash'] = $hash;

        $provision = DeviceProvision::create($validated)->refresh();
        if ($request->routeIs('mobile.device-provisions.*')) {
            return $this->tokenResponse($raw, $provision, 201);
        }

        return redirect()->route('pbx.device-provisions.index')
            ->with('provision_token', $raw)
            ->with('provision_token_tenant', $tenantId)
            ->with('success', __('messages.provision_created'));
    }

    public function show(Request $request, DeviceProvision $deviceProvision): \Inertia\Response
    {
        return $this->edit($request, $deviceProvision);
    }

    public function edit(Request $request, DeviceProvision $deviceProvision): \Inertia\Response
    {
        $tenantId = $this->tenantId($request, $deviceProvision);

        return Inertia::render('PBX/DeviceProvisions/Form', [
            'provision'   => $deviceProvision,
            'extensions'  => $this->extensions($tenantId),
            'deviceTypes' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function update(Request $request, DeviceProvision $deviceProvision): JsonResponse|RedirectResponse
    {
        $mobile = $request->routeIs('mobile.device-provisions.*');
        $validated = $this->validateProvision($request, $this->tenantId($request, $deviceProvision), $mobile);
        $deviceProvision->update($validated);
        if ($mobile) {
            return response()->json($this->mobileProvision($deviceProvision->load('extension:id,number,description')));
        }
        return redirect()->route('pbx.device-provisions.index')
            ->with('success', __('messages.provision_updated'));
    }

    public function destroy(Request $request, DeviceProvision $deviceProvision): JsonResponse|RedirectResponse
    {
        $this->tenantId($request, $deviceProvision);
        $deviceProvision->delete();
        if ($request->expectsJson() || $request->routeIs('mobile.device-provisions.*')) {
            return response()->json(['id' => $deviceProvision->id]);
        }
        return redirect()->route('pbx.device-provisions.index')
            ->with('success', __('messages.provision_deleted'));
    }

    /** Regenerate the provision token for a device — old URL immediately stops working. */
    public function regenerateToken(Request $request, DeviceProvision $deviceProvision): JsonResponse
    {
        $tenantId = $this->tenantId($request, $deviceProvision);
        $raw = DB::transaction(function () use ($deviceProvision, $tenantId) {
            $current = DeviceProvision::forTenant($tenantId)->lockForUpdate()->findOrFail($deviceProvision->id);
            ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();
            $current->update(['provision_token_hash' => $hash]);

            return $raw;
        });
        return $this->tokenResponse($raw);
    }

    private function tokenResponse(string $raw, ?DeviceProvision $provision = null, int $status = 200): JsonResponse
    {
        $url = rtrim(config('app.url'), '/').route('provision.serve', $raw, absolute: false);
        $payload = ['token' => $raw, 'provisioning_url' => $url];
        if ($provision !== null) {
            $payload['provision'] = $this->mobileProvision($provision->load('extension:id,number,description'));
        }

        return response()->json($payload, $status)
            ->header('Cache-Control', 'no-store, private');
    }

    private function mobileProvision(DeviceProvision $provision): array
    {
        return $provision->only(['id', 'extension_id', 'mac_address', 'device_type', 'enabled', 'last_provisioned_at'])
            + ['extension' => $provision->extension?->only(['id', 'number', 'description'])];
    }

    private function tenantId(Request $request, ?DeviceProvision $provision = null): string
    {
        $tenantId = TenantContext::id($request, 'Device provisioning requires a tenant context.',
            allowPlatform: !$request->routeIs('mobile.device-provisions.*'));
        abort_if($provision !== null && $provision->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function extensions(string $tenantId): iterable
    {
        return Extension::query()->where('tenant_id', $tenantId)->where('enabled', true)
            ->orderBy('number')->get(['id', 'number', 'description']);
    }

    private function validateProvision(Request $request, string $tenantId, bool $partial = false): array
    {
        return $request->validate([
            'extension_id' => ['nullable', 'uuid', Rule::exists('extensions', 'id')
                ->where('tenant_id', $tenantId)->where('enabled', true)->withoutTrashed()],
            'mac_address'  => ['nullable', 'string', 'max:20', 'regex:/^[0-9a-fA-F:.-]{12,17}$/'],
            'device_type'  => [...($partial ? ['sometimes'] : []), 'required', 'string', Rule::in(DeviceProvision::$deviceTypes)],
            'enabled'      => ['boolean'],
            'settings'     => ['nullable', 'array'],
            'settings.codec_list' => ['sometimes', 'string', 'max:255'],
        ]);
    }
}
