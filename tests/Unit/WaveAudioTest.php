<?php

use App\Services\PBX\WaveAudio;

it('rejects empty, incomplete and overdeclared recorded media', function () {
    $path = tempnam(sys_get_temp_dir(), 'wave');
    $valid = 'RIFF'.pack('V', 40).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('Vvv', 4, 0, 1);
    try {
        foreach (['RIFF'.pack('V', 4).'WAVE', substr($valid, 0, -1), substr_replace($valid, pack('V', 0), 40, 4),
            substr_replace($valid, pack('V', 600), 40, 4)] as $bad) {
            file_put_contents($path, $bad);
            expect(WaveAudio::hasSamples($path))->toBeFalse();
        }
        file_put_contents($path, $valid);
        expect(WaveAudio::hasSamples($path))->toBeTrue();
    } finally {
        unlink($path);
    }
});

it('distinguishes digital silence from late signal without counting metadata', function () {
    $path = tempnam(sys_get_temp_dir(), 'wave');
    try {
        foreach ([[1, 16, "\0"], [1, 8, "\x80"], [6, 8, "\xd5"], [7, 8, "\xff"]] as [$codec, $bits, $zero]) {
            $width = intdiv($bits, 8);
            $body = 'WAVEfmt '.pack('VvvVVvv', 16, $codec, 1, 8000, 8000 * $width, $width, $bits)
                .'JUNK'.pack('V', 4).'test'.'data'.pack('V', 65540).str_repeat($zero, 65540);
            $wav = 'RIFF'.pack('V', strlen($body)).$body;
            file_put_contents($path, $wav);
            expect(WaveAudio::hasSamples($path))->toBeFalse();
            file_put_contents($path, substr_replace($wav, "\x12", -1));
            expect(WaveAudio::hasSamples($path))->toBeTrue();
        }
    } finally {
        unlink($path);
    }
});
