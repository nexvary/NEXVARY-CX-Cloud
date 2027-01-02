<?php

namespace App\Services\PBX;

use RuntimeException;

// Offline quarantine only. A trusted recorder checkpoint covers the sample bytes,
// independently of the provisional header. Never overwrite or promote the source.
final class InterruptedCapture
{
    // Trusted offline worker only. Publish a complete authenticated copy atomically.
    public static function quarantine(string $path, int $checkpoint, string $digest, int $expected, string $dir, string $key): string
    {
        if (realpath($dir) !== $dir || !is_dir($dir) || (fileperms($dir) & 0077) || strlen($key) !== 32) {
            throw new RuntimeException('Unsafe quarantine');
        }
        $copy = self::recover($path, $checkpoint, $digest, $expected)['quarantine'];
        $wave = $copy->fread(44 + 2 * $checkpoint);
        if (strlen($wave) !== 44 + 2 * $checkpoint) {
            throw new RuntimeException('Incomplete copy');
        }
        $target = $dir.'/'.hash_hmac('sha256', $path.'|'.$digest, $key).'.sealed';
        $tmp = tempnam($dir, '.capture-');
        if (!$tmp) {
            throw new RuntimeException('Unavailable quarantine');
        }
        try {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $blob = $nonce.sodium_crypto_secretbox($wave, $nonce, $key);
            if (file_put_contents($tmp, $blob) !== strlen($blob) || (!is_file($target) && !@link($tmp, $target) && !is_file($target))
                || is_link($target) || filesize($target) !== strlen($blob)) {
                throw new RuntimeException('Quarantine write failed');
            }
            $saved = file_get_contents($target);
            if (sodium_crypto_secretbox_open(substr($saved, 24), substr($saved, 0, 24), $key) !== $wave) {
                throw new RuntimeException('Quarantine conflict');
            }

            return $target;
        } finally {
            unlink($tmp);
        }
    }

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
