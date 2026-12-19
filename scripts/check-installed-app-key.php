<?php

/**
 * Read-only APP_KEY metadata for the active deployment environment.
 * Run: php scripts/check-installed-app-key.php
 * Uses Laravel's cached configuration when present; does not boot providers,
 * decrypt application data, connect to a database, generate keys or write caches.
 * A new CLI process cannot inspect stale configuration in existing workers.
 */

function nexvaryAppKeyExposureReport(array $configuration, ?array $knownDigests = null): array
{
    // SHA-256 of decoded historical public test fixtures; never the key values.
    $knownDigests ??= [
        'c4edaab87a27e76e1853eb10017184903929e57dc23d8394ccdb836f4374a1ea',
        'fcd1c7001db93a5739e6a09a5f7b17069f2a3a8f83435ac68b9759b3faa9b0b9',
    ];

    $configuredCipher = $configuration['cipher'] ?? null;
    $cipher = is_string($configuredCipher) ? strtolower($configuredCipher) : '';
    $supportedCipher = in_array($cipher, ['aes-128-cbc', 'aes-256-cbc', 'aes-128-gcm', 'aes-256-gcm'], true);
    $errors = $supportedCipher ? [] : ['unsupported_cipher'];
    $previous = $configuration['previous_keys'] ?? [];
    if (!is_array($previous)) {
        $errors[] = 'invalid_previous_keys';
        $previous = [];
    }

    $describe = static function ($value, string $slot) use ($cipher, $supportedCipher, $knownDigests): array {
        $result = [
            'slot' => $slot,
            'status' => 'missing',
            'sha256_prefix' => null,
            'key_bytes' => null,
            'valid_for_cipher' => false,
            'known_public_fixture' => false,
        ];
        if ($value === null || $value === '') {
            return $result;
        }
        if (!is_string($value)) {
            $result['status'] = 'invalid_type';
            return $result;
        }

        $bytes = str_starts_with($value, 'base64:')
            ? base64_decode(substr($value, 7), true)
            : $value;
        if ($bytes === false) {
            $result['status'] = 'invalid_base64';
            return $result;
        }

        $digest = hash('sha256', $bytes);
        $result['sha256_prefix'] = substr($digest, 0, 16);
        $result['key_bytes'] = strlen($bytes);
        $result['valid_for_cipher'] = $supportedCipher
            && \Illuminate\Encryption\Encrypter::supported($bytes, $cipher);
        $result['known_public_fixture'] = in_array($digest, $knownDigests, true);
        $result['status'] = $result['known_public_fixture'] ? 'known_public_fixture'
            : ($result['valid_for_cipher'] ? 'ok' : 'invalid_for_cipher');

        return $result;
    };

    $keys = [$describe($configuration['key'] ?? null, 'current')];
    foreach (array_values($previous) as $index => $value) {
        $keys[] = $describe($value, 'previous['.$index.']');
    }

    return [
        'ok' => $errors === [] && array_reduce($keys,
            static fn (bool $ok, array $key): bool => $ok && $key['status'] === 'ok', true),
        'cipher' => $supportedCipher ? strtoupper($cipher) : 'unsupported',
        'configuration_errors' => $errors,
        'keys' => $keys,
    ];
}

function nexvaryRunAppKeyExposureCheck(string $basePath): int
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    $originalBufferLevel = ob_get_level();
    ob_start();

    try {
        require $basePath.'/vendor/autoload.php';
        $app = require $basePath.'/bootstrap/app.php';

        // Laravel's default dotenv error handler prints the offending source.
        // Replace only that error renderer, retaining its configuration loader.
        $environmentLoader = new class extends \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables {
            protected function writeErrorAndDie(\Dotenv\Exception\InvalidFileException $error): never
            {
                throw new \RuntimeException('Invalid environment configuration.');
            }
        };
        $environmentLoader->bootstrap($app);
        (new \Illuminate\Foundation\Bootstrap\LoadConfiguration)->bootstrap($app);

        $report = nexvaryAppKeyExposureReport([
            'key' => $app['config']->get('app.key'),
            'cipher' => $app['config']->get('app.cipher'),
            'previous_keys' => $app['config']->get('app.previous_keys', []),
        ]);
        $report['configuration_cached'] = $app->configurationIsCached();
        $report['scope'] = 'current_cli_configuration';
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    } catch (\Throwable $error) {
        while (ob_get_level() > $originalBufferLevel) {
            ob_end_clean();
        }
        fwrite(STDERR, "Application key metadata could not be read; configuration was not changed.\n");
        return 2;
    }

    while (ob_get_level() > $originalBufferLevel) {
        ob_end_clean();
    }
    fwrite(STDOUT, $json.PHP_EOL);
    return $report['ok'] ? 0 : 1;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(nexvaryRunAppKeyExposureCheck(dirname(__DIR__)));
}
