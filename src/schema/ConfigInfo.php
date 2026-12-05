<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class ConfigInfo
{
    /**
     * @internal Build reports with ReportBuilder, PluginBuilder and UpdatePackageBuilder; read reports through the properties.
     */
    public function __construct(
        public readonly ?bool $devMode,
        public readonly ?bool $allowAdminChanges,
        public readonly ?bool $allowUpdates,
        public readonly ?bool $securityKeySet,
        public readonly ?bool $sendPoweredByHeader,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'devMode' => $this->devMode,
            'allowAdminChanges' => $this->allowAdminChanges,
            'allowUpdates' => $this->allowUpdates,
            'securityKeySet' => $this->securityKeySet,
            'sendPoweredByHeader' => $this->sendPoweredByHeader,
        ];
    }
}
