<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

use watchkeeperhq\protocol\keys\KeyId;

class VerifiedRequest
{
    public function __construct(
        public readonly KeyId $keyId,
        public readonly int $timestamp,
        public readonly string $requestId,
    ) {
    }
}
