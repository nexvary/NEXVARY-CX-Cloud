<?php

namespace App\Services\PBX;

final class WaveAudio
{
    // Skip metadata and scan for signal in bounded blocks.
    public static function hasSamples(string $path, bool $requireDecodedSignal = false, ?array &$layout = null): bool
    {
        $layout = null;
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
            $silence = null;
            $samples = false;
            $seenData = false;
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
                    $fmt = unpack('vcodec/vchannels/Vrate/Vbytes/valign/vbits', $format);
                    $alignment = $fmt['align'];
                    if (!$alignment || !$fmt['channels'] || !$fmt['rate']) {
                        return false;
                    }
                    if ($fmt['codec'] === 1) {
                        if (!in_array($fmt['bits'], [8, 16, 24, 32], true)
                            || $alignment * 8 !== $fmt['channels'] * $fmt['bits']
                            || $fmt['bytes'] !== $alignment * $fmt['rate']) {
                            return false;
                        }
                        $silence = $fmt['bits'] === 8 ? "\x80" : "\0";
                    } elseif (in_array($fmt['codec'], [6, 7], true)) {
                        if ($fmt['bits'] !== 8 || $alignment !== $fmt['channels']
                            || $fmt['bytes'] !== $alignment * $fmt['rate']) {
                            return false;
                        }
                        $silence = $fmt['codec'] === 6 ? "\xd5\x55" : "\xff\x7f";
                    }
                } elseif (substr($chunk, 0, 4) === 'data') {
                    if ($seenData || !$alignment || !$length || $length % $alignment !== 0) {
                        return false;
                    }
                    $seenData = true;
                    $frames = ['format' => $fmt, 'offset' => ftell($file), 'length' => $length];
                    // Voicemail retains the structural fallback for external codecs.
                    if ($silence === null) {
                        if ($requireDecodedSignal) {
                            return false;
                        }
                        $samples = true;
                    }
                    while (!$samples && $length > 0) {
                        $block = fread($file, min($length, 65536));
                        if ($block === false || $block === '') {
                            return false;
                        }
                        $length -= strlen($block);
                        $samples = strspn($block, $silence) !== strlen($block);
                    }
                }
            }

            if (!$samples || $offset !== $size) {
                return false;
            }
            $layout = $frames;

            return true;
        } finally {
            fclose($file);
        }
    }
}
