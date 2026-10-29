<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Schema;

enum LicenceStatus: string
{
    case Valid = 'valid';
    case Trial = 'trial';
    case Invalid = 'invalid';
    case Mismatched = 'mismatched';
    case Astray = 'astray';
    case Unknown = 'unknown';
}
