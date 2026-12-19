<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Services\PBX\ExtensionService;
use App\Services\PBX\FusionPbxConfigService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExtensionController extends Controller
{
    private const SIP_PASSWORD_RULES = ['nullable', 'string', 'min:8', 'max:128', 'regex:/\A(?!.*\$\$\{)[^\p{Cc}]*\z/u'];

    public function __construct(
        private readonly ExtensionService $extensions,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/Extensions/Index', [
            'extensions' => Extension::forTenant($this->tenantId($request))->latest()->paginate(25),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->tenantId($request);

        return Inertia::render('PBX/Extensions/Form');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request);

        $validated = $request->validate([
            'number' => [
                'required', 'string', 'regex:' . FusionPbxConfigService::EXTENSION_NUMBER_PATTERN,
                // Unique within the tenant, allowing two tenants to both have ext 1001
                Rule::unique('extensions', 'number')
                    ->where('tenant_id', $tenantId),
            ],
            'description'  => ['nullable', 'string', 'max:255'],
            'call_timeout' => ['integer', 'min:10', 'max:120'],
            'sip_password' => self::SIP_PASSWORD_RULES,
        ]);

        $this->extensions->create($validated, $tenantId);

        return redirect()->route('pbx.extensions.index')
                         ->with('success', __('messages.extension_created'));
    }

    public function show(Request $request, Extension $extension): Response
    {
        return $this->edit($request, $extension);
    }

    public function edit(Request $request, Extension $extension): Response
    {
        $this->tenantId($request, $extension);

        return Inertia::render('PBX/Extensions/Form', [
            'extension' => $extension,
            'routingSupported' => (bool) config('nexvary.freeswitch.manage_tenant_xml'),
        ]);
    }

    public function update(Request $request, Extension $extension): \Illuminate\Http\RedirectResponse
    {
        $this->tenantId($request, $extension);

        $validated = $request->validate([
            'description'  => ['nullable', 'string', 'max:255'],
            'call_timeout' => ['integer', 'min:10', 'max:120'],
            'sip_password' => self::SIP_PASSWORD_RULES,
            'direct_pickup_enabled' => ['sometimes', 'boolean'],
        ]);

        $this->extensions->update($extension, $validated);

        return redirect()->route('pbx.extensions.index')
                         ->with('success', __('messages.extension_updated'));
    }

    public function destroy(Request $request, Extension $extension): HttpResponse|\Illuminate\Http\RedirectResponse
    {
        $this->tenantId($request, $extension);

        $this->extensions->delete($extension);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('pbx.extensions.index')
                         ->with('success', __('messages.extension_deleted'));
    }

    public function setEnabled(Request $request, Extension $extension): JsonResponse
    {
        $this->tenantId($request, $extension);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'sip_password' => self::SIP_PASSWORD_RULES,
        ]);
        $enabled = (bool) $validated['enabled'];

        $this->extensions->setEnabled($extension, $enabled, $validated['sip_password'] ?? null);

        return response()->json(['ok' => true, 'enabled' => $enabled]);
    }

    public function setDnd(Request $request, Extension $extension): JsonResponse
    {
        $this->tenantId($request, $extension);

        $request->validate(['enabled' => ['required', 'boolean']]);
        $this->extensions->setDnd($extension, $request->boolean('enabled'));
        return response()->json(['ok' => true]);
    }

    public function setForward(Request $request, Extension $extension): JsonResponse
    {
        $this->tenantId($request, $extension);

        $validated = $request->validate([
            'number'  => ['nullable', 'required_if:enabled,true', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN],
            'enabled' => ['boolean'],
            'follow_me' => ['sometimes', 'array', 'list', 'max:10'],
            'follow_me.*' => ['required', 'string', 'distinct', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN],
        ]);

        $destination = $request->boolean('enabled') ? $request->input('number') : null;
        $updated = $this->extensions->setForward($extension, $destination, $validated['follow_me'] ?? null);

        return response()->json([
            'ok' => true,
            'enabled' => $updated->forward_enabled,
            'number' => $updated->forward_destination,
            'follow_me' => $updated->follow_me_destinations ?? [],
        ]);
    }

    public function status(Request $request, Extension $extension): JsonResponse
    {
        $this->tenantId($request, $extension);

        return response()->json(
            $this->extensions->getRegistrationStatus($extension)
        );
    }

    private function tenantId(Request $request, ?Extension $extension = null): string
    {
        $tenantId = TenantContext::id($request, 'Extension configuration requires a tenant context.');
        abort_if($extension !== null && $extension->tenant_id !== $tenantId, 404);

        return $tenantId;
    }
}
