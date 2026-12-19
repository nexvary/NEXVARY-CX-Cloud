<?php
namespace App\Services\PBX;

use App\Models\DialplanRule;
use Illuminate\Support\Facades\DB;

/**
 * Renders DialplanRule records to FreeSWITCH dialplan XML.
 * Written to: dialplan/{domain}/nexvary-rule-{id}.xml
 */
class DialplanRuleService
{
    private readonly FusionPbxConfigService $config;

    public function __construct(
        string $confDir,
        private readonly FreeSwitchService $fs,
    ) {
        $this->config = new FusionPbxConfigService($confDir);
    }

    public static function make(): static
    {
        return new static(
            confDir: config('nexvary.freeswitch.conf_dir', '/etc/freeswitch'),
            fs: FreeSwitchService::make(),
        );
    }

    public function create(array $data, string $domain): DialplanRule
    {
        return DB::transaction(function () use ($data, $domain) {
            $rule = DialplanRule::create($data)->refresh();
            $this->write($rule, $domain);

            return $rule;
        });
    }

    public function update(DialplanRule $rule, array $data, string $domain): DialplanRule
    {
        return DB::transaction(function () use ($rule, $data, $domain) {
            $rule = DialplanRule::forTenant($rule->tenant_id)->lockForUpdate()->findOrFail($rule->id);
            $rule->update($data);
            $this->write($rule->refresh(), $domain);

            return $rule;
        });
    }

    public function delete(DialplanRule $rule, string $domain): void
    {
        DB::transaction(function () use ($rule, $domain) {
            $rule = DialplanRule::forTenant($rule->tenant_id)->lockForUpdate()->findOrFail($rule->id);
            $rule->delete();
            $this->deleteFile($rule, $domain);
        });
    }

    public function write(DialplanRule $rule, string $domain): void
    {
        $xml = $rule->enabled ? $this->render($rule, $domain) : null;
        $this->config->reconcileDialplanRule($domain, $rule->id, $xml, $this->fs->reloadDialplan(...));
    }

    public function deleteFile(DialplanRule $rule, string $domain): void
    {
        $this->config->reconcileDialplanRule($domain, $rule->id, null, $this->fs->reloadDialplan(...));
    }

    public function render(DialplanRule $rule, string $domain): string
    {
        $id       = $rule->id;
        $continue = $rule->continue ? 'true' : 'false';
        $ts       = now()->toDateTimeString();
        $conds    = $this->buildConditions($rule);
        return implode("\n", [
            '<?xml version="1.0" encoding="UTF-8" standalone="no"?>',
            "<!-- NEXVARY CX Cloud Dialplan Rule {$id} | Generated: {$ts} -->",
            '<include>',
            "  <extension name=\"nexvary-rule-{$id}\" continue=\"{$continue}\">",
            $conds,
            '  </extension>',
            '</include>',
        ]);
    }

    private function buildConditions(DialplanRule $rule): string
    {
        $out = '';
        foreach ($rule->conditions as $cond) {
            $field = $this->escapeXmlAttribute($cond['field'] ?? 'destination_number');
            $expr  = $this->escapeXmlAttribute($cond['expression'] ?? '.*');
            $brk   = $this->escapeXmlAttribute($cond['break'] ?? 'on-false');
            $out  .= "    <condition field=\"{$field}\" expression=\"{$expr}\" break=\"{$brk}\">\n";
            $out  .= $this->buildActions($rule->actions ?? []);
            $out  .= "    </condition>\n";
        }
        return rtrim($out);
    }

    private function buildActions(array $actions): string
    {
        $out = '';
        foreach ($actions as $action) {
            $app  = $this->escapeXmlAttribute($action['application'] ?? '');
            $data = $this->escapeXmlAttribute($action['data'] ?? '');
            $tag  = !empty($action['anti_action']) ? 'anti-action' : 'action';
            $out .= "      <{$tag} application=\"{$app}\" data=\"{$data}\"/>\n";
        }
        return $out;
    }

    private function escapeXmlAttribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }
}
