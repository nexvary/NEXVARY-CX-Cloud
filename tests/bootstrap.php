<?php

use Illuminate\Encryption\Encrypter;

require dirname(__DIR__).'/vendor/autoload.php';

// Keep tests isolated from local and deployed encryption keys.
$key = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

$testEnvironment = [
    'APP_KEY' => $key,
    'APP_PREVIOUS_KEYS' => '',
    'APP_CONFIG_CACHE' => sys_get_temp_dir().'/nexvary-test-config-'.bin2hex(random_bytes(16)).'.php',
];

foreach ($testEnvironment as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $_SERVER[$name] = $value;
}
