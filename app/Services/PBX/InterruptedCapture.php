<?php

namespace App\Services\PBX;

use RuntimeException;

// Offline quarantine only. A trusted recorder checkpoint covers the sample bytes,
// independently of the provisional header. Never overwrite or promote the source.
final class InterruptedCapture
{
    public static function recover(string $path, int $checkpoint, string $digest, int $expected): array
    {
        if ($checkpoint < 1 || $checkpoint > 8000 * 600 || $expected < $checkpoint || is_link($path)) {
            throw new RuntimeException('Invalid capture checkpoint');
        }
        $file = fopen($path, 'rb');
        if (!$file) {
            throw new RuntimeException('Unavailable capture');
        }
        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Active capture');
            }
            $stat = fstat($file);
            $format = 'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data';
            $header = fread($file, 44);
            if (($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1
                || strlen($header) !== 44 || substr($header, 0, 4) !== 'RIFF'
                || substr($header, 8, 32) !== $format || $stat['size'] > 44 + 2 * $expected
                || $stat['size'] < 44 + 2 * $checkpoint) {
                throw new RuntimeException('Unsupported capture');
            }
            $pcm = stream_get_contents($file, 2 * $checkpoint);
            if (strlen($pcm) !== 2 * $checkpoint || !hash_equals($digest, hash('sha256', $pcm))
                || fstat($file)['size'] !== $stat['size']) {
                throw new RuntimeException('Unverified capture');
            }
            $copy = new \SplTempFileObject(-1);
            $copy->fwrite('RIFF'.pack('V', 36 + strlen($pcm)).$format.pack('V', strlen($pcm)).$pcm);
            $copy->rewind();

            return ['quarantine' => $copy, 'recovered_samples' => $checkpoint,
                'missing_samples' => $expected - $checkpoint, 'discarded_bytes' => $stat['size'] - 44 - strlen($pcm)];
        } finally {
            fclose($file);
        }
    }
}
