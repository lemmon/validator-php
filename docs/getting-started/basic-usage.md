# Basic Usage

This guide covers the fundamental concepts and usage patterns of the Lemmon Validator.

## The Validator Factory

All validation starts with the `Validator` factory class, which provides static methods to create specific validator instances:

```php
use Lemmon\Validator\Validator;

// Create validators for different types
$stringValidator = Validator::isString();
$intValidator = Validator::isInt();
$floatValidator = Validator::isFloat();
$arrayValidator = Validator::isArray();
$objectValidator = Validator::isObject();
$associativeValidator = Validator::isAssociative();
$boolValidator = Validator::isBool();
$instanceValidator = Validator::isInstance(DateTimeInterface::class);
```

## Basic Validation Pattern

Every validator follows the same pattern:

1. **Create** a validator
2. **Configure** it with rules (optional)
3. **Validate** the data

```php
// 1. Create and configure
$validator = Validator::isString()
    ->required()
    ->minLength(3)
    ->email();

// 2. Validate (throws exception on failure)
try {
    $result = $validator->validate('user@example.com');
    echo "Valid email: " . $result;
} catch (ValidationException $e) {
    echo "Validation failed: " . implode(', ', array_map(fn($err) => $err->getMessage(), $e->getErrors()));
}
```

## Two Validation Methods

### `validate()` - Exception-based

Throws a `ValidationException` if validation fails:

```php
$validator = Validator::isInt()->min(1)->max(100);

try {
    $result = $validator->validate(50); // Returns: 50
    echo "Valid: " . $result;
} catch (ValidationException $e) {
    echo "Invalid: " . implode(', ', array_map(fn($err) => $err->getMessage(), $e->getErrors()));
}
```

### `tryValidate()` - Tuple-based

Returns a tuple `[bool $valid, mixed $data, array $errors]`, where `$errors` is a flat list of
`ValidationError` objects (empty on success):

```php
$validator = Validator::isString()->email();

[$valid, $data, $errors] = $validator->tryValidate('invalid-email');

if ($valid) {
    echo "Valid email: " . $data;
} else {
    echo "Errors: " . implode(', ', array_map(fn($e) => $e->getMessage(), $errors));
    // Each error also exposes getPath(), getSegments(), getCode(), and getParams()
}
```

## Common Validator Methods

All validators inherit these methods from `FieldValidator`:

### Required vs Optional

```php
// Optional by default (accepts null)
$optional = Validator::isString();
[$valid, $data, $errors] = $optional->tryValidate(null); // $valid = true, $data = null

// Required (rejects null)
$required = Validator::isString()->required();
[$valid, $data, $errors] = $required->tryValidate(null); // $valid = false
```

### Default Values

```php
$withDefault = Validator::isString()->default('Hello World');

[$valid, $data, $errors] = $withDefault->tryValidate(null);
// $valid = true, $data = 'Hello World'
```

### Type Coercion

```php
// Enable automatic type conversion
$coercing = Validator::isInt()->coerce();

$result = $coercing->validate('123'); // Returns: 123 (integer)
$result = $coercing->validate('');    // Returns: null (form-safe!)
```

