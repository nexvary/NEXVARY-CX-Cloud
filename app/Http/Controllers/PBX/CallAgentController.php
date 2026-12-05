<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Services\PBX\QueueProvisioningService;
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
        $tenantId = $request->user()->tenant_id;
        $agents   = CallAgent::with('extension')
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->paginate(50);

        return Inertia::render('PBX/Agents/Index', [
            'agents' => $agents,
        ]);
    }

    public function create(Request $request): Response
    {
        $extensions = Extension::where('tenant_id', $request->user()->tenant_id)
            ->orderBy('number')
            ->get(['id', 'number', 'description']);

        return Inertia::render('PBX/Agents/Form', [
            'agent'      => null,
            'extensions' => $extensions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:128'],
            'extension_id' => ['nullable', 'uuid', Rule::exists('extensions', 'id')
                ->where('tenant_id', $request->user()->tenant_id)],
            'skill_level'  => ['integer', 'min:1', 'max:10'],
            'status'       => ['required', 'in:available,unavailable,on_break'],
            'enabled'      => ['boolean'],
        ]);

        $data['tenant_id'] = $request->user()->tenant_id;
        CallAgent::create($data);

        return redirect()->route('pbx.agents.index')->with('success', 'Agent created.');
    }

    public function show(Request $request, CallAgent $agent): Response
    {
        return $this->edit($request, $agent);
    }

    public function edit(Request $request, CallAgent $agent): Response
    {
        $extensions = Extension::where('tenant_id', $request->user()->tenant_id)
            ->orderBy('number')
            ->get(['id', 'number', 'description']);

        return Inertia::render('PBX/Agents/Form', [
            'agent'      => $agent,
            'extensions' => $extensions,
        ]);
    }

    public function update(Request $request, CallAgent $agent): RedirectResponse
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:128'],
            'extension_id' => ['nullable', 'uuid', Rule::exists('extensions', 'id')
                ->where('tenant_id', $request->user()->tenant_id)],
            'skill_level'  => ['integer', 'min:1', 'max:10'],
            'status'       => ['required', 'in:available,unavailable,on_break'],
            'enabled'      => ['boolean'],
        ]);

        $this->mutate($agent, fn (CallAgent $current) => $current->update($data));
        return redirect()->route('pbx.agents.index')->with('success', 'Agent updated.');
    }

    public function destroy(Request $request, CallAgent $agent): RedirectResponse|JsonResponse
    {
        $this->mutate($agent, fn (CallAgent $current) => $current->delete());
        if ($request->expectsJson()) {
            return response()->json(['id' => $agent->id]);
        }

        return redirect()->route('pbx.agents.index')->with('success', 'Agent removed.');
    }

    public function setStatus(Request $request, CallAgent $agent): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:available,unavailable,on_break'],
        ]);
        $agent = $this->mutate($agent, fn (CallAgent $current) => $current->update(['status' => $data['status']]));
        return response()->json(['ok' => true, 'status' => $agent->status]);
    }

    private function mutate(CallAgent $agent, Closure $mutation): CallAgent
    {
        $applied = [];
        try {
            return DB::transaction(function () use ($agent, $mutation, &$applied) {
                $queues = $agent->queues()->where('call_queues.tenant_id', $agent->tenant_id)
                    ->wherePivot('tenant_id', $agent->tenant_id)
                    ->where('call_queues.strategy', CallQueue::MANAGED_STRATEGY)->where('call_queues.enabled', true)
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
