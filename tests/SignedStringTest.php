<?php

declare(strict_types=1);

use watchkeeperhq\protocol\Envelope\SignedString;

it('builds the signed string byte for byte', function() {
    $string = SignedString::build('post', 'Dashboard.Example:8443', '/api/v1/reports?x=1', 1800000000, 'bm9uY2U', 'body');

    expect($string)->toBe(implode("\n", [
        'watchkeeper-v1-request',
        'POST',
        'dashboard.example:8443',
        '/api/v1/reports',
        '1800000000',
        'bm9uY2U',
        hash('sha256', 'body'),
    ]));
});
