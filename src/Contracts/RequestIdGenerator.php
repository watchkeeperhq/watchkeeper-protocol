<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Contracts;

interface RequestIdGenerator
{
    public const LENGTH = 16;

    /**
     * Returns exactly LENGTH raw random bytes, not encoded.
     */
    public function generate(): string;
}
