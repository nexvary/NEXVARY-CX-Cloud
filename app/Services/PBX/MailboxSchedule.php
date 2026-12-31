<?php

namespace App\Services\PBX;

use App\Models\BusinessHours;
use App\Models\Extension;
use App\Models\PbxAnnouncement;
use App\Models\Tenant;
use DOMDocument;
use DOMElement;

final class MailboxSchedule
{
    public function __construct(private BusinessHoursDialplan $hours, private AnnouncementMedia $media) {}

    // Compile a snapshot at policy application. A schedule edit requires explicit republication.
    public function render(string $xml, Tenant $tenant, Extension $box): string
    {
        $policy = $box->vm_schedule;
        abort_unless($box->tenant_id === $tenant->id && $box->vm_prompt_id, 422);
        $hours = BusinessHours::forTenant($tenant->id)->where('enabled', true)->findOrFail($policy['hours']);
        abort_unless(in_array($hours->timezone, timezone_identifiers_list(), true), 422);
        $paths = [];
        foreach (['closed', 'holiday'] as $key) {
            $prompt = PbxAnnouncement::forTenant($tenant->id)->where('enabled', true)->findOrFail($policy[$key]);
            $paths[$key] = $this->media->playback($prompt);
        }
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        $base = $doc->getElementsByTagName('extension')->item(0);
        $include = $base->parentNode;
        $include->removeChild($base);
        $name = $base->getAttribute('name');
        $setup = $base->cloneNode(true);
        $setup->setAttribute('name', $name.'-timezone');
        $setup->setAttribute('continue', 'true');
        $condition = $setup->lastElementChild;
        while ($condition->firstChild) {
            $condition->removeChild($condition->firstChild);
        }
        foreach (['nx_vm_zone=${timezone}', 'nx_vm_offset=${tod_tz_offset}', 'timezone='.$hours->timezone, 'tod_tz_offset='] as $value) {
            $this->set($condition, $value, true);
        }
        $include->appendChild($setup);
        foreach ($this->hours->windows($hours) as $branch => [$open, $window]) {
            $copy = $base->cloneNode(true);
            $copy->setAttribute('name', $name.'-'.$branch);
            $match = $doc->createElement('condition');
            foreach ($window as $attr => $value) {
                $match->setAttribute($attr, $value);
            }
            $this->set($match, 'timezone=${nx_vm_zone}', false);
            $this->set($match, 'tod_tz_offset=${nx_vm_offset}', false);
            $guard = $copy->lastElementChild;
            $guard->setAttribute('break', 'on-false');
            while ($action = $guard->firstChild) {
                if (! $open && $action->getAttribute('application') === 'playback') {
                    $action->setAttribute('data', $paths[$branch === 'closed' ? 'closed' : 'holiday']);
                }
                $match->appendChild($action);
            }
            $copy->appendChild($match);
            $include->appendChild($copy);
        }

        return $doc->saveXML($include);
    }

    private function set(DOMElement $condition, string $value, bool $inline): void
    {
        $action = $condition->ownerDocument->createElement('action');
        $action->setAttribute('application', 'set');
        $action->setAttribute('data', $value);
        if ($inline) {
            $action->setAttribute('inline', 'true');
        }
        $condition->appendChild($action);
    }
}
