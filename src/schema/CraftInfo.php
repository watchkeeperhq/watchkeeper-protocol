<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class CraftInfo
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     */
    public function __construct(
        public readonly ?string $version,
        public readonly ?Edition $edition,
        public readonly ?Environment $environment,
        public readonly ?bool $maintenanceMode,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'edition' => $this->edition?->value,
            'environment' => $this->environment?->value,
            'maintenanceMode' => $this->maintenanceMode,
        ];
    }
}
