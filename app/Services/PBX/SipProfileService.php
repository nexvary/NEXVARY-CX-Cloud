<?php

namespace App\Services\PBX;

use App\Models\Scopes\TenantScope;
use App\Models\SipProfile;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

class SipProfileService
{
    public function __construct(
        private readonly FreeSwitchService $fs,
        private readonly FusionPbxConfigService $config,
    ) {}

    public static function make(): static
    {
        return new static(FreeSwitchService::make(), FusionPbxConfigService::make());
    }

    public function activate(SipProfile $profile): array
    {
        $this->change($profile, enabled: true);

        return ['status' => 'activated', 'activated' => true, 'profile' => $this->config->sipProfileName($profile)];
    }

    public function deactivate(SipProfile $profile): array
    {
        $this->change($profile, enabled: false);

        return ['status' => 'deactivated', 'profile' => $this->config->sipProfileName($profile)];
    }

    public function update(SipProfile $profile, array $settings): void
    {
        $this->change($profile, settings: $settings);
    }

    public function delete(SipProfile $profile): void
    {
        $this->change($profile, enabled: false, deleting: true);
    }

    public function getStatus(SipProfile $profile): array
    {
        if (!$this->fs->connect()) {
            return ['running' => false, 'status' => 'esl_unavailable'];
        }

        try {
            $name = $this->config->sipProfileName($profile);
            $observed = $this->observe($name);
            if ($observed === null) {
                return ['running' => false, 'status' => 'unknown'];
            }
            if ($observed === []) {
                return ['running' => false, 'status' => 'not_loaded'];
            }

            return [
                'running' => true,
                'status' => 'running',
                'listener_matches' => $this->matchesObserved($profile, $observed),
                'registrations' => (int) $observed['registrations'],
                'calls_in' => (int) $observed['calls-in'],
            ];
        } finally {
            $this->fs->disconnect();
        }
    }

    private function change(SipProfile $profile, ?bool $enabled = null, array $settings = [], bool $deleting = false): void
    {
        $this->config->withSipProfileLock(function () use ($profile, $enabled, $settings, $deleting) {
            abort_if($this->config->hasPendingSipProfileOperation(), 503, 'A SIP profile operation is awaiting recovery.');
            $recorded = false;
            try {
                DB::transaction(function () use ($profile, $enabled, $settings, $deleting, &$recorded) {
                    $current = SipProfile::query()->lockForUpdate()->findOrFail($profile->id);
                    $previous = clone $current;
                    $snapshot = $this->config->snapshotSipProfile($previous);
                    $current->fill($settings);
                    $current->enabled = $enabled ?? $previous->enabled;
                    $domain = Tenant::find($current->tenant_id)?->sipDomain();
                    $mediaSnapshot = $domain === null ? null : $this->config->snapshotSipProfileMediaPolicy($previous, $domain);
                    if ($current->isDirty('type') && ($previous->enabled || $snapshot !== null || $mediaSnapshot !== null)) {
                        throw ValidationException::withMessages(['type' => 'Deactivate the SIP profile before changing its type.']);
                    }
                    if ($current->enabled || $previous->enabled || $snapshot !== null || $mediaSnapshot !== null) {
                        $xml = $current->enabled ? $this->candidate($current) : null;
                        $mediaPolicy = $current->enabled && $current->srtp_mode === 'mandatory'
                            ? $this->config->renderSipProfileMediaPolicy($current)
                            : null;
                        $mediaChanged = $mediaPolicy !== $mediaSnapshot;
                        abort_unless($this->fs->connect(), 503, 'FreeSWITCH is unavailable.');
                        $name = $this->config->sipProfileName($previous);
                        $observed = $this->observe($name);
                        abort_if($observed === null, 503, 'FreeSWITCH did not report the SIP profile state.');
                        abort_if($observed !== [] && $snapshot === null, 409, 'An operator-owned Sofia profile is already running.');

                        if ($xml !== $snapshot || $mediaChanged || ($current->enabled && $observed === []) || (!$current->enabled && $observed !== [])) {
                            if ($current->enabled) {
                                $this->checkListenerConflicts($current);
                                $this->config->ensureSipProfileTenantRouting($domain);
                                if ($observed !== []) {
                                    $this->requireIdle($name);
                                }
                            }
                            $operationId = (string) Str::uuid();
                            $operation = [
                                'id' => $operationId,
                                'profile_id' => $previous->id,
                                'tenant_id' => $previous->tenant_id,
                                'type' => $previous->type,
                                'domain' => $domain,
                                'previous_id' => $previous->getRawOriginal('pbx_operation_id'),
                                'snapshot' => $snapshot,
                                'media_snapshot' => $mediaSnapshot,
                                'was_running' => $observed !== [],
                                'deleting' => $deleting,
                                'runtime_changed' => false,
                            ];
                            $this->config->recordSipProfileOperation($operation);
                            $recorded = true;
                            $current->forceFill(['pbx_operation_id' => $operationId]);
                            if (!$current->enabled && $observed !== []) {
                                $this->config->recordSipProfileOperation(array_replace($operation, ['runtime_changed' => true]));
                                $this->stop($name);
                            }
                            if ($mediaChanged && ($mediaPolicy !== null || !$current->enabled)) {
                                $this->config->restoreSipProfileMediaPolicy($current, $domain, $mediaPolicy);
                            }
                            if ($xml !== $snapshot) {
                                $this->config->restoreSipProfile($current, $xml);
                            }
                            if ($current->enabled) {
                                $this->config->recordSipProfileOperation(array_replace($operation, ['runtime_changed' => true]));
                                if ($observed !== []) {
                                    $this->restart($name);
                                    $applied = $this->waitFor(fn () => $this->matches($current, $name));
                                } else {
                                    $applied = $this->start($current);
                                }
                                abort_unless($applied, 503, 'FreeSWITCH did not activate the requested SIP listener.');
                                if ($mediaChanged && $mediaPolicy === null) {
                                    // Keep the stricter policy until the replacement listener is confirmed.
                                    $this->config->restoreSipProfileMediaPolicy($current, $domain, null);
                                    abort_unless(trim((string) $this->fs->api('reloadxml')) === '+OK [Success]', 503,
                                        'FreeSWITCH did not reload the removed SIP media policy.');
                                }
                            } else {
                                abort_unless(trim((string) $this->fs->api('reloadxml')) === '+OK [Success]', 503,
                                    'FreeSWITCH did not reload the removed SIP profile.');
                            }
                        }
                    }

                    if (!($deleting ? $current->delete() : $current->save())) {
                        throw new RuntimeException('Could not persist the SIP profile change.');
                    }
                });
            } catch (Throwable $failure) {
                if ($recorded) {
                    $this->fs->disconnect();
                    try {
                        $this->reconcilePendingOperation();
                    } catch (Throwable) {
                        Log::critical('SIP profile operation requires recovery.');
                    }
                }
                throw $failure;
            } finally {
                $this->fs->disconnect();
            }

            if ($recorded) {
                $this->clearOperationAfterMutation();
            }
        });
    }

