<?php

declare(strict_types=1);

use Lemmon\Tests\Fixtures\ColorEnum;
use Lemmon\Tests\Fixtures\PriorityEnum;
use Lemmon\Tests\Fixtures\StatusEnum;
use Lemmon\Validator\AssociativeValidator;
use Lemmon\Validator\FieldValidator;
use Lemmon\Validator\MixedValidator;
use Lemmon\Validator\StringValidator;
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationException;
use Lemmon\Validator\Validator;

it('should apply single transformation after validation', function () {
    $validator = Validator::isString()->transform('trim');

    $result = $validator->validate('  hello  ');
    expect($result)->toBe('hello');
});

it('should apply multiple transformations in sequence', function () {
    $validator = Validator::isString()->transform('trim')->transform('strtoupper');

    $result = $validator->validate('  hello world  ');
    expect($result)->toBe('HELLO WORLD');
});

it('should apply transformations using pipe method', function () {
    $validator = Validator::isString()->pipe('trim', 'strtolower', ucfirst(...));

    $result = $validator->validate('  HELLO WORLD  ');
    expect($result)->toBe('Hello world');
});

it('should skip pipe transformations on null values', function () {
    $validator = Validator::isString()->pipe('trim');

    $result = $validator->validate(null);
    expect($result)->toBeNull();
});

it('should skip transform on null values by default', function () {
    $validator = Validator::isString()->transform(strtoupper(...));

    $result = $validator->validate(null);
    expect($result)->toBeNull();
});

it('should execute transform on null values when skipNull is false', function () {
    $validator = Validator::isString()->transform(
        fn($value) => $value ?? 'fallback',
        skipNull: false,
    );

    $result = $validator->validate(null);
    expect($result)->toBe('fallback');
});

it('should apply transformations with custom functions', function () {
    $validator = Validator::isInt()
        ->coerce()
        ->transform(fn($v) => $v * 2)
        ->transform(fn($v) => $v + 10);

    $result = $validator->validate('5');
    expect($result)->toBe(20);
});

it('should apply transformations after all validations pass', function () {
    $validator = Validator::isString()
        ->minLength(3)
        ->maxLength(10)
        ->transform('strtoupper');

    $result = $validator->validate('hello');
    expect($result)->toBe('HELLO');
});

it('should not apply transformations when validation fails', function () {
    $validator = Validator::isString()->minLength(10)->transform('strtoupper');

    [$valid, $data, $errors] = $validator->tryValidate('short');

    expect($valid)->toBe(false);
    expect($data)->toBe('short'); // Original value, not transformed
    expect(array_map(fn($e) => $e->getMessage(), $errors))->toContain('Value must be at least 10 characters long');
});

it('should work with array transformations', function () {
    $validator = Validator::isArray()
        ->filterEmpty()
        ->transform(fn($v) => array_map('strtoupper', $v));

    $result = $validator->validate(['hello', '', 'world', null]);
    expect($result)->toBe(['HELLO', 'WORLD']);
});

it('should handle transformation exceptions gracefully', function () {
    $validator = Validator::isString()->transform(function ($v) {
        throw new Exception('Transformation failed');
    });

    expect(fn() => $validator->validate('test'))
        ->toThrow(Exception::class, 'Transformation failed');
});

dataset('rules handed the wrong type by a transform()', [
    'built-in min() after int to string' => [fn() => Validator::isInt()->transform(fn() => 'oops')->min(5), 10],
    'built-in minLength() after string to int' => [
        fn() => Validator::isString()
            ->transform(fn() => 123)
            ->minLength(2),
        'hi',
    ],
    'built-in port() after int to string' => [
        fn() => Validator::isInt()
            ->transform(fn() => 'oops')
            ->port(),
        80,
    ],
    'typed satisfies()' => [
        fn() => Validator::isString()
            ->transform('strlen')
            ->satisfies(static fn(string $v): bool => true),
        'abc',
    ],
    'satisfies() typed with a true/false union' => [
        fn() => Validator::isString()
            ->transform(fn() => 123)
            ->satisfies(static fn(string|false $v): bool => true),
        'hi',
    ],
    'satisfies() typed with a class-name union' => [
        fn() => Validator::isString()
            ->transform(fn() => 123)
            ->satisfies(static fn(string|\stdClass $v): bool => true),
        'hi',
    ],
    'clampToRange()' => [
        fn() => Validator::isInt()
            ->transform(fn() => '50')
            ->clampToRange(0, 100),
        5,
    ],
    'invokable anonymous class' => [
        fn() => Validator::isString()->satisfies(new class {
            public function __invoke(int $value): bool
            {
                return true;
            }
        }),
        'abc',
    ],
    'fluent method on an anonymous subclass' => [
        fn() => (new class extends StringValidator {
            public function slug(): static
            {
                return $this->satisfies(static fn(string $s): bool => true);
            }
        })
            ->transform(fn(string $s) => 5)
            ->slug(),
        'abc',
    ],
]);

it('should let a TypeError propagate when a rule receives a value of the wrong type', function (
    FieldValidator $validator,
    mixed $input,
) {
    // A schema bug, not bad input: never reported as INVALID_TYPE.
    expect(fn() => $validator->tryValidate($input))->toThrow(\TypeError::class);
})->with('rules handed the wrong type by a transform()');

it('should still let a TypeError from inside a user satisfies() callable escape', function () {
    $validator = Validator::isString()->satisfies(function (string $value): bool {
        $needsInt = static fn(int $n): int => $n;
        $needsInt($value); // programmer bug unrelated to the rule's own $value type

        return true;
    });

    expect(fn() => $validator->tryValidate('hello'))->toThrow(\TypeError::class);
});

it('should still let a satisfies() rule\'s own return-type violation escape', function () {
    // Programmer bug: violates the rule's own `: bool` return type.
    $validator = Validator::isString()->satisfies(static fn(string $value): bool => 'yes');

    expect(fn() => $validator->tryValidate('hello'))->toThrow(\TypeError::class, 'Return value must be of type bool');
});

