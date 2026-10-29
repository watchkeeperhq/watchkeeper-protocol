<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use watchkeeperhq\protocol\Contracts\SiteKeyLookup;
use watchkeeperhq\protocol\Keys\KeyId;
use watchkeeperhq\protocol\Keys\SiteKey;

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
