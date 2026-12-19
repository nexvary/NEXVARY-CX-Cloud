<?php

declare(strict_types=1);

namespace Nexvary\ManagedFusionPbx;

use RuntimeException;

final class SofiaCredentialEnvelope
{
    private const UUID = '[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}';

    public static function key(string $path, int $size): string
    {
        $metadata = @lstat($path);
        if (!$metadata || $metadata['uid'] !== 0 || ($metadata['mode'] & 0170022) !== 0100000
            || $metadata['size'] > 256) {
            throw new RuntimeException('The Sofia credential key is unavailable.');
        }

        $material = @file_get_contents($path, false, null, 0, 256);
        $key = is_string($material) ? base64_decode(trim($material), true) : false;
        if ($key === false || strlen($key) !== $size) {
            throw new RuntimeException('The Sofia credential key is invalid.');
        }

        return $key;
    }

    public static function seal(string $gateway, string $domain, #[\SensitiveParameter] string $password, string $publicKey): string
    {
        self::validateId($gateway);
        self::validateId($domain);
        self::validatePassword($password);
        $plaintext = $gateway."\n".$domain."\n".$password;
        try {
            return 'nxcx-v1.'.$domain.'.'.sodium_bin2base64(
                sodium_crypto_box_seal($plaintext, $publicKey), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING
            );
        } finally {
            sodium_memzero($plaintext);
        }
    }

    public static function resolve(string $gateway, string $envelope, #[\SensitiveParameter] string $keyPair): string
    {
        self::validateId($gateway);
        if (!preg_match('/\Anxcx-v1\.('.self::UUID.')\.([A-Za-z0-9_-]{160,1900})\z/D', $envelope, $match)) {
            throw new RuntimeException('The Sofia credential envelope is invalid.');
        }

        $payload = sodium_crypto_box_seal_open(
            sodium_base642bin($match[2], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            $keyPair
        );
        $binding = $gateway."\n".$match[1]."\n";
        if ($payload === false || !str_starts_with($payload, $binding)) {
            throw new RuntimeException('The Sofia credential could not be verified.');
        }

        try {
            $password = substr($payload, strlen($binding));
            self::validatePassword($password);

            return $password;
        } finally {
            sodium_memzero($payload);
        }
    }

    private static function validateId(string $id): void
    {
        if (!preg_match('/\A'.self::UUID.'\z/D', $id)) {
            throw new RuntimeException('The Sofia credential identity is invalid.');
        }
    }

    private static function validatePassword(#[\SensitiveParameter] string $password): void
    {
        if ($password === '' || strlen($password) > 1024 || !preg_match('/\A[^\x00-\x1F\x7F]+\z/uD', $password)) {
            throw new RuntimeException('The Sofia credential is invalid.');
        }
    }
}