it('should still let an ArgumentCountError from a satisfies() rule escape', function () {
    $validator = Validator::isString()->satisfies(
        static fn(string $value, string $key, mixed $input, string $fourthRequired): bool => true,
    );

    expect(fn() => $validator->tryValidate('hello'))->toThrow(\ArgumentCountError::class);
});

it('should still let a type mismatch on a satisfies() rule\'s $key parameter escape', function () {
    // Rule-definition bug: $key is always a string, never an int.
    $validator = Validator::isString()->satisfies(static fn(string $value, int $key): bool => true);

    expect(fn() => $validator->tryValidate('hi'))->toThrow(\TypeError::class, 'Argument #2');
});

it(
    'should still let a type mismatch on a satisfies() rule\'s $input parameter escape',
    function () {
        // Rule-definition bug: $input is mixed (often null at the root), never strictly an int.
        $validator = Validator::isString()->satisfies(static fn(string $value, string $key, int $input): bool => true);

        expect(fn() => $validator->tryValidate('hi'))->toThrow(\TypeError::class, 'Argument #3');
    },
);

it('should still invoke a satisfies() rule typed with true/false in a union when the value matches', function () {
    $validator = Validator::isString()->satisfies(static fn(string|false $value): bool => $value !== false);

    expect($validator->tryValidate('hi'))->toMatchArray([true, 'hi', []]);
});

it('should invoke a satisfies() rule typed with true/false in a union when the value is exactly false', function () {
    $validator = Validator::isString()
        ->transform(fn() => false)
        ->satisfies(static fn(string|false $value): bool => $value === false);

    expect($validator->tryValidate('hi'))->toMatchArray([true, false, []]);
});

it('should invoke a satisfies() rule typed with true/false in a union when the value is exactly true', function () {
    $validator = Validator::isString()
        ->transform(fn() => true)
        ->satisfies(static fn(string|true $value): bool => $value === true);

    expect($validator->tryValidate('hi'))->toMatchArray([true, true, []]);
});

it('should still invoke a satisfies() rule typed with a class name in a union when the value is an instance', function () {
    $validator = Validator::isString()
        ->transform(fn() => new stdClass())
        ->satisfies(static fn(string|\stdClass $value): bool => true);

    [$valid, $data] = $validator->tryValidate('hi');

    expect($valid)->toBeTrue();
    expect($data)->toBeInstanceOf(stdClass::class);
});

// Type-aware transformation tests
it('should maintain indexed array structure with pipe operations', function () {
    $validator = Validator::isArray()->pipe('array_unique');

    $result = $validator->validate(['a', 'b', 'a', 'c']);

    expect($result)->toBe(['a', 'b', 'c']);
    expect(array_keys($result))->toBe([0, 1, 2]); // Properly reindexed
});

it('should preserve associative array keys with pipe operations', function () {
    $validator = Validator::isAssociative(['name' => Validator::isString()])->pipe(
        array_filter(...),
    );

    $result = $validator->validate(['name' => 'John', 'empty' => '']);

    expect($result)->toBe(['name' => 'John']); // Keys preserved
});

it('should handle type transitions from array to string', function () {
    $validator = Validator::isArray()
        ->pipe('array_unique', 'array_reverse')
        ->transform(fn($v) => implode(',', $v))
        ->pipe('trim', 'strtoupper');

    $result = $validator->validate(['a', 'b', 'a', 'c']);

    expect($result)->toBe('C,B,A');
});

it('should handle type transitions from string to array to int', function () {
    $validator = Validator::isString()
        ->pipe('trim')
        ->transform(fn($v) => explode(',', $v))
        ->pipe('array_unique')
        ->transform('count');

    $result = $validator->validate('  a,b,a,c  ');

    expect($result)->toBe(3);
});

it('should handle complex multi-type transformation chains', function () {
    $validator = Validator::isArray()
        ->pipe('array_unique', 'array_reverse') // Array operations
        ->transform(fn($v) => implode(',', $v)) // Array → String
        ->pipe('trim', 'strtoupper') // String operations
        ->transform('strlen') // String → Int
        ->transform(fn($v) => $v * 2); // Int operations

    $result = $validator->validate(['a', 'b', 'a']);

    expect($result)->toBe(6); // Length of "B,A" (3) * 2
});

it('should handle array pipe operations that break indexing', function () {
    // Test multiple array operations that would break indexing
    $validator = Validator::isArray()->pipe(
        fn($v) => array_filter($v, fn($item) => $item !== 'remove'),
        'array_unique',
        'array_reverse',
    );

    $result = $validator->validate(['a', 'remove', 'b', 'a', 'c']);

    expect($result)->toBe(['c', 'b', 'a']); // Filtered, uniqued, reversed, reindexed
    expect(array_keys($result))->toBe([0, 1, 2]); // Properly indexed
});

it('should handle mixed pipe and transform operations', function () {
    $validator = Validator::isString()
        ->pipe('trim') // String operation
        ->transform(str_split(...)) // String → Array
        ->pipe('array_unique', 'array_reverse') // Array operations
        ->transform(fn($v) => implode('', $v)) // Array → String
        ->pipe('strtoupper'); // String operation

    $result = $validator->validate('  hello  ');

    expect($result)->toBe('OLEH'); // Unique chars of "hello" reversed and uppercased
});

it('should work with numeric type transitions', function () {
    $validator = Validator::isString()
        ->transform(fn($v) => (int) $v) // String → Int
        ->pipe(abs(...)) // Int operation
        ->transform(fn($v) => (float) $v) // Int → Float
        ->pipe(fn($v) => $v * 1.5); // Float operation

    $result = $validator->validate('-10');

    expect($result)->toBe(15.0); // abs(-10) * 1.5
});

