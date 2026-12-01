<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__, 2).'/scripts/check-installed-app-key.php';

it('normalizes random raw and base64 keys to the same safe fingerprint', function () {
    $bytes = random_bytes(32);
    $raw = nexvaryAppKeyExposureReport(['cipher' => 'AES-256-CBC', 'key' => $bytes], []);
    $encoded = nexvaryAppKeyExposureReport([
        'cipher' => 'AES-256-CBC', 'key' => 'base64:'.base64_encode($bytes),
    ], []);

    expect($raw === $encoded)->toBeTrue()
        ->and($raw['ok'])->toBeTrue()
        ->and($raw['keys'][0]['sha256_prefix'])->toBe(substr(hash('sha256', $bytes), 0, 16))
        ->and($raw['keys'][0]['key_bytes'])->toBe(32)
        ->and($raw['keys'][0]['valid_for_cipher'])->toBeTrue();
});

it('flags a known fixture in either current or previous slots using synthetic digests', function () {
    $current = random_bytes(32);
    $previous = random_bytes(32);
    $configuration = [
        'cipher' => 'AES-256-CBC', 'key' => 'base64:'.base64_encode($current),
        'previous_keys' => ['base64:'.base64_encode($previous)],
    ];
    $previousMatch = nexvaryAppKeyExposureReport($configuration, [hash('sha256', $previous)]);
    $currentMatch = nexvaryAppKeyExposureReport($configuration, [hash('sha256', $current)]);

    expect($previousMatch['ok'])->toBeFalse()
        ->and($previousMatch['keys'][0]['status'])->toBe('ok')
        ->and($previousMatch['keys'][1]['slot'])->toBe('previous[0]')
        ->and($previousMatch['keys'][1]['known_public_fixture'])->toBeTrue()
        ->and($currentMatch['ok'])->toBeFalse()
        ->and($currentMatch['keys'][0]['known_public_fixture'])->toBeTrue();
});

it('fails closed for missing malformed and incorrectly sized keys', function ($value, $status) {
    $report = nexvaryAppKeyExposureReport(['cipher' => 'AES-256-CBC', 'key' => $value], []);

    expect($report['ok'])->toBeFalse()
        ->and($report['keys'][0]['status'])->toBe($status)
        ->and($report['keys'][0]['valid_for_cipher'])->toBeFalse();
})->with([
    'missing' => [null, 'missing'],
    'empty' => ['', 'missing'],
    'invalid type' => [123, 'invalid_type'],
    'malformed base64' => ['base64:%%%', 'invalid_base64'],
    'empty decoded key' => ['base64:', 'invalid_for_cipher'],
    'incorrect byte count' => [str_repeat('x', 31), 'invalid_for_cipher'],
]);

it('rejects malformed previous-key configuration and unsupported ciphers without echoing them', function () {
    $privateInput = bin2hex(random_bytes(24));
    $report = nexvaryAppKeyExposureReport([
        'key' => random_bytes(32), 'cipher' => $privateInput, 'previous_keys' => $privateInput,
    ], []);

    expect($report['ok'])->toBeFalse()
        ->and($report['configuration_errors'])->toBe(['unsupported_cipher', 'invalid_previous_keys'])
        ->and($report['cipher'] === 'unsupported')->toBeTrue()
        ->and(str_contains(json_encode($report, JSON_THROW_ON_ERROR), $privateInput))->toBeFalse();
});

it('rejects an invalid previous key even when the current key is usable', function () {
    $report = nexvaryAppKeyExposureReport([
        'cipher' => 'AES-256-CBC', 'key' => random_bytes(32), 'previous_keys' => [null],
    ], []);

    expect($report['ok'])->toBeFalse()
        ->and($report['keys'][0]['status'])->toBe('ok')
        ->and($report['keys'][1]['status'])->toBe('missing');
});

it('emits no raw or base64 key material in its JSON report', function () {
    $current = bin2hex(random_bytes(16));
    $previous = bin2hex(random_bytes(16));
    $currentEncoded = 'base64:'.base64_encode($current);
    $previousEncoded = 'base64:'.base64_encode($previous);
    $report = nexvaryAppKeyExposureReport([
        'cipher' => 'AES-256-CBC', 'key' => $currentEncoded, 'previous_keys' => [$previousEncoded],
    ], []);
    $json = json_encode($report, JSON_THROW_ON_ERROR);

    expect($report['ok'])->toBeTrue()
        ->and(strlen($report['keys'][0]['sha256_prefix']))->toBe(16)
        ->and(strlen($report['keys'][1]['sha256_prefix']))->toBe(16);
    foreach ([$current, $previous, $currentEncoded, $previousEncoded] as $privateValue) {
        expect(str_contains($json, $privateValue))->toBeFalse();
    }
});

