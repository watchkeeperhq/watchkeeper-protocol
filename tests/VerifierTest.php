<?php

declare(strict_types=1);

use watchkeeperhq\protocol\envelope\Base64Url;
use watchkeeperhq\protocol\envelope\Headers;
use watchkeeperhq\protocol\envelope\RejectedRequest;
use watchkeeperhq\protocol\envelope\RejectionReason;
use watchkeeperhq\protocol\envelope\SignedString;
use watchkeeperhq\protocol\envelope\Signer;
use watchkeeperhq\protocol\envelope\Transport;
use watchkeeperhq\protocol\keys\KeyPair;
use watchkeeperhq\protocol\tests\Support\FixedClock;
use watchkeeperhq\protocol\tests\Support\InMemoryRequestIdStore;
use watchkeeperhq\protocol\tests\Support\Rig;
use watchkeeperhq\protocol\tests\Support\SequenceRequestIdGenerator;
use watchkeeperhq\protocol\tests\Support\VectorCase;
use watchkeeperhq\protocol\tests\Support\Vectors;

it('accepts a validly signed request and remembers its request ID for 900 seconds', function() {
    $rig = new Rig();
    $headers = $rig->signed();

    $verified = $rig->verify($headers);

    expect($verified->keyId->value)->toBe($rig->pair->keyId()->value)
        ->and($verified->timestamp)->toBe(Rig::NOW)
        ->and($verified->requestId)->toBe($headers[Headers::REQUEST_ID])
        ->and($rig->store->lastTtl)->toBe(900)
    ;
});

it('accepts header names in any case', function() {
    $rig = new Rig();
    $headers = array_change_key_case($rig->signed(), CASE_UPPER);

    expect($rig->verify($headers)->timestamp)->toBe(Rig::NOW);
});

it('rejects any altered signed field', function(string $field) {
    $rig = new Rig();
    $headers = $rig->signed();
    $args = ['body' => 'body', 'method' => 'POST', 'host' => 'dashboard.example', 'path' => '/api/v1/reports'];

    match ($field) {
        'method' => $args['method'] = 'PUT',
        'host' => $args['host'] = 'evil.example',
        'path' => $args['path'] = '/api/v1/other',
        'body' => $args['body'] = 'bodY',
        'timestamp' => $headers[Headers::TIMESTAMP] = (string) (Rig::NOW + 1),
        'requestId' => $headers[Headers::REQUEST_ID] = Base64Url::encode(str_repeat('c', 16)),
        'signature' => $headers[Headers::SIGNATURE] = Base64Url::encode(str_repeat('d', 64)),
        default => throw new LogicException($field),
    };

    expect(Rig::rejectionOf(fn () => $rig->verify($headers, $args['body'], $args['method'], $args['host'], $args['path'])))
        ->toBe(RejectionReason::BadSignature)
        ->and($rig->store->seen)->toBe([])
    ;
})->with(['method', 'host', 'path', 'body', 'timestamp', 'requestId', 'signature']);

it('rejects an altered key id as unknown', function() {
    $rig = new Rig();
    $headers = $rig->signed();
    $headers[Headers::KEY_ID] = KeyPair::generate()->keyId()->value;

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::UnknownKey);
});

it('rejects a revoked key before any crypto', function() {
    $rig = new Rig(revoked: true);
    $headers = $rig->signed();
    $headers[Headers::SIGNATURE] = 'garbage';

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::KeyRevoked);
});

it('accepts 300 seconds of skew and rejects 301', function(int $offset, bool $accepted) {
    $rig = new Rig();
    $headers = $rig->signed();
    $rig->clock->now = Rig::NOW + $offset;

    if ($accepted) {
        expect($rig->verify($headers)->timestamp)->toBe(Rig::NOW);

        return;
    }

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::TimestampSkew)
        ->and($rig->store->seen)->toBe([])
    ;
})->with([
    'late by 300' => [300, true],
    'early by 300' => [-300, true],
    'late by 301' => [301, false],
    'early by 301' => [-301, false],
]);

