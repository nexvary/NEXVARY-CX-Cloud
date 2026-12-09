<?php

namespace App\Services\PBX;

use App\Models\NumberTranslation;
use App\Models\Tenant;
use Closure;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;

class NumberTranslationService
{
    public const REPLACEMENT_PATTERN = '/\A(?:[+0-9]|\$[0-9])+\z/';
    public const PREFIX_PATTERN = '/\A\+?[0-9]*\z/';
    public const CALLER_ID_PATTERN = '/\A[0-9A-Za-z+_.-]+\z/';

    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $switch,
    ) {}

    public function create(array $data, string $domain): NumberTranslation
    {
        return $this->change($data['tenant_id'], $domain, function () use ($data) {
            $data['replace'] ??= '$0';
            return NumberTranslation::create($data)->refresh();
        });
    }

    public function update(NumberTranslation $rule, array $data, string $domain): NumberTranslation
    {
        return $this->change($rule->tenant_id, $domain, function () use ($rule, $data) {
            $current = NumberTranslation::forTenant($rule->tenant_id)->findOrFail($rule->id);
            if (array_key_exists('replace', $data) && $data['replace'] === null) {
                $data['replace'] = '$0';
            }
            $current->update($data);

            return $current;
        });
    }

    public function delete(NumberTranslation $rule, string $domain): void
    {
        $this->change($rule->tenant_id, $domain, function () use ($rule) {
            $current = NumberTranslation::forTenant($rule->tenant_id)->findOrFail($rule->id);
            $current->delete();

            return $current;
        });
    }

    public static function dialPattern(string $pattern): ?string
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $pattern) || str_contains($pattern, '~')
            || str_contains($pattern, '${') || str_contains($pattern, '(*')) {
            return null;
        }

        $bounded = '(*LIMIT_MATCH=10000)(*LIMIT_RECURSION=500)\A(?=\+?[0-9]{1,32}\z)(?:'.$pattern.')\z';

        return @preg_match('~'.$bounded.'~', '') === false ? null : $bounded;
    }

    private function change(string $tenantId, string $domain, Closure $mutation): NumberTranslation
    {
        return DB::transaction(function () use ($tenantId, $domain, $mutation) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            abort_unless($tenant->sipDomain() === $domain, 403);
            $rule = $mutation();
            $rules = NumberTranslation::forTenant($tenantId)->orderBy('priority')->orderBy('id')->get();
            $document = new DOMDocument('1.0', 'UTF-8');
            $document->formatOutput = true;
            $include = $document->appendChild($document->createElement('include'));
            $enabled = $rules->where('enabled', true);
            if ($enabled->contains(fn (NumberTranslation $rule) => $rule->direction !== 'outbound')) {
                $this->appendLegacyInboundNumber($include, $domain);
            }
            foreach ($enabled as $active) {
                $pattern = self::dialPattern($active->pattern);
                abort_if($pattern === null || !preg_match(self::REPLACEMENT_PATTERN, $active->replace)
                    || !preg_match(self::PREFIX_PATTERN, $active->strip_prefix ?? '')
                    || !preg_match(self::PREFIX_PATTERN, $active->add_prefix ?? '')
                    || ($active->caller_id_override && !preg_match(self::CALLER_ID_PATTERN, $active->caller_id_override)),
                    422, 'A saved number translation has invalid settings. Correct or disable it before applying the dialplan.');
                abort_unless(in_array($active->direction, ['inbound', 'outbound', 'both'], true), 422,
                    'A saved number translation has an invalid direction.');
                if ($active->direction !== 'outbound') {
                    $this->appendRule($include, $active, $pattern, $domain, 'inbound');
                }
                if ($active->direction !== 'inbound') {
                    $this->appendRule($include, $active, $pattern, $domain, 'outbound');
                }
            }
            $xml = $include->hasChildNodes() ? $document->saveXML() : null;
            abort_if($xml === false, 503, 'Number translation configuration could not be generated.');
            $this->config->reconcileNumberTranslations(
                $domain,
                $xml,
                array_unique([...$rules->modelKeys(), $rule->id]),
                $this->switch->reloadDialplan(...),
            );

            return $rule;
        });
    }

    private function appendLegacyInboundNumber(DOMElement $include, string $domain): void
    {
        // Previously published public routes already mark the tenant context.
        // Their original SIP request carries the DID across the fixed transfer.
        $extension = $this->append($include, 'extension', ['name' => 'nexvary-inbound-number-source', 'continue' => 'true']);
        $this->condition($extension, '${tenant_domain}', '^'.preg_quote($domain, '~').'$');
        $this->condition($extension, '${nexvary_inbound_did}', '^$');
        $original = $this->condition($extension, '${sip_req_user}', '^(\+?[0-9]{1,32})$');
        $this->action($original, 'set', 'nexvary_inbound_did=$1', true);
    }

    private function appendRule(DOMElement $include, NumberTranslation $rule, string $pattern, string $domain, string $direction): void
    {
        $extension = $this->append($include, 'extension', ['name' => "nexvary-translate-{$direction}-{$rule->id}", 'continue' => 'true']);
        $this->condition($extension, '${nexvary_translation_applied}', '^$');
        $inbound = $direction === 'inbound';
        $this->condition($extension, '${tenant_domain}', $inbound ? '^'.preg_quote($domain, '~').'$' : '^$');
        $match = $this->condition($extension, $inbound ? '${nexvary_inbound_did}' : 'destination_number', $pattern);
        $this->action($match, 'set', 'nexvary_translation_applied=true', true);
        $callerId = $rule->privacy_enabled ? 'anonymous' : $rule->caller_id_override;
        if ($callerId !== null && $callerId !== '') {
            $this->action($match, 'export', 'origination_caller_id_number='.$callerId, true);
        }
        if ($rule->privacy_enabled) {
            $this->action($match, 'export', 'origination_caller_id_name=Anonymous', true);
            $this->action($match, 'export', 'sip_h_Privacy=id', true);
        }
        if ($rule->replace === '$0' && blank($rule->strip_prefix) && blank($rule->add_prefix)) {
            return;
        }

        $this->action($match, 'set', 'nexvary_translation_candidate='.$rule->replace, true);
        if ($rule->strip_prefix !== null && $rule->strip_prefix !== '') {
            $strip = $this->condition($extension, '${nexvary_translation_candidate}', '^'.preg_quote($rule->strip_prefix, '~').'(.*)$', ['break' => 'never']);
            $this->action($strip, 'set', 'nexvary_translation_candidate=$1', true);
        }
        $number = ($rule->add_prefix ?? '').'${nexvary_translation_candidate}';
        $target = $this->condition($extension, $number, '^\+?[0-9]{1,32}$');
        if ($inbound) {
            // Only the original public DID match selects the tenant. A rewrite may
            // select a registered local extension, without traversing outbound rules.
            $target = $this->condition($extension, '${user_exists(id '.$number.' '.$domain.')}', '^true$');
            $this->action($target, 'bridge', 'user/'.$number.'@'.$domain);
            $this->action($target, 'hangup', 'NORMAL_CLEARING');
        } else {
            $this->action($target, 'transfer', $number.' XML '.$domain);
        }
    }

    private function append(DOMElement $parent, string $tag, array $attributes): DOMElement
    {
        $element = $parent->appendChild($parent->ownerDocument->createElement($tag));
        foreach ($attributes as $name => $value) {
            $element->setAttribute($name, $value);
        }

        return $element;
    }

    private function condition(DOMElement $extension, string $field, string $expression, array $attributes = []): DOMElement
    {
        return $this->append($extension, 'condition', ['field' => $field, 'expression' => $expression] + $attributes);
    }

    private function action(DOMElement $condition, string $application, string $data, bool $inline = false): void
    {
        $attributes = $inline ? ['inline' => 'true'] : [];
        $this->append($condition, 'action', ['application' => $application, 'data' => $data] + $attributes);
    }
}
