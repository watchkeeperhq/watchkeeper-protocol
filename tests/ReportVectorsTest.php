<?php

declare(strict_types=1);

use watchkeeperhq\protocol\envelope\RejectedRequest;
use watchkeeperhq\protocol\schema\ReportValidator;

/**
 * @return array{signedTimestamp: int, valid: list<array{name: string, body: string, droppedKeys: int}>, invalid: list<array{name: string, body: string, reason: string}>}
 */
function reportVectors(): array
{
    /** @var array{signedTimestamp: int, valid: list<array{name: string, body: string, droppedKeys: int}>, invalid: list<array{name: string, body: string, reason: string}>} */
    return json_decode((string) file_get_contents(__DIR__ . '/../vectors/report.json'), true, 512, JSON_THROW_ON_ERROR);
}

it('accepts every valid report vector and counts its dropped keys', function(string $body, int $droppedKeys) {
    expect((new ReportValidator())->validate($body, reportVectors()['signedTimestamp'])->droppedKeys)->toBe($droppedKeys);
})->with(fn (): array => array_combine(
    array_column(reportVectors()['valid'], 'name'),
    array_map(fn (array $case): array => [$case['body'], $case['droppedKeys']], reportVectors()['valid']),
));

it('refuses every invalid report vector with its reason', function(string $body, string $reason) {
    try {
        (new ReportValidator())->validate($body, reportVectors()['signedTimestamp']);
        $refused = null;
    } catch (RejectedRequest $rejected) {
        $refused = $rejected->reason->value;
    }

    expect($refused)->toBe($reason);
})->with(fn (): array => array_combine(
    array_column(reportVectors()['invalid'], 'name'),
    array_map(fn (array $case): array => [$case['body'], $case['reason']], reportVectors()['invalid']),
));

it('keeps the last value of a repeated key, as the vectors document', function() {
    $vector = array_values(array_filter(reportVectors()['valid'], fn (array $case): bool => $case['name'] === 'repeated key keeps the last value'))[0];

    expect((new ReportValidator())->validate($vector['body'], reportVectors()['signedTimestamp'])->report->agentVersion)->toBe('1.0.0');
});