it('should throw a validation exception with a generic message for standalone validators', function () {
    try {
        Validator::isString()->validate(123);
    } catch (Lemmon\Validator\ValidationException $e) {
        expect($e->getErrors())->toHaveCount(1);
        expect($e->getErrors()[0]->getCode())->toBe('INVALID_TYPE');
        expect($e->getErrors()[0]->getMessage())->toBe('Value must be a string');
    }
});

it('should return a result tuple for standalone validators', function () {
    [$valid, $data, $errors] = Validator::isString()->tryValidate('hello');
    expect($valid)->toBe(true);
    expect($data)->toBe('hello');
    expect($errors)->toBe([]);

    [$valid, $data, $errors] = Validator::isString()->tryValidate(123);
    expect($valid)->toBe(false);
    expect($data)->toBe(123);
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getMessage())->toBe('Value must be a string');
    expect($errors[0]->getCode())->toBe('INVALID_TYPE');
    expect($errors[0]->getPath())->toBe('');
});

it('should clone validators without sharing pipeline state', function () {
    $original = Validator::isString()
        ->transform(fn($v) => explode(',', trim($v))) // String → Array
        ->pipe('array_reverse') // Array operations use current type
        ->transform(fn($v) => implode('-', $v)); // Array → String

    $clone = $original->clone();

    expect($clone->validate('a,b,c'))->toBe('c-b-a');
    expect($original->validate('a,b,c'))->toBe('c-b-a'); // Original validates independently
});

it('should reindex pipe() results the same way on every run', function () {
    $validator = Validator::isArray()
        ->pipe(fn($value) => [5 => count($value)])
        ->satisfies(static fn($value) => array_is_list($value), 'Validator must still see a list')
        ->transform(static fn($value) => implode(',', $value));

    expect($validator->validate([1]))->toBe('1');
    expect($validator->validate([1]))->toBe('1');
});

it('should reindex pipe() results the same way in clones', function () {
    $original = Validator::isArray()
        ->pipe(fn($value) => [5 => count($value)])
        ->satisfies(static fn($value) => array_is_list($value), 'Validator must still see a list')
        ->transform(static fn($value) => implode(',', $value));

    expect($original->validate([1]))->toBe('1');

    $clone = $original->clone();

    expect($clone->validate([1]))->toBe('1');
    expect($original->validate([1]))->toBe('1'); // Original still works after the clone runs
});

it('should clone a validator with in() without triggering warnings', function () {
    $original = Validator::isInt()->in([1, 2, 3]);
    $copy = $original->clone();

    expect($copy->validate(2))->toBe(2);
    expect(fn() => $copy->validate(4))->toThrow(ValidationException::class);
});

it('should clone a validator with enum() without triggering warnings', function () {
    $original = Validator::isString()->enum(StatusEnum::class);
    $copy = $original->clone();

    expect($copy->validate('active'))->toBe('active');
    expect(fn() => $copy->validate('unknown'))->toThrow(ValidationException::class);
});

it('should not leak mutations to a FieldValidator captured by satisfies()', function () {
    $rule = Validator::isInt()->min(1)->max(10);
    $field = Validator::isInt()->satisfies($rule);

    // Mutate the original rule after capture
    $rule->max(2);

    // The field should still use the original max(10), not max(2)
    expect($field->validate(5))->toBe(5);
});

it('should not leak mutations to FieldValidators captured by satisfiesAll()', function () {
    $minRule = Validator::isInt()->min(1);
    $field = Validator::isInt()->satisfiesAll([$minRule], 'All must pass');

    $minRule->min(100);

    expect($field->validate(5))->toBe(5);
});

it('should not leak mutations to FieldValidators captured by satisfiesAny()', function () {
    $rule = Validator::isInt()->max(10);
    $field = Validator::isInt()->satisfiesAny([$rule], 'Any must pass');

    $rule->max(1);

    expect($field->validate(5))->toBe(5);
});

it('should not leak mutations to FieldValidators captured by satisfiesNone()', function () {
    $rule = Validator::isInt()->min(100);
    $field = Validator::isInt()->satisfiesNone([$rule], 'None must pass');

    // Lowering min to 1 would make 5 pass the inner rule, which should fail satisfiesNone
    $rule->min(1);

    expect($field->validate(5))->toBe(5);
});

it('should return scalar and flat array defaults by value without sharing', function () {
    $validator = Validator::isString()->default('fallback');
    expect($validator->validate(null))->toBe('fallback');
    expect($validator->validate(null))->toBe('fallback');

    $arrayValidator = Validator::isArray()->default([1, 2]);
    $first = $arrayValidator->validate(null);
    $first[] = 3;
    expect($arrayValidator->validate(null))->toBe([1, 2]);
});

it('should share nested objects inside array defaults by handle', function () {
    $nested = (object) ['x' => 1];
    $validator = Validator::isArray()->default([$nested]);

    $first = $validator->validate(null);
    $first[0]->x = 999;

    $second = $validator->validate(null);
    expect($second[0]->x)->toBe(999);
});

it('should share object defaults by handle (use defaultUsing for isolation)', function () {
    $validator = Validator::isObject()->default((object) ['x' => 1]);

    $first = $validator->validate(null);
    $second = $validator->validate(null);

    expect($first)->toBe($second);
});

it('should create fresh mutable object defaults across validations with defaultUsing()', function () {
    $validator = Validator::isObject()->defaultUsing(static fn() => new class() {
        public object $child;

        public function __construct()
        {
            $this->child = (object) ['x' => 1];
        }
    });

    $first = $validator->validate(null);
    $first->child->x = 999;

    $second = $validator->validate(null);
    expect($second->child->x)->toBe(1);
});

it('should create fresh mutable object defaults across clones with defaultUsing()', function () {
    $original = Validator::isObject()->defaultUsing(static fn() => new class() {
        public object $child;

        public function __construct()
        {
            $this->child = (object) ['x' => 1];
        }
    });
    $copy = $original->clone();

    $fromOriginal = $original->validate(null);
    $fromOriginal->child->x = 999;

    $fromCopy = $copy->validate(null);
    expect($fromCopy->child->x)->toBe(1);
});

