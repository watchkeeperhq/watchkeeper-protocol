<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\keys;

use InvalidArgumentException;
use watchkeeperhq\protocol\envelope\Base64Url;

class KeyId
{
    private const LENGTH_BYTES = 16;

    private function __construct(
        public readonly string $value,
    ) {
    }

    public static function fromPublicKey(string $publicKey): self
    {
        $digest = substr(hash('sha256', $publicKey, true), 0, self::LENGTH_BYTES);

        return new self(Base64Url::encode($digest));
    }

    public static function fromString(string $value): self
    {
        $bytes = Base64Url::decode($value);

        if ($bytes === null || strlen($bytes) !== self::LENGTH_BYTES) {
            throw new InvalidArgumentException('Key id must be 16 bytes of base64url.');
        }

        return new self($value);
    }
}
