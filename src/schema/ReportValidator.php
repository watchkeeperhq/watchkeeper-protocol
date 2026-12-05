<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

use DateTimeImmutable;
use Exception;
use JsonException;
use watchkeeperhq\protocol\envelope\RejectedRequest;
use watchkeeperhq\protocol\envelope\RejectionReason;
use watchkeeperhq\protocol\envelope\Timing;
use watchkeeperhq\protocol\ProtocolVersion;

class ReportValidator
{
    /**
     * @throws RejectedRequest
     */
    public function validate(string $body, int $signedTimestamp): ValidationResult
    {
        return $this->read($this->decode($body), $signedTimestamp);
    }

    /**
     * Only for reports this receiver stored after verifying them, never for unverified input. Stored reports are
     * re-validated against the current rules, without the signed-timestamp window, so a report stored under looser
     * rules can be refused after the rules tighten.
     *
     * @param array<array-key, mixed>|string $stored
     * @throws RejectedRequest
     */
    public function rehydrate(array|string $stored): ValidatedReport
    {
        return $this->read(is_string($stored) ? $this->decode($stored) : $stored, null)->report;
    }

    private function read(mixed $decoded, ?int $signedTimestamp): ValidationResult
    {
        $this->assertSupportedVersion(is_array($decoded) ? ($decoded['reportVersion'] ?? null) : null);

        $reader = new FieldReader();
        $root = $reader->object($decoded, [
            'reportVersion', 'generatedAt', 'agentVersion', 'pushInterval',
            'craft', 'php', 'config', 'updates', 'plugins', 'health',
        ]);

        $generatedAt = $reader->string($root['generatedAt'], Patterns::TIMESTAMP);
        $this->assertWithinSkew($this->moment($generatedAt), $signedTimestamp);

        $report = new ValidatedReport(
            generatedAt: $generatedAt,
            agentVersion: $reader->string($root['agentVersion'], Patterns::VERSION),
            pushInterval: $reader->int($root['pushInterval'], Limits::MIN_PUSH_INTERVAL, Limits::MAX_PUSH_INTERVAL),
            craft: $this->craft($reader, $root['craft']),
            php: $this->php($reader, $root['php']),
            config: $this->config($reader, $root['config']),
            updates: $this->updates($reader, $root['updates']),
            plugins: $this->unique(
                array_map(fn (mixed $plugin): PluginInfo => $this->plugin($reader, $plugin), $reader->list($root['plugins'])),
                fn (PluginInfo $plugin): string => $plugin->handle,
            ),
            health: $this->health($reader, $root['health']),
        );

        return new ValidationResult($report, $reader->droppedKeys());
    }

