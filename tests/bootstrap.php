<?php

use Illuminate\Encryption\Encrypter;

require dirname(__DIR__).'/vendor/autoload.php';

// Keep tests isolated from local and deployed encryption keys.
$key = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

foreach (['APP_KEY' => $key, 'APP_PREVIOUS_KEYS' => ''] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $_SERVER[$name] = $value;
}
