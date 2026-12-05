<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

// The way to construct a report. Each field has its own setter and starts unset (null), so a new report field arrives
// as a new method and no caller depends on parameter order. Validate the result with ReportValidator before sending.
class ReportBuilder
{
    private ?string $craftVersion = null;
    private ?Edition $craftEdition = null;
    private ?Environment $craftEnvironment = null;
    private ?bool $craftMaintenanceMode = null;
    private ?string $phpVersion = null;
    private ?bool $phpOpcacheEnabled = null;
    private ?string $phpMemoryLimit = null;
    private ?int $phpMaxExecutionTime = null;
    private ?bool $devMode = null;
    private ?bool $allowAdminChanges = null;
    private ?bool $allowUpdates = null;
    private ?bool $securityKeySet = null;
    private ?bool $sendPoweredByHeader = null;
    private ?bool $updateCheckSucceeded = null;
    private ?int $updatesTotal = null;
    private ?bool $criticalUpdateAvailable = null;
    private ?bool $migrationsPending = null;
    private ?int $queueTotalJobs = null;
    private ?int $queueFailedJobs = null;
    private ?int $deprecationWarnings = null;
    private ?bool $pendingProjectConfigChanges = null;

    /** @var list<UpdatePackage> */
    private array $updatePackages = [];

    /** @var list<PluginInfo> */
    private array $plugins = [];

    public function __construct(
        private readonly string $generatedAt,
        private readonly string $agentVersion,
        private readonly int $pushInterval,
    ) {
    }

    public function craftVersion(?string $craftVersion): static
    {
        $this->craftVersion = $craftVersion;

        return $this;
    }

    public function craftEdition(?Edition $craftEdition): static
    {
        $this->craftEdition = $craftEdition;

        return $this;
    }

    public function craftEnvironment(?Environment $craftEnvironment): static
    {
        $this->craftEnvironment = $craftEnvironment;

        return $this;
    }

    public function craftMaintenanceMode(?bool $craftMaintenanceMode): static
    {
        $this->craftMaintenanceMode = $craftMaintenanceMode;

        return $this;
    }

    public function phpVersion(?string $phpVersion): static
    {
        $this->phpVersion = $phpVersion;

        return $this;
    }

    public function phpOpcacheEnabled(?bool $phpOpcacheEnabled): static
    {
        $this->phpOpcacheEnabled = $phpOpcacheEnabled;

        return $this;
    }

    public function phpMemoryLimit(?string $phpMemoryLimit): static
    {
        $this->phpMemoryLimit = $phpMemoryLimit;

        return $this;
    }

    public function phpMaxExecutionTime(?int $phpMaxExecutionTime): static
    {
        $this->phpMaxExecutionTime = $phpMaxExecutionTime;

        return $this;
    }

    public function devMode(?bool $devMode): static
    {
        $this->devMode = $devMode;

        return $this;
    }

    public function allowAdminChanges(?bool $allowAdminChanges): static
    {
        $this->allowAdminChanges = $allowAdminChanges;

        return $this;
    }

    public function allowUpdates(?bool $allowUpdates): static
    {
        $this->allowUpdates = $allowUpdates;

        return $this;
    }

    public function securityKeySet(?bool $securityKeySet): static
    {
        $this->securityKeySet = $securityKeySet;

        return $this;
    }

    public function sendPoweredByHeader(?bool $sendPoweredByHeader): static
    {
        $this->sendPoweredByHeader = $sendPoweredByHeader;

        return $this;
    }

    public function updateCheckSucceeded(?bool $updateCheckSucceeded): static
    {
        $this->updateCheckSucceeded = $updateCheckSucceeded;

        return $this;
    }

    public function updatesTotal(?int $updatesTotal): static
    {
        $this->updatesTotal = $updatesTotal;

        return $this;
    }

    public function criticalUpdateAvailable(?bool $criticalUpdateAvailable): static
    {
        $this->criticalUpdateAvailable = $criticalUpdateAvailable;

        return $this;
    }

    public function migrationsPending(?bool $migrationsPending): static
    {
        $this->migrationsPending = $migrationsPending;

        return $this;
    }

    public function queueTotalJobs(?int $queueTotalJobs): static
    {
        $this->queueTotalJobs = $queueTotalJobs;

        return $this;
    }

    public function queueFailedJobs(?int $queueFailedJobs): static
    {
        $this->queueFailedJobs = $queueFailedJobs;

        return $this;
    }

    public function deprecationWarnings(?int $deprecationWarnings): static
    {
        $this->deprecationWarnings = $deprecationWarnings;

        return $this;
    }

    public function pendingProjectConfigChanges(?bool $pendingProjectConfigChanges): static
    {
        $this->pendingProjectConfigChanges = $pendingProjectConfigChanges;

        return $this;
    }

    /**
     * @param list<UpdatePackage> $updatePackages
     */
    public function updatePackages(array $updatePackages): static
    {
        $this->updatePackages = $updatePackages;

        return $this;
    }

    /**
     * @param list<PluginInfo> $plugins
     */
    public function plugins(array $plugins): static
    {
        $this->plugins = $plugins;

        return $this;
    }

    public function build(): ValidatedReport
    {
        return new ValidatedReport(
            $this->generatedAt,
            $this->agentVersion,
            $this->pushInterval,
            new CraftInfo($this->craftVersion, $this->craftEdition, $this->craftEnvironment, $this->craftMaintenanceMode),
            new PhpInfo($this->phpVersion, $this->phpOpcacheEnabled, $this->phpMemoryLimit, $this->phpMaxExecutionTime),
            new ConfigInfo($this->devMode, $this->allowAdminChanges, $this->allowUpdates, $this->securityKeySet, $this->sendPoweredByHeader),
            new UpdatesInfo($this->updateCheckSucceeded, $this->updatesTotal, $this->criticalUpdateAvailable, $this->migrationsPending, $this->updatePackages),
            $this->plugins,
            new HealthInfo($this->queueTotalJobs, $this->queueFailedJobs, $this->deprecationWarnings, $this->pendingProjectConfigChanges),
        );
    }
}
