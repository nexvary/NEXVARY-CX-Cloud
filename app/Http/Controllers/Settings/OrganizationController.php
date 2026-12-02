<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\PbxMode;
use App\Services\PBX\TenantLifecycleService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tenant = $user->tenant_id ? Tenant::find($user->tenant_id) : null;
        $owner = $user->isPlatformAdministrator();

        return Inertia::render('Settings/Organization', [
            'organization' => $tenant ? [
                'name' => $tenant->name,
                'timezone' => $tenant->timezone,
                'locale' => $tenant->locale,
                'country' => $tenant->settings['country'] ?? '',
            ] : null,
            'canManageTenants' => $owner,
            'canChangeLifecycle' => $owner && $this->managesLocalDomains(),
            'tenants' => $owner ? $this->tenants() : [],
        ]);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        return response()->json(['data' => $this->tenants(), 'lifecycle' => $this->managesLocalDomains()]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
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
            $tenant = DB::transaction(function () use ($data, $request) {
                $tenant = Tenant::create(['name' => $data['name'], 'slug' => $data['slug']]);
                if (!empty($data['sip_domain'])) {
                    $domain = $tenant->domains()->create(['name' => $data['sip_domain'], 'type' => 'sip']);
                    $tenant->update(['primary_domain_id' => $domain->id]);
                }
                $this->auditName($request, $tenant, 'created');

                return $tenant->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => __('The organization identifier or SIP domain is already assigned.')]);
        }

        return $request->routeIs('mobile.*') ? response()->json(['data' => $this->tenantData($tenant)], 201)
            : to_route('settings.organization')->with('success', __('Organization created.'));
    }

    public function rename(Request $request, string $tenant): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $organization = DB::transaction(function () use ($data, $request, $tenant) {
            $organization = Tenant::lockForUpdate()->findOrFail($tenant);
            $previous = $organization->name;
            $organization->update($data);
            $this->auditName($request, $organization, 'renamed', $previous);

            return $organization;
        });

        return $request->routeIs('mobile.*') ? response()->json(['data' => $this->tenantData($organization)])
            : to_route('settings.organization')->with('success', __('Organization renamed.'));
    }

    public function lifecycle(Request $request, string $tenant, TenantLifecycleService $lifecycle): RedirectResponse|JsonResponse
    {
        $owner = $request->user();
        abort_unless($owner->isPlatformAdministrator() && $this->managesLocalDomains(), 403);
        $data = $request->validate([
            'action' => ['required', 'in:suspend,reactivate,decommission'],
            'confirmation' => ['required_if:action,decommission', 'string', 'max:63'],
            'current_password' => ['required_if:action,decommission', 'string'],
        ]);
        if ($data['action'] === 'decommission') {
            $organization = Tenant::findOrFail($tenant);
            if ($data['confirmation'] !== $organization->slug) {
                throw ValidationException::withMessages(['confirmation' => __('Enter the organization identifier.')]);
            }
            if (!Hash::check($data['current_password'], $owner->password)) {
                throw ValidationException::withMessages(['current_password' => __('auth.password')]);
            }
        }
        $organization = $lifecycle->change($owner, $tenant, $data['action'], $request->ip());

        return $request->routeIs('mobile.*') ? response()->json(['data' => $this->tenantData($organization)])
            : to_route('settings.organization')->with('success', __('Organization status updated.'));
    }

    private function managesLocalDomains(): bool
    {
        return !PbxMode::fusionPbx() && (bool) config('nexvary.freeswitch.manage_tenant_xml');
    }

    private function tenants(): array
    {
        return Tenant::orderBy('name')->get()->map($this->tenantData(...))->all();
    }

    private function tenantData(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'sipDomain' => $tenant->sipDomain(),
            'status' => $tenant->status,
        ];
    }

    private function auditName(Request $request, Tenant $tenant, string $action, ?string $previous = null): void
    {
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenant->id,
            'id' => Str::uuid(),
            'user_id' => $request->user()->id,
            'model_type' => Tenant::class,
            'model_id' => $tenant->id,
            'action' => "tenant.lifecycle.{$action}",
            'old_values' => $previous === null ? null : json_encode(['name' => $previous]),
            'new_values' => json_encode(['name' => $tenant->name]),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
