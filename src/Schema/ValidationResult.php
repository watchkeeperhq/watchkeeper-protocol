<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Schema;

class ValidationResult
{
    public function __construct(
        public readonly ValidatedReport $report,
        public readonly int $droppedKeys,
    ) {
    }
}
