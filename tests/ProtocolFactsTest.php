<?php

declare(strict_types=1);

use watchkeeperhq\protocol\Envelope\RejectedRequest;
use watchkeeperhq\protocol\Envelope\RejectionReason;
use watchkeeperhq\protocol\Envelope\Timing;
use watchkeeperhq\protocol\Envelope\Transport;
use watchkeeperhq\protocol\Schema\Limits;
use watchkeeperhq\protocol\Schema\Patterns;

it('publishes the transport facts', function() {
    expect([
        Transport::METHOD,
        Transport::ENDPOINT_PATH,
        Transport::MAX_BODY_BYTES,
        Transport::ACCEPTED_STATUS,
        Transport::CONTENT_TYPE,
    ])->toBe(['POST', '/api/v1/reports', 262144, 202, 'application/json']);
});

it('keeps request IDs for strictly longer than twice the skew window', function() {
    expect(Timing::SKEW_SECONDS)->toBe(300)
        ->and(Timing::REQUEST_ID_TTL_SECONDS)->toBe(900)
        ->and(Timing::REQUEST_ID_TTL_SECONDS)->toBeGreaterThan(2 * Timing::SKEW_SECONDS)
    ;
});

it('publishes the schema limits', function() {
    expect([
        Limits::MAX_STRING_LENGTH,
        Limits::MAX_LIST_COUNT,
        Limits::MAX_COUNT,
        Limits::MAX_DEPTH,
        Limits::MIN_PUSH_INTERVAL,
        Limits::MAX_PUSH_INTERVAL,
    ])->toBe([255, 500, 2147483647, 8, 900, 86400]);
});

it('matches a pattern only within the string length limit', function(string $value, bool $matches) {
    expect(Patterns::matches($value, Patterns::PACKAGE_NAME))->toBe($matches);
})->with([
    '255 characters' => ['a/' . str_repeat('b', 253), true],
    '256 characters' => ['a/' . str_repeat('b', 254), false],
    'wrong shape' => ['noslash', false],
]);

it('publishes patterns that accept real Craft values and refuse markup', function(string $pattern, string $good, string $bad) {
    expect(Patterns::matches($good, $pattern))->toBeTrue()
        ->and(Patterns::matches($bad, $pattern))->toBeFalse()
    ;
})->with([
    'version' => [Patterns::VERSION, '8.2.7-1~deb12u1', '5.0 <b>'],
    'handle' => [Patterns::HANDLE, 'seo-matic_2', '2seo'],
    'package name' => [Patterns::PACKAGE_NAME, 'nystudio107/craft-seomatic', 'Nystudio107/Seomatic'],
    'replacement' => [Patterns::REPLACEMENT, 'vendor/package', 'has space'],
    'memory limit' => [Patterns::MEMORY_LIMIT, '512M', '512MB'],
    'timestamp' => [Patterns::TIMESTAMP, '2026-10-29T09:00:00.5+01:00', '2026-10-29 09:00:00'],
]);

it('carries the reason code as the exception message', function(RejectionReason $reason) {
    $rejected = new RejectedRequest($reason);

    expect($rejected->getMessage())->toBe($reason->value)
        ->and($rejected->reason)->toBe($reason)
    ;
})->with(fn (): array => array_map(fn (RejectionReason $reason): array => [$reason], RejectionReason::cases()));
