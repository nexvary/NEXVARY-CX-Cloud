<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\IvrMenu;
use App\Models\RingGroup;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Publishes a tenant dialplan entry for member ringing and an optional fallback.
 */
class RingGroupProvisioningService
{
    public function __construct(
        private FusionPbxConfigService $config,
        private FreeSwitchService $fs,
    ) {}

    public function provision(RingGroup $group): void
    {
        PbxMode::requireLocalManagement();
        $domain = Tenant::findOrFail($group->tenant_id)->sipDomain();
        $this->config->reconcileRingGroupDialplan(
            $domain,
            $group->id,
            $group->enabled ? $this->renderXml($group, $domain) : null,
            $this->fs->reloadDialplan(...),
        );
    }

    public function deprovision(RingGroup $group): void
    {
        PbxMode::requireLocalManagement();
        $domain = Tenant::findOrFail($group->tenant_id)->sipDomain();
        $this->config->reconcileRingGroupDialplan($domain, $group->id, null, $this->fs->reloadDialplan(...));
    }

    private function renderXml(RingGroup $group, string $domain): string
    {
        abort_unless(preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $group->extension), 422, 'Invalid ring group extension.');

        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        $extension = $include->appendChild($document->createElement('extension'));
        $extension->setAttribute('name', "nexvary-rg-{$group->id}");

        $scope = $extension->appendChild($document->createElement('condition'));
        $scope->setAttribute('field', '${domain_name}');
        $scope->setAttribute('expression', '^'.preg_quote($domain, '~').'$');
        $scope->setAttribute('break', 'on-false');

        $condition = $extension->appendChild($document->createElement('condition'));
        $condition->setAttribute('field', 'destination_number');
        $condition->setAttribute('expression', '^(?:'.preg_quote($group->extension, '~').'|'.preg_quote($group->id, '~').')$');

        $this->appendAction($document, $condition, 'set', "ring_group_id={$group->id}");
        $members = $group->members()->pluck('number')
            ->filter(fn (string $number) => preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $number));
        $pickupMembers = $group->pickup_enabled
            ? Extension::forTenant($group->tenant_id)->where('enabled', true)->whereNull('deleted_at')
                ->whereIn('number', $members)->pluck('number')
            : collect();

        if ($members->isNotEmpty()) {
            $timeout = max(1, (int) $group->timeout);
            $targets = $members->map(fn (string $number) => "[leg_timeout={$timeout}]user/{$number}@{$domain}");
            $pickup = $pickupMembers->isEmpty() ? null : "[leg_timeout={$timeout}]pickup/nexvary-{$group->id}@{$domain}";
            if ($group->strategy === 'simultaneous') {
                $bridge = $pickup ? $targets->push($pickup)->implode(',') : $targets->implode(',');
            } else {
                $bridge = $targets->map(fn (string $target) => $pickup ? "{$target},{$pickup}" : $target)->implode('|');
            }
            foreach ([
                'hangup_after_bridge=true',
                'continue_on_fail=true',
                'originate_continue_on_timeout=true',
            ] as $setting) {
                $this->appendAction($document, $condition, 'set', $setting);
            }
            $this->appendAction($document, $condition, 'bridge', $bridge);
        }

        $destination = $this->fallback($group);
        if ($destination !== null && $group->destination_type === 'voicemail') {
            foreach (VoicemailMailbox::PROMPT_SETTINGS as $setting) {
                $this->appendAction($document, $condition, 'set', $setting);
            }
            $this->appendAction($document, $condition, 'answer', '');
            $this->appendAction($document, $condition, 'voicemail', "default {$domain} {$destination}");
        } elseif ($destination !== null) {
            $this->appendAction($document, $condition, 'transfer', "{$destination} XML {$domain}");
        } else {
            $this->appendAction($document, $condition, 'hangup', 'NO_USER_RESPONSE');
        }

        if ($pickupMembers->isNotEmpty()) {
            $this->appendPickupRoute($document, $include, $group, $domain, $pickupMembers->all());
        }

        return $document->saveXML();
    }

    private function appendPickupRoute(\DOMDocument $document, \DOMElement $include, RingGroup $group, string $domain, array $members): void
    {
        $extension = $include->appendChild($document->createElement('extension'));
        $extension->setAttribute('name', "nexvary-pickup-{$group->id}");

        $pattern = implode('|', array_map(fn (string $number) => preg_quote($number, '~'), $members));
        foreach ([
            'destination_number' => '^\*2'.preg_quote($group->extension, '~').'$',
            '${sip_auth_realm}' => '^'.preg_quote($domain, '~').'$',
            '${sip_auth_username}' => '^(?:'.$pattern.')$',
        ] as $field => $expression) {
            $condition = $extension->appendChild($document->createElement('condition'));
            $condition->setAttribute('field', $field);
            $condition->setAttribute('expression', $expression);
            $condition->setAttribute('break', 'on-false');
        }

        $this->appendAction($document, $condition, 'pickup', "nexvary-{$group->id}@{$domain}");
        $this->appendAction($document, $condition, 'hangup', 'NO_USER_RESPONSE');
    }

    private function fallback(RingGroup $group): ?string
    {
        $destination = $group->destination;
        if ($destination === null || $destination === $group->extension) {
            return null;
        }

        if ($group->destination_type === 'ivr') {
            return Str::isUuid($destination)
                && IvrMenu::forTenant($group->tenant_id)->whereKey($destination)->where('enabled', true)->exists()
                ? $destination : null;
        }

        if (!in_array($group->destination_type, [null, 'extension', 'voicemail'], true)
            || !preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $destination)) {
            return null;
        }

        $target = Extension::forTenant($group->tenant_id)->whereNull('deleted_at')->where('number', $destination)->where('enabled', true);
        if ($group->destination_type === 'voicemail') {
            $target->where('voicemail_enabled', true);
        }

        return $target->exists() ? $destination : null;
    }

    private function appendAction(\DOMDocument $document, \DOMElement $condition, string $application, string $data): void
    {
        $action = $condition->appendChild($document->createElement('action'));
        $action->setAttribute('application', $application);
        $action->setAttribute('data', $data);
    }
}
