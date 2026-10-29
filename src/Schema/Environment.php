<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Schema;

enum Environment: string
{
    case Production = 'production';
    case Staging = 'staging';
    case Dev = 'dev';
    case Other = 'other';
}
