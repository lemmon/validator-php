<?php

declare(strict_types=1);

use Lemmon\Validator\FieldValidator;
use Lemmon\Validator\IntValidator;
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\Validator;

it('replaces the type-check message and keeps the code and expected type', function (
    Closure $factory,
    mixed $input,
    string $expected,
) {
    /** @var FieldValidator $validator */
    $validator = $factory('Wrong kind of value');
    [$valid, , $errors] = $validator->tryValidate($input);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getCode())->toBe(ValidationCode::INVALID_TYPE);
    expect($errors[0]->getMessage())->toBe('Wrong kind of value');
    expect($errors[0]->getParams())->toBe(['expected' => $expected]);
})->with([
    'string' => [Validator::isString(...), 5, 'string'],
    'int' => [Validator::isInt(...), '5', 'int'],
    'float' => [Validator::isFloat(...), 'abc', 'float'],
    'float: non-finite' => [Validator::isFloat(...), INF, 'float'],
    'float: unsafe int' => [Validator::isFloat(...), PHP_INT_MAX, 'float'],
    'bool' => [Validator::isBool(...), 'yes', 'bool'],
    'array: scalar' => [Validator::isArray(...), 'x', 'list'],
    'array: map' => [Validator::isArray(...), ['a' => 1], 'list'],
    'associative' => [static fn(string $m) => Validator::isAssociative([], $m), ['a', 'b'], 'map'],
    'object' => [static fn(string $m) => Validator::isObject([], $m), [1], 'object'],
    'instance' => [
        static fn(string $m) => Validator::isInstance(DateTimeImmutable::class, $m),
        '2026-01-01',
        DateTimeImmutable::class,
    ],
]);

it('uses neutral default messages', function (FieldValidator $validator, mixed $input, string $message) {
    [, , $errors] = $validator->tryValidate($input);

    expect($errors[0]->getMessage())->toBe($message);
})->with([
    'array' => [Validator::isArray(), ['a' => 1], 'Value must be a list'],
    'associative' => [Validator::isAssociative(), [1], 'Value must be an object'],
    'object' => [Validator::isObject(), [1], 'Value must be an object'],
    'float' => [Validator::isFloat(), 'abc', 'Value must be a number'],
    'float: non-finite' => [Validator::isFloat(), NAN, 'Value must be a finite number'],
]);

it('takes the message as a named argument', function () {
    $validator = Validator::isObject(message: 'Request body must be a JSON object');

    expect($validator->tryValidate('x')[2][0]->getMessage())->toBe('Request body must be a JSON object');
});

it('leaves other errors untouched', function () {
    $validator = Validator::isInt('Enter a whole number')->min(10)->required();

    [, , $errors] = $validator->tryValidate(5);
    expect($errors[0]->getCode())->toBe(ValidationCode::NUMBER_TOO_SMALL);
    expect($errors[0]->getMessage())->not->toBe('Enter a whole number');

    [, , $errors] = $validator->tryValidate(null);
    expect($errors[0]->getCode())->toBe(ValidationCode::REQUIRED);
});

it('applies only to its own validator, not to nested fields or items', function () {
    $schema = Validator::isObject([
        'age' => Validator::isInt(),
        'tags' => Validator::isArray()->items(Validator::isString()),
    ], 'Body must be an object');

    [, , $errors] = $schema->tryValidate((object) ['age' => 'x', 'tags' => [1]]);

    expect(array_map(static fn($e) => [$e->getPath(), $e->getMessage()], $errors))->toBe([
        ['age',    'Value must be an integer'],
        ['tags.0', 'Value must be a string'],
    ]);

    [, , $errors] = $schema->tryValidate('x');
    expect($errors[0]->getMessage())->toBe('Body must be an object');
});

it('is kept by clone() and coerceAll()', function () {
    $field = Validator::isInt('Enter a whole number');
    $schema = Validator::isAssociative(['age' => $field])->coerceAll();

    expect($field->clone()->tryValidate('x')[2][0]->getMessage())->toBe('Enter a whole number');
    expect($schema->tryValidate(['age' => 'x'])[2][0]->getMessage())->toBe('Enter a whole number');
});

it('reaches a subclass through its constructor', function () {
    $validator = new class('Enter a quantity') extends IntValidator {};

    expect($validator->tryValidate('x')[2][0]->getMessage())->toBe('Enter a quantity');
});

it('fills in the {expected} placeholder', function () {
    expect(Validator::isInt('Expected {expected}')->tryValidate('x')[2][0]->getMessage())->toBe('Expected int');
});
