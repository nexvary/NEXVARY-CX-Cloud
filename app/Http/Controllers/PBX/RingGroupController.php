<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\RingGroup;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\RingGroupProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RingGroupController extends Controller
{
    public function __construct(
        private readonly RingGroupProvisioningService $provisioning,
    ) {}

    public function index(): Response
    {
        return Inertia::render('PBX/RingGroups/Index', [
            'ringGroups' => RingGroup::with('members')->latest()->paginate(25),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('PBX/RingGroups/Form');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateGroup($request);
        DB::transaction(function () use ($validated) {
            $members = Arr::pull($validated, 'members') ?? [];
            $group = RingGroup::create($validated);
            $this->saveMembers($group, $members);
            $this->provisioning->provision($group->refresh());
        });

        return redirect()->route('pbx.ring-groups.index')
                         ->with('success', 'Ring group created.');
    }

    public function edit(RingGroup $ringGroup): Response
    {
        return Inertia::render('PBX/RingGroups/Form', [
            'ringGroup' => $ringGroup->load('members'),
        ]);
    }

    public function update(Request $request, RingGroup $ringGroup): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateGroup($request, $ringGroup);
        DB::transaction(function () use ($ringGroup, $validated) {
            $group = RingGroup::query()->lockForUpdate()->findOrFail($ringGroup->id);
            $members = Arr::pull($validated, 'members');
            $group->update($validated);
            if ($members !== null) {
                $group->members()->delete();
                $this->saveMembers($group, $members);
            }
            $this->provisioning->provision($group);
        });

        return redirect()->route('pbx.ring-groups.index')
                         ->with('success', 'Ring group updated.');
    }

    public function destroy(RingGroup $ringGroup): \Illuminate\Http\RedirectResponse
    {
        DB::transaction(function () use ($ringGroup) {
            $group = RingGroup::query()->lockForUpdate()->findOrFail($ringGroup->id);
            $this->provisioning->deprovision($group);
            $group->members()->delete();
            $group->delete();
        });

        return redirect()->route('pbx.ring-groups.index')
                         ->with('success', 'Ring group deleted.');
    }

    private function validateGroup(Request $request, ?RingGroup $group = null): array
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403, 'Ring group configuration requires a tenant context.');
        $uniqueExtension = Rule::unique('ring_groups', 'extension')->where('tenant_id', $tenantId);
        if ($group) {
            $uniqueExtension->ignore($group);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'extension' => [$group ? 'sometimes' : 'required', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $uniqueExtension],
            'strategy' => ['required', 'in:simultaneous,sequential,ordered'],
            'timeout' => ['integer', 'between:10,300'],
            'destination' => ['nullable', 'string', 'max:36'],
            'destination_type' => ['nullable', 'in:voicemail,ivr,extension'],
            'enabled' => ['boolean'],
            'members' => ['nullable', 'array', 'list', 'max:50'],
            'members.*' => ['required', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, 'distinct'],
        ]);
    }

    private function saveMembers(RingGroup $group, array $numbers): void
    {
        foreach ($numbers as $priority => $number) {
            $group->members()->create(['number' => $number, 'priority' => $priority]);
        }
    }
}