it('should clone validators with satisfies() FieldValidator operands without sharing state', function () {
    $inner = Validator::isArray()
        ->pipe(fn($value) => [5 => count($value)])
        ->satisfies(static fn($value) => array_is_list($value), 'Inner validator must still see a list')
        ->transform(static fn($value) => implode(',', $value));

    $original = Validator::isArray()->satisfies($inner, 'Outer validator failed');
    $copy = $original->clone();

    expect($copy->validate([1]))->toBe([1]);
    expect($original->validate([1]))->toBe([1]);
});

it('should reuse satisfies() FieldValidator operands across repeated validations', function () {
    $inner = Validator::isArray()
        ->pipe(fn($value) => [5 => count($value)])
        ->satisfies(static fn($value) => array_is_list($value), 'Inner validator must still see a list')
        ->transform(static fn($value) => implode(',', $value));

    $outer = Validator::isArray()->satisfies($inner, 'Outer validator failed');

    expect($outer->validate([1]))->toBe([1]);
    expect($outer->validate([1]))->toBe([1]);
});

it('should deep clone nested schemas for associative validators', function () {
    $original = Validator::isAssociative([
        'nickname' => Validator::isString(),
    ]);

    $clone = $original->clone();

    $schemaProperty = new ReflectionProperty($clone, 'schema');
    $cloneSchema = $schemaProperty->getValue($clone);

    $cloneSchema['nickname']->default('buddy');

    $originalSchemaProperty = new ReflectionProperty($original, 'schema');
    $originalSchema = $originalSchemaProperty->getValue($original);

    expect($cloneSchema['nickname'])->not->toBe($originalSchema['nickname']); // No shared instances

    expect($original->validate([]))->toBe([]);
    expect($clone->validate([]))->toBe(['nickname' => 'buddy']);
});

it('should fail fast in single pipeline - first validation error stops execution', function () {
    $validator = Validator::isString()
        ->minLength(10)
        ->maxLength(3)
        ->email();

    [$valid, $data, $errors] = $validator->tryValidate('short');

    expect($valid)->toBe(false);
    expect($errors)->toHaveCount(1); // Only first error - fail fast behavior
    expect($errors[0]->getMessage())->toBe('Value must be at least 10 characters long'); // First validation that fails
});

it('should pass context to custom validators', function () {
    $field = Validator::isString()->satisfies(
        static fn($value, $key, $input) => (
            $key === 'test'
            && is_array($input)
            && array_key_exists('other', $input)
            && $input['other'] !== null
        ),
        'Custom validation failed',
    );

    [$valid] = Validator::isAssociative(['test' => $field, 'other' => Validator::isString()])
        ->tryValidate(['test' => 'value', 'other' => 'data']);
    expect($valid)->toBe(true);

    [$valid, , $errors] = Validator::isAssociative(['wrong' => $field, 'other' => Validator::isString()])
        ->tryValidate(['wrong' => 'value', 'other' => 'data']);
    expect($valid)->toBe(false);
    expect($errors[0]->getMessage())->toBe('Custom validation failed');
    expect($errors[0]->getCode())->toBe('CUSTOM');
});

it('should validate satisfiesAll combinator', function () {
    $validator = Validator::isString()->satisfiesAll([
        Validator::isString()->minLength(3),
        Validator::isString()->maxLength(10),
        Validator::isString()->pattern('/^[a-z]+$/'),
    ]);

    expect($validator->validate('hello'))->toBe('hello');

    $validator->validate('hi'); // Too short
})->throws(ValidationException::class, 'Value must satisfy all validation rules');

it('should validate satisfiesAny combinator', function () {
    $validator = Validator::isString()->satisfiesAny([
        Validator::isString()->email(),
        Validator::isString()->url(),
        Validator::isString()->uuid(),
    ]);

    expect($validator->validate('test@example.com'))->toBe('test@example.com');
    expect($validator->validate('https://example.com'))->toBe('https://example.com');
    expect($validator->validate('550e8400-e29b-41d4-a716-446655440000'))
        ->toBe('550e8400-e29b-41d4-a716-446655440000');

    $validator->validate('invalid-value');
})->throws(ValidationException::class, 'Value must satisfy at least one validation rule');

it('should validate satisfiesNone combinator', function () {
    $validator = Validator::isString()->satisfiesNone([Validator::isString()->email()]);

    expect($validator->validate('not-an-email'))->toBe('not-an-email');
    expect($validator->validate('hello world'))->toBe('hello world');

    $validator->validate('test@example.com');
})->throws(ValidationException::class, 'Value must not satisfy any of the validation rules');

it('should add custom validation with satisfies() method and custom message', function () {
    $validator = Validator::isString()->satisfies(
        fn($value) => strlen($value) > 5,
        'String must be longer than 5 characters',
    );

    expect($validator->validate('long enough'))->toBe('long enough');

    $validator->validate('short');
})->throws(ValidationException::class, 'String must be longer than 5 characters');

it('should add custom validation with satisfies() method and default message', function () {
    $validator = Validator::isString()->satisfies(
        fn($value) => strlen($value) > 5,
        // No message provided - should use default
    );

    expect($validator->validate('long enough'))->toBe('long enough');

    $validator->validate('short');
})->throws(ValidationException::class, 'Custom validation failed');

it('should support context-aware validation with satisfies()', function () {
    $schema = Validator::isAssociative([
        'password' => Validator::isString(),
        'password_confirm' => Validator::isString()->satisfies(
            static fn($value, $key, $input) => (
                array_key_exists('password', $input)
                && $input['password'] !== null
                && $value === $input['password']
            ),
            'Password confirmation must match password',
        ),
    ]);

    $input = ['password' => 'secret123', 'password_confirm' => 'secret123'];
    expect($schema->validate($input))->toBe($input);

    $schema->validate(['password' => 'secret123', 'password_confirm' => 'different']);
})->throws(ValidationException::class, 'Password confirmation must match password');

