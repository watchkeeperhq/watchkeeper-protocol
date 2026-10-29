<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Schema;

class PhpInfo
{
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
