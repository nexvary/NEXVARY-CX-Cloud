<?php

namespace App\Services\PBX;

use App\Models\CallRecord;
use App\Models\RecordingDeletion;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecordingService
{
    public const RETENTION_SETTING = 'recording_retention_days';

    public function retentionDays(Tenant $tenant): ?int
    {
        $days = $tenant->settings[self::RETENTION_SETTING] ?? null;

        return is_int($days) && $days >= 1 && $days <= 3650 ? $days : null;
    }

    public function saveRetention(Tenant $tenant, ?int $days): void
    {
        DB::transaction(function () use ($tenant, $days) {
            $current = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $settings = $current->settings ?? [];
            if ($days === null) {
                unset($settings[self::RETENTION_SETTING]);
            } else {
                $settings[self::RETENTION_SETTING] = $days;
            }
            $current->update(['settings' => $settings]);
        });
    }

    public function availableFor(Tenant $tenant): Builder
    {
        $query = CallRecord::forTenant($tenant->id)->whereNotNull('recording_path')
            ->whereNotExists(fn ($deletions) => $deletions->selectRaw('1')->from('recording_deletions')
                ->whereColumn('recording_deletions.record_id', 'call_records.id'));
        $cutoff = $this->cutoff($tenant);
        if ($cutoff !== null) {
            $query->whereRaw('COALESCE(ended_at, started_at) > ?', [$cutoff]);
        }

        return $query;
    }

    public function seal(CallRecord $call): void
    {
        DB::transaction(function () use ($call) {
            $current = CallRecord::forTenant($call->tenant_id)->lockForUpdate()->find($call->id);
            if (!$current?->recording_path || !$current->ended_at || $current->recording_sealed_at) {
                return;
            }
            app(RecordingVault::class)->seal($current, $this->safePath($current));
            $current->forceFill(['recording_sealed_at' => now()])->save();
        });
    }

    // Persist the intent before PUT so even an interrupted upload is covered by retention.
    public function replicate(CallRecord $call, bool $restore = false): void
    {
        abort_unless(app()->environment("local", "testing") && config("nexvary.recording_lab.user") && config("nexvary.recording_lab.password"), 403);
        $replica = app(RecordingReplica::class);
        $lock = static function () use ($call) {
            $row = CallRecord::forTenant($call->tenant_id)->lockForUpdate()->findOrFail($call->id);
            abort_if(! $row->recording_sealed_at || RecordingDeletion::where('record_id', $row->id)->exists(), 409);

            return $row;
        };
        if (! $restore) {
            DB::transaction(function () use ($lock, $replica) {
                $row = $lock();
                $digest = $replica->digest($row, $this->safePath($row));
                abort_if($row->sealed_replica_sha256 && $digest !== $row->sealed_replica_sha256, 409);
                $row->forceFill(['sealed_replica_sha256' => $digest])->saveOrFail();
            });
        }
        DB::transaction(function () use ($lock, $replica, $restore) {
            $row = $lock();
            if ($restore) {
                $path = $this->expectedPath($row);
                abort_unless($path, 409);
                $replica->restore($row, $path);

                return;
            }
            $replica->copy($row, $this->safePath($row));
            $row->forceFill(['replica_verified_at' => now()])->saveOrFail();
        });
    }

    public function pathForPlayback(CallRecord $call): string
    {
        abort_unless($call->ended_at && !$call->ended_at->isFuture(), 404);
        $path = app(RecordingVault::class)->playback($call, $this->safePath($call));
        abort_unless(WaveAudio::hasSamples($path, requireDecodedSignal: true), 404);
        return $path;
    }

    private function safePath(CallRecord $call): string
    {
        $path = $this->expectedPath($call);
        abort_unless($path !== null && realpath($path) === $path && is_file($path) && is_readable($path)
            && (@lstat($path)['nlink'] ?? 0) === 1, 404);
        return $path;
    }

    public function audit(CallRecord $call, string $actor, string $action): void
    {
        DB::table('recording_access_events')->insert([
            'tenant_id' => $call->tenant_id, 'record_id' => $call->id, 'actor_id' => $actor,
            'action' => $action, 'occurred_at' => now(),
        ]);
    }

    public function hold(Tenant $tenant, string $record, string $actor, bool $enabled): void
    {
        DB::transaction(function () use ($tenant, $record, $actor, $enabled) {
            $call = CallRecord::forTenant($tenant->id)->whereNotNull('recording_path')->lockForUpdate()->findOrFail($record);
            abort_if(RecordingDeletion::where('tenant_id', $tenant->id)->where('record_id', $call->id)->exists(), 409);
            $key = ['record_id' => $call->id, 'tenant_id' => $tenant->id];
            $holds = DB::table('recording_holds')->where($key);
            if ($holds->exists() === $enabled) {
                return;
            }
            if ($enabled) {
                DB::table('recording_holds')->insert($key + ['held_by' => $actor, 'held_at' => now()]);
            } else {
                $holds->delete();
            }
            $this->audit($call, $actor, $enabled ? 'hold' : 'release');
        });
    }

    public function requestDeletion(string $tenantId, string $recordId, ?string $actorId): ?RecordingDeletion
    {
        return DB::transaction(function () use ($tenantId, $recordId, $actorId) {
            $cutoff = null;
            if ($actorId === null) {
                $tenant = Tenant::query()->lockForUpdate()->find($tenantId);
                $cutoff = $tenant ? $this->cutoff($tenant) : null;
                if ($cutoff === null) {
                    return null;
                }
            }
            $call = CallRecord::forTenant($tenantId)->lockForUpdate()->find($recordId);
            if ($actorId === null && ($call?->recording_path === null || ($call->ended_at ?? $call->started_at) > $cutoff)) {
                return null;
            }
            abort_if($call === null, 404);
            if (DB::table('recording_holds')->where('tenant_id', $tenantId)->where('record_id', $call->id)->exists()) {
                abort_if($actorId !== null, 409);

                return null;
            }
            $previous = RecordingDeletion::where('tenant_id', $tenantId)->find($call->id);
            if ($previous !== null) {
                return $previous;
            }

            abort_if($call->recording_path === null, 404);

            return RecordingDeletion::create([
                'record_id' => $call->id,
                'tenant_id' => $tenantId,
                'requested_by' => $actorId,
                'reason' => $actorId === null ? 'retention' : 'manual',
                'requested_at' => now(),
            ]);
        });
    }

    public function completeDeletion(RecordingDeletion $deletion): bool
    {
        return DB::transaction(function () use ($deletion) {
            $call = CallRecord::forTenant($deletion->tenant_id)->lockForUpdate()->find($deletion->record_id);
            $current = RecordingDeletion::where('tenant_id', $deletion->tenant_id)->lockForUpdate()
                ->findOrFail($deletion->record_id);
            if ($current->completed_at !== null) {
                return true;
            }

            if (DB::table('recording_holds')->where('tenant_id', $deletion->tenant_id)->where('record_id', $deletion->record_id)->exists()) {
                return false;
            }
            $current->attempts++;
            if ($call?->sealed_replica_sha256) {
                try {
                    app(RecordingReplica::class)->remove($call);
                } catch (\RuntimeException) {
                    $current->last_failed_at = now();
                    $current->save();

                    return false;
                }
            }
            if ($call === null || !$this->removeFile($call)) {
                $current->last_failed_at = now();
                $current->save();

                return false;
            }

            $call->update(['recording_path' => null]);
            $current->completed_at = now();
            $current->save();

            return true;
        });
    }

    public function requestExpired(Tenant $tenant): void
    {
        $cutoff = $this->cutoff($tenant);
        if ($cutoff === null) {
            return;
        }

        CallRecord::forTenant($tenant->id)->whereNotNull('recording_path')
            ->whereRaw('COALESCE(ended_at, started_at) <= ?', [$cutoff])
            ->select('id')->lazyById(100)->each(function (CallRecord $record) use ($tenant) {
                $this->requestDeletion($tenant->id, $record->id, null);
            });
    }

    private function cutoff(Tenant $tenant): ?Carbon
    {
        $days = $this->retentionDays($tenant);

        return $days === null ? null : now()->subDays($days);
    }

    private function expectedPath(CallRecord $call): ?string
    {
        $root = rtrim((string) config('nexvary.freeswitch.recordings_dir'), '/');
        if ($root === '' || !Str::isUuid($call->tenant_id) || !Str::isUuid($call->uuid)) {
            return null;
        }
        $path = "{$root}/{$call->tenant_id}/{$call->uuid}.wav";

        return $call->recording_path === $path ? $path : null;
    }

    private function removeFile(CallRecord $call): bool
    {
        $path = $this->expectedPath($call);
        if ($path === null) {
            return false;
        }
        $directory = dirname($path);
        $root = dirname($directory);
        clearstatcache(true);
        if (realpath($root) !== $root || !is_readable($root) || !is_executable($root)
            || is_link($directory) || is_link($path)) {
            return false;
        }
        if (!file_exists($directory)) {
            return true;
        }
        if (realpath($directory) !== $directory || !is_dir($directory) || !is_readable($directory) || !is_executable($directory)) {
            return false;
        }
        if (!file_exists($path)) {
            return true;
        }

        return realpath($path) === $path && is_file($path) && (@lstat($path)['nlink'] ?? 0) === 1 && @unlink($path);
    }
}
