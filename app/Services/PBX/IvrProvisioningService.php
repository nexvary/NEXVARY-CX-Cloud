<?php

namespace App\Services\PBX;

use App\Models\CallQueue;
use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\IvrEntry;
use App\Models\RingGroup;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Publishes a native FreeSWITCH menu and its tenant dialplan entry.
 */
class IvrProvisioningService
{
    public const PROMPT_PATTERN = '~\A(?:[A-Za-z0-9][A-Za-z0-9_-]*/)*[A-Za-z0-9][A-Za-z0-9_.-]*\.wav\z~';

    public function __construct(
        private FusionPbxConfigService $config,
        private FreeSwitchService $fs,
        private RingGroupProvisioningService $ringGroups,
    ) {}

    public function provision(IvrMenu $menu): void
    {
        PbxMode::requireLocalManagement();
        $domain = Tenant::findOrFail($menu->tenant_id)->sipDomain();

        if (!$menu->enabled) {
            $this->deprovision($menu);

            return;
        }

        $routes = $menu->entries()->orderBy('digit')->get();
        $this->publishRingGroupDestinations($routes, $menu->tenant_id);

        $entries = $routes
            ->map(fn (IvrEntry $entry) => $this->compileEntry($entry, $menu->tenant_id, $domain))
            ->filter()
            ->values();

        $this->config->reconcileIvrDialplan($domain, $menu->id, [
            'greeting_file' => preg_match(self::PROMPT_PATTERN, (string) $menu->greeting_file) ? $menu->greeting_file : 'ivr/ivr-enter_ext.wav',
            'prompt_locale' => $menu->prompt_locale ?? 'en',
            'invalid_file' => preg_match(self::PROMPT_PATTERN, (string) $menu->invalid_file) ? $menu->invalid_file : null,
            'exit_file' => preg_match(self::PROMPT_PATTERN, (string) $menu->exit_file) ? $menu->exit_file : null,
            'timeout' => $menu->timeout === null ? (int) $menu->timeout_ms : $menu->timeout * 1000,
            'max_retries' => $menu->max_failures ?? (int) $menu->max_retries,
            'digit_length' => $entries->max(fn (array $entry) => strlen($entry['digit'])) ?? 1,
            'entries' => $entries->all(),
        ], $this->fs->reloadDialplan(...));
    }

    private function publishRingGroupDestinations(Collection $routes, string $tenantId): void
    {
        $ids = $routes->where('action', 'ring_group')->pluck('param')
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($tenantId, $ids) {
            $groups = RingGroup::forTenant($tenantId)->whereKey($ids->all())
                ->where('enabled', true)->orderBy('id')->lockForUpdate()->get();
            foreach ($groups as $group) {
                // Existing dialplans may only match the group's extension.
                $this->ringGroups->provision($group);
            }
        });
    }

    public function deprovision(IvrMenu $menu): void
    {
        PbxMode::requireLocalManagement();
        $domain = Tenant::findOrFail($menu->tenant_id)->sipDomain();
        $this->config->reconcileIvrDialplan($domain, $menu->id, null, $this->fs->reloadDialplan(...));
    }

    private function compileEntry(IvrEntry $entry, string $tenantId, string $domain): ?array
    {
        if (!preg_match('/\A[0-9]{1,2}\z/', $entry->digit)) {
            return null;
        }

        $param = match ($entry->action) {
            'hangup' => 'hangup NORMAL_CLEARING',
            'transfer' => preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, (string) $entry->param)
                && Extension::forTenant($tenantId)->where('number', $entry->param)->where('enabled', true)->exists()
                ? "transfer {$entry->param} XML {$domain}"
                : null,
            'ivr', 'ring_group', 'queue' => $this->transferToNamedDestination($entry, $tenantId, $domain),
            default => null,
        };

        return $param === null ? null : ['digit' => $entry->digit, 'action' => 'menu-exec-app', 'param' => $param];
    }

    private function transferToNamedDestination(IvrEntry $entry, string $tenantId, string $domain): ?string
    {
        if (!Str::isUuid((string) $entry->param)) {
            return null;
        }

        $model = match ($entry->action) {
            'ivr' => IvrMenu::class,
            'ring_group' => RingGroup::class,
            'queue' => CallQueue::class,
        };
        $id = $model::forTenant($tenantId)->whereKey($entry->param)->where('enabled', true)->value('id');

        return $id === null ? null : "transfer {$id} XML {$domain}";
    }
}
