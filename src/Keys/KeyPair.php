<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\Keys;

use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;
use watchkeeperhq\protocol\Envelope\Base64Url;

class KeyPair
{
    // Wrapped so that var_dump, var_export, print_r, array casts and serialisation never expose it.
    private readonly SensitiveParameterValue $secretKey;

    private function __construct(
        #[SensitiveParameter] string $secretKey,
        private readonly string $publicKey,
    ) {
        if (strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Secret key must be 64 bytes.');
        }

        $this->secretKey = new SensitiveParameterValue($secretKey);
    }

    public static function generate(): self
    {
        return self::fromSeed(random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES));
    }

    public static function fromSeed(#[SensitiveParameter] string $seed): self
    {
        if (strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            throw new InvalidArgumentException('Seed must be 32 bytes.');
        }

        $keyPair = sodium_crypto_sign_seed_keypair($seed);

        return new self(
            sodium_crypto_sign_secretkey($keyPair),
            sodium_crypto_sign_publickey($keyPair),
        );
    }

    public static function fromSecretKey(#[SensitiveParameter] string $secretKeyBase64Url): self
    {
        $secretKey = Base64Url::decode($secretKeyBase64Url);

        if ($secretKey === null || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Secret key must be 64 bytes of base64url.');
        }

        $pair = self::fromSeed(substr($secretKey, 0, SODIUM_CRYPTO_SIGN_SEEDBYTES));

        if (! hash_equals($pair->secret(), $secretKey)) {
            throw new InvalidArgumentException('Secret key is inconsistent.');
        }

        return $pair;
    }

    public function publicKey(): string
    {
        return $this->publicKey;
    }

    public function publicKeyBase64Url(): string
    {
        return Base64Url::encode($this->publicKey);
    }

    public function secretKeyBase64Url(): string
    {
        return Base64Url::encode($this->secret());
    }

    public function keyId(): KeyId
    {
        return KeyId::fromPublicKey($this->publicKey);
    }

    public function sign(string $message): string
    {
        return sodium_crypto_sign_detached($message, $this->secret());
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [
            'keyId' => $this->keyId()->value,
            'publicKey' => $this->publicKeyBase64Url(),
            'secretKey' => '[redacted]',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function __serialize(): array
    {
        throw new LogicException('A key pair cannot be serialised.');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new LogicException('A key pair cannot be unserialised.');
    }

    public function __clone(): void
    {
        throw new LogicException('A key pair cannot be cloned.');
    }

    /**
     * @return non-empty-string
     */
    private function secret(): string
    {
        $secret = $this->secretKey->getValue();

        return is_string($secret) && $secret !== '' ? $secret : throw new LogicException('Key pair holds no secret key.');
    }
}
