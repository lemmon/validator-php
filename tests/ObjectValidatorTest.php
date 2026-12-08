<?php

declare(strict_types=1);

use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationException;
use Lemmon\Validator\Validator;

it('should validate a stdClass object', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString(),
        'age' => Validator::isInt()->coerce(),
    ]);

    $input = (object) [
        'name' => 'John Doe',
        'age' => '42',
    ];

    $data = $schema->validate($input);

    $expected = new stdClass();
    $expected->name = 'John Doe';
    $expected->age = 42;

    expect($data)->toEqual($expected);
});

it('should include null properties in validated object result', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString()->nullifyEmpty(),
        'age' => Validator::isInt()->coerce()->nullifyEmpty(),
        'active' => Validator::isBool()->coerce(),
    ]);

    $input = (object) [
        'name' => null,
        'age' => null,
        'active' => null,
    ];

    $data = $schema->validate($input);

    // Should include all properties, even if they are null
    expect($data)->toHaveProperty('name', null);
    expect($data)->toHaveProperty('age', null);
    expect($data)->toHaveProperty('active', null);

    // Verify the object structure
    $expected = new stdClass();
    $expected->name = null;
    $expected->age = null;
    $expected->active = null;

    expect($data)->toEqual($expected);
});

it('should coerce an associative array to a stdClass object', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString(),
        'age' => Validator::isInt(),
    ])->coerce();

    $input = [
        'name' => 'Jane Doe',
        'age' => 30,
    ];

    $data = $schema->validate($input);

    $expected = new stdClass();
    $expected->name = 'Jane Doe';
    $expected->age = 30;

    expect($data)->toEqual($expected);
});

it('should fail to validate an associative array when coerce is not enabled', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString(),
    ]);

    $input = ['name' => 'John Doe'];

    try {
        $schema->validate($input);
    } catch (Lemmon\Validator\ValidationException $e) {
        expect($e->getErrors())->toHaveCount(1);
        expect($e->getErrors()[0]->getCode())->toBe('INVALID_TYPE');
        expect($e->getErrors()[0]->getMessage())->toBe('Input must be a stdClass object');
        return;
    }

    $this->fail('ValidationException was not thrown');
});

it('should reject arbitrary objects instead of treating them as stdClass', function () {
    $schema = Validator::isObject();

    expect(fn() => $schema->validate(new DateTimeImmutable()))
        ->toThrow(ValidationException::class, 'Input must be a stdClass object');
});

it('should not coerce a non-empty list to stdClass', function () {
    $schema = Validator::isObject()->coerce();

    expect(fn() => $schema->validate(['first', 'second']))
        ->toThrow(ValidationException::class, 'Input must be a stdClass object');
});

it('should validate a numeric-string schema key without crashing, preserving it as an int path segment', function () {
    $validator = Validator::isObject(['2' => Validator::isString()->minLength(5)]);

    $input = new stdClass();
    $input->{'2'} = 'ab';

    [$valid, , $errors] = $validator->tryValidate($input);

    expect($valid)->toBeFalse();
    expect($errors[0]->getPath())->toBe('2');
    expect($errors[0]->getSegments())->toBe([2]);
});

it('should only include provided fields in result (not all schema fields)', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString(),
        'email' => Validator::isString()->email(),
        'age' => Validator::isInt()->coerce(),
        'city' => Validator::isString(),
        'country' => Validator::isString(),
    ]);

    // Only provide 2 out of 5 schema fields
    $input = (object) [
        'name' => 'John Doe',
        'age' => '30',
    ];

    $data = $schema->validate($input);

    // Result should only contain the 2 provided fields
    $expected = new stdClass();
    $expected->name = 'John Doe';
    $expected->age = 30;

    expect($data)->toEqual($expected);

    // Verify no extra properties
    expect(get_object_vars($data))->toHaveCount(2);
    expect($data)->toHaveProperty('name');
    expect($data)->toHaveProperty('age');
    expect($data)->not->toHaveProperty('email');
    expect($data)->not->toHaveProperty('city');
    expect($data)->not->toHaveProperty('country');
});

