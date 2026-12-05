<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

enum PackageType: string
{
    case Cms = 'cms';
    case Plugin = 'plugin';
}
