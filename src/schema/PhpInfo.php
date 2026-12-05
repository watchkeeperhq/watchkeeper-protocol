<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class PhpInfo
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     */
    public function __construct(
        public readonly ?string $version,
        public readonly ?bool $opcacheEnabled,
        public readonly ?string $memoryLimit,
        public readonly ?int $maxExecutionTime,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'opcacheEnabled' => $this->opcacheEnabled,
            'memoryLimit' => $this->memoryLimit,
            'maxExecutionTime' => $this->maxExecutionTime,
        ];
    }
}
