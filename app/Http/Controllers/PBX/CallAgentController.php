<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Services\PBX\QueueProvisioningService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CallAgentController extends Controller
{
    public function __construct(private readonly QueueProvisioningService $provisioning) {}

    public function index(Request $request): Response
    {
        $agents = CallAgent::forTenant($this->tenantId($request))->with('extension')
            ->orderBy('name')
            ->paginate(50);

        return Inertia::render('PBX/Agents/Index', [
            'agents' => $agents,
        ]);
    }

    public function create(Request $request): Response
    {
        $extensions = Extension::forTenant($this->tenantId($request))
            ->orderBy('number')
            ->get(['id', 'number', 'description']);

        return Inertia::render('PBX/Agents/Form', [
            'agent'      => null,
            'extensions' => $extensions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        CallAgent::create(['tenant_id' => $tenantId] + $this->validateAgent($request, $tenantId));

        return redirect()->route('pbx.agents.index')->with('success', 'Agent created.');
    }

    public function show(Request $request, CallAgent $agent): Response
    {
        return $this->edit($request, $agent);
    }

    public function edit(Request $request, CallAgent $agent): Response
    {
        $extensions = Extension::forTenant($this->tenantId($request, $agent))
            ->orderBy('number')
            ->get(['id', 'number', 'description']);

        return Inertia::render('PBX/Agents/Form', [
            'agent'      => $agent,
            'extensions' => $extensions,
        ]);
    }

    public function update(Request $request, CallAgent $agent): RedirectResponse
    {
        $data = $this->validateAgent($request, $this->tenantId($request, $agent));
        $this->mutate($agent, fn (CallAgent $current) => $current->update($data));

        return redirect()->route('pbx.agents.index')->with('success', 'Agent updated.');
    }

    private function validateAgent(Request $request, string $tenantId): array
    {
        return $request->validate([
            'name'         => ['required', 'string', 'max:128'],
            'extension_id' => ['nullable', 'uuid', Rule::exists('extensions', 'id')
                ->where('tenant_id', $tenantId)->withoutTrashed()],
            'skill_level'  => ['integer', 'min:1', 'max:10'],
            'status'       => ['required', 'in:available,unavailable,on_break'],
            'enabled'      => ['boolean'],
        ]);

    }

    public function destroy(Request $request, CallAgent $agent): RedirectResponse|JsonResponse
    {
        $this->tenantId($request, $agent);
        $this->mutate($agent, fn (CallAgent $current) => $current->delete());
        if ($request->expectsJson()) {
            return response()->json(['id' => $agent->id]);
        }

        return redirect()->route('pbx.agents.index')->with('success', 'Agent removed.');
    }

    public function setStatus(Request $request, CallAgent $agent): JsonResponse
    {
        $this->tenantId($request, $agent);
        $data = $request->validate([
            'status' => ['required', 'in:available,unavailable,on_break'],
        ]);
        $agent = $this->mutate($agent, fn (CallAgent $current) => $current->update(['status' => $data['status']]));
        return response()->json(['ok' => true, 'status' => $agent->status]);
    }

    private function tenantId(Request $request, ?CallAgent $agent = null): string
    {
        $tenantId = TenantContext::id($request, 'Agent configuration requires a tenant context.');
        abort_if($agent !== null && $agent->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function mutate(CallAgent $agent, Closure $mutation): CallAgent
    {
        $applied = [];
        try {
            return DB::transaction(function () use ($agent, $mutation, &$applied) {
                $queues = $agent->queues()->where('call_queues.tenant_id', $agent->tenant_id)
                    ->wherePivot('tenant_id', $agent->tenant_id)
                    ->whereIn('call_queues.strategy', array_keys(CallQueue::MANAGED))->where('call_queues.enabled', true)
                    ->orderBy('call_queues.id')->lockForUpdate()->get();
                $current = CallAgent::forTenant($agent->tenant_id)->lockForUpdate()->findOrFail($agent->id);
                $mutation($current);
                foreach ($queues as $queue) {
                    $this->provisioning->provision($queue);
                    $applied[] = $queue->id;
                }

                return $current;
            });
        } catch (Throwable $failure) {
            foreach ($applied as $queueId) {
                try {
                    DB::transaction(function () use ($agent, $queueId) {
                        $queue = CallQueue::forTenant($agent->tenant_id)->lockForUpdate()->find($queueId);
                        if ($queue?->usesManagedAgents()) {
                            $this->provisioning->provision($queue);
                        }
                    });
                } catch (Throwable) {
                    Log::error('Unable to reconcile a managed queue after an agent update failed.');
                }
            }
            throw $failure;
        }
    }
}
