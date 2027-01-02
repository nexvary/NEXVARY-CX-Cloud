<?php

namespace App\Services\PBX;

use App\Models\CallFreeze;
use App\Models\Extension;
use App\Models\PbxFaxJob;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use Throwable;

class FaxOutbox
{
    public function __construct(
        private readonly FaxInbox $inbox,
        private readonly FaxTransmitDocument $documents,
        private readonly FreeSwitchService $switch,
        private readonly FaxRoute $routes,
        private readonly OutboundAdmission $admission,
    ) {}

    public function available(): bool
    {
        return $this->enabled() && $this->inbox->available() && $this->documents->available();
    }

    public function queue(Tenant $tenant, User $actor, string $extensionId, UploadedFile $document, ?string $destinationNumber = null, bool $report = false, int $delay = 0, ?string $mailDigest = null): PbxFaxJob
    {
        abort_unless($this->available(), 503, __('fax.outbox_unavailable'));
        $notices = app(FaxEmailNotice::class);
        $address = $report ? $notices->reportRecipient($tenant, $actor) : null;
        abort_if($report && !$address, 403);
        $source = $this->target($tenant, $extensionId);
        if ($source === null) {
            throw ValidationException::withMessages(['extension_id' => __('fax.extension_unavailable')]);
        }

        $route = null;
        if ($destinationNumber !== null) {
            $route = $this->routes->resolve($tenant, $actor, $source, $destinationNumber);
            if (!$route) {
                throw ValidationException::withMessages(['destination' => __('fax.route_unavailable')]);
            }
        }

        $id = Str::uuid()->toString();
        $destination = $this->path($tenant->id, $id);
        abort_unless($destination !== null, 503, __('fax.outbox_unavailable'));
        $directory = dirname($destination);
        foreach ([dirname($directory), $directory] as $path) {
            if (!is_dir($path) && @mkdir($path, 02770)) {
                abort_unless(chmod($path, 02770), 503, __('fax.outbox_unavailable'));
            }
            abort_unless(realpath($path) === $path && is_writable($path), 503, __('fax.outbox_unavailable'));
        }
        $temporary = tempnam($directory, '.outgoing-');
        abort_unless(is_string($temporary), 503, __('fax.outbox_unavailable'));

        try {
            abort_unless(dirname($temporary) === $directory, 503, __('fax.outbox_unavailable'));
            $pages = $this->documents->convert($document, $temporary);
            // Ghostscript writes the conversion time into TIFF metadata. Identify
            // repeated uploads by source bytes and verify the actual TIFF at dispatch.
            $sourceDigest = hash_file('sha256', $document->getRealPath());
            $digest = hash_file('sha256', $temporary);
            abort_unless(is_string($sourceDigest) && is_string($digest) && chmod($temporary, 0660), 503, __('fax.outbox_unavailable'));
            $job = new PbxFaxJob(['tenant_id' => $tenant->id, 'extension_id' => $destinationNumber === null ? $extensionId : null,
                'fax_source_id' => $destinationNumber !== null ? $extensionId : null, 'actor_id' => $actor->id,
                'destination' => $destinationNumber, 'fax_route_id' => $route['route'] ?? null, 'fax_trunk_id' => $route['trunk'] ?? null,
                'pages' => $pages, 'sha256' => $digest, 'source_sha256' => $sourceDigest, 'state' => 'queued']);
            $job->id = $id;
            if ($delay > 0) {
                $job->available_at = now()->addMinutes($delay);
            }
            if ($address) {
                $job->report_fingerprint = $notices->reportToken($actor, $address);
            }
            DB::transaction(function () use ($job, $temporary, $destination, $mailDigest): void {
                // Serialize the final check and publication, not the conversion.
                $locked = Tenant::whereKey($job->tenant_id)->lockForUpdate()->firstOrFail();
                abort_unless(FaxUsage::allows($locked, $job->actor_id, 'send'), 403);
                if ($mailDigest !== null) {
                    $inserted = DB::table('fax_mail_claims')->insertOrIgnore([
                        'tenant_id' => $job->tenant_id, 'job_id' => $job->id, 'digest' => $mailDigest, 'created_at' => now(),
                    ]);
                    abort_unless($inserted, 409);
                }
                if ($this->duplicate($job)) {
                    throw ValidationException::withMessages(['document' => __('fax.duplicate')]);
                }
                $job->saveOrFail();
                FaxUsage::record($locked, $job->id, $job->actor_id, $job->pages, filesize($temporary));
                $this->auditState($job, 'queued');
                abort_unless(@link($temporary, $destination), 503, __('fax.outbox_unavailable'));
            });

            return $job;
        } catch (Throwable $failure) {
            if (is_file($destination) && !is_link($destination) && fileinode($temporary) === fileinode($destination)) {
                @unlink($destination);
            }
            throw $failure;
        } finally {
            @unlink($temporary);
        }
    }

