<?php

declare(strict_types=1);

use watchkeeperhq\protocol\Envelope\RejectedRequest;
use watchkeeperhq\protocol\Envelope\RejectionReason;
use watchkeeperhq\protocol\Schema\Edition;
use watchkeeperhq\protocol\Schema\ReportValidator;
use watchkeeperhq\protocol\Schema\UpdateStatus;
use watchkeeperhq\protocol\tests\Support\Reports;
use watchkeeperhq\protocol\tests\Support\Rig;

function reasonFor(string $body, int $signedAt = Reports::SIGNED_AT): ?RejectionReason
{
    try {
        (new ReportValidator())->validate($body, $signedAt);
    } catch (RejectedRequest $e) {
        return $e->reason;
    }

    return null;
}

function healthyWith(string $path, mixed $value): string
{
    return Reports::json(Reports::set(Reports::decoded(), $path, $value));
}

it('returns a typed report for a valid fixture', function() {
    $result = (new ReportValidator())->validate(Reports::fixture('critical-plugin-release'), Reports::SIGNED_AT);

    expect($result->droppedKeys)->toBe(0)
        ->and($result->report->craft->edition)->toBe(Edition::Pro)
        ->and($result->report->updates->packages[1]->status)->toBe(UpdateStatus::Breakpoint)
        ->and($result->report->plugins[0]->handle)->toBe('seomatic')
        ->and($result->report->pushInterval)->toBe(3600)
    ;
});

it('drops and counts unknown keys at every depth without exposing them', function() {
    $report = Reports::decoded('critical-plugin-release');
    $report = Reports::set($report, 'notes', 'secret');
    $report = Reports::set($report, 'craft.filePath', '/var/www');
    $report = Reports::set($report, 'updates.packages.0.notes', 'changelog');
    $report = Reports::set($report, 'updates.packages.1.jobName', 'x');
    $report = Reports::set($report, 'plugins.0.licenceKey', 'abc');
    $report = Reports::set($report, 'health.env', ['A' => 'b']);

    $result = (new ReportValidator())->validate(Reports::json($report), Reports::SIGNED_AT);

    expect($result->droppedKeys)->toBe(6)
        ->and(json_encode($result->report->toArray()))->not->toContain('secret', '/var/www', 'changelog', 'abc')
        ->and(property_exists($result->report, 'notes'))->toBeFalse()
    ;
});

it('never reads dropped data back from the result', function() {
    $report = Reports::set(Reports::decoded('critical-plugin-release'), 'notes', 'NEVER-SENT-MARKER');
    $report = Reports::set($report, 'updates.packages.0.notes', 'NEVER-SENT-MARKER');

    $result = (new ReportValidator())->validate(Reports::json($report), Reports::SIGNED_AT);

    expect(serialize($result))->not->toContain('NEVER-SENT-MARKER')
        ->and($result->droppedKeys)->toBe(2)
    ;
});

it('rejects a known field that breaks its type, enum, pattern or bound', function(string $path, mixed $value) {
    expect(reasonFor(healthyWith($path, $value)))->toBe(RejectionReason::MalformedReport);
})->with([
    'wrong type' => ['agentVersion', 5],
    'null agent version' => ['agentVersion', null],
    'string bool' => ['config.devMode', 'false'],
    'bad environment' => ['craft.environment', 'prod'],
    'bad edition' => ['craft.edition', 'free'],
    'bad enum type' => ['craft.edition', ['pro']],
    'int enum' => ['craft.edition', 5],
    'float enum' => ['craft.edition', 1.5],
    'bool enum' => ['craft.edition', true],
    'bad licence status' => ['plugins.0.licenceStatus', 'ok'],
    'bad handle' => ['plugins.0.handle', '1 bad/handle'],
    'null handle' => ['plugins.0.handle', null],
    'bad package name' => ['plugins.0.packageName', 'noslash'],
    'bad version' => ['craft.version', '5.0 <script>'],
    'bad memory limit' => ['php.memoryLimit', 'lots'],
    'overlong string' => ['php.memoryLimit', str_repeat('1', 256)],
    'negative count' => ['health.queueFailedJobs', -1],
    'float count' => ['health.queueFailedJobs', 1.5],
    'oversize count' => ['health.queueFailedJobs', 2147483648],
    'push interval too low' => ['pushInterval', 899],
    'push interval too high' => ['pushInterval', 86401],
    'oversize plugin list' => ['plugins', array_fill(0, 501, ['handle' => 'a'])],
    'plugins as object' => ['plugins', ['a' => []]],
    'section as list' => ['php', [1, 2]],
    'section null' => ['health', null],
    'reportVersion not int' => ['reportVersion', '1'],
    'generatedAt not a timestamp' => ['generatedAt', 'yesterday'],
    'generatedAt impossible date' => ['generatedAt', '2026-02-30T09:00:00Z'],
    'generatedAt invalid month' => ['generatedAt', '2026-13-01T09:00:00Z'],
]);

