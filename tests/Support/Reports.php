<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use RuntimeException;

class Reports
{
    public const SIGNED_AT = 1793264400;

    /**
     * @return list<string>
     */
    public static function fixtureNames(): array
    {
        $paths = glob(__DIR__ . '/../../fixtures/craft5/*.json');

        return array_map(fn (string $path): string => basename($path, '.json'), $paths === false ? [] : $paths);
    }

    public static function fixture(string $name): string
    {
        $body = file_get_contents(__DIR__ . "/../../fixtures/craft5/{$name}.json");

        return $body === false ? throw new RuntimeException("Missing fixture {$name}.") : $body;
    }

    /**
     * @return array<mixed>
     */
    public static function decoded(string $name = 'healthy'): array
    {
        $report = json_decode(self::fixture($name), true, 16, JSON_THROW_ON_ERROR);

        return is_array($report) ? $report : throw new RuntimeException("Fixture {$name} is not an object.");
    }

    public static function get(string $name, string $path): mixed
    {
        $value = self::decoded($name);

        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }

    /**
     * @return array<mixed>
     */
    public static function section(string $name, string $path): array
    {
        $value = self::get($name, $path);

        return is_array($value) ? $value : throw new RuntimeException("{$path} is not a section.");
    }

    public static function string(string $name, string $path): string
    {
        $value = self::get($name, $path);

        return is_string($value) ? $value : throw new RuntimeException("{$path} is not a string.");
    }

    /**
     * @param array<mixed> $report
     * @return array<mixed>
     */
    public static function set(array $report, string $path, mixed $value): array
    {
        return self::change($report, explode('.', $path), fn (array $node, string $key): array => [...$node, $key => $value]);
    }

    /**
     * @param array<mixed> $report
     * @return array<mixed>
     */
    public static function without(array $report, string $path): array
    {
        return self::change($report, explode('.', $path), function(array $node, string $key): array {
            unset($node[$key]);

            return $node;
        });
    }

    /**
     * @param array<mixed> $report
     */
    public static function json(array $report): string
    {
        return json_encode($report, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<mixed> $node
     * @param non-empty-list<string> $keys
     * @param callable(array<mixed>, string): array<mixed> $apply
     * @return array<mixed>
     */
    private static function change(array $node, array $keys, callable $apply): array
    {
        $key = array_shift($keys);

        if ($keys === []) {
            return $apply($node, $key);
        }

        $child = $node[$key] ?? null;
        $node[$key] = self::change(is_array($child) ? $child : throw new RuntimeException("No section {$key}."), $keys, $apply);

        return $node;
    }
}