it('rejects a replayed request ID', function() {
    $rig = new Rig();
    $headers = $rig->signed();
    $rig->verify($headers);

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::ReplayedRequest);
});

it('rejects an unsupported or missing version before anything else', function(?string $version) {
    $rig = new Rig();
    $headers = $rig->signed();
    unset($headers[Headers::KEY_ID]);

    if ($version === null) {
        unset($headers[Headers::VERSION]);
    } else {
        $headers[Headers::VERSION] = $version;
    }

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::UnsupportedVersion);
})->with(['missing' => [null], 'two' => ['2'], 'padded' => ['01'], 'empty' => ['']]);

it('rejects malformed headers', function(string $header, ?string $value, RejectionReason $reason) {
    $rig = new Rig();
    $headers = $rig->signed();

    if ($value === null) {
        unset($headers[$header]);
    } else {
        $headers[$header] = $value;
    }

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe($reason);
})->with([
    'missing key id' => [Headers::KEY_ID, null, RejectionReason::UnknownKey],
    'malformed key id' => [Headers::KEY_ID, '***', RejectionReason::UnknownKey],
    'missing timestamp' => [Headers::TIMESTAMP, null, RejectionReason::BadSignature],
    'float timestamp' => [Headers::TIMESTAMP, '1.8e9', RejectionReason::BadSignature],
    'negative timestamp' => [Headers::TIMESTAMP, '-1', RejectionReason::BadSignature],
    'padded timestamp' => [Headers::TIMESTAMP, '01800000000', RejectionReason::BadSignature],
    'missing request ID' => [Headers::REQUEST_ID, null, RejectionReason::BadSignature],
    'non-base64url request ID' => [Headers::REQUEST_ID, 'not base64!', RejectionReason::BadSignature],
    'short request ID' => [Headers::REQUEST_ID, 'YWJj', RejectionReason::BadSignature],
    'missing signature' => [Headers::SIGNATURE, null, RejectionReason::BadSignature],
    'non-base64url signature' => [Headers::SIGNATURE, '***', RejectionReason::BadSignature],
    'short signature' => [Headers::SIGNATURE, 'YWJj', RejectionReason::BadSignature],
]);

it('signs the five headers with the current protocol version', function() {
    $rig = new Rig();

    expect($rig->signer->sign('POST', 'dashboard.example', '/api/v1/reports', ''))->toBe([
        Headers::VERSION => '1',
        Headers::KEY_ID => $rig->pair->keyId()->value,
        Headers::TIMESTAMP => (string) Rig::NOW,
        Headers::REQUEST_ID => Base64Url::encode(str_repeat('a', 16)),
        Headers::SIGNATURE => Base64Url::encode($rig->pair->sign(implode("\n", [
            'watchkeeper-v1-request',
            'POST',
            'dashboard.example',
            '/api/v1/reports',
            (string) Rig::NOW,
            Base64Url::encode(str_repeat('a', 16)),
            hash('sha256', ''),
        ]))),
    ]);
});

