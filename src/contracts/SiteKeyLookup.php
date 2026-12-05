<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\contracts;

use watchkeeperhq\protocol\keys\KeyId;
use watchkeeperhq\protocol\keys\SiteKey;

interface SiteKeyLookup
{
    public function find(KeyId $keyId): ?SiteKey;
}
