<?php

declare(strict_types=1);

use watchkeeperhq\protocol\Envelope\Endpoint;
use watchkeeperhq\protocol\Envelope\InvalidEndpoint;
use watchkeeperhq\protocol\Envelope\Transport;

/**
 * @param list<string> $fields
 * @return array<string, list<string>>
 */
function endpointVectors(string $kind, array $fields = ['baseUrl']): array
{
    $file = json_decode((string) file_get_contents(__DIR__ . '/../vectors/endpoint.json'), true, 16, JSON_THROW_ON_ERROR);
    $rows = is_array($file) && is_array($file[$kind] ?? null) ? $file[$kind] : [];
    $named = [];

    foreach ($rows as $row) {
        $values = array_map(fn (string $field): string => is_array($row) && is_string($row[$field] ?? null) ? $row[$field] : '', $fields);
        $named[is_array($row) && is_string($row['name'] ?? null) ? $row['name'] : ''] = $values;
    }

    return $named;
}

it('derives the canonical signed host, path and request URL for every valid vector', function(string $baseUrl, string $host, string $path, string $url) {
    $endpoint = Endpoint::fromBaseUrl($baseUrl);

    expect([$endpoint->host, $endpoint->path, $endpoint->url()])->toBe([$host, $path, $url]);
})->with(fn (): array => endpointVectors('valid', ['baseUrl', 'host', 'path', 'url']));

it('refuses every invalid vector', function(string $baseUrl) {
    expect(fn () => Endpoint::fromBaseUrl($baseUrl))->toThrow(InvalidEndpoint::class);
})->with(fn (): array => endpointVectors('invalid'));

it('publishes vectors for each canonicalisation rule', function() {
    expect(array_keys(endpointVectors('valid')))->toContain(
        'default port 443 is dropped',
        'any other port is kept',
        'uppercase scheme and host are lowercased',
        'base path without trailing slash',
        'base path with trailing slash',
        'query and fragment are dropped',
        'repeated slashes collapse to one',
        'base path keeps its case and escape hex is uppercased',
    )
        ->and(array_keys(endpointVectors('invalid')))->toContain(
            'http scheme',
            'trailing dot',
            'port 0',
            'dot-dot segment',
            'backslash before userinfo',
            'port-like userinfo',
            'escaped slash',
            'escaped backslash',
            'escaped NUL',
            'escaped letter',
            'short numeric IPv4',
            'hex IPv4',
            'single number IPv4',
        )
    ;
});

it('appends the protocol endpoint path to the base path with one slash', function(string $baseUrl, string $path) {
    expect(Endpoint::fromBaseUrl($baseUrl)->path)->toBe($path);
})->with([
    'no path' => ['https://d.example', Transport::ENDPOINT_PATH],
    'several trailing slashes' => ['https://d.example/base//', '/base' . Transport::ENDPOINT_PATH],
    'inner empty segments collapse' => ['https://d.example/a//b', '/a/b' . Transport::ENDPOINT_PATH],
    'only slashes' => ['https://d.example///', Transport::ENDPOINT_PATH],
    'escape hex uppercased' => ['https://d.example/%c3%a9%2B', '/%C3%A9%2B' . Transport::ENDPOINT_PATH],
]);

it('accepts hosts and labels at their length limits and refuses one longer', function(int $labels, int $lastLabel, bool $accepted) {
    $host = implode('.', [...array_fill(0, $labels, str_repeat('a', 63)), str_repeat('b', $lastLabel)]);
    $attempt = fn (): Endpoint => Endpoint::fromBaseUrl("https://{$host}");

    if ($accepted) {
        expect($attempt()->host)->toBe($host);

        return;
    }

    expect($attempt)->toThrow(InvalidEndpoint::class, 'host must be at most 253 characters');
})->with([
    '253 characters' => [3, 61, true],
    '254 characters' => [3, 62, false],
]);

it('accepts a single-character label and a hyphen inside a label', function() {
    expect(Endpoint::fromBaseUrl('https://a.b-c.example:1')->host)->toBe('a.b-c.example:1');
});

it('says which rule failed without echoing the URL', function(string $baseUrl, string $rule) {
    try {
        Endpoint::fromBaseUrl($baseUrl);
    } catch (InvalidEndpoint $invalid) {
        expect($invalid->getMessage())->toBe("Dashboard base URL is not canonical: {$rule}.")
            ->and($invalid->getMessage())->not->toContain('secret')
            ->and($invalid)->toBeInstanceOf(InvalidArgumentException::class)
        ;

        return;
    }

    throw new RuntimeException('Accepted');
})->with([
    'empty host' => ['https:///x?secret', 'host must be dot-separated letters, digits and hyphens with no trailing dot'],
    'non-printable' => ["https://d.example/secret\t", 'not an absolute URL of printable ASCII'],
    'not absolute' => ['secret', 'not an absolute URL of printable ASCII'],
    'backslash' => ['https://d.example\\@secret.example/', 'backslashes are not allowed'],
    'scheme' => ['ftp://d.example/secret', 'scheme must be https'],
    'userinfo' => ['https://user:secret@d.example', 'userinfo is not allowed'],
    'numeric host' => ['https://127.1/secret', 'a numeric host must be a dotted-quad IPv4 address'],
    'port' => ['https://d.example:99999/secret', 'port must be 1 to 65535 without leading zeros'],
    'path characters' => ['https://d.example/secret!', 'path must be unreserved characters, slashes and %XX escapes'],
    'escape' => ['https://d.example/secret%2F', 'path must not escape a slash, backslash, NUL or unreserved character'],
    'dot segment' => ['https://d.example/./secret', 'path must not contain dot segments'],
]);
