<?php

namespace App\Http\Controllers\PBX;

use App\Http\Controllers\Controller;
use App\Models\Extension;
use App\Models\PbxFlow;
use App\Services\PBX\Flow\FlowDrafts;
use App\Services\PBX\Flow\FlowGraph;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FlowController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->json(PbxFlow::forTenant($this->tenant($request))->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'draft_version', 'updated_at']));
    }

    public function store(Request $request, FlowDrafts $drafts): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:128']]);
        $flow = $drafts->create($this->tenant($request), $request->user(), $data['name']);

        return $this->json($this->describe($flow), 201);
    }

    public function show(Request $request, string $flow): JsonResponse
    {
        return $this->json($this->describe($this->find($request, $flow)));
    }

    public function update(Request $request, string $flow, FlowDrafts $drafts): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'version' => ['required', 'integer', 'between:1,2147483646'],
            'graph' => ['required', 'array'],
        ]);
        $result = $drafts->save($this->tenant($request), $request->user(), $flow, $data['version'], $data['name'], $data['graph']);

        return $this->json($this->describe($result));
    }

    public function preview(Request $request, string $flow, FlowGraph $graph): JsonResponse
    {
        $draft = $this->find($request, $flow);
        $data = $request->validate(['arrival' => ['nullable', 'string', 'date',
            'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-][0-9]{2}:[0-9]{2})\z/D']]);
        $arrival = isset($data['arrival']) ? CarbonImmutable::parse($data['arrival']) : CarbonImmutable::now('UTC');

        return $this->json($graph->simulate($draft->tenant_id, $draft->draft, $arrival));
    }

    public function checkpoint(Request $request, string $flow, FlowDrafts $drafts): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'between:1,2147483647']]);
        $revision = $drafts->checkpoint($this->tenant($request), $request->user(), $flow, $data['version']);

        return $this->json($revision->only('version', 'name', 'graph', 'created_at'));
    }

    public function revisions(Request $request, string $flow): JsonResponse
    {
        $draft = $this->find($request, $flow);

        return $this->json($draft->revisions()->orderByDesc('version')->paginate(25, ['version', 'name', 'created_at']));
    }

    public function revision(Request $request, string $flow, int $version): JsonResponse
    {
        abort_if($version > 2147483647, 404);
        $revision = $this->find($request, $flow)->revisions()->where('version', $version)->firstOrFail();

        return $this->json($revision->only('version', 'name', 'graph', 'created_at'));
    }

    public function resources(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys(FlowGraph::DESTINATIONS))],
            'search' => ['nullable', 'string', 'max:80'],
        ]);
        $model = FlowGraph::DESTINATIONS[$data['type']];
        $label = $model === Extension::class ? 'number' : 'name';
        $options = $model::forTenant($this->tenant($request))->where('enabled', true)
            ->when(isset($data['search']), fn ($query) => $query->whereLike($label, '%'.$data['search'].'%'))
            ->orderBy($label)->orderBy('id')->paginate(50, ['id', "$label as label"]);

        return $this->json($options);
    }

    private function tenant(Request $request): string
    {
        return TenantContext::id($request, __('pbx_flow.tenant'));
    }

    private function find(Request $request, string $id): PbxFlow
    {
        return PbxFlow::forTenant($this->tenant($request))->findOrFail($id);
    }

    private function describe(PbxFlow $flow): array
    {
        return $flow->only('id', 'name', 'draft', 'draft_version', 'updated_at');
    }

    private function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
