<?php
namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\DialplanRule;
use App\Models\Tenant;
use App\Services\PBX\ConfigValidationService;
use App\Services\PBX\DialplanRuleService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DialplanRuleController extends Controller
{
    public function __construct(
        private readonly DialplanRuleService $service,
    ) {}

    public function index(Request $request): \Inertia\Response
    {
        return Inertia::render('PBX/DialplanRules/Index', [
            'rules' => DialplanRule::forTenant($this->tenantId($request))->orderBy('priority')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): \Inertia\Response
    {
        $this->tenantId($request);

        return Inertia::render('PBX/DialplanRules/Form');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateRule($request);
        $check     = ConfigValidationService::validateDialplanRule($validated);
        if (!$check['valid']) {
            return back()->withErrors(['validation' => implode(' ', $check['errors'])]);
        }
        $validated['tenant_id'] = $this->tenantId($request);
        $domain = Tenant::findOrFail($validated['tenant_id'])->sipDomain();
        $this->service->create($validated, $domain);
        return redirect()->route('pbx.dialplan-rules.index')
            ->with('success', __('messages.dialplan_rule_created'));
    }

    public function show(Request $request, DialplanRule $dialplanRule): \Inertia\Response
    {
        return $this->edit($request, $dialplanRule);
    }

    public function edit(Request $request, DialplanRule $dialplanRule): \Inertia\Response
    {
        $this->tenantId($request, $dialplanRule);

        return Inertia::render('PBX/DialplanRules/Form', ['rule' => $dialplanRule]);
    }

    public function update(Request $request, DialplanRule $dialplanRule): \Illuminate\Http\RedirectResponse
    {
        $domain = Tenant::findOrFail($this->tenantId($request, $dialplanRule))->sipDomain();
        $validated = $this->validateRule($request);
        $check     = ConfigValidationService::validateDialplanRule($validated);
        if (!$check['valid']) {
            return back()->withErrors(['validation' => implode(' ', $check['errors'])]);
        }
        $this->service->update($dialplanRule, $validated, $domain);
        return redirect()->route('pbx.dialplan-rules.index')
            ->with('success', __('messages.dialplan_rule_updated'));
    }

    public function destroy(Request $request, DialplanRule $dialplanRule): \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
    {
        $domain = Tenant::findOrFail($this->tenantId($request, $dialplanRule))->sipDomain();
        $this->service->delete($dialplanRule, $domain);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('pbx.dialplan-rules.index')
            ->with('success', __('messages.dialplan_rule_deleted'));
    }

    private function validateRule(Request $request): array
    {
        return $request->validate([
            'name'       => ['required', 'string', 'max:100'],
            'context'    => ['nullable', 'string', 'max:100'],
            'priority'   => ['integer', 'min:1', 'max:999'],
            'continue'   => ['boolean'],
            'conditions' => ['required', 'array', 'min:1'],
            'conditions.*.field'      => ['required', 'string', 'max:100'],
            'conditions.*.expression' => ['required', 'string', 'max:500'],
            'conditions.*.break'      => ['nullable', 'string', 'in:on-false,on-true,never,always'],
            'actions'    => ['required', 'array', 'min:1'],
            'actions.*.application'   => ['required', 'string', 'max:100'],
            'actions.*.data'          => ['nullable', 'string', 'max:500'],
            'actions.*.anti_action'   => ['boolean'],
            'enabled'    => ['boolean'],
        ]);
    }

    private function tenantId(Request $request, ?DialplanRule $dialplanRule = null): string
    {
        $tenantId = TenantContext::id($request, 'Dialplan rule configuration requires a tenant context.');
        abort_if($dialplanRule !== null && $dialplanRule->tenant_id !== $tenantId, 404);

        return $tenantId;
    }
}