    public function recoverPendingOperation(): void
    {
        if ($this->config->hasPendingSipProfileOperation()) {
            $this->config->withSipProfileLock(fn () => $this->reconcilePendingOperation());
        }
    }

    private function reconcilePendingOperation(): void
    {
        $pending = $this->config->readPendingSipProfileOperation();
        if ($pending === null) {
            return;
        }

        $profile = SipProfile::withoutGlobalScope(TenantScope::class)->find($pending['profile_id']);
        $revision = $profile?->getRawOriginal('pbx_operation_id');
        $committed = $pending['deleting'] ? $profile === null : $revision === $pending['id'];
        if ($committed) {
            $this->config->clearSipProfileOperation();

            return;
        }

        abort_unless($profile !== null && $revision === $pending['previous_id'] && $profile->type === $pending['type']
            && $profile->tenant_id === $pending['tenant_id'], 503, 'The pending SIP profile operation does not match the database.');
        $tenant = Tenant::find($profile->tenant_id);
        $domain = $tenant?->sipDomain();
        abort_unless($domain === $pending['domain'] && (!$pending['was_running'] || $tenant?->isActive()), 503,
            'The pending SIP profile operation does not match the tenant state.');
        $name = $this->config->sipProfileName($profile);

        try {
            abort_unless($this->fs->connect(), 503, 'FreeSWITCH is unavailable for SIP profile recovery.');
            $observed = $this->observe($name);
            abort_if($observed === null, 503, 'FreeSWITCH did not report the SIP profile during recovery.');
            $wasRunning = $pending['was_running'];
            $stillMatches = $observed !== [] && $this->matchesObserved($profile, $observed);
            $needsRestart = $wasRunning && $observed !== [] && (($pending['runtime_changed'] ?? true) || !$stillMatches);
            $this->config->snapshotSipProfile($profile);
            $media = null;
            if ($domain !== null) {
                $media = $this->config->snapshotSipProfileMediaPolicy($profile, $domain);
            }
            if ($needsRestart) {
                $this->requireIdle($name);
            } elseif (!$wasRunning && $observed !== []) {
                $this->stop($name);
            }
            $deferMediaRemoval = $needsRestart && $media !== null && $pending['media_snapshot'] === null;
            if ($domain !== null && !$deferMediaRemoval) {
                $this->config->restoreSipProfileMediaPolicy($profile, $domain, $pending['media_snapshot']);
            }
            $this->config->restoreSipProfile($profile, $pending['snapshot']);

            if ($needsRestart) {
                $this->config->ensureSipProfileTenantRouting($domain);
                $this->restart($name);
                // Matching ports alone do not prove that an existing listener restarted.
                $recovered = (!$stillMatches || $this->waitFor(fn () => $this->observe($name) === []))
                    && $this->waitFor(fn () => $this->matches($profile, $name));
            } elseif ($wasRunning && $observed === []) {
                $this->config->ensureSipProfileTenantRouting($domain);
                $recovered = $this->start($profile, retryAfterStop: true);
            } else {
                $recovered = $this->fs->reloadDialplan()
                    && ($wasRunning ? $this->matches($profile, $name) : $this->observe($name) === []);
            }
            abort_unless($recovered, 503, 'FreeSWITCH did not confirm recovery of the SIP profile.');
            if ($deferMediaRemoval) {
                $this->config->restoreSipProfileMediaPolicy($profile, $domain, null);
                abort_unless($this->fs->reloadDialplan(), 503, 'FreeSWITCH did not reload the restored SIP media policy.');
            }
            $this->config->clearSipProfileOperation();
        } finally {
            $this->fs->disconnect();
        }
    }

