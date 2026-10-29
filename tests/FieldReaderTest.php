<?php

declare(strict_types=1);

use watchkeeperhq\protocol\Envelope\RejectedRequest;
use watchkeeperhq\protocol\Envelope\RejectionReason;
use watchkeeperhq\protocol\Schema\Edition;
use watchkeeperhq\protocol\Schema\FieldReader;

function fieldRejection(Closure $read): ?RejectionReason
{
    try {
        $read(new FieldReader());
    } catch (RejectedRequest $rejected) {
        return $rejected->reason;
    }

    return null;
}

it('reads an object with exactly its known keys and counts the rest', function() {
    $reader = new FieldReader();

    expect($reader->object(['a' => 1, 'b' => null, 'x' => 2, 'y' => 3], ['a', 'b']))->toBe(['a' => 1, 'b' => null])
        ->and($reader->droppedKeys())->toBe(2)
        ->and($reader->object([], []))->toBe([])
        ->and($reader->droppedKeys())->toBe(2)
    ;
});

it('accumulates dropped keys across objects', function() {
    $reader = new FieldReader();
    $reader->object(['a' => 1, 'x' => 1], ['a']);
    $reader->object(['b' => 1, 'y' => 1, 'z' => 1], ['b']);

    expect($reader->droppedKeys())->toBe(3);
});

it('accepts values on each side of every bound', function(Closure $read, mixed $expected) {
    expect($read(new FieldReader()))->toBe($expected);
})->with([
    'list at the cap' => [fn (FieldReader $r) => $r->list([1, 2], 2), [1, 2]],
    'empty list' => [fn (FieldReader $r) => $r->list([]), []],
    'string at the length cap' => [fn (FieldReader $r) => $r->string(str_repeat('a', 255), '/^a+$/D'), str_repeat('a', 255)],
    'int at min' => [fn (FieldReader $r) => $r->int(5, 5, 6), 5],
    'int at max' => [fn (FieldReader $r) => $r->int(6, 5, 6), 6],
    'int zero by default' => [fn (FieldReader $r) => $r->int(0), 0],
    'int at the count cap' => [fn (FieldReader $r) => $r->int(2147483647), 2147483647],
    'false' => [fn (FieldReader $r) => $r->bool(false), false],
    'true' => [fn (FieldReader $r) => $r->bool(true), true],
    'enum' => [fn (FieldReader $r) => $r->enum('team', Edition::class), Edition::Team],
    'null passes through' => [fn (FieldReader $r) => $r->nullable(null, $r->bool(...)), null],
    'value is read' => [fn (FieldReader $r) => $r->nullable(true, $r->bool(...)), true],
]);

it('rejects each check on its own', function(Closure $read) {
    expect(fieldRejection($read))->toBe(RejectionReason::MalformedReport);
})->with([
    'object from scalar' => [fn (FieldReader $r) => $r->object('a', [])],
    'object from list' => [fn (FieldReader $r) => $r->object([1], [])],
    'object missing key' => [fn (FieldReader $r) => $r->object(['a' => 1], ['a', 'b'])],
    'list from scalar' => [fn (FieldReader $r) => $r->list('a')],
    'list from map' => [fn (FieldReader $r) => $r->list(['a' => 1])],
    'list over cap' => [fn (FieldReader $r) => $r->list([1, 2, 3], 2)],
    'list over default cap' => [fn (FieldReader $r) => $r->list(array_fill(0, 501, 1))],
    'string from int' => [fn (FieldReader $r) => $r->string(1, '/^1$/D')],
    'string over length cap' => [fn (FieldReader $r) => $r->string(str_repeat('a', 256), '/^a+$/D')],
    'string off pattern' => [fn (FieldReader $r) => $r->string('b', '/^a$/D')],
    'bool from int' => [fn (FieldReader $r) => $r->bool(1)],
    'int from float' => [fn (FieldReader $r) => $r->int(1.0)],
    'int below min' => [fn (FieldReader $r) => $r->int(4, 5, 6)],
    'int above max' => [fn (FieldReader $r) => $r->int(7, 5, 6)],
    'int negative by default' => [fn (FieldReader $r) => $r->int(-1)],
    'int over the count cap' => [fn (FieldReader $r) => $r->int(2147483648)],
    'enum from int' => [fn (FieldReader $r) => $r->enum(1, Edition::class)],
    'enum unknown' => [fn (FieldReader $r) => $r->enum('free', Edition::class)],
]);