it('rejects bad package fields', function(string $field, mixed $value) {
    $body = Reports::json(Reports::set(Reports::decoded('critical-plugin-release'), "updates.packages.1.{$field}", $value));

    expect(reasonFor($body))->toBe(RejectionReason::MalformedReport);
})->with([
    'bad status' => ['status', 'pending'],
    'bad type' => ['type', 'theme'],
    'null type' => ['type', null],
    'bad replacement' => ['replacement', 'has space'],
    'bad count' => ['releasesBehind', -2],
]);

it('rejects an oversize package list', function() {
    $package = Reports::get('critical-plugin-release', 'updates.packages.0');
    $body = Reports::json(Reports::set(Reports::decoded(), 'updates.packages', array_fill(0, 501, $package)));

    expect(reasonFor($body))->toBe(RejectionReason::MalformedReport);
});

it('accepts lists and strings at their bounds', function() {
    $package = Reports::section('critical-plugin-release', 'updates.packages.0');
    $packages = array_map(fn (int $i): array => [...$package, 'handle' => "plugin{$i}"], range(1, 500));
    $report = Reports::set(Reports::decoded(), 'updates.packages', $packages);
    $report = Reports::set($report, 'pushInterval', 86400);

    expect(reasonFor(Reports::json($report)))->toBeNull()
        ->and(reasonFor(healthyWith('pushInterval', 900)))->toBeNull()
    ;
});

it('rejects an unknown report version as unsupported, even when the rest differs', function(int $version) {
    $body = Reports::json(['reportVersion' => $version, 'anything' => 'else']);

    expect(reasonFor($body))->toBe(RejectionReason::UnsupportedVersion);
})->with(['two' => [2], 'zero' => [0], 'negative' => [-1], 'large' => [100]]);

it('rejects a reportVersion written as a float', function() {
    $body = str_replace('"reportVersion": 1,', '"reportVersion": 1.0,', Reports::fixture('healthy'));

    expect(reasonFor($body))->toBe(RejectionReason::MalformedReport);
});

it('rejects a missing reportVersion as malformed', function() {
    expect(reasonFor('{"craft":{}}'))->toBe(RejectionReason::MalformedReport);
});

it('accepts generatedAt exactly 300 seconds from the signed timestamp and rejects 301', function(int $offset, bool $accepted) {
    $generated = (new DateTimeImmutable(Reports::string('healthy', 'generatedAt')))->getTimestamp();

    expect(reasonFor(Reports::fixture('healthy'), $generated + $offset))->toBe($accepted ? null : RejectionReason::MalformedReport);
})->with([
    'ahead 300' => [300, true],
    'ahead 301' => [301, false],
    'behind 300' => [-300, true],
    'behind 301' => [-301, false],
    'exact' => [0, true],
]);

it('honours time zone offsets and fractional seconds in generatedAt', function() {
    expect(reasonFor(healthyWith('generatedAt', '2026-10-29T10:00:00.250+01:00')))->toBeNull();
});

it('preserves null probes and accepts an empty package list', function() {
    $result = (new ReportValidator())->validate(Reports::fixture('update-check-failed'), Reports::SIGNED_AT);

    expect($result->report->php->version)->toBeNull()
        ->and($result->report->config->devMode)->toBeNull()
        ->and($result->report->updates->total)->toBeNull()
        ->and($result->report->updates->packages)->toBe([])
        ->and($result->report->health->queueTotalJobs)->toBeNull()
        ->and($result->report->plugins[0]->licenceStatus)->toBeNull()
    ;
});

it('rejects a missing required section or key', function(string $path) {
    $body = Reports::json(Reports::without(Reports::decoded(), $path));

    expect(reasonFor($body))->toBe(RejectionReason::MalformedReport);
})->with(['health', 'plugins', 'php.memoryLimit', 'plugins.0.enabled', 'pushInterval', 'generatedAt']);

it('rejects bodies that are not a report', function(string $body) {
    expect(reasonFor($body))->toBe(RejectionReason::MalformedReport);
})->with([
    'empty' => [''],
    'invalid json' => ['{"reportVersion":'],
    'invalid utf-8' => ["{\"reportVersion\":1,\"agentVersion\":\"\xB1\"}"],
    'scalar' => ['5'],
    'string' => ['"report"'],
    'null' => ['null'],
    'list' => ['[1,2]'],
    'empty list' => ['[]'],
    'too deep' => [str_repeat('[', 9) . str_repeat(']', 9)],
    'deep report' => ['{"reportVersion":1,"x":' . str_repeat('[', 8) . str_repeat(']', 8) . '}'],
]);

it('accepts a report nested exactly to the depth limit and rejects one level deeper', function(int $levels, ?RejectionReason $reason) {
    $body = substr(Reports::fixture('healthy'), 0, -2) . ',"x":' . str_repeat('[', $levels) . '0' . str_repeat(']', $levels) . '}';

    expect(reasonFor($body))->toBe($reason);
})->with([
    'at limit' => [6, null],
    'one deeper' => [7, RejectionReason::MalformedReport],
]);

