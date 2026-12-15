<?php

declare(strict_types=1);

use Lemmon\Validator\FieldValidator;
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\Validator;

/**
 * Pins the coercion matrix documented in docs/getting-started/core-concepts.md#coercion-reference
 * and llms.txt ("Coercion Matrix"). Every row there has a case here; a change to either side is a
 * change to the 1.0 contract.
 */

/**
 * @return array<string, FieldValidator>
 */
function coercion_matrix_validators(): array
{
    return [
        'string' => Validator::isString()->coerce(),
        'int' => Validator::isInt()->coerce(),
        'float' => Validator::isFloat()->coerce(),
        'bool' => Validator::isBool()->coerce(),
        'array' => Validator::isArray()->coerce(),
        'associative' => Validator::isAssociative()->coerce()->passthrough(),
        'object' => Validator::isObject()->coerce()->passthrough(),
        'instance' => Validator::isInstance(DateTimeImmutable::class)->coerce(),
        // One representative combinator: they all share MixedValidator, whose coerce() is a no-op
        'combinator' => Validator::anyOf([Validator::isInt()->coerce()])->coerce(),
    ];
}

it('converts the documented inputs', function (string $type, mixed $input, mixed $expected) {
    [$valid, $data] = coercion_matrix_validators()[$type]->tryValidate($input);

    expect($valid)->toBeTrue();
    if (is_object($expected)) {
        expect($data)->toEqual($expected);

        return;
    }

    expect($data)->toBe($expected);
})->with([
    // isString(): integers only; '' stays ''
    'string: int' => ['string', 123, '123'],
    'string: negative int' => ['string', -7, '-7'],
    'string: string unchanged' => ['string', 'abc', 'abc'],
    'string: empty string stays' => ['string', '', ''],

    // isInt(): integer-form strings in platform range, surrounding whitespace trimmed; '' and whitespace -> null
    'int: digits' => ['int', '42', 42],
    'int: negative' => ['int', '-7', -7],
    'int: explicit plus' => ['int', '+5', 5],
    'int: leading zeros' => ['int', '007', 7],
    'int: int unchanged' => ['int', 42, 42],
    'int: empty string' => ['int', '', null],
    'int: leading space' => ['int', ' 5', 5],
    'int: trailing space' => ['int', '5 ', 5],
    'int: trailing newline' => ['int', "5\n", 5],
    'int: padded tab and CRLF' => ['int', "\t-7\r\n", -7],
    'int: whitespace only' => ['int', "  \n", null],

    // isFloat(): is_numeric() strings, surrounding whitespace trimmed; '' and whitespace -> null
    'float: decimal' => ['float', '1.5', 1.5],
    'float: leading dot' => ['float', '.5', 0.5],
    'float: exponent' => ['float', '1e3', 1000.0],
    'float: negative' => ['float', '-42.7', -42.7],
    'float: integer-form string' => ['float', '123', 123.0],
    'float: int widens' => ['float', 42, 42.0],
    'float: largest safe int string' => ['float', '9007199254740992', 9_007_199_254_740_992.0],
    'float: smallest safe int string' => ['float', '-9007199254740992', -9_007_199_254_740_992.0],
    'float: float unchanged' => ['float', 1.5, 1.5],
    'float: empty string' => ['float', '', null],
    'float: leading space' => ['float', ' 100.50', 100.5],
    'float: trailing space' => ['float', '1.5 ', 1.5],
    'float: trailing newline' => ['float', "100.50\n", 100.5],
    'float: padded integer-form string' => ['float', " 5\n", 5.0],
    'float: whitespace only' => ['float', ' ', null],

    // isBool(): true/on/1 and false/off/0, case-insensitive, whitespace trimmed, plus the ints 1/0; '' -> null
    'bool: native true' => ['bool', true, true],
    'bool: native false' => ['bool', false, false],
    'bool: true' => ['bool', 'true', true],
    'bool: TRUE' => ['bool', 'TRUE', true],
    'bool: on' => ['bool', 'on', true],
    'bool: string 1' => ['bool', '1', true],
    'bool: int 1' => ['bool', 1, true],
    'bool: false' => ['bool', 'false', false],
    'bool: Off' => ['bool', 'Off', false],
    'bool: string 0' => ['bool', '0', false],
    'bool: int 0' => ['bool', 0, false],
    'bool: empty string' => ['bool', '', null],
    'bool: padded' => ['bool', ' 1', true],
    'bool: trailing space' => ['bool', 'true ', true],
    'bool: trailing newline' => ['bool', "off\n", false],
    'bool: whitespace only' => ['bool', "\t", null],

    // isArray(): sparse lists reindexed, scalars wrapped; '' -> null
    'array: list unchanged' => ['array', ['a', 'b'], ['a', 'b']],
    'array: empty list unchanged' => ['array', [], []],
    'array: sparse list' => ['array', [0 => 'a', 2 => 'c'], ['a', 'c']],
    'array: list starting at 1' => ['array', [1 => 'a', 2 => 'b'], ['a', 'b']],
    'array: numeric-string keys' => ['array', ['3' => 'x', '7' => 'y'], ['x', 'y']],
    'array: string wrapped' => ['array', 'x', ['x']],
    'array: int wrapped' => ['array', 0, [0]],
    'array: float wrapped' => ['array', 1.5, [1.5]],
    'array: bool wrapped' => ['array', false, [false]],
    'array: empty string' => ['array', '', null],

    // isAssociative(): stdClass -> public properties; '' -> null
    'associative: map unchanged' => ['associative', ['a' => 1], ['a' => 1]],
    'associative: empty array' => ['associative', [], []],
    'associative: stdClass' => ['associative', (object) ['a' => 1], ['a' => 1]],
    'associative: empty string' => ['associative', '', null],

    // isObject(): associative arrays and [] -> stdClass; '' -> null
    'object: stdClass unchanged' => ['object', (object) ['a' => 1], (object) ['a' => 1]],
    'object: map' => ['object', ['a' => 1], (object) ['a' => 1]],
    'object: empty array' => ['object', [], new stdClass()],
    'object: empty string' => ['object', '', null],

    // isInstance(): '' -> null only
    'instance: instance unchanged' => [
        'instance',
        new DateTimeImmutable('2026-01-01'),
        new DateTimeImmutable('2026-01-01'),
    ],
    'instance: empty string' => ['instance', '', null],

    // anyOf() etc.: nothing is coerced, the input is returned as given (even when the operand coerces)
    'combinator: empty string stays' => ['combinator', '', ''],
    'combinator: numeric string stays' => ['combinator', '5', '5'],
]);

