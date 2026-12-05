<?php

declare(strict_types=1);

use watchkeeperhq\protocol\envelope\Base64Url;
use watchkeeperhq\protocol\envelope\RandomRequestIdGenerator;
use watchkeeperhq\protocol\keys\KeyId;
use watchkeeperhq\protocol\keys\KeyPair;
use watchkeeperhq\protocol\keys\SignatureAlgorithm;
use watchkeeperhq\protocol\keys\SiteKey;
use watchkeeperhq\protocol\tests\Support\Vectors;

it('derives the key id from the first 16 bytes of the SHA-256 of the public key', function() {
    $pair = KeyPair::generate();
    $expected = Base64Url::encode(substr(hash('sha256', $pair->publicKey(), true), 0, 16));

    expect($pair->keyId()->value)->toBe($expected)
        ->and(strlen((string) Base64Url::decode($expected)))->toBe(16)
    ;
});

it('matches the published key vector', function() {
    $vectors = new Vectors();
    $pair = KeyPair::fromSecretKey($vectors->secretKey);

    expect($pair->publicKeyBase64Url())->toBe($vectors->publicKey)
        ->and($pair->secretKeyBase64Url())->toBe($vectors->secretKey)
        ->and($pair->keyId()->value)->toBe($vectors->keyId)
    ;
});

it('round-trips a generated secret key', function() {
    $pair = KeyPair::generate();

    expect(KeyPair::fromSecretKey($pair->secretKeyBase64Url())->publicKey())->toBe($pair->publicKey());
});

it('rejects malformed key material', function(Closure $make) {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'short seed' => [fn () => KeyPair::fromSeed('short')],
    'not base64url' => [fn () => KeyPair::fromSecretKey('!!!')],
    'wrong length' => [fn () => KeyPair::fromSecretKey(Base64Url::encode('short'))],
    'inconsistent public half' => [fn () => KeyPair::fromSecretKey(
        Base64Url::encode(substr((string) Base64Url::decode(KeyPair::generate()->secretKeyBase64Url()), 0, 32) . str_repeat('a', 32)),
    )],
    'short public key' => [fn () => new SiteKey('short', false, SignatureAlgorithm::Ed25519)],
    'short key id' => [fn () => KeyId::fromString(Base64Url::encode('short'))],
    'invalid key id' => [fn () => KeyId::fromString('***')],
]);

it('accepts a well-formed key id string', function() {
    $id = KeyPair::generate()->keyId();

    expect(KeyId::fromString($id->value)->value)->toBe($id->value);
});

it('rejects non-canonical and invalid base64url', function(string $input) {
    expect(Base64Url::decode($input))->toBeNull();
})->with(['padding' => ['AA=='], 'alphabet' => ['a+b/'], 'trailing bits' => ['AB'], 'junk' => ['***']]);

it('generates 16 random bytes per request ID', function() {
    $generator = new RandomRequestIdGenerator();

    expect(strlen($generator->generate()))->toBe(16)
        ->and($generator->generate())->not->toBe($generator->generate())
    ;
});

it('refuses to hold a secret key of the wrong length', function() {
    $class = new ReflectionClass(KeyPair::class);
    $constructor = $class->getConstructor();

    expect(fn () => $constructor?->invoke($class->newInstanceWithoutConstructor(), 'short', 'public'))
        ->toThrow(InvalidArgumentException::class)
    ;
});

it('redacts the secret key from debug info', function() {
    $pair = KeyPair::fromSecretKey((new Vectors())->secretKey);

    expect($pair->__debugInfo())->toBe([
        'keyId' => $pair->keyId()->value,
        'publicKey' => $pair->publicKeyBase64Url(),
        'secretKey' => '[redacted]',
    ]);
});

it('never reveals the secret key through any dump or encoding', function(Closure $reveal) {
    $vectors = new Vectors();
    $pair = KeyPair::fromSecretKey($vectors->secretKey);
    $raw = (string) Base64Url::decode($vectors->secretKey);
    $seed = substr($raw, 0, 32);

    try {
        $revealed = $reveal($pair);
        $output = is_string($revealed) ? $revealed : throw new RuntimeException('Not a string');
    } catch (LogicException) {
        $output = '';
    }

    expect($output)->not->toContain($vectors->secretKey)
        ->and($output)->not->toContain($seed)
        ->and($output)->not->toContain(bin2hex($seed))
        ->and($output)->not->toContain(addcslashes($seed, "\0..\37\177..\377"))
    ;
})->with([
    'var_export' => [fn (KeyPair $pair): string => var_export($pair, true)],
    'array cast' => [fn (KeyPair $pair): string => var_export((array) $pair, true) . serialize(array_map(fn (mixed $v): string => print_r($v, true), (array) $pair))],
    'print_r' => [fn (KeyPair $pair): string => print_r($pair, true)],
    'var_dump' => [function(KeyPair $pair): string {
        ob_start();
        var_dump($pair);

        return (string) ob_get_clean();
    }],
    'json_encode' => [fn (KeyPair $pair): string => (string) json_encode($pair)],
    'serialize' => [fn (KeyPair $pair): string => serialize($pair)],
    'clone' => [fn (KeyPair $pair): string => print_r(clone $pair, true)],
]);

it('refuses to be serialised', function() {
    expect(fn () => serialize(KeyPair::generate()))->toThrow(LogicException::class, 'A key pair cannot be serialised.');
});

it('refuses to be unserialised', function() {
    $payload = 'O:' . strlen(KeyPair::class) . ':"' . KeyPair::class . '":0:{}';

    expect(fn () => unserialize($payload))->toThrow(LogicException::class, 'A key pair cannot be unserialised.');
});

it('refuses to be cloned', function() {
    expect(fn () => clone KeyPair::generate())->toThrow(LogicException::class, 'A key pair cannot be cloned.');
});

it('still signs and exports the secret key it holds', function() {
    $vectors = new Vectors();
    $pair = KeyPair::fromSecretKey($vectors->secretKey);

    expect($pair->secretKeyBase64Url())->toBe($vectors->secretKey)
        ->and(Base64Url::encode($pair->sign((string) $vectors->valid[0]->signedString)))->toBe($vectors->valid[0]->header('Watchkeeper-Signature'))
    ;
});

it('refuses to sign when the held secret is missing', function() {
    $class = new ReflectionClass(KeyPair::class);
    $pair = $class->newInstanceWithoutConstructor();
    $class->getProperty('secretKey')->setValue($pair, new SensitiveParameterValue(''));

    expect(fn () => $pair->sign('m'))->toThrow(LogicException::class, 'Key pair holds no secret key.');
});

it('marks every secret-bearing parameter as sensitive', function(string $method) {
    $parameter = (new ReflectionMethod(KeyPair::class, $method))->getParameters()[0];

    expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
})->with(['__construct', 'fromSeed', 'fromSecretKey']);
