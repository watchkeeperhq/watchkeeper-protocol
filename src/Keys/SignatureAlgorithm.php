<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Keys;

// A receiver takes the algorithm from the stored key, never from the request, so a sender cannot ask for a weaker one.
// Envelope version 1 is Ed25519 only; a new algorithm arrives with a new envelope version.
enum SignatureAlgorithm: string
{
    case Ed25519 = 'ed25519';

    // A header-carried signature must stay well under the common 8 KiB request header limit of web servers and proxies.
    public const MAX_SIGNATURE_HEADER_CHARACTERS = 6144;

    /**
     * @return positive-int
     */
    public function publicKeyBytes(): int
    {
        return match ($this) {
            self::Ed25519 => SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES,
        };
    }

    /**
     * @return positive-int
     */
    public function signatureBytes(): int
    {
        return match ($this) {
            self::Ed25519 => SODIUM_CRYPTO_SIGN_BYTES,
        };
    }

    /**
     * @param non-empty-string $signature of signatureBytes() length
     * @param non-empty-string $publicKey of publicKeyBytes() length
     */
    public function verify(string $signature, string $message, string $publicKey): bool
    {
        return match ($this) {
            self::Ed25519 => sodium_crypto_sign_verify_detached($signature, $message, $publicKey),
        };
    }
}
