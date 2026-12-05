<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use watchkeeperhq\protocol\contracts\SiteKeyLookup;
use watchkeeperhq\protocol\keys\KeyId;
use watchkeeperhq\protocol\keys\SiteKey;

class ArraySiteKeyLookup implements SiteKeyLookup
{
    /** @var array<string, SiteKey> */
    private array $keys = [];

    public function add(KeyId $keyId, SiteKey $siteKey): self
    {
        $this->keys[$keyId->value] = $siteKey;

        return $this;
    }

    public function find(KeyId $keyId): ?SiteKey
    {
        return $this->keys[$keyId->value] ?? null;
    }
}
