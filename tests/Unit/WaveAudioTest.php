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