describe('published vectors', function() {
    $vectors = new Vectors();

    it('reproduces every valid vector when signing', function(VectorCase $case) use ($vectors) {
        $timestamp = (int) $case->header(Headers::TIMESTAMP);
        $requestId = (string) Base64Url::decode($case->header(Headers::REQUEST_ID));
        $signer = new Signer(
            KeyPair::fromSecretKey($vectors->secretKey),
            new FixedClock($timestamp),
            new SequenceRequestIdGenerator([$requestId]),
        );

        $signed = $signer->sign($case->method, $case->host, $case->path, $case->body);

        expect(array_change_key_case($signed))->toBe(array_change_key_case($case->headers));
    })->with(fn () => $vectors->valid);

    it('verifies every valid vector', function(VectorCase $case) use ($vectors) {
        $verified = $vectors->verifierFor($case)->verify($case->method, $case->host, $case->path, $case->headers, $case->body);

        expect($verified->keyId->value)->toBe($vectors->keyId);
    })->with(fn () => $vectors->valid);

    it('follows each request sequence through one verifier and store', function(string $name) use ($vectors) {
        $steps = $vectors->sequences[$name];
        $clock = new FixedClock($steps[0]->now);
        $store = new InMemoryRequestIdStore();
        $verifier = $vectors->verifierFor($steps[0], $clock, $store);
        $outcomes = [];

        foreach ($steps as $step) {
            $clock->now = $step->now;

            try {
                $verifier->verify($step->method, $step->host, $step->path, $step->headers, $step->body);
                $outcomes[] = 'accepted';
            } catch (RejectedRequest $rejected) {
                $outcomes[] = $rejected->reason->value;
            }
        }

        expect($outcomes)->toBe(array_map(fn (VectorCase $step): ?string => $step->reason, $steps));
    })->with(fn () => array_keys($vectors->sequences));

    it('publishes the check order and a replay sequence', function() use ($vectors) {
        expect($vectors->checkOrder)->toHaveCount(9)
            ->and($vectors->sequences)->toHaveKey('replayed request')
            ->and(array_column($vectors->invalid, 'reason'))->toContain(...array_map(fn (RejectionReason $reason): string => $reason->value, [
                RejectionReason::UnknownKey,
                RejectionReason::KeyRevoked,
                RejectionReason::TimestampSkew,
                RejectionReason::BadSignature,
                RejectionReason::UnsupportedVersion,
            ]))
        ;
    });

    it('signs the raw bytes of each line-break vector, so only the line-break check rejects it', function(VectorCase $case) use ($vectors) {
        $naive = implode("\n", [
            'watchkeeper-v1-request',
            strtoupper($case->method),
            strtolower($case->host),
            explode('?', $case->path)[0],
            $case->header(Headers::TIMESTAMP),
            $case->header(Headers::REQUEST_ID),
            hash('sha256', $case->body),
        ]);
        $signature = Base64Url::decode($case->header(Headers::SIGNATURE)) ?: throw new RuntimeException("{$case->name} has no signature");

        expect($naive)->toBe($case->signedString)
            ->and(strpbrk($case->method . $case->host . $case->path, "\r\n"))->not->toBeFalse()
            ->and(sodium_crypto_sign_verify_detached($signature, $naive, $vectors->publicKeyBytes()))->toBeTrue()
            ->and($case->reason)->toBe(RejectionReason::BadSignature->value)
        ;
    })->with(fn () => array_values(array_filter($vectors->invalid, fn (VectorCase $case): bool => $case->signedString !== null)));

    it('rejects every invalid vector with its reason', function(VectorCase $case) use ($vectors) {
        $verifier = $vectors->verifierFor($case);

        expect(Rig::rejectionOf(fn () => $verifier->verify($case->method, $case->host, $case->path, $case->headers, $case->body))->value)
            ->toBe($case->reason)
        ;
    })->with(fn () => $vectors->invalid);
});

it('exposes all eight adopted reason codes', function() {
    expect(array_map(fn (RejectionReason $reason) => $reason->value, RejectionReason::cases()))->toBe([
        'body_too_large',
        'unknown_key',
        'key_revoked',
        'timestamp_skew',
        'replayed_request',
        'bad_signature',
        'malformed_report',
        'unsupported_version',
    ]);
});

it('rejects a timestamp with a trailing newline', function() {
    $rig = new Rig();
    $headers = $rig->signed();
    $headers[Headers::TIMESTAMP] .= "\n";

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::BadSignature);
});

