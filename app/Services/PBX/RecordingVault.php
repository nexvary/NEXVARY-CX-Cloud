<?php

namespace App\Services\PBX;

use App\Models\CallRecord;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

// Authenticated, bounded records. Only completed calls are sealed, never an active FreeSWITCH handle.
final class RecordingVault
{
    private const MAGIC = "NXREC01\n";
    private const BLOCK = 65536;

    private function key(CallRecord $call, string $master): string
    {
        return hash_hkdf('sha256', $master, 32, "nx-recording-v1/{$call->tenant_id}/{$call->uuid}");
    }

    private function keyId(CallRecord $call, string $master): string
    {
        return substr(hash_hmac('sha256', 'nx-recording-key-id/'.$call->tenant_id, $master), 0, 32);
    }

    private function write($file, string $data): void
    {
        if (fwrite($file, $data) !== strlen($data)) {
            throw new RuntimeException('Recording storage unavailable');
        }
    }

    public function seal(CallRecord $call, string $path): void
    {
        if (!$call->ended_at || realpath($path) !== $path) {
            throw new RuntimeException('Recording not ready');
        }
        $input = fopen($path, 'rb');
        $stat = fstat($input);
        if ($stat['nlink'] !== 1 || !flock($input, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Recording not ready');
        }
        if (fread($input, 8) === self::MAGIC) {
            $this->decode($input, $call);
            return;
        }
        if (!WaveAudio::hasSamples($path, true)) {
            throw new RuntimeException('Recording not ready');
        }
        rewind($input);
        $temp = $path.'.'.bin2hex(random_bytes(12)).'.tmp';
        $out = fopen($temp, 'x+b');
        try {
            if (!chmod($temp, 0600)) {
                throw new RuntimeException('Recording permissions unavailable');
            }
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key($call, Crypt::getKey()));
            $this->write($out, self::MAGIC.$header);
            $hash = hash_init('sha256');
            for ($left = $stat['size']; $left > 0; $left -= self::BLOCK) {
                $chunk = fread($input, min($left, self::BLOCK));
                if (strlen($chunk) !== min($left, self::BLOCK)) {
                    throw new RuntimeException('Incomplete recording');
                }
                hash_update($hash, $chunk);
                $this->write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '',
                    $left <= self::BLOCK ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : 0));
            }
            // The recorder may rewrite a WAV header in place within the same mtime second.
            $digest = hash_final($hash);
            if (!fsync($out) || fseek($out, 8) !== 0 || $this->decode($out, $call) !== $digest
                || hash_file('sha256', $path) !== $digest) {
                throw new RuntimeException('Recording verification failed');
            }
            clearstatcache(true);
            $now = lstat($path);
            if ($now['nlink'] !== 1 || $now['ino'] !== $stat['ino'] || $now['size'] !== $stat['size']
                || $now['mtime'] !== $stat['mtime'] || realpath($path) !== $path || !rename($temp, $path)) {
                throw new RuntimeException('Recording changed');
            }
        } finally {
            if (file_exists($temp)) {
                unlink($temp);
            }
        }
    }

    private function decode($input, CallRecord $call, $output = null): string
    {
        $header = fread($input, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $hash = hash_init('sha256');
        $state = null;
        while (true) {
            $chunk = fread($input, self::BLOCK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            $result = false;
            if ($state === null) {
                foreach (Crypt::getAllKeys() as $master) {
                    $id = $this->keyId($call, $master);
                    if ($call->recording_key_id !== null && !hash_equals($call->recording_key_id, $id)) {
                        continue;
                    }
                    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $this->key($call, $master));
                    $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
                    if ($result !== false) {
                        if (!$output) {
                            $call->recording_key_id = $id;
                        }
                        break;
                    }
                }
            } else {
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
            }
            if ($result === false) {
                throw new RuntimeException('Unauthenticated recording');
            }
            [$plain, $tag] = $result;
            hash_update($hash, $plain);
            if ($output) {
                $this->write($output, $plain);
            }
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL && ftell($input) === fstat($input)['size']) {
                return hash_final($hash);
            }
        }
    }

    public function playback(CallRecord $call, string $path): string
    {
        $input = fopen($path, 'rb');
        if (fread($input, 8) !== self::MAGIC) {
            abort_if($call->recording_sealed_at, 404);
            return $path;
        }
        // Keep BinaryFileResponse range support. Never fall back to a disk temp directory.
        abort_unless(is_writable('/dev/shm'), 503);
        $temp = '/dev/shm/nx-'.bin2hex(random_bytes(24));
        $mask = umask(0077);
        try {
            $output = fopen($temp, 'xb');
        } finally {
            umask($mask);
        }
        register_shutdown_function(static fn () => @unlink($temp));
        try {
            $this->decode($input, $call, $output);
        } catch (\Throwable) {
            @unlink($temp);
            abort(404);
        }
        return $temp;
    }
}
