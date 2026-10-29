<?php

declare(strict_types=1);

it('is MIT licensed in the manifest and the licence file', function() {
    /** @var array{license: string} $manifest */
    $manifest = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
    $licence = (string) file_get_contents(__DIR__ . '/../LICENSE');

    expect($manifest['license'])->toBe('MIT')
        ->and($licence)->toStartWith("MIT License\n\nCopyright (c) 2026 Mike Stephens\n")
    ;
});