    private function clearOperationAfterMutation(): void
    {
        try {
            $this->config->clearSipProfileOperation();
        } catch (Throwable) {
            Log::critical('Unable to clear the SIP profile operation journal.');
        }
    }

    private function candidate(SipProfile $profile): string
    {
        $tenant = Tenant::find($profile->tenant_id);
        $domain = $tenant?->sipDomain();
        if (!$tenant?->isActive() || !$domain || !preg_match(FusionPbxConfigService::SIP_DOMAIN_PATTERN, $domain)) {
            throw ValidationException::withMessages(['tenant' => 'An active tenant SIP domain is required.']);
        }
        if ($profile->apply_inbound_acl !== null && $profile->apply_inbound_acl !== '') {
            throw ValidationException::withMessages(['apply_inbound_acl' => 'Tenant SIP profiles require SIP authentication.']);
        }
        if ($profile->srtp_mode === 'mandatory' && !$profile->tls_enabled) {
            throw ValidationException::withMessages(['tls_enabled' => 'Mandatory SRTP requires SIP over TLS.']);
        }
        foreach (['sip_ip', 'rtp_ip', 'ext_sip_ip', 'ext_rtp_ip'] as $address) {
            $value = $profile->{$address};
            if ($value !== null && !filter_var($value, FILTER_VALIDATE_IP)) {
                throw ValidationException::withMessages([$address => 'Use a literal IP address or leave the field blank.']);
            }
        }
        foreach ($profile->codecs ?? [] as $codec) {
            if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.@-]{0,19}\z/D', $codec)) {
                throw ValidationException::withMessages(['codecs' => 'A codec contains unsupported characters.']);
            }
        }

        $ports = $this->ports($profile);
        $reserved = [5060, 5061, 5066, 5080, 5081, 7443, (int) config('nexvary.freeswitch.esl_port', 8021)];
        if ($profile->sip_port === null || count($ports) !== count(array_unique($ports))
            || array_intersect($ports, $reserved) !== [] || min($ports) < 1024 || max($ports) > 65535) {
            throw ValidationException::withMessages(['sip_port' => 'Use distinct, non-reserved listener ports between 1024 and 65535.']);
        }

        return $this->config->renderSipProfileXml($profile, $domain);
    }

    private function ports(SipProfile $profile): array
    {
        return $profile->tls_enabled
            ? [$profile->sip_port, $profile->tls_port ?? ($profile->sip_port + 1)]
            : [$profile->sip_port];
    }

    private function checkListenerConflicts(SipProfile $profile): void
    {
        $ports = $this->ports($profile);
        $name = $this->config->sipProfileName($profile);
        $running = $this->readXml('sofia xmlstatus', 'profiles');
        abort_unless($running !== null, 503, 'FreeSWITCH did not report the active SIP listeners.');

        foreach ($running->profile as $listener) {
            if ((string) $listener->name !== $name && in_array($this->listenerPort((string) $listener->data), $ports, true)) {
                throw ValidationException::withMessages(['sip_port' => 'The requested SIP port is already in use.']);
            }
        }
        $configured = SipProfile::withoutGlobalScope(TenantScope::class)->where('enabled', true)
            ->whereKeyNot($profile->id)->get();
        foreach ($configured as $other) {
            if (array_intersect($ports, $this->ports($other)) !== []) {
                throw ValidationException::withMessages(['sip_port' => 'The requested SIP port is already assigned.']);
            }
        }
    }

    private function start(SipProfile $profile, bool $retryAfterStop = false): bool
    {
        $name = $this->config->sipProfileName($profile);
        $attempts = $retryAfterStop ? 15 : 1;
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $result = (string) $this->fs->api("sofia profile {$name} start");
            if (str_contains($result, "Reload XML [Success]\n") && str_contains($result, "{$name} started successfully")) {
                return $this->waitFor(fn () => $this->matches($profile, $name));
            }
            if (!$retryAfterStop || !str_ends_with(trim($result), "Failure starting {$name}")) {
                return false;
            }
            // An idle Sofia profile can report stopped just before its listener is released.
            usleep(200_000);
        }

        return false;
    }

    private function matches(SipProfile $profile, string $name): bool
    {
        $state = $this->observe($name);
        if ($state === null || $state === []) {
            return false;
        }

        return $this->matchesObserved($profile, $state);
    }

    private function matchesObserved(SipProfile $profile, array $state): bool
    {
        $domain = Tenant::find($profile->tenant_id)?->sipDomain();
        $plainPort = $profile->srtp_mode === 'mandatory' && $profile->tls_enabled ? null : $profile->sip_port;
        $tlsPort = $profile->tls_enabled ? ($profile->tls_port ?? ($profile->sip_port + 1)) : null;

        return $state['context'] === $domain && $state['challenge-realm'] === $domain
            && ($profile->sip_ip === null || $state['sip-ip'] === $profile->sip_ip)
            && $this->listenerPort($state['bind-url']) === $plainPort
            && $this->listenerPort($state['tls-bind-url']) === $tlsPort;
    }

    private function restart(string $name): void
    {
        $this->requireIdle($name);
        // Sofia respawns the listener only after the existing profile releases its resources.
        $result = (string) $this->fs->api("sofia profile {$name} restart");
        abort_unless(str_contains($result, "Reload XML [Success]\n") && str_ends_with(trim($result), "restarting: {$name}"),
            409, 'FreeSWITCH did not restart the SIP profile. Retry shortly.');
    }

    private function stop(string $name): void
    {
        $this->requireIdle($name);
        // Sofia's blocking stop can miss its shutdown flag and outlast the ESL read timeout.
        $result = (string) $this->fs->api("sofia profile {$name} stop");
        abort_unless(str_contains($result, "Reload XML [Success]\n") && str_ends_with(trim($result), "stopping: {$name}"),
            409, 'FreeSWITCH did not stop the SIP profile. Retry shortly.');
        abort_unless($this->waitFor(fn () => $this->observe($name) === []), 503,
            'FreeSWITCH did not confirm the SIP profile stopped.');
    }

    private function requireIdle(string $name): void
    {
        $document = $this->readXml('sofia xmlstatus', 'profiles');
        abort_unless($document !== null, 503, 'FreeSWITCH did not report whether the SIP profile is in use.');
        foreach ($document->profile as $listener) {
            if ((string) $listener->name === $name) {
                abort_unless(preg_match('/\ARUNNING \(0\)(?: \([A-Z]+\))?\z/D', (string) $listener->state),
                    409, 'The SIP profile is in use.');
            }
        }
    }

    private function observe(string $name): ?array
    {
        $raw = $this->fs->api("sofia xmlstatus profile {$name}");
        if ($raw === false) {
            return null;
        }
        if (trim($raw) === 'Invalid Profile!') {
            return [];
        }
        $info = $this->parseXml($raw, 'profile')?->{'profile-info'};
        if ($info === null || (string) $info->name !== $name || isset($info->{'alias-of'})) {
            return null;
        }

        $state = [];
        foreach (['context', 'challenge-realm', 'sip-ip', 'bind-url', 'tls-bind-url', 'registrations', 'calls-in'] as $key) {
            $state[$key] = (string) $info->{$key};
        }

        return $state;
    }

    private function readXml(string $command, string $element): ?SimpleXMLElement
    {
        $raw = $this->fs->api($command);

        return $raw === false ? null : $this->parseXml($raw, $element);
    }

    private function parseXml(string $xml, string $element): ?SimpleXMLElement
    {
        if (trim($xml) === '' || str_contains($xml, '<!DOCTYPE')) {
            return null;
        }
        $document = simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $document !== false && $document->getName() === $element ? $document : null;
    }

    private function listenerPort(string $url): ?int
    {
        return preg_match('/:(\d+)(?:[;?]|$)/D', $url, $matched) === 1 ? (int) $matched[1] : null;
    }

    private function waitFor(callable $condition): bool
    {
        for ($attempt = 0; $attempt < 40; $attempt++) {
            if ($condition()) {
                return true;
            }
            usleep(100_000);
        }

        return false;
    }
}