> **Form Safety Note**: Empty strings convert to `null` (not `0`/`0.0`/`false`) to prevent dangerous defaults in form handling. See [Core Concepts - Form-Safe Empty String Handling](core-concepts.md#form-safe-empty-string-handling) for details.

Integer coercion accepts integer-form strings but does not truncate decimal strings. `isFloat()`
accepts finite floats and integers (widening integers to float, as PHP's `strict_types` mode does) but
rejects numeric strings unless `coerce()` is enabled. Without `coerce()`, the container validators
keep lists, associative arrays, and `stdClass` strictly apart. The exact conversions each validator
performs are listed in the
[coercion reference](core-concepts.md#coercion-reference).

### Empty String Nullification

`coerce()` does not touch empty strings on `isString()`, because `''` is a legitimate string. Use
`nullifyEmpty()` when an empty text field should count as "no value":

```php
// Convert empty strings to null
$nullifying = Validator::isString()->nullifyEmpty();

$result = $nullifying->validate('');      // Returns: null
$result = $nullifying->validate('hello'); // Returns: 'hello'

// Combined with defaults for form-safe optional fields
$optional = Validator::isString()
    ->nullifyEmpty()           // Empty strings → null
    ->default('Not provided'); // Use default for null

$result = $optional->validate('');        // Returns: 'Not provided'
$result = $optional->validate('John');    // Returns: 'John'

// Numeric fields need no nullifyEmpty(): coerce() already maps '' to null
$safeQuantity = Validator::isInt()
    ->coerce()           // '' → null (not dangerous 0), '5' → 5
    ->required('Quantity is required')
    ->min(1, 'Quantity must be at least 1');

$result = $safeQuantity->validate(''); // ❌ "Quantity is required" (safe!)
$result = $safeQuantity->validate('5'); // Returns: 5
```

**When to use `nullifyEmpty()`:**

- **String fields** where an empty value should be `null`
- **Optional text fields** with meaningful defaults
- **Lists** where `[]` should count as "no value"

`nullifyEmpty()` is a pipeline step and runs after the type check, so it is not a substitute for
`coerce()` on numeric or boolean validators: `Validator::isInt()->nullifyEmpty()->validate('')`
fails with `INVALID_TYPE`.

### Execution Order Matters

**Critical**: Pipeline steps execute in the **exact order written**. This matters for `pipe()`, `transform()`, and `nullifyEmpty()`. Both `required()` and `default()` are flags — their position does not change execution order. `default()` fills in null after the pipeline as a last resort; `required()` enforces presence at the very end.

```php
// Order matters for transformations
$trimThenNullify = Validator::isString()
    ->pipe('trim')        // 1. Remove whitespace
    ->nullifyEmpty();     // 2. Empty strings → null

$trimThenNullify->validate('    '); // Returns: null

$nullifyThenTrim = Validator::isString()
    ->nullifyEmpty()      // 1. Empty strings → null (only if already empty)
    ->pipe('trim');       // 2. Trim whitespace

$nullifyThenTrim->validate('    '); // Returns: '' (empty string)
```

**Real-world form validation pattern:**

```php
// Common pattern: clean input → handle empty → validate requirements
$formValidator = Validator::isAssociative([
    'name' => Validator::isString()
        ->pipe('trim')                    // Clean whitespace
        ->nullifyEmpty()                  // Handle empty fields
        ->required('Name is required'),   // Enforce requirements

    'email' => Validator::isString()
        ->pipe('trim', 'strtolower')      // Clean and normalize
        ->nullifyEmpty()                  // Handle empty fields
        ->email('Invalid email format')   // Validate format
        ->required('Email is required'),  // Enforce requirements

    'age' => Validator::isInt()
        ->coerce()                        // Convert strings to int; '' → null (form-safe)
        ->min(18, 'Must be 18 or older'), // Optional field with constraints
]);
```

### Allowed Values

```php
// Multiple allowed values
$restricted = Validator::isString()->in(['red', 'green', 'blue']);

$result = $restricted->validate('red'); // Valid
$result = $restricted->validate('yellow'); // ❌ ValidationException

// Single allowed value (use const() instead of in([x]))
$exact = Validator::isString()->const('active');
$result = $exact->validate('active'); // Valid
$result = $exact->validate('pending'); // ❌ ValidationException

// PHP BackedEnum validation (StatusEnum: string with cases Active='active', Pending='pending')
$status = Validator::isString()->enum(StatusEnum::class);
$result = $status->validate('active'); // Valid
$result = $status->validate('unknown'); // ❌ ValidationException

// PHP UnitEnum (non-backed): match by case name string; for enum instances use Validator::isInstance()
$color = Validator::isString()->enum(ColorEnum::class);
$result = $color->validate('Red'); // Valid (case name)
$result = $color->validate('Magenta'); // ❌ ValidationException
```

## Schema Validation

For complex data structures, use schema validation:

### Associative Arrays

```php
$userSchema = Validator::isAssociative([
    'name' => Validator::isString()->required(),
    'age' => Validator::isInt()->min(0)->max(150),
    'email' => Validator::isString()->email()
]);

$userData = [
    'name' => 'John Doe',
    'age' => 30,
    'email' => 'john@example.com'
];

$validUser = $userSchema->validate($userData);
```

### Objects (stdClass)

```php
$configSchema = Validator::isObject([
    'debug' => Validator::isBool()->default(false),
    'timeout' => Validator::isInt()->min(1)->default(30)
]);

$config = new stdClass();
$config->debug = true;
$config->timeout = 60;

$validConfig = $configSchema->validate($config);
```

### Plain Arrays

```php
$numbersValidator = Validator::isArray()->items(
    Validator::isInt()->min(0) // Each item must be a non-negative integer
);

$numbers = [1, 2, 3, 4, 5];
$validNumbers = $numbersValidator->validate($numbers);
```

## Error Handling

Validation fails fast per field. Schema validation still collects errors across fields:

```php
$validator = Validator::isString()
    ->required()
    ->minLength(5)
    ->email();

[$valid, $data, $errors] = $validator->tryValidate('ab');

// $errors is a flat list of ValidationError objects:
// [
//     ValidationError(path: '', code: 'STRING_TOO_SHORT', message: 'Value must be at least 5 characters long'),
// ]
```

## Method Chaining

All validator methods modify the validator and return that same instance, enabling fluent chaining:

```php
$complexValidator = Validator::isString()
    ->required()
    ->minLength(8)
    ->maxLength(100)
    ->pattern('/^[A-Za-z0-9]+$/D')
    ->satisfies(
        fn($value) => !in_array(strtolower($value), ['password', '123456']),
        'Password cannot be a common weak password'
    );
```

Because each call mutates the instance, deriving a variant changes the original as well. Fork with
`clone()` when you want both:

```php
$email = Validator::isString()->email();
$requiredEmail = $email->clone()->required(); // $email itself stays optional
```

## Data Transformations

Transform values as part of the pipeline. Transformations run in the order written, alongside the validation rules.

### Basic Transformations

```php
// Same-type sanitization with pipe()
$name = Validator::isString()
    ->pipe('trim', 'strtoupper')  // Multiple string operations
    ->validate('  john doe  '); // Returns: "JOHN DOE"

// Type-changing transformations with transform()
$count = Validator::isString()
    ->transform(fn($v) => explode(',', $v)) // String → Array
    ->transform('count')                    // Array → Int
    ->validate('a,b,c'); // Returns: 3
```

### When to Use Each Method

- **Use `pipe()`** for same-type operations (string → string, array → array). It accepts several callables and reindexes list results
- **Use `transform()`** for type changes (string → array, array → int)
- **Null handling** - `pipe()` skips null values to avoid type errors, `transform()` skips null by default. Use `transform($fn, skipNull: false)` to process null values.

`pipe()` checks that each callable returns the same type it received. A step that changes the type is a bug in the schema and throws `LogicException`; use `transform()` for that step instead. See [Core Concepts](core-concepts.md#pipe---same-type-sanitization).

```php
// Correct usage
$result = Validator::isArray()
    ->pipe('array_unique', 'array_reverse')    // Array operations (same type)
    ->transform(fn($v) => implode(',', $v))    // Array → String (type change)
    ->pipe('trim', 'strtoupper')               // String operations (same type)
    ->validate(['a', 'b', 'a']); // Returns: "A,B"

// Null handling: default behavior (skips null)
$date = Validator::isString()
    ->date()
    ->transform(fn($v) => DateTime::createFromFormat('Y-m-d', $v))
    ->validate(null); // Returns: null (transform skipped, safe)

// Null handling: explicit processing when needed
$withFallback = Validator::isString()
    ->transform(fn($v) => $v ?? 'Not provided', skipNull: false)
    ->validate(null); // Returns: 'Not provided' (transform executed)
```

## Next Steps

- [Core Concepts](core-concepts.md) — Understand the architecture
- [String Validation Guide](../guides/string-validation.md) — Detailed string validation
- [Numeric Validation Guide](../guides/numeric-validation.md) — Integer and float validation
- [Custom Validation Guide](../guides/custom-validation.md) — Create your own validation rules
