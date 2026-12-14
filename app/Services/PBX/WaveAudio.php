<?php

namespace App\Services\PBX;

final class WaveAudio
{
    // Seek over metadata and samples. Never load a whole call into memory.
    public static function hasSamples(string $path): bool
    {
        $file = @fopen($path, 'rb');
        if (!$file) {
            return false;
        }
        try {
            $header = fread($file, 12);
            $size = fstat($file)['size'] ?? 0;
            if (substr($header, 0, 4) !== 'RIFF' || substr($header, 8) !== 'WAVE'
                || unpack('V', substr($header, 4, 4))[1] + 8 !== $size) {
                return false;
            }
            $alignment = 0;
            $samples = false;
            for ($offset = 12, $i = 0; $offset < $size && $i < 1024; $i++) {
                if (fseek($file, $offset) !== 0 || strlen($chunk = fread($file, 8)) !== 8) {
                    return false;
                }
                $length = unpack('V', substr($chunk, 4))[1];
                $offset += 8 + $length + ($length % 2);
                if ($offset > $size) {
                    return false;
                }
                if (substr($chunk, 0, 4) === 'fmt ') {
                    if ($alignment || $length < 16 || strlen($format = fread($file, 16)) !== 16) {
                        return false;
                    }
                    $alignment = unpack('v', substr($format, 12, 2))[1];
                } elseif (substr($chunk, 0, 4) === 'data') {
                    if (!$alignment || !$length || $length % $alignment !== 0) {
                        return false;
                    }
                    $samples = true;
                }
            }

            return $samples && $offset === $size;
        } finally {
            fclose($file);
        }
    }
}
