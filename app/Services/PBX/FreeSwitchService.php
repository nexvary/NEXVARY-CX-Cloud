<?php

namespace App\Services\PBX;

use App\Services\PBX\Flow\FlowCompiler;
use DOMDocument;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * FreeSWITCH ESL (Event Socket Library) integration service.
 * Communicates with FreeSWITCH over its native TCP event socket.
 */
class FreeSwitchService
{
    private mixed $socket = null;
    private bool $authenticated = false;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $password,
        private readonly float $connectTimeout = 5.0,
        private readonly int $readTimeout = 10,
    ) {}

    public static function make(float $connectTimeout = 5.0, int $readTimeout = 10): static
    {
        return new static(
            host: config('nexvary.freeswitch.host', '127.0.0.1'),
            port: (int) config('nexvary.freeswitch.esl_port', 8021),
            password: (string) config('nexvary.freeswitch.esl_password', ''),
            connectTimeout: $connectTimeout,
            readTimeout: $readTimeout,
        );
    }

    // ── Connection ────────────────────────────────────────────────────────────

    public function connect(): bool
    {
        if (strlen(trim($this->password)) < 8 || preg_match('/[\r\n\x00]/', $this->password)) {
            return false;
        }

        try {
            $this->socket = @fsockopen(
                hostname: $this->host,
                port: $this->port,
                error_code: $errCode,
                error_message: $errMsg,
                timeout: $this->connectTimeout
            );

            if (!$this->socket) {
                Log::error('FreeSWITCH ESL connect failed', [
                    'host' => $this->host,
                    'port' => $this->port,
                    'error' => $errMsg,
                ]);
                return false;
            }

            stream_set_timeout($this->socket, $this->readTimeout);
            $greeting = $this->readResponse();
            if (!str_contains($greeting, 'auth/request')) {
                $this->disconnect();
                return false;
            }

            fwrite($this->socket, "auth {$this->password}\n\n");
            $response = $this->readResponse();

            $this->authenticated = str_contains($response, '+OK accepted');

            if (!$this->authenticated) {
                Log::error('FreeSWITCH ESL authentication failed');
                $this->disconnect();
                return false;
            }

            return true;
        } catch (Exception $e) {
            Log::error('FreeSWITCH ESL connection exception', ['error' => $e->getMessage()]);
            return false;
        }
    }

    public function probe(): bool
    {
        return $this->getStatus()['connected'];
    }

    public function disconnect(): void
    {
        if ($this->socket) {
            @fclose($this->socket);
            $this->socket = null;
            $this->authenticated = false;
        }
    }

    public function isConnected(): bool
    {
        return $this->socket !== null && $this->authenticated;
    }

    // ── Core ESL API ──────────────────────────────────────────────────────────

    public function api(string $command): string|false
    {
        if (PbxMode::fusionPbx() && !in_array($command, ['status', 'show calls count'], true)) {
            return false;
        }

        if (!$this->ensureConnected()) {
            return false;
        }

        fwrite($this->socket, "api {$command}\n\n");
        return $this->readResponse(bodyOnly: true);
    }

    public function bgapi(string $command): string|false
    {
        if (PbxMode::fusionPbx() || !$this->ensureConnected()) {
            return false;
        }

        fwrite($this->socket, "bgapi {$command}\n\n");
        return $this->readResponse();
    }

    // ── Status ────────────────────────────────────────────────────────────────

    public function getStatus(): array
    {
        $raw = $this->api('status');
        if (!$raw || !preg_match('/^FreeSWITCH\s+(?:\(Version\s+)?(\d+(?:\.\d+)+)/m', $raw, $version)) {
            return ['connected' => false, 'status' => 'unreachable'];
        }

        $lines = explode("\n", trim($raw));
        $data = ['connected' => true, 'raw' => $raw, 'version' => $version[1]];

        foreach ($lines as $line) {
            if (preg_match('/(\d+)\s+session\(s\)\s+since\s+startup/', $line, $m)) {
                $data['total_sessions'] = (int) $m[1];
            }
            if (preg_match('/(\d+)\s+session\(s\)\s+-\s+peak\s+(\d+)/', $line, $m)) {
                $data['current_sessions'] = (int) $m[1];
                $data['peak_sessions'] = (int) $m[2];
            }
        }

        return $data;
    }

    public function getActiveCalls(): array
    {
        return $this->readActiveCalls() ?? [];
    }

    public function readActiveCalls(): ?array
    {
        return $this->readRows('show calls as json');
    }

    public function readChannels(): ?array
    {
        return $this->readRows('show channels as json');
    }

    private function readRows(string $command): ?array
    {
        $raw = $this->api($command);
        if (!$raw) {
            return null;
        }

        try {
            $json = json_decode(trim($raw), true, 512, JSON_THROW_ON_ERROR);
        } catch (Exception) {
            return null;
        }

        if (is_array($json['rows'] ?? null) && array_is_list($json['rows'])) {
            return $json['rows'];
        }

        return ($json['row_count'] ?? null) === 0 ? [] : null;
    }

    public function getActiveCallCount(): int
    {
        $raw = $this->api('show calls count');

        return $raw && preg_match('/(\d+)\s+total/', $raw, $matches) ? (int) $matches[1] : 0;
    }

    public function readActiveCallCount(): ?int
    {
        $raw = $this->api('show calls count');

        return $raw !== false && preg_match('/^\s*(\d+)\s+total\.?\s*$/iD', $raw, $matches)
            ? (int) $matches[1]
            : null;
    }

    public function getRegistrations(): array
    {
        $raw = $this->api('show registrations as json');
        if (!$raw) {
            return [];
        }

        try {
            $json = json_decode(trim($raw), true, 512, JSON_THROW_ON_ERROR);
            return $json['rows'] ?? [];
        } catch (Exception) {
            return [];
        }
    }

    public static function registrationIdentity(array $registration): ?string
    {
        $user = $registration['reg_user'] ?? $registration['user'] ?? '';
        $realm = $registration['realm'] ?? $registration['domain_name'] ?? '';
        if (str_contains($user, '@')) {
            [$user, $realm] = explode('@', $user, 2);
        }

        return $user !== '' && $realm !== '' ? $user . '@' . strtolower($realm) : null;
    }

    public function getRegistrationCount(): int
    {
        $registrations = $this->getRegistrations();
        return count($registrations);
    }

    // ── Channel Control ───────────────────────────────────────────────────────

    public function killChannel(string $uuid): bool
    {
        $result = $this->api("uuid_kill {$uuid}");
        return $result !== false && str_contains((string) $result, '+OK');
    }

    public function transferCall(string $uuid, string $extension, string $context = 'default'): bool
    {
        $result = $this->api("uuid_transfer {$uuid} {$extension} XML {$context}");
        return $result !== false && str_contains((string) $result, '+OK');
    }

    public function holdCall(string $uuid): bool
    {
        $result = $this->api("uuid_hold {$uuid}");

        // FreeSWITCH 1.10 can return +OK when the session disappeared before the command.
        return is_string($result) && str_starts_with(trim($result), '+OK ')
            && trim((string) $this->api("uuid_exists {$uuid}")) === 'true';
    }

    public function resumeCall(string $uuid): bool
    {
        $result = $this->api("uuid_hold off {$uuid}");

        // FreeSWITCH 1.10 can return +OK when the session disappeared before the command.
        return is_string($result) && str_starts_with(trim($result), '+OK ')
            && trim((string) $this->api("uuid_exists {$uuid}")) === 'true';
    }

    public function sendDtmf(string $uuid, string $digits): bool
    {
        $result = $this->api("uuid_send_dtmf {$uuid} {$digits}");
        return $result !== false && str_contains((string) $result, '+OK');
    }

    // ── Configuration Reload ──────────────────────────────────────────────────

    public function reloadDialplan(string $context = ''): bool
    {
        $result = $this->api('reloadxml');
        return $result !== false && preg_match('/^\\+OK(?:\\s|$)/', trim($result)) === 1;
    }

    public function supportsTimezone(string $timezone): ?bool
    {
        if (!preg_match('~\A[A-Za-z0-9_+/-]{1,64}\z~', $timezone)) {
            return false;
        }

        $result = $this->api("strftime_tz {$timezone} %Y-%m-%d");

        return $result === false ? null : preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', trim($result)) === 1;
    }

    public function extensionDirectoryContains(string $number, string $domain): ?bool
    {
        if (!FusionPbxConfigService::validExtensionIdentity($number, $domain)) {
            return null;
        }

        $result = $this->api("user_exists id {$number} {$domain}");
        if ($result === false) {
            return null;
        }

        return match (trim($result)) {
            'true'  => true,
            'false' => false,
            default => null,
        };
    }

    public function tenantDialplanMatches(string $domain, bool $suspended): bool
    {
        $xml = $this->tenantDialplan($domain);
        if ($xml === null) {
            return false;
        }

        $expected = $suspended ? 'nexvary-tenant-suspended' : 'nexvary-local-extension';
        return (!$suspended || count($xml->extension) === 1) && $this->tenantContextHasExtension($xml, $expected);
    }

    public function supportsConference(): bool
    {
        return trim((string) $this->api('module_exists mod_conference')) === 'true';
    }

    public function conferenceDialplanState(string $domain): ?bool
    {
        $context = $this->tenantDialplan($domain);
        if ($context === null || !$this->tenantContextHasExtension($context, 'nexvary-local-extension')) {
            return null;
        }

        foreach ($context->extension as $extension) {
            if ((string) $extension['name'] !== 'nexvary-internal-conference') {
                continue;
            }
            if (count($extension->condition) !== 4 || (string) $extension['continue'] === 'true') {
                return null;
            }
            $conditions = [];
            foreach ($extension->condition as $condition) {
                if ((string) $condition['break'] !== 'on-false') {
                    return null;
                }
                $actions = [];
                foreach ($condition->action as $action) {
                    $actions[] = [(string) $action['application'], (string) $action['data'], (string) $action['inline']];
                }
                $conditions[(string) $condition['field']] = [(string) $condition['expression'], $actions];
            }

            return $conditions === [
                'destination_number' => ['^\*86([0-9]{4})$', [['set', 'nexvary_conference_number=$1', 'true']]],
                '${sip_auth_realm}' => ['^'.preg_quote($domain).'$', []],
                '${sip_auth_username}' => ['^[0-9A-Za-z+][0-9A-Za-z+_.-]{0,19}$', []],
                '${user_exists(id ${sip_auth_username} '.$domain.')}' => ['^true$', [
                    ['set', 'conference_max_members=12', ''],
                    ['answer', '', ''],
                    ['conference', 'nexvary-'.$domain.'-${nexvary_conference_number}@default', ''],
                    ['hangup', 'NORMAL_CLEARING', ''],
                ]],
            ] ? true : null;
        }

        return false;
    }

    private function tenantContextHasExtension(SimpleXMLElement $context, string $name): bool
    {
        foreach ($context->extension as $extension) {
            if ((string) $extension['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    public function flowDialplanMatches(string $domain, string $flow, ?int $version, ?string $operation): bool
    {
        if (!Str::isUuid($flow) || ($version !== null && !Str::isUuid($operation ?? ''))) {
            return false;
        }
        $xml = $this->tenantDialplan($domain);
        if ($xml === null) {
            return false;
        }
        $name = FlowCompiler::entry($flow);
        foreach ($xml->extension as $extension) {
            if ((string) $extension['name'] !== $name) {
                continue;
            }
            if ($version === null) {
                return false;
            }
            $markers = [];
            foreach ($extension->condition->action as $action) {
                if ((string) $action['application'] === 'set') {
                    $markers[] = (string) $action['data'];
                }
            }

            return in_array('nexvary_flow_revision='.$version, $markers, true)
                && in_array('nexvary_flow_operation='.$operation, $markers, true);
        }

        return $version === null;
    }

    private function tenantDialplan(string $domain): ?SimpleXMLElement
    {
        if (!FusionPbxConfigService::validExtensionIdentity('0', $domain)) {
            return null;
        }
        $raw = $this->api("xml_locate dialplan context name {$domain}");
        $xml = is_string($raw) ? simplexml_load_string(trim($raw), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) : false;

        return $xml !== false && $xml->getName() === 'context' && (string) $xml['name'] === $domain ? $xml : null;
    }

    public function tenantRegistrationNumbers(string $domain): ?array
    {
        $raw = $this->api('show registrations as json');
        $status = is_string($raw) ? json_decode(trim($raw), true) : null;
        $rows = $status['rows'] ?? [];
        if (!is_array($rows) || !isset($status['row_count']) || (int) $status['row_count'] !== count($rows)) {
            return null;
        }

        $numbers = [];
        foreach ($rows as $row) {
            $identity = is_array($row) ? self::registrationIdentity($row) : null;
            if ($identity === null) {
                return null;
            }

            [$number, $realm] = explode('@', $identity, 2);
            if ($realm === strtolower($domain)) {
                $numbers[] = $number;
            }
        }

        return array_values(array_unique($numbers));
    }

    public function hasSofiaContact(string $number, string $domain): ?bool
    {
        if (!FusionPbxConfigService::validExtensionIdentity($number, $domain)) {
            return null;
        }

        $contact = $this->api("sofia_contact */{$number}@{$domain}");
        if (!is_string($contact)) {
            return null;
        }
        $contact = trim($contact);

        return match (true) {
            $contact === 'error/user_not_registered' => false,
            str_starts_with($contact, 'sofia/') => true,
            default => null,
        };
    }

    public function revokeRegistrations(string $number, string $domain): bool
    {
        if (!FusionPbxConfigService::validExtensionIdentity($number, $domain)) {
            return false;
        }

        $response = $this->api('sofia xmlstatus');
        if ($response === false || trim($response) === '') {
            return false;
        }

        $status = simplexml_load_string($response, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($status === false || $status->getName() !== 'profiles' || count($status->profile) === 0) {
            return false;
        }

        // Sofia reports the same profile once per listening transport.
        $profiles = array_unique(array_map(static fn ($profile) => (string) $profile->name, iterator_to_array($status->profile, false)));
        foreach ($profiles as $profile) {
            if (!preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_.-]*\z/', $profile)) {
                return false;
            }
        }
        foreach ($profiles as $profile) {
            $result = $this->api("sofia profile {$profile} flush_inbound_reg {$number}@{$domain}");
            if ($result === false || !preg_match('/^\+OK(?:\s|$)/', trim($result))) {
                return false;
            }
        }

        return true;
    }

    public function reloadSipProfiles(string $profile = 'external'): bool
    {
        $result = $this->api("sofia profile {$profile} restart");
        return $result !== false;
    }

    public function reloadGateway(string $gateway): bool
    {
        $result = $this->api("sofia profile external killgw {$gateway}");
        if ($result === false || (!preg_match('/^\+OK\b/', trim($result)) && trim($result) !== '-ERR no such gateway.')) {
            return false;
        }

        $result = $this->api("sofia profile external startgw {$gateway}");

        return $result !== false && preg_match('/^\+OK start gateway\b/m', $result) === 1;
    }


    // ── Call Parking (valet_park) ─────────────────────────────────────────────

    /**
     * Park a call in the valet parking lot.
     * Returns the slot number or empty string on failure.
     */
    public function parkCall(string $uuid, string $tenantId): string
    {
        if (!Str::isUuid($uuid) || !Str::isUuid($tenantId)) {
            return '';
        }

        $parked = $this->readParkingLot($tenantId);
        if ($parked === null) {
            return '';
        }
        foreach ($parked as $call) {
            if ($call['uuid'] === $uuid) {
                return $call['slot'];
            }
        }

        $lot = "nexvary-{$tenantId}";
        if (count($parked) >= 100 || trim((string) $this->api('module_exists mod_valet_parking')) !== 'true') {
            return '';
        }

        $result = $this->api("uuid_transfer {$uuid} 'set:valet_parking_timeout=120,valet_park:{$lot} auto in 700 799' inline");
        if (trim((string) $result) !== '+OK') {
            return '';
        }

        // The transfer acknowledgement arrives before the dialplan application runs.
        for ($attempt = 0; $attempt < 25; $attempt++) {
            $slot = trim((string) $this->api("uuid_getvar {$uuid} valet_lot_extension"));
            foreach ($this->listParkedCalls($tenantId) as $call) {
                if ($call['uuid'] === $uuid && $call['slot'] === $slot) {
                    return $slot;
                }
            }

            usleep(100_000);
        }

        return '';
    }

    /**
     * Bridge the observed parked UUID so a reused slot cannot substitute a different call.
     */
    public function pickupParked(string $retrieveUuid, string $parkedUuid, string $tenantId): bool
    {
        if (!Str::isUuid($retrieveUuid) || !Str::isUuid($parkedUuid) || !Str::isUuid($tenantId) || $retrieveUuid === $parkedUuid) {
            return false;
        }

        $result = $this->api("uuid_bridge {$parkedUuid} {$retrieveUuid}");
        if (trim((string) $result) !== "+OK {$retrieveUuid}") {
            return false;
        }

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $parked = $this->readParkingLot($tenantId);
            if (trim((string) $this->api("uuid_getvar {$parkedUuid} signal_bond")) === $retrieveUuid
                && trim((string) $this->api("uuid_getvar {$retrieveUuid} signal_bond")) === $parkedUuid
                && $parked !== null && !in_array($parkedUuid, array_column($parked, 'uuid'), true)) {
                return true;
            }

            usleep(100_000);
        }

        return false;
    }

    /**
     * Set the music-on-hold class for a held call.
     */
    public function setMoh(string $uuid, string $mohClass): bool
    {
        $result = $this->api("uuid_setvar {$uuid} hold_music local_stream://{$mohClass}");
        return $result !== false && str_contains((string) $result, '+OK');
    }

    /**
     * Set an arbitrary channel variable on a call leg.
     */
    public function setChannelVar(string $uuid, string $varName, string $value): bool
    {
        $result = $this->api("uuid_setvar {$uuid} {$varName} {$value}");
        return $result !== false && str_contains((string) $result, '+OK');
    }

    /**
     * List active parked calls from valet parking.
     */
    public function listParkedCalls(string $tenantId): array
    {
        return $this->readParkingLot($tenantId) ?? [];
    }

    private function readParkingLot(string $tenantId): ?array
    {
        if (!Str::isUuid($tenantId)) {
            return null;
        }

        $lot = "nexvary-{$tenantId}";
        $result = $this->api("valet_info {$lot}");
        $document = new DOMDocument();
        if ($result === false || trim($result) === ''
            || !$document->loadXML($result, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null || $document->documentElement?->tagName !== 'lots') {
            return null;
        }

        $parked = [];
        foreach ($document->documentElement->getElementsByTagName('lot') as $entry) {
            if ($entry->getAttribute('name') !== $lot) {
                continue;
            }
            foreach ($entry->getElementsByTagName('extension') as $extension) {
                $slot = trim($extension->textContent);
                $uuid = $extension->getAttribute('uuid');
                if (preg_match('/^7\d{2}$/D', $slot) && Str::isUuid($uuid)) {
                    $parked[] = ['slot' => $slot, 'uuid' => $uuid];
                }
            }
        }

        return $parked;
    }

    /**
     * Bridge answered legs and wait for the switch to report the new bridge.
     */
    public function attendedTransfer(string $origUuid, string $consultUuid): bool
    {
        if (!Str::isUuid($origUuid) || !Str::isUuid($consultUuid) || strcasecmp($origUuid, $consultUuid) === 0) {
            return false;
        }

        foreach ([$origUuid, $consultUuid] as $uuid) {
            if (trim((string) $this->api("uuid_getvar {$uuid} endpoint_disposition")) !== 'ANSWER') {
                return false;
            }
        }

        if (trim((string) $this->api("uuid_bridge {$origUuid} {$consultUuid}")) !== "+OK {$consultUuid}") {
            return false;
        }

        // uuid_bridge replies before the two channels finish rebridging.
        for ($attempt = 0; $attempt < 25; $attempt++) {
            if (trim((string) $this->api("uuid_getvar {$origUuid} signal_bond")) === $consultUuid
                && trim((string) $this->api("uuid_getvar {$consultUuid} signal_bond")) === $origUuid) {
                return true;
            }

            usleep(100_000);
        }

        return false;
    }

    public function queueConsultation(string $operator, string $destinationLeg, string $extension, string $domain): bool
    {
        if (!Str::isUuid($operator) || !Str::isUuid($destinationLeg) || !FusionPbxConfigService::validExtensionIdentity($extension, $domain)) {
            return false;
        }

        $endpoint = "{origination_uuid={$destinationLeg},originate_timeout=20,ignore_early_media=true,domain_name={$domain}}user/{$extension}@{$domain}";

        return trim((string) $this->api("uuid_broadcast {$operator} att_xfer::{$endpoint} aleg")) === '+OK Message sent';
    }

    // ── Health ────────────────────────────────────────────────────────────────

    public function healthCheck(): array
    {
        $cached = Cache::get('freeswitch.health');
        if ($cached) {
            return $cached;
        }

        $status = $this->getStatus();
        if (!$status['connected']) {
            $health = [
                'status' => 'down',
                'connected' => false,
                'active_calls' => 0,
                'registrations' => 0,
                'checked_at' => now()->toIso8601String(),
            ];
            Cache::put('freeswitch.health', $health, 30);
            $this->disconnect();
            return $health;
        }

        $health = [
            'status' => 'up',
            'connected' => true,
            'version' => $status['version'] ?? 'unknown',
            'active_calls' => $this->getActiveCallCount(),
            'registrations' => $this->getRegistrationCount(),
            'total_sessions' => $status['total_sessions'] ?? 0,
            'checked_at' => now()->toIso8601String(),
        ];

        Cache::put('freeswitch.health', $health, 30);
        $this->disconnect();
        return $health;
    }

    // ── Originate ─────────────────────────────────────────────────────────────

    public function originate(
        string $callString,
        string $extension,
        string $context = 'default',
        array $channelVars = []
    ): string|false {
        $vars = '';
        if (!empty($channelVars)) {
            $varList = implode(',', array_map(
                fn($k, $v) => "{$k}={$v}",
                array_keys($channelVars),
                array_values($channelVars)
            ));
            $vars = "[{$varList}]";
        }

        $cmd = "originate {$vars}{$callString} {$extension} XML {$context}";
        return $this->bgapi($cmd);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function readResponse(bool $bodyOnly = false): string
    {
        $headers = '';
        $contentLength = 0;

        while (($line = fgets($this->socket, 4096)) !== false) {
            $headers .= $line;
            if (strlen($headers) > 16_384) {
                $this->disconnect();
                return '';
            }
            if (preg_match('/^Content-Length:\s*(\d+)/i', $line, $length)) {
                $contentLength = (int) $length[1];
            }
            if (trim($line) !== '') {
                continue;
            }
            if ($contentLength > 16 * 1024 * 1024) {
                $this->disconnect();
                return '';
            }
            $body = $contentLength ? stream_get_contents($this->socket, $contentLength) : '';
            if ($body === false || strlen($body) !== $contentLength) {
                $this->disconnect();
                return '';
            }

            return $bodyOnly ? $body : $headers.$body;
        }

        $this->disconnect();
        return '';
    }

    private function ensureConnected(): bool
    {
        if ($this->isConnected()) {
            // This socket has no subscriptions or pipelining. Pending input between
            // commands means EOF, a disconnect notice or a desynchronized response.
            $read = [$this->socket];
            $write = $except = null;
            if (stream_select($read, $write, $except, 0, 0) === 0) {
                return true;
            }
            $this->disconnect();
        }

        // Reconnect before writing. Never replay an originate or mutation.
        return $this->connect();
    }
}
