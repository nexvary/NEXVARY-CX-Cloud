<?php
namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\DeviceProvision;
use App\Models\Extension;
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
        Inertia::encryptHistory();

        $response = Inertia::render('PBX/DeviceProvisions/Index', [
            'provisions' => DeviceProvision::with('extension')->orderBy('created_at', 'desc')->get(),
            'provisionToken' => $request->session()->pull('provision_token'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function create(): \Inertia\Response
    {
        return Inertia::render('PBX/DeviceProvisions/Form', [
            'extensions'  => $this->extensions(auth()->user()->tenant_id),
            'deviceTypes' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403);
        $provisions = DeviceProvision::forTenant($tenantId)->with('extension:id,number,description')
            ->latest()->orderBy('id')->paginate(25);
        $provisions->through($this->mobileProvision(...));

        return response()->json($provisions->toArray() + [
            'extensions' => $this->extensions($tenantId), 'device_types' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $this->validateProvision($request, $request->user()->tenant_id);

        $validated['tenant_id'] = $request->user()->tenant_id;
        ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();
        $validated['provision_token_hash'] = $hash;

        $provision = DeviceProvision::create($validated)->refresh();
        if ($request->routeIs('mobile.device-provisions.*')) {
            return $this->tokenResponse($raw, $provision, 201);
        }

        return redirect()->route('pbx.device-provisions.index')
            ->with('provision_token', $raw)
            ->with('success', __('messages.provision_created'));
    }

    public function show(DeviceProvision $deviceProvision): \Inertia\Response
    {
        return $this->edit($deviceProvision);
    }

    public function edit(DeviceProvision $deviceProvision): \Inertia\Response
    {
        return Inertia::render('PBX/DeviceProvisions/Form', [
            'provision'   => $deviceProvision,
            'extensions'  => $this->extensions($deviceProvision->tenant_id),
            'deviceTypes' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function update(Request $request, DeviceProvision $deviceProvision): JsonResponse|RedirectResponse
    {
        $mobile = $request->routeIs('mobile.device-provisions.*');
        $validated = $this->validateProvision($request, $deviceProvision->tenant_id, $mobile);
        $deviceProvision->update($validated);
        if ($mobile) {
            return response()->json($this->mobileProvision($deviceProvision->load('extension:id,number,description')));
        }
        return redirect()->route('pbx.device-provisions.index')
            ->with('success', __('messages.provision_updated'));
    }

    public function destroy(Request $request, DeviceProvision $deviceProvision): JsonResponse|RedirectResponse
    {
        $deviceProvision->delete();
        if ($request->expectsJson() || $request->routeIs('mobile.device-provisions.*')) {
            return response()->json(['id' => $deviceProvision->id]);
        }
        return redirect()->route('pbx.device-provisions.index')
            ->with('success', __('messages.provision_deleted'));
    }

    /** Regenerate the provision token for a device — old URL immediately stops working. */
    public function regenerateToken(DeviceProvision $deviceProvision): JsonResponse
    {
        $raw = DB::transaction(function () use ($deviceProvision) {
            $current = DeviceProvision::query()->lockForUpdate()->findOrFail($deviceProvision->id);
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

    private function extensions(?string $tenantId): iterable
    {
        return Extension::query()->where('tenant_id', $tenantId)->where('enabled', true)
            ->orderBy('number')->get(['id', 'number', 'description']);
    }

    private function validateProvision(Request $request, ?string $tenantId, bool $partial = false): array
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
