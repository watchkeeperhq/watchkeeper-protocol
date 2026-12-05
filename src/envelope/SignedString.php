<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

use InvalidArgumentException;

class SignedString
{
    private const TAG = 'watchkeeper-v1-request';

    public static function build(
        string $method,
        string $host,
        string $path,
        int $timestamp,
        string $requestId,
        string $body,
    ): string {
        foreach ([$method, $host, $path, $requestId] as $field) {
            if (strpbrk($field, "\r\n") !== false) {
                throw new InvalidArgumentException('Signed fields must not contain line breaks.');
            }
        }

        return implode("\n", [
            self::TAG,
            strtoupper($method),
            strtolower($host),
            explode('?', $path)[0],
            $timestamp,
            $requestId,
            hash('sha256', $body),
        ]);
    }
}
