<?php

declare(strict_types=1);

namespace Nexvary\ManagedFusionPbx;

use Closure;
use DOMDocument;
use RuntimeException;
use Throwable;

final class InboundRouteWriter
{
    private const UUID = '/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/D';
    private const NUMBER = '/\A[0-9]{3,20}\z/D';

    public function __construct(
        private readonly object $database,
        private readonly array $domains,
        private readonly string $state,
        private readonly Closure $reload,
    ) {}

    public function apply(array $request): array
    {
        $tenant = $request['tenant'] ?? null;
        $domain = is_string($tenant) ? ($this->domains[$tenant] ?? null) : null;
        if (!$this->uuid($tenant) || !$this->uuid($domain)) {
            throw new RuntimeException('Route scope is unavailable.');
        }
        $scope = $this->database->select(
            'select d.domain_name from v_domains d where d.domain_uuid = :id and d.domain_enabled = true
             and not exists (select 1 from v_domains other where other.domain_uuid <> d.domain_uuid
                 and lower(other.domain_name) = lower(d.domain_name))',
            ['id' => $domain], 'row',
        );
        $context = $scope['domain_name'] ?? null;
        if (!is_string($context) || !filter_var($context, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($context, '.') || strlen($context) > 253) {
            throw new RuntimeException('Route context is unavailable.');
        }
        if (($request['action'] ?? null) === 'inbound-scope') {
            return ['context' => $context];
        }

        if (($request['action'] ?? null) === 'inbound-extensions') {
            return ['extensions' => $this->database->select(
                "select extension_uuid as id, extension as name from v_extensions
                 where domain_uuid = :id and enabled = true and extension ~ '^[0-9]{1,20}$'
                 order by extension, extension_uuid limit 500",
                ['id' => $domain], 'all',
            ) ?: []];
        }

        $outbound = ($request['action'] ?? null) === 'outbound-route';
        $id = $outbound ? $tenant : ($request['route'] ?? null);
        $settings = $request['settings'] ?? null;
        if (!$this->uuid($id) || !is_array($settings) || !is_bool($settings['enabled'] ?? null)) {
            throw new RuntimeException('Invalid inbound route.');
        }
        $lock = fopen($this->state.'/writer.lock', 'c');
        if (!$lock) {
            throw new RuntimeException('Route lock is unavailable.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another operation is active.');
            }
            $this->recover();
            $_SESSION['domain_uuid'] = $domain;
            $marker = $outbound ? 'NEXVARY CX outbound '.$tenant : 'Managed by NEXVARY CX '.$tenant;
            $old = $this->read($id, $domain, $marker);
            $desired = [];
            if ($settings['enabled']) {
                $desired = $outbound ? $this->outbound($tenant, $domain, $context, $marker)
                    : $this->desired($id, $tenant, $domain, $context, $marker, $settings);
            }
            if ($old == $desired) {
                return [];
            }
            if ($old === [] && $desired === []) {
                return [];
            }
            $pending = ['id' => $id, 'domain' => $domain, 'marker' => $marker, 'old' => $old,
                'context' => $outbound ? $context : 'public',
                'numbers' => array_values(array_unique(array_filter([
                    $old['destinations'][0]['destination_number'] ?? null,
                    $desired['destinations'][0]['destination_number'] ?? null,
                ])))];
            $this->record($pending);
            try {
                $this->write($id, $domain, $marker, $desired);
                if (!($this->reload)($pending['numbers'], $pending['context'] ?? 'public')) {
                    throw new RuntimeException('The switch rejected the new route.');
                }
            } catch (Throwable $error) {
                $this->recover();
                throw $error;
            }
            $this->finish();
        } finally {
            fclose($lock);
        }

        return [];
    }

