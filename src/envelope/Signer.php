<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

use Psr\Clock\ClockInterface;
use InvalidArgumentException;
use watchkeeperhq\protocol\contracts\RequestIdGenerator;
use watchkeeperhq\protocol\keys\KeyPair;
use watchkeeperhq\protocol\ProtocolVersion;

class Signer
{
    public function __construct(
        private readonly KeyPair $keyPair,
        private readonly ClockInterface $clock,
        private readonly RequestIdGenerator $requestIdGenerator,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function sign(string $method, string $host, string $path, string $body): array
    {
        $timestamp = $this->clock->now()->getTimestamp();

        if ($timestamp < 0) {
            throw new InvalidArgumentException('The clock is set before 1970, so no receiver would accept the timestamp.');
        }
        $rawRequestId = $this->requestIdGenerator->generate();

        if (strlen($rawRequestId) !== RequestIdGenerator::LENGTH) {
            throw new InvalidArgumentException('Request ID must be ' . RequestIdGenerator::LENGTH . ' bytes.');
        }

        $requestId = Base64Url::encode($rawRequestId);
        $signature = $this->keyPair->sign(
            SignedString::build($method, $host, $path, $timestamp, $requestId, $body),
        );

        return [
            Headers::VERSION => (string) ProtocolVersion::ENVELOPE,
            Headers::KEY_ID => $this->keyPair->keyId()->value,
            Headers::TIMESTAMP => (string) $timestamp,
            Headers::REQUEST_ID => $requestId,
            Headers::SIGNATURE => Base64Url::encode($signature),
        ];
    }
}
