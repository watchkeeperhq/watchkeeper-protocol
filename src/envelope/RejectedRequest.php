<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

use RuntimeException;

class RejectedRequest extends RuntimeException
{
    public function __construct(
        public readonly RejectionReason $reason,
    ) {
        parent::__construct($reason->value);
    }
}
