<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Envelope;

use watchkeeperhq\protocol\Keys\KeyId;

class VerifiedRequest
{
    public function __construct(
        public readonly KeyId $keyId,
        public readonly int $timestamp,
        public readonly string $requestId,
    ) {
    }
}
