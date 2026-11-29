<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallQueue;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\QueueProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CallQueueController extends Controller
{
    public function __construct(
        private readonly QueueProvisioningService $provisioning,
    ) {}

    public function index(): Response
    {
        return Inertia::render('PBX/Queues/Index', [
            'queues' => CallQueue::latest()->paginate(25),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('PBX/Queues/Form');
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateQueue($request);
        DB::transaction(function () use ($validated) {
            $queue = CallQueue::create($validated);
            $this->provisioning->provision($queue->refresh());
        });

        return redirect()->route('pbx.queues.index')
                         ->with('success', __('messages.queue_created'));
    }

    public function show(CallQueue $queue): Response
    {
        return Inertia::render('PBX/Queues/Form', ['queue' => $queue, 'readonly' => true]);
    }

    public function edit(CallQueue $queue): Response
    {
        return Inertia::render('PBX/Queues/Form', ['queue' => $queue]);
    }

    public function update(Request $request, CallQueue $queue): \Illuminate\Http\RedirectResponse
    {
        $validated = $this->validateQueue($request, $queue);
        DB::transaction(function () use ($queue, $validated) {
            $queue = CallQueue::query()->lockForUpdate()->findOrFail($queue->id);
            $queue->update($validated);
            $this->provisioning->provision($queue);
        });

        return redirect()->route('pbx.queues.index')
                         ->with('success', __('messages.queue_updated'));
    }

    public function destroy(CallQueue $queue): \Illuminate\Http\RedirectResponse
    {
        DB::transaction(function () use ($queue) {
            $queue = CallQueue::query()->lockForUpdate()->findOrFail($queue->id);
            $this->provisioning->deprovision($queue);
            $queue->delete();
        });

        return redirect()->route('pbx.queues.index')
                         ->with('success', __('messages.queue_deleted'));
    }

    public function agentStatus(Request $request, CallQueue $queue, string $agent): JsonResponse
    {
        return response()->json(['ok' => true]);
    }

    private function validateQueue(Request $request, ?CallQueue $queue = null): array
    {
        $tenantId = $request->user()->tenant_id;
        abort_if($tenantId === null, 403, 'Queue configuration requires a tenant context.');

        $uniqueInTenant = function (string $column) use ($tenantId, $queue) {
            $rule = Rule::unique('call_queues', $column)->where('tenant_id', $tenantId);

            return $queue ? $rule->ignore($queue) : $rule;
        };

        return $request->validate([
            'name' => ['required', 'string', 'max:255', $uniqueInTenant('name')],
            'extension' => ['nullable', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $uniqueInTenant('extension')],
            'strategy' => ['required', 'string', 'max:32'],
            'timeout' => ['integer', 'between:30,3600'],
            'moh_sound' => ['nullable', 'string', 'regex:'.QueueProvisioningService::MOH_PATTERN],
            'enabled' => ['boolean'],
        ]);
    }
}
