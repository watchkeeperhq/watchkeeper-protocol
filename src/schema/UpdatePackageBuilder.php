<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

class UpdatePackageBuilder
{
    private ?string $packageName = null;
    private ?string $currentVersion = null;
    private ?string $latestVersion = null;
    private ?int $releasesBehind = null;
    private ?bool $critical = null;
    private ?bool $breaking = null;
    private ?bool $abandoned = null;
    private ?string $replacement = null;
    private ?UpdateStatus $status = null;

    private function __construct(
        private readonly PackageType $type,
        private readonly string $handle,
    ) {
    }

    public static function for(PackageType $type, string $handle): self
    {
        return new self($type, $handle);
    }

    public function packageName(?string $packageName): static
    {
        $this->packageName = $packageName;

        return $this;
    }

    public function currentVersion(?string $currentVersion): static
    {
        $this->currentVersion = $currentVersion;

        return $this;
    }

    public function latestVersion(?string $latestVersion): static
    {
        $this->latestVersion = $latestVersion;

        return $this;
    }

    public function releasesBehind(?int $releasesBehind): static
    {
        $this->releasesBehind = $releasesBehind;

        return $this;
    }

    public function critical(?bool $critical): static
    {
        $this->critical = $critical;

        return $this;
    }

    public function breaking(?bool $breaking): static
    {
        $this->breaking = $breaking;

        return $this;
    }

    public function abandoned(?bool $abandoned): static
    {
        $this->abandoned = $abandoned;

        return $this;
    }

    public function replacement(?string $replacement): static
    {
        $this->replacement = $replacement;

        return $this;
    }

    public function status(?UpdateStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function build(): UpdatePackage
    {
        return new UpdatePackage(
            $this->type,
            $this->handle,
            $this->packageName,
            $this->currentVersion,
            $this->latestVersion,
            $this->releasesBehind,
            $this->critical,
            $this->breaking,
            $this->abandoned,
            $this->replacement,
            $this->status,
        );
    }
}