it('should support satisfies() with FieldValidator instances', function () {
    $validator = Validator::isString()->satisfies(
        Validator::isString()->minLength(5),
        'Must be at least 5 characters',
    );

    expect($validator->validate('hello world'))->toBe('hello world');

    $validator->validate('hi');
})->throws(ValidationException::class, 'Must be at least 5 characters');

it('should support satisfiesAny() with mixed validators and callables', function () {
    $validator = Validator::isString()->satisfiesAny(
        [
            Validator::isString()->minLength(10), // FieldValidator
            fn($v) => str_contains($v, '@'), // Callable
            Validator::isString()->pattern('/^\d+$/'), // FieldValidator
        ],
        'Must be long, contain @, or be numeric',
    );

    // Should pass - contains @
    expect($validator->validate('short@email.com'))->toBe('short@email.com');

    // Should pass - is numeric
    expect($validator->validate('12345'))->toBe('12345');

    // Should pass - is long
    expect($validator->validate('this is very long string'))->toBe('this is very long string');

    // Should fail - none of the conditions
    $validator->validate('short');
})->throws(ValidationException::class, 'Must be long, contain @, or be numeric');

it('should support satisfiesAll() with mixed validators and callables', function () {
    $validator = Validator::isString()->satisfiesAll(
        [
            Validator::isString()->minLength(5), // FieldValidator
            fn($v) => !str_contains($v, 'bad'), // Callable
            Validator::isString()->maxLength(20), // FieldValidator
        ],
        'Must be 5-20 chars and not contain "bad"',
    );

    // Should pass - meets all conditions
    expect($validator->validate('good string'))->toBe('good string');

    // Should fail - contains 'bad'
    $validator->validate('bad string');
})->throws(ValidationException::class, 'Must be 5-20 chars and not contain \"bad\"');

it('should support satisfiesNone() with array of validators and callables', function () {
    $validator = Validator::isString()->satisfiesNone(
        [
            Validator::isString()->pattern('/\d/'), // FieldValidator - no numbers
            fn($v) => str_contains($v, 'forbidden'), // Callable - no forbidden word
            Validator::isString()->minLength(50), // FieldValidator - not too long
        ],
        'Must not contain numbers, forbidden words, or be too long',
    );

    // Should pass - meets none of the forbidden conditions
    expect($validator->validate('hello world'))->toBe('hello world');

    // Should fail - contains numbers
    $validator->validate('hello123');
})->throws(ValidationException::class, 'Must not contain numbers, forbidden words, or be too long');

it('should support satisfiesNone() with single forbidden condition', function () {
    $validator = Validator::isString()->satisfiesNone([
        fn($v) => str_contains($v, 'spam'),
    ], 'Must not contain spam');

    // Should pass - no spam
    expect($validator->validate('clean content'))->toBe('clean content');

    // Should fail - contains spam
    $validator->validate('this is spam content');
})->throws(ValidationException::class, 'Must not contain spam');

it('should validate string const() - valid value passes', function () {
    $validator = Validator::isString()->const('active');

    expect($validator->validate('active'))->toBe('active');
});

it('should validate string const() - invalid value fails', function () {
    $validator = Validator::isString()->const('active');

    $validator->validate('pending');
})->throws(ValidationException::class, "Value must be 'active'");

it('should validate int const() with coercion', function () {
    $validator = Validator::isInt()->coerce()->const(1);

    expect($validator->validate('1'))->toBe(1);
});

it('should validate int const() - wrong value fails', function () {
    $validator = Validator::isInt()->const(1);

    $validator->validate(2);
})->throws(ValidationException::class, 'Value must be 1');

it('should validate bool const()', function () {
    $validator = Validator::isBool()->coerce()->const(true);

    expect($validator->validate('true'))->toBe(true);
    $validator->validate('false');
})->throws(ValidationException::class, 'Value must be true');

it('should use custom message for const()', function () {
    $validator = Validator::isString()->const('draft', 'Status must be draft');

    $validator->validate('published');
})->throws(ValidationException::class, 'Status must be draft');

it('should skip const() validation for null when optional', function () {
    $validator = Validator::isString()->const('active');

    expect($validator->validate(null))->toBeNull();
});

it('should validate string-backed enum() - valid value passes', function () {
    $validator = Validator::isString()->enum(StatusEnum::class);

    expect($validator->validate('active'))->toBe('active');
    expect($validator->validate('pending'))->toBe('pending');
});

it('should validate string-backed enum() - invalid value fails', function () {
    $validator = Validator::isString()->enum(StatusEnum::class);

    $validator->validate('unknown');
})->throws(ValidationException::class, "Value must be one of: 'active', 'pending', 'done'");

it('should validate int-backed enum() with coercion', function () {
    $validator = Validator::isInt()->coerce()->enum(PriorityEnum::class);

    expect($validator->validate('2'))->toBe(2);
});

it('should validate int-backed enum() - invalid value fails', function () {
    $validator = Validator::isInt()->enum(PriorityEnum::class);

    $validator->validate(99);
})->throws(ValidationException::class);

it('should use custom message for enum()', function () {
    $validator = Validator::isString()->enum(StatusEnum::class, 'Invalid status');

    $validator->validate('unknown');
})->throws(ValidationException::class, 'Invalid status');

it('should skip enum() validation for null when optional', function () {
    $validator = Validator::isString()->enum(StatusEnum::class);

    expect($validator->validate(null))->toBeNull();
});

it('should reject non-scalar for enum()', function () {
    $validator = Validator::isArray()->enum(StatusEnum::class);

    $validator->validate(['active']);
})->throws(ValidationException::class);

it('should validate UnitEnum by case name string', function () {
    $validator = Validator::isString()->enum(ColorEnum::class);

    expect($validator->validate('Red'))->toBe('Red');
    expect($validator->validate('Green'))->toBe('Green');
});

it('should validate UnitEnum by case instance', function () {
    $validator = (new MixedValidator())->enum(ColorEnum::class);

    expect($validator->validate(ColorEnum::Blue))->toBe(ColorEnum::Blue);
});

