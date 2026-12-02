<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Persistence;

use VeraTag\Concrete\Contract\ApiError;

final readonly class SecretVault
{
    private string $key;

    public function __construct()
    {
        $encoded = getenv('VERATAG_STORAGE_KEY');
        if (!is_string($encoded) || $encoded === '') {
            throw new ApiError('veratag_host_setup_required', 'Configure VERATAG_STORAGE_KEY on web and CLI.', 503);
        }
        $decoded = base64_decode($encoded, true);
        if (!is_string($decoded) || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new ApiError('veratag_host_setup_required', 'VERATAG_STORAGE_KEY must be 32 bytes encoded with base64.', 503);
        }
        $this->key = $decoded;
    }

    public function seal(string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $this->key));
    }

    public function open(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new ApiError('veratag_corrupt_secret', 'Stored credential is invalid.', 500);
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key);
        if ($plaintext === false) {
            throw new ApiError('veratag_corrupt_secret', 'Stored credential cannot be decrypted with the configured key.', 500);
        }
        return $plaintext;
    }
}
