<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\IvrMenu;
use App\Services\PBX\IvrProvisioningService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class IvrController extends Controller
{
    public function __construct(
        private readonly IvrProvisioningService $provisioning,
    ) {}

    public function index(): Response
    {
        return Inertia::render('PBX/IVR/Index', [
            'menus' => IvrMenu::latest()->paginate(25),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('PBX/IVR/Form');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateMenu($request);
        DB::transaction(function () use ($validated) {
            $entries = Arr::pull($validated, 'entries', []);
            $menu = IvrMenu::create($validated);
            $menu->entries()->createMany($entries);
            $this->provisioning->provision($menu->refresh());
        });

        return redirect()->route('pbx.ivr.index')
                         ->with('success', __('messages.ivr_created'));
    }

    public function show(IvrMenu $ivr): Response
    {
        return Inertia::render('PBX/IVR/Form', ['menu' => $ivr, 'readonly' => true]);
    }

    public function edit(IvrMenu $ivr): Response
    {
        return Inertia::render('PBX/IVR/Form', ['menu' => $ivr]);
    }

    public function update(Request $request, IvrMenu $ivr): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateMenu($request, $ivr);
        DB::transaction(function () use ($ivr, $validated) {
            $menu = IvrMenu::query()->lockForUpdate()->findOrFail($ivr->id);
            $entries = Arr::pull($validated, 'entries');
            $menu->update($validated);
            if ($entries !== null) {
                $menu->entries()->delete();
                $menu->entries()->createMany($entries);
            }
            $this->provisioning->provision($menu);
        });

        return redirect()->route('pbx.ivr.index')
                         ->with('success', __('messages.ivr_updated'));
    }

    public function destroy(IvrMenu $ivr): \Illuminate\Http\RedirectResponse
    {
        DB::transaction(function () use ($ivr) {
            $menu = IvrMenu::query()->lockForUpdate()->findOrFail($ivr->id);
            $this->provisioning->deprovision($menu);
            $menu->delete();
        });

        return redirect()->route('pbx.ivr.index')
                         ->with('success', __('messages.ivr_deleted'));
    }

    private function validateMenu(Request $request, ?IvrMenu $menu = null): array
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403, 'IVR configuration requires a tenant context.');
        $uniqueName = Rule::unique('ivr_menus', 'name')->where('tenant_id', $tenantId);
        if ($menu) {
            $uniqueName->ignore($menu);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $uniqueName],
            'greeting_tts' => ['nullable', 'string'],
            'greeting_file' => ['nullable', 'string', 'max:255', 'regex:'.IvrProvisioningService::PROMPT_PATTERN],
            'timeout' => ['integer', 'between:1,60'],
            'timeout_ms' => ['integer', 'between:1000,60000'],
            'max_failures' => ['integer', 'between:1,10'],
            'max_retries' => ['integer', 'between:1,10'],
            'enabled' => ['boolean'],
            'entries' => ['sometimes', 'array', 'max:20'],
            'entries.*' => ['required', 'array:digit,action,param'],
            'entries.*.digit' => ['required', 'string', 'regex:/\A[0-9]{1,2}\z/', 'distinct'],
            'entries.*.action' => ['required', 'in:transfer,hangup'],
            'entries.*.param' => [
                'exclude_unless:entries.*.action,transfer', 'required', 'string',
                'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN,
                Rule::exists('extensions', 'number')->where('tenant_id', $tenantId)->where('enabled', true),
            ],
        ]);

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
}
