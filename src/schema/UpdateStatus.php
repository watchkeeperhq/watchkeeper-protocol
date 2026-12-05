<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

enum UpdateStatus: string
{
    case Eligible = 'eligible';
    case Breakpoint = 'breakpoint';
    case Expired = 'expired';
}
