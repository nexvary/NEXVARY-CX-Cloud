<?php
namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\DeviceProvision;
use App\Models\Extension;
use Illuminate\Http\Request;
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
            'extensions'  => Extension::where('tenant_id', auth()->user()->tenant_id)->where('enabled', true)
                ->whereNull('deleted_at')->orderBy('number')->get(['id', 'number', 'description']),
            'deviceTypes' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateProvision($request, $request->user()->tenant_id);

        $validated['tenant_id'] = $request->user()->tenant_id;
        ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();
        $validated['provision_token_hash'] = $hash;

        DeviceProvision::create($validated);

        return redirect()->route('pbx.device-provisions.index')
            ->with('provision_token', $raw)
            ->with('success', __('messages.provision_created'));
    }

    public function edit(DeviceProvision $deviceProvision): \Inertia\Response
    {
        return Inertia::render('PBX/DeviceProvisions/Form', [
            'provision'   => $deviceProvision,
            'extensions'  => Extension::where('tenant_id', $deviceProvision->tenant_id)->where('enabled', true)
                ->whereNull('deleted_at')->orderBy('number')->get(['id', 'number', 'description']),
            'deviceTypes' => DeviceProvision::$deviceTypes,
        ]);
    }

    public function update(Request $request, DeviceProvision $deviceProvision): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateProvision($request, $deviceProvision->tenant_id);
        $deviceProvision->update($validated);
        return redirect()->route('pbx.device-provisions.index')
            ->with('success', __('messages.provision_updated'));
    }

    public function destroy(DeviceProvision $deviceProvision): \Illuminate\Http\RedirectResponse
    {
        $deviceProvision->delete();
        return redirect()->route('pbx.device-provisions.index')
            ->with('success', __('messages.provision_deleted'));
    }

    /** Regenerate the provision token for a device — old URL immediately stops working. */
    public function regenerateToken(DeviceProvision $deviceProvision): \Illuminate\Http\JsonResponse
    {
        ['raw' => $raw, 'hash' => $hash] = DeviceProvision::generateToken();
        $deviceProvision->update(['provision_token_hash' => $hash]);
        return response()->json(['token' => $raw, 'provisioning_url' => route('provision.serve', $raw)])
            ->header('Cache-Control', 'no-store, private');
    }

    private function validateProvision(Request $request, ?string $tenantId): array
    {
        return $request->validate([
            'extension_id' => ['nullable', 'uuid', Rule::exists('extensions', 'id')
                ->where('tenant_id', $tenantId)->where('enabled', true)->withoutTrashed()],
            'mac_address'  => ['nullable', 'string', 'max:20', 'regex:/^[0-9a-fA-F:.-]{12,17}$/'],
            'device_type'  => ['required', 'string', Rule::in(DeviceProvision::$deviceTypes)],
            'enabled'      => ['boolean'],
            'settings'     => ['nullable', 'array'],
        ]);
    }
}
