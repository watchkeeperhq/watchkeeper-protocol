<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Envelope;

use SodiumException;

class Base64Url
{
    public static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    public static function decode(string $encoded): ?string
    {
        try {
            $bytes = sodium_base642bin($encoded, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            return null;
        }

        return self::encode($bytes) === $encoded ? $bytes : null;
    }
}
