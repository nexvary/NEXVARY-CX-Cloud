<?php

declare(strict_types=1);

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

ini_set('display_errors', '0');
ini_set('log_errors', '0');

$root = dirname(__DIR__);

function keyBytes(string $key): string
{
    if ($key === '') {
        throw new RuntimeException('Missing key');
    }

    if (!str_starts_with($key, 'base64:')) {
        return $key;
    }

    $decoded = base64_decode(substr($key, 7), true);
    if ($decoded === false || $decoded === '') {
        throw new RuntimeException('Invalid encoding');
    }

    return $decoded;
}

try {
    require $root.'/vendor/autoload.php';
    $candidate = keyBytes(rtrim((string) fgets(STDIN, 4096), "\r\n"));
    $app = require $root.'/bootstrap/app.php';
    (new LoadEnvironmentVariables)->bootstrap($app);
    (new LoadConfiguration)->bootstrap($app);
    $config = $app->make('config');

    $currentMatches = hash_equals($candidate, keyBytes((string) $config->get('app.key')));
    $previousMatches = false;
    foreach ($config->get('app.previous_keys', []) as $previousKey) {
        $previousMatches = hash_equals($candidate, keyBytes((string) $previousKey)) || $previousMatches;
    }
} catch (Throwable) {
    fwrite(STDERR, "Comparison unavailable.\n");
    exit(2);
}

printf("Current key: %s\nPrevious keys: %s\n",
    $currentMatches ? 'match' : 'different',
    $previousMatches ? 'match' : 'different',
);

exit($currentMatches || $previousMatches ? 1 : 0);
