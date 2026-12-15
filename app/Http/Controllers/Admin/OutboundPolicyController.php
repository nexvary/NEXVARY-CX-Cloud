<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\OutboundAdmission;
use App\Services\PBX\OutboundRouteProvisioningService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OutboundPolicyController extends Controller
{
    public function activate(Request $request, OutboundRouteProvisioningService $routes, FreeSwitchService $switch): \Illuminate\Http\JsonResponse
    {
        $id = TenantContext::id($request, 'Select an active organization.');
        abort_unless($request->input('organization') === $id, 409);
        $request->validate(['confirmed' => 'accepted', 'enabled' => 'accepted']);
        abort_if(in_array(false, \App\Services\PBX\AdmissionReadiness::inspect($id, $switch), true), 503);
        $this->update($request, $routes, $switch);

        return response()->json(['saved' => true]);
    }

    public function update(Request $request, OutboundRouteProvisioningService $routes, FreeSwitchService $switch): RedirectResponse
    {
        $tenantId = TenantContext::id($request, 'Outbound policy requires a tenant context.');
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'allowed_prefixes' => ['present', 'array', 'list', 'max:100'],
            'denied_prefixes' => ['present', 'array', 'list', 'max:100'],
            'allowed_prefixes.*' => ['required', 'string', 'distinct', 'regex:/\A[0-9]{1,20}\z/'],
            'denied_prefixes.*' => ['required', 'string', 'distinct', 'regex:/\A[0-9]{1,20}\z/'],
            'concurrent_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'maximum_seconds' => ['required', 'integer', 'min:1', 'max:86400'],
            'reserve_spending' => ['required', 'boolean'],
        ]);
        if ($data['enabled']) {
            abort_unless(OutboundAdmission::url() !== null && OutboundAdmission::credential($tenantId) !== null
                && (string) config('nexvary.freeswitch.cdr_secret') !== '', 503, 'Outbound admission requires switch callback and CDR configuration.');
            foreach (['mod_lua', 'mod_curl', 'mod_xml_cdr'] as $module) {
                abort_unless(trim((string) $switch->api('module_exists '.$module)) === 'true', 503, 'A required outbound admission switch module is unavailable.');
            }
        }

        $activate = $request->routeIs('pbx.sip-activate');
        DB::transaction(function () use ($routes, $tenantId, $data, $activate) {
            $tenant = Tenant::query()->whereKey($tenantId)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $domain = $tenant->sipDomain();
            $routes->lock($domain);
            $settings = $tenant->settings ?? [];
            abort_if($activate && isset($settings[OutboundAdmission::POLICY]), 409);
            abort_if(!$data['enabled'] && !empty($settings[\App\Services\PBX\CallerPrivacy::KEY]), 409,
                'Remove gateway identity policies before disabling admission.');
            abort_if(!$data['enabled'] && \App\Models\OutboundRoute::forTenant($tenantId)->get(['allowed_roles'])
                ->contains(fn ($route) => !empty($route->allowed_roles)), 409, 'Role-restricted routes require admission.');
            if (!$data['enabled']) {
                $rules = \App\Services\Identity\Registry::read($tenantId);
                abort_if(!empty($rules['revoked']) || !empty($rules['required']) || $rules['privacy'] === 'required'
                    || !empty($rules['linePrivacy']),409);
            }
            unset($settings[OutboundAdmission::POLICY]);
            if ($data['enabled']) {
                unset($data['enabled']);
                $settings[OutboundAdmission::POLICY] = $data;
            }
            $tenant->update(['settings' => $settings]);
            $routes->reconcile($tenantId, $domain);
        });

        return back();
    }
}
