<?php

namespace App\Services\PBX;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Active-call control via FreeSWITCH ESL.
 * All operations are tenant-scoped: tenant_id is verified against the channel
 * domain variable before accepting the UUID.
 */
class ActiveCallService
{
    public function __construct(private FreeSwitchService $fs) {}

    // ── Active calls ──────────────────────────────────────────────────────────

    /**
     * List active calls belonging to a tenant (filtered by domain).
     */
    public function getCallsForTenant(?string $tenantId, bool $consultationCandidates = false): array
    {
        return $this->readCallsForTenant($tenantId, $consultationCandidates) ?? [];
    }

    public function readCallsForTenant(?string $tenantId, bool $consultationCandidates = false): ?array
    {
        $tenant = $tenantId === null ? null : Tenant::find($tenantId);
        if (!$tenant || !$this->fs->connect()) {
            return null;
        }

        $domain = $tenant->sipDomain();

        try {
            $calls = $this->fs->readActiveCalls();
            if ($calls === null) {
                return null;
            }

            return array_values(array_filter($calls, function ($call) use ($domain, $consultationCandidates) {
                $uuid = $call['uuid'] ?? null;
                if (!is_string($uuid) || !Str::isUuid($uuid) || !$this->callBelongsToDomain($uuid, $domain)) {
                    return false;
                }
                if (!$consultationCandidates) {
                    return true;
                }
                $peer = $call['b_uuid'] ?? null;

                return is_string($peer) && Str::isUuid($peer) && $this->callBelongsToDomain($peer, $domain)
                    && trim((string) $this->fs->api("uuid_getvar {$uuid} signal_bond")) === $peer
                    && trim((string) $this->fs->api("uuid_getvar {$peer} signal_bond")) === $uuid;
            }));
        } finally {
            $this->fs->disconnect();
        }
    }

    public function readCallCountForTenant(string $tenantId): ?int
    {
        $tenant = Tenant::find($tenantId);
        if (!$tenant || !$this->fs->connect()) {
            return null;
        }

        try {
            $channels = $this->fs->readChannels();
            if ($channels === null) {
                return null;
            }

            $domain = $tenant->sipDomain();
            $owned = [];
            foreach ($channels as $channel) {
                $uuid = $channel['uuid'] ?? null;
                if (!is_string($uuid) || !Str::isUuid($uuid)) {
                    return null;
                }
                $observedDomain = trim((string) $this->fs->api("uuid_getvar {$uuid} domain_name"));
                if ($observedDomain === '') {
                    return null;
                }
                if ($observedDomain !== $domain) {
                    continue;
                }
                $bond = trim((string) $this->fs->api("uuid_getvar {$uuid} signal_bond"));
                if ($bond === '-ERR No such channel!') {
                    continue;
                }
                if ($bond !== '_undef_' && !Str::isUuid($bond)) {
                    return null;
                }
                $owned[$uuid] = $bond;
            }

            // Count a reciprocal bridge once, and a leg without an owned peer once.
            $count = count($owned);
            foreach ($owned as $uuid => $peer) {
                if (strcmp($uuid, $peer) < 0 && ($owned[$peer] ?? null) === $uuid) {
                    $count--;
                }
            }

            return $count;
        } finally {
            $this->fs->disconnect();
        }
    }

    public function readOutboundGatewayCallCount(string $tenantId, string $gatewayId): ?int
    {
        $tenant = Tenant::find($tenantId);
        if ($tenant === null || !$this->fs->connect()) {
            return null;
        }

        try {
            $calls = $this->fs->readActiveCalls();
            // Keep the synchronous detail page bounded during bursts. The
            // gateway marker is on the originating leg, once per routed call.
            if ($calls === null || count($calls) > 32) {
                return null;
            }

            $domain = $tenant->sipDomain();
            $count = 0;
            foreach ($calls as $call) {
                $uuid = $call['uuid'] ?? null;
                if (!is_string($uuid) || !Str::isUuid($uuid)) {
                    return null;
                }
                $observedDomain = trim((string) $this->fs->api("uuid_getvar {$uuid} domain_name"));
                if ($observedDomain === '') {
                    return null;
                }
                if ($observedDomain !== $domain) {
                    continue;
                }
                $observedGateway = trim((string) $this->fs->api("uuid_getvar {$uuid} nexvary_gateway_id"));
                if ($observedGateway === '') {
                    return null;
                }
                if ($observedGateway === $gatewayId) {
                    $count++;
                }
            }

            return $count;
        } finally {
            $this->fs->disconnect();
        }
    }

