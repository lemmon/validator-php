# Core Concepts

Understanding these core concepts will help you make the most of the Lemmon Validator library.

## Architecture Overview

The library follows a clean, hierarchical architecture:

```
Validator (Factory)
    ↓
FieldValidator (Base Class)
    ↓
Specific Validators (StringValidator, IntValidator, etc.)
    ↓
Validation Rules (email(), min(), etc.)
```

## The Validator Factory

The `Validator` class is a factory that creates specific validator instances:

```php
use Lemmon\Validator\Validator;

// Factory methods create specific validators
$string = Validator::isString();    // → StringValidator
$int = Validator::isInt();          // → IntValidator
$float = Validator::isFloat();      // → FloatValidator
$array = Validator::isArray();      // → ArrayValidator
$assoc = Validator::isAssociative(); // → AssociativeValidator
$object = Validator::isObject();    // → ObjectValidator
$bool = Validator::isBool();        // → BoolValidator
$date = Validator::isInstance(DateTimeInterface::class); // → InstanceValidator
```

## FieldValidator - The Base Class

All validators extend `FieldValidator`, which provides:

### Core Validation Methods

- `validate(mixed $value): mixed` - Throws `ValidationException` on failure
- `tryValidate(mixed $value): array` - Returns `[bool $valid, mixed $data, array $errors]`, where `$errors` is a list of `ValidationError` objects (empty on success). On failure `$data` is the input (after coercion, if enabled), not a partially validated result

### Common Configuration

- `required(): static` - Makes the field mandatory
- `default(mixed $value): static` - Sets default value for null inputs; the default is returned as given and is not itself validated
- `defaultUsing(callable $factory): static` - Builds a fresh default for each null input
- `coerce(): static` - Enables automatic type conversion
- `in(array $values): static` - Restricts to specific values (primitive validators only)

### Custom Validation

- `satisfies(callable|FieldValidator $rule, ?string $message = null, ?string $code = null, array $params = []): static` - Custom rule from a callable or another validator

### Instance Logical Combinators

- `satisfiesAll(array $validations): static` - Must pass all validators/callables
- `satisfiesAny(array $validations): static` - Must pass at least one validator/callable
- `satisfiesNone(array $validations): static` - Must NOT pass any validator/callable

### Static Logical Combinators

- `Validator::allOf(array $validators)` - Creates validator that must pass all validators
- `Validator::anyOf(array $validators)` - Creates validator that must pass at least one validator
- `Validator::not(FieldValidator $validator)` - Creates validator that must NOT pass the validator