it('rejects line breaks in caller-supplied signed fields', function(string $method, string $host, string $path) {
    $rig = new Rig();

    expect(Rig::rejectionOf(fn () => $rig->verify($rig->signed(), 'body', $method, $host, $path)))
        ->toBe(RejectionReason::BadSignature)
    ;
})->with([
    'method' => ["PO\nST", 'dashboard.example', '/api/v1/reports'],
    'host' => ['POST', "dashboard.example\r", '/api/v1/reports'],
    'path' => ['POST', 'dashboard.example', "/api/v1/reports\n/x"],
]);

it('refuses to build a signed string with line breaks', function(string $method, string $host, string $path, string $requestId) {
    expect(fn () => SignedString::build($method, $host, $path, 1, $requestId, ''))->toThrow(InvalidArgumentException::class);
})->with([
    'method' => ["P\nQ", 'h', '/', 'n'],
    'host' => ['POST', "h\nx", '/', 'n'],
    'path' => ['POST', 'h', "/\r", 'n'],
    'requestId' => ['POST', 'h', '/', "n\n"],
]);

it('rejects duplicate headers that differ only in case', function() {
    $rig = new Rig();
    $headers = $rig->signed();
    $headers['WATCHKEEPER-REQUEST-ID'] = $headers[Headers::REQUEST_ID];

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::BadSignature);
});

it('rejects non-string header values', function() {
    $rig = new Rig();
    $headers = $rig->signed();
    $headers[Headers::REQUEST_ID] = [$headers[Headers::REQUEST_ID]];

    expect(Rig::rejectionOf(fn () => $rig->verify($headers)))->toBe(RejectionReason::BadSignature);
});

it('refuses to sign with a request ID of the wrong length', function() {
    $rig = new Rig();
    $signer = new Signer($rig->pair, $rig->clock, new SequenceRequestIdGenerator(['short']));

    expect(fn () => $signer->sign('POST', 'dashboard.example', '/api/v1/reports', ''))
        ->toThrow(InvalidArgumentException::class, 'Request ID must be 16 bytes.')
    ;
});

it('builds each valid vector signed string byte for byte', function(VectorCase $case) {
    expect(SignedString::build(
        $case->method,
        $case->host,
        $case->path,
        (int) $case->header(Headers::TIMESTAMP),
        $case->header(Headers::REQUEST_ID),
        $case->body,
    ))->toBe($case->signedString);
})->with(fn () => (new Vectors())->valid);

it('ignores headers outside the protocol, including numeric names', function() {
    $rig = new Rig();
    $headers = [...$rig->signed(), 'Content-Type' => 'application/json', 7 => 'x'];

    expect($rig->verify($headers)->timestamp)->toBe(Rig::NOW);
});

it('refuses to sign when the clock is before 1970, and signs at exactly 0', function() {
    $rig = new Rig();
    $before = new Signer($rig->pair, new FixedClock(-1), new SequenceRequestIdGenerator([str_repeat('a', 16)]));
    $epoch = new Signer($rig->pair, new FixedClock(0), new SequenceRequestIdGenerator([str_repeat('a', 16)]));

    expect(fn () => $before->sign('POST', 'dashboard.example', '/api/v1/reports', ''))
        ->toThrow(InvalidArgumentException::class, 'The clock is set before 1970, so no receiver would accept the timestamp.')
        ->and($epoch->sign('POST', 'dashboard.example', '/api/v1/reports', '')[Headers::TIMESTAMP])->toBe('0')
    ;
});

it('refuses a body over the cap itself, before reading any header, and accepts one at the cap', function() {
    $rig = new Rig();
    $atCap = str_repeat('a', Transport::MAX_BODY_BYTES);

    expect(Rig::rejectionOf(fn () => $rig->verify(['not' => ['a', 'string']], $atCap . 'a')))->toBe(RejectionReason::BodyTooLarge)
        ->and($rig->verify($rig->signed($atCap), $atCap)->keyId->value)->toBe($rig->pair->keyId()->value)
    ;
});
