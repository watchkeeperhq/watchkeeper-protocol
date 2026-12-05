<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\schema;

use BackedEnum;
use watchkeeperhq\protocol\envelope\RejectedRequest;
use watchkeeperhq\protocol\envelope\RejectionReason;

/**
 * @internal
 */
class FieldReader
{
    private int $droppedKeys = 0;

    public function droppedKeys(): int
    {
        return $this->droppedKeys;
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function object(mixed $value, array $keys): array
    {
        if (! is_array($value) || (array_is_list($value) && $value !== [])) {
            throw self::malformed();
        }

        $known = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $value)) {
                throw self::malformed();
            }

            $known[$key] = $value[$key];
        }

        $this->droppedKeys += count($value) - count($keys);

        return $known;
    }

    /**
     * @return list<mixed>
     */
    public function list(mixed $value, int $maxCount = Limits::MAX_LIST_COUNT): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > $maxCount) {
            throw self::malformed();
        }

        return $value;
    }

    public function string(mixed $value, string $pattern): string
    {
        if (! is_string($value) || ! Patterns::matches($value, $pattern)) {
            throw self::malformed();
        }

        return $value;
    }

    public function bool(mixed $value): bool
    {
        return is_bool($value) ? $value : throw self::malformed();
    }

    public function int(mixed $value, int $min = 0, int $max = Limits::MAX_COUNT): int
    {
        if (! is_int($value) || $value < $min || $value > $max) {
            throw self::malformed();
        }

        return $value;
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     * @return T
     */
    public function enum(mixed $value, string $enum): BackedEnum
    {
        if (! is_string($value)) {
            throw self::malformed();
        }

        return $enum::tryFrom($value) ?? throw self::malformed();
    }

    /**
     * @template T
     *
     * @param callable(mixed): T $read
     * @return T|null
     */
    public function nullable(mixed $value, callable $read): mixed
    {
        return $value === null ? null : $read($value);
    }

    private static function malformed(): RejectedRequest
    {
        return new RejectedRequest(RejectionReason::MalformedReport);
    }
}
