<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Keys;

use InvalidArgumentException;

class SiteKey
{
    /** @var non-empty-string */
    public readonly string $publicKey;

    public function __construct(
        string $publicKey,
        public readonly bool $revoked,
        public readonly SignatureAlgorithm $algorithm,
    ) {
        if (strlen($publicKey) !== $algorithm->publicKeyBytes()) {
            throw new InvalidArgumentException("Public key must be {$algorithm->publicKeyBytes()} bytes.");
        }

        $this->publicKey = $publicKey;
    }
}
