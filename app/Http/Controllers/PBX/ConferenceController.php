<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConferenceController extends Controller
{
    public function __construct(
        private readonly FreeSwitchService $switch,
        private readonly FusionPbxConfigService $config,
    ) {}

    public function index(Request $request): Response
    {
        $domain = $this->tenant($request)->sipDomain();
        $managed = (bool) config('nexvary.freeswitch.manage_tenant_xml');
        $state = $managed ? $this->switch->conferenceDialplanState($domain) : null;

        return Inertia::render('PBX/Conference/Index', ['enabled' => $state, 'available' => $state !== null]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $domain = $this->tenant($request)->sipDomain();
        $enabled = (bool) $data['enabled'];
        $this->config->withExtensionLock(function () use ($domain, $enabled): void {
            $this->config->assertTenantManifestsManaged($domain);
            abort_unless($this->switch->tenantDialplanMatches($domain, false), 503, __('conference.unavailable'));
            abort_if($enabled && !$this->switch->supportsConference(), 503, __('conference.unavailable'));
            $this->config->reconcileConference($domain, $enabled, $this->switch->reloadDialplan(...),
                fn (): bool => $this->switch->conferenceDialplanState($domain) === $enabled);
        });

        return redirect()->route('pbx.conference.index');
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('conference.tenant')));
    }
}
