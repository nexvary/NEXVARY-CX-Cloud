<?php

namespace App\Services\PBX;

use App\Models\CallBlacklist;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BlacklistService
{
    public function __construct(
        private FusionPbxConfigService $config,
        private FreeSwitchService $fs,
    ) {}

    public function list(string $tenantId): Collection
    {
        return CallBlacklist::forTenant($tenantId)->orderBy('pattern')->get();
    }

    public function create(array $data): CallBlacklist
    {
        PbxMode::requireLocalManagement();
        return DB::transaction(function () use ($data) {
            $entry = CallBlacklist::create($data)->refresh();
            if ($entry->enabled) {
                $this->publish($entry, $this->renderXml($entry));
            }
            return $entry;
        });
    }

    public function update(CallBlacklist $entry, array $data): CallBlacklist
    {
        PbxMode::requireLocalManagement();
        return DB::transaction(function () use ($entry, $data) {
            $entry = CallBlacklist::forTenant($entry->tenant_id)->lockForUpdate()->findOrFail($entry->id);
            $entry->update($data);
            $this->publish($entry, $entry->enabled ? $this->renderXml($entry) : null);
            return $entry;
        });
    }

    public function delete(CallBlacklist $entry): void
    {
        PbxMode::requireLocalManagement();
        DB::transaction(function () use ($entry) {
            $entry = CallBlacklist::forTenant($entry->tenant_id)->lockForUpdate()->findOrFail($entry->id);
            $this->publish($entry, null);
            $entry->delete();
        });
    }

    private function publish(CallBlacklist $entry, ?string $xml): void
    {
        $domain = Tenant::findOrFail($entry->tenant_id)->sipDomain();
        $this->config->reconcileBlacklistDialplan($domain, $entry->id, $xml, $this->fs->reloadDialplan(...));
    }

    private function renderXml(CallBlacklist $entry): string
    {
        $pattern = match ($entry->pattern_type) {
            'prefix' => '\\A'.preg_quote($entry->pattern),
            'regex' => '(*LIMIT_MATCH=100000)'.$entry->pattern,
            default => '\\A'.preg_quote($entry->pattern).'\\z',
        };
        if (preg_match('/[\\x00-\\x1f\\x7f]/', $pattern) || str_contains($pattern, '${')
            || @preg_match(chr(1).$pattern.chr(1), '') === false) {
            throw ValidationException::withMessages(['pattern' => 'The blacklist pattern is invalid.']);
        }

        $fields = match ($entry->direction) {
            'inbound' => ['caller_id_number'],
            'outbound' => ['destination_number'],
            'both' => ['caller_id_number', 'destination_number'],
        };

        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        foreach ($fields as $field) {
            $extension = $include->appendChild($document->createElement('extension'));
            $extension->setAttribute('name', "nexvary-blacklist-{$entry->id}-{$field}");
            $condition = $extension->appendChild($document->createElement('condition'));
            $condition->setAttribute('field', $field);
            $condition->setAttribute('expression', $pattern);
            $action = $condition->appendChild($document->createElement('action'));
            $action->setAttribute('application', 'hangup');
            $action->setAttribute('data', 'CALL_REJECTED');
        }

        return $document->saveXML();
    }
}
