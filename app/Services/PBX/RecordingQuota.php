<?php

namespace App\Services\PBX;

use App\Models\Tenant;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class RecordingQuota
{
    private const SETTING = 'recording_quota_mib';

    private const HOLDS = 'recording_capacity_holds';

    public function credential(string $tenant): string
    {
        return hash_hmac('sha256', 'recording:'.$tenant, app('encrypter')->getKey());
    }

    private function active(array $settings): array
    {
        return array_filter($settings[self::HOLDS] ?? [], fn ($entry) => $entry['until'] > now()->timestamp);
    }

    public function reserve(string $tenant, string $call): int
    {
        return DB::transaction(function () use ($tenant, $call) {
            $current = Tenant::where('status', 'active')->lockForUpdate()->find($tenant);
            $settings = $current?->settings ?? [];
            if (empty($settings[RecordingConsentService::SETTING]['active']) || !isset($settings[self::SETTING])) {
                return 0;
            }
            $holds = $this->active($settings);
            $summary = $this->summary($current);
            $directory = rtrim(config('nexvary.freeswitch.recordings_dir'), '/').'/'.$tenant;
            if (isset($holds[$call]) || $summary['used_bytes'] === null || !is_dir($directory)
                || !is_writable($directory) || file_exists("$directory/$call.wav") || is_link("$directory/$call.wav")) {
                return 0;
            }
            // 8 kHz signed stereo PCM plus its sealing copy and header/block overhead.
            $available = min($summary['limit_mib'] * 1048576 - $summary['used_bytes'], (int) @disk_free_space($directory));
            $seconds = min(3600, intdiv($available - 131072, 64000));
            if ($seconds < 1) {
                return 0;
            }
            $holds[$call] = ['bytes' => 131072 + $seconds * 64000, 'until' => now()->timestamp + $seconds + 300];
            $settings[self::HOLDS] = $holds;
            $current->update(['settings' => $settings]);

            return $seconds;
        });
    }

    public function release(Tenant $tenant, string $call): void
    {
        DB::transaction(function () use ($tenant, $call) {
            $current = Tenant::lockForUpdate()->findOrFail($tenant->id);
            $settings = $current->settings ?? [];
            if (isset($settings[self::HOLDS][$call])) {
                unset($settings[self::HOLDS][$call]);
                if (!$settings[self::HOLDS]) {
                    unset($settings[self::HOLDS]);
                }
                $current->update(['settings' => $settings]);
            }
        });
    }

    public function save(Tenant $tenant, ?int $limit): void
    {
        PbxMode::requireLocalManagement();
        abort_unless(config('nexvary.freeswitch.manage_tenant_xml'), 403);

        DB::transaction(function () use ($tenant, $limit) {
            $current = Tenant::query()->where('status', 'active')->lockForUpdate()->findOrFail($tenant->id);
            $settings = $current->settings ?? [];
            if ($limit === null) {
                unset($settings[self::SETTING]);
            } else {
                $settings[self::SETTING] = $limit;
            }
            $current->update(['settings' => $settings]);
        });
    }

    /** @return array{limit_mib: ?int, used_bytes: ?int, status: string} */
    public function summary(Tenant $tenant): array
    {
        $limit = $tenant->settings[self::SETTING] ?? null;
        if ($limit === null) {
            return ['limit_mib' => null, 'used_bytes' => null, 'status' => 'unlimited'];
        }
        if (!is_int($limit) || $limit < 1 || $limit > 1048576) {
            return ['limit_mib' => null, 'used_bytes' => null, 'status' => 'unavailable'];
        }
        $bytes = $limit * 1048576;
        $used = $this->usage($tenant->id);
        if ($used !== null) {
            $used += array_sum(array_column($this->active($tenant->settings), 'bytes'));
        }

        return ['limit_mib' => $limit, 'used_bytes' => $used, 'status' => match (true) {
            $used === null => 'unavailable',
            $used >= $bytes => 'full',
            $used >= (int) ceil($bytes * 0.9) => 'warning',
            default => 'ok',
        }];
    }

    // Include legal holds, expired files awaiting cleanup, and recordings not yet indexed by a CDR.
    private function usage(string $tenant): ?int
    {
        $root = rtrim((string) config('nexvary.freeswitch.recordings_dir'), '/');
        clearstatcache(true);
        if (!Str::isUuid($tenant) || $root === '' || realpath($root) !== $root || !is_dir($root) || !is_executable($root)) {
            return null;
        }
        $directory = $root.'/'.$tenant;
        if (is_link($directory)) {
            return null;
        }
        if (!file_exists($directory)) {
            return 0;
        }
        if (realpath($directory) !== $directory || !is_dir($directory) || !is_readable($directory)) {
            return null;
        }
        $bytes = 0;
        try {
            foreach (new FilesystemIterator($directory) as $entry) {
                // Sealing creates a second file until the authenticated rename.
                // Count interrupted writes too, without following links.
                if (strtolower($entry->getExtension()) !== 'wav'
                    && !preg_match('/\.wav\.[a-f0-9]{24}\.tmp\z/i', $entry->getFilename())) {
                    continue;
                }
                $stat = @lstat($entry->getPathname());
                if (!$stat || $stat['nlink'] !== 1 || ($stat['mode'] & 0170000) !== 0100000) {
                    return null;
                }
                $bytes += $stat['size'];
            }
        } catch (UnexpectedValueException) {
            return null;
        }

        return $bytes;
    }
}
