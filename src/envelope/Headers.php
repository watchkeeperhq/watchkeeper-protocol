<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

class Headers
{
    public const VERSION = 'Watchkeeper-Version';

    public const KEY_ID = 'Watchkeeper-Key-Id';

    public const TIMESTAMP = 'Watchkeeper-Timestamp';

    public const REQUEST_ID = 'Watchkeeper-Request-Id';

    public const SIGNATURE = 'Watchkeeper-Signature';
}
