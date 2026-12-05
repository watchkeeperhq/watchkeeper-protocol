<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

use watchkeeperhq\protocol\contracts\RequestIdGenerator;

class RandomRequestIdGenerator implements RequestIdGenerator
{
    public function generate(): string
    {
        return random_bytes(self::LENGTH);
    }
}
