<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

use SensitiveParameter;

class Endpoint
{
    private const URL = '~^(?<scheme>[A-Za-z][A-Za-z0-9+.-]*)://(?<authority>[^/?#]*)(?<path>/[^?#]*)?(?:\?[^#]*)?(?:#.*)?$~D';

    private const LABEL = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D';

    private const MAX_HOST_LENGTH = 253;

    // WHATWG URL parsers read a host whose last label is numeric as an IPv4 address in decimal, octal or hex shorthand.
    private const NUMERIC_LABEL = '/^(?:0x[0-9a-f]*|[0-9]+)$/D';

    private const DOTTED_QUAD = '/^(?:(?:25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])\.){3}(?:25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])$/D';

    private const PORT = '/^[1-9][0-9]{0,4}$/D';

    private const MAX_PORT = 65535;

    private const DEFAULT_PORT = '443';

    private const PATH = '#^(?:/(?:[A-Za-z0-9._~-]|%[0-9A-Fa-f]{2})*)*$#D';

    // Escapes a server may decode into a separator or terminator, or that have a shorter unescaped form.
    private const FORBIDDEN_ESCAPE = '#%(?:2[Ff]|5[Cc]|00|2[DdEe]|3[0-9]|4[1-9A-Fa-f]|5[0-9AaFf]|6[1-9A-Fa-f]|7[0-9AaEe])#';

    private function __construct(
        public readonly string $host,
        public readonly string $path,
    ) {
    }

    /**
     * @throws InvalidEndpoint
     */
    public static function fromBaseUrl(#[SensitiveParameter] string $baseUrl): self
    {
        if (preg_match('/[^\x21-\x7E]/', $baseUrl) === 1 || preg_match(self::URL, $baseUrl, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw InvalidEndpoint::because('not an absolute URL of printable ASCII');
        }

        if (str_contains($baseUrl, '\\')) {
            throw InvalidEndpoint::because('backslashes are not allowed');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw InvalidEndpoint::because('scheme must be https');
        }

        if (str_contains($parts['authority'], '@')) {
            throw InvalidEndpoint::because('userinfo is not allowed');
        }

        $authority = explode(':', $parts['authority'], 2);

        return new self(
            self::host($authority[0]) . self::port($authority[1] ?? null),
            self::basePath($parts['path'] ?? '') . Transport::ENDPOINT_PATH,
        );
    }

    public function url(): string
    {
        return "https://{$this->host}{$this->path}";
    }

    private static function host(string $host): string
    {
        $host = strtolower($host);

        if (strlen($host) > self::MAX_HOST_LENGTH) {
            throw InvalidEndpoint::because('host must be at most 253 characters');
        }

        $labels = explode('.', $host);

        foreach ($labels as $label) {
            if (preg_match(self::LABEL, $label) !== 1) {
                throw InvalidEndpoint::because('host must be dot-separated letters, digits and hyphens with no trailing dot');
            }
        }

        if (preg_match(self::NUMERIC_LABEL, end($labels)) === 1 && preg_match(self::DOTTED_QUAD, $host) !== 1) {
            throw InvalidEndpoint::because('a numeric host must be a dotted-quad IPv4 address');
        }

        return $host;
    }

    private static function port(?string $port): string
    {
        if ($port === null || $port === self::DEFAULT_PORT) {
            return '';
        }

        // Equivalent mutant: PHP compares a digits-only string with an int as a number. @pest-mutate-ignore: RemoveIntegerCast
        if (preg_match(self::PORT, $port) !== 1 || (int) $port > self::MAX_PORT) {
            throw InvalidEndpoint::because('port must be 1 to 65535 without leading zeros');
        }

        return ":{$port}";
    }

    // The signed path must be the bytes the dashboard sees, so nothing a client or server might re-encode or resolve is allowed.
    private static function basePath(string $path): string
    {
        if (preg_match(self::PATH, $path) !== 1) {
            throw InvalidEndpoint::because('path must be unreserved characters, slashes and %XX escapes');
        }

        if (preg_match(self::FORBIDDEN_ESCAPE, $path) === 1) {
            throw InvalidEndpoint::because('path must not escape a slash, backslash, NUL or unreserved character');
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw InvalidEndpoint::because('path must not contain dot segments');
            }
        }

        $canonical = preg_replace_callback('/%[0-9a-f]{2}/i', fn (array $escape): string => strtoupper($escape[0]), $path);

        // Equivalent mutant: these patterns cannot fail on a string, so neither result is ever null. @pest-mutate-ignore: RemoveStringCast
        return rtrim((string) preg_replace('#/+#', '/', (string) $canonical), '/');
    }
}
