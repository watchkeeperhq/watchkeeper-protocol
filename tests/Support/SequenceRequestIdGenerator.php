<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use watchkeeperhq\protocol\contracts\RequestIdGenerator;

class SequenceRequestIdGenerator implements RequestIdGenerator
{
    /**
     * @param list<string> $requestIds
     */
    public function __construct(
        private array $requestIds,
    ) {
    }

    public function generate(): string
    {
        return (string) array_shift($this->requestIds);
    }
}
