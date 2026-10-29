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
    ) {
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new InvalidArgumentException('Public key must be 32 bytes.');
        }

        $this->publicKey = $publicKey;
    }
}