    public function hangup(string $uuid, ?string $tenantId): bool
    {
        if ($tenantId === null || !Str::isUuid($uuid)) {
            return false;
        }

        $tenant = Tenant::find($tenantId);
        if (!$tenant || !$this->fs->connect()) {
            return false;
        }

        try {
            if (!$this->callBelongsToDomain($uuid, $tenant->sipDomain())) {
                return false;
            }

            $response = $this->fs->api("uuid_kill {$uuid}");

            return is_string($response) && str_starts_with(trim($response), '+OK');
        } finally {
            $this->fs->disconnect();
        }
    }

    private function callBelongsToDomain(string $uuid, string $domain): bool
    {
        return trim((string) $this->fs->api("uuid_getvar {$uuid} domain_name")) === $domain;
    }

    private function channelAndPeerBelongToDomain(string $uuid, string $domain): bool
    {
        if (!$this->callBelongsToDomain($uuid, $domain)) {
            return false;
        }

        // Transferring or rebridging this leg can also affect its current peer.
        $partner = trim((string) $this->fs->api("uuid_getvar {$uuid} signal_bond"));

        return $partner === '_undef_' || (Str::isUuid($partner) && $this->callBelongsToDomain($partner, $domain));
    }

    // ── Hold / Resume ─────────────────────────────────────────────────────────

    public function hold(string $uuid, string $tenantId, ?string $mohClass = null): bool
    {
        if ($mohClass !== null && !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,63}\z/', $mohClass)) {
            return false;
        }

