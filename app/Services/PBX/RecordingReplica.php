<?php

namespace App\Services\PBX;

use App\Models\CallRecord;
use Illuminate\Support\Str;
use RuntimeException;

/** Bounded, encrypted replicas only. No host override or ambient cloud credentials. */
final class RecordingReplica
{
    private const LIMIT = 16777216;

    private function request(CallRecord $call, string $method, string $payload = ''): string
    {
        $user = config('nexvary.recording_lab.user');
        $secret = config('nexvary.recording_lab.password');
        if (! app()->environment('testing', 'local') || ! is_string($user) || ! is_string($secret)
            || ! preg_match('/^[a-zA-Z0-9]{8,32}$/D', $user) || strlen($secret) < 20
            || ! Str::isUuid($call->tenant_id) || ! Str::isUuid($call->uuid)) {
            throw new RuntimeException('Isolated recording store unavailable');
        }

        $url = "http://127.0.0.1:19000/rc3-recordings/{$call->tenant_id}/{$call->uuid}";
        $handle = curl_init($url);
        $body = '';
        curl_setopt_array($handle, [
            CURLOPT_PROXY => '', CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_AWS_SIGV4 => 'aws:amz:us-east-1:s3', CURLOPT_USERPWD => $user.':'.$secret,
            CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Expect:',
                'x-amz-content-sha256: '.hash('sha256', $payload)],
            CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$body) {
                if (strlen($body) + strlen($chunk) > self::LIMIT) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        if ($method === 'PUT') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $payload);
        }
        if (! curl_exec($handle) || ! in_array(curl_getinfo($handle, CURLINFO_RESPONSE_CODE), [200, 204], true)) {
            throw new RuntimeException('Recording replica request failed');
        }

        return $body;
    }

    public function digest(CallRecord $call, string $path): string
    {
        if (! $call->recording_sealed_at || filesize($path) > self::LIMIT) {
            throw new RuntimeException('Sealed recording required');
        }
        if (file_get_contents($path, false, null, 0, 8) !== "NXREC01\n") {
            throw new RuntimeException('Unsealed recording');
        }
        app(RecordingVault::class)->seal($call, $path);

        return hash_file('sha256', $path);
    }

    public function copy(CallRecord $call, string $path): void
    {
        $sealed = file_get_contents($path, false, null, 0, self::LIMIT + 1);
        if (! str_starts_with($sealed, "NXREC01\n") || strlen($sealed) > self::LIMIT
            || hash('sha256', $sealed) !== $call->sealed_replica_sha256) {
            throw new RuntimeException('Recording changed');
        }
        $this->request($call, 'PUT', $sealed);
        $this->verifiedBytes($call);
    }

    private function verifiedBytes(CallRecord $call): string
    {
        $body = $this->request($call, 'GET');
        if (! str_starts_with($body, "NXREC01\n") || hash('sha256', $body) !== $call->sealed_replica_sha256) {
            throw new RuntimeException('Recording replica mismatch');
        }

        return $body;
    }

    public function restore(CallRecord $call, string $path): void
    {
        abort_unless($call->replica_verified_at && $call->recording_sealed_at && realpath(dirname($path)) === dirname($path)
            && ! file_exists($path) && ! is_link($path), 409);
        $body = $this->verifiedBytes($call);
        $temp = $path.'.'.bin2hex(random_bytes(16)).'.restore';
        $file = fopen($temp, 'xb');
        try {
            if (! chmod($temp, 0600) || fwrite($file, $body) !== strlen($body) || ! fsync($file)
                || $this->digest($call, $temp) !== $call->sealed_replica_sha256 || ! link($temp, $path)) {
                throw new RuntimeException('Recording restore failed');
            }
        } finally {
            fclose($file);
            unlink($temp);
        }
    }

    public function remove(CallRecord $call): void
    {
        $this->request($call, 'DELETE');
    }
}
