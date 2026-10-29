<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Schema;

use watchkeeperhq\protocol\ProtocolVersion;

class ValidatedReport
{
    /**
     * @param list<PluginInfo> $plugins
     */
    public function __construct(
        public readonly string $generatedAt,
        public readonly string $agentVersion,
        public readonly int $pushInterval,
        public readonly CraftInfo $craft,
        public readonly PhpInfo $php,
        public readonly ConfigInfo $config,
        public readonly UpdatesInfo $updates,
        public readonly array $plugins,
        public readonly HealthInfo $health,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'reportVersion' => ProtocolVersion::REPORT,
            'generatedAt' => $this->generatedAt,
            'agentVersion' => $this->agentVersion,
            'pushInterval' => $this->pushInterval,
            'craft' => $this->craft->toArray(),
            'php' => $this->php->toArray(),
            'config' => $this->config->toArray(),
            'updates' => $this->updates->toArray(),
            'plugins' => array_map(fn (PluginInfo $plugin): array => $plugin->toArray(), $this->plugins),
            'health' => $this->health->toArray(),
        ];
    }
}
