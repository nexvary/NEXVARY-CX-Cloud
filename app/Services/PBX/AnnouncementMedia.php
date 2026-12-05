<?php

namespace App\Services\PBX;

use App\Models\PbxAnnouncement;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AnnouncementMedia
{
    private const MAX_SECONDS = 120;
    private const MAX_BYTES = 44 + self::MAX_SECONDS * 32000;

    public function available(): bool
    {
        $root = $this->root();

        return $root !== null && is_writable($root);
    }

    public function store(Tenant $tenant, string $name, UploadedFile $audio): PbxAnnouncement
    {
        PbxMode::requireLocalManagement();
        abort_unless($tenant->isActive(), 403);
        abort_unless($this->available(), 503, __('announcements.unavailable'));
        abort_unless($audio->getSize() <= self::MAX_BYTES, 422, __('announcements.invalid_audio'));
        $data = $audio->get();
        if (!is_string($data) || ($duration = $this->duration($data)) === null) {
            throw ValidationException::withMessages(['audio' => __('announcements.invalid_audio')]);
        }

        $announcement = new PbxAnnouncement([
            'tenant_id' => $tenant->id, 'name' => $name, 'duration_ms' => $duration,
            'sha256' => hash('sha256', $data), 'enabled' => true,
        ]);
        $announcement->id = Str::uuid()->toString();
        $path = $this->expectedPath($announcement);
        $directory = dirname($path);
        if (!is_dir($directory)) {
            // A concurrent upload can create this directory first.
            abort_unless(@mkdir($directory, 02770) || is_dir($directory), 503, __('announcements.unavailable'));
        }
        abort_unless(realpath($directory) === $directory, 503, __('announcements.unavailable'));
        $temporary = tempnam($directory, '.upload-');
        abort_unless(is_string($temporary), 503, __('announcements.unavailable'));

        try {
            abort_unless(dirname($temporary) === $directory && File::put($temporary, $data) === strlen($data)
                && chmod($temporary, 0660), 503, __('announcements.unavailable'));
            DB::transaction(function () use ($tenant, $announcement, $temporary, $path): void {
                abort_unless(Tenant::where('status', 'active')->lockForUpdate()->find($tenant->id) !== null, 403);
                $announcement->saveOrFail();
                abort_unless(@link($temporary, $path), 503, __('announcements.unavailable'));
            });
        } catch (Throwable $failure) {
            if (is_file($path) && !is_link($path) && fileinode($temporary) === fileinode($path)) {
                @unlink($path);
            }

            throw $failure;
        } finally {
            @unlink($temporary);
        }

        return $announcement;
    }

    public function playback(PbxAnnouncement $announcement): string
    {
        $path = $this->expectedPath($announcement);
        abort_unless(realpath($path) === $path && is_file($path) && is_readable($path)
            && filesize($path) > 44 && filesize($path) <= self::MAX_BYTES, 404);
        $digest = hash_file('sha256', $path);
        abort_unless(is_string($digest) && hash_equals($announcement->sha256, $digest), 404);

        return $path;
    }

    private function expectedPath(PbxAnnouncement $announcement): string
    {
        $root = $this->root();
        abort_unless($root !== null, 503, __('announcements.unavailable'));
        abort_unless(Str::isUuid($announcement->tenant_id) && Str::isUuid($announcement->id), 404);

        return $root.'/'.$announcement->tenant_id.'/'.$announcement->id.'.wav';
    }

    private function root(): ?string
    {
        $root = rtrim((string) config('nexvary.freeswitch.announcements_dir'), '/');
        // FreeSWITCH expands special dial-string syntax. Restrict even operator-provided paths.
        return preg_match('~\A(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)+\z~D', $root) && is_dir($root)
            && realpath($root) === $root ? $root : null;
    }

    private function duration(string $audio): ?int
    {
        $bytes = strlen($audio);
        if ($bytes <= 44 || substr($audio, 0, 4) !== 'RIFF' || substr($audio, 8, 8) !== 'WAVEfmt '
            || substr($audio, 36, 4) !== 'data') {
            return null;
        }
        $header = unpack('Vriff', $audio, 4) + unpack('Vfmt/vformat/vchannels/Vrate/VbyteRate/valign/vbits', $audio, 16)
            + unpack('Vdata', $audio, 40);
        if ($header['riff'] !== $bytes - 8 || $header['fmt'] !== 16 || $header['format'] !== 1
            || $header['channels'] !== 1 || $header['bits'] !== 16 || $header['align'] !== 2
            || !in_array($header['rate'], [8000, 16000], true) || $header['byteRate'] !== 2 * $header['rate']
            || $header['data'] !== $bytes - 44 || $header['data'] % 2 !== 0
            || $header['data'] > self::MAX_SECONDS * $header['byteRate']) {
            return null;
        }

        return intdiv($header['data'] * 1000, $header['byteRate']);
    }
}
