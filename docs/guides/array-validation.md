# Array Validation

This guide covers array validation using the `ArrayValidator` class, which handles indexed arrays (lists) with optional item validation.

## Table of Contents

- [Basic Array Validation](#basic-array-validation)
- [Item Validation](#item-validation)
- [Array Filtering](#array-filtering)
- [Type Coercion](#type-coercion)
- [Array Length Constraints](#array-length-constraints)
- [Common Patterns](#common-patterns)
- [Error Handling](#error-handling)
- [Cross-Item Validation](#cross-item-validation)

## Basic Array Validation

### Simple Array Validation

```php
use Lemmon\Validator\Validator;

// Validate indexed arrays
$validator = Validator::isArray();

$result = $validator->validate([1, 2, 3, 'foo']);
// Result: [1, 2, 3, 'foo']

$result = $validator->validate(['a', 'b', 'c']);
// Result: ['a', 'b', 'c']

$result = $validator->validate([]);
// Result: []
```

### Required vs Optional Arrays

```php
// Optional array (allows null)
$optional = Validator::isArray();
$result = $optional->validate(null); // null

// Required array
$required = Validator::isArray()->required();
$required->validate(null); // Throws ValidationException

// Array with default value
$withDefault = Validator::isArray()->default(['default']);
$result = $withDefault->validate(null); // ['default']
```

### Associative Arrays are Rejected

The `ArrayValidator` only accepts indexed arrays (lists). Associative arrays will be rejected:

```php
$validator = Validator::isArray();

// This will throw ValidationException
$validator->validate(['key' => 'value']);
```

`coerce()` does not change this: it reindexes an array whose keys are all integers, but rejects one with any string key; see [Type Coercion](#type-coercion).

For associative arrays, use `Validator::isAssociative()` instead. See the [Object & Schema Validation](object-validation.md#associative-array-validation) guide for complete documentation on associative array validation.

## Item Validation

### Validating Array Items

Use the `items()` method to validate each item in the array:

```php
// Array of strings
$stringArray = Validator::isArray()->items(Validator::isString());
$result = $stringArray->validate(['foo', 'bar', 'baz']);
// Result: ['foo', 'bar', 'baz']

// Array of integers
$intArray = Validator::isArray()->items(Validator::isInt());
$result = $intArray->validate([1, 2, 3, 4]);
// Result: [1, 2, 3, 4]

// Array of emails
$emailArray = Validator::isArray()->items(
    Validator::isString()->email()
);
$result = $emailArray->validate([
    'user@example.com',
    'admin@test.org'
]);
```

### Complex Item Validation

```php
// Array of user objects
$userArray = Validator::isArray()->items(
    Validator::isAssociative([
        'name' => Validator::isString()->required(),
        'age' => Validator::isInt()->min(0)->max(150),
        'email' => Validator::isString()->email()
    ])
);

$users = [
    ['name' => 'John', 'age' => 30, 'email' => 'john@example.com'],
    ['name' => 'Jane', 'age' => 25, 'email' => 'jane@example.com']
];

$result = $userArray->validate($users);
```

### Item Validation with Coercion

```php
// Array of integers with coercion
$intArray = Validator::isArray()->items(
    Validator::isInt()->coerce()
);

$result = $intArray->validate(['1', '2', '3']);
// Result: [1, 2, 3] (strings converted to integers)
```

## Array Filtering

### Removing Empty Values with `filterEmpty()`

The `filterEmpty()` method removes empty values (empty strings and `null`) from arrays and automatically reindexes them to maintain the indexed array structure:

```php
$validator = Validator::isArray()->filterEmpty();

// Remove empty values and reindex
$result = $validator->validate(['apple', '', 'banana', null, 'cherry']);
// Result: ['apple', 'banana', 'cherry'] (properly reindexed: [0, 1, 2])

// Works with mixed data types
$mixedValidator = Validator::isArray()->filterEmpty();
$result = $mixedValidator->validate([1, '', 2, null, 3, 0, false]);
// Result: [1, 2, 3, 0, false] (only empty strings and null removed)
```

### Combining with Item Validation

```php
// Filter empty values then validate remaining items
$emailValidator = Validator::isArray()
    ->filterEmpty()                    // Remove empty values first
    ->items(Validator::isString()->email()); // Then validate emails

$emails = ['john@example.com', '', 'jane@example.com', null];
$result = $emailValidator->validate($emails);
// Result: ['john@example.com', 'jane@example.com'] (filtered)
```

`filterEmpty()` and `items()` are settings rather than pipeline steps, so their position in the chain does not matter: empty values are always removed first, then the remaining items are validated, and only then do the pipeline steps (`minItems()`, `contains()`, `satisfies()`, `pipe()`, ...) run in the order written.

Because filtering reindexes the list before items are validated, item error paths and the `$key` / `$input` handed to item rules refer to positions in the **filtered** list. Validating `['', 'bad']` against `filterEmpty()->items(Validator::isString()->email())` reports the error at path `0`, although `'bad'` was at index 1 of the submitted array. The same holds for `coerce()` on a sparse list (`[0 => 'a', 2 => 'b']`): it is reindexed first, so errors are reported by position, not by the original index. Avoid `filterEmpty()` where errors must be mapped back to individual form inputs.

### Real-World Use Cases

```php
// Form data with optional fields
$tagsValidator = Validator::isArray()
    ->filterEmpty()                           // Remove empty tag inputs
    ->items(Validator::isString()->minLength(2)); // Validate remaining tags

$formTags = ['php', '', 'javascript', null, 'css', ''];
$result = $tagsValidator->validate($formTags);
// Result: ['php', 'javascript', 'css']

// CSV-like data processing
$csvRowValidator = Validator::isArray()
    ->filterEmpty()                     // Remove empty CSV cells
    ->items(Validator::isString()->pipe('trim')); // Clean remaining values

$csvRow = ['John', '', 'Doe', null, '30', ''];
$result = $csvRowValidator->validate($csvRow);
// Result: ['John', 'Doe', '30']
```

## Type Coercion

The `ArrayValidator` supports several coercion strategies when `coerce()` is enabled:

### Scalar to Array Coercion

```php
$validator = Validator::isArray()->coerce();

// String to single-item array
$result = $validator->validate('single');
// Result: ['single']

// Number to single-item array
$result = $validator->validate(123);
// Result: [123]

// Boolean to single-item array (false and 0 are wrapped too, not treated as empty)
$result = $validator->validate(true);
// Result: [true]

// Empty string to null — form-safe "no value provided"
$result = $validator->validate('');
// Result: null (use ->default([]) if an empty field should mean an empty array)
```

### Sparse List to List

```php
$validator = Validator::isArray()->coerce();

// Integer keys with gaps (form rows after one was removed) are reindexed in their existing order
$result = $validator->validate([0 => 'first', 2 => 'third']);
// Result: ['first', 'third']

// Any string key means a map reached a list field: rejected, never flattened
$validator->validate(['key1' => 'value1', 'key2' => 'value2']); // Throws ValidationException
```

This suits form input such as `tags[3]=a&tags[7]=b`. Dropping the keys of a map would lose data, so an array with any non-numeric string key fails with `INVALID_TYPE` (`expected: list`). Objects are never converted.

PHP stores numeric-string keys as integers, so a map keyed by numeric IDs, such as `json_decode('{"101": "Alice", "205": "Bob"}', true)`, looks exactly like a sparse list: `coerce()` reindexes it to `['Alice', 'Bob']` and the IDs are lost. Validate such maps with `isAssociative()` instead.

### Coercion with Null Handling

```php
// Without required - null passes through
$validator = Validator::isArray()->coerce();
$result = $validator->validate(null); // null

// With default - null uses default
$validator = Validator::isArray()->coerce()->default(['default']);
$result = $validator->validate(null); // ['default']

// With required - null throws error
$validator = Validator::isArray()->coerce()->required();
$validator->validate(null); // Throws ValidationException
```

## Array Length Constraints

`minItems()` and `maxItems()` require non-negative counts. A negative count throws
`InvalidArgumentException` when the validator is configured.

### Non-Empty Arrays

Use `notEmpty()` as a clearer alternative to `minItems(1)` when you just need at least one item. It
reports the `NOT_EMPTY` error code, where `minItems(1)` reports `ARRAY_TOO_FEW_ITEMS`.
By default it skips `null`; add `required()` if `null` should fail.

```php
$validator = Validator::isArray()->notEmpty();
$validator->validate([1]); // Valid
$validator->validate([]); // Throws ValidationException
```

To ignore empty values first, combine it with `filterEmpty()`:

```php
$validator = Validator::isArray()->filterEmpty()->notEmpty();
$validator->validate(['', null]); // Throws ValidationException (becomes [])
```

### Minimum and Maximum Items

Use `minItems()` and `maxItems()` to validate array length, similar to `minLength()` and `maxLength()` for strings:

```php
// Minimum items constraint
$validator = Validator::isArray()->minItems(3);
$result = $validator->validate([1, 2, 3]); // Valid
$result = $validator->validate([1, 2, 3, 4]); // Valid
$validator->validate([1, 2]); // Throws ValidationException: "Value must contain at least 3 items"

// Maximum items constraint
$validator = Validator::isArray()->maxItems(5);
$result = $validator->validate([1, 2, 3]); // Valid
$result = $validator->validate([1, 2, 3, 4, 5]); // Valid
$validator->validate([1, 2, 3, 4, 5, 6]); // Throws ValidationException: "Value must contain at most 5 items"

// Combined constraints
$validator = Validator::isArray()->minItems(2)->maxItems(4);
$result = $validator->validate([1, 2]); // Valid
$result = $validator->validate([1, 2, 3, 4]); // Valid
$validator->validate([1]); // Throws ValidationException: "Value must contain at least 2 items"
$validator->validate([1, 2, 3, 4, 5]); // Throws ValidationException: "Value must contain at most 4 items"
```

### Custom Error Messages

```php
$validator = Validator::isArray()
    ->minItems(3, 'Array must have at least 3 elements')
    ->maxItems(10, 'Array cannot exceed 10 elements');
```

### Array Contains Validation

The `contains()` method validates that an array contains a specific value or an item matching a validator:

```php
// Contains specific value (strict comparison; an int within ±2^53 and a float of the same value match, as in in())
$validator = Validator::isArray()->contains('banana');
$result = $validator->validate(['apple', 'banana', 'cherry']); // Valid
$validator->validate(['apple', 'cherry']); // Throws ValidationException

// Contains value with strict type checking
$validator = Validator::isArray()->contains(0);
$result = $validator->validate([0, 1, 2]); // Valid (finds integer 0)
$validator->validate(['0', 1, 2]); // Throws ValidationException (string '0' !== integer 0)

// Items widened to float still match an int literal
Validator::isArray()->items(Validator::isFloat())->contains(1)->validate([1, 2]); // [1.0, 2.0]

// Contains item matching validator
$validator = Validator::isArray()->contains(Validator::isString()->email());
$result = $validator->validate(['not-email', 'test@example.com', 'also-not-email']); // Valid
$validator->validate(['not-email', 'also-not-email']); // Throws ValidationException

// Contains item matching complex validator
$validator = Validator::isArray()->contains(Validator::isInt()->positive());
$result = $validator->validate([-1, 0, 5, -2]); // Valid (contains positive integer 5)
$validator->validate([-1, 0, -2]); // Throws ValidationException (no positive integers)
```

With a validator, a `null` item never counts as a match, even though the validator on its own skips `null` (`contains(null)`, a literal, still matches a `null` item):

```php
Validator::isArray()->contains(Validator::isString()->email())->validate([null]); // Throws ValidationException
```

### Combining Contains with Item Validation

```php
// Validate all items are strings AND array contains an email
$validator = Validator::isArray()
    ->items(Validator::isString())
    ->contains(Validator::isString()->email());

$result = $validator->validate(['hello', 'test@example.com', 'world']); // Valid
$validator->validate(['hello', 'world']); // Throws ValidationException (no email found)
$validator->validate(['hello', 123, 'test@example.com']); // Throws ValidationException (item validation fails first)
```

## Common Patterns

### Custom Array Validation

```php
// For specific array validation, use custom validation
$validator = Validator::isArray()->satisfies(
    fn($value) => in_array($value, [[1, 2], [3, 4]], true),
    'Array must be exactly [1, 2] or [3, 4]'
);
$result = $validator->validate([1, 2]); // Valid
$validator->validate([1, 2, 3]); // Throws ValidationException

// Note: in() is not available on ArrayValidator as it doesn't make semantic sense for complex types
```

### Empty Array Handling

```php
// Nullify empty arrays
$validator = Validator::isArray()->nullifyEmpty();
$result = $validator->validate([]); // null
$result = $validator->validate([1, 2]); // [1, 2]

// default() applies to null only; an empty array is a value and is kept
$validator = Validator::isArray()->default(['fallback']);
$result = $validator->validate(null); // ['fallback']
$result = $validator->validate([]); // []

// Default for empty arrays: nullify first
$validator = Validator::isArray()->nullifyEmpty()->default(['fallback']);
$result = $validator->validate([]); // ['fallback']
```

### Mixed Type Arrays

```php
// Array that can contain strings or numbers
$mixedArray = Validator::isArray()->items(
    Validator::anyOf([
        Validator::isString(),
        Validator::isInt(),
        Validator::isFloat()
    ])
);

$result = $mixedArray->validate(['hello', 42, 3.14]);
// Result: ['hello', 42, 3.14]
```

### Nested Array Validation

```php
// Array of arrays
$nestedArray = Validator::isArray()->items(
    Validator::isArray()->items(Validator::isString())
);

$result = $nestedArray->validate([
    ['a', 'b'],
    ['c', 'd'],
    ['e', 'f']
]);
```

## Error Handling

### Basic Error Handling

```php
use Lemmon\Validator\ValidationException;

$validator = Validator::isArray();

try {
    $validator->validate('not an array');
} catch (ValidationException $e) {
    foreach ($e->getErrors() as $error) {
        echo "{$error->getCode()}: {$error->getMessage()}\n"; // INVALID_TYPE: Value must be an array
    }
}
```

### Item Validation Errors

```php
$validator = Validator::isArray()->items(Validator::isString());

try {
    $validator->validate(['valid', 123, 'also valid']);
} catch (ValidationException $e) {
    // Errors preserve array indices to identify which item failed
    foreach ($e->getErrors() as $error) {
        echo "{$error->getPath()}: {$error->getMessage()}\n"; // 1: Value must be a string
    }
}
```

### Using tryValidate for Error Handling

```php
$validator = Validator::isArray()->items(Validator::isInt()->coerce());

[$valid, $result, $errors] = $validator->tryValidate(['1', 'invalid', '3']);

if (!$valid) {
    echo "Validation failed:\n";
    // $errors is a flat list of ValidationError objects, indices preserved in the path:
    // [
    //     ValidationError(path: '1', code: 'INVALID_TYPE', message: 'Value must be an integer'),
    // ]
} else {
    echo "Valid array:\n";
    print_r($result);
}
```

### Nested Array Item Errors

For arrays with complex item validators (like associative arrays), errors preserve the full path including array indices:

```php
$schema = Validator::isAssociative([
    'users' => Validator::isArray()->items(Validator::isAssociative([
        'name' => Validator::isString()->required(),
        'email' => Validator::isString()->email()->required(),
    ])),
]);

$input = [
    'users' => [
        ['name' => 'John'], // Missing email
        ['name' => 'Jane', 'email' => 'invalid-email'], // Invalid email
    ],
];

try {
    $schema->validate($input);
} catch (ValidationException $e) {
    $paths = array_map(fn($err) => $err->getPath(), $e->getErrors());
    // ['users.0.email', 'users.1.email']
}
```

## Cross-Item Validation

### uniqueField() for Uniqueness

Use `uniqueField()` to validate that a nested field is unique across all array items. All members of a duplicate group receive errors with field-level paths automatically. Items where the field is null or missing are skipped.

```php
$schema = Validator::isAssociative([
    'symlinks' => Validator::isArray()
        ->items(Validator::isAssociative([
            'source' => Validator::isString()->default('.'),
            'destination' => Validator::isString()->required(),
        ]))
        ->uniqueField('destination')
        ->required(),
]);

$input = [
    'symlinks' => [
        ['source' => 'path1', 'destination' => '/same/path'],
        ['source' => 'path2', 'destination' => '/unique/path'],
        ['source' => 'path3', 'destination' => '/same/path'], // Duplicate
    ],
];

try {
    $schema->validate($input);
} catch (ValidationException $e) {
    foreach ($e->getErrors() as $err) {
        echo "{$err->getPath()}: {$err->getMessage()}\n";
    }
    // symlinks.0.destination: Value '/same/path' is not unique (also at index 2)
    // symlinks.2.destination: Value '/same/path' is not unique (also at index 0)
}
```

Custom message:

```php
->uniqueField('destination', 'Destination must be unique across all symlinks')
```

### Custom Cross-Item Validation with satisfies()

For validations beyond uniqueness (ordering, dependencies, custom logic), use `satisfies()` on the
array validator. It runs after item validation and receives the validated items. Return `false` for
a single error at the array's path, or throw a `ValidationException` of `ValidationError` objects
with exact segment paths such as `[$index, $field]` to get field-level paths:

```php
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationError;
use Lemmon\Validator\ValidationException;

$steps = Validator::isArray()
    ->items(
        Validator::isAssociative([
            'position' => Validator::isInt()->required(),
        ])->required() // Items are optional by default; without this a null item reaches the rule
    )
    ->satisfies(function (array $items): bool {
        $errors = [];

        foreach ($items as $index => $item) {
            if ($index > 0 && $item['position'] <= $items[$index - 1]['position']) {
                $errors[] = new ValidationError(
                    [$index, 'position'],
                    ValidationCode::CUSTOM,
                    'Position must be greater than the previous step',
                );
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return true;
    });

// [['position' => 1], ['position' => 3], ['position' => 2]] fails at path '2.position'
```

The paths are relative to the array the rule is attached to; enclosing schemas prepend their own
segments.

### Simple Uniqueness Check (Array-Level Error)

If you don't need field-level errors, you can use a simpler approach that returns a single error at the array level:

```php
->satisfies(
    function ($items) {
        $destinations = array_column($items, 'destination');
        return count($destinations) === count(array_unique($destinations));
    },
    'All destination values must be unique'
)
```

This will produce an error at `symlinks` rather than `symlinks.2.destination`.

## Advanced Examples

### File Upload Validation

```php
// Validate array of uploaded files
$fileValidator = Validator::isArray()->items(
    Validator::isAssociative([
        'name' => Validator::isString()->required(),
        'size' => Validator::isInt()->min(1)->max(10485760), // Max 10MB
        'type' => Validator::isString()->in([
            'image/jpeg', 'image/png', 'image/gif'
        ])
    ])
);
```

### Tag System Validation

```php
// Array of tags, duplicates removed
$tagValidator = Validator::isArray()
    ->items(
        Validator::isString()
            ->pattern('/^[a-zA-Z0-9-_]+$/D', 'Tags can only contain letters, numbers, hyphens, and underscores')
            ->minLength(2)
            ->maxLength(50)
    )
    ->pipe('array_unique'); // pipe() reindexes the list afterwards

$result = $tagValidator->validate(['php', 'validation', 'php', 'array-handling']);
// Result: ['php', 'validation', 'array-handling']
```

### Mixed Value Lists

```php
// A list whose items may be scalars or nested lists
$argumentsValidator = Validator::isArray()->items(
    Validator::anyOf([
        Validator::isString(),
        Validator::isInt(),
        Validator::isBool(),
        Validator::isArray() // Allow nested lists
    ])
);

$result = $argumentsValidator->validate([true, 30, ['localhost', '127.0.0.1']]);
```

A keyed configuration map such as `['debug' => true, 'timeout' => 30]` is not a list; validate it
with [`Validator::isAssociative()`](object-validation.md#associative-array-validation).

## Next Steps

- Learn about [Object & Schema Validation](object-validation.md) for structured data
- Explore [Custom Validation](custom-validation.md) for business logic and complex validation scenarios
- Check out [Error Handling](error-handling.md) for advanced error management
- See [Form Validation Examples](../examples/form-validation.md) for practical examples
