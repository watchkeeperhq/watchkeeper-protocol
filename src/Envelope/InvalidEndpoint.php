<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Envelope;

use InvalidArgumentException;

class InvalidEndpoint extends InvalidArgumentException
{
    public static function because(string $rule): self
    {
        return new self("Dashboard base URL is not canonical: {$rule}.");
    }
}
