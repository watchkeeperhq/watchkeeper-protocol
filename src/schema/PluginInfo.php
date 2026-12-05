<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class PluginInfo
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     */
    public function __construct(
        public readonly string $handle,
        public readonly ?string $packageName,
        public readonly ?string $version,
        public readonly ?bool $enabled,
        public readonly ?LicenceStatus $licenceStatus,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'handle' => $this->handle,
            'packageName' => $this->packageName,
            'version' => $this->version,
            'enabled' => $this->enabled,
            'licenceStatus' => $this->licenceStatus?->value,
        ];
    }
}