Combinators, and validators passed to `satisfies()`, are used as pass/fail checks only. The value
continues through the chain unchanged: coercion, transformations, and defaults configured on an
operand do not affect the output. `required()` on an operand does not make the outer value
required, because the outer rule is skipped for `null` and the operand never sees a missing value;
call `required()` on the combinator itself. (It still applies to whatever the operand itself
evaluates, such as a value the operand's own coercion turns into `null`.) `contains()` never counts
a `null` item as a match, nor an item the operand turns into `null`, so its operand needs no
`required()`.

## Type-Specific Validators

Each validator handles a specific PHP type and provides relevant methods:

### StringValidator

```php
Validator::isString()
    ->notEmpty()       // Non-empty string
    ->minLength(3)      // Minimum length
    ->maxLength(100)    // Maximum length
    ->email()           // Email format
    ->url()             // URL format
    ->pattern('/regex/') // Custom regex
    // ... and more
```

### IntValidator & FloatValidator

Both share numeric constraints via `NumericConstraintsTrait`:

```php
Validator::isInt()
    ->min(0)            // Minimum value
    ->max(100)          // Maximum value
    ->positive()        // Must be > 0
    ->multipleOf(5)     // Must be divisible by 5

Validator::isFloat()
    ->min(0.0)          // Same methods for floats
    ->max(100.0)
    ->positive()
    ->multipleOf(0.01)  // Precision control
```

### ArrayValidator

```php
Validator::isArray()                    // Plain indexed array
Validator::isArray()->notEmpty()        // At least one item
Validator::isArray()->items($itemValidator) // With item validation
```

### AssociativeValidator & ObjectValidator

```php
Validator::isAssociative($schema)       // Associative array with schema
Validator::isObject($schema)            // stdClass object with schema
// Optional on both: ->coerceAll(), ->passthrough() (keep undeclared keys unvalidated),
// ->strict() (reject undeclared keys)
```

## Validation Flow

Understanding the validation flow helps debug and optimize your validators:

1. **Type Coercion** - If enabled, attempt type conversion (empty strings become `null` for every typed validator except `isString()`; the type-agnostic combinators `anyOf()`/`allOf()`/`not()` don't coerce)
2. **Type Validation** - Check value type (skipped for null — lets the pipeline and default/required handle it)
3. **Pipeline Execution** - Validations and transformations run in the order written (fail-fast per field)
4. **Default** - Last-resort fallback: if the result is null and a default exists, apply it
5. **Required** - Single check, always last: if the value is still null after default, fail

`default()` and `required()` are both flags — their position in the fluent chain does not change when they are evaluated. `default()` always applies after the pipeline as the last-resort fallback for null. `required()` always enforces presence at the very end, after default has had its chance.

## Data Transformations

Transformations are pipeline steps: they run in the order written, between the validation rules around them, and each one hands its result to the next step.

### Two Types of Transformations

#### `transform()` - Type-Changing Transformations

The `transform()` method replaces the value with whatever the callable returns, including a value of a different type:

```php
$result = Validator::isString()
    ->transform(fn($v) => explode(',', $v)) // String → Array (type changes)
    ->validate('a,b,c'); // Returns: ['a', 'b', 'c']
```

**Key Characteristics:**

- **Returns exactly what the callable produces** - No coercion or normalization is applied to the result
- **Single callable** - One transformation per call
- **Not caught** - An exception thrown by the callable (other than `ValidationException`) propagates out of `validate()` and `tryValidate()`; validate the format first, then transform
- **Null handling** - `transform()` skips null by default (most type conversions don't need null). Use `transform($fn, skipNull: false)` to process null values.

**Null Handling Examples:**

```php
// Default behavior: skips null (most common case)
$result = Validator::isString()
    ->date()
    ->transform(fn($v) => DateTime::createFromFormat('Y-m-d', $v))
    ->validate(null); // Returns: null (transform skipped, no error)

// Explicit null processing: when you need to handle null
$result = Validator::isString()
    ->transform(fn($v) => $v ?? 'N/A', skipNull: false)
    ->validate(null); // Returns: 'N/A' (transform executed on null)

// Converting null to empty array
$result = Validator::isArray()
    ->transform(fn($v) => $v === null ? [] : $v, skipNull: false)
    ->validate(null); // Returns: [] (null converted to empty array)
```

#### `pipe()` - Same-Type Sanitization

The `pipe()` method applies one or more callables in sequence. It is meant for operations that keep the value's type (trim a string, deduplicate a list):

```php
$result = Validator::isString()
    ->pipe('trim', 'strtoupper', fn($v) => str_replace(' ', '-', $v))
    ->validate('  hello world  '); // Returns: "HELLO-WORLD"
```

**Key Characteristics:**

- **Multiple operations** - Accepts variadic arguments for clean chaining
- **List preservation** - A list stays a list: when a step receives a list and returns an array
  whose keys are all integers (the gaps `array_filter()` leaves), the result is reindexed. String
  keys are never dropped, and `isAssociative()`/`isObject()` never reindex, since their integer
  keys are field names. Turning a list into a map belongs in `transform()`: a non-empty list that
  comes back with a string key throws `LogicException`, because the same step on numeric data
  (`array_combine()` on `['7', '9']`) would look like a sparse list and lose its keys. On
  `isArray()` an empty list throws too (until a `transform()` step), so the bug shows on the first
  run rather than the first non-empty input
- **Null handling** - `pipe()` always skips null values, so optional fields never reach your
  callables. A step may return `null` to say "nothing left"; `required()` then fails
- **Same type, enforced** - Each step must return the same kind of value it received: string, int,
  float, bool, array, or object (a list and a map are both arrays; any object counts as an object).
  PHP arithmetic can return an int from a float (`max($v, 0)` gives the int `0`), so a float step's
  int result is widened back to `0.0`. The reverse is a type change: an int chain stays int, so
  `$n / 2` and overflow, which produce floats, belong in `transform()`. Anything else is a bug in
  the schema, not in the input, so it throws `LogicException` out of `validate()` and
  `tryValidate()` instead of becoming a validation error

```php
Validator::isInt()->pipe('strval')->validate(5);
// LogicException: pipe() changed the type from int to string; use transform() to change the type
```

> [!IMPORTANT]
> **Validate first, then transform.** A callable whose result depends on the input can fail on bad
> input: `DateTimeImmutable::createFromFormat()` and strict `base64_decode()` return `false`. Put
> the rule that rejects such input (`date()`, `base64()`) before the step. Otherwise the bad input
> reaches the next typed callable or `pipe()` check and throws, because the library treats a wrong
> type there as a schema bug. The same goes for int arithmetic that can overflow to a float: bound
> the input (`max()`) before multiplying.

```php
$date = Validator::isString()
    ->date()                                                            // rejects 'garbage' with DATE
    ->transform(fn(string $s) => DateTimeImmutable::createFromFormat('!Y-m-d', $s))
    ->satisfies(fn(DateTimeImmutable $d): bool => $d >= new DateTimeImmutable('2000-01-01'));
```

### Mixing `pipe()` and `transform()`

Together, the two methods support readable chains that deliberately change type:

```php
$result = Validator::isArray()
    ->pipe('array_unique', 'array_reverse')        // List operations; the result is reindexed
    ->transform(fn($v) => implode(',', $v))        // Array → String
    ->pipe('trim', 'strtoupper')                   // String operations
    ->transform('strlen')                          // String → Int
    ->validate(['a', 'b', 'a']); // Returns: 3
```

Each `pipe()` step is checked against the value it received, so after a `transform()` the next
`pipe()` simply works with whatever the transform returned.

### List Preservation

When a `pipe()` step receives a list, it reindexes the result if a PHP array function leaves sparse
integer keys:

```php
// Array pipe operations automatically reindex when needed
$result = Validator::isArray()
    ->pipe('array_filter', 'array_unique') // These might break indexing
    ->validate([1, '', 2, 1, 3]); // Returns: [1, 2, 3] (properly reindexed)

// Associative arrays preserve keys
$result = Validator::isAssociative([
    'name' => Validator::isString(),
    'city' => Validator::isString(),
])
    ->pipe(fn($v) => array_map('strtoupper', $v)) // Keys preserved
    ->validate(['name' => 'john', 'city' => 'paris']);
    // Returns: ['name' => 'JOHN', 'city' => 'PARIS']
```

A pipeline step on a schema validator receives the validated output, so it only sees keys the
schema declares (with `passthrough()`, undeclared keys too, except ones named like a schema
output key; see [Passthrough](../guides/object-validation.md#passthrough-undeclared-keys)).

### Integration with External Libraries

**Philosophy:** The library prioritizes core validation principles over implementing every possible validator. For advanced or specialized validation needs, leveraging external libraries via `satisfies()` is strongly encouraged. This keeps the library focused on what it does best while enabling you to leverage the entire PHP ecosystem.

The transformation system seamlessly integrates with PHP's ecosystem:

```php
use Illuminate\Support\Str;

$slug = Validator::isString()
    ->pipe('trim', fn($v) => Str::lower($v))      // Laravel Str integration
    ->transform(fn($v) => Str::slug($v))          // Create URL slug
    ->validate('  Hello World  '); // Returns: "hello-world"

// Or with Laravel Collections
use Illuminate\Support\Collection;

$processed = Validator::isArray()
    ->transform(fn($v) => collect($v))            // Array → Collection
    ->transform(fn($c) => $c->unique()->values()) // Collection operations
    ->transform(fn($c) => $c->toArray())          // Collection → Array
    ->validate([1, 2, 2, 3]); // Returns: [1, 2, 3]
```

## Execution Order and Fluent API Contract

**Critical Concept**: The fluent API executes methods **in the exact order they are written**. This is fundamental to understanding how validation and transformation work together.

### Transformation Pipeline Order

Pipeline methods (`pipe()`, `transform()`, `nullifyEmpty()`, `satisfies()`, etc.) execute in their written order. `required()` and `default()` are flags — their position does not change execution order:

```php
// Execution order: trim → nullifyEmpty
$validator = Validator::isString()
    ->pipe('trim')        // 1. Trim whitespace
    ->nullifyEmpty();     // 2. Convert empty strings to null

// Input: '    ' (spaces only)
$validator->validate('    '); // Returns: null
// Flow: '    ' → '' → null
```

### Order Matters - Different Results

The same methods in different orders produce different results:

```php
// Case 1: trim() BEFORE nullifyEmpty()
$validator1 = Validator::isString()
    ->pipe('trim')        // 1. Trim whitespace
    ->nullifyEmpty();     // 2. Convert empty strings to null

$result1 = $validator1->validate('   '); // Returns: null

// Case 2: nullifyEmpty() BEFORE trim()
$validator2 = Validator::isString()
    ->nullifyEmpty()      // 1. Convert empty strings to null
    ->pipe('trim');       // 2. Trim whitespace

$validator2->validate('   '); // Returns: '' (empty string)
```

### Real-World Form Validation Example

This execution order is crucial for form validation:

```php
// Common form scenario: trim whitespace, handle empty fields, require non-empty
$nameValidator = Validator::isString()
    ->pipe('trim')                    // Remove leading/trailing spaces
    ->nullifyEmpty()                  // Empty strings become null
    ->required('Name is required');   // Reject null values

// Test cases:
$nameValidator->validate('John');     // Returns: "John"
$nameValidator->validate('  John  '); // Returns: "John" (trimmed)
$nameValidator->validate('');         // ❌ "Name is required"
$nameValidator->validate('    ');     // ❌ "Name is required" (trimmed to empty)
```

### Why This Design?

**Principle of Least Surprise**: The fluent API should work exactly as written. When you write:

```php
->pipe('trim')->nullifyEmpty()->required()
```

You expect: trim → nullify → required check, and that's exactly what happens. Both `required()` and `default()` are flags evaluated after the pipeline, regardless of where they appear in the chain. `default()` fills in null as a last resort, then `required()` enforces presence.

**Flexibility**: Different orders enable different behaviors for different use cases:

```php
// Scenario A: Trim first, then nullify (whitespace-only becomes null)
->pipe('trim')->nullifyEmpty()

// Scenario B: Nullify first, then trim (whitespace-only becomes empty string)
->nullifyEmpty()->pipe('trim')
```

## Error Collection Strategy

The library **fails fast per validator chain**. Schema validation still aggregates errors across fields:

```php
$validator = Validator::isString()
    ->required()
    ->minLength(5)
    ->email();

// Stops at the first failing rule in this chain:
[$valid, $data, $errors] = $validator->tryValidate('ab');
// $errors = [
//     ValidationError(path: '', code: 'STRING_TOO_SHORT', message: 'Value must be at least 5 characters long'),
// ]
```

## Context-Aware Validation

Custom validation functions receive context about the validation:

```php
$validator->satisfies(
    function ($value, $key, $input) {
        // $value - the current field value
        // $key   - the field name inside a schema, the index (as a string) inside a list, '' otherwise
        // $input - the container the field sits in, before its members are validated; null at the root

        return $value !== ($input['forbidden_value'] ?? null);
    },
    'Value cannot match the forbidden value'
);
```

Three details matter when you write cross-field rules:

- **`$input` is the immediate parent, not the whole payload.** A field of a nested schema receives
  that nested array or object; a list item receives the list.
- **Sibling values in `$input` are raw.** They have not been coerced, transformed, or validated, and
  defaults have not been applied. Read them defensively.
- **The container itself has already been prepared by its own validator.** Its coercion and, for
  lists, `filterEmpty()` run before the members are validated. A field of `isObject()->coerce()`
  therefore receives a `stdClass` even when the caller passed an array (and a field of
  `isAssociative()->coerce()` an array even when the caller passed an object), and a list item
  receives the filtered, reindexed list with `$key` as its position in that list.
- **Rules skip `null`.** A `satisfies()` rule on a field never runs when that field is missing or
  null, so it cannot express "required when another field has value X". Put that rule on the
  enclosing schema instead; see
  [Conditional Requirements](../guides/custom-validation.md#conditional-requirements).

## Type Coercion

Without `coerce()`, type factories are strict: integers, floats, lists, associative arrays, and
`stdClass` objects remain distinct. The one exception is `isFloat()`, which widens integers to
floats — the same widening PHP's `strict_types` mode permits — as long as the integer is within
+/-2^53, where every integer still has an exact float representation; beyond that, widening is
rejected rather than silently losing precision. `coerce()` enables the conversions listed in the
[coercion reference](#coercion-reference) below, for example:

```php
// String to Int
$intValidator = Validator::isInt()->coerce();
$result = $intValidator->validate('123'); // Returns: 123 (int)

// Array to Object
$objectValidator = Validator::isObject()->coerce();
$result = $objectValidator->validate(['key' => 'value']); // Returns: stdClass

// Object to Array
$arrayValidator = Validator::isAssociative()->coerce();
$obj = new stdClass(); $obj->key = 'value';
$result = $arrayValidator->validate($obj); // Returns: ['key' => 'value']
```

### Coercion Reference

Coercion runs once, on the raw input, before the type check. A value it cannot convert is left
unchanged and then fails the type check with `INVALID_TYPE`.

`isInt()`, `isFloat()`, and `isBool()` trim surrounding ASCII whitespace (space, tab, newline,
carriage return, vertical tab, form feed) from a string before converting it, so form input such as
`' 42'` or `"true\n"` converts. A whitespace-only string counts as empty and becomes `null`, like
`''`. NUL bytes, non-breaking spaces, and inner whitespace (`'1 000'`) are not trimmed, and a string
that still fails to convert is left as submitted, untrimmed. `isString()` never trims: whitespace is
part of a string's value, so use `pipe('trim')`.

What each validator accepts without `coerce()`, and what `coerce()` additionally converts:

- **`isString()`** accepts strings. `coerce()` converts integers: `123` → `'123'`. `''` stays `''`.
- **`isInt()`** accepts integers. `coerce()` converts integer-form strings within the platform
  range: `'42'`, `'-7'`, `'+5'`, `'007'`, `' 42'`. `''` and whitespace-only → `null`.
- **`isFloat()`** accepts finite floats and integers within +/-2^53. `coerce()` converts numeric
  strings as PHP's `is_numeric()` defines them: `'1.5'`, `'.5'`, `'1e3'`, `"100.50\n"`;
  integer-form strings only within +/-2^53. `''` and whitespace-only → `null`.
- **`isBool()`** accepts booleans. `coerce()` converts, case-insensitively, `'true'`/`'on'`/`'1'`
  (→ `true`) and `'false'`/`'off'`/`'0'` (→ `false`), plus the integers `1` and `0`.
  `''` and whitespace-only → `null`.
- **`isArray()`** accepts lists. `coerce()` reindexes arrays with only integer keys, in their
  existing order (`[0 => 'a', 2 => 'c']` → `['a', 'c']`), and wraps any scalar into a one-item
  list: `'x'` → `['x']`, `0` → `[0]`, `false` → `[false]`. `''` → `null`.
- **`isAssociative()`** accepts non-list arrays and `[]`. `coerce()` converts `stdClass` to an array
  of its public properties. `''` → `null`.
- **`isObject()`** accepts `stdClass`. `coerce()` converts associative arrays and `[]` to
  `stdClass`. `''` → `null`.
- **`isInstance()`** accepts instances of the class. `coerce()` converts only `''` → `null`.
- **`anyOf()`, `allOf()`, `not()`** accept anything. `coerce()` on a combinator is a no-op.

Conversions that are deliberately **not** performed:

- `isString()->coerce()` rejects booleans and floats. A boolean reaching a string field is a
  mistake, not text, and a float has already lost its original spelling (`'1.10'` arrived as `1.1`).
- `isInt()->coerce()` rejects decimal strings (`'12.5'`), scientific notation (`'1e3'`), floats
  (`5.0`), and booleans.
- `isBool()->coerce()` rejects `'yes'`/`'no'`, any integer other than `1` or `0`, and every float
  (`1.0` included), as `isInt()->coerce()` rejects `5.0`.
- `isArray()->coerce()` rejects an array with any non-numeric string key: dropping the keys of a map
  would lose data. It never converts an object. PHP stores numeric-string keys as integers, though,
  so a map keyed by numeric IDs (`{"101": "Alice"}` decoded to an array) cannot be told apart from a
  sparse list: it is reindexed and its keys are lost. Validate such maps with `isAssociative()`.
- `isAssociative()->coerce()` and `isObject()->coerce()` never convert a non-empty list.

`isFloat()` rejects `NAN`, `INF`, and `-INF` with `INVALID_TYPE`, with or without `coerce()`.
Infinity is reachable from external input: a numeric string that overflows, such as `'1e309'`,
casts to `INF`, and `json_decode('1e309')` yields `INF` before validation even starts. Both are
rejected. A `pipe()` step that turns a finite float into `NAN` or `INF` (`PHP_FLOAT_MAX * 2`,
`sqrt(-1.0)`) throws `LogicException`, like an int step that overflows: it is a schema bug, so
bound the value before the step. A `transform()` step can still produce `INF`; when its output must
be finite, add `->satisfies(fn($v) => is_finite($v))` after it. A `default()` is applied after all rules and
returned as given, so a default must itself be finite.

Validation is runtime typed. `validate()` returns `mixed` because `transform()` can intentionally
produce any PHP type; static schema-output inference is not part of the v1.0 API contract.

### Form-Safe Empty String Handling

#### The Problem with Traditional Coercion

In traditional PHP type casting, empty strings convert to "falsy" defaults:

- `(int) ''` → `0`
- `(float) ''` → `0.0`
- `(bool) ''` → `false`

This creates **dangerous scenarios** in real-world applications:

```php
// ❌ DANGEROUS: Traditional PHP behavior
$bankBalance = (int) $_POST['balance']; // Empty field becomes 0!
$itemQuantity = (int) $_POST['quantity']; // Empty field becomes 0!
$isActive = (bool) $_POST['active']; // Empty checkbox becomes false!
```

#### Form-Safe Solution

The Lemmon Validator treats empty strings as **"no value provided"** (`null`) rather than converting to potentially dangerous defaults:

```php
// SAFE: Lemmon Validator behavior
$validator = Validator::isInt()->coerce();
$bankBalance = $validator->validate(''); // Returns: null (not dangerous 0)

$validator = Validator::isFloat()->coerce();
$price = $validator->validate(''); // Returns: null (not dangerous 0.0)

$validator = Validator::isBool()->coerce();
$isActive = $validator->validate(''); // Returns: null (not dangerous false)
```

The same rule applies to the container types — an unfilled field means "no value provided", not "an empty collection":

```php
$validator = Validator::isArray()->coerce();
$tags = $validator->validate(''); // Returns: null (not [])

$validator = Validator::isAssociative()->coerce();
$meta = $validator->validate(''); // Returns: null (not [])

$validator = Validator::isObject()->coerce();
$payload = $validator->validate(''); // Returns: null (not empty stdClass)
```

This keeps `required()` and `default()` meaningful for every type: a required container rejects an unfilled field, and `->coerce()->default([])` expresses "empty field means empty list" explicitly when that is what you want.

The one exception is `isString()`: `''` is a legitimate string value and stays unchanged under coercion. Use `nullifyEmpty()` when an empty string should count as absent. The same reasoning covers the logical combinators (`anyOf()`, `allOf()`, `not()`): they are type-agnostic — `''` is a legitimate value for them, and `coerce()` on the combinator itself is a no-op. Enabling `coerce()` on an operand lets that operand accept the value, but the combinator still returns the original, unconverted input.

#### Real-World Form Scenarios

```php
// Form validation with safe empty string handling
$formValidator = Validator::isAssociative([
    'name' => Validator::isString()->required(), // Must be provided
    'age' => Validator::isInt()->coerce(),       // Empty → null (optional)
    'salary' => Validator::isFloat()->coerce(),  // Empty → null (safe!)
    'active' => Validator::isBool()->coerce(),   // Empty → null (optional)
]);

// Safe handling of empty form fields
$formData = [
    'name' => 'John Doe',
    'age' => '',      // Empty form field
    'salary' => '',   // Empty form field
    'active' => '',   // Empty checkbox
];

[$valid, $result, $errors] = $formValidator->tryValidate($formData);
// Result: ['name' => 'John Doe', 'age' => null, 'salary' => null, 'active' => null]
```

#### Explicit Zero Defaults

If an empty field should become zero, say so with `default()`:

```php
$quantity = Validator::isInt()
    ->coerce()
    ->default(0)  // Explicit zero default
    ->validate(''); // Returns: 0
```

#### `coerce()` vs. `nullifyEmpty()`

The two solve the same problem at different stages:

- `coerce()` converts `''` to `null` **before the type check**, on every typed validator except
  `isString()`. This is what makes numeric, boolean, and container fields form-safe.
- `nullifyEmpty()` is a **pipeline step**, so it runs after the type check. It converts `''` and
  `[]` to `null`, which makes it the tool for strings (and for empty lists).

Because the type check comes first, `nullifyEmpty()` cannot rescue an empty string on a numeric
validator:

```php
Validator::isInt()->nullifyEmpty()->validate('');          // INVALID_TYPE: '' is not an integer
Validator::isInt()->coerce()->validate('');                // null
Validator::isString()->nullifyEmpty()->validate('');       // null
```

Adding `nullifyEmpty()` after `coerce()` on a numeric or boolean validator is harmless but has no
effect.

## Schema Validation Deep Dive

Schema validation works recursively:

```php
$schema = Validator::isAssociative([
    'user' => Validator::isObject([
        'name' => Validator::isString()->required(),
        'contacts' => Validator::isArray()->items(
            Validator::isAssociative([
                'type' => Validator::isString()->in(['email', 'phone']),
                'value' => Validator::isString()->required()
            ])
        )
    ])
]);
```

Each level validates its own fields. Errors from every level are collected into one flat list, and
each error carries the full path to the value that failed (for example `user.contacts.0.value`).

## Performance Considerations

- **Lazy Evaluation**: Validators are only executed when `validate()` or `tryValidate()` is called
- **Reusable Instances**: A configured validator keeps no state between runs, so one instance can validate any number of values
- **Mutable Chaining**: Every fluent call modifies the validator it is called on and returns that same instance; no copies are made

```php
// Create once, use many times
$emailValidator = Validator::isString()->email();

$email1 = $emailValidator->validate('user1@example.com');
$email2 = $emailValidator->validate('user2@example.com');
// Same validator instance, no recreation overhead
```

Because chaining mutates, deriving a variant from a shared validator changes the original too. Use
`clone()` to fork it first:

```php
// Mutates the original: $email and $required are the same instance, both now required
$email = Validator::isString()->email();
$required = $email->required();

// Forks first: $email stays optional
$email = Validator::isString()->email();
$required = $email->clone()->required();
```

Schema validators and `items()` clone the validators you hand them, so placing one validator
instance in several schemas is safe; later changes to the original do not reach the schemas.

## Next Steps

Now that you understand the core concepts:

- [String Validation Guide](../guides/string-validation.md) — Master string validation
- [Numeric Validation Guide](../guides/numeric-validation.md) — Work with numbers
- [Object & Schema Validation](../guides/object-validation.md) — Handle complex structures
- [Custom Validation Guide](../guides/custom-validation.md) — Create custom business rules
