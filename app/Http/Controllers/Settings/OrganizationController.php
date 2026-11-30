<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tenant = $user->tenant_id ? Tenant::find($user->tenant_id) : null;
        $owner = $user->hasRole('superadmin');

        return Inertia::render('Settings/Organization', [
            'organization' => $tenant ? [
                'name' => $tenant->name,
                'timezone' => $tenant->timezone,
                'locale' => $tenant->locale,
                'country' => $tenant->settings['country'] ?? '',
            ] : null,
            'canManageTenants' => $owner,
            'tenants' => $owner ? Tenant::orderBy('name')->get()->map(fn (Tenant $tenant) => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'sipDomain' => $tenant->sipDomain(),
            ]) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        if (is_string($request->input('sip_domain'))) {
            $request->merge(['sip_domain' => strtolower($request->input('sip_domain'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:63', 'regex:/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', 'unique:tenants,slug'],
            'sip_domain' => ['bail', 'nullable', 'string', 'max:253', 'regex:'.FusionPbxConfigService::SIP_DOMAIN_PATTERN, 'unique:domains,name',
                function (string $field, string $domain, \Closure $fail): void {
                    if (!str_contains($domain, '.') || str_ends_with($domain, '.pbx')) {
                        $fail(__('Choose a fully qualified SIP domain outside the reserved .pbx namespace.'));
                    }
                },
            ],
        ]);

        // Existing installations may have a manually configured domain with the generated fallback.
        if (DB::table('domains')->where('name', $data['slug'].'.pbx')->exists()) {
            throw ValidationException::withMessages(['slug' => __('The generated SIP domain is already assigned.')]);
        }

        try {
            DB::transaction(function () use ($data) {
                $tenant = Tenant::create(['name' => $data['name'], 'slug' => $data['slug']]);
                if (!empty($data['sip_domain'])) {
                    $domain = $tenant->domains()->create(['name' => $data['sip_domain'], 'type' => 'sip']);
                    $tenant->update(['primary_domain_id' => $domain->id]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => __('The organization identifier or SIP domain is already assigned.')]);
        }

        return to_route('settings.organization')->with('success', __('Organization created.'));
    }

    public function rename(Request $request, string $tenant): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        Tenant::findOrFail($tenant)->update($data);

        return to_route('settings.organization')->with('success', __('Organization renamed.'));
    }
}
