<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class PluginBuilder
{
    private ?string $packageName = null;
    private ?string $version = null;
    private ?bool $enabled = null;
    private ?LicenceStatus $licenceStatus = null;

    private function __construct(
        private readonly string $handle,
    ) {
    }

    public static function for(string $handle): self
    {
        return new self($handle);
    }

    public function packageName(?string $packageName): static
    {
        $this->packageName = $packageName;

        return $this;
    }

    public function version(?string $version): static
    {
        $this->version = $version;

        return $this;
    }

    public function enabled(?bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function licenceStatus(?LicenceStatus $licenceStatus): static
    {
        $this->licenceStatus = $licenceStatus;

        return $this;
    }

    public function build(): PluginInfo
    {
        return new PluginInfo($this->handle, $this->packageName, $this->version, $this->enabled, $this->licenceStatus);
    }
}