it('should validate UnitEnum - invalid case name fails', function () {
    $validator = Validator::isString()->enum(ColorEnum::class);

    $validator->validate('Magenta');
})->throws(ValidationException::class);

it('should use custom message for UnitEnum enum()', function () {
    $validator = Validator::isString()->enum(ColorEnum::class, 'Bad color');

    $validator->validate('Magenta');
})->throws(ValidationException::class, 'Bad color');

it('should reject non-matching type for UnitEnum enum()', function () {
    $validator = Validator::isArray()->enum(ColorEnum::class);

    $validator->validate(['Red']);
})->throws(ValidationException::class);

it('should throw InvalidArgumentException for non-enum class', function () {
    Validator::isString()->enum(\stdClass::class);
})->throws(InvalidArgumentException::class, 'Class must be a BackedEnum or UnitEnum');

it('should throw InvalidArgumentException for UnitEnum interface passed to enum()', function () {
    Validator::isString()->enum(\UnitEnum::class);
})->throws(InvalidArgumentException::class, 'Class must be a BackedEnum or UnitEnum');

it('should throw InvalidArgumentException for BackedEnum interface passed to enum()', function () {
    Validator::isString()->enum(\BackedEnum::class);
})->throws(InvalidArgumentException::class, 'Class must be a BackedEnum or UnitEnum');

it('should use custom error message for required() method', function () {
    $validator = Validator::isString()->required('Name is mandatory');

    expect($validator->validate('John'))->toBe('John');

    $validator->validate(null);
})->throws(ValidationException::class, 'Name is mandatory');

it('should use default error message for required() method when no custom message provided', function () {
    $validator = Validator::isString()->required();

    expect($validator->validate('John'))->toBe('John');

    $validator->validate(null);
})->throws(ValidationException::class, 'Value is required');

it('should use custom required message with coercion', function () {
    $validator = Validator::isInt()->coerce()->required('Please provide a valid number');

    expect($validator->validate('123'))->toBe(123);

    // Empty string coerces to null, then fails required validation
    $validator->validate('');
})->throws(ValidationException::class, 'Please provide a valid number');

it('should use custom required message with nullifyEmpty', function () {
    $validator = Validator::isString()->nullifyEmpty()->required('Field cannot be empty');

    expect($validator->validate('John'))->toBe('John');

    // Empty string nullified, then fails required validation
    $validator->validate('');
})->throws(ValidationException::class, 'Field cannot be empty');

it('should apply default before required check for null input', function () {
    $validator = Validator::isString()->default('fallback')->required();

    expect($validator->validate(null))->toBe('fallback');
    expect($validator->validate('actual'))->toBe('actual');
});

describe('default() returns the value as given', function () {
    it('should not coerce, pipe, or validate the default', function () {
        expect(Validator::isInt()->coerce()->default('5')->validate(null))->toBe('5');
        expect(Validator::isString()->pipe('strtoupper')->default('abc')->validate(null))->toBe('abc');
        expect(Validator::isInt()->min(10)->default(1)->validate(null))->toBe(1);
        expect(
            Validator::isInt()
                ->coerce()
                ->min(10)
                ->defaultUsing(static fn(): string => '1')
                ->validate(null),
        )
            ->toBe('1');
    });

    it('should replace an explicit null as well as a missing key', function () {
        $schema = Validator::isAssociative(['level' => Validator::isInt()->default(3)]);

        expect($schema->validate([]))->toBe(['level' => 3]);
        expect($schema->validate(['level' => null]))->toBe(['level' => 3]);

        $object = Validator::isObject(['level' => Validator::isInt()->default(3)]);

        expect($object->validate((object) []))->toEqual((object) ['level' => 3]);
        expect($object->validate((object) ['level' => null]))->toEqual((object) ['level' => 3]);
    });

    it('should not cascade nested field defaults into a schema default', function () {
        $schema = Validator::isAssociative([
            'status' => Validator::isString()->default('active'),
        ])->default([]);

        expect($schema->validate(null))->toBe([]);
    });
});

it('should apply default after pipeline nullifies value', function () {
    $validator = Validator::isString()
        ->pipe('trim')
        ->nullifyEmpty()
        ->default('fallback')
        ->required();

    expect($validator->validate('   '))->toBe('fallback');
    expect($validator->validate('hello'))->toBe('hello');
});

it('should fail required when no default catches null', function () {
    $validator = Validator::isString()
        ->pipe('trim')
        ->nullifyEmpty()
        ->required('Cannot be blank');

    $validator->validate('   ');
})->throws(ValidationException::class, 'Cannot be blank');

it('should apply default after transform with skipNull false produces null', function () {
    $validator = Validator::isString()
        ->transform(fn($v) => null, skipNull: false)
        ->default('rescued');

    expect($validator->validate(null))->toBe('rescued');
    expect($validator->validate('anything'))->toBe('rescued');
});

it('should fail required after transform with skipNull false produces null and no default', function () {
    $validator = Validator::isString()
        ->transform(fn($v) => null, skipNull: false)
        ->required('Still needed');

    $validator->validate('anything');
})->throws(ValidationException::class, 'Still needed');

it('should apply default from transform with skipNull false then pass required', function () {
    $validator = Validator::isString()
        ->transform(fn($v) => $v ?? 'from-transform', skipNull: false)
        ->required();

    expect($validator->validate(null))->toBe('from-transform');
});

dataset('callables that throw a non-validation exception', [
    'transform()' => [fn() => Validator::isString()->transform(fn(string $v) => throw new \RuntimeException('boom'))],
    'pipe()' => [fn() => Validator::isString()->pipe('trim', fn(string $v) => throw new \RuntimeException('boom'))],
    'satisfies()' => [fn() => Validator::isString()->satisfies(fn(string $v) => throw new \RuntimeException('boom'))],
    'a schema field' => [
        fn() => Validator::isAssociative([
            'name' => Validator::isString()->transform(fn(string $v) => throw new \RuntimeException('boom')),
        ]),
    ],
]);

