<?php

declare(strict_types=1);

use watchkeeperhq\protocol\schema\ReportValidator;
use watchkeeperhq\protocol\tests\Support\Reports;

const NEVER_SENT_KEYS = [
    'notes', 'releaseNotes', 'path', 'filePath', 'file', 'env', 'environmentVariables', 'securityKey',
    'licenceKey', 'licenseKey', 'jobName', 'jobs', 'jobPayload', 'users', 'emails', 'username', 'ip',
    'hostname', 'dsn', 'password', 'logs', 'projectConfig', 'tables', 'url',
];

/**
 * @return list<string>
 */
function allKeys(mixed $value): array
{
    if (! is_array($value)) {
        return [];
    }

    $keys = [];

    foreach ($value as $key => $child) {
        $keys[] = (string) $key;
        $keys = [...$keys, ...allKeys($child)];
    }

    return $keys;
}

it('ships five Craft 5 fixtures', function() {
    expect(Reports::fixtureNames())->toHaveCount(5);
});

it('validates every shipped fixture with nothing dropped', function(string $name) {
    $result = (new ReportValidator())->validate(Reports::fixture($name), Reports::SIGNED_AT);

    expect($result->droppedKeys)->toBe(0)
        ->and($result->report->toArray())->toBe(Reports::decoded($name))
    ;
})->with(fn (): array => Reports::fixtureNames());

it('contains no never-sent key in any fixture', function(string $name) {
    expect(array_intersect(allKeys(Reports::decoded($name)), NEVER_SENT_KEYS))->toBe([]);
})->with(fn (): array => Reports::fixtureNames());

it('covers the update status values and a null-probe report', function() {
    $statuses = array_merge(...array_map(
        fn (string $name): array => array_column((array) Reports::get($name, 'updates.packages'), 'status'),
        Reports::fixtureNames(),
    ));

    expect($statuses)->toContain('eligible', 'breakpoint')
        ->and(Reports::get('update-check-failed', 'php.version'))->toBeNull()
    ;
});
