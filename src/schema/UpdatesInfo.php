<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class UpdatesInfo
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     * @param list<UpdatePackage> $packages
     */
    public function __construct(
        public readonly ?bool $checkSucceeded,
        public readonly ?int $total,
        public readonly ?bool $criticalAvailable,
        public readonly ?bool $migrationsPending,
        public readonly array $packages,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'checkSucceeded' => $this->checkSucceeded,
            'total' => $this->total,
            'criticalAvailable' => $this->criticalAvailable,
            'migrationsPending' => $this->migrationsPending,
            'packages' => array_map(fn (UpdatePackage $package): array => $package->toArray(), $this->packages),
        ];
    }
}
