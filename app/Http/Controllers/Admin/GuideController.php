<?php

namespace App\Http\Controllers\Admin;

use App\Services\PBX\PbxMode;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\PBX\FreeSwitchService;
use App\Services\Operations\TenantDiagnostics;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuideController extends Controller
{
    private const MODULES = [
        'trunks'      => ['trunks',            ['name', 'sip_host', 'sip_port', 'enabled'],          true],
        'extensions'  => ['extensions',         ['number', 'description', 'enabled'],                 true],
        'inbound'     => ['inbound_routes',      ['name', 'did', 'destination_type', 'enabled'],       false],
        'outbound'    => ['outbound_routes',     ['name', 'dial_pattern', 'enabled'],                  false],
        'ivr'         => ['ivr_menus',           ['name', 'description', 'enabled'],                   false],
        'queues'      => ['call_queues',         ['name', 'extension', 'strategy', 'enabled'],         false],
        'sms'         => ['sms_conversations',   ['did_number', 'contact_number', 'status'],           false],
        'contacts'    => ['contacts',            ['first_name', 'last_name', 'email', 'phone'],        true],
        'billing'     => ['rate_tables',         ['name', 'currency', 'enabled'],                      false],
        'voice'       => ['ai_sessions',         ['status', 'created_at'],                             false],
        'security'    => ['audit_logs',          ['action', 'created_at'],                             false],
        'maintenance' => null,
    ];

    // Modules whose underlying table has a tenant_id column
    private const TENANT_SCOPED = [
        'trunks', 'extensions', 'inbound', 'outbound', 'ivr', 'queues', 'sms', 'contacts',
    ];

    // Modules reserved for the platform administrator.
    private const SUPERADMIN_ONLY = ['voice'];

    public function index(): Response
    {
        $user = auth()->user();
        $availableTenants = $user->isPlatformAdministrator()
            ? Tenant::get(['id', 'name'])->toArray()
            : [];

        return Inertia::render('Admin/Guide', [
            'modules'          => array_keys(self::MODULES),
            'availableTenants' => $availableTenants,
            'selectedTenant'   => session('admin_selected_tenant_id'),
        ]);
    }

    public function show(string $module, FreeSwitchService $pbx, TenantDiagnostics $diagnostics): Response
    {
        abort_unless(array_key_exists($module, self::MODULES), 404);

        $user       = auth()->user();
        $definition = self::MODULES[$module];
        $checks     = [];
        $records    = null;
        $columns    = [];
        $noTenantSelected = false;
        $auditExportAvailable = false;
        $auditRetention = null;
        $organizationDiagnostics = null;

        if (in_array($module, self::SUPERADMIN_ONLY, true)) {
            abort_unless($user->isPlatformAdministrator(), 403);
        }

        $availableTenants = $user->isPlatformAdministrator()
            ? Tenant::get(['id', 'name'])->toArray()
            : [];

        if ($definition !== null) {
            [$table, $columns, $hasDeletedAt] = $definition;

            if (in_array($module, self::TENANT_SCOPED, true)) {
                $effectiveTenantId = $this->resolveEffectiveTenantId();

                if ($effectiveTenantId === null) {
                    // Superadmin has not yet chosen a working tenant
                    $noTenantSelected = true;
                } else {
                    $query = DB::table($table)->where('tenant_id', $effectiveTenantId);
                    if ($hasDeletedAt) {
                        $query->whereNull('deleted_at');
                    }
                    $records = $query->orderByDesc('created_at')
                        ->paginate(20, $columns)
                        ->withQueryString();
                }
            } elseif ($module === 'security') {
                $tenantId = $this->resolveEffectiveTenantId();
                $query = DB::table('audit_logs');
                if ($tenantId !== null) {
                    $tenant = Tenant::where('status', 'active')->findOrFail($tenantId);
                    $query->where('tenant_id', $tenantId);
                    $auditExportAvailable = true;
                    if ($user->isPlatformAdministrator()) {
                        $auditRetention = ['hold' => $tenant->audit_details_hold, 'days' => $tenant->audit_details_days];
                    }
                } else {
                    abort_unless($user->isPlatformAdministrator(), 403);
                    $query->whereNull('tenant_id');
                }
                $records = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20, $columns)
                    ->through(fn (object $entry) => ['action' => $this->auditAction($entry->action), 'created_at' => $entry->created_at])
                    ->withQueryString();
            } else {
                $query = DB::table($table);
                if ($module === 'voice') {
                    $query->whereNull('tenant_id');
                }
                if ($hasDeletedAt) {
                    $query->whereNull('deleted_at');
                }
                $records = $query->orderByDesc('created_at')
                    ->paginate(20, $columns)
                    ->withQueryString();
            }
        } else {
            $checks = [
                'database'    => $this->healthy(fn () => (int) DB::scalar('select 1') === 1),
                'redis'       => $this->healthy(fn () => (string) Redis::connection()->ping() === 'PONG'),
                'freeswitch'  => $this->healthy(fn () => $pbx->probe()),
            ];
            $pbx->disconnect();
            $scope = $user->tenant_id !== null || $user->isPlatformAdministrator() ? $this->resolveEffectiveTenantId() : null;
            $tenant = $scope === null ? null : Tenant::where('status', 'active')->find($scope);
            $organizationDiagnostics = $tenant === null ? null : $diagnostics->snapshot($tenant);
        }

        // Read selectedTenantId after resolveEffectiveTenantId() may have auto-selected one tenant.
        $selectedTenantId = session('admin_selected_tenant_id');

        return Inertia::render('Admin/Guide', [
            'modules'          => array_keys(self::MODULES),
            'module'           => $module,
            'columns'          => $columns,
            'draftFields'      => match (true) {
                $module === 'billing' && !$user->isPlatformAdministrator() => [],
                $module !== 'billing' && PbxMode::fusionPbx() => [],
                default => ConfigurationController::FIELDS[$module] ?? [],
            },
            'records'          => $records,
            'checks'           => $checks,
            'noTenantSelected' => $noTenantSelected,
            'auditExportAvailable' => $auditExportAvailable,
            'auditRetention' => $auditRetention,
            'organizationDiagnostics' => $organizationDiagnostics,
            'availableTenants' => $availableTenants,
            'selectedTenant'   => $selectedTenantId,
        ]);
    }

    public function exportDiagnostics(Request $request, TenantDiagnostics $diagnostics): StreamedResponse
    {
        $tenant = Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('diagnostics.tenant')));
        $snapshot = $diagnostics->snapshot($tenant);

        return response()->streamDownload(static function () use ($snapshot): void {
            echo json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        }, 'organization-diagnostics.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
    }

    public function exportAudit(Request $request): StreamedResponse
    {
        $tenant = Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('audit.tenant')));

        return response()->streamDownload(function () use ($tenant): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['action', 'created_at'], escape: '');
            $records = DB::table('audit_logs')->where('tenant_id', $tenant->id)
                ->orderByDesc('created_at')->orderByDesc('id')->select('action', 'created_at')->cursor();
            foreach ($records as $record) {
                fputcsv($out, [$this->auditAction($record->action), $record->created_at], escape: '');
            }
            fclose($out);
        }, 'audit-events.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    private function auditAction(string $action): string
    {
        return preg_match('/\A[a-z][a-z0-9_.-]{0,79}\z/iD', $action) ? $action : 'event';
    }

    public function selectTenant(Request $request): \Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        $request->validate([
            'tenant_id' => ['required', 'uuid', Rule::exists('tenants', 'id')->where('status', 'active')->whereNull('deleted_at')],
        ]);

        session(['admin_selected_tenant_id' => $request->input('tenant_id')]);

        if ($request->boolean('from_header')) {
            return redirect()->route('dashboard')->with('success', 'tenant_selected');
        }

        return redirect()->back()->with('success', 'tenant_selected');
    }

    public function storeContact(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['nullable', 'string', 'max:100'],
            'email'      => ['nullable', 'email', 'max:255'],
            'phone'      => ['nullable', 'string', 'regex:/^\\+?[0-9][0-9 ()-]{3,29}$/D'],
        ]);

        $tenantId = $this->resolveEffectiveTenantId();

        if ($tenantId === null) {
            return redirect()->back()->withErrors(['tenant' => 'Select a tenant before saving records.']);
        }

        DB::table('contacts')->insert([
            'id'         => Str::uuid(),
            'tenant_id'  => $tenantId,
            'created_at' => now(),
            'updated_at' => now(),
            ...$data,
        ]);

        return to_route('admin.show', ['module' => 'contacts'])->with('success', 'contact_saved');
    }

    /**
     * Returns the tenant_id the current request should operate on.
     *
     * - Tenant user: their own tenant_id (always set, never null)
     * - Superadmin:  the session-selected tenant, or the only tenant when
     *   exactly one exists (fresh-install convenience), or null when unresolvable
     * - Null-tenant, non-superadmin: abort 403 (misconfigured account)
     */
    private function resolveEffectiveTenantId(): ?string
    {
        $user = auth()->user();

        if ($user->tenant_id !== null) {
            return $user->tenant_id;
        }

        if ($user->isPlatformAdministrator()) {
            $selected = session('admin_selected_tenant_id');
            if ($selected !== null) {
                return $selected;
            }

            // Fresh-install convenience: if exactly one tenant exists in the system,
            // auto-select it so the Guide is immediately usable after first setup.
            // With 0 or 2+ tenants, explicit selection is required.
            $tenants = Tenant::pluck('id');
            if ($tenants->count() === 1) {
                $only = $tenants->first();
                session(['admin_selected_tenant_id' => $only]);
                return $only;
            }

            return null;
        }

        abort(403);
    }

    private function healthy(callable $probe): bool
    {
        try {
            return $probe();
        } catch (\Throwable) {
            return false;
        }
    }
}