it('rejects the documented inputs with INVALID_TYPE, leaving them unconverted', function (string $type, mixed $input) {
    [$valid, $data, $errors] = coercion_matrix_validators()[$type]->tryValidate($input);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getCode())->toBe(ValidationCode::INVALID_TYPE);
    // A failed tryValidate() returns the input after coercion; a rejected input is never converted
    expect($data)->toBe($input);
})->with([
    // isString(): booleans and floats are not converted
    'string: true' => ['string', true],
    'string: false' => ['string', false],
    'string: float' => ['string', 1.5],
    'string: whole float' => ['string', 1.0],
    'string: array' => ['string', ['a']],

    // isInt(): no truncation, no floats or booleans; only ASCII whitespace is trimmed
    'int: decimal string' => ['int', '12.5'],
    'int: exponent' => ['int', '1e3'],
    'int: trailing NUL byte' => ['int', "5\0"],
    'int: non-breaking space' => ['int', "\u{00A0}5"],
    'int: inner space' => ['int', '1 000'],
    'int: out of range' => ['int', '99999999999999999999'],
    'int: whole float' => ['int', 5.0],
    'int: true' => ['int', true],
    'int: false' => ['int', false],
    'int: word' => ['int', 'abc'],

    // isFloat(): no non-finite values, nothing beyond +/-2^53 as an integer
    'float: trailing NUL byte' => ['float', "1.5\0"],
    'float: padded overflowing string' => ['float', ' 1e309'],
    'float: padded unsafe integer-form string' => ['float', ' 9007199254740993'],
    'float: overflowing string' => ['float', '1e309'],
    'float: negative overflowing string' => ['float', '-1e309'],
    'float: unsafe integer-form string' => ['float', '9007199254740993'],
    'float: negative unsafe integer-form string' => ['float', '-9007199254740993'],
    'float: unsafe int' => ['float', 9_007_199_254_740_993],
    'float: negative unsafe int' => ['float', -9_007_199_254_740_993],
    'float: true' => ['float', true],
    'float: false' => ['float', false],
    'float: word' => ['float', 'abc'],

    // isBool(): closed vocabulary
    'bool: yes' => ['bool', 'yes'],
    'bool: no' => ['bool', 'no'],
    'bool: 2' => ['bool', 2],
    'bool: float 1.0' => ['bool', 1.0],
    'bool: float 0.0' => ['bool', 0.0],
    'bool: float just below 1' => ['bool', 0.999_999_999_999_999],
    'bool: float just above 1' => ['bool', 1.000_000_000_000_000_2],
    'bool: float 0.5' => ['bool', 0.5],
    'bool: trailing NUL byte' => ['bool', "true\0"],
    'bool: padded yes' => ['bool', ' yes '],
    'bool: array' => ['bool', [true]],

    // isArray(): maps are not lists, objects are not converted
    'array: map' => ['array', ['key1' => 'value1', 'key2' => 'value2']],
    'array: mixed keys' => ['array', [0 => 'a', 'x' => 'b']],
    'array: leading-zero key stays a string' => ['array', ['01' => 'a']],
    'array: stdClass' => ['array', (object) ['a' => 1]],

    // isAssociative() / isObject(): never convert a non-empty list
    'associative: list' => ['associative', ['a', 'b']],
    'associative: scalar' => ['associative', 'x'],
    'object: list' => ['object', ['a', 'b']],
    'object: scalar' => ['object', 'x'],

    // isInstance(): nothing is converted into an object
    'instance: string' => ['instance', '2026-01-01'],
]);

it('rejects native non-finite floats with and without coerce()', function (bool $coerce, float $input) {
    $validator = $coerce ? Validator::isFloat()->coerce() : Validator::isFloat();
    [$valid, , $errors] = $validator->tryValidate($input);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getCode())->toBe(ValidationCode::INVALID_TYPE);
    expect($errors[0]->getParams())->toBe(['expected' => 'float']);
    expect($errors[0]->getMessage())->toBe('Value must be a finite number');
})
    ->with(['without coerce()' => [false], 'with coerce()' => [true]])
    ->with([
        'INF' => [INF],
        '-INF' => [-INF],
        'NAN' => [NAN],
        'json_decode overflow' => [json_decode('1e309')],
    ]);

it('returns the submitted string when a numeric string overflows', function (string $input) {
    [$valid, $data] = Validator::isFloat()->coerce()->tryValidate($input);

    expect($valid)->toBeFalse();
    expect($data)->toBe($input);
})->with(['1e309', '-1e309']);

it('keeps the order of a sparse list when reindexing', function () {
    expect(Validator::isArray()->coerce()->validate([2 => 'b', 0 => 'a']))->toBe(['b', 'a']);
});
