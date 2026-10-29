<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Envelope;

use watchkeeperhq\protocol\Contracts\RequestIdGenerator;

class RandomRequestIdGenerator implements RequestIdGenerator
{
    public function generate(): string
    {
        return random_bytes(self::LENGTH);
    }
}