    // Both publication and retry hold the tenant lock while testing and changing state.
    private function auditState(PbxFaxJob|\stdClass $job, string $state): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $job->tenant_id, 'user_id' => $job->actor_id,
            'action' => 'fax.job.'.$state, 'created_at' => now(), 'updated_at' => now(),
            'new_values' => json_encode(['job_id' => $job->id, 'attempt_id' => $job->call_uuid], JSON_THROW_ON_ERROR),
        ]);
    }

    private function duplicate(PbxFaxJob $job): bool
    {
        return PbxFaxJob::forTenant($job->tenant_id)
            ->whereKeyNot($job->id)
            ->where('actor_id', $job->actor_id)->where('destination', $job->destination)
            ->where('extension_id', $job->extension_id)->where('fax_source_id', $job->fax_source_id)
            ->where(function ($query) use ($job) {
                $query->where('sha256', $job->sha256);
                if ($job->source_sha256 !== null) {
                    $query->orWhere('source_sha256', $job->source_sha256);
                }
            })
            ->where(fn ($query) => $query->whereIn('state', ['queued', 'dispatching', 'submitted', 'uncertain'])
                ->orWhere('created_at', '>=', now()->subMinutes(2))
                ->orWhere(fn ($recent) => $recent->where('state', 'delivered')
                    ->where('finished_at', '>=', now()->subMinutes(2))))
            ->exists();
    }

    public function dispatch(): int
    {
        if (!$this->enabled()) {
            return 0;
        }

        DB::table('pbx_fax_jobs')->where('state', 'dispatching')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['state' => 'uncertain', 'updated_at' => now()]);
        DB::table('pbx_fax_jobs')->where('state', 'submitted')->where('updated_at', '<', now()->subHours(2))
            ->update(['state' => 'uncertain', 'updated_at' => now()]);
        $jobs = DB::table('pbx_fax_jobs')->where('state', 'queued')
            ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->orderBy('created_at')->orderBy('id')->limit(10)->get();
        $processed = 0;
        foreach ($jobs as $job) {
            // A scheduled retry retains the previous UUID so a late report can stop it.
            $pending = DB::table('pbx_fax_jobs')->where('id', $job->id)->where('tenant_id', $job->tenant_id)
                ->where('state', 'queued')->where('call_uuid', $job->call_uuid)
                ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()));
            $tenant = Tenant::where('status', 'active')->find($job->tenant_id);
            $extensionId = $job->destination !== null ? $job->fax_source_id : $job->extension_id;
            $target = $tenant && $extensionId ? $this->target($tenant, $extensionId) : null;
            $path = $this->path($job->tenant_id, $job->id);
            $revoked = $job->call_uuid !== null && ($job->destination !== null
                || !config('nexvary.freeswitch.fax_internal_retry')
                || !User::where('tenant_id', $job->tenant_id)->where('active', true)->find($job->actor_id)?->hasRole('admin'));
            if ($revoked || !$tenant || !$job->actor_id || !FaxUsage::allows($tenant, $job->actor_id, 'send') || $target === null || $path === null || realpath($path) !== $path || !is_file($path) || !is_readable($path)
                || filesize($path) > 24 * 1024 * 1024 || !hash_equals($job->sha256, (string) hash_file('sha256', $path))) {
                DB::transaction(function () use ($pending, $job) {
                    if ($pending->update(['state' => 'failed', 'finished_at' => now(), 'updated_at' => now()])) {
                        $this->auditState($job, 'failed');
                        if ($job->actor_id) {
                            app(\App\Services\Notifications\DeviceOutbox::class)->publish($job->tenant_id, $job->actor_id,
                                'fax_failed', $job->id.'|'.($job->call_uuid ?? 'preflight'));
                        }
                    }
                });
                continue;
            }

            $domain = $tenant->sipDomain();
            $frozen = CallFreeze::active()->where('tenant_id', $tenant->id)->where('scope', 'tenant')->exists();
            $external = $job->destination !== null;
            $available = $external ? true : ($frozen ? false : $this->switch->hasSofiaContact($target->number, $domain));
            if ($available === null) {
                break;
            }
            if (!$available) {
                $pending
                    ->update(['available_at' => now()->addMinutes(2), 'updated_at' => now()]);

                continue;
            }

            $channel = Str::uuid()->toString();
            $key = ['id' => $job->id, 'tenant_id' => $tenant->id];
            $claimed = DB::transaction(function () use ($pending, $channel, $tenant, $job) {
                if (!$pending
                    ->update(['state' => 'dispatching', 'call_uuid' => $channel, 'updated_at' => now()])) {
                    return false;
                }
                DB::table('fax_attempts')->insert(['tenant_id' => $tenant->id, 'job_id' => $job->id,
                    'call_uuid' => $channel, 'state' => 'dispatching', 'started_at' => now()]);

                return true;
            });
            if (!$claimed) {
                continue;
            }

            $options = "origination_uuid={$channel},originate_timeout=15,ignore_early_media=true,absolute_codec_string=PCMU,domain_name={$domain},nexvary_tenant_id={$tenant->id},nexvary_fax_job={$job->id},fax_enable_t38=true";
            $endpoint = "user/{$target->number}@{$domain}";
            if ($external) {
                $route = $this->routes->resolve($tenant, User::find($job->actor_id), $target, $job->destination);
                $seconds = $route && $route['route'] === $job->fax_route_id && $route['trunk'] === $job->fax_trunk_id
                    ? $this->admission->admit($tenant->id, $channel, $domain, $target->number, $job->destination) : null;
                if (!is_int($seconds) || $seconds < 1) {
                    DB::table('fax_attempts')->where('call_uuid', $channel)->update(['state' => 'denied', 'finished_at' => now()]);
                    DB::table('pbx_fax_jobs')->where($key)->where('call_uuid', $channel)->where('state', 'dispatching')
                        ->update(['state' => 'failed', 'finished_at' => now(), 'updated_at' => now()]);
                    continue;
                }
                $endpoint = "sofia/gateway/nexvary-{$route['trunk']}/{$route['dial']}";
                $options .= ",origination_caller_id_number={$route['caller']},nexvary_gateway_id={$route['trunk']}"
                    .",nexvary_managed_outbound=true,nexvary_admission_attempted=true,fax_enable_t38_insist=false"
                    .",execute_on_answer='sched_hangup +{$seconds} ALLOTTED_TIMEOUT'";
            }
            try {
                $command = "originate {{$options}}{$endpoint} &txfax({$path})";
                $reply = $external ? $this->switch->bgapi($command) : $this->switch->api($command);
            } catch (Throwable) {
                $reply = false;
            }
            $reply = is_string($reply) ? trim($reply) : '';
            $state = match (true) {
                $external && preg_match('/\+OK Job-UUID: [0-9a-f-]{36}/i', $reply) === 1 => 'submitted',
                !$external && $reply === '+OK '.$channel => 'submitted',
                !$external && str_starts_with($reply, '-ERR ') => 'failed',
                default => 'uncertain',
            };
            DB::transaction(function () use ($key, $channel, $state, $reply, $external, $job) {
                $current = DB::table('pbx_fax_jobs')->where($key)->where('call_uuid', $channel)->where('state', 'dispatching');
                if (!(clone $current)->lockForUpdate()->first()) {
                    return; // A CDR or recovery worker won the race.
                }
                $finished = $state === 'failed' ? now() : null;
                DB::table('fax_attempts')->where('call_uuid', $channel)->where('state', 'dispatching')
                    ->update(['state' => $state, 'finished_at' => $finished]);
                $delay = null;
                if (!$external && config('nexvary.freeswitch.fax_internal_retry')
                    && in_array($reply, ['-ERR USER_BUSY', '-ERR NO_ANSWER'], true)) {
                    $history = DB::table('fax_attempts')->where('tenant_id', $job->tenant_id)->where('job_id', $job->id)
                        ->limit(3)->get(['state', 'pages']);
                    if ($history->every(fn ($attempt) => $attempt->state === 'failed' && !$attempt->pages)) {
                        $delay = [1 => 2, 2 => 10][$history->count()] ?? null;
                    }
                }
                if ($delay !== null) {
                    DB::table('audit_logs')->insert([
                        'id' => Str::uuid()->toString(), 'tenant_id' => $job->tenant_id, 'action' => 'fax.job.retry_scheduled',
                        'new_values' => json_encode(['job_id' => $job->id, 'minutes' => $delay], JSON_THROW_ON_ERROR),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $current->update(['state' => $delay ? 'queued' : $state, 'finished_at' => $delay ? null : $finished,
                    'available_at' => $delay ? now()->addMinutes($delay) : null, 'updated_at' => now()]);
            });
            $processed++;
        }

        return $processed;
    }

    public function finish(Tenant $tenant, string $callUuid, int $finished, SimpleXMLElement $variables): void
    {
        $id = (string) $variables->nexvary_fax_job;
        if (!Str::isUuid($id) || PbxMode::fusionPbx()) {
            return;
        }
        $job = PbxFaxJob::forTenant($tenant->id)->where('call_uuid', strtolower($callUuid))->find($id);
        if ($job === null) {
            return;
        }

        // Conflicting switch fields cannot prove either delivery or zero pages.
        $result = count($variables->nexvary_fax_job) === 1 && count($variables->fax_success) === 1 ? (string) $variables->fax_success : '';
        $pages = count($variables->fax_document_transferred_pages) === 1
            ? filter_var((string) $variables->fax_document_transferred_pages, FILTER_VALIDATE_INT) : false;
        $delivered = $result === '1' && $pages === $job->pages;
        // A partial transfer may already have printed pages, even on an internal endpoint.
        $failure = $result === '0' && $pages === 0 ? 'failed' : 'uncertain';
        // A zero-page failure cannot disprove earlier evidence of partial delivery.
        // Recheck the state atomically so racing reports cannot reopen a retry.
        $states = match (true) {
            $delivered => ['dispatching', 'submitted', 'uncertain', 'failed'],
            $failure === 'failed' => ['dispatching', 'submitted'],
            default => ['dispatching', 'submitted', 'failed'],
        };
        DB::transaction(function () use ($tenant, $job, $states, $delivered, $failure, $finished, $variables, $pages) {
            $result = ['state' => $delivered ? 'delivered' : $failure, 'finished_at' => now()->setTimestamp($finished)];
            if (PbxFaxJob::forTenant($tenant->id)->whereKey($job->id)->where('call_uuid', $job->call_uuid)
                ->whereIn('state', [...$states, 'queued'])->update($result + ['available_at' => null, 'updated_at' => now()])) {
                $this->auditState($job, $result['state']);
                if ($job->actor_id) {
                    $kind = !$delivered && is_int($pages) && $pages > 0 ? 'fax_partial' : 'fax_'.$result['state'];
                    app(\App\Services\Notifications\DeviceOutbox::class)->publish($tenant->id, $job->actor_id, $kind, $job->call_uuid);
                }
                $code = (string) $variables->fax_result_code;
                DB::table('fax_attempts')->where('tenant_id', $tenant->id)->where('job_id', $job->id)
                    ->where('call_uuid', $job->call_uuid)->update($result + [
                        'pages' => is_int($pages) && $pages >= 0 && $pages <= 10000 ? $pages : null,
                        'result_code' => preg_match('/^[0-9]{1,6}$/D', $code) ? (int) $code : null,
                    ]);
            }
        });
    }

    public function retry(Tenant $tenant, User $actor, string $id): void
    {
        abort_unless($this->enabled(), 503, __('fax.outbox_unavailable'));
        DB::transaction(function () use ($tenant, $actor, $id): void {
            $locked = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless(FaxUsage::allows($locked, $actor->id, 'send'), 403);
            $job = FaxUsage::jobs($locked, $actor->id)->lockForUpdate()->findOrFail($id);
            abort_if($job->destination !== null && $actor->id !== $job->actor_id, 403);
            abort_if($this->duplicate($job), 409, __('fax.duplicate'));
            $updated = PbxFaxJob::forTenant($tenant->id)->whereKey($id)->where('state', 'failed')
                ->update(['state' => 'queued', 'call_uuid' => null, 'available_at' => null, 'finished_at' => null, 'updated_at' => now()]);
            abort_unless($updated === 1, 409, __('fax.retry_unavailable'));
            DB::table('audit_logs')->insert([
                'tenant_id' => $tenant->id,
                'id' => Str::uuid()->toString(), 'user_id' => $actor->id, 'action' => 'fax.job.retry',
                'new_values' => json_encode(['tenant_id' => $tenant->id, 'job_id' => $id], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    private function enabled(): bool
    {
        return !PbxMode::fusionPbx() && config('nexvary.freeswitch.manage_tenant_xml')
            && config('nexvary.freeswitch.fax_outbox_enabled');
    }

    private function target(Tenant $tenant, string $id): ?Extension
    {
        $extension = Extension::forTenant($tenant->id)->where('enabled', true)->whereNull('deleted_at')
            ->where('forward_enabled', false)->find($id);

        return $extension && empty($extension->follow_me_destinations)
            && FusionPbxConfigService::validExtensionIdentity($extension->number, $tenant->sipDomain()) ? $extension : null;
    }

    private function path(string $tenantId, string $jobId): ?string
    {
        $root = $this->inbox->storageRoot();

        return $root !== null && Str::isUuid($tenantId) && Str::isUuid($jobId) ? "$root/$tenantId/outbox/$jobId.tiff" : null;
    }
}
