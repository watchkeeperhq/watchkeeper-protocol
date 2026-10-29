<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Schema;

enum PackageType: string
{
    case Cms = 'cms';
    case Plugin = 'plugin';
}
