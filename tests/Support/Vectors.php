<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use RuntimeException;
use watchkeeperhq\protocol\Envelope\Base64Url;
use watchkeeperhq\protocol\Envelope\Verifier;
use watchkeeperhq\protocol\Keys\KeyId;
use watchkeeperhq\protocol\Keys\SignatureAlgorithm;
use watchkeeperhq\protocol\Keys\SiteKey;

class Vectors
{
    public readonly string $secretKey;

    public readonly string $publicKey;

    public readonly string $keyId;

    /** @var list<VectorCase> */
    public readonly array $valid;

    /** @var list<VectorCase> */
    public readonly array $invalid;

    /** @var list<string> */
    public readonly array $checkOrder;

    /** @var array<string, list<VectorCase>> */
    public readonly array $sequences;

    public function __construct()
    {
        $file = self::map(json_decode((string) file_get_contents(__DIR__ . '/../../vectors/signing.json'), true, 512, JSON_THROW_ON_ERROR));

        $this->secretKey = self::text($file, 'secretKey');
        $this->publicKey = self::text($file, 'publicKey');
        $this->keyId = self::text($file, 'keyId');
        $this->valid = array_map(self::case(...), self::list($file, 'valid'));
        $this->invalid = array_map(self::case(...), self::list($file, 'invalid'));
        $this->checkOrder = array_values(array_filter(is_array($file['checkOrder'] ?? null) ? $file['checkOrder'] : [], is_string(...)));
        $sequences = [];

        foreach (self::list($file, 'sequences') as $sequence) {
            $sequences[self::text($sequence, 'name')] = array_map(self::case(...), self::list($sequence, 'steps'));
        }

        $this->sequences = $sequences;
    }

    /**
     * @return non-empty-string
     */
    public function publicKeyBytes(): string
    {
        $bytes = Base64Url::decode($this->publicKey);

        return $bytes !== null && $bytes !== '' ? $bytes : throw new RuntimeException('Bad public key');
    }

    public function verifierFor(VectorCase $case, ?FixedClock $clock = null, ?InMemoryRequestIdStore $store = null): Verifier
    {
        $lookup = (new ArraySiteKeyLookup())->add(
            KeyId::fromString($this->keyId),
            new SiteKey($this->publicKeyBytes(), $case->keyRevoked, SignatureAlgorithm::Ed25519),
        );

        return new Verifier($lookup, $store ?? new InMemoryRequestIdStore(), $clock ?? new FixedClock($case->now));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function case(array $row): VectorCase
    {
        return new VectorCase(
            isset($row['name']) ? self::text($row, 'name') : '',
            self::number($row, 'now'),
            self::text($row, 'method'),
            self::text($row, 'host'),
            self::text($row, 'path'),
            isset($row['bodyBase64Url']) ? (string) Base64Url::decode(self::text($row, 'bodyBase64Url')) : self::text($row, 'body'),
            self::map($row['headers'] ?? null),
            isset($row['signedString']) ? self::text($row, 'signedString') : null,
            isset($row['reason']) ? self::text($row, 'reason') : (isset($row['expect']) ? self::text($row, 'expect') : null),
            ($row['keyRevoked'] ?? false) === true,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        if (! is_array($value)) {
            throw new RuntimeException('Expected an object');
        }

        $map = [];

        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private static function list(array $row, string $key): array
    {
        $items = $row[$key] ?? null;

        if (! is_array($items)) {
            throw new RuntimeException('Expected a list');
        }

        return array_values(array_map(self::map(...), $items));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function text(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("Expected string at {$key}");
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function number(array $row, string $key): int
    {
        $value = $row[$key] ?? null;

        return is_int($value) ? $value : throw new RuntimeException("Expected int at {$key}");
    }
}
