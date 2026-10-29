<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Contracts;

interface Clock
{
    public function now(): int;
}
