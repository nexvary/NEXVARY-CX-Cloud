<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\IvrEntry;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\Tenant;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\FusionPbxConfigService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class IvrController extends Controller
{
    public function __construct(
        private readonly IvrProvisioningService $provisioning,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/IVR/Index', [
            'menus' => IvrMenu::forTenant($this->tenantId($request))->latest()->paginate(25),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request);
    }

    public function mobileIndex(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $menus = IvrMenu::forTenant($tenantId)->with('entries')->latest()->orderBy('id')->paginate(25);
        $menus->through($this->mobileMenu(...));

        return response()->json($menus->toArray() + ['options' => $this->destinationOptions($tenantId)]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $menu = DB::transaction(function () use ($request, $tenantId) {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $validated = $this->validateMenu($request, $tenantId);
            $entries = Arr::pull($validated, 'entries', []);
            $menu = IvrMenu::create(['tenant_id' => $tenantId] + $validated);
            $this->validateDestinations($entries, $tenantId, $menu->id);
            $menu->entries()->createMany($entries);
            $this->provisioning->provision($menu->refresh());

            return $menu;
        });

        if ($request->routeIs('mobile.ivr.*')) {
            return response()->json($this->mobileMenu($menu->load('entries')), 201);
        }

        return redirect()->route('pbx.ivr.index')
                         ->with('success', __('messages.ivr_created'));
    }

    public function show(Request $request, IvrMenu $ivr): Response
    {
        return $this->form($request, $ivr, true);
    }

    public function edit(Request $request, IvrMenu $ivr): Response
    {
        return $this->form($request, $ivr);
    }

    private function form(Request $request, ?IvrMenu $menu = null, bool $readonly = false): Response
    {
        $tenantId = $this->tenantId($request, $menu);

        return Inertia::render('PBX/IVR/Form', [
            'menu' => $menu?->load('entries'),
            'readonly' => $readonly,
        ] + $this->destinationOptions($tenantId, $menu));
    }

    private function destinationOptions(string $tenantId, ?IvrMenu $menu = null): array
    {
        return [
            'extensions' => Extension::forTenant($tenantId)->where('enabled', true)
                ->orderBy('number')->get(['number', 'description']),
            'menus' => IvrMenu::forTenant($tenantId)->where('enabled', true)
                ->when($menu, fn ($query) => $query->whereKeyNot($menu->id))
                ->orderBy('name')->get(['id', 'name']),
            'ringGroups' => RingGroup::forTenant($tenantId)->where('enabled', true)
                ->orderBy('name')->get(['id', 'name']),
            'queues' => CallQueue::forTenant($tenantId)->where('enabled', true)
                ->orderBy('name')->get(['id', 'name']),
        ];
    }

    public function update(Request $request, IvrMenu $ivr): JsonResponse|RedirectResponse
    {
        $mobile = $request->routeIs('mobile.ivr.*');
        $tenantId = $this->tenantId($request, $ivr);
        $menu = DB::transaction(function () use ($request, $ivr, $mobile, $tenantId) {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $menu = IvrMenu::forTenant($tenantId)->lockForUpdate()->findOrFail($ivr->id);
            $validated = $this->validateMenu($request, $tenantId, $menu);
            $entries = Arr::pull($validated, 'entries');
            if (!(bool) ($validated['enabled'] ?? true)) {
                $this->requireNoReferences($menu);
            }
            if ($entries !== null) {
                $this->validateDestinations($entries, $menu->tenant_id, $menu->id);
                $menu->entries()->delete();
                $menu->entries()->createMany($entries);
            } elseif ($mobile && ($validated['enabled'] ?? false) && !$menu->enabled) {
                $this->validateDestinations($menu->entries()->get(['digit', 'action', 'param'])->toArray(), $menu->tenant_id, $menu->id);
            }
            $menu->update($validated);
            $this->provisioning->provision($menu);

            return $menu;
        });

        if ($mobile) {
            return response()->json($this->mobileMenu($menu->load('entries')));
        }

        return redirect()->route('pbx.ivr.index')
                         ->with('success', __('messages.ivr_updated'));
    }

    public function destroy(Request $request, IvrMenu $ivr): JsonResponse|RedirectResponse
    {
        $tenantId = $this->tenantId($request, $ivr);
        DB::transaction(function () use ($ivr, $tenantId) {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $menu = IvrMenu::forTenant($tenantId)->lockForUpdate()->findOrFail($ivr->id);
            $this->requireNoReferences($menu);
            $this->provisioning->deprovision($menu);
            $menu->delete();
        });

        if ($request->routeIs('mobile.ivr.*')) {
            return response()->json(['id' => $ivr->id]);
        }

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('pbx.ivr.index')
                         ->with('success', __('messages.ivr_deleted'));
    }

    private function tenantId(Request $request, ?IvrMenu $menu = null): string
    {
        $tenantId = TenantContext::id($request, 'IVR configuration requires a tenant context.', allowPlatform: !$request->routeIs('mobile.ivr.*'));
        abort_if($menu !== null && $menu->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function validateMenu(Request $request, string $tenantId, ?IvrMenu $menu = null): array
    {
        $uniqueName = Rule::unique('ivr_menus', 'name')->where('tenant_id', $tenantId);
        if ($menu) {
            $uniqueName->ignore($menu);
        }

        $validated = $request->validate([
            'name' => [...($menu && $request->routeIs('mobile.ivr.*') ? ['sometimes'] : []), 'required', 'string', 'max:255', $uniqueName],
            'greeting_tts' => ['nullable', 'string'],
            'greeting_file' => ['nullable', 'string', 'max:255', 'regex:'.IvrProvisioningService::PROMPT_PATTERN],
            'prompt_locale' => ['sometimes', 'in:ar,en'],
            'invalid_file' => ['nullable', 'string', 'max:255', 'regex:'.IvrProvisioningService::PROMPT_PATTERN],
            'exit_file' => ['nullable', 'string', 'max:255', 'regex:'.IvrProvisioningService::PROMPT_PATTERN],
            'timeout' => ['integer', 'between:1,60'],
            'timeout_ms' => ['integer', 'between:1000,60000'],
            'max_failures' => ['integer', 'between:1,10'],
            'max_retries' => ['integer', 'between:1,10'],
            'enabled' => ['boolean'],
            'entries' => ['sometimes', 'array', 'list', 'max:20'],
            'entries.*' => ['required', 'array:digit,action,param'],
            'entries.*.digit' => ['required', 'string', 'regex:/\A[0-9]{1,2}\z/', 'distinct'],
            'entries.*.action' => ['required', 'in:transfer,ivr,ring_group,queue,hangup'],
            'entries.*.param' => ['exclude_if:entries.*.action,hangup', 'required', 'string', 'max:36'],
        ]);

        $locale = $validated['prompt_locale'] ?? $menu?->prompt_locale ?? 'en';
        $greeting = array_key_exists('greeting_file', $validated) ? $validated['greeting_file'] : $menu?->greeting_file;
        if ($locale === 'ar' && !$greeting) {
            throw ValidationException::withMessages(['greeting_file' => __('validation.ivr_arabic_greeting_required')]);
        }

        if (isset($validated['timeout'])) {
            $validated['timeout_ms'] = $validated['timeout'] * 1000;
        } elseif (isset($validated['timeout_ms'])) {
            $validated['timeout'] = null;
        }
        if (isset($validated['max_failures']) || isset($validated['max_retries'])) {
            $validated['max_retries'] = $validated['max_failures'] ?? $validated['max_retries'];
            $validated['max_failures'] = $validated['max_retries'];
        }

        return $validated;
    }

    private function mobileMenu(IvrMenu $menu): array
    {
        return $menu->only(['id', 'name', 'enabled', 'prompt_locale', 'greeting_file', 'invalid_file', 'exit_file']) + [
            'timeout_ms' => $menu->timeout === null ? (int) $menu->timeout_ms : $menu->timeout * 1000,
            'max_retries' => $menu->max_failures ?? (int) $menu->max_retries,
            'entries' => $menu->entries->map(fn (IvrEntry $entry) => $entry->only(['digit', 'action', 'param']))->values(),
        ];
    }

    private function validateDestinations(array $entries, string $tenantId, string $menuId): void
    {
        $routes = IvrEntry::query()->where('action', 'ivr')
            ->whereHas('menu', fn ($query) => $query->forTenant($tenantId))
            ->get(['ivr_menu_id', 'param'])->groupBy('ivr_menu_id');

        foreach ($entries as $index => $entry) {
            if ($entry['action'] === 'hangup') {
                continue;
            }

            $key = "entries.{$index}.param";
            $destination = match ($entry['action']) {
                'ivr' => Rule::exists('ivr_menus', 'id'),
                'ring_group' => Rule::exists('ring_groups', 'id')->withoutTrashed(),
                'queue' => Rule::exists('call_queues', 'id'),
                'transfer' => Rule::exists('extensions', 'number')->withoutTrashed(),
            };
            $rules = ['bail', $entry['action'] === 'transfer' ? 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN : 'uuid',
                $destination->where('tenant_id', $tenantId)->where('enabled', true)];
            Validator::make(['entries' => $entries], [$key => $rules])->validate();

            if ($entry['action'] !== 'ivr') {
                continue;
            }

            $pending = [$entry['param']];
            $seen = [];
            while ($pending !== []) {
                $next = array_pop($pending);
                if ($next === $menuId) {
                    throw ValidationException::withMessages([$key => __('validation.ivr_menu_cycle')]);
                }
                if (!isset($seen[$next])) {
                    $seen[$next] = true;
                    foreach ($routes->get($next, []) as $route) {
                        if (is_string($route->param)) {
                            $pending[] = $route->param;
                        }
                    }
                }
            }
        }
    }

    private function requireNoReferences(IvrMenu $menu): void
    {
        $referenced = IvrEntry::query()->where('action', 'ivr')->where('param', $menu->id)
            ->whereHas('menu', fn ($query) => $query->forTenant($menu->tenant_id)->whereKeyNot($menu->id))
            ->exists();
        if ($referenced) {
            throw ValidationException::withMessages(['enabled' => __('validation.ivr_menu_referenced')]);
        }
    }
}
