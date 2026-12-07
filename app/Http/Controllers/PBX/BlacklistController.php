<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallBlacklist;
use App\Services\PBX\BlacklistService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BlacklistController extends Controller
{
    public function __construct(private BlacklistService $service) {}

    public function index(Request $request): Response
    {
        $tenantId = $this->tenantId($request);
        return Inertia::render('PBX/Blacklist/Index', [
            'entries' => $this->service->list($tenantId),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->tenantId($request);

        return Inertia::render('PBX/Blacklist/Form', ['entry' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pattern'      => ['required', 'string', 'max:64'],
            'pattern_type' => ['required', 'in:exact,prefix,regex'],
            'direction'    => ['required', 'in:inbound,outbound,both'],
            'description'  => ['nullable', 'string', 'max:255'],
            'enabled'      => ['boolean'],
        ]);

        $data['tenant_id'] = $this->tenantId($request);
        $this->service->create($data);

        return redirect()->route('pbx.blacklist.index')->with('success', 'Entry added.');
    }

    public function show(Request $request, CallBlacklist $entry): Response
    {
        return $this->edit($request, $entry);
    }

    public function edit(Request $request, CallBlacklist $entry): Response
    {
        $this->tenantId($request, $entry);

        return Inertia::render('PBX/Blacklist/Form', ['entry' => $entry]);
    }

    public function update(Request $request, CallBlacklist $entry): RedirectResponse
    {
        $this->tenantId($request, $entry);

        $data = $request->validate([
            'pattern'      => ['required', 'string', 'max:64'],
            'pattern_type' => ['required', 'in:exact,prefix,regex'],
            'direction'    => ['required', 'in:inbound,outbound,both'],
            'description'  => ['nullable', 'string', 'max:255'],
            'enabled'      => ['boolean'],
        ]);

        $this->service->update($entry, $data);

        return redirect()->route('pbx.blacklist.index')->with('success', 'Entry updated.');
    }

    public function destroy(Request $request, CallBlacklist $entry): \Illuminate\Http\Response|RedirectResponse
    {
        $this->tenantId($request, $entry);

        $this->service->delete($entry);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('pbx.blacklist.index')->with('success', 'Entry removed.');
    }

    private function tenantId(Request $request, ?CallBlacklist $entry = null): string
    {
        $tenantId = TenantContext::id($request, 'Blacklist configuration requires a tenant context.');
        abort_if($entry !== null && $entry->tenant_id !== $tenantId, 404);

        return $tenantId;
    }
}