    private function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1;
    }

    private function read(string $id, string $domain, string $marker): array
    {
        $rows = [];
        foreach ([
            'dialplans' => ['dialplan', 'dialplan_name,dialplan_number,dialplan_context,dialplan_order,dialplan_enabled,dialplan_xml,dialplan_description'],
            'destinations' => ['destination', 'dialplan_uuid,destination_type,destination_number,destination_context,destination_enabled,destination_description'],
        ] as $table => [$singular, $fields]) {
            $key = $singular.'_uuid';
            $description = $singular.'_description';
            $row = $this->database->select("select {$key},domain_uuid,{$fields} from v_{$table} where {$key} = :id", ['id' => $id], 'row');
            if (!$row) {
                continue;
            }
            if ($row['domain_uuid'] !== $domain || $row[$description] !== $marker) {
                throw new RuntimeException('An existing route has a different scope.');
            }
            $rows[$table] = [$row];
        }

        return $rows;
    }

    private function desired(string $id, string $tenant, string $domain, string $context, string $marker, array $settings): array
    {
        $number = $settings['number'] ?? null;
        $extension = $settings['destination'] ?? null;
        $priority = $settings['priority'] ?? 100;
        $trunk = $settings['trunk'] ?? null;
        if (!is_string($number) || !preg_match(self::NUMBER, $number)
            || !is_string($extension) || !preg_match('/\A[0-9]{1,20}\z/D', $extension)
            || !is_int($priority) || $priority < 1 || $priority > 999
            || ($trunk !== null && !$this->uuid($trunk))) {
            throw new RuntimeException('Invalid route settings.');
        }
        if ($trunk !== null && !$this->database->select(
            'select gateway_uuid from v_gateways where gateway_uuid = :id and domain_uuid = :domain and enabled = true and description = :marker',
            ['id' => $trunk, 'domain' => $domain, 'marker' => $marker], 'row',
        )) {
            throw new RuntimeException('The gateway is outside the route scope.');
        }
        if (!$this->database->select(
            'select extension_uuid from v_extensions where domain_uuid = :domain and extension = :extension and enabled = true',
            ['domain' => $domain, 'extension' => $extension], 'row',
        )) {
            throw new RuntimeException('The extension is outside the route scope.');
        }
        if ($this->database->select(
            "select destination_uuid from v_destinations where destination_uuid <> :id and :number in (
                regexp_replace(coalesce(destination_number,''), '[^0-9]', '', 'g'),
                regexp_replace(concat(destination_prefix,destination_number), '[^0-9]', '', 'g'),
                regexp_replace(concat(destination_area_code,destination_number), '[^0-9]', '', 'g'),
                regexp_replace(concat(destination_prefix,destination_area_code,destination_number), '[^0-9]', '', 'g'),
                regexp_replace(concat(destination_trunk_prefix,destination_area_code,destination_number), '[^0-9]', '', 'g')
            ) limit 1",
            ['id' => $id, 'number' => $number], 'row',
        )) {
            throw new RuntimeException('The number already belongs to a destination.');
        }

        $name = 'nexvary-'.$id;
        $xml = new DOMDocument();
        $node = $xml->appendChild($xml->createElement('extension'));
        $node->setAttribute('name', $name);
        if ($trunk !== null) {
            $condition = $node->appendChild($xml->createElement('condition'));
            $condition->setAttribute('field', '${sip_gateway_name}');
            $condition->setAttribute('expression', '^'.$trunk.'$');
            $condition->setAttribute('break', 'on-false');
        }
        $condition = $node->appendChild($xml->createElement('condition'));
        $condition->setAttribute('field', 'destination_number');
        $condition->setAttribute('expression', '^\\+?'.$number.'$');
        foreach ([
            ['set', 'nexvary_tenant_id='.$tenant],
            ['set', 'nexvary_fusionpbx_inbound_context='.$context],
            ['set', 'nexvary_gateway_id='.($trunk ?? '')],
            ['set', 'nexvary_fusionpbx_did='.$number],
            ['transfer', $extension.' XML '.$context],
        ] as [$application, $data]) {
            $action = $condition->appendChild($xml->createElement('action'));
            $action->setAttribute('application', $application);
            $action->setAttribute('data', $data);
        }

        return [
            'dialplans' => [[
                'dialplan_uuid' => $id, 'domain_uuid' => $domain, 'dialplan_name' => $name,
                'dialplan_number' => $number, 'dialplan_context' => 'public', 'dialplan_order' => (string) $priority,
                'dialplan_enabled' => true, 'dialplan_xml' => $xml->saveXML($node), 'dialplan_description' => $marker,
            ]],
            'destinations' => [[
                'destination_uuid' => $id, 'domain_uuid' => $domain, 'dialplan_uuid' => $id, 'destination_type' => 'inbound',
                'destination_number' => $number, 'destination_context' => 'public',
                'destination_enabled' => true, 'destination_description' => $marker,
            ]],
        ];
    }

    private function outbound(string $tenant, string $domain, string $context, string $marker): array
    {
        $xml = new DOMDocument();
        $node = $xml->appendChild($xml->createElement('extension'));
        $node->setAttribute('name', 'nexvary-outbound-'.$tenant);
        $node->setAttribute('continue', 'true');
        foreach (['${sip_authorized}' => '^true$', '${sip_auth_realm}' => '^'.preg_quote($context).'$',
            '${sip_auth_username}' => '^[0-9]{1,20}$'] as $field => $expression) {
            $guard = $node->appendChild($xml->createElement('condition'));
            $guard->setAttribute('field', $field);
            $guard->setAttribute('expression', $expression);
            $guard->setAttribute('break', 'on-false');
        }
        $condition = $node->appendChild($xml->createElement('condition'));
        $condition->setAttribute('field', 'destination_number');
        $condition->setAttribute('expression', '^\\+?[0-9]{1,29}$');
        foreach ([
            ['set', 'nexvary_dispatch_tenant='.$tenant],
            ['set', 'nexvary_dispatch_context='.$context],
            ['lua', '/usr/local/lib/nexvary/fusionpbx/outbound.lua'],
        ] as [$application, $data]) {
            $action = $condition->appendChild($xml->createElement('action'));
            $action->setAttribute('application', $application);
            $action->setAttribute('data', $data);
        }

        return ['dialplans' => [[
            'dialplan_uuid' => $tenant, 'domain_uuid' => $domain, 'dialplan_name' => 'nexvary-outbound-'.$tenant,
            'dialplan_number' => null, 'dialplan_context' => $context, 'dialplan_order' => '250',
            'dialplan_enabled' => true, 'dialplan_xml' => $xml->saveXML($node), 'dialplan_description' => $marker,
        ]]];
    }

    private function write(string $id, string $domain, string $marker, array $rows): void
    {
        $current = $this->read($id, $domain, $marker);
        $delete = [];
        foreach (array_diff_key($current, $rows) as $table => $unused) {
            $delete[$table] = [[rtrim($table, 's').'_uuid' => $id]];
        }
        $this->database->uuid($id);
        if ($delete) {
            $this->database->delete($delete);
        }
        if ($rows) {
            $save = $rows;
            foreach ($save as $table => &$records) {
                $field = rtrim($table, 's').'_enabled';
                $records[0][$field] = $records[0][$field] ? 'true' : 'false';
            }
            unset($records);
            if (($this->database->save($save)['code'] ?? null) !== '200') {
                throw new RuntimeException('FusionPBX did not save the route.');
            }
        }
        $saved = $this->read($id, $domain, $marker);
        if ($saved != $rows) {
            throw new RuntimeException('FusionPBX did not persist the expected route.');
        }
    }

    private function record(array $pending): void
    {
        $path = $this->state.'/inbound.tmp';
        $data = json_encode($pending, JSON_THROW_ON_ERROR);
        $file = fopen($path, 'wb');
        if (!$file) {
            throw new RuntimeException('Inbound recovery storage is unavailable.');
        }
        try {
            if (fwrite($file, $data) !== strlen($data) || !fflush($file) || !fsync($file)) {
                throw new RuntimeException('Inbound recovery storage is unavailable.');
            }
        } finally {
            fclose($file);
        }
        if (!rename($path, $this->state.'/inbound.json')) {
            throw new RuntimeException('Inbound recovery storage is unavailable.');
        }
    }

    private function recover(): void
    {
        $path = $this->state.'/inbound.json';
        if (!is_file($path)) {
            return;
        }
        $pending = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        $_SESSION['domain_uuid'] = $pending['domain'];
        $this->write($pending['id'], $pending['domain'], $pending['marker'], $pending['old']);
        if (!($this->reload)($pending['numbers'], $pending['context'] ?? 'public')) {
            throw new RuntimeException('The switch did not acknowledge route recovery.');
        }
        $this->finish();
    }

    private function finish(): void
    {
        if (!unlink($this->state.'/inbound.json')) {
            throw new RuntimeException('Unable to clear route recovery storage.');
        }
    }
}
