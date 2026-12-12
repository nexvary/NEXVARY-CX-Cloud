<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\PbxFaxJob;
use App\Models\Tenant;
use App\Services\PBX\FaxOutbox;
use App\Services\PBX\FaxRoute;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class FaxOutboxController extends Controller
{
    public function __construct(private readonly FaxOutbox $outbox) {}

    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $available = $this->outbox->available();
        $external = $available && app(FaxRoute::class)->enabled($tenant)
            && ($request->user()->isSystemOwner() || $request->user()->tenant_id === $tenant->id);
        $extensions = $available ? Extension::forTenant($tenant->id)->where('enabled', true)->where('forward_enabled', false)
            ->orderBy('number')->get(['id', 'number', 'description', 'follow_me_destinations'])
            ->filter(fn (Extension $extension) => empty($extension->follow_me_destinations))
            ->map(fn (Extension $extension) => $extension->only(['id', 'number', 'description']))->values() : [];
        $jobs = PbxFaxJob::forTenant($tenant->id)->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(30, ['id', 'destination', 'pages', 'state', 'created_at', 'finished_at']);

        return Inertia::render('PBX/Fax/Outbox', compact('available', 'external', 'extensions', 'jobs'))
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'extension_id' => ['required', 'uuid'],
            'external' => ['sometimes', 'boolean'],
            'destination' => ['required_if:external,1,true', 'nullable', 'string', 'regex:'.FaxRoute::E164],
            'document' => ['required', 'file', 'max:4096'],
        ]);
        if (isset($data['destination']) && !$request->boolean('external')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['destination' => __('fax.route_unavailable')]);
        }
        $this->outbox->queue($this->tenant($request), $request->user(), $data['extension_id'], $data['document'], $data['destination'] ?? null);

        return to_route('pbx.fax.outbox');
    }

    public function retry(Request $request, string $job): RedirectResponse
    {
        $this->outbox->retry($this->tenant($request), $request->user(), $job);

        return to_route('pbx.fax.outbox');
    }

    private function tenant(Request $request): Tenant
    {
        return Tenant::where('status', 'active')->findOrFail(TenantContext::id($request, __('fax.tenant')));
    }
}
