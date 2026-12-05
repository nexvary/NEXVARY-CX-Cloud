<?php

use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

it('uses a process-local test key and no inherited previous keys', function () {
    $key = config('app.key');
    expect(is_string($key) && str_starts_with($key, 'base64:'))->toBeTrue();
    $decoded = base64_decode(substr($key, 7), true);
    expect(is_string($decoded) ? strlen($decoded) : 0)->toBe(32);
    expect(config('app.previous_keys') === [])->toBeTrue();
    expect($key === getenv('APP_KEY'))->toBeTrue();
    expect(app()->environment('testing'))->toBeTrue();
    expect(app()->configurationIsCached())->toBeFalse();

    $encrypted = \Illuminate\Support\Facades\Crypt::encryptString('synthetic test payload');
    expect(\Illuminate\Support\Facades\Crypt::decryptString($encrypted))->toBe('synthetic test payload');
});

it('replaces inherited keys with a different key in each test process', function () {
    $inherited = 'base64:'.base64_encode(random_bytes(32));
    $script = <<<'PHP'
// Simulate PHPUnit overriding getenv/$_ENV but leaving an inherited $_SERVER.
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'production';
require getcwd().'/tests/bootstrap.php';
$key = getenv('APP_KEY');
echo json_encode([
    'fingerprint' => hash('sha256', $key),
    'bytes' => strlen(base64_decode(substr($key, 7), true)),
    'mirrored' => $_ENV['APP_KEY'] === $key && $_SERVER['APP_KEY'] === $key,
    'previous_empty' => getenv('APP_PREVIOUS_KEYS') === '' && $_ENV['APP_PREVIOUS_KEYS'] === '' && $_SERVER['APP_PREVIOUS_KEYS'] === '',
    'testing_environment' => getenv('APP_ENV') === 'testing' && $_ENV['APP_ENV'] === 'testing' && $_SERVER['APP_ENV'] === 'testing',
    'isolated_cache' => getenv('APP_CONFIG_CACHE') !== 'bootstrap/cache/config.php' && !file_exists(getcwd().'/'.getenv('APP_CONFIG_CACHE')),
    'cache_mirrored' => $_ENV['APP_CONFIG_CACHE'] === getenv('APP_CONFIG_CACHE') && $_SERVER['APP_CONFIG_CACHE'] === getenv('APP_CONFIG_CACHE'),
], JSON_THROW_ON_ERROR);
PHP;

    $results = [];
    foreach (range(1, 2) as $attempt) {
        $process = new Process([PHP_BINARY, '-r', $script], base_path(), [
            'APP_ENV' => 'testing',
            'APP_KEY' => $inherited,
            'APP_PREVIOUS_KEYS' => $inherited,
            'APP_CONFIG_CACHE' => 'bootstrap/cache/config.php',
        ]);
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        expect($result['bytes'])->toBe(32);
        expect($result['mirrored'])->toBeTrue();
        expect($result['previous_empty'])->toBeTrue();
        expect($result['testing_environment'])->toBeTrue();
        expect($result['isolated_cache'])->toBeTrue();
        expect($result['cache_mirrored'])->toBeTrue();
        expect($result['fingerprint'])->not->toBe(hash('sha256', $inherited));
        $results[] = $result['fingerprint'];
    }
    expect($results[0])->not->toBe($results[1]);
});

it('refuses to load the test bootstrap outside testing', function () {
    $process = new Process([PHP_BINARY, '-r', "require getcwd().'/tests/bootstrap.php';"], base_path(), [
        'APP_ENV' => 'production',
    ]);
    $process->run();
    expect($process->isSuccessful())->toBeFalse();
    expect($process->getErrorOutput())->toContain('The test bootstrap requires APP_ENV=testing.');
});