it('should let a non-validation exception from a callable propagate out of tryValidate()', function (
    FieldValidator $validator,
) {
    $input = $validator instanceof AssociativeValidator ? ['name' => 'x'] : 'x';

    expect(fn() => $validator->tryValidate($input))->toThrow(\RuntimeException::class, 'boom');
})->with('callables that throw a non-validation exception');

it('should report a ValidationException thrown by a callable as a validation failure', function () {
    $validator = Validator::isString()->transform(fn(string $v) => Validator::isInt()->coerce()->validate($v));

    expect($validator->validate('5'))->toBe(5);

    [$valid, $data, $errors] = $validator->tryValidate('five');

    expect($valid)->toBeFalse();
    expect($data)->toBe('five');
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getCode())->toBe(ValidationCode::INVALID_TYPE);
});

it('should return [true, output, []] from a successful tryValidate()', function () {
    $validator = Validator::isInt()
        ->coerce()
        ->transform(fn(int $v) => $v * 10);

    expect($validator->tryValidate('5'))->toBe([true, 50, []]);
});

it('should return the coerced input, never partial output, as the data of a failed tryValidate()', function () {
    $schema = Validator::isAssociative([
        'n' => Validator::isInt()
            ->coerce()
            ->transform(fn(int $v) => $v * 10),
        's' => Validator::isString()->required(),
    ])->coerce();

    [$valid, $data, $errors] = $schema->tryValidate((object) ['n' => '5']);

    expect($valid)->toBeFalse();
    // The schema's own coercion (stdClass to array) applies; field coercion, transforms, and
    // the valid field's output do not.
    expect($data)->toBe(['n' => '5']);
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getPath())->toBe('s');
});

dataset('pipe() steps that change the type', [
    'int to string' => [fn() => Validator::isInt()->pipe('strval'), 5, 'from int to string'],
    'string to int' => [fn() => Validator::isString()->pipe('intval'), '5', 'from string to int'],
    'string to array' => [
        fn() => Validator::isString()->pipe(fn(string $s) => explode(',', $s)),
        'a,b',
        'from string to array',
    ],
    'array to string' => [
        fn() => Validator::isArray()->pipe(fn(array $l) => implode(',', $l)),
        ['a'],
        'from array to string',
    ],
    'bool to int' => [fn() => Validator::isBool()->pipe('intval'), true, 'from bool to int'],
    'object to string' => [
        fn() => Validator::isInstance(\DateTimeInterface::class)->pipe(fn(\DateTimeInterface $d) => $d->format('Y')),
        new \DateTimeImmutable('2026-01-01'),
        'from DateTimeImmutable to string',
    ],
    'string to false (base64_decode on bad input)' => [
        fn() => Validator::isString()->pipe(fn(string $s) => base64_decode($s, true)),
        '!!!',
        'from string to bool',
    ],
    'inside a nested schema field' => [
        fn() => Validator::isAssociative(['n' => Validator::isInt()->pipe('strval')]),
        ['n' => 5],
        'from int to string',
    ],
    'inside an anyOf() operand' => [
        fn() => Validator::anyOf([Validator::isInt()->pipe('strval')]),
        5,
        'from int to string',
    ],
    'int to float (round)' => [fn() => Validator::isInt()->pipe('round'), 5, 'from int to float'],
    'int to float (division)' => [fn() => Validator::isInt()->pipe(fn(int $n) => $n / 2), 5, 'from int to float'],
    'int to float (overflow)' => [
        fn() => Validator::isInt()->pipe(fn(int $n) => $n * 1000),
        PHP_INT_MAX,
        'from int to float',
    ],
    'float to INF (overflow)' => [
        fn() => Validator::isFloat()->pipe(fn(float $v) => $v * 1000),
        1e306,
        'into INF',
    ],
    'float to -INF (log)' => [fn() => Validator::isFloat()->pipe('log'), 0.0, 'into -INF'],
    'float to NAN (sqrt)' => [fn() => Validator::isFloat()->pipe('sqrt'), -1.0, 'into NAN'],
    'empty list to map on isArray()' => [
        fn() => Validator::isArray()->pipe(fn(array $l) => $l + ['a' => 1]),
        [],
        'use transform() to build a map',
    ],
    'list to map with string keys' => [
        fn() => Validator::isArray()->pipe(fn(array $l) => array_combine($l, $l)),
        ['USD', 'EUR'],
        'use transform() to build a map',
    ],
    'after a transform()' => [
        fn() => Validator::isString()->transform('intval')->pipe('strval'),
        '5',
        'from int to string',
    ],
]);

it('should throw a LogicException out of tryValidate() when a pipe() step changes the type', function (
    FieldValidator $validator,
    mixed $input,
    string $message,
) {
    expect(fn() => $validator->tryValidate($input))->toThrow(\LogicException::class, $message);
})->with('pipe() steps that change the type');

it('should leave a NAN/INF that a pipe() step did not produce to the step', function () {
    // isFloat() rejects non-finite input, but a type-agnostic validator accepts it; passing it on
    // unchanged is not the step's doing, so the step is not blamed for it.
    $validator = (new MixedValidator())->pipe(fn(mixed $v) => $v);

    expect($validator->validate(INF))->toBe(INF);
    // transform() remains the way to produce a non-finite float on purpose.
    expect(
        Validator::isFloat()
            ->transform(fn(float $v) => $v * INF)
            ->validate(2.0),
    )
        ->toBe(INF);
});

