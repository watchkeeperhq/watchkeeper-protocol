<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class Patterns
{
    public const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,9})?(Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D';

    public const VERSION = '/^[0-9A-Za-z][0-9A-Za-z.+~_-]{0,63}$/D';

    public const HANDLE = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D';

    public const PACKAGE_NAME = '/^[a-z0-9][a-z0-9._-]*\/[a-z0-9][a-z0-9._-]*$/D';

    public const REPLACEMENT = '/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/D';

    public const MEMORY_LIMIT = '/^(-1|[0-9]{1,18}[KkMmGg]?)$/D';

    public static function matches(string $value, string $pattern): bool
    {
        return strlen($value) <= Limits::MAX_STRING_LENGTH && preg_match($pattern, $value) === 1;
    }
}
