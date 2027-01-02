<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\BillingAccount;
use App\Models\Domain;
use App\Models\Extension;
use App\Models\PbxFaxJob;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Trunk;
use App\Services\Billing\RatingEngine;
use App\Services\PBX\FaxInbox;
use App\Services\PBX\FaxOutbox;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\ManagedFusionPbxGateway;
use App\Services\PBX\PbxMode;
use App\Services\PBX\PbxServiceMonitor;
use App\Services\PBX\QueueReport;
use App\Services\PBX\RecordingQuota;
use App\Services\PBX\SwitchBridgeTree;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class FreeSwitchCdrController extends Controller
{
    public function store(Request $request, FaxInbox $fax, FaxOutbox $outbox, RatingEngine $rating, PbxServiceMonitor $monitor): Response
    {
        $secret = (string) config('nexvary.freeswitch.cdr_secret');
        abort_if($secret === '', 503, 'CDR ingestion is disabled.');
        $managed = $request->getUser() === 'nexvary-managed-cdr';
        abort_unless(($managed && PbxMode::fusionPbx() || $request->getUser() === 'nexvary')
            && hash_equals($secret, (string) $request->getPassword()), 401);

        $xml = $request->getContentTypeFormat() === 'form' ? $request->request->get('cdr') : $request->getContent();
        abort_unless(is_string($xml), 400, 'Missing CDR.');

        return $this->receive($xml, $managed, $fax, $outbox, $rating, $monitor);
    }

    public function replay(string $xml): Response
    {
        abort_unless(PbxMode::fusionPbx(), 503);

        return $this->receive($xml, true, app(FaxInbox::class), app(FaxOutbox::class), app(RatingEngine::class), app(PbxServiceMonitor::class));
    }

    private function receive(string $xml, bool $managed, FaxInbox $fax, FaxOutbox $outbox, RatingEngine $rating, PbxServiceMonitor $monitor): Response
    {
        try {
            $response = $this->ingest($xml, $managed, $fax, $outbox, $rating);
        } catch (Throwable $error) {
            $monitor->recordCdrDelivery(false);
            throw $error;
        }
        $monitor->recordCdrDelivery(true);

        return $response;
    }

    private function ingest(string $xml, bool $managed, FaxInbox $fax, FaxOutbox $outbox, RatingEngine $rating): Response
    {
        abort_if($xml === '', 400, 'Missing CDR.');
        abort_if(strlen($xml) > 1024 * 1024, 413);
        abort_if(str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml), 400, 'Invalid CDR XML.');

        $cdr = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        abort_unless($cdr && $cdr->getName() === 'cdr' && isset($cdr->variables), 400, 'Invalid CDR XML.');

        $vars = $cdr->variables;
        $profile = $cdr->callflow[0]->caller_profile ?? null;
        $uuid = (string) ($vars->uuid ?? $profile?->uuid);
        $start = (int) $vars->start_epoch;
        $end = (int) $vars->end_epoch;
        $answer = (int) $vars->answer_epoch;
        $duration = (int) $vars->duration;
        $billsec = (int) $vars->billsec;
        $managedOutbound = (string) $vars->nexvary_managed_outbound === 'true';
        $gateway = (string) $vars->nexvary_gateway_id;
        $tenantId = (string) $vars->nexvary_tenant_id;
        $rootUuid = strtolower(rawurldecode((string) $vars->nexvary_root_call_uuid));
        $inboundContext = rawurldecode((string) $vars->nexvary_fusionpbx_inbound_context);
        $outboundContext = rawurldecode((string) $vars->nexvary_fusionpbx_outbound_context);
        $nativeInbound = PbxMode::fusionPbx() && $inboundContext !== '';
        $nativeOutbound = PbxMode::fusionPbx() && $outboundContext !== '';
        if ($managed && ! $nativeInbound && ! $nativeOutbound) {
            // The vendor keeps its native CDRs for unmanaged calls.
            return response('', 200);
        }
        if ($nativeInbound || $nativeOutbound) {
            abort_unless(! $nativeInbound || ! $nativeOutbound, 422, 'Conflicting CDR contexts.');
            $context = $nativeInbound ? $inboundContext : $outboundContext;
            // FreeSWITCH calls from a registered extension have an inbound A-leg.
            abort_unless((string) $vars->direction === 'inbound' && Str::isUuid($tenantId)
                && app(ManagedFusionPbxGateway::class)->inboundContext($tenantId) === $context, 422, 'Unknown CDR tenant.');
            $tenant = Tenant::find($tenantId);
        } else {
            $tenant = $this->tenant((string) $vars->domain_name, $tenantId);
        }
        abort_if($tenant === null, 422, 'Unknown CDR tenant.');
        $trunk = Str::isUuid($gateway) ? Trunk::forTenant($tenant->id)->whereKey($gateway)->value('id') : null;
        abort_if(($nativeInbound || $nativeOutbound) && $gateway !== '' && $trunk === null
            && (! Str::isUuid($gateway) || Trunk::withoutGlobalScope(TenantScope::class)->whereKey($gateway)->exists()), 422, 'Unknown CDR gateway.');
        $direction = $nativeInbound ? 'inbound' : ($nativeOutbound || $managedOutbound || $trunk !== null ? 'outbound' : (string) $vars->direction);
        // Reject contradictory timing before insertion so a corrected CDR can
        // still settle the hold. Whole-second epochs may differ by one tick.
        foreach (['start_epoch', 'end_epoch', 'answer_epoch', 'duration', 'billsec', 'bridge_epoch'] as $field) {
            if (isset($vars->{$field})) {
                abort_unless(count($vars->{$field}) === 1 && preg_match('/\A[0-9]{1,12}\z/D', (string) $vars->{$field}),
                    422, 'Invalid CDR timing.');
            }
        }
        abort_unless(($billsec === 0 || ($answer > 0 && $billsec <= $end - $answer + 1))
            && Str::isUuid($uuid) && $start > 0 && $end >= $start
            && ($answer === 0 || ($answer >= $start && $answer <= $end))
            && $duration >= 0 && $billsec >= 0 && $billsec <= $duration
            && in_array($direction, ['inbound', 'outbound', 'internal'], true), 422, 'Invalid CDR fields.');

        // FreeSWITCH URL-encodes channel variables, while caller profile fields are XML-escaped.
        $caller = isset($vars->caller_id_number) ? rawurldecode((string) $vars->caller_id_number) : (string) $profile?->caller_id_number;
        $destination = isset($vars->destination_number) ? rawurldecode((string) $vars->destination_number) : (string) $profile?->destination_number;
        $name = isset($vars->caller_id_name) ? rawurldecode((string) $vars->caller_id_name) : (string) $profile?->caller_id_name;
        $extensionNumber = $direction === 'outbound' ? $caller : $destination;
        if ($nativeInbound) {
            $destination = (string) $vars->nexvary_fusionpbx_did;
            abort_unless(preg_match('/\A[0-9]{3,20}\z/D', $destination), 422, 'Invalid CDR destination.');
        }
        if (! $nativeInbound && ($managedOutbound || $trunk !== null)) {
            $realm = rawurldecode((string) $vars->sip_auth_realm);
            $number = rawurldecode((string) $vars->sip_auth_username);
            $extensionNumber = $realm === ($nativeOutbound ? $outboundContext : $tenant->sipDomain()) && preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $number)
                ? $number : null;
        }
        if ($nativeOutbound && isset($vars->nexvary_outbound_destination)) {
            $destination = rawurldecode((string) $vars->nexvary_outbound_destination);
            abort_unless(preg_match('/\A\+?[0-9]{1,29}\z/D', $destination), 422, 'Invalid CDR destination.');
        }
        // An originated fax has no authenticated inbound SIP leg. Bind accounting to the reserved job.
        $faxId = (string) $vars->nexvary_fax_job;
        $externalFax = ! $managed && $direction === 'outbound' && Str::isUuid($faxId)
            ? PbxFaxJob::forTenant($tenant->id)->where('call_uuid', strtolower($uuid))->whereNotNull('destination')->find($faxId)
            : null;
        if ($externalFax) {
            abort_unless($managedOutbound && (string) $vars->nexvary_admission_attempted === 'true'
                && $gateway === $externalFax->fax_trunk_id, 422, 'Fax route mismatch.');
            $destination = $externalFax->destination;
        }
        // A caller can be answered before the gateway accepts the bridge.
        // A zero bridge epoch is explicit negative evidence. Legacy reports
        // without that field still use the validated answer unless setup failed.
        if ($managedOutbound && ! $nativeInbound && ! $externalFax) {
            $bridged = isset($vars->bridge_epoch) ? (int) $vars->bridge_epoch : null;
            $failed = in_array((string) $vars->hangup_cause, [
                'CALL_REJECTED', 'USER_BUSY', 'NO_ANSWER', 'NO_USER_RESPONSE',
                'UNALLOCATED_NUMBER', 'SUBSCRIBER_ABSENT', 'USER_NOT_REGISTERED', 'ORIGINATOR_CANCEL',
                'RECOVERY_ON_TIMER_EXPIRE',
                'NETWORK_OUT_OF_ORDER', 'NORMAL_TEMPORARY_FAILURE', 'INVALID_NUMBER_FORMAT',
                'INCOMPATIBLE_DESTINATION', 'GATEWAY_DOWN', 'INVALID_GATEWAY',
                'DESTINATION_OUT_OF_ORDER', 'NO_ROUTE_DESTINATION', 'NORMAL_CIRCUIT_CONGESTION',
                'SWITCH_CONGESTION', 'FACILITY_REJECTED',
            ], true);
            if ($bridged === 0 || ($bridged === null && $failed)) {
                $answer = $billsec = 0;
            } elseif ($bridged !== null) {
                abort_unless($bridged >= $start && $bridged <= $end && $answer > 0, 422, 'Invalid bridge timing.');
                $answer = max($answer, $bridged);
                $billsec = min($billsec, $end - $answer);
            }
        }
        $extension = $externalFax
            ? Extension::forTenant($tenant->id)->find($externalFax->fax_source_id, ['id', 'billing_account_id'])
            : ($extensionNumber === null ? null : Extension::forTenant($tenant->id)
                ->where('number', $extensionNumber)->first(['id', 'billing_account_id']));
        $account = $direction === 'outbound' && $extension?->billing_account_id
            ? BillingAccount::forTenant($tenant->id)->where('enabled', true)->whereKey($extension->billing_account_id)->value('id')
            : null;
        $supplierRootUuid = null;
        $rootHold = null;
        if ($rootUuid !== '' && $rootUuid !== strtolower($uuid)) {
            abort_unless($managedOutbound && (string) $vars->nexvary_admission_attempted === 'true'
                && Str::isUuid($rootUuid) && Str::isUuid($gateway) && $trunk !== null, 422, 'Invalid supplier CDR root.');
            $rootHold = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
                ->where('call_uuid', $rootUuid)->first();
            $rootRate = $rootHold?->rate ? json_decode($rootHold->rate, true, flags: JSON_THROW_ON_ERROR) : [];
            $route = $rootRate['route_options'][$gateway] ?? null;
            if ($route === null) {
                foreach ($rootRate['admission_routes'] ?? [] as $admitted) {
                    if (($admitted['gateway_id'] ?? null) === $gateway) {
                        $route = $admitted['quote'] ?? null;
                        break;
                    }
                }
            }
            abort_unless($rootHold && $rootHold->billing_account_id && $rootHold->destination === $destination
                && ($extension?->id === null || $rootHold->extension_id === $extension->id)
                && is_array($route) && ($route['gateway_id'] ?? null) === $gateway,
                422, 'Supplier CDR does not match its trusted root admission.');
            $supplierRootUuid = $rootUuid;
            $account = null;
        }
        $bridgeEdges = $managedOutbound && (string) $vars->nexvary_admission_attempted === 'true'
            ? SwitchBridgeTree::events($vars, strtolower($uuid), $start, $end) : null;
        $recording = rawurldecode((string) $vars->record_path);
        $audio = $cdr->{'call-stats'}?->audio?->inbound;
        $mediaPackets = filter_var((string) ($audio?->media_packet_count ?? ''), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
        $mos = filter_var((string) ($audio?->mos ?? ''), FILTER_VALIDATE_FLOAT,
            ['options' => ['min_range' => 1, 'max_range' => 5]]);

        // SIP display headers never confer access. Match authenticated A-leg
        // credentials and the actual tenant-bound recipient independently.
        $origin = null;
        $recipient = null;
        if (! $managed && ! $externalFax) {
            $auth = rawurldecode((string) $vars->sip_auth_username);
            if (rawurldecode((string) $vars->sip_auth_realm) === $tenant->sipDomain()
                && preg_match(FusionPbxConfigService::EXTENSION_NUMBER_PATTERN, $auth)) {
                $origin = Extension::forTenant($tenant->id)->whereNull('deleted_at')->where('number', $auth)->first();
            }
            if ($direction !== 'outbound' && $extension && $destination === $extensionNumber) {
                $recipient = Extension::forTenant($tenant->id)->whereNull('deleted_at')->find($extension->id);
            }
        }
        // A second privacy flag must never be hidden by a leading "none".
        $flags = array_map(static fn ($v) => $v !== null && count($v) > 1
            ? 'ambiguous' : strtolower(trim(rawurldecode((string) $v))), [
                $vars->sip_privacy, $vars->sip_h_Privacy, $vars->{'sip_h_X-Nexvary-Privacy'},
                $vars->privacy_hide_number, $vars->privacy_hide_name, $vars->nexvary_private_attempt,
                $profile?->privacy_hide_number, $profile?->privacy_hide_name,
            ]);
        $masked = array_diff($flags, ['', 'none', 'false', '0']) !== []
            || preg_match('/anonymous|private|withheld|restricted|unknown|unavailable|مخفي|مجهول/iu', $name.' '.$caller)
            || preg_match('/anonymous|restricted/i', rawurldecode((string) $vars->sip_from_user));

        $record = QueueReport::fields($tenant, $vars, $end) + [
            'phone_origin' => $origin?->phoneScope(),
            'phone_recipient' => $recipient?->phoneScope(),
            'phone_private' => (bool) $masked,
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'uuid' => strtolower($uuid),
            'supplier_root_call_uuid' => $supplierRootUuid,
            'switch_bridge_peers' => json_encode(array_keys(is_array($bridgeEdges) ? $bridgeEdges : []), JSON_THROW_ON_ERROR),
            'direction' => $direction,
            'caller_id_number' => Str::substr(str_replace("\0", '', $caller), 0, 30),
            'caller_id_name' => Str::substr(str_replace("\0", '', $name), 0, 255) ?: null,
            'destination_number' => Str::substr(str_replace("\0", '', $destination), 0, 30),
            'started_at' => now()->setTimestamp($start),
            'answered_at' => $answer > 0 ? now()->setTimestamp($answer) : null,
            'ended_at' => now()->setTimestamp($end),
            'duration_seconds' => $duration,
            'billable_seconds' => $billsec,
            'billable' => $billsec > 0,
            'sip_failure' => $direction === 'outbound' && !$answer ? $this->sipFailure($vars) : null,
            'hangup_cause' => Str::substr((string) $vars->hangup_cause, 0, 50) ?: null,
            'extension_id' => $extension?->id,
            'billing_account_id' => $account,
            'trunk_id' => $trunk,
            'caller_leg_media_packets' => $trunk !== null && $answer > 0 && $mediaPackets !== false ? $mediaPackets : null,
            'caller_leg_mos' => $trunk !== null && $answer > 0 && $mediaPackets !== false && $mos !== false ? $mos : null,
            'recording_path' => Str::substr(str_replace("\0", '', $recording), 0, 255) ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (! $nativeInbound && $managedOutbound && (string) $vars->nexvary_admission_attempted === 'true') {
            $edges = $bridgeEdges;
            DB::transaction(function () use ($tenant, $record, $rating, $edges, $supplierRootUuid, $rootHold) {
                $observed = $record;
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $reservations = DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
                    ->where('call_uuid', $record['uuid']);
                $held = $reservations->first();
                $heldAccount = $held?->billing_account_id;
                if ($heldAccount !== null && ($held->hold_released_at === null || $held->ended_at === null)) {
                    // Match the account-first locking order used by the rating engine.
                    BillingAccount::forTenant($tenant->id)->whereKey($heldAccount)->lockForUpdate()->firstOrFail();
                }
                if ($held !== null) {
                    $record['extension_id'] = Extension::forTenant($tenant->id)->whereKey($held->extension_id)->value('id');
                    $record['destination_number'] = $held->destination;
                    $record['billing_account_id'] = $heldAccount ?? $record['billing_account_id'];
                }
                $heldRate = $held?->rate ? json_decode($held->rate, true, flags: JSON_THROW_ON_ERROR) : [];
                $serial = isset($heldRate['serial_path']);
                $bridgePending = isset($heldRate['bridge_wait']);
                $inserted = DB::table('call_records')->insertOrIgnore($record);
                if ($held === null) {
                    if (!$inserted) {
                        $saved = DB::table('call_records')->where('tenant_id', $tenant->id)
                            ->where('uuid', $record['uuid'])->first();
                        $peerMismatch = $saved && $saved->switch_bridge_peers !== $record['switch_bridge_peers'];
                        $changed = !$saved || $saved->supplier_root_call_uuid !== $record['supplier_root_call_uuid']
                            || $saved->trunk_id !== $record['trunk_id']
                            || $saved->destination_number !== $record['destination_number']
                            || (int) $saved->billable_seconds !== (int) $record['billable_seconds']
                            || $saved->started_at !== $record['started_at']->toDateTimeString()
                            || $saved->ended_at !== $record['ended_at']->toDateTimeString() || $peerMismatch;
                        if ($changed) {
                            if ($saved) {
                                DB::table('cdr_settlement_conflicts')->insertOrIgnore([
                                    'tenant_id' => $tenant->id, 'call_record_id' => $saved->id,
                                    'reported_seconds' => $record['billable_seconds'], 'reported_end' => $record['ended_at'],
                                    'detected_at' => now(),
                                ]);
                            }
                            if ($rootHold?->billing_account_id && $rootHold->rate) {
                                $rootRate = json_decode($rootHold->rate, true, flags: JSON_THROW_ON_ERROR);
                                $rootRate['bridge_conflict'] = true;
                                $rootRate['bridge_state'] = SwitchBridgeTree::CONFLICT_REVIEW;
                                DB::table('outbound_call_reservations')->where('tenant_id', $tenant->id)
                                    ->where('call_uuid', $supplierRootUuid)
                                    ->update(['rate' => json_encode($rootRate, JSON_THROW_ON_ERROR)]);
                            }
                            return;
                        }
                    }
                    if ($supplierRootUuid !== null && $rootHold?->billing_account_id
                        && DB::table('call_records')->where('tenant_id', $tenant->id)
                            ->where('uuid', $supplierRootUuid)->where('billing_account_id', $rootHold->billing_account_id)->exists()) {
                        $rating->settleReservation($tenant->id, $rootHold->billing_account_id, $supplierRootUuid);
                    }
                    return;
                }
                $saved = DB::table('call_records')->where('tenant_id', $tenant->id)
                    ->where('uuid', $record['uuid'])->firstOrFail([
                        'id', 'billable_seconds', 'ended_at', 'started_at', 'answered_at', 'extension_id',
                        'billing_account_id', 'destination_number', 'trunk_id',
                    ]);
                $prior = ! $inserted && $held->rate ? json_decode($held->rate, true, flags: JSON_THROW_ON_ERROR) : [];
                $changed = isset($prior['received_edges'])
                    && $prior['received_edges'] !== SwitchBridgeTree::eventsFingerprint($observed, $edges);
                $recordChanged = ! $inserted && ((int) $saved->billable_seconds !== (int) $record['billable_seconds']
                    || $saved->ended_at !== $record['ended_at']->toDateTimeString()
                    || $saved->started_at !== $record['started_at']->toDateTimeString()
                    || $saved->answered_at !== $record['answered_at']?->toDateTimeString()
                    || $saved->extension_id !== $observed['extension_id']
                    || $saved->billing_account_id !== $observed['billing_account_id']
                    || $saved->destination_number !== $observed['destination_number']
                    || $saved->trunk_id !== $observed['trunk_id']);
                $priorEdges = $prior['switch_edges'] ?? [];
                $newEdges = $edges ?? [];
                $evidenceOnlyAdded = ! $recordChanged && isset($prior['bridge_wait'])
                    && ! array_diff_key($priorEdges, $newEdges)
                    && ! array_diff_assoc(array_intersect_key($priorEdges, $newEdges), $newEdges);
                if (! $inserted && (($changed && ! $evidenceOnlyAdded) || $recordChanged)) {
                    if (isset($prior['bridge_wait'])) {
                        $prior['bridge_conflict'] = true;
                        $prior['bridge_state'] = SwitchBridgeTree::CONFLICT_REVIEW;
                        $reservations->update(['rate' => json_encode($prior, JSON_THROW_ON_ERROR)]);
                    }
                    // Quarantine conflicting evidence without rewriting the original charge or storing raw SIP.
                    DB::table('cdr_settlement_conflicts')->insertOrIgnore([
                        'tenant_id' => $tenant->id, 'call_record_id' => $saved->id,
                        'reported_seconds' => $record['billable_seconds'], 'reported_end' => $record['ended_at'],
                        'detected_at' => now(),
                    ]);

                    return;
                }
                if ($held->hold_released_at !== null && $held->ended_at !== null) {
                    return;
                }
                $final = ['ended_at' => $saved->ended_at];
                if ($held->hold_released_at === null && ($heldAccount === null || $saved->billable_seconds === 0)) {
                    $final['hold_released_at'] = now();
                }
                // A timeout frees capacity only. The first late CDR still settles the original tariff.
                $reservations->update($final);

                $retryPendingBridge = isset($heldRate['bridge_wait']);
                if ($heldAccount !== null && ! isset($heldRate['route_options']) && $held->rate && ! $serial
                    && ($inserted || $retryPendingBridge || $edges !== null)) {
                    $linked = app(SwitchBridgeTree::class)->capture($held, $observed, $edges);
                    if ($linked === false) {
                        return;
                    }
                    $serial = $linked ?? false;
                    $bridgePending = $linked === null && $bridgePending;
                }
                if ($heldAccount !== null && !$bridgePending && !$serial && $saved->billable_seconds === 0
                    && isset($heldRate['included_seconds'])) {
                    app(\App\Services\Billing\BundlePreview::class)->settle($tenant->id, $heldAccount, $record['uuid'], 0);
                }
                if ($heldAccount !== null && isset($heldRate['route_options'])) {
                    $rating->settleReservation($tenant->id, $heldAccount, $record['uuid']);
                } elseif ($heldAccount !== null && ! $bridgePending && ($serial || $saved->billable_seconds > 0)) {
                    $rating->settleReservation($tenant->id, $heldAccount, $record['uuid']);
                }
            });
        } elseif (isset($record['queue_id']) && (string) $vars->cc_exit_key === '9') {
            DB::transaction(function () use ($tenant, $vars, $record) {
                if (DB::table('call_records')->insertOrIgnore($record) === 1) {
                    QueueReport::requestCallback($tenant, $vars, $record);
                }
            });
        } else {
            DB::table('call_records')->insertOrIgnore($record);
        }

        if ($direction === 'outbound') {
            $outbox->finish($tenant, $uuid, $end, $vars);
        } else {
            $fax->receive($tenant, $uuid, $end, $vars);
        }

        if (isset($tenant->settings['mailbox_holds'][$record['uuid']])) {
            app(\App\Services\PBX\MailboxCapacity::class)->release($tenant, $record['uuid']);
        }
        if (isset($tenant->settings['recording_capacity_holds'][$record['uuid']])) {
            app(RecordingQuota::class)->release($tenant, $record['uuid']);
        }

        return response('', 200);
    }

    // Diagnostics only. Never use a peer phrase or an unconfirmed SIP code for rating.
    private function sipFailure(\SimpleXMLElement $vars): ?int
    {
        $codes = [];
        foreach (['sip_term_status' => '', 'proto_specific_hangup_cause' => 'sip:'] as $field => $prefix) {
            if (!isset($vars->{$field})) {
                continue;
            }
            if (count($vars->{$field}) !== 1
                || !preg_match('/^'.$prefix.'([456][0-9]{2})$/D', rawurldecode((string) $vars->{$field}), $match)) {
                return null;
            }
            $codes[(int) $match[1]] = true;
        }

        return count($codes) === 1 ? array_key_first($codes) : null;
    }

    private function tenant(string $domain, string $tenantId): ?Tenant
    {
        if ($domain === '') {
            return Str::isUuid($tenantId) ? Tenant::find($tenantId) : null;
        }

        $domain = strtolower(rawurldecode($domain));
        // A disabled or deleted case variant must not redirect a CDR to another tenant.
        $domains = Domain::withTrashed()->whereRaw('LOWER(name) = ?', [$domain])->limit(2)->get();
        if ($domains->count() > 1) {
            return null;
        }
        $assigned = $domains->first();
        if ($assigned && (! $assigned->enabled || $assigned->trashed() || ! in_array($assigned->type, ['sip', 'both'], true))) {
            return null;
        }

        $tenant = $assigned?->tenant;
        if (! $assigned && str_ends_with($domain, '.pbx')) {
            $matches = Tenant::whereRaw('LOWER(slug) = ?', [substr($domain, 0, -4)])->limit(2)->get();
            $candidate = $matches->first();
            if ($matches->count() === 1 && strtolower($candidate->sipDomain()) === $domain) {
                $tenant = $candidate;
            }
        }

        return $tenantId === '' || $tenant?->id === $tenantId ? $tenant : null;
    }
}
