<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\SipProfile;
use App\Services\PBX\SipProfileService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SipProfileController extends Controller
{
    public function __construct(
        private readonly SipProfileService $profiles,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/SipProfiles/Index', [
            'profiles' => SipProfile::forTenant($this->tenantId($request))->orderBy('type')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->tenantId($request);

        return Inertia::render('PBX/SipProfiles/Form', [
            'defaultCodecs' => SipProfile::defaultCodecs(),
        ]);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $profiles = SipProfile::forTenant($tenantId)->orderBy('name')->orderBy('id')->paginate(25);
        $profiles->through($this->mobileProfile(...));

        return response()->json($profiles->toArray() + ['default_codecs' => SipProfile::defaultCodecs()]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $this->validateProfile($request);
        $validated['tenant_id'] = $tenantId;
        $validated['codecs'] = $validated['codecs'] ?? SipProfile::defaultCodecs();
        $validated['enabled'] = false;

        $profile = SipProfile::create($validated)->refresh();
        if ($request->routeIs('mobile.sip-profiles.*')) {
            return response()->json($this->mobileProfile($profile), 201);
        }

        return redirect()->route('pbx.sip-profiles.index')
            ->with('success', __('messages.sip_profile_created'));
    }

    public function show(Request $request, SipProfile $sipProfile): Response
    {
        return $this->edit($request, $sipProfile);
    }

    public function edit(Request $request, SipProfile $sipProfile): Response
    {
        $this->tenantId($request, $sipProfile);

        return Inertia::render('PBX/SipProfiles/Form', [
            'profile'       => $sipProfile,
            'defaultCodecs' => SipProfile::defaultCodecs(),
        ]);
    }

    public function update(Request $request, SipProfile $sipProfile): JsonResponse|RedirectResponse
    {
        $this->tenantId($request, $sipProfile);

        $validated = $this->validateProfile($request);
        $this->profiles->update($sipProfile, $validated);
        if ($request->routeIs('mobile.sip-profiles.*')) {
            return response()->json($this->mobileProfile($sipProfile->refresh()));
        }

        return redirect()->route('pbx.sip-profiles.index')
            ->with('success', __('messages.sip_profile_updated'));
    }

    public function destroy(Request $request, SipProfile $sipProfile): JsonResponse|RedirectResponse|\Illuminate\Http\Response
    {
        $this->tenantId($request, $sipProfile);

        $this->profiles->delete($sipProfile);
        if ($request->routeIs('mobile.sip-profiles.*')) {
            return response()->json(['id' => $sipProfile->id]);
        }

        if ($request->expectsJson() && $request->header('Prefer') === 'return=minimal') {
            return response()->noContent()->header('Preference-Applied', 'return=minimal');
        }

        return redirect()->route('pbx.sip-profiles.index')
            ->with('success', __('messages.sip_profile_deleted'));
    }

    public function activate(Request $request, SipProfile $sipProfile): JsonResponse
    {
        $this->tenantId($request, $sipProfile);

        $result = $this->profiles->activate($sipProfile);
        return response()->json($result, $result['activated'] ? 200 : 503);
    }

    public function deactivate(Request $request, SipProfile $sipProfile): JsonResponse
    {
        $this->tenantId($request, $sipProfile);

        $result = $this->profiles->deactivate($sipProfile);
        return response()->json($result);
    }

    public function status(Request $request, SipProfile $sipProfile): JsonResponse
    {
        $this->tenantId($request, $sipProfile);

        return response()->json($this->profiles->getStatus($sipProfile));
    }

    private function tenantId(Request $request, ?SipProfile $profile = null): string
    {
        $tenantId = TenantContext::id($request, 'SIP profile configuration requires a tenant context.', allowPlatform: !$request->routeIs('mobile.sip-profiles.*'));
        abort_if($profile !== null && $profile->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function mobileProfile(SipProfile $profile): array
    {
        return $profile->only([
            'id', 'name', 'type', 'enabled', 'sip_port', 'sip_ip', 'rtp_ip', 'ext_sip_ip', 'ext_rtp_ip',
            'nat_enabled', 'rtp_timeout', 'rtp_hold_timeout', 'codecs', 'tls_enabled', 'tls_port', 'srtp_mode',
            'aggressive_nat_detection',
        ]);
    }

    private function validateProfile(Request $request): array
    {
        return $request->validate([
            'name'                     => ['required', 'string', 'max:100'],
            'type'                     => ['required', 'string', 'in:internal,external'],
            'sip_port'                 => ['nullable', 'integer', 'min:1024', 'max:65535'],
            'sip_ip'                   => ['nullable', 'string', 'max:100'],
            'rtp_ip'                   => ['nullable', 'string', 'max:100'],
            'ext_sip_ip'               => ['nullable', 'string', 'max:100'],
            'ext_rtp_ip'               => ['nullable', 'string', 'max:100'],
            'nat_enabled'              => ['boolean'],
            'rtp_timeout'              => ['integer', 'min:30', 'max:7200'],
            'rtp_hold_timeout'         => ['integer', 'min:60', 'max:86400'],
            'codecs'                   => ['nullable', 'array'],
            'codecs.*'                 => ['string', 'max:20'],
            'tls_enabled'              => ['boolean'],
            'tls_port'                 => ['nullable', 'integer', 'min:1024', 'max:65535'],
            'srtp_mode'                => ['string', 'in:disabled,optional,mandatory'],
            'apply_inbound_acl'        => ['nullable', 'string', 'max:100'],
            'aggressive_nat_detection' => ['boolean'],
            'settings'                 => ['nullable', 'array'],
        ]);
    }
}
