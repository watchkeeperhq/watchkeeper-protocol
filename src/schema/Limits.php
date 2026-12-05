<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class Limits
{
    public const MAX_STRING_LENGTH = 255;

    public const MAX_LIST_COUNT = 500;

    public const MAX_COUNT = 2147483647;

    public const MAX_DEPTH = 8;

    // The agent's cron runs every 15 minutes, so a shorter interval would be reported as missed pushes.
    public const MIN_PUSH_INTERVAL = 900;

    public const MAX_PUSH_INTERVAL = 86400;
}
