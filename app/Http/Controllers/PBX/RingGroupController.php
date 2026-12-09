<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\RingGroupProvisioningService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/RingGroups/Index', [
            'ringGroups' => RingGroup::forTenant($this->tenantId($request))->with('members')->latest()->paginate(25),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('PBX/RingGroups/Form', [
            'fallbackOptions' => $this->fallbackOptions($this->tenantId($request)),
        ]);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $groups = RingGroup::forTenant($tenantId)->with('members')->latest()->paginate(25);
        $options = $this->fallbackOptions($tenantId);

        return response()->json($groups->toArray() + ['options' => $options]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $this->validateGroup($request, $tenantId);
        $group = DB::transaction(function () use ($validated, $tenantId) {
            $members = Arr::pull($validated, 'members') ?? [];
            $group = RingGroup::create(['tenant_id' => $tenantId] + $validated);
            $this->saveMembers($group, $members);
            $this->provisioning->provision($group->refresh());

            return $group;
        });

        if ($request->routeIs('mobile.ring-groups.*')) {
            return response()->json($group->load('members'), 201);
        }

        return redirect()->route('pbx.ring-groups.index')
                         ->with('success', 'Ring group created.');
    }

    public function show(Request $request, RingGroup $ringGroup): Response
    {
        return $this->edit($request, $ringGroup);
    }

    public function edit(Request $request, RingGroup $ringGroup): Response
    {
        $tenantId = $this->tenantId($request, $ringGroup);

        return Inertia::render('PBX/RingGroups/Form', [
            'ringGroup' => $ringGroup->load('members'),
            'fallbackOptions' => $this->fallbackOptions($tenantId),
        ]);
    }

    public function update(Request $request, RingGroup $ringGroup): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request, $ringGroup);
        $validated = $this->validateGroup($request, $tenantId, $ringGroup);
        $group = DB::transaction(function () use ($ringGroup, $validated, $tenantId) {
            $group = RingGroup::forTenant($tenantId)->lockForUpdate()->findOrFail($ringGroup->id);
            $members = Arr::pull($validated, 'members');
            $group->update($validated);
            if ($members !== null) {
                $group->members()->delete();
                $this->saveMembers($group, $members);
            }
            $this->provisioning->provision($group);

            return $group;
        });

        if ($request->routeIs('mobile.ring-groups.*')) {
            return response()->json($group->load('members'));
        }

        return redirect()->route('pbx.ring-groups.index')
                         ->with('success', 'Ring group updated.');
    }

    public function destroy(Request $request, RingGroup $ringGroup): JsonResponse|RedirectResponse
    {
        $mobile = $request->routeIs('mobile.ring-groups.*');
        $tenantId = $this->tenantId($request, $ringGroup);
        DB::transaction(function () use ($ringGroup, $tenantId) {
            $group = RingGroup::forTenant($tenantId)->lockForUpdate()->findOrFail($ringGroup->id);
            $this->provisioning->deprovision($group);
            $group->members()->delete();
            $group->delete();
        });

        if ($mobile) {
            return response()->json(['id' => $ringGroup->id]);
        }

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('pbx.ring-groups.index')
                         ->with('success', 'Ring group deleted.');
    }

    private function tenantId(Request $request, ?RingGroup $group = null): string
    {
        $tenantId = TenantContext::id($request, 'Ring group configuration requires a tenant context.', allowPlatform: !$request->routeIs('mobile.ring-groups.*'));
        abort_if($group !== null && $group->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function validateGroup(Request $request, string $tenantId, ?RingGroup $group = null): array
    {
        $uniqueExtension = Rule::unique('ring_groups', 'extension')->where('tenant_id', $tenantId);
        if ($group) {
            $uniqueExtension->ignore($group);
        }

        $type = $request->exists('destination_type')
            ? $request->input('destination_type')
            : $group?->destination_type;
        $destinationRules = [
            'bail', Rule::requiredIf($request->filled('destination_type')), 'nullable', 'string', 'max:36',
        ];
        $number = $request->input('extension', $group?->extension);
        if (is_string($number)) {
            $destinationRules[] = Rule::notIn([$number]);
        }
        if ($type === 'ivr') {
            $destinationRules[] = 'uuid';
            $destinationRules[] = Rule::exists('ivr_menus', 'id')->where('tenant_id', $tenantId)->where('enabled', true);
        } else {
            $destinationRules[] = 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN;
            $extension = Rule::exists('extensions', 'number')->where('tenant_id', $tenantId)->where('enabled', true)->withoutTrashed();
            if ($type === 'voicemail') {
                $extension->where('voicemail_enabled', true);
            }
            $destinationRules[] = $extension;
        }

        $patch = $group !== null && $request->routeIs('mobile.ring-groups.*') ? ['sometimes'] : [];

        return $request->validate([
            'name' => [...$patch, 'required', 'string', 'max:255'],
            'extension' => [$group ? 'sometimes' : 'required', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $uniqueExtension],
            'strategy' => [...$patch, 'required', 'in:simultaneous,sequential,ordered'],
            'timeout' => ['integer', 'between:10,300'],
            'destination' => $destinationRules,
            'destination_type' => ['nullable', 'in:voicemail,ivr,extension'],
            'enabled' => ['boolean'],
            'pickup_enabled' => ['boolean'],
            'members' => ['nullable', 'array', 'list', 'max:50'],
            'members.*' => ['bail', 'required', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN,
                'distinct', Rule::exists('extensions', 'number')->where('tenant_id', $tenantId)->withoutTrashed()],
        ]);
    }

    private function fallbackOptions(string $tenantId): array
    {
        $extensions = Extension::forTenant($tenantId)->whereNull('deleted_at')->where('enabled', true)->orderBy('number')
            ->get(['number', 'voicemail_enabled']);
        $menus = IvrMenu::forTenant($tenantId)->where('enabled', true)->orderBy('name')->get(['id', 'name']);
        $extensionOption = fn (Extension $extension) => ['value' => $extension->number, 'label' => $extension->number];

        return [
            'extension' => $extensions->map($extensionOption)->values(),
            'voicemail' => $extensions->where('voicemail_enabled', true)->map($extensionOption)->values(),
            'ivr' => $menus->map(fn (IvrMenu $menu) => ['value' => $menu->id, 'label' => $menu->name])->values(),
        ];
    }

    private function saveMembers(RingGroup $group, array $numbers): void
    {
        foreach ($numbers as $priority => $number) {
            $group->members()->create(['number' => $number, 'priority' => $priority]);
        }
    }
}
