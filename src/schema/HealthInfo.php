<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class HealthInfo
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     */
    public function __construct(
        public readonly ?int $queueTotalJobs,
        public readonly ?int $queueFailedJobs,
        public readonly ?int $deprecationWarnings,
        public readonly ?bool $pendingProjectConfigChanges,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'queueTotalJobs' => $this->queueTotalJobs,
            'queueFailedJobs' => $this->queueFailedJobs,
            'deprecationWarnings' => $this->deprecationWarnings,
            'pendingProjectConfigChanges' => $this->pendingProjectConfigChanges,
        ];
    }
}