it('should accept pipe() steps that keep the type, return null, or widen int to float', function () {
    expect(Validator::isString()->pipe('trim', 'strtolower')->validate('  Hi '))->toBe('hi');
    expect(
        Validator::isString()
            ->transform('intval')
            ->pipe(fn(int $n) => $n * 2)
            ->validate('5'),
    )
        ->toBe(10);
    // A float step's int result is widened back to a float, at any size.
    expect(Validator::isFloat()->clampToRange(0, PHP_INT_MAX)->validate(1e19))->toBe((float) PHP_INT_MAX);
    expect(
        Validator::isFloat()
            ->pipe(fn(float $v) => max($v, 0))
            ->validate(-1.5),
    )
        ->toBe(0.0);
    expect(
        Validator::isBool()
            ->pipe(fn(bool $b) => !$b)
            ->validate(true),
    )->toBeFalse();
    // An empty array may come back as a map where it is not known to be a list: [] is also an
    // empty map (on isArray() before any transform() it is a list, so the same step throws there).
    expect(
        (new MixedValidator())
            ->pipe(fn(array $l) => $l + ['a' => 1])
            ->validate([]),
    )->toBe(['a' => 1]);
    $counts = Validator::isArray()
        ->transform('array_count_values')
        ->pipe(fn(array $c) => $c + ['missing' => 0]);
    expect($counts->validate([]))->toBe(['missing' => 0]);
    expect($counts->validate(['red']))->toBe(['red' => 1, 'missing' => 0]);
    expect(
        Validator::isInstance(\DateTimeInterface::class)
            ->pipe(\DateTimeImmutable::createFromInterface(...))
            ->validate(new \DateTime('2026-01-01')),
    )
        ->toBeInstanceOf(\DateTimeImmutable::class);

    [$valid, , $errors] = Validator::isString()
        // The later callable of the same pipe() is skipped once the value is null.
        ->pipe(fn(string $s) => trim($s) === '' ? null : $s, fn(string $s) => strtolower($s))
        ->required()
        ->tryValidate('  ');

    expect($valid)->toBeFalse();
    expect($errors[0]->getCode())->toBe(ValidationCode::REQUIRED);
});

it('should reindex a pipe() result only when a list comes back with integer keys', function () {
    $filter = fn(array $a) => array_filter($a);

    // A filtered list closes its gaps.
    expect(Validator::isArray()->pipe($filter)->validate([0, 1, 2]))->toBe([1, 2]);
    // A map keyed by numeric IDs is not a list and keeps its keys.
    expect(Validator::isAssociative()
        ->passthrough()
        ->pipe($filter)
        ->validate([
            5 => 'a',
            9 => '',
            12 => 'b',
        ]))->toBe([
        5 => 'a',
        12 => 'b',
    ]);
    // An empty list stays a list.
    expect(
        Validator::isArray()
            ->filterEmpty()
            ->pipe(fn(array $l) => array_filter([...$l, 'x', '', 'y']))
            ->validate(['', null]),
    )->toBe(['x', 'y']);
    // A schema's integer keys are field names: never renumbered.
    expect(
        Validator::isAssociative([0 => Validator::isString(), 1 => Validator::isString()])
            ->pipe('array_filter')
            ->validate([0 => '', 1 => 'b', 'note' => 'dropped: not in the schema']),
    )->toBe([1 => 'b']);
    // An empty map on a schema validator is not mistaken for a list: a sparse integer key stays put.
    expect(
        Validator::isAssociative()
            ->passthrough()
            ->transform($filter)
            ->pipe(fn(array $m) => $m + [7 => 'api'])
            ->validate(['x' => 0]),
    )->toBe([7 => 'api']);
});

it('should not let a by-reference satisfies() rule change the validated value', function () {
    expect(
        Validator::isInt()
            ->satisfies(static fn(float &$n): bool => $n > 0)
            ->validate(3),
    )
        ->toBe(3);
    expect(
        Validator::isString()
            ->satisfies(static function (string &$s): bool {
                $s = 'changed';
                return true;
            })
            ->validate('original'),
    )
        ->toBe('original');
});

it('should propagate a TypeError when a transform() fails on unvalidated input, and validate first to avoid it', function () {
    $toDate = fn(string $s) => \DateTimeImmutable::createFromFormat('!Y-m-d', $s); // false on bad input
    $notBefore2000 = fn(\DateTimeImmutable $d): bool => $d >= new \DateTimeImmutable('2000-01-01');

    $unvalidated = Validator::isString()->transform($toDate)->satisfies($notBefore2000);
    expect(fn() => $unvalidated->tryValidate('garbage'))->toThrow(\TypeError::class);

    [$valid, , $errors] = Validator::isString()
        ->date()
        ->transform($toDate)
        ->satisfies($notBefore2000)
        ->tryValidate('garbage');
    expect($valid)->toBeFalse();
    expect($errors[0]->getCode())->toBe(ValidationCode::DATE);
});

it('should not let a by-reference callable change what the next satisfiesAll/Any/None() callable sees', function () {
    $widen = static fn(float &$n): bool => $n > 0;
    $isInt = static fn(int $n): bool => true;

    expect(Validator::isInt()->satisfiesAll([$widen, $isInt, Validator::isInt()])->validate(3))->toBe(3);
    expect(
        Validator::isInt()
            ->satisfiesAny([static fn(float &$n): bool => false, $isInt])
            ->validate(3),
    )
        ->toBe(3);
    expect(
        Validator::isInt()
            ->satisfiesNone([static fn(float &$n): bool => false, static fn(int $n): bool => false])
            ->validate(3),
    )
        ->toBe(3);
});

it('declares every fluent method with a static return type', function () {
    $classes = [
        StringValidator::class,
        Lemmon\Validator\IntValidator::class,
        Lemmon\Validator\FloatValidator::class,
        Lemmon\Validator\BoolValidator::class,
        Lemmon\Validator\ArrayValidator::class,
        AssociativeValidator::class,
        Lemmon\Validator\ObjectValidator::class,
        Lemmon\Validator\InstanceValidator::class,
    ];

    $selfReturning = [];
    foreach ($classes as $class) {
        foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();
            if ($type instanceof \ReflectionNamedType && $type->getName() === 'self') {
                $selfReturning[] = $method->class . '::' . $method->getName();
            }
        }
    }

    expect(array_unique($selfReturning))->toBe([]);
});
