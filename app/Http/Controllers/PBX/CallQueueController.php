<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\CallAgent;
use App\Models\CallQueue;
use App\Models\Extension;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\QueueProvisioningService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CallQueueController extends Controller
{
    public function __construct(
        private readonly QueueProvisioningService $provisioning,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('PBX/Queues/Index', [
            'queues' => CallQueue::forTenant($this->tenantId($request))->latest()->paginate(25),
        ]);
    }

    public function mobile(Request $request): JsonResponse
    {
        $tenant = $this->tenantId($request);
        $queues = CallQueue::forTenant($tenant)->orderBy('name')->orderBy('id')
            ->with(['agents' => fn ($agents) => $agents->where('call_agents.tenant_id', $tenant)
                ->wherePivot('tenant_id', $tenant)->select('call_agents.id')])
            ->paginate(20)->through(fn (CallQueue $queue) => [
                'id' => $queue->id, 'name' => $queue->name, 'extension' => $queue->extension,
                'managed' => $queue->enabled && $queue->usesManagedAgents(),
                'members' => $queue->agents->map(fn ($agent) => [
                    'id' => $agent->id, 'state' => $agent->pivot->status === 'on_break' ? 'break' : $agent->pivot->status, 'available' => $agent->pivot->status === 'available',
                ])->values(),
            ]);
        $agents = CallAgent::forTenant($tenant)->orderBy('name')->orderBy('id')
            ->paginate(50, ['id', 'name', 'enabled'], 'agents_page');

        return response()->json(['queues' => $queues, 'agents' => $agents])->header('Cache-Control', 'private, no-store');
    }

    public function membership(Request $request, CallQueue $queue, CallAgent $agent): JsonResponse
    {
        $tenant = $this->tenantId($request, $queue);
        abort_unless($agent->tenant_id === $tenant, 404);
        $assigned = (bool) $request->validate(['assigned' => ['required', 'boolean']])['assigned'];
        DB::transaction(function () use ($queue, $tenant, $agent, $assigned) {
            $current = CallQueue::forTenant($tenant)->lockForUpdate()->findOrFail($queue->id);
            abort_unless($current->enabled && $current->usesManagedAgents(), 409);
            $member = CallAgent::forTenant($tenant)->lockForUpdate()->findOrFail($agent->id);
            $members = $current->agents()->wherePivot('tenant_id', $tenant);
            $exists = $members->whereKey($member->id)->exists();
            if ($exists === $assigned) {
                return;
            }
            if ($assigned) {
                abort_unless($member->enabled, 409);
                $current->agents()->attach($member->id, ['tenant_id' => $tenant, 'status' => 'logged_out']);
            } else {
                $current->agents()->wherePivot('tenant_id', $tenant)->detach($member->id);
            }
            $this->provisioning->provision($current);
        });

        return response()->json(['assigned' => $assigned]);
    }

    public function snapshot(Request $request, CallQueue $queue, \App\Services\PBX\QueueSnapshot $snapshot): JsonResponse
    {
        $this->tenantId($request, $queue);

        $data = $snapshot->read($queue, $request->boolean('agents'));
        if ($request->boolean('daily')) {
            $data['daily'] = \App\Services\PBX\QueueReport::summary($queue) + [
                'due' => $this->pending($queue)->where('due_at', '<=', now()->toIso8601String())
                    ->where(fn ($query) => $query->whereNull('claimed_until')->orWhere('claimed_until', '<=', now()->toIso8601String()))->count(),
            ];
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    private function callbackKey(CallQueue $queue, bool $enabled): void
    {
        if ($enabled && (!$queue->usesManagedAgents() || !$queue->welcome_sound)) {
            throw ValidationException::withMessages(['callback_key' => __('validation.required', ['attribute' => 'welcome_sound'])]);
        }
        $tenant = \App\Models\Tenant::whereKey($queue->tenant_id)->lockForUpdate()->firstOrFail();
        $settings = $tenant->settings ?? [];
        if ($enabled) {
            $settings['queue_callback_prompts'][$queue->id] = $queue->welcome_sound;
        } elseif (isset($settings['queue_callback_prompts'][$queue->id])) {
            unset($settings['queue_callback_prompts'][$queue->id]);
        } else {
            return;
        }
        $tenant->settings = $settings;
        $tenant->saveOrFail();
    }

    private function pending(CallQueue $queue): \Illuminate\Database\Query\Builder
    {
        return DB::table('queue_callbacks')->where('tenant_id', $queue->tenant_id)
            ->where('queue_id', $queue->id)->whereNull('completed_at');
    }

    public function history(Request $request, CallQueue $queue): JsonResponse
    {
        $this->tenantId($request, $queue);
        $interval = $request->validate(['interval' => 'required|string|in:day,month'])['interval'];

        return response()->json(\App\Services\PBX\QueueReport::history($queue, $interval))
            ->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, CallQueue $queue): JsonResponse
    {
        $this->tenantId($request, $queue);

        return response()->json([
            'talk' => \App\Services\PBX\QueueReport::talk($queue),
            'summary' => \App\Services\PBX\QueueReport::summary($queue),
            'callbacks' => $this->pending($queue)->orderBy('due_at')->limit(50)->get(['id', 'destination', 'due_at', 'claimed_until', 'claimed_by'])
                ->map(fn ($row) => ['id' => $row->id, 'destination' => $row->claimed_by === $request->user()->id
                        && now()->lt($row->claimed_until) ? $row->destination : '•••'.substr($row->destination, -2),
                    'claim' => !$row->claimed_until || now()->gte($row->claimed_until) ? 'open'
                        : ($row->claimed_by === $request->user()->id ? 'mine' : 'taken'),
                    'due' => \Illuminate\Support\Carbon::parse($row->due_at)->toIso8601String()]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function schedule(Request $request, CallQueue $queue): JsonResponse
    {
        $tenant = $this->tenantId($request, $queue);
        $data = $request->validate([
            'destination' => ['required', 'string', 'regex:/\A\+?[0-9]{3,15}\z/'],
            'due' => ['required', 'date', 'after:now', 'before:+90 days'],
        ]);
        DB::transaction(function () use ($queue, $tenant, $data) {
            $current = CallQueue::forTenant($tenant)->lockForUpdate()->findOrFail($queue->id);
            abort_unless($current->enabled && $current->usesManagedAgents(), 409);
            // Preserve the offset on timestampTz bindings even when PostgreSQL
            // runs in a different zone from the web process.
            $due = \Illuminate\Support\Carbon::parse($data['due'])->toIso8601String();
            abort_if(DB::table('queue_callbacks')->where('queue_id', $current->id)
                ->where('destination', $data['destination'])->where('due_at', $due)->exists(), 409);
            DB::table('queue_callbacks')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant,
                'queue_id' => $current->id, 'due_at' => $due, 'destination' => $data['destination'],
            ]);
        });

        return response()->json(['scheduled' => true], 201);
    }

    public function claim(Request $request, CallQueue $queue, string $callback): JsonResponse
    {
        $this->tenantId($request, $queue);
        abort_unless($this->pending($queue)->where('id', $callback)
            ->where(fn ($q) => $q->whereNull('claimed_until')->orWhere('claimed_until', '<=', now()->toIso8601String()))
            ->update(['claimed_by' => $request->user()->id, 'claimed_until' => now()->addMinutes(10)->toIso8601String()]), 409);

        return response()->json(['claimed' => true]);
    }

    public function complete(Request $request, CallQueue $queue, string $callback): JsonResponse
    {
        $this->tenantId($request, $queue);
        abort_unless($this->pending($queue)->where('id', $callback)
            ->where('claimed_by', $request->user()->id)->where('claimed_until', '>', now()->toIso8601String())->update(['completed_at' => now()->toIso8601String()]), 404);

        return response()->json(['completed' => true]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $validated = $this->validateQueue($request, $tenantId);
        DB::transaction(function () use ($tenantId, $validated) {
            $queue = CallQueue::create(['tenant_id' => $tenantId] + Arr::except($validated, ['agent_ids', 'tiers', 'callback_key']))->refresh();
            $this->syncAgentAssignments($queue, $validated['agent_ids'] ?? [], $validated['tiers'] ?? []);
            if (isset($validated['callback_key']) || $queue->wasChanged(['welcome_sound', 'strategy'])) {
                $this->callbackKey($queue, $validated['callback_key'] ?? false);
            }
            $this->provisioning->provision($queue);
        });

        return redirect()->route('pbx.queues.index')
                         ->with('success', __('messages.queue_created'));
    }

    public function show(Request $request, CallQueue $queue): Response
    {
        return $this->form($request, $queue, true);
    }

    public function edit(Request $request, CallQueue $queue): Response
    {
        return $this->form($request, $queue);
    }

    private function form(Request $request, ?CallQueue $queue = null, bool $readonly = false): Response
    {
        $tenantId = $this->tenantId($request, $queue);

        return Inertia::render('PBX/Queues/Form', [
            'queue' => $queue,
            'callbackKey' => $queue?->acceptsCallbackKey(\App\Models\Tenant::findOrFail($tenantId)) ?? false,
            'readonly' => $readonly,
            'agents' => CallAgent::forTenant($tenantId)->orderBy('name')->get(['id', 'name', 'enabled', 'skill_level']),
            'tiers' => $queue?->agents()->wherePivot('tenant_id', $tenantId)->get()
                ->mapWithKeys(fn ($agent) => [$agent->id => max(1, min(10, (int) $agent->pivot->priority))]) ?? [],
            'assignedAgentIds' => $queue?->agents()->pluck('call_agents.id') ?? [],
            'recordingExtension' => \App\Models\Tenant::findOrFail($tenantId)->settings['recording_consent']['extension_id'] ?? null,
            'prompts' => \App\Models\PbxAnnouncement::forTenant($tenantId)->where('enabled', true)->orderBy('name')->get(['id', 'name']),
            'states' => $queue?->agents()->wherePivot('tenant_id', $tenantId)->get()
                ->mapWithKeys(fn ($agent) => [$agent->id => $agent->pivot->status === 'on_break' ? 'break' : $agent->pivot->status]) ?? [],
            'signedInAgentIds' => $queue?->agents()->wherePivot('status', 'available')->pluck('call_agents.id') ?? [],
            'destinations' => [
                'queue' => CallQueue::forTenant($tenantId)->where('enabled', true)->when($queue, fn ($q) => $q->whereKeyNot($queue->id))->get(['id', 'name']),
                'ivr' => \App\Models\IvrMenu::forTenant($tenantId)->where('enabled', true)->get(['id', 'name']),
            ],
            'overflowExtensions' => Extension::forTenant($tenantId)->where('enabled', true)
                ->orderBy('number')->get(['number', 'description']),
        ]);
    }

    public function update(Request $request, CallQueue $queue): \Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request, $queue);
        $validated = $this->validateQueue($request, $tenantId, $queue);
        DB::transaction(function () use ($queue, $validated) {
            $queue = CallQueue::forTenant($queue->tenant_id)->lockForUpdate()->findOrFail($queue->id);
            $wasManaged = $queue->usesManagedAgents();
            if ((array_key_exists('extension', $validated) && $validated['extension'] !== $queue->extension)
                || !($validated['enabled'] ?? true)) {
                $this->protectRoutes($queue);
            }
            $queue->update(Arr::except($validated, ['agent_ids', 'tiers', 'callback_key']));
            if (isset($validated['agent_ids']) || isset($validated['tiers'])) {
                $this->syncAgentAssignments($queue, $validated['agent_ids'] ?? null, $validated['tiers'] ?? []);
            }
            if (isset($validated['callback_key']) || $queue->wasChanged(['welcome_sound', 'strategy'])) {
                $this->callbackKey($queue, $validated['callback_key'] ?? false);
            }
            $this->provisioning->provision($queue, $wasManaged);
        });

        return redirect()->route('pbx.queues.index')
                         ->with('success', __('messages.queue_updated'));
    }

    private function protectRoutes(CallQueue $queue): void
    {
        if ($queue->extension !== null) {
            $key = 'Q:'.$queue->extension;
            abort_if(\App\Models\BusinessHours::forTenant($queue->tenant_id)->where('enabled', true)
                ->where(fn ($query) => $query->where('open_destination', $key)->orWhere('closed_destination', $key))
                ->exists(), 409, __('business_hours.schedule_referenced'));
        }
    }

    public function destroy(Request $request, CallQueue $queue): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $this->tenantId($request, $queue);
        DB::transaction(function () use ($queue) {
            $queue = CallQueue::forTenant($queue->tenant_id)->lockForUpdate()->findOrFail($queue->id);
            $this->protectRoutes($queue);
            abort_if($this->pending($queue)->exists(), 409, 'Pending callbacks');
            $this->callbackKey($queue, false);
            $this->provisioning->deprovision($queue);
            $queue->delete();
        });

        if ($request->expectsJson()) {
            return response()->json(['id' => $queue->id]);
        }

        return redirect()->route('pbx.queues.index')
                         ->with('success', __('messages.queue_deleted'));
    }

    public function setAgentAvailability(Request $request, CallQueue $queue, CallAgent $agent): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $tenantId = $this->tenantId($request, $queue);
        abort_unless($agent->tenant_id === $tenantId, 404);
        $input = $request->validate([
            'available' => ['required', 'boolean'],
            'state' => ['sometimes', Rule::in(['available', 'break', 'busy', 'paused', 'logged_out'])],
        ]);
        $available = (bool) $input['available'];
        $state = $input['state'] ?? ($available ? 'available' : 'logged_out');
        abort_if(($state === 'available') !== $available, 422);
        DB::transaction(function () use ($queue, $agent, $available, $state) {
            $current = CallQueue::forTenant($queue->tenant_id)->lockForUpdate()->findOrFail($queue->id);
            abort_unless($current->enabled && $current->usesManagedAgents(), 409);
            $member = $current->agents()->where('call_agents.tenant_id', $current->tenant_id)
                ->wherePivot('tenant_id', $current->tenant_id)->findOrFail($agent->id);
            if ($available) {
                abort_unless($member->enabled && $member->status === 'available'
                    && $member->skill_level >= ($current->minimum_agent_skill ?? 1)
                    && Extension::forTenant($current->tenant_id)->whereKey($member->extension_id)->where('enabled', true)->exists(), 409);
            }
            $current->agents()->updateExistingPivot($member->id, ['status' => $state]);
            $this->provisioning->provision($current);
        });

        return $request->expectsJson() ? response()->json(['available' => $available]) : back();
    }

    private function syncAgentAssignments(CallQueue $queue, ?array $agentIds, array $tiers): void
    {
        $agents = $queue->agents()->where('call_agents.tenant_id', $queue->tenant_id)
            ->wherePivot('tenant_id', $queue->tenant_id);
        $assigned = $agents->pluck('call_agents.id')->all();
        // Omitting agent_ids edits existing tiers. An explicit empty list removes all members.
        $agentIds = $agentIds === null ? $assigned : array_map(strtolower(...), $agentIds);
        $removed = array_diff($assigned, $agentIds);
        if ($removed !== []) {
            $agents->detach($removed);
        }
        $added = array_diff($agentIds, $assigned);
        if ($added !== []) {
            $agents->attach($added, ['tenant_id' => $queue->tenant_id]);
        }
        if ($queue->strategy === 'managed-priority') {
            $levels = array_change_key_case($tiers, CASE_LOWER);
            if (count($levels) !== count($tiers)) {
                throw ValidationException::withMessages(['tiers' => __('validation.distinct', ['attribute' => 'tiers'])]);
            }
            foreach (array_intersect_key($levels, array_flip($agentIds)) as $agent => $level) {
                $queue->agents()->wherePivot('tenant_id', $queue->tenant_id)
                    ->updateExistingPivot($agent, ['priority' => (int) $level]);
            }
        }
    }

    private function tenantId(Request $request, ?CallQueue $queue = null): string
    {
        $tenantId = TenantContext::id($request, 'Queue configuration requires a tenant context.');
        abort_if($queue !== null && $queue->tenant_id !== $tenantId, 404);

        return $tenantId;
    }

    private function validateQueue(Request $request, string $tenantId, ?CallQueue $queue = null): array
    {
        if (is_array($request->input('agent_ids'))) {
            $request->merge(['agent_ids' => array_map(fn ($id) => is_string($id) ? strtolower($id) : $id, $request->input('agent_ids'))]);
        }
        $uniqueInTenant = function (string $column) use ($tenantId, $queue) {
            $rule = Rule::unique('call_queues', $column)->where('tenant_id', $tenantId);

            return $queue ? $rule->ignore($queue) : $rule;
        };

        return $request->validate([
            'name' => ['required', 'string', 'max:255', $uniqueInTenant('name')],
            'extension' => ['nullable', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $uniqueInTenant('extension')],
            'strategy' => ['required', 'string', 'max:32', Rule::in([
                'ring-all', 'round-robin', 'least-calls', 'random', 'sequential', ...array_keys(CallQueue::MANAGED),
                ...($queue ? [$queue->strategy] : []),
            ])],
            'no_agent_seconds' => ['integer', 'between:0,3600'],
            'record_notice' => ['nullable', 'uuid', Rule::in([\App\Models\Tenant::findOrFail($tenantId)->settings['recording_consent']['extension_id'] ?? null])],
            'sla_seconds' => ['integer', 'between:1,3600'],
            'estimate_seconds' => ['integer', 'between:0,3600'],
            'estimate_prompt' => ['nullable', 'uuid', Rule::exists('pbx_announcements', 'id')->where('tenant_id', $tenantId)->where('enabled', true)],
            'overflow_type' => ['in:extension,voicemail,queue,ivr'],
            'overflow_id' => ['bail', 'required_if:overflow_type,queue,ivr', 'nullable', 'uuid', Rule::notIn([$queue?->id]),
                Rule::exists($request->input('overflow_type') === 'ivr' ? 'ivr_menus' : 'call_queues', 'id')
                    ->where('tenant_id', $tenantId)->where('enabled', true)],
            'max_waiters' => ['integer', 'between:0,1000'],
            'callback_key' => ['sometimes', 'boolean'],
            'welcome_sound' => ['nullable', 'uuid', Rule::exists('pbx_announcements', 'id')->where('tenant_id', $tenantId)->where('enabled', true)],
            'announcement_sound' => ['nullable', 'uuid', Rule::exists('pbx_announcements', 'id')->where('tenant_id', $tenantId)->where('enabled', true)],
            'position_sound' => ['nullable', 'uuid', Rule::exists('pbx_announcements', 'id')->where('tenant_id', $tenantId)->where('enabled', true)],
            'timeout' => ['integer', 'between:30,3600'],
            'wrap_up_seconds' => ['sometimes', 'integer', 'between:0,3600'],
            'minimum_agent_skill' => ['sometimes', 'integer', 'between:1,10'],
            'overflow_extension' => [
                'bail', 'required_if:overflow_type,voicemail', 'nullable', 'string', 'regex:'.FusionPbxConfigService::EXTENSION_NUMBER_PATTERN,
                Rule::exists('extensions', 'number')->where('tenant_id', $tenantId)->where('enabled', true)->withoutTrashed()
                    ->when($request->input('overflow_type') === 'voicemail', fn ($rule) => $rule->where('voicemail_enabled', true)),
            ],
            'moh_sound' => ['nullable', 'string', 'regex:'.QueueProvisioningService::MOH_PATTERN],
            'enabled' => ['boolean'],
            'tiers' => ['sometimes', 'array', 'max:100'],
            'tiers.*' => ['required', 'integer', 'between:1,10'],
            'agent_ids' => ['sometimes', 'array', 'list', 'max:100'],
            'agent_ids.*' => ['required', 'uuid', 'distinct:ignore_case',
                Rule::exists('call_agents', 'id')->where('tenant_id', $tenantId)],
        ]);
    }
}
