<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\MohClass;
use App\Services\PBX\MohService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MohController extends Controller
{
    public function __construct(private MohService $service) {}

    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        return Inertia::render('PBX/MoH/Index', [
            'classes' => $this->service->list($tenantId),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'       => ['required', 'string', 'max:128'],
            'source'     => ['required', 'in:files,stream_url'],
            'stream_url' => ['nullable', 'string', 'max:512'],
            'shuffle'    => ['boolean'],
            'enabled'    => ['boolean'],
        ]);
        $data['tenant_id'] = $this->tenantId($request);
        $this->service->create($data);
        return redirect()->route('pbx.moh.index')->with('success', 'MoH class created.');
    }

    public function update(Request $request, MohClass $moh): RedirectResponse
    {
        $this->tenantId($request, $moh);

        $data = $request->validate([
            'name'       => ['required', 'string', 'max:128'],
            'source'     => ['required', 'in:files,stream_url'],
            'stream_url' => ['nullable', 'string', 'max:512'],
            'shuffle'    => ['boolean'],
            'enabled'    => ['boolean'],
        ]);
        $this->service->update($moh, $data);
        return redirect()->route('pbx.moh.index')->with('success', 'MoH class updated.');
    }

    public function destroy(Request $request, MohClass $moh): \Illuminate\Http\Response|RedirectResponse
    {
        $this->tenantId($request, $moh);

        $this->service->delete($moh);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('pbx.moh.index')->with('success', 'MoH class deleted.');
    }

    private function tenantId(Request $request, ?MohClass $moh = null): string
    {
        $tenantId = TenantContext::id($request, 'Music on hold requires a tenant context.');
        abort_if($moh !== null && $moh->tenant_id !== $tenantId, 404);

        return $tenantId;
    }
}
