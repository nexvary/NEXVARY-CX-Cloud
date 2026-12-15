<?php

use App\Services\PBX\WaveAudio;

it('checks G711 frame size and byte rate before accepting audio', function (int $codec, int $bits, int $align, int $bytes, bool $valid) {
    $path = tempnam(sys_get_temp_dir(), 'cx-g711-');
    try {
        file_put_contents($path, 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, $codec, 1, 8000, $bytes, $align, $bits)
            .'data'.pack('V', 4)."\x20\x31\x42\x53");
        expect(WaveAudio::hasSamples($path))->toBe($valid);
    } finally {
        unlink($path);
    }
})->with([
    [6, 8, 1, 8000, true],
    [7, 8, 1, 8000, true],
    [6, 16, 1, 8000, false],
    [7, 8, 2, 16000, false],
    [6, 8, 1, 16000, false],
]);
