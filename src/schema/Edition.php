<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

enum Edition: string
{
    case Solo = 'solo';
    case Team = 'team';
    case Pro = 'pro';
    case Enterprise = 'enterprise';
}
