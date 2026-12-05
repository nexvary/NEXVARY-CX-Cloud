<?php

// PHPUnit sets APP_ENV before loading this file. Never load it as an app bootstrap.
$environment = $_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? getenv('APP_ENV');
if ($environment !== 'testing') {
    throw new RuntimeException('The test bootstrap requires APP_ENV=testing.');
}

require dirname(__DIR__).'/vendor/autoload.php';

// One fresh key per test process keeps round trips stable without reusing a
// committed fixture or an inherited installation key. Do not log this value.
$testKey = 'base64:'.base64_encode(random_bytes(32));
// An installation's cached configuration would bypass the environment values.
// Select a new, absent cache path without reading, clearing or changing its cache.
do {
    $testConfigCache = 'bootstrap/cache/config.testing-'.bin2hex(random_bytes(16)).'.php';
    $testConfigPath = dirname(__DIR__).'/'.$testConfigCache;
} while (file_exists($testConfigPath) || is_link($testConfigPath));

foreach ([
    'APP_ENV' => 'testing',
    'APP_KEY' => $testKey,
    'APP_PREVIOUS_KEYS' => '',
    'APP_CONFIG_CACHE' => $testConfigCache,
] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}
unset($environment, $testKey, $testConfigCache, $testConfigPath, $name, $value);
