<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordingConsentService
{
    public const SETTING = 'recording_consent';

    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $fs,
        private readonly RecordingQuota $quota,
    ) {}

    public function configure(Tenant $tenant, ?string $extensionId, ?string $notice, bool $manual = false): void
    {
        PbxMode::requireLocalManagement();
        if ($extensionId !== null) {
            $extension = $this->extension($tenant, $extensionId);
            abort_if($extension === null, 404);
            if ($notice !== null && !$this->validWave($notice)) {
                throw ValidationException::withMessages(['notice' => [__('recordings.invalid_notice')]]);
            }
            $this->config->ensureManagedExtensionIdentity($extension, $tenant->sipDomain());
        }
        DB::transaction(function () use ($tenant, $extensionId, $notice, $manual) {
            $current = Tenant::query()->where('status', 'active')->lockForUpdate()->findOrFail($tenant->id);
            $domain = $current->sipDomain();
            $this->config->assertTenantManifestsManaged($domain);
            $settings = $current->settings ?? [];
            if ($extensionId === null) {
                $this->config->reconcileRecordingConsent($domain, null, null, $this->reload(...));
                unset($settings[self::SETTING]);
            } else {
                $extension = $this->extension($current, $extensionId);
                abort_if($extension === null, 404);
                $wave = $notice ?? $this->readNotice($domain, $settings[self::SETTING]['sha256'] ?? null);
                if ($wave === null || !$this->validWave($wave)) {
                    throw ValidationException::withMessages(['notice' => [__('recordings.invalid_notice')]]);
                }
                $digest = hash('sha256', $wave);
                $previous = $settings[self::SETTING] ?? [];
                if (($previous['manual'] ?? false) === $manual && ($previous['extension_id'] ?? null) === $extension->id && ($previous['sha256'] ?? null) === $digest
                    && $this->readNotice($domain, $digest) !== null) {
                    return;
                }
                $this->config->reconcileRecordingConsent($domain, null, $wave, $this->reload(...));
                $settings[self::SETTING] = [
                    'extension_id' => $extension->id,
                    'sha256' => $digest,
                    'manual' => $manual,
                    'active' => false,
                ];
            }
            $current->update(['settings' => $settings]);
        });
    }

    public function apply(Tenant $tenant): bool
    {
        return DB::transaction(function () use ($tenant) {
            $current = Tenant::query()->where('status', 'active')->lockForUpdate()->find($tenant->id);
            $policy = $current?->settings[self::SETTING] ?? null;
            if (!is_array($policy)) {
                return true;
            }
            $settings = $current->settings;
            $domain = $current->sipDomain();
            $noticePath = $this->config->recordingNoticePath($domain);
            $wave = $this->readNotice($domain, $policy['sha256'] ?? null);
            $extension = $this->extension($current, $policy['extension_id'] ?? '');
            $storage = $wave !== null && $extension !== null ? $this->storage($current->id) : null;
            if ($wave === null || $extension === null || $storage === null) {
                $this->config->reconcileRecordingConsent($domain, null, $wave, $this->reload(...));
                $this->saveActive($current, $settings, false);

                return false;
            }

            // Pause only new recording attempts. Never interrupt a bridge or purge held media.
            $capacity = $this->quota->summary($current)['status'];
            if (in_array($capacity, ['full', 'unavailable'], true)) {
                $this->config->reconcileRecordingConsent($domain, null, $wave, $this->reload(...));
                $this->saveActive($current, $settings, false);

                return $capacity === 'full';
            }

            $this->config->assertTenantManifestsManaged($domain);
            $dialplan = strtr(file_get_contents(resource_path('pbx/recording-consent.xml')), [
                '__REALM_PATTERN__' => preg_quote($domain, '~'),
                '__REALM__' => $domain,
                '__MANUAL__' => ($policy['manual'] ?? false) ? 'true' : 'false',
                '__TENANT__' => $current->id,
                '__EXTENSION__' => $extension->id,
                '__NUMBER__' => $extension->number,
                '__NOTICE__' => htmlspecialchars($noticePath, ENT_XML1 | ENT_QUOTES),
                '__RECORDINGS__' => $storage,
            ]);
            $guard = null;
            if ($capacity !== 'unlimited') {
                $endpoint = OutboundAdmission::url();
                if ($endpoint === null) {
                    $this->config->reconcileRecordingConsent($domain, null, $wave, $this->reload(...));
                    $this->saveActive($current, $settings, false);

                    return false;
                }
                $guard = strtr(file_get_contents(resource_path('pbx/recording-reservation.lua')), [
                    '__URL__' => dirname($endpoint).'/recording-reservation',
                    '__TENANT__' => $current->id, '__STORAGE__' => $storage,
                    '__TOKEN__' => $this->quota->credential($current->id),
                ]);
                $script = htmlspecialchars(dirname($noticePath).'/nexvary-recording-reservation.lua', ENT_XML1 | ENT_QUOTES);
                $capture = '<action application="lua" data="'.$script.'"/>';
            } else {
                $capture = <<<'XML'
                <action application="record_session" data="${nexvary_recording_path}"/>
                      <action application="set" data="nexvary_recording_fence=${uuid_setvar(${nexvary_recording_origin} nexvary_recording_started true)}"/>
                      <action application="set" data="nexvary_recording_index=${uuid_setvar(${nexvary_recording_origin} record_path ${nexvary_recording_path})}"/>
                XML;
            }
            $dialplan = str_replace('__CAPTURE__', $capture, $dialplan);
            $this->config->reconcileRecordingConsent($domain, $dialplan, null, $this->reload(...), $guard);
            $this->saveActive($current, $settings, true);

            return true;
        });
    }

    private function saveActive(Tenant $tenant, array $settings, bool $active): void
    {
        if (($settings[self::SETTING]['active'] ?? false) !== $active) {
            $settings[self::SETTING]['active'] = $active;
            $tenant->update(['settings' => $settings]);
        }
    }

    private function extension(Tenant $tenant, string $id): ?Extension
    {
        if (!Str::isUuid($id)) {
            return null;
        }
        $extension = Extension::forTenant($tenant->id)->where('enabled', true)->find($id);

        return $extension && ctype_digit($extension->number) ? $extension : null;
    }

    private function readNotice(string $domain, ?string $digest): ?string
    {
        $path = $this->config->recordingNoticePath($domain);
        if ($digest === null || is_link($path) || is_link(dirname($path)) || !is_file($path) || filesize($path) > 524288) {
            return null;
        }
        $wave = @file_get_contents($path);

        return is_string($wave) && hash_equals($digest, hash('sha256', $wave)) && $this->validWave($wave) ? $wave : null;
    }

    private function storage(string $tenantId): ?string
    {
        $root = rtrim((string) config('nexvary.freeswitch.recordings_dir'), '/');
        if (!Str::isUuid($tenantId) || !preg_match('~\A/[A-Za-z0-9_./-]+\z~', $root) || realpath($root) !== $root || !is_writable($root)) {
            return null;
        }
        $directory = "{$root}/{$tenantId}";
        if (is_link($directory)) {
            return null;
        }
        if (!file_exists($directory) && (!@mkdir($directory, 02770) || !@chmod($directory, 02770))) {
            return null;
        }

        return realpath($directory) === $directory && is_dir($directory) && is_writable($directory) ? $root : null;
    }

    private function validWave(string $wave): bool
    {
        $size = strlen($wave);
        if ($size < 44 || $size > 524288 || substr($wave, 0, 4) !== 'RIFF' || substr($wave, 8, 4) !== 'WAVE'
            || unpack('V', substr($wave, 4, 4))[1] !== $size - 8) {
            return false;
        }

        $rate = 0;
        $signal = false;
        for ($offset = 12; $offset + 8 <= $size; $offset += 8 + $length + ($length % 2)) {
            $tag = substr($wave, $offset, 4);
            $length = unpack('V', substr($wave, $offset + 4, 4))[1];
            if ($offset + 8 + $length > $size) {
                return false;
            }
            if ($tag === 'fmt ') {
                if ($rate !== 0 || $length < 16) {
                    return false;
                }
                $format = unpack('vcodec/vchannels/VsampleRate/VbyteRate/valign/vbits', substr($wave, $offset + 8, 16));
                if ($format['codec'] !== 1 || $format['channels'] !== 1 || $format['bits'] !== 16 || $format['align'] !== 2
                    || !in_array($format['sampleRate'], [8000, 16000, 24000, 32000, 44100, 48000], true)
                    || $format['byteRate'] !== 2 * $format['sampleRate']) {
                    return false;
                }
                $rate = $format['byteRate'];
            } elseif ($tag === 'data') {
                if ($signal || !$rate || $length < $rate || $length % 2 !== 0) {
                    return false;
                }
                // Silent and constant-offset PCM cannot announce a consent request.
                $first = substr($wave, $offset + 8, 2);
                if (substr($wave, $offset + 8, $length) === str_repeat($first, intdiv($length, 2))) {
                    return false;
                }
                $signal = true;
            }
        }

        return $signal && $offset === $size;
    }

    private function reload(): bool
    {
        return in_array(trim((string) $this->fs->api('reloadxml')), ['+OK', '+OK [Success]'], true);
    }
}
