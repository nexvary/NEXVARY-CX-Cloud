<?php

namespace App\Services\PBX;

use RuntimeException;
use SplTempFileObject;

/** Limit delivery to whole audio frames without modifying the native mailbox. */
final class VoicemailAudio
{
    public static function bounded(string $path, int $seconds): string|SplTempFileObject
    {
        if ($seconds < 1 || $seconds > 3600 || !WaveAudio::hasSamples($path, true, $layout)) {
            throw new RuntimeException('Invalid voicemail format or duration.');
        }
        $fmt = $layout['format'];
        $frames = $fmt['rate'] * $seconds;
        if ($frames >= intdiv($layout['length'], $fmt['align'])) {
            return $path;
        }

        // Drop ancillary chunks only for the bounded playback copy. RIFF chunk
        // padding, tags, the start prompt and wall-clock delays are not audio.
        $length = $frames * $fmt['align'];
        $format = pack('vvVVvv', $fmt['codec'], $fmt['channels'], $fmt['rate'], $fmt['bytes'], $fmt['align'], $fmt['bits']);
        $chunks = $fmt['codec'] === 1
            ? 'fmt '.pack('V', 16).$format
            : 'fmt '.pack('V', 18).$format."\0\0".'fact'.pack('VV', 4, $frames);
        $chunks .= 'data'.pack('V', $length);
        $header = 'RIFF'.pack('V', 4 + strlen($chunks) + $length + $length % 2).'WAVE'.$chunks;
        $source = fopen($path, 'rb');
        if (!$source) {
            throw new RuntimeException('Unavailable voicemail.');
        }
        try {
            $copy = new SplTempFileObject();
            if (fseek($source, $layout['offset']) !== 0 || $copy->fwrite($header) !== strlen($header)) {
                throw new RuntimeException('Invalid voicemail header.');
            }
            for ($left = $length; $left > 0; $left -= strlen($block)) {
                $block = fread($source, min(65536, $left));
                if ($block === false || $block === '' || $copy->fwrite($block) !== strlen($block)) {
                    throw new RuntimeException('Incomplete voicemail.');
                }
            }
            if ($length % 2 && $copy->fwrite("\0") !== 1) {
                throw new RuntimeException('Incomplete voicemail padding.');
            }
            $copy->rewind();

            return $copy;
        } finally {
            fclose($source);
        }
    }
}
