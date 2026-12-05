<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Envelope;

use InvalidArgumentException;
use watchkeeperhq\protocol\Contracts\Clock;
use watchkeeperhq\protocol\Contracts\RequestIdGenerator;
use watchkeeperhq\protocol\Contracts\RequestIdStore;
use watchkeeperhq\protocol\Contracts\SiteKeyLookup;
use watchkeeperhq\protocol\Keys\KeyId;
use watchkeeperhq\protocol\Keys\SiteKey;
use watchkeeperhq\protocol\ProtocolVersion;

class Verifier
{
    public function __construct(
        private readonly SiteKeyLookup $keys,
        private readonly RequestIdStore $requestIdStore,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<array-key, mixed> $headers
     */
    public function verify(string $method, string $host, string $path, array $headers, string $body): VerifiedRequest
    {
        $headers = $this->normalise($headers);

        if ($this->header($headers, Headers::VERSION) !== (string) ProtocolVersion::ENVELOPE) {
            throw new RejectedRequest(RejectionReason::UnsupportedVersion);
        }

        $keyId = $this->parseKeyId($this->header($headers, Headers::KEY_ID));
        $siteKey = $this->activeKey($keyId);
        $timestamp = $this->parseTimestamp($this->header($headers, Headers::TIMESTAMP));
        $requestId = $this->header($headers, Headers::REQUEST_ID);
        $rawRequestId = Base64Url::decode($requestId);
        $signature = Base64Url::decode($this->header($headers, Headers::SIGNATURE));

        if ($rawRequestId === null
            || strlen($rawRequestId) !== RequestIdGenerator::LENGTH
            || $signature === null
            || strlen($signature) !== $siteKey->algorithm->signatureBytes()
        ) {
            throw new RejectedRequest(RejectionReason::BadSignature);
        }

        try {
            $signedString = SignedString::build($method, $host, $path, $timestamp, $requestId, $body);
        } catch (InvalidArgumentException) {
            throw new RejectedRequest(RejectionReason::BadSignature);
        }

        if (! $siteKey->algorithm->verify($signature, $signedString, $siteKey->publicKey)) {
            throw new RejectedRequest(RejectionReason::BadSignature);
        }

        if (! $this->requestIdStore->remember($keyId, $requestId, Timing::REQUEST_ID_TTL_SECONDS)) {
            throw new RejectedRequest(RejectionReason::ReplayedRequest);
        }

        return new VerifiedRequest($keyId, $timestamp, $requestId);
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<string, string>
     */
    private function normalise(array $headers): array
    {
        $normalised = [];

        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);

            if (! is_string($value) || isset($normalised[$key])) {
                throw new RejectedRequest(RejectionReason::BadSignature);
            }

            $normalised[$key] = $value;
        }

        return $normalised;
    }

    /**
     * @param array<string, string> $headers
     */
    private function header(array $headers, string $name): string
    {
        // Equivalent mutant: an absent header fails its own check whatever the default. @pest-mutate-ignore: EmptyStringToNotEmpty
        return $headers[strtolower($name)] ?? '';
    }

    private function parseKeyId(string $value): KeyId
    {
        try {
            return KeyId::fromString($value);
        } catch (InvalidArgumentException) {
            throw new RejectedRequest(RejectionReason::UnknownKey);
        }
    }

    private function activeKey(KeyId $keyId): SiteKey
    {
        $siteKey = $this->keys->find($keyId);

        if ($siteKey === null) {
            throw new RejectedRequest(RejectionReason::UnknownKey);
        }

        if ($siteKey->revoked) {
            throw new RejectedRequest(RejectionReason::KeyRevoked);
        }

        return $siteKey;
    }

    private function parseTimestamp(string $value): int
    {
        if (preg_match('/^(0|[1-9][0-9]{0,15})$/D', $value) !== 1) {
            throw new RejectedRequest(RejectionReason::BadSignature);
        }

        $timestamp = (int) $value;

        if (abs($this->clock->now() - $timestamp) > Timing::SKEW_SECONDS) {
            throw new RejectedRequest(RejectionReason::TimestampSkew);
        }

        return $timestamp;
    }
}
