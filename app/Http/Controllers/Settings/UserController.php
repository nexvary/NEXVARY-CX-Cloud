<?php

namespace App\Http\Controllers\Settings;

use App\Models\Tenant;
use App\Models\TenantUserGroup;
use App\Models\User;
use App\Services\PBX\PbxMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController
{
    public function index(Request $request): Response
    {
        $owner = $request->user()->isPlatformAdministrator();
        $tenantId = $request->user()->tenant_id;
        abort_unless($owner || $tenantId !== null, 403);

        $users = User::query()
            ->when(!$owner, fn ($query) => $query->where('tenant_id', $tenantId))
            ->with('roles:id,name')->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'tenant_id', 'group_id', 'name', 'email', 'active', 'system_owner']);
        $groups = TenantUserGroup::query()->when(!$owner, fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderBy('name')->get(['id', 'tenant_id', 'name', 'role']);

        return Inertia::render('Settings/Users', [
            'users' => $users,
            'groups' => $groups,
            'canCreate' => $owner,
            'fusionPbx' => PbxMode::fusionPbx(),
            'tenants' => $owner ? Tenant::where('status', 'active')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);

        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed', function ($attribute, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail('The password must be at most 72 bytes.');
                }
            }],
            'tenant_id' => ['required', 'uuid', Rule::exists('tenants', 'id')->where('status', 'active')->whereNull('deleted_at')],
            ...$this->membershipRules(),
        ]);

        DB::transaction(function () use ($data) {
            $this->lockActiveTenant($data['tenant_id']);
            $user = User::create(collect($data)->only('name', 'email', 'password', 'tenant_id')->all());
            $this->setMembership($user, $data);
        });

        return to_route('settings.users')->with('success', __('User created.'));
    }

    public function updateMembership(Request $request, string $user): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $tenantId = User::query()->whereNotNull('tenant_id')->findOrFail($user)->tenant_id;
        $data = $request->validate($this->membershipRules(requireRole: true));

        DB::transaction(function () use ($tenantId, $user, $data) {
            $this->lockActiveTenant($tenantId);
            $target = User::where('tenant_id', $tenantId)->findOrFail($user);
            $this->setMembership($target, $data);
        });

        return to_route('settings.users')->with('success', __('User membership updated.'));
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $request->validate(['tenant_id' => ['required', 'uuid']]);
        DB::transaction(function () use ($request) {
            $tenant = $this->lockActiveTenant($request->input('tenant_id'));
            TenantUserGroup::create(['tenant_id' => $tenant->id, ...$this->groupData($request, $tenant->id)]);
        });

        return to_route('settings.users')->with('success', __('User group created.'));
    }

    public function updateGroup(Request $request, string $group): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $tenantId = TenantUserGroup::findOrFail($group)->tenant_id;
        DB::transaction(function () use ($request, $tenantId, $group) {
            $this->lockActiveTenant($tenantId);
            $target = TenantUserGroup::findOrFail($group);
            $target->update($this->groupData($request, $tenantId, $target));
            if ($target->wasChanged('role')) {
                foreach ($target->members()->get() as $member) {
                    $this->setMembership($member, ['group_id' => $target->id]);
                }
            }
        });

        return to_route('settings.users')->with('success', __('User group updated.'));
    }

    public function destroyGroup(Request $request, string $group): RedirectResponse
    {
        abort_unless($request->user()->isPlatformAdministrator(), 403);
        $tenantId = TenantUserGroup::findOrFail($group)->tenant_id;
        DB::transaction(function () use ($tenantId, $group) {
            $this->lockActiveTenant($tenantId);
            $target = TenantUserGroup::findOrFail($group);
            if ($target->members()->exists()) {
                throw ValidationException::withMessages(['group' => __('Reassign the group members before deleting it.')]);
            }
            $target->delete();
        });

        return to_route('settings.users')->with('success', __('User group deleted.'));
    }

    private function lockActiveTenant(string $tenantId): Tenant
    {
        return Tenant::query()->where('status', 'active')->lockForUpdate()->findOrFail($tenantId);
    }

    private function membershipRules(bool $requireRole = false): array
    {
        return [
            'group_id' => ['nullable', 'uuid'],
            'tenant_role' => [$requireRole ? 'required_without:group_id' : 'sometimes', 'nullable', Rule::in([...TenantUserGroup::ROLES, 'supervisor'])],
        ];
    }

    private function groupData(Request $request, string $tenantId, ?TenantUserGroup $group = null): array
    {
        $name = Rule::unique('tenant_user_groups', 'name')->where('tenant_id', $tenantId);
        if ($group) {
            $name->ignore($group->id);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:120', $name],
            'role' => ['required', Rule::in(TenantUserGroup::ROLES)],
        ]);
    }

    private function setMembership(User $user, array $data): void
    {
        abort_if($user->hasRole('superadmin'), 403);
        $group = null;
        if (!empty($data['group_id'])) {
            $group = TenantUserGroup::where('tenant_id', $user->tenant_id)->find($data['group_id']);
            if (!$group) {
                throw ValidationException::withMessages(['group_id' => __('Choose a group from this organization.')]);
            }
        }
        $user->group_id = $group?->id;
        $user->save();

        $role = $group?->role ?? ($data['tenant_role'] ?? 'agent');
        if ($user->getRoleNames()->all() !== [$role]) {
            $user->syncRoles(Role::query()->firstOrCreate(['name' => $role, 'guard_name' => 'web']));
            $user->tokens()->delete();
        }
    }
}
