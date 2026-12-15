# Validator Factory API Reference

The `Validator` class serves as the main entry point and factory for creating validator instances. All validation begins with static methods from this class.

## Class Overview

```php
namespace Lemmon\Validator;

class Validator
{
    // Factory methods for creating specific validators
    public static function isString(?string $message = null): StringValidator
    public static function isInt(?string $message = null): IntValidator
    public static function isFloat(?string $message = null): FloatValidator
    public static function isArray(?string $message = null): ArrayValidator
    public static function isAssociative(array $schema = [], ?string $message = null): AssociativeValidator
    public static function isObject(array $schema = [], ?string $message = null): ObjectValidator
    public static function isBool(?string $message = null): BoolValidator
    public static function isInstance(string $className, ?string $message = null): InstanceValidator

    // Logical combinators
    public static function anyOf(array $validators, ?string $message = null): FieldValidator
    public static function allOf(array $validators, ?string $message = null): FieldValidator
    public static function not(FieldValidator $validator, ?string $message = null): FieldValidator
}
```

Each type factory takes an optional last `$message` that replaces the message of the validator's own
type check (`INVALID_TYPE`), just as `required()`, `email()`, and the combinators take a message for
their check. Pass it by name when the factory has other arguments:

```php
$body = Validator::isObject([
    'name' => Validator::isString()->required(),
], message: 'Request body must be a JSON object');

$quantity = Validator::isInt('Enter a whole number')->coerce();
$quantity->validate('2.5'); // Error: "Enter a whole number" (code INVALID_TYPE, expected: int)
```

The message covers every `INVALID_TYPE` the validator reports, including `isFloat()`'s non-finite and
too-large cases. The code and the `expected` param stay the same (the message may use `{expected}`,
as rule messages use their params), and nested schema fields and `items()` keep their own messages. The defaults describe the input, not the PHP type: "Value must be
a list" for `isArray()`, "Value must be an object" for `isAssociative()` and `isObject()`, and "Value
must be a number" for `isFloat()`.