it('should include fields with default values even when not provided', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString()->required(),
        'email' => Validator::isString()->email(),
        'age' => Validator::isInt()->default(25),
        'active' => Validator::isBool()->default(true),
        'city' => Validator::isString(), // No default
    ]);

    // Only provide required field
    $input = (object) [
        'name' => 'John Doe',
    ];

    $data = $schema->validate($input);

    // Should include provided field + fields with defaults
    $expected = new stdClass();
    $expected->name = 'John Doe';
    $expected->age = 25; // Default applied
    $expected->active = true; // Default applied

    expect($data)->toEqual($expected);

    // Verify correct properties
    expect(get_object_vars($data))->toHaveCount(3);
    expect($data)->toHaveProperty('name', 'John Doe');
    expect($data)->toHaveProperty('age', 25);
    expect($data)->toHaveProperty('active', true);
    expect($data)->not->toHaveProperty('email'); // Not provided, no default
    expect($data)->not->toHaveProperty('city'); // Not provided, no default
});

it('should still validate required fields even when not provided', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString()->required(),
        'email' => Validator::isString()->email()->required(),
        'age' => Validator::isInt(),
    ]);

    // Missing required email field
    $input = (object) [
        'name' => 'John Doe',
    ];

    expect(fn() => $schema->validate($input))
        ->toThrow(ValidationException::class, 'Value is required');
});

it('should coerce empty string to null for form safety', function () {
    $schema = Validator::isObject()->coerce();

    expect($schema->validate(''))->toBe(null);
});

it('should not run schema defaults for coerced empty string', function () {
    // '' means "no value provided", so the schema (and its field defaults) never runs
    $schema = Validator::isObject([
        'status' => Validator::isString()->default('active'),
    ])->coerce();

    expect($schema->validate(''))->toBe(null);
});

it('should fail required for coerced empty string', function () {
    $schema = Validator::isObject()->coerce()->required();

    $schema->validate('');
})->throws(ValidationException::class, 'Value is required');

it('should reject non-empty strings even with coerce enabled', function () {
    $schema = Validator::isObject()->coerce();

    expect(fn() => $schema->validate('not-empty'))
        ->toThrow(ValidationException::class, 'Input must be a stdClass object');
});

it('should remap output key with outputKey when field is provided', function () {
    $schema = Validator::isObject([
        'service_id' => Validator::isString()->uuid()->outputKey('service'),
        'user_id' => Validator::isString()->uuid()->outputKey('user'),
    ]);

    $input = (object) [
        'service_id' => '550e8400-e29b-41d4-a716-446655440000',
        'user_id' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8',
    ];

    $data = $schema->validate($input);

    expect($data)->toHaveProperty('service', '550e8400-e29b-41d4-a716-446655440000');
    expect($data)->toHaveProperty('user', '6ba7b810-9dad-11d1-80b4-00c04fd430c8');
    expect($data)->not->toHaveProperty('service_id');
    expect($data)->not->toHaveProperty('user_id');
});

it('should preserve undeclared properties when passthrough is enabled', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString()->required(),
    ])->passthrough();

    $input = (object) [
        'name' => 'Ann',
        'metadata' => ['deep' => true],
        'extra' => 1,
    ];

    $data = $schema->validate($input);

    expect($data->name)->toBe('Ann');
    expect($data->metadata)->toBe(['deep' => true]);
    expect($data->extra)->toBe(1);
});

it('should pass through all properties when schema is empty and passthrough is enabled', function () {
    $schema = Validator::isObject([])->passthrough();

    $input = (object) [
        'a' => 1,
        'nested' => ['b' => 2],
    ];

    $data = $schema->validate($input);

    expect($data->a)->toBe(1);
    expect($data->nested)->toBe(['b' => 2]);
});

it('should not let passthrough overwrite outputKey targets', function () {
    $schema = Validator::isObject([
        'service_id' => Validator::isString()->uuid()->outputKey('service'),
    ])->passthrough();

    $input = (object) [
        'service_id' => '550e8400-e29b-41d4-a716-446655440000',
        'service' => 'unvalidated-should-not-win',
    ];

    $data = $schema->validate($input);

    expect($data->service)->toBe('550e8400-e29b-41d4-a716-446655440000');
});

it('should reject undeclared properties when strict is enabled', function () {
    $schema = Validator::isObject([
        'auto_update' => Validator::isBool(),
    ])->strict();

    [$valid, , $errors] = $schema->tryValidate((object) ['auto_update' => true, 'auto_updat' => true]);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getSegments())->toBe(['auto_updat']);
    expect($errors[0]->getCode())->toBe(ValidationCode::UNRECOGNIZED_KEY);
    expect($errors[0]->getParams())->toBe(['key' => 'auto_updat']);
});

it('should accept declared properties when strict is enabled', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString()->required(),
    ])->strict();

    $data = $schema->validate((object) ['name' => 'Ann']);

    expect(get_object_vars($data))->toBe(['name' => 'Ann']);
});