        return $this->controlHold($uuid, $tenantId, function () use ($uuid, $mohClass) {
            return ($mohClass === null || $this->fs->setMoh($uuid, $mohClass))
                && $this->fs->holdCall($uuid);
        });
    }

    public function resume(string $uuid, string $tenantId): bool
    {
        return $this->controlHold($uuid, $tenantId, fn () => $this->fs->resumeCall($uuid));
    }

    private function controlHold(string $uuid, string $tenantId, \Closure $operation): bool
    {
        $tenant = Str::isUuid($uuid) ? Tenant::find($tenantId) : null;
        if (!$tenant || !$this->fs->connect()) {
            return false;
        }

        try {
            return $this->channelAndPeerBelongToDomain($uuid, $tenant->sipDomain())
                && $operation();
        } finally {
            $this->fs->disconnect();
        }
    }

    // ── Transfer ──────────────────────────────────────────────────────────────

    /**
     * Blind transfer: redirect the call to a new destination without consultation.
     */
    public function blindTransfer(string $uuid, string $destination, string $tenantId): bool
    {
        if (!Str::isUuid($uuid) || !preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $destination)) {
            return false;
        }

        return $this->controlTransfer($tenantId, fn (string $domain) =>
            $this->channelAndPeerBelongToDomain($uuid, $domain)
                && $this->fs->transferCall($uuid, $destination, $domain));
    }

    /**
     * Attended (consultative) transfer: bridge original call with the consult leg.
     */
    public function attendedTransfer(string $origUuid, string $consultUuid, string $tenantId): bool
    {
        if (!Str::isUuid($origUuid) || !Str::isUuid($consultUuid) || strcasecmp($origUuid, $consultUuid) === 0) {
            return false;
        }

        return $this->controlTransfer($tenantId, function (string $domain) use ($tenantId, $origUuid, $consultUuid) {
            if (!$this->channelAndPeerBelongToDomain($origUuid, $domain)
                || !$this->channelAndPeerBelongToDomain($consultUuid, $domain)
                || !$this->fs->attendedTransfer($origUuid, $consultUuid)) {
                return false;
            }

            // The ESL client checked both signal_bonds. Never retry a completed
            // switch command if saving evidence fails. XML CDRs can still link it.
            try {
                app(SwitchBridgeTree::class)->confirmed($tenantId, strtolower($origUuid), strtolower($consultUuid));
            } catch (\Throwable) {
                Log::warning('Could not persist confirmed bridge. Awaiting CDR evidence.');
            }

            return true;
        });
    }

    private function controlTransfer(string $tenantId, \Closure $operation): bool
    {
        $tenant = Tenant::find($tenantId);
        if (!$tenant) {
            return false;
        }

        // Blind and attended transfers may affect the current partner leg too.
        return Cache::lock("pbx:transfer:{$tenant->id}", 60)->get(function () use ($tenant, $operation) {
            if (!$this->fs->connect()) {
                return false;
            }

            try {
                return $operation($tenant->sipDomain());
            } finally {
                $this->fs->disconnect();
            }
        });
    }

    // ── Parking ───────────────────────────────────────────────────────────────

    /**
     * Park a call in the valet lot.
     * Returns the slot number ('') on failure.
     */
    public function park(string $uuid, string $tenantId): string
    {
        $tenant = Tenant::find($tenantId);
        if (!$tenant || !Str::isUuid($uuid)) {
            return '';
        }

        return Cache::lock("pbx:parking:{$tenant->id}", 60)->get(function () use ($uuid, $tenant) {
            if (!$this->fs->connect()) {
                return '';
            }

            try {
                return $this->channelAndPeerBelongToDomain($uuid, $tenant->sipDomain())
                    ? $this->fs->parkCall($uuid, $tenant->id)
                    : '';
            } finally {
                $this->fs->disconnect();
            }
        }) ?: '';
    }

    /**
     * Retrieve a parked call by bridge with the retriever's UUID.
     */
    public function pickup(string $retrieveUuid, string $slot, string $tenantId): bool
    {
        $tenant = Tenant::find($tenantId);
        if (!$tenant || !Str::isUuid($retrieveUuid) || !preg_match('/^7\d{2}$/D', $slot)) {
            return false;
        }

        return Cache::lock("pbx:parking:{$tenant->id}", 60)->get(function () use ($retrieveUuid, $slot, $tenant) {
            if (!$this->fs->connect()) {
                return false;
            }

            try {
                $domain = $tenant->sipDomain();
                if (!$this->channelAndPeerBelongToDomain($retrieveUuid, $domain)) {
                    return false;
                }

                $parked = array_column($this->parkedCallsForTenant($tenant), 'uuid', 'slot');
                $parkedUuid = $parked[$slot] ?? null;
                if ($parkedUuid !== null && !in_array($retrieveUuid, $parked, true)
                    && $this->channelAndPeerBelongToDomain($parkedUuid, $domain)) {
                    return $this->fs->pickupParked($retrieveUuid, $parkedUuid, $tenant->id);
                }

                return false;
            } finally {
                $this->fs->disconnect();
            }
        });
    }

    /**
     * List parked calls for a tenant.
     */
    public function listParked(string $tenantId): array
    {
        $tenant = Tenant::find($tenantId);
        if (!$tenant || !$this->fs->connect()) {
            return [];
        }

        try {
            return $this->parkedCallsForTenant($tenant);
        } finally {
            $this->fs->disconnect();
        }
    }

    private function parkedCallsForTenant(Tenant $tenant): array
    {
        $domain = $tenant->sipDomain();

        return array_values(array_filter($this->fs->listParkedCalls($tenant->id), function ($call) use ($domain) {
            $uuid = $call['uuid'] ?? null;

            return is_string($uuid) && Str::isUuid($uuid) && $this->callBelongsToDomain($uuid, $domain);
        }));
    }

    // ── MoH ──────────────────────────────────────────────────────────────────

    public function applyMoh(string $uuid, string $mohClass, string $tenantId): bool
    {
        if (! $this->verifyTenantOwnership($uuid, $tenantId)) {
            return false;
        }

        if (! $this->fs->connect()) {
            return false;
        }

        try {
            return $this->fs->setMoh($uuid, $mohClass);
        } finally {
            $this->fs->disconnect();
        }
    }

    // ── Tenant verification ────────────────────────────────────────────────────

    /**
     * Verify that a call UUID belongs to the given tenant's domain.
     * This prevents one tenant from controlling another tenant's calls.
     */
    private function verifyTenantOwnership(string $uuid, string $tenantId): bool
    {
        $tenant = Tenant::find($tenantId);
        if (! $tenant) {
            Log::warning('ActiveCallService: tenant not found', ['tenant_id' => $tenantId]);
            return false;
        }

        $domain = $tenant->sipDomain();

        if (! $this->fs->connect()) {
            return false;
        }

        try {
            $belongsToTenant = $this->callBelongsToDomain($uuid, $domain);
        } finally {
            $this->fs->disconnect();
        }

        if (!$belongsToTenant) {
            Log::warning('ActiveCallService: cross-tenant call access denied', [
                'uuid'          => $uuid,
                'tenant_id' => $tenantId,
            ]);
            return false;
        }

        return true;
    }
}
