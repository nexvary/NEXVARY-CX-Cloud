<?php

declare(strict_types=1);

require __DIR__.'/SofiaCredentialEnvelope.php';

use Nexvary\ManagedFusionPbx\SofiaCredentialEnvelope;

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit(64);
}

try {
    $key = SofiaCredentialEnvelope::key('/etc/nexvary/fusionpbx-sofia.key', SODIUM_CRYPTO_BOX_KEYPAIRBYTES);
    $password = SofiaCredentialEnvelope::resolve($argv[1], $argv[2], $key);
    $escaped = htmlspecialchars($password, ENT_QUOTES | ENT_XML1, 'UTF-8');
    echo str_replace('$', '&#36;', $escaped);
    sodium_memzero($key);
    sodium_memzero($password);
} catch (Throwable) {
    // The caller receives only an exit code when the key or envelope is invalid.
    exit(65);
}
