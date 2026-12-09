<?php

namespace App\Services\PBX\Flow;

use App\Models\PbxFlow;
use App\Models\PbxFlowPublication;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\PbxMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class FlowPublisher
{
    public function __construct(
        private readonly FlowCompiler $compiler,
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $switch,
    ) {}

    public function publish(string $tenantId, User $actor, string $id, int $version, string $operation, bool $rollback): PbxFlowPublication
    {
        PbxMode::requireLocalManagement();
        abort_unless($actor->hasAnyRole(['admin', 'superadmin'])
            && ($actor->tenant_id === $tenantId || $actor->isPlatformAdministrator()), 403);
        abort_unless(Str::isUuid($operation), 422);
        $flow = PbxFlow::forTenant($tenantId)->findOrFail($id);
        $domain = Tenant::where('status', 'active')->findOrFail($tenantId)->sipDomain();

        return $this->config->withFlowPublicationLock($domain, $id, function () use ($flow, $actor, $version, $operation, $rollback, $domain) {
            $step = $this->prepare($flow, $actor, $version, $operation, $rollback, $domain);
            if ($step->state === 'pending') {
                $this->apply($flow, $domain, $step);
            }
            abort_unless($step->state === 'applied', 503, __('pbx_flow.publication_failed'));

            return $step;
        });
    }

    public function recover(PbxFlow $flow): void
    {
        PbxMode::requireLocalManagement();
        $domain = Tenant::where('status', 'active')->findOrFail($flow->tenant_id)->sipDomain();
        $this->config->withFlowPublicationLock($domain, $flow->id, function () use ($flow, $domain): void {
            $pending = $flow->publications()->where('state', 'pending')->first();
            if ($pending !== null) {
                $this->apply($flow, $domain, $pending);
            }
        });
    }

    private function prepare(PbxFlow $flow, User $actor, int $version, string $operation, bool $rollback, string $domain): PbxFlowPublication
    {
        return DB::transaction(function () use ($flow, $actor, $version, $operation, $rollback, $domain): PbxFlowPublication {
            $current = PbxFlow::forTenant($flow->tenant_id)->lockForUpdate()->findOrFail($flow->id);
            $kind = $rollback ? 'rollback' : 'publish';
            $existing = PbxFlowPublication::find($operation);
            if ($existing !== null) {
                abort_unless($existing->pbx_flow_id === $flow->id && $existing->version === $version
                    && $existing->kind === $kind && $existing->actor_id === $actor->id, 409, __('pbx_flow.operation_conflict'));

                return $existing;
            }
            abort_if($current->publications()->where('state', 'pending')->exists(), 409, __('pbx_flow.operation_pending'));
            $previous = $current->applied_publication_id === null ? null : $current->publications()->where('state', 'applied')
                ->whereKey($current->applied_publication_id)->firstOrFail();
            abort_if($previous !== null && $previous->domain !== $domain, 409, __('pbx_flow.operation_pending'));
            if ($rollback) {
                abort_unless($current->publications()->where('state', 'applied')->where('version', $version)->exists(), 404);
            } else {
                abort_unless($current->draft_version === $version, 409, __('pbx_flow.stale'));
            }
            $revision = $current->revisions()->where('version', $version)->firstOrFail();
            $result = $this->compiler->compile($flow->tenant_id, $domain, $flow->id, $version, $operation, $revision->graph);
            foreach ($result['timezones'] as $timezone) {
                abort_unless($this->switch->supportsTimezone($timezone) === true, 503, __('business_hours.timezone_unavailable'));
            }

            return $current->publications()->create(['id' => $operation, 'version' => $version, 'domain' => $domain, 'kind' => $kind, 'state' => 'pending',
                'previous_id' => $previous?->id, 'actor_id' => $actor->id, 'compiled_xml' => $result['xml']]);
        });
    }

    private function apply(PbxFlow $flow, string $domain, PbxFlowPublication $step): void
    {
        abort_unless($step->domain === $domain, 409, __('pbx_flow.operation_pending'));
        try {
            if (!$this->switch->flowDialplanMatches($domain, $flow->id, $step->version, $step->id)) {
                $this->config->reconcileFlow($domain, $flow->id, $step->compiled_xml, $this->switch->reloadDialplan(...));
                abort_unless($this->switch->flowDialplanMatches($domain, $flow->id, $step->version, $step->id),
                    503, __('pbx_flow.publication_failed'));
            }
        } catch (Throwable $failure) {
            $previous = $step->previous_id === null ? null : $flow->publications()->whereKey($step->previous_id)->firstOrFail();
            try {
                $this->config->reconcileFlow($domain, $flow->id, $previous?->compiled_xml, $this->switch->reloadDialplan(...));
                abort_unless($this->switch->flowDialplanMatches($domain, $flow->id, $previous?->version, $previous?->id),
                    503, __('pbx_flow.operation_pending'));
            } catch (Throwable $recoveryFailure) {
                report($recoveryFailure);
                throw new HttpException(503, __('pbx_flow.operation_pending'), $failure);
            }
            $step->update(['state' => 'failed']);
            throw new HttpException(503, __('pbx_flow.publication_failed'), $failure);
        }

        DB::transaction(function () use ($flow, $step): void {
            PbxFlow::forTenant($flow->tenant_id)->whereKey($flow->id)->update([
                'applied_version' => $step->version, 'applied_publication_id' => $step->id,
            ]);
            $step->update(['state' => 'applied']);
        });
    }
}
