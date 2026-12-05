<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class UpdatePackage
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     */
    public function __construct(
        public readonly PackageType $type,
        public readonly string $handle,
        public readonly ?string $packageName,
        public readonly ?string $currentVersion,
        public readonly ?string $latestVersion,
        public readonly ?int $releasesBehind,
        public readonly ?bool $critical,
        public readonly ?bool $breaking,
        public readonly ?bool $abandoned,
        public readonly ?string $replacement,
        public readonly ?UpdateStatus $status,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'handle' => $this->handle,
            'packageName' => $this->packageName,
            'currentVersion' => $this->currentVersion,
            'latestVersion' => $this->latestVersion,
            'releasesBehind' => $this->releasesBehind,
            'critical' => $this->critical,
            'breaking' => $this->breaking,
            'abandoned' => $this->abandoned,
            'replacement' => $this->replacement,
            'status' => $this->status?->value,
        ];
    }
}
