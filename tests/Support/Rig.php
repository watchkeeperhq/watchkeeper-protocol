<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\tests\Support;

use Closure;
use RuntimeException;
use watchkeeperhq\protocol\envelope\RejectedRequest;
use watchkeeperhq\protocol\envelope\RejectionReason;
use watchkeeperhq\protocol\envelope\Signer;
use watchkeeperhq\protocol\envelope\VerifiedRequest;
use watchkeeperhq\protocol\envelope\Verifier;
use watchkeeperhq\protocol\keys\KeyPair;
use watchkeeperhq\protocol\keys\SignatureAlgorithm;
use watchkeeperhq\protocol\keys\SiteKey;

class Rig
{
    public const NOW = 1800000000;

    public readonly KeyPair $pair;

    public readonly FixedClock $clock;

    public readonly InMemoryRequestIdStore $store;

    public readonly Verifier $verifier;

    public readonly Signer $signer;

    public function __construct(bool $revoked = false)
    {
        $this->pair = KeyPair::generate();
        $this->clock = new FixedClock(self::NOW);
        $this->store = new InMemoryRequestIdStore();
        $this->verifier = new Verifier(
            (new ArraySiteKeyLookup())->add($this->pair->keyId(), new SiteKey($this->pair->publicKey(), $revoked, SignatureAlgorithm::Ed25519)),
            $this->store,
            $this->clock,
        );
        $this->signer = new Signer(
            $this->pair,
            $this->clock,
            new SequenceRequestIdGenerator([str_repeat('a', 16), str_repeat('b', 16)]),
        );
    }

    /**
     * @return array<string, string>
     */
    public function signed(string $body = 'body'): array
    {
        return $this->signer->sign('POST', 'dashboard.example', '/api/v1/reports', $body);
    }

    /**
     * @param array<array-key, mixed> $headers
     */
    public function verify(
        array $headers,
        string $body = 'body',
        string $method = 'POST',
        string $host = 'dashboard.example',
        string $path = '/api/v1/reports',
    ): VerifiedRequest {
        return $this->verifier->verify($method, $host, $path, $headers, $body);
    }

    public static function rejectionOf(Closure $attempt): RejectionReason
    {
        try {
            $attempt();
        } catch (RejectedRequest $rejected) {
            return $rejected->reason;
        }

        throw new RuntimeException('Request was accepted');
    }
}
