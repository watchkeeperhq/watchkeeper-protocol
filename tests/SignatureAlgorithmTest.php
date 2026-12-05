<?php

declare(strict_types=1);

use watchkeeperhq\protocol\envelope\Base64Url;
use watchkeeperhq\protocol\keys\KeyPair;
use watchkeeperhq\protocol\keys\SignatureAlgorithm;
use watchkeeperhq\protocol\keys\SiteKey;
use watchkeeperhq\protocol\ProtocolVersion;

it('offers only Ed25519 under envelope version 1', function() {
    expect(ProtocolVersion::ENVELOPE)->toBe(1)
        ->and(SignatureAlgorithm::cases())->toBe([SignatureAlgorithm::Ed25519])
        ->and(SignatureAlgorithm::Ed25519->value)->toBe('ed25519')
    ;
});

it('gives Ed25519 its libsodium key and signature sizes', function() {
    expect(SignatureAlgorithm::Ed25519->publicKeyBytes())->toBe(32)
        ->and(SignatureAlgorithm::Ed25519->signatureBytes())->toBe(64)
    ;
});

it('keeps every algorithm\'s signature header within the header limit', function(SignatureAlgorithm $algorithm) {
    $header = Base64Url::encode(str_repeat("\xff", $algorithm->signatureBytes()));

    expect(SignatureAlgorithm::MAX_SIGNATURE_HEADER_CHARACTERS)->toBe(6144)
        ->and(strlen($header))->toBeLessThanOrEqual(SignatureAlgorithm::MAX_SIGNATURE_HEADER_CHARACTERS)
    ;
})->with(array_map(fn (SignatureAlgorithm $algorithm): array => [$algorithm], SignatureAlgorithm::cases()));

it('verifies an Ed25519 signature and refuses it for a changed message', function() {
    $keyPair = sodium_crypto_sign_seed_keypair(str_repeat("\x01", SODIUM_CRYPTO_SIGN_SEEDBYTES));
    $publicKey = sodium_crypto_sign_publickey($keyPair);
    $signature = sodium_crypto_sign_detached('message', sodium_crypto_sign_secretkey($keyPair));

    expect(SignatureAlgorithm::Ed25519->verify($signature, 'message', $publicKey))->toBeTrue()
        ->and(SignatureAlgorithm::Ed25519->verify($signature, 'messagf', $publicKey))->toBeFalse()
    ;
});

it('sizes a site key by its stored algorithm', function() {
    $key = new SiteKey(KeyPair::generate()->publicKey(), false, SignatureAlgorithm::Ed25519);

    expect($key->algorithm)->toBe(SignatureAlgorithm::Ed25519)
        ->and(fn () => new SiteKey(str_repeat('a', 31), false, SignatureAlgorithm::Ed25519))->toThrow(InvalidArgumentException::class, 'Public key must be 32 bytes.')
        ->and(fn () => new SiteKey(str_repeat('a', 33), false, SignatureAlgorithm::Ed25519))->toThrow(InvalidArgumentException::class, 'Public key must be 32 bytes.')
    ;
});
