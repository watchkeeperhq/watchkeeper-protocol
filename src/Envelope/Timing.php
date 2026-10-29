<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Envelope;

class Timing
{
    public const SKEW_SECONDS = 300;

    // Strictly above twice the skew, so a request ID cannot expire while its timestamp is still accepted.
    public const REQUEST_ID_TTL_SECONDS = 900;
}
