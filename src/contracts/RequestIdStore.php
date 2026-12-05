<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\contracts;

use watchkeeperhq\protocol\keys\KeyId;

interface RequestIdStore
{
    /**
     * Atomically checks and records the request ID for this key id; returns false if it is already recorded.
     * A recorded entry must count as present until strictly after $ttlSeconds have passed since it was recorded.
     */
    public function remember(KeyId $keyId, string $requestId, int $ttlSeconds): bool;
}