it('should aggregate strict errors with property errors', function () {
    $schema = Validator::isObject([
        'age' => Validator::isInt(),
    ])->strict();

    [, , $errors] = $schema->tryValidate((object) ['age' => 'old', 'extra' => 1]);

    $byPath = [];
    foreach ($errors as $error) {
        $byPath[$error->getPath()] = $error->getCode();
    }
    expect($byPath)->toBe([
        'age' => ValidationCode::INVALID_TYPE,
        'extra' => ValidationCode::UNRECOGNIZED_KEY,
    ]);
});

it('should treat numeric property names as declared in strict mode', function () {
    $schema = Validator::isObject([
        '2' => Validator::isString(),
    ])->strict();

    [$valid] = $schema->tryValidate((object) ['2' => 'two']);
    [, , $errors] = $schema->tryValidate((object) ['3' => 'three']);

    expect($valid)->toBeTrue();
    expect($errors[0]->getSegments())->toBe([3]);
});

it('should check coerced associative arrays in strict mode', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString(),
    ])->coerce()->strict();

    [, , $errors] = $schema->tryValidate(['name' => 'Ann', 'extra' => 1]);

    expect($errors)->toHaveCount(1);
    expect($errors[0]->getSegments())->toBe(['extra']);
});

it('should let the last of strict and passthrough win for objects', function () {
    $passthroughLast = Validator::isObject([])->strict()->passthrough();
    expect(get_object_vars($passthroughLast->validate((object) ['extra' => 1])))->toBe(['extra' => 1]);

    $strictLast = Validator::isObject([])->passthrough()->strict();
    expect(fn() => $strictLast->validate((object) ['extra' => 1]))->toThrow(ValidationException::class);
});

it('should not mutate shared field validators when using coerceAll', function () {
    $shared = Validator::isInt();
    $withCoerceAll = Validator::isObject([
        'n' => $shared,
    ])->coerceAll();
    $withoutCoerceAll = Validator::isObject([
        'n' => $shared,
    ]);

    $coercedInput = (object) ['n' => '7'];
    expect($withCoerceAll->validate($coercedInput))->toEqual((object) ['n' => 7]);
    expect(fn() => $withoutCoerceAll->validate($coercedInput))->toThrow(ValidationException::class);
});

it('should preserve coerceAll behavior when cloning an object schema', function () {
    $original = Validator::isObject([
        'n' => Validator::isInt(),
    ])->coerceAll();
    $copy = $original->clone();

    expect($copy->validate((object) ['n' => '2']))->toEqual((object) ['n' => 2]);
});

it('should recursively coerce nested object schemas with coerceAll', function () {
    $schema = Validator::isObject([
        'age' => Validator::isInt(),
        'settings' => Validator::isObject([
            'retries' => Validator::isInt(),
            'active' => Validator::isBool(),
        ]),
    ])->coerceAll();

    $result = $schema->validate((object) [
        'age' => '25',
        'settings' => (object) [
            'retries' => '3',
            'active' => 'true',
        ],
    ]);

    expect($result->age)->toBe(25);
    expect($result->settings->retries)->toBe(3);
    expect($result->settings->active)->toBe(true);
});

it('should coerce top-level associative array input when coerceAll is enabled', function () {
    $schema = Validator::isObject([
        'name' => Validator::isString(),
    ])->coerceAll();

    $result = $schema->validate(['name' => 'Alice']);
    expect($result)->toEqual((object) ['name' => 'Alice']);
});

it('should snapshot schema validators so later mutations do not leak', function () {
    $shared = Validator::isInt()->min(10);
    $schema = Validator::isObject(['n' => $shared]);

    $shared->min(100);

    $result = $schema->validate((object) ['n' => 50]);
    expect($result->n)->toBe(50);
});

it('should treat non-public and uninitialized properties of stdClass subclasses as missing', function () {
    $input = new class extends \stdClass {
        public string $name = 'Ann';
        public string $unset;
        protected int $internal = 1;
        private string $secret = 'hidden';
    };

    $result = Validator::isObject([
        'name' => Validator::isString(),
        'unset' => Validator::isString(),
        'internal' => Validator::isInt()->default(0),
        'secret' => Validator::isString(),
    ])->validate($input);

    expect($result)->toEqual((object) ['name' => 'Ann', 'internal' => 0]);
});

it('should drop an undeclared key starting with a NUL byte under passthrough() instead of crashing', function () {
    $input = json_decode('{"\u0000abc":1,"name":"x"}', true);

    $result = Validator::isObject(['name' => Validator::isString()])->coerce()->passthrough()->validate($input);

    expect($result)->toEqual((object) ['name' => 'x']);
});
