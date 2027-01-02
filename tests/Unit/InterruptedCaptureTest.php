<?php

use App\Services\PBX\InterruptedCapture;
use App\Services\PBX\WaveAudio;

it('recovers only checkpointed PCM after a writer dies with an incomplete frame', function () {
    $path = tempnam(sys_get_temp_dir(), 'capture');
    $writer = <<<'WRITER'
        $f = fopen($argv[1], 'wb');
        flock($f, LOCK_EX);
        fwrite($f, 'RIFF'.pack('V', 0).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 0));
        $samples = '';
        for ($i = 0; $i < 8000; $i++) {
            $samples .= pack('v', (int) (4000 * sin(2 * M_PI * 440 * $i / 8000)));
        }
        fwrite($f, $samples."\x21");
        fflush($f);
        echo hash('sha256', $samples)."\n";
        sleep(10);
        WRITER;
    $process = proc_open([PHP_BINARY, '-r', $writer, $path], [1 => ['pipe', 'w']], $pipes);
    try {
        $hash = trim(fgets($pipes[1]));
        expect(fn () => InterruptedCapture::recover($path, 8000, $hash, 12000))->toThrow(RuntimeException::class, 'Active capture');
        proc_terminate($process, 9);
        fclose($pipes[1]);
        proc_close($process);
        $before = hash_file('sha256', $path);
        expect(WaveAudio::hasSamples($path))->toBeFalse();
        $result = InterruptedCapture::recover($path, 8000, $hash, 12000);
        $result['quarantine']->fseek(44);
        expect(hash('sha256', $result['quarantine']->fread(16000)))->toBe($hash)
            ->and($result['missing_samples'])->toBe(4000)
            ->and($result['discarded_bytes'])->toBe(1)
            ->and(hash_file('sha256', $path))->toBe($before);
        mkdir($dir = $path.'.private', 0700);
        $key = random_bytes(32);
        try {
            $save = fn () => InterruptedCapture::quarantine($path, 8000, $hash, 12000, $dir, $key);
            $sealed = $save();
            expect($save())->toBe($sealed);
            file_put_contents($sealed, str_repeat('x', filesize($sealed)));
            expect($save)->toThrow(RuntimeException::class, 'Quarantine conflict');
        } finally {
            foreach (glob($dir.'/*.sealed') as $item) {
                unlink($item);
            }
            rmdir($dir);
        }
        file_put_contents($path, substr_replace(file_get_contents($path), 'x', 44, 1));
        expect(fn () => InterruptedCapture::recover($path, 8000, $hash, 12000))->toThrow(RuntimeException::class, 'Unverified capture');
    } finally {
        if (is_resource($process)) {
            proc_terminate($process, 9);
            proc_close($process);
        }
        unlink($path);
    }
});
