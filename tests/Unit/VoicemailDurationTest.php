<?php

use App\Services\PBX\VoicemailAudio;

it('preserves every permitted frame including final signal after silence and excludes only excess', function (int $seconds) {
    $path = tempnam(sys_get_temp_dir(), 'cx-vm-');
    try {
        $rate = 8000;
        foreach ([-1, 0, 1, 7840] as $over) {
            $length = $seconds * $rate + min(0, $over);
            $wanted = str_repeat("\0\0", $length - 2)."\x22\x33\x44\x55";
            $pcm = $wanted.str_repeat("\x66\x77", max(0, $over));
            $body = 'WAVEJUNK'.pack('V', 3)."tag\0".'fmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16)
                .'data'.pack('V', strlen($pcm)).$pcm;
            $raw = 'RIFF'.pack('V', strlen($body)).$body;
            file_put_contents($path, $raw);
            $result = VoicemailAudio::bounded($path, $seconds);
            if ($over <= 0) {
                expect($result)->toBe($path);
            } else {
                expect($result)->toBeInstanceOf(SplTempFileObject::class);
                $bytes = $result->fread($result->fstat()['size']);
                expect(unpack('V', substr($bytes, 4, 4))[1])->toBe(strlen($bytes) - 8)
                    ->and(unpack('V', substr($bytes, 40, 4))[1])->toBe(strlen($wanted))
                    ->and(substr($bytes, 44))->toBe($wanted);
            }
            expect(hash_file('sha256', $path))->toBe(hash('sha256', $raw));
        }
    } finally {
        unlink($path);
    }
})->with([5, 8, 10, 15, 30, 60, 120]);

it('uses all channels per frame and updates the G711 sample count', function () {
    $path = tempnam(sys_get_temp_dir(), 'cx-vm-');
    try {
        $pcm = str_repeat("\x01\x02", 8001);
        $body = 'WAVEfmt '.pack('VvvVVvv', 16, 7, 2, 8000, 16000, 2, 8).'data'.pack('V', strlen($pcm)).$pcm;
        file_put_contents($path, 'RIFF'.pack('V', strlen($body)).$body);
        $copy = VoicemailAudio::bounded($path, 1);
        $bytes = $copy->fread($copy->fstat()['size']);
        expect(substr($bytes, 38, 12))->toBe('fact'.pack('VV', 4, 8000))
            ->and(substr($bytes, 58))->toBe(substr($pcm, 0, 16000));
        file_put_contents($path, substr($bytes, 0, -1));
        expect(fn () => VoicemailAudio::bounded($path, 1))->toThrow(RuntimeException::class);
    } finally {
        unlink($path);
    }
});