it('inspects cached configuration in a separate CLI process instead of the inherited key', function () {
    $root = dirname(__DIR__, 2);
    $base = sys_get_temp_dir().'/nexvary-key-check-'.bin2hex(random_bytes(12));
    $files = new Filesystem;
    $cachedBytes = random_bytes(32);
    $inheritedBytes = random_bytes(32);
    $cachedKey = 'base64:'.base64_encode($cachedBytes);
    $inheritedKey = 'base64:'.base64_encode($inheritedBytes);

    try {
        foreach (['vendor', 'bootstrap/cache', 'scripts'] as $directory) {
            $files->makeDirectory($base.'/'.$directory, 0700, true);
        }
        $files->put($base.'/vendor/autoload.php', '<?php require '.var_export($root.'/vendor/autoload.php', true).';');
        $files->put($base.'/bootstrap/app.php', '<?php return new \\Illuminate\\Foundation\\Application(dirname(__DIR__));');
        $files->copy($root.'/scripts/check-installed-app-key.php', $base.'/scripts/check-installed-app-key.php');
        $cachePath = $base.'/bootstrap/cache/config.php';
        $files->put($cachePath, '<?php return '.var_export([
            'app' => ['key' => $cachedKey, 'cipher' => 'AES-256-CBC', 'previous_keys' => [], 'env' => 'testing'],
        ], true).';');
        chmod($cachePath, 0600);

        $process = new Process([PHP_BINARY, $base.'/scripts/check-installed-app-key.php'], $base, [
            'APP_KEY' => $inheritedKey,
            'APP_CONFIG_CACHE' => $cachePath,
            'APP_PREVIOUS_KEYS' => false,
            'APP_ENV' => 'testing',
        ]);
        $process->setTimeout(30)->run();

        expect($process->getExitCode())->toBe(0)
            ->and($process->getErrorOutput() === '')->toBeTrue();
        $output = $process->getOutput();
        $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        expect($report['ok'])->toBeTrue()
            ->and($report['configuration_cached'])->toBeTrue()
            ->and($report['scope'])->toBe('current_cli_configuration')
            ->and($report['keys'][0]['sha256_prefix'])->toBe(substr(hash('sha256', $cachedBytes), 0, 16))
            ->and($report['keys'][0]['sha256_prefix'])->not->toBe(substr(hash('sha256', $inheritedBytes), 0, 16))
            ->and(str_contains($output, $cachedKey))->toBeFalse()
            ->and(str_contains($output, $inheritedKey))->toBeFalse()
            ->and($report['keys'][0]['key_bytes'])->toBe(32);
    } finally {
        $files->deleteDirectory($base);
    }
});

it('returns a generic CLI error for malformed environment syntax without disclosing its contents', function () {
    $root = dirname(__DIR__, 2);
    $base = sys_get_temp_dir().'/nexvary-key-check-'.bin2hex(random_bytes(12));
    $files = new Filesystem;
    $privateMarker = bin2hex(random_bytes(32));
    $malformedEnvironment = 'BROKEN_VALUE="'.$privateMarker."\n";

    try {
        foreach (['vendor', 'bootstrap', 'scripts'] as $directory) {
            $files->makeDirectory($base.'/'.$directory, 0700, true);
        }
        $files->put($base.'/vendor/autoload.php', '<?php require '.var_export($root.'/vendor/autoload.php', true).';');
        $files->put($base.'/bootstrap/app.php', '<?php return new \\Illuminate\\Foundation\\Application(dirname(__DIR__));');
        $files->copy($root.'/scripts/check-installed-app-key.php', $base.'/scripts/check-installed-app-key.php');
        $files->put($base.'/.env', $malformedEnvironment);
        chmod($base.'/.env', 0600);

        $process = new Process([PHP_BINARY, $base.'/scripts/check-installed-app-key.php'], $base, [
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $base.'/bootstrap/absent-config.php',
            'APP_PREVIOUS_KEYS' => false,
            'APP_ENV' => 'testing',
        ]);
        $process->setTimeout(30)->run();

        expect($process->getExitCode())->toBe(2)
            ->and($process->getOutput() === '')->toBeTrue()
            ->and($process->getErrorOutput() === "Application key metadata could not be read; configuration was not changed.\n")->toBeTrue()
            ->and(str_contains($process->getOutput().$process->getErrorOutput(), $privateMarker))->toBeFalse()
            ->and($files->get($base.'/.env') === $malformedEnvironment)->toBeTrue();
    } finally {
        $files->deleteDirectory($base);
    }
});
