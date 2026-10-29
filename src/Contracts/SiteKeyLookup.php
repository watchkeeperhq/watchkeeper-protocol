<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Contracts;

use watchkeeperhq\protocol\Keys\KeyId;
use watchkeeperhq\protocol\Keys\SiteKey;

interface SiteKeyLookup
{
    public function find(KeyId $keyId): ?SiteKey;
}
