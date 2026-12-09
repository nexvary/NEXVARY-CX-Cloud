<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\NumberTranslation;
use App\Models\Tenant;
use App\Services\PBX\NumberTranslationService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NumberTranslationController extends Controller
{
    public function __construct(
        private readonly NumberTranslationService $translations,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/NumberTranslations/Index', [
            'translations' => NumberTranslation::forTenant($this->tenantId($request))->orderBy('priority')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->tenantId($request);

        return Inertia::render('PBX/NumberTranslations/Form');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRule($request);
        $validated['tenant_id'] = $this->tenantId($request);
        $domain = Tenant::findOrFail($validated['tenant_id'])->sipDomain();

        $this->translations->create($validated, $domain);

        return redirect()->route('pbx.number-translations.index')
            ->with('success', __('messages.number_translation_created'));
    }

    public function show(Request $request, NumberTranslation $numberTranslation): Response
    {
        return $this->edit($request, $numberTranslation);
    }

    public function edit(Request $request, NumberTranslation $numberTranslation): Response
    {
        $this->tenantId($request, $numberTranslation);

        return Inertia::render('PBX/NumberTranslations/Form', [
            'translation' => $numberTranslation,
        ]);
    }

    public function update(Request $request, NumberTranslation $numberTranslation): RedirectResponse
    {
        $domain = Tenant::findOrFail($this->tenantId($request, $numberTranslation))->sipDomain();
        $validated = $this->validateRule($request);

        $this->translations->update($numberTranslation, $validated, $domain);

        return redirect()->route('pbx.number-translations.index')
            ->with('success', __('messages.number_translation_updated'));
    }

    public function destroy(Request $request, NumberTranslation $numberTranslation): \Illuminate\Http\Response|RedirectResponse
    {
        $domain = Tenant::findOrFail($this->tenantId($request, $numberTranslation))->sipDomain();
        $this->translations->delete($numberTranslation, $domain);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('pbx.number-translations.index')
            ->with('success', __('messages.number_translation_deleted'));
    }

    private function validateRule(Request $request): array
    {
        return $request->validate([
            'name'               => ['required', 'string', 'max:100'],
            'direction'          => ['required', 'string', 'in:inbound,outbound,both'],
            'pattern'            => ['required', 'string', 'max:200',
                function ($attr, $val, $fail) {
                    if (NumberTranslationService::dialPattern($val) === null) {
                        $fail('The pattern is not a valid regular expression.');
                    }
                },
            ],
            'replace'            => ['nullable', 'string', 'max:200', 'regex:'.NumberTranslationService::REPLACEMENT_PATTERN],
            'strip_prefix'       => ['nullable', 'string', 'max:20', 'regex:'.NumberTranslationService::PREFIX_PATTERN],
            'add_prefix'         => ['nullable', 'string', 'max:20', 'regex:'.NumberTranslationService::PREFIX_PATTERN],
            'privacy_enabled'    => ['boolean'],
            'caller_id_override' => ['nullable', 'string', 'max:50', 'regex:'.NumberTranslationService::CALLER_ID_PATTERN],
            'priority'           => ['integer', 'min:1', 'max:999'],
            'enabled'            => ['boolean'],
        ]);
    }

    private function tenantId(Request $request, ?NumberTranslation $numberTranslation = null): string
    {
        $tenantId = TenantContext::id($request, 'Number translation configuration requires a tenant context.');
        abort_if($numberTranslation !== null && $numberTranslation->tenant_id !== $tenantId, 404);

        return $tenantId;
    }
}
