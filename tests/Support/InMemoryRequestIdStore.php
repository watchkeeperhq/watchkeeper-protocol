<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use watchkeeperhq\protocol\Contracts\RequestIdStore;
use watchkeeperhq\protocol\Keys\KeyId;

class InMemoryRequestIdStore implements RequestIdStore
{
    /** @var array<string, int> */
    public array $seen = [];

    public ?int $lastTtl = null;

    public function remember(KeyId $keyId, string $requestId, int $ttlSeconds): bool
    {
        $this->lastTtl = $ttlSeconds;
        $key = $keyId->value . ':' . $requestId;

        if (isset($this->seen[$key])) {
            return false;
        }

        $this->seen[$key] = $ttlSeconds;

        return true;
    }
}
