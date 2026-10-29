<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

class VectorCase
{
    /**
     * @param array<string, mixed> $headers
     */
    public function __construct(
        public readonly string $name,
        public readonly int $now,
        public readonly string $method,
        public readonly string $host,
        public readonly string $path,
        public readonly string $body,
        public readonly array $headers,
        public readonly ?string $signedString,
        public readonly ?string $reason,
        public readonly bool $keyRevoked,
    ) {
    }

    public function header(string $name): string
    {
        $value = array_change_key_case($this->headers)[strtolower($name)] ?? '';

        return is_string($value) ? $value : '';
    }
}