    private function decode(string $body): mixed
    {
        try {
            return json_decode($body, true, Limits::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RejectedRequest(RejectionReason::MalformedReport);
        }
    }

    private function assertSupportedVersion(mixed $version): void
    {
        if (! is_int($version)) {
            throw new RejectedRequest(RejectionReason::MalformedReport);
        }

        if ($version !== ProtocolVersion::REPORT) {
            throw new RejectedRequest(RejectionReason::UnsupportedVersion);
        }
    }

    private function moment(string $generatedAt): DateTimeImmutable
    {
        try {
            $moment = new DateTimeImmutable($generatedAt);
        } catch (Exception) {
            throw new RejectedRequest(RejectionReason::MalformedReport);
        }

        // Since PHP 8.2 this is false unless parsing produced a warning, such as a rolled-over impossible date.
        if (DateTimeImmutable::getLastErrors() !== false) {
            throw new RejectedRequest(RejectionReason::MalformedReport);
        }

        return $moment;
    }

    private function assertWithinSkew(DateTimeImmutable $moment, ?int $signedTimestamp): void
    {
        if ($signedTimestamp !== null && abs($moment->getTimestamp() - $signedTimestamp) > Timing::SKEW_SECONDS) {
            throw new RejectedRequest(RejectionReason::MalformedReport);
        }
    }

    private function craft(FieldReader $reader, mixed $value): CraftInfo
    {
        $craft = $reader->object($value, ['version', 'edition', 'environment', 'maintenanceMode']);

        return new CraftInfo(
            version: $this->version($reader, $craft['version']),
            edition: $reader->nullable($craft['edition'], fn (mixed $v): Edition => $reader->enum($v, Edition::class)),
            environment: $reader->nullable($craft['environment'], fn (mixed $v): Environment => $reader->enum($v, Environment::class)),
            maintenanceMode: $reader->nullable($craft['maintenanceMode'], $reader->bool(...)),
        );
    }

    private function php(FieldReader $reader, mixed $value): PhpInfo
    {
        $php = $reader->object($value, ['version', 'opcacheEnabled', 'memoryLimit', 'maxExecutionTime']);

        return new PhpInfo(
            version: $this->version($reader, $php['version']),
            opcacheEnabled: $reader->nullable($php['opcacheEnabled'], $reader->bool(...)),
            memoryLimit: $reader->nullable($php['memoryLimit'], fn (mixed $v): string => $reader->string($v, Patterns::MEMORY_LIMIT)),
            maxExecutionTime: $reader->nullable($php['maxExecutionTime'], $reader->int(...)),
        );
    }

    private function config(FieldReader $reader, mixed $value): ConfigInfo
    {
        $config = $reader->object($value, ['devMode', 'allowAdminChanges', 'allowUpdates', 'securityKeySet', 'sendPoweredByHeader']);

        return new ConfigInfo(
            devMode: $reader->nullable($config['devMode'], $reader->bool(...)),
            allowAdminChanges: $reader->nullable($config['allowAdminChanges'], $reader->bool(...)),
            allowUpdates: $reader->nullable($config['allowUpdates'], $reader->bool(...)),
            securityKeySet: $reader->nullable($config['securityKeySet'], $reader->bool(...)),
            sendPoweredByHeader: $reader->nullable($config['sendPoweredByHeader'], $reader->bool(...)),
        );
    }

    private function updates(FieldReader $reader, mixed $value): UpdatesInfo
    {
        $updates = $reader->object($value, ['checkSucceeded', 'total', 'criticalAvailable', 'migrationsPending', 'packages']);

        return new UpdatesInfo(
            checkSucceeded: $reader->nullable($updates['checkSucceeded'], $reader->bool(...)),
            total: $reader->nullable($updates['total'], $reader->int(...)),
            criticalAvailable: $reader->nullable($updates['criticalAvailable'], $reader->bool(...)),
            migrationsPending: $reader->nullable($updates['migrationsPending'], $reader->bool(...)),
            packages: $this->unique(
                array_map(fn (mixed $package): UpdatePackage => $this->package($reader, $package), $reader->list($updates['packages'])),
                fn (UpdatePackage $package): string => "{$package->type->value}:{$package->handle}",
            ),
        );
    }

    private function package(FieldReader $reader, mixed $value): UpdatePackage
    {
        $package = $reader->object($value, [
            'type', 'handle', 'packageName', 'currentVersion', 'latestVersion',
            'releasesBehind', 'critical', 'breaking', 'abandoned', 'replacement', 'status',
        ]);

        return new UpdatePackage(
            type: $reader->enum($package['type'], PackageType::class),
            handle: $reader->string($package['handle'], Patterns::HANDLE),
            packageName: $reader->nullable($package['packageName'], fn (mixed $v): string => $reader->string($v, Patterns::PACKAGE_NAME)),
            currentVersion: $this->version($reader, $package['currentVersion']),
            latestVersion: $this->version($reader, $package['latestVersion']),
            releasesBehind: $reader->nullable($package['releasesBehind'], $reader->int(...)),
            critical: $reader->nullable($package['critical'], $reader->bool(...)),
            breaking: $reader->nullable($package['breaking'], $reader->bool(...)),
            abandoned: $reader->nullable($package['abandoned'], $reader->bool(...)),
            replacement: $reader->nullable($package['replacement'], fn (mixed $v): string => $reader->string($v, Patterns::REPLACEMENT)),
            status: $reader->nullable($package['status'], fn (mixed $v): UpdateStatus => $reader->enum($v, UpdateStatus::class)),
        );
    }

    private function plugin(FieldReader $reader, mixed $value): PluginInfo
    {
        $plugin = $reader->object($value, ['handle', 'packageName', 'version', 'enabled', 'licenceStatus']);

        return new PluginInfo(
            handle: $reader->string($plugin['handle'], Patterns::HANDLE),
            packageName: $reader->nullable($plugin['packageName'], fn (mixed $v): string => $reader->string($v, Patterns::PACKAGE_NAME)),
            version: $this->version($reader, $plugin['version']),
            enabled: $reader->nullable($plugin['enabled'], $reader->bool(...)),
            licenceStatus: $reader->nullable($plugin['licenceStatus'], fn (mixed $v): LicenceStatus => $reader->enum($v, LicenceStatus::class)),
        );
    }

    private function health(FieldReader $reader, mixed $value): HealthInfo
    {
        $health = $reader->object($value, ['queueTotalJobs', 'queueFailedJobs', 'deprecationWarnings', 'pendingProjectConfigChanges']);

        return new HealthInfo(
            queueTotalJobs: $reader->nullable($health['queueTotalJobs'], $reader->int(...)),
            queueFailedJobs: $reader->nullable($health['queueFailedJobs'], $reader->int(...)),
            deprecationWarnings: $reader->nullable($health['deprecationWarnings'], $reader->int(...)),
            pendingProjectConfigChanges: $reader->nullable($health['pendingProjectConfigChanges'], $reader->bool(...)),
        );
    }

    /**
     * @template T
     *
     * @param list<T> $items
     * @param callable(T): string $identity
     * @return list<T>
     */
    private function unique(array $items, callable $identity): array
    {
        $identities = array_map($identity, $items);

        return count(array_unique($identities)) === count($identities)
            ? $items
            : throw new RejectedRequest(RejectionReason::MalformedReport);
    }

    private function version(FieldReader $reader, mixed $value): ?string
    {
        return $reader->nullable($value, fn (mixed $v): string => $reader->string($v, Patterns::VERSION));
    }
}
