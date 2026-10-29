<?php

declare(strict_types=1);

use watchkeeperhq\protocol\ProtocolVersion;

it('announces envelope version 1 and report version 1', function() {
    expect(ProtocolVersion::ENVELOPE)->toBe(1)
        ->and(ProtocolVersion::REPORT)->toBe(1)
    ;
});