Every fluent method **modifies the validator it is called on and returns that same instance**.
Use [`clone()`](#cloning-validators-for-variations) before deriving a variant from a validator you
intend to keep.

## Factory Methods

### `isString(?string $message = null): StringValidator`

Creates a validator for string values.

```php
$validator = Validator::isString();
$result = $validator->validate('Hello, World!'); // Returns: 'Hello, World!'

// With string-specific methods
$emailValidator = Validator::isString()->email();
$urlValidator = Validator::isString()->url()->minLength(10);
```

**Returns:** `StringValidator` instance with string-specific validation methods.

**See Also:** [String Validation Guide](../guides/string-validation.md)

---

### `isInt(?string $message = null): IntValidator`

Creates a validator for integer values.

```php
$validator = Validator::isInt();
$result = $validator->validate(42); // Returns: 42 (int)

// With integer-specific constraints
$ageValidator = Validator::isInt()->min(0)->max(150);
$idValidator = Validator::isInt()->positive();
```

**Returns:** `IntValidator` instance with integer-specific validation methods.

Without `coerce()`, only PHP integers are accepted. Coercion accepts integer-form strings within the
platform integer range; decimal strings and scientific notation are rejected rather than truncated.

**See Also:** [Numeric Validation Guide](../guides/numeric-validation.md)

---

### `isFloat(?string $message = null): FloatValidator`

Creates a validator for floating-point number values.

```php
$validator = Validator::isFloat();
$result = $validator->validate(3.14159); // Returns: 3.14159 (float)

// With float-specific constraints
$priceValidator = Validator::isFloat()->positive()->multipleOf(0.01);
$percentageValidator = Validator::isFloat()->min(0.0)->max(100.0);
```

**Returns:** `FloatValidator` instance with float-specific validation methods.

Floats and integers are accepted — integers widen to float, matching PHP's `strict_types` widening
rule, as long as the integer is within +/-2^53 (beyond that, not every integer has an exact float
representation, so it's rejected instead of silently losing precision). `NAN`, `INF`, and `-INF`
are rejected. Use `coerce()` to additionally accept numeric strings (surrounding whitespace is trimmed).

**See Also:** [Numeric Validation Guide](../guides/numeric-validation.md)

---

### `isArray(?string $message = null): ArrayValidator`

Creates a validator for indexed arrays.

```php
// Simple array validation
$validator = Validator::isArray();
$result = $validator->validate([1, 2, 3]); // Returns: [1, 2, 3]

// Array with item validation
$numbersValidator = Validator::isArray()->items(
    Validator::isInt()->positive()
);
$numbers = $numbersValidator->validate([1, 2, 3]); // Each item validated as positive int

// Array of email addresses
$emailsValidator = Validator::isArray()->items(
    Validator::isString()->email()
);
```

**Returns:** `ArrayValidator` instance with array-specific validation methods.

**See Also:** [Array Validation Guide](../guides/array-validation.md)

---

### `isAssociative(array $schema = [], ?string $message = null): AssociativeValidator`

Creates a validator for associative arrays (key-value pairs).

```php
// Without a schema, only the type is checked and the output is empty:
// undeclared keys are dropped unless you opt into passthrough()
$validator = Validator::isAssociative();
$result = $validator->validate(['key' => 'value']); // Returns: []
$result = $validator->passthrough()->validate(['key' => 'value']); // Returns: ['key' => 'value']

// With schema definition
$userValidator = Validator::isAssociative([
    'name' => Validator::isString()->required(),
    'email' => Validator::isString()->email(),
    'age' => Validator::isInt()->min(0)->max(150)
]);

$user = $userValidator->validate([
    'name' => 'John Doe',
    'email' => 'john@example.com',
    'age' => 30
]);
```

**Parameters:**

- `$schema` (optional): Array mapping field names to `FieldValidator` instances

**Returns:** `AssociativeValidator` instance with schema validation capabilities.

Non-empty lists are rejected. The empty array remains valid because PHP represents both an empty list
and an empty map as `[]`. With `coerce()`, `stdClass` input is converted to an associative array;
other objects are rejected.

**See also:** [Object & Schema Validation Guide](../guides/object-validation.md) (`coerceAll()`, `passthrough()`, `strict()`, and schema patterns).

---

### `isObject(array $schema = [], ?string $message = null): ObjectValidator`

Creates a validator for `stdClass` objects.

```php
// Simple object validation
$validator = Validator::isObject();

$obj = new stdClass();
$obj->name = 'John';
$result = $validator->validate($obj); // Returns: an empty stdClass (no schema, so no properties are kept)
$result = $validator->passthrough()->validate($obj); // Returns: stdClass with name = 'John'

// With schema definition
$configValidator = Validator::isObject([
    'debug' => Validator::isBool()->default(false),
    'timeout' => Validator::isInt()->min(1)->default(30),
    'host' => Validator::isString()->required()
]);

$config = new stdClass();
$config->debug = true;
$config->host = 'localhost';
$validConfig = $configValidator->validate($config);
```

**Parameters:**

- `$schema` (optional): Array mapping property names to `FieldValidator` instances

**Returns:** `ObjectValidator` instance with schema validation capabilities.

Only `stdClass` is accepted without coercion. With `coerce()`, associative arrays (and the ambiguous
empty array) are converted to `stdClass`; non-empty lists and arbitrary object instances are rejected.

**See also:** [Object & Schema Validation Guide](../guides/object-validation.md) (`coerceAll()`, `passthrough()`, `strict()`, and schema patterns).

---

### `isBool(?string $message = null): BoolValidator`

Creates a validator for boolean values.

```php
$validator = Validator::isBool();
$result = $validator->validate(true); // Returns: true (bool)

// With coercion for string inputs
$coercingValidator = Validator::isBool()->coerce();
$result = $coercingValidator->validate('true'); // Returns: true (bool)
$result = $coercingValidator->validate('1'); // Returns: true (bool)
$result = $coercingValidator->validate('false'); // Returns: false (bool)
```

With `coerce()`, a string is converted when it is, case-insensitively, `true` / `on` / `1` (to `true`) or `false` / `off` / `0` (to `false`). Surrounding whitespace is trimmed first (`'true '` → `true`). The integers `1` and `0` convert the same way; floats are never converted. An empty or whitespace-only string becomes `null`. Anything else (`'yes'`, `2`, arrays, objects) is left as-is and fails boolean type validation with `ValidationException`.

**Returns:** `BoolValidator` instance with boolean-specific validation methods.

---

### `isInstance(string $className, ?string $message = null): InstanceValidator`

Creates a validator for values that must be an instance of a class, interface, or enum. The check is
`instanceof`, so subclasses and interface implementations pass, and the instance is returned
unchanged.

```php
$validator = Validator::isInstance(DateTimeInterface::class);
$result = $validator->validate(new DateTimeImmutable()); // Returns: the same instance

$validator->validate('2026-10-06'); // Throws: INVALID_TYPE, params ['expected' => 'DateTimeInterface']

// Combine with the base API like any other validator
$schema = Validator::isAssociative([
    'published_at' => Validator::isInstance(DateTimeInterface::class)->required(),
    'tags' => Validator::isInstance(ArrayObject::class)->defaultUsing(static fn() => new ArrayObject()),
]);
```

**Parameters:**

- `$className`: Class, interface, or enum name, usually given as `Foo::class`. A leading backslash is
  ignored. A name that does not exist throws `InvalidArgumentException` immediately.

There is no meaningful conversion into an arbitrary object, so `coerce()` only applies the form-safe
rule (`''` becomes `null`). Use `isObject()` instead when you need to validate the properties of a
`stdClass` against a schema; `isInstance()` checks the type only.

**Returns:** `InstanceValidator` instance.

---

### `anyOf(array $validators, ?string $message = null): FieldValidator`

Creates a validator that passes if ANY of the provided validators pass. Perfect for mixed-type validation.

```php
// Mixed type validation - accepts string, int, or float
$flexibleId = Validator::anyOf([
    Validator::isInt()->positive(),
    Validator::isString()->uuid(),
    Validator::isString()->pattern('/^[A-Z]{3}-\d{4}$/D')
]);

$result1 = $flexibleId->validate(123); // Valid (positive int)
$result2 = $flexibleId->validate('550e8400-e29b-41d4-a716-446655440000'); // Valid (UUID)
$result3 = $flexibleId->validate('ABC-1234'); // Valid (custom pattern)

// Array of mixed types
$mixedArray = Validator::isArray()->items(
    Validator::anyOf([
        Validator::isString(),
        Validator::isInt(),
        Validator::isFloat()
    ])
);
```

**Parameters:**

- `$validators`: Array of `FieldValidator` instances, at least one must pass
- `$message` (optional): Custom error message if all validators fail

**Returns:** `FieldValidator` instance that accepts any type matching at least one validator.

---

### `allOf(array $validators, ?string $message = null): FieldValidator`

Creates a validator that passes if ALL of the provided validators pass. Useful for combining multiple constraints.

```php
// String that must satisfy multiple conditions
$strictString = Validator::allOf([
    Validator::isString()->minLength(5),
    Validator::isString()->maxLength(20),
    Validator::isString()->pattern('/^[A-Za-z]+$/D'),
    Validator::isString()->satisfies(
        fn($value) => !in_array(strtolower($value), ['admin', 'root']),
        'Cannot be reserved word'
    )
]);

$result = $strictString->validate('HelloWorld'); // Valid (passes all conditions)

// Schema validation with combined constraints
$userSchema = Validator::isAssociative([
    'name' => Validator::allOf([
        Validator::isString()->minLength(2),
        Validator::isString()->maxLength(50)
    ])->required() // required() belongs on the combinator: operands are not run for a null value
]);
```

**Parameters:**

- `$validators`: Array of `FieldValidator` instances that must all pass
- `$message` (optional): Custom error message if any validator fails

**Returns:** `FieldValidator` instance that requires all validators to pass.

---

### `not(FieldValidator $validator, ?string $message = null): FieldValidator`

Creates a validator that passes if the provided validator does NOT pass. Perfect for exclusion logic.

```php
// String that is NOT an email
$notEmail = Validator::not(
    Validator::isString()->email(),
    'Value must not be an email address'
);

$result1 = $notEmail->validate('hello world'); // Valid (not an email)
$result2 = $notEmail->validate(123); // Valid (not an email)

// User status that cannot be banned or suspended
$validStatus = Validator::not(
    Validator::isString()->in(['banned', 'suspended']),
    'User cannot have banned or suspended status'
);

$result3 = $validStatus->validate('active'); // Valid
$result4 = $validStatus->validate('pending'); // Valid
```

**Parameters:**

- `$validator`: The `FieldValidator` instance that must fail
- `$message` (optional): Custom error message if the validator passes

**Returns:** `FieldValidator` instance that passes when the provided validator fails.

Combinators are **pass/fail checks**. They return the input value unchanged: coercion,
transformations, and defaults configured on the operand validators influence only whether an
operand passes, never the output. On failure they report a single `ANY_OF`, `ALL_OF`, or `NONE_OF`
error; the operands' own errors are not surfaced. `coerce()` on the combinator itself is a no-op.

```php
Validator::anyOf([
    Validator::isInt()->coerce(),
    Validator::isBool(),
])->validate('5'); // Returns: '5' (the string; the int operand only decided that it passes)
```

## Usage Patterns

### Basic Validation

```php
// Create validator and validate immediately
$email = Validator::isString()->email()->validate('user@example.com');
$age = Validator::isInt()->min(0)->validate(25);
$price = Validator::isFloat()->positive()->validate(19.99);
```

### Reusable Validators

```php
// Create once, use multiple times
$emailValidator = Validator::isString()->email();

$email1 = $emailValidator->validate('user1@example.com');
$email2 = $emailValidator->validate('user2@example.com');
$email3 = $emailValidator->validate('user3@example.com');
```

### Cloning Validators for Variations

Use `clone()` to fork a base pipeline without sharing state:

```php
$baseEmail = Validator::isString()
    ->email()
    ->pipe('trim', 'strtolower');

$requiredEmail = $baseEmail->clone()->required();
$nullableEmail = $baseEmail->clone()->default(null);

$requiredEmail->validate('USER@EXAMPLE.COM'); // 'user@example.com'
$nullableEmail->validate(null);               // null (default applied)
```

`clone()` performs a deep copy, including nested schemas/item validators, so modifications on the clone never leak back to the original.

### Complex Schema Validation

```php
$orderValidator = Validator::isAssociative([
    'id' => Validator::isInt()->positive()->required(),
    'customer' => Validator::isAssociative([
        'name' => Validator::isString()->required()->minLength(2),
        'email' => Validator::isString()->email()->required(),
        'phone' => Validator::isString()->pattern('/^\+?[1-9]\d{1,14}$/D')
    ])->required(),
    'items' => Validator::isArray()->items(
        Validator::isAssociative([
            'product_id' => Validator::isInt()->positive()->required(),
            'quantity' => Validator::isInt()->min(1)->required(),
            'price' => Validator::isFloat()->positive()->required()
        ])
    )->required(),
    'total' => Validator::isFloat()->positive()->required(),
    'paid' => Validator::isBool()->default(false)
]);
```

### Method Chaining

All factory methods return validator instances that support fluent method chaining:

```php
$complexValidator = Validator::isString()
    ->required()
    ->minLength(8)
    ->maxLength(100)
    ->pattern('/^[A-Za-z0-9]+$/D')
    ->satisfies(
        fn($value) => !in_array(strtolower($value), ['password', '123456']),
        'Value cannot be a common weak password'
    );
```

## Error Handling

All validators created by the factory support both validation methods:

### Exception-Based Validation

```php
try {
    $result = Validator::isString()->email()->validate('invalid-email');
} catch (ValidationException $e) {
    echo 'Validation failed: ' . implode(', ', array_map(fn($err) => $err->getMessage(), $e->getErrors()));
}
```

### Tuple-Based Validation

```php
[$valid, $data, $errors] = Validator::isString()->email()->tryValidate('invalid-email');

if ($valid) {
    echo 'Valid email: ' . $data;
} else {
    // $errors is a list of ValidationError objects
    echo 'Errors: ' . implode(', ', array_map(fn($e) => $e->getMessage(), $errors));
}
```

## Best Practices

### 1. Use Specific Types

Choose the most specific validator type for your data:

```php
// Good: Specific types
$age = Validator::isInt()->min(0)->max(150);
$price = Validator::isFloat()->positive()->multipleOf(0.01);
$email = Validator::isString()->email();

// Avoid: Generic validation
$age = Validator::isString(); // Age should be an integer
```

### 2. Create Reusable Validators

For commonly used validation patterns, create reusable validators:

```php
class CommonValidators
{
    public static function email(): StringValidator
    {
        return Validator::isString()->email();
    }

    public static function positiveInt(): IntValidator
    {
        return Validator::isInt()->positive();
    }

    public static function money(): FloatValidator
    {
        return Validator::isFloat()->positive()->multipleOf(0.01);
    }
}

// Usage
$email = CommonValidators::email()->validate('user@example.com');
$price = CommonValidators::money()->validate(19.99);
```

### 3. Schema Organization

For complex schemas, organize them logically:

```php
class UserSchemas
{
    public static function registration(): AssociativeValidator
    {
        return Validator::isAssociative([
            'personal_info' => self::personalInfo()->required(),
            'account_info' => self::accountInfo()->required(),
            // A default is returned as given, not run through the nested schema
            'preferences' => self::preferences()->default(['theme' => 'light', 'notifications' => true])
        ]);
    }

    private static function personalInfo(): AssociativeValidator
    {
        return Validator::isAssociative([
            'first_name' => Validator::isString()->required()->minLength(1),
            'last_name' => Validator::isString()->required()->minLength(1),
            'email' => Validator::isString()->email()->required()
        ]);
    }

    private static function accountInfo(): AssociativeValidator
    {
        return Validator::isAssociative([
            'username' => Validator::isString()->required()->minLength(3),
            'password' => Validator::isString()->required()->minLength(8)
        ]);
    }

    private static function preferences(): AssociativeValidator
    {
        return Validator::isAssociative([
            'theme' => Validator::isString()->in(['light', 'dark'])->default('light'),
            'notifications' => Validator::isBool()->default(true)
        ]);
    }
}
```

## Type-Specific Methods

### Array Methods

#### `items(FieldValidator $validator): static`

Sets validation rules for each item in the array.

```php
// Array of strings
$stringArray = Validator::isArray()->items(Validator::isString());
$result = $stringArray->validate(['hello', 'world']); // Valid

// Array of validated emails
$emailArray = Validator::isArray()->items(
    Validator::isString()->email()
);
$emails = $emailArray->validate(['user@example.com', 'admin@site.org']);

// Complex item validation
$userArray = Validator::isArray()->items(
    Validator::isAssociative([
        'name' => Validator::isString()->required(),
        'age' => Validator::isInt()->min(0)->max(120)
    ])
);
```

**Parameters:**

- `$validator`: `FieldValidator` instance to apply to each array item

**Returns:** `ArrayValidator` instance with item validation configured.

---

#### `filterEmpty(): static`

Removes empty values (empty strings and `null`) from arrays and automatically reindexes them to maintain the indexed array structure.

```php
// Basic filtering
$validator = Validator::isArray()->filterEmpty();
$result = $validator->validate(['apple', '', 'banana', null, 'cherry']);
// Result: ['apple', 'banana', 'cherry'] (reindexed as [0, 1, 2])

// Combined with item validation
$emailValidator = Validator::isArray()
    ->filterEmpty()                    // Empty values are removed...
    ->items(Validator::isString()->email()); // ...before the remaining items are validated

// Form data processing
$tagsValidator = Validator::isArray()
    ->filterEmpty()                           // Remove empty form inputs
    ->items(Validator::isString()->minLength(2)); // Validate remaining tags

$formTags = ['php', '', 'javascript', null, 'css'];
$result = $tagsValidator->validate($formTags); // Result: ['php', 'javascript', 'css']
```

**Returns:** `ArrayValidator` instance with empty value filtering enabled.

**Note:** Only removes empty strings (`''`) and `null` values. Other falsy values like `0`, `false`, or `'0'` are preserved.

`filterEmpty()` and `items()` are settings, not pipeline steps: wherever they appear in the chain, filtering happens first, then item validation, and only then the pipeline (`minItems()`, `satisfies()`, `pipe()`, ...) in the order written.

---

#### `notEmpty(?string $message = null): static`

Ensures the array contains at least one item. It behaves like `minItems(1)` but reports the `NOT_EMPTY` code (rather than `ARRAY_TOO_FEW_ITEMS`) with a clearer default message.

```php
$validator = Validator::isArray()->notEmpty();
$validator->validate([1]); // Valid
$validator->validate([]); // Throws ValidationException
```

**Parameters:**

- `$message` (optional): Custom error message when the array is empty

**Returns:** `ArrayValidator` instance with non-empty validation enabled.

---

#### `uniqueField(string $fieldName, ?string $message = null): static`

Validates that a nested field is unique across all array items. All members of a duplicate group receive errors with field-level error paths automatically. Items where the field is null or missing are skipped. Works with associative arrays and objects.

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

$result = $schema->validate([
    'symlinks' => [
        ['destination' => '/var/www/public'],
        ['destination' => '/var/www/storage'],
    ],
]); // Valid

// Duplicate destination throws ValidationException with paths
// 'symlinks.0.destination' and 'symlinks.1.destination'
$schema->validate([
    'symlinks' => [
        ['destination' => '/same'],
        ['destination' => '/same'],
    ],
]);
```

**Parameters:**

- `$fieldName`: The field name to check for uniqueness
- `$message` (optional): Custom error message for duplicate values

**Returns:** `ArrayValidator` instance with unique-field validation enabled.

**See Also:** [Array Validation Guide - Cross-Item Validation](../guides/array-validation.md#cross-item-validation)

---

## Universal Methods

All validators created by the factory methods inherit these universal methods from `FieldValidator`:

### `nullifyEmpty(): static`

Converts an empty string (`''`) or an empty array (`[]`) to `null`. It is a pipeline step, so it runs in the order written and after the type check.

```php
// Empty string from a form becomes null
$name = Validator::isString()
    ->nullifyEmpty()
    ->validate(''); // Returns: null (not '')

// Whitespace-only input: trim first
$name = Validator::isString()
    ->pipe('trim')
    ->nullifyEmpty()
    ->validate('   '); // Returns: null

// Empty list becomes null
$tags = Validator::isArray()
    ->nullifyEmpty()
    ->validate([]); // Returns: null

// Combined with defaults
$validator = Validator::isString()
    ->nullifyEmpty()           // Empty strings → null
    ->default('Not provided'); // Use default for null values
```

**When to use it:**

- **Strings**: `isString()->coerce()` keeps `''` as a legitimate string, so `nullifyEmpty()` is how an empty text field becomes "no value"
- **Lists**: turn `[]` into `null` so `required()` or `default()` can act on it
- **Not needed for numbers and booleans**: `coerce()` already converts `''` to `null` on those validators, before the type check. Without `coerce()`, `''` fails their type check before `nullifyEmpty()` ever runs

**Returns:** Same validator instance for method chaining.

---

### `required(?string $message = null): static`

Marks the field as required, meaning the final value cannot be `null` (a missing schema key counts as `null`). It is a flag, not a pipeline step: wherever it appears in the chain, it is checked last, after the pipeline and after `default()` has had its chance. An empty string or empty array is not `null` and satisfies `required()`; combine it with `nullifyEmpty()` or `notEmpty()` to reject those.

**Parameters:**

- `$message` (optional): Custom error message for required validation

```php
// Required string validation with default message
$validator = Validator::isString()->required();
// Error: "Value is required"

// Required with custom error message
$nameValidator = Validator::isString()->required('Name is mandatory');
// Error: "Name is mandatory"

// Required with other constraints
$emailValidator = Validator::isString()
    ->required('Email address is required')
    ->email();

// All fields are optional by default
$optionalString = Validator::isString(); // No required() call
```

---

### `coerce(): static`

Enables type coercion of the input, applied once before the type check. It is form-safe on its own: an empty string becomes `null` on every typed validator except `isString()`.

```php
// Form-safe integer coercion
$quantity = Validator::isInt()->coerce();
$quantity->validate('5'); // Returns: 5
$quantity->validate('');  // Returns: null (not 0)

// String coercion
$stringValidator = Validator::isString()->coerce();
$result = $stringValidator->validate(123); // Returns: '123' (string)

// Coercion is disabled by default
$strictString = Validator::isString(); // No coerce() call
```

Integer coercion does not truncate decimal strings. Integers widen to float without `coerce()`; float
coercion is only required for numeric string input. `isAssociative()` and `isObject()` convert only
between each other's shapes, while `isArray()->coerce()` also wraps a scalar into a one-item list and
reindexes an array with only integer keys (an array with string keys is rejected). `isString()->coerce()`
converts integers only. The full reference is in
[Core Concepts - Coercion Reference](../getting-started/core-concepts.md#coercion-reference).

---

### `default(mixed $value): static`

Sets a default value used when the value is `null` after the pipeline has run. Like `required()`, it is a flag: its position in the chain does not matter. The default is returned exactly as given. It is not coerced, validated, or passed through the pipeline, so on a schema validator `->default([])` yields `[]`, not an array filled with the nested fields' defaults.

Scalars and flat arrays (no nested objects) are safe because PHP copies them by value. Object defaults and arrays containing objects are returned as-is, sharing the same object handles across runs; use `defaultUsing()` when the default contains any mutable objects.

```php
$validator = Validator::isString()
    ->nullifyEmpty() // Empty strings become null
    ->default('N/A'); // Use default for null values

$result = $validator->validate(''); // Returns: 'N/A'
```

---

### `defaultUsing(callable $factory): static`

Invokes the factory whenever validation resolves to null, so each validation run receives a fresh default value.

```php
$validator = Validator::isObject()->defaultUsing(
    static fn() => (object) ['active' => true],
);

$result = $validator->validate(null); // Returns a new stdClass each time
```

Use this whenever the default contains mutable objects — whether a plain object or an array with nested objects. Each call to `validate()` will invoke the factory and receive a fresh instance.

---

### `outputKey(string $key): static`

**Schema fields only.** Emits the validated value under a different key than the input field. Only applies when the validator is used inside `Validator::isAssociative()` or `Validator::isObject()`.

```php
$schema = Validator::isAssociative([
    'service_id' => Validator::isString()->uuid()->outputKey('service'),
]);

$result = $schema->validate(['service_id' => '550e8400-e29b-41d4-a716-446655440000']);
// Result: ['service' => '550e8400-...'] (not 'service_id')
```

**Parameters:**

- `$key`: The key to use in the output structure

Output keys must be unique within a schema: if two fields resolve to the same output key (two `outputKey()` targets, or an `outputKey()` that names another field's input key), `Validator::isAssociative()` and `Validator::isObject()` throw `InvalidArgumentException` when the schema is built.

**Returns:** Same validator instance for method chaining.

**See Also:** [Object & Schema Validation Guide](../guides/object-validation.md#output-key-remapping)

---

### `enum(string $enumClass, ?string $message = null): static`

**Available on:** All validators (`FieldValidator` base)

Validates against a PHP `BackedEnum` or `UnitEnum`.

**BackedEnum:** The value must be `int` or `string` and must match one of the enum’s backed values (`tryFrom()`). Non-scalar values fail. Use `enum(StatusEnum::class)` instead of `in(array_map(fn($e) => $e->value, StatusEnum::cases()))`.

**UnitEnum** (non-backed): The value must be an instance of the enum, or a `string` equal to one of the case names (`$case->name`). Other types fail.

```php
// BackedEnum
enum StatusEnum: string { case Active = 'active'; case Pending = 'pending'; }

$validator = Validator::isString()->enum(StatusEnum::class);
$validator->validate('active');   // Valid
// $validator->validate('unknown'); // ❌ ValidationException

// With coercion (form input)
$priority = Validator::isInt()->coerce()->enum(PriorityEnum::class);
$priority->validate('2'); // Valid (coerced to 2)

// UnitEnum (matched by case name)
enum ColorEnum { case Red; case Green; case Blue; }

$color = Validator::isString()->enum(ColorEnum::class);
$color->validate('Red'); // Valid
// $color->validate(ColorEnum::Blue); // invalid: isString() runs before enum()
```

`enum()` validates the value but does not convert it: `'active'` stays the string `'active'`. To get the enum case, add `->transform(fn($v) => StatusEnum::from($v))`. When the input is already an enum **case instance**, use `Validator::isInstance(ColorEnum::class)` instead.

**Parameters:**

- `$enumClass`: Fully qualified enum class name (`BackedEnum` or `UnitEnum`, e.g. `StatusEnum::class`)
- `$message` (optional): Custom error message for invalid values

**Returns:** Same validator instance for method chaining.

**Throws:** `InvalidArgumentException` if `$enumClass` is not a `BackedEnum` or `UnitEnum`.

---

### `const(mixed $value, ?string $message = null): static`

**Available on:** All validators (`FieldValidator` base)

Restricts the value to exactly one allowed constant using strict comparison (`===`), with one exception: an integer and a float of the same numeric value are equal, so `isFloat()->const(1)` accepts `1.0`. For a single allowed value, prefer `const()` over `in([x])` for clearer intent.

```php
// Single-value validation
$status = Validator::isString()->const('active');
$status->validate('active'); // Valid
// $status->validate('pending'); // ❌ ValidationException

// With coercion
$version = Validator::isInt()->coerce()->const(1);
$version->validate('1'); // Valid (coerced to 1)

// Custom message
$draft = Validator::isString()->const('draft', 'Status must be draft');
```

**Parameters:**

- `$value`: The single allowed value (compared using strict equality)
- `$message` (optional): Custom error message for invalid values

**Returns:** Same validator instance for method chaining.

---

### `in(array $values, ?string $message = null): static`

**Available on:** `StringValidator`, `IntValidator`, `FloatValidator`, `BoolValidator` only

Restricts the value to one of the specified allowed values. It is a pipeline step and runs in the order written.

```php
// String with allowed values
$status = Validator::isString()
    ->in(['active', 'inactive', 'pending'], 'Invalid status')
    ->validate('active'); // Valid

// Integer with allowed values
$priority = Validator::isInt()
    ->in([1, 2, 3, 4, 5], 'Priority must be 1-5')
    ->validate(3); // Valid

// Execution order matters
$validator = Validator::isString()
    ->pipe('trim', 'strtolower')  // Transform first
    ->in(['yes', 'no'])        // Then validate allowed values
    ->validate('  YES  '); // Valid (becomes 'yes' after transformation)
```

**Parameters:**

- `$values`: Array of allowed values (compared using strict equality, except that an integer and a float of the same numeric value are equal)
- `$message` (optional): Custom error message for invalid values

**Note:** This method is not available on the array, schema, or instance validators, as it doesn't make semantic sense for complex types.

---

## Instance Logical Combinators

All validators support enhanced logical combinators for complex validation scenarios:

### `satisfiesAny(array $validations, ?string $message = null): static`

Validates that the value passes ANY of the provided validators or callables.

```php
// Mixed validation - accepts multiple validator types
$flexibleValidator = Validator::isString()
    ->satisfiesAny([
        Validator::isString()->email(),
        Validator::isString()->url(),
        fn($v) => filter_var($v, FILTER_VALIDATE_IP) !== false
    ], 'Must be email, URL, or IP address');

$result1 = $flexibleValidator->validate('user@example.com'); // Valid (email)
$result2 = $flexibleValidator->validate('https://example.com'); // Valid (URL)
$result3 = $flexibleValidator->validate('192.168.1.1'); // Valid (IP)
```

---

### `satisfiesAll(array $validations, ?string $message = null): static`

Validates that the value passes ALL of the provided validators or callables.

```php
// Complex validation combining multiple rules
$strongPassword = Validator::isString()
    ->minLength(8)
    ->satisfiesAll([
        fn($v) => preg_match('/[A-Z]/', $v), // Has uppercase
        fn($v) => preg_match('/[a-z]/', $v), // Has lowercase
        fn($v) => preg_match('/[0-9]/', $v), // Has number
        fn($v) => preg_match('/[!@#$%^&*]/', $v) // Has special char
    ], 'Password must contain uppercase, lowercase, number, and special character');
```

---

### `satisfiesNone(array $validations, ?string $message = null): static`

Validates that the value satisfies NONE of the provided validators or callables.

```php
// Exclusion validation - value must not match any pattern
$safeUsername = Validator::isString()
    ->satisfiesNone([
        fn($v) => in_array(strtolower($v), ['admin', 'root', 'user']),
        fn($v) => preg_match('/^\d+$/', $v), // Not all numbers
        Validator::isString()->email() // Not an email format
    ], 'Username cannot be reserved word, all numbers, or email format');
```

---

### `satisfies(callable|FieldValidator $validation, ?string $message = null, ?string $code = null, array $params = []): static`

Custom validation accepting both callables and `FieldValidator` instances. A callable receives `($value, $key, $input)` and is skipped when the value is `null`. `$code` sets the structured error code (default `CUSTOM`), and `$params` are recorded on the error and fill `{name}` placeholders in the message. A `FieldValidator` operand is a pass/fail check: the value is not changed by it and its own errors are not surfaced.

```php
// Using callable
$positiveNumber = Validator::isInt()
    ->satisfies(fn($v) => $v > 0, 'Must be positive');

// Using FieldValidator instance
$emailOrPhone = Validator::isString()
    ->satisfies(
        Validator::isString()->email(),
        'Must be valid email format'
    );

// Context-aware validation
$passwordConfirm = Validator::isString()
    ->satisfies(
        function ($value, $key, $input) {
            return isset($input['password']) && $value === $input['password'];
        },
        'Password confirmation must match'
    );
```

## See Also

- [String Validation Guide](../guides/string-validation.md) - String-specific methods and examples
- [Numeric Validation Guide](../guides/numeric-validation.md) - Integer and float methods and examples
- [Array Validation Guide](../guides/array-validation.md) - Array validation methods and examples
- [Object & Schema Validation Guide](../guides/object-validation.md) - Object and schema validation methods
- [Getting Started Guide](../getting-started/basic-usage.md) - Basic usage patterns