it('accepts a distro PHP version', function() {
    expect(reasonFor(healthyWith('php.version', '8.2.7-1~deb12u1')))->toBeNull();
});

it('rejects duplicate plugin handles and duplicate update packages', function() {
    $plugin = Reports::get('healthy', 'plugins.0');
    $package = Reports::get('critical-plugin-release', 'updates.packages.0');

    expect(reasonFor(healthyWith('plugins', [$plugin, $plugin])))->toBe(RejectionReason::MalformedReport)
        ->and(reasonFor(healthyWith('updates.packages', [$package, $package])))->toBe(RejectionReason::MalformedReport)
    ;
});

it('allows the same handle for different package types', function() {
    $package = Reports::get('critical-plugin-release', 'updates.packages.0');
    $cms = Reports::section('critical-craft-release', 'updates.packages.0');

    expect(reasonFor(healthyWith('updates.packages', [$package, [...$cms, 'handle' => Reports::string('critical-plugin-release', 'updates.packages.0.handle')]])))->toBeNull();
});

it('accepts a plugin without a package name', function() {
    $body = healthyWith('plugins.0.packageName', null);

    expect((new ReportValidator())->validate($body, Reports::SIGNED_AT)->report->plugins[0]->packageName)->toBeNull();
});

it('caps package name and replacement at 255 characters', function(string $path, string $value, bool $accepted) {
    $body = Reports::json(Reports::set(Reports::decoded('critical-plugin-release'), $path, $value));

    expect(reasonFor($body))->toBe($accepted ? null : RejectionReason::MalformedReport);
})->with([
    'package name 255' => ['plugins.0.packageName', 'a/' . str_repeat('b', 253), true],
    'package name 256' => ['plugins.0.packageName', 'a/' . str_repeat('b', 254), false],
    'replacement 255' => ['updates.packages.0.replacement', 'a/' . str_repeat('b', 253), true],
    'replacement 256' => ['updates.packages.0.replacement', 'a/' . str_repeat('b', 254), false],
]);

it('rejects an impossible calendar date that is within the skew window', function() {
    $signedAt = (new DateTimeImmutable('2026-03-02T09:00:00Z'))->getTimestamp();

    expect(reasonFor(healthyWith('generatedAt', '2026-02-30T09:00:00Z'), $signedAt))->toBe(RejectionReason::MalformedReport);
});

it('rehydrates a stored report from its array or JSON without the signed-timestamp check', function(string $name) {
    $stored = (new ReportValidator())->validate(Reports::fixture($name), Reports::SIGNED_AT)->report->toArray();
    $validator = new ReportValidator();

    expect($validator->rehydrate($stored)->toArray())->toBe($stored)
        ->and($validator->rehydrate(Reports::json($stored))->toArray())->toBe($stored)
    ;
})->with(fn (): array => Reports::fixtureNames());

it('rehydrates a report generated long ago', function() {
    $report = (new ReportValidator())->rehydrate(healthyWith('generatedAt', '2001-01-01T00:00:00Z'));

    expect($report->generatedAt)->toBe('2001-01-01T00:00:00Z');
});

it('drops unknown keys when rehydrating', function() {
    $report = (new ReportValidator())->rehydrate(Reports::set(Reports::decoded(), 'notes', 'NEVER-SENT-MARKER'));

    expect(json_encode($report->toArray()))->not->toContain('NEVER-SENT-MARKER');
});

it('applies the same field validation when rehydrating', function(string $path, mixed $value, RejectionReason $reason) {
    $stored = Reports::set(Reports::decoded(), $path, $value);

    expect(Rig::rejectionOf(fn () => (new ReportValidator())->rehydrate($stored)))->toBe($reason);
})->with([
    'bad field' => ['craft.edition', 'free', RejectionReason::MalformedReport],
    'impossible date' => ['generatedAt', '2026-02-30T09:00:00Z', RejectionReason::MalformedReport],
    'unparseable date' => ['generatedAt', '2026-10-29T99:00:00Z', RejectionReason::MalformedReport],
    'push interval too low' => ['pushInterval', 899, RejectionReason::MalformedReport],
    'other version' => ['reportVersion', 2, RejectionReason::UnsupportedVersion],
]);

it('rejects stored data that is not a report', function(array|string $stored) {
    expect(Rig::rejectionOf(fn () => (new ReportValidator())->rehydrate($stored)))->toBe(RejectionReason::MalformedReport);
})->with([
    'list' => [[[1]]],
    'invalid JSON' => ['{'],
]);

it('keeps a null package status when stored', function() {
    $body = Reports::json(Reports::set(Reports::decoded('critical-plugin-release'), 'updates.packages.0.status', null));
    $package = (new ReportValidator())->validate($body, Reports::SIGNED_AT)->report->updates->packages[0];

    expect($package->toArray()['status'])->toBeNull();
});
