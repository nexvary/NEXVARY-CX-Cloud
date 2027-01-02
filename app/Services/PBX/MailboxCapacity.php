<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Models\Tenant;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MailboxCapacity
{
    public static function credential(string $tenant, string $box, string $number, string $domain): string
    {
        return hash_hmac('sha256', "vm-capacity|$tenant|$box|$number|$domain", app('encrypter')->getKey());
    }

    public static function guard(Extension $box, string $domain): string
    {
        $url = OutboundAdmission::url();
        abort_unless($url && preg_match('/^[0-9]+$/D', $box->number) && Str::isUuid($box->tenant_id) && Str::isUuid($box->id), 409);

        return strtr(file_get_contents(resource_path('pbx/mailbox-capacity.lua')), [
            '__URL__' => dirname($url).'/recording-reservation',
            '__TENANT__' => $box->tenant_id, '__BOX__' => $box->id,
            '__DOMAIN__' => $domain, '__NUMBER__' => $box->number,
            '__TOKEN__' => self::credential($box->tenant_id, $box->id, $box->number, $domain),
        ]);
    }

    // Same tenant lock for all boxes. Fail closed on incomplete mounts, unsafe files
    // or a stale published mailbox. Never age out a possibly live writer.
    public function reserve(string $tenant, string $box, string $call, string $credential): bool
    {
        return DB::transaction(function () use ($tenant, $box, $call, $credential) {
            $current = Tenant::where('status', 'active')->lockForUpdate()->find($tenant);
            $line = Extension::forTenant($tenant)->whereNull('deleted_at')->where('enabled', true)->where('voicemail_enabled', true)->find($box);
            $policy = $current?->settings['voicemail_capacity'] ?? null;
            if (! $current || ! $line || ! is_array($policy) || ! hash_equals(self::credential($tenant, $box, $line->number, $current->sipDomain()), $credential)) {
                return false;
            }
            $settings = $current->settings;
            $holds = $settings['mailbox_holds'] ?? [];
            $seconds = filter_var(config('nexvary.freeswitch.voicemail_max_seconds'), FILTER_VALIDATE_INT);
            if (DB::table('call_records')->where('tenant_id', $tenant)->where('uuid', $call)->exists() || $seconds < 1 || $seconds > 3600 || isset($holds[$call])
                || ! FusionPbxConfigService::validExtensionIdentity($line->number, $current->sipDomain())) {
                return false;
            }
            $root = rtrim((string) config('nexvary.freeswitch.voicemail_dir'), '/').'/'.$current->sipDomain();
            if (empty(config('nexvary.freeswitch.voicemail_dir')) || realpath($root) !== $root || ! is_dir($root) || ! is_readable($root)) {
                return false;
            }
            // Reserve one native WAV at up to 48 kHz stereo PCM16 plus header.
            $bytes = $seconds * 192000 + 65536;
            $total = $local = ['messages' => 1, 'bytes' => $bytes];
            $add = static function ($same, $size, $messages) use (&$total, &$local) {
                $total['bytes'] += $size;
                $total['messages'] += $messages;
                if ($same) {
                    $local['bytes'] += $size;
                    $local['messages'] += $messages;
                }
            };
            foreach ($holds as $hold) {
                $add($hold['box'] === $box, $hold['bytes'], 1);
            }
            foreach (new FilesystemIterator($root) as $dir) {
                if ($dir->isLink() || ! $dir->isDir()) {
                    return false;
                }
                foreach (new FilesystemIterator($dir->getPathname()) as $file) {
                    if ($file->isLink() || ! $file->isFile() || (@lstat($file->getPathname())['nlink'] ?? 0) !== 1) {
                        return false;
                    }
                    $add($dir->getFilename() === $line->number, $file->getSize(), (int) str_starts_with($file->getFilename(), 'msg_'));
                }
            }
            foreach ([[$total, $policy['tenant'] ?? []], [$local, $policy['boxes'][$box] ?? []]] as [$used,$limits]) {
                foreach ($used as $field => $value) {
                    if (isset($limits[$field]) && (! is_int($limits[$field]) || $value > $limits[$field])) {
                        return false;
                    }
                }
            }
            $settings['mailbox_holds'][$call] = ['box' => $box, 'bytes' => $bytes, 'started' => now()->timestamp];
            $current->update(['settings' => $settings]);

            return true;
        });
    }

    public function release(Tenant $tenant, string $call): void
    {
        DB::transaction(function () use ($tenant, $call) {
            $current = Tenant::lockForUpdate()->findOrFail($tenant->id);
            $settings = $current->settings;
            if (isset($settings['mailbox_holds'][$call])) {
                unset($settings['mailbox_holds'][$call]);
                $current->update(['settings' => $settings]);
            }
        });
    }
}
