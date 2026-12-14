# Numeric Validation Guide

The Lemmon Validator provides two distinct numeric validators: `IntValidator` for integers and `FloatValidator` for floating-point numbers. Both share common numeric constraints through the `NumericConstraintsTrait`.

## Integer Validation

### Basic Integer Validation

```php
use Lemmon\Validator\Validator;

$intValidator = Validator::isInt();
$result = $intValidator->validate(42); // Returns: 42 (int)

// With coercion from string
$coercingValidator = Validator::isInt()->coerce();
$result = $coercingValidator->validate('123'); // Returns: 123 (int)
```

Without `coerce()`, only PHP integers are accepted. Integer coercion accepts integer-form strings
within the platform integer range. It rejects decimal strings, scientific notation, and out-of-range
values instead of truncating or clamping them.

### Integer Constraints

All numeric constraint methods are available for integers:

```php
$constrainedInt = Validator::isInt()
    ->min(0)                    // Minimum value
    ->max(100)                  // Maximum value
    ->positive()                // Must be > 0
    ->multipleOf(5);            // Must be divisible by 5

$result = $constrainedInt->validate(25); // Valid (0 ≤ 25 ≤ 100, 25 > 0, 25 % 5 = 0)
```

### Port Number Validation

Port numbers are integers in the range 1-65535. Use the `port()` method for network/API validation:

```php
$portValidator = Validator::isInt()->port();

// Valid ports
$port = $portValidator->validate(80);      // HTTP
$port = $portValidator->validate(443);     // HTTPS
$port = $portValidator->validate(3000);    // Common dev port
$port = $portValidator->validate(65535);   // Maximum port
$port = $portValidator->validate(1);        // Minimum port

// With coercion (for string inputs from HTTP/config)
$portValidator = Validator::isInt()->coerce()->port();
$port = $portValidator->validate('80');    // Returns: 80 (int)
$port = $portValidator->validate('443');   // Returns: 443 (int)

// Invalid: out of range
// $portValidator->validate(0);        // ❌ ValidationException (too low)
// $portValidator->validate(65536);    // ❌ ValidationException (too high)
// $portValidator->validate(-1);        // ❌ ValidationException (negative)

// Custom message
$customPort = Validator::isInt()->port('Must be a valid port number');
```

## Float Validation

### Basic Float Validation

```php
$floatValidator = Validator::isFloat();
$result = $floatValidator->validate(3.14159); // Returns: 3.14159 (float)
$result = $floatValidator->validate(42); // Returns: 42.0 (float, integers widen)

// With coercion
$coercingFloat = Validator::isFloat()->coerce();
$result = $coercingFloat->validate('123.45'); // Returns: 123.45 (float)
```

Without `coerce()`, finite floats and integers are accepted (`NAN`, `INF`, and `-INF` are rejected) — integers widen to float, the same conversion
PHP's `strict_types` mode permits. Note that JSON's `1.0` decodes to a float, not an integer, so it passes `isFloat()` but is rejected by `isInt()` even with `coerce()`. Numeric
strings require coercion. An integer beyond +/-2^53 is rejected rather than widened, since not
every such integer has an exact float representation.

### Float Constraints

Same constraint methods as integers, but with float precision:

```php
$constrainedFloat = Validator::isFloat()
    ->min(0.0)                  // Minimum value
    ->max(100.0)                // Maximum value
    ->positive()                // Must be > 0.0
    ->multipleOf(0.01);         // Precision to cents

$result = $constrainedFloat->validate(19.99); // Valid price with cent precision
```

## Shared Numeric Constraints

Both `IntValidator` and `FloatValidator` use the `NumericConstraintsTrait`, providing these methods:

### Range Constraints

```php
// Minimum value
$minValidator = Validator::isInt()->min(18);
$age = $minValidator->validate(25); // Valid

// Maximum value
$maxValidator = Validator::isFloat()->max(100.0);
$percentage = $maxValidator->validate(85.5); // Valid

// Combined range
$rangeValidator = Validator::isInt()->min(1)->max(10);
$rating = $rangeValidator->validate(8); // Valid
```

Use `between(min, max)` to validate that a number falls within an inclusive range. This provides a unified error message showing both bounds:

```php
$rangeValidator = Validator::isInt()->between(1, 10);
$rating = $rangeValidator->validate(8); // Valid
// $rangeValidator->validate(0); // ❌ ValidationException: "Value must be between 1 and 10"
// $rangeValidator->validate(11); // ❌ ValidationException: "Value must be between 1 and 10"

// Custom error message
$customRange = Validator::isFloat()->between(0.0, 100.0, 'Percentage must be between 0 and 100');
```

### Sign Constraints

```php
// Positive numbers (> 0)
$positiveValidator = Validator::isFloat()->positive();
$price = $positiveValidator->validate(29.99); // Valid

// Negative numbers (< 0)
$negativeValidator = Validator::isInt()->negative();
$debt = $negativeValidator->validate(-1000); // Valid

// Non-negative (>= 0)
$nonNegative = Validator::isInt()->nonNegative();
$zeroOrMore = $nonNegative->validate(0); // Valid

// Non-positive (<= 0)
$nonPositive = Validator::isFloat()->nonPositive();
$zeroOrLess = $nonPositive->validate(0.0); // Valid

// Note: Zero fails both positive() and negative()
```

### Multiple Validation

```php
// Integer multiples
$evenValidator = Validator::isInt()->multipleOf(2);
$evenNumber = $evenValidator->validate(42); // Valid

// Float multiples (useful for precision)
$centValidator = Validator::isFloat()->multipleOf(0.01);
$price = $centValidator->validate(19.99); // Valid (cent precision)

// Custom multiples
$quarterValidator = Validator::isFloat()->multipleOf(0.25);
$quarters = $quarterValidator->validate(2.75); // Valid (11 quarters)
```

### Comparison Helpers

```php
Validator::isInt()->gt(10);     // > 10
Validator::isInt()->gte(10);    // >= 10
Validator::isFloat()->lt(5.5);  // < 5.5
Validator::isFloat()->lte(5.5); // <= 5.5
```

### Clamping Values (Transformation)

Use `clampToRange(min, max)` to keep values in range without extra conditionals. This is a transformation step (pipeline), not a validation rule:

```php
$score = Validator::isInt()->clampToRange(0, 100);
$score->validate(150); // Returns: 100
$score->validate(-10); // Returns: 0

$normalized = Validator::isFloat()->clampToRange(-1.0, 1.0);
$normalized->validate(2.0); // Returns: 1.0
```

A clamped value is the bound itself, so `isInt()` needs integer bounds. A float bound (`1e3` and `100 / 3` are floats too) throws `LogicException` on every validation:

```php
Validator::isInt()->clampToRange(0, 1e3)->validate(5);  // Throws LogicException
Validator::isInt()->clampToRange(0, 1000)->validate(5); // Returns: 5
```

## Type Coercion

### Integer Coercion

```php
$coercingInt = Validator::isInt()->coerce();

// String to int
$result = $coercingInt->validate('123'); // Returns: 123 (int)
$result = $coercingInt->validate('-456'); // Returns: -456 (int)

// Invalid coercion
try {
    $coercingInt->validate('123.89'); // ValidationException; decimals are not truncated
} catch (ValidationException $e) {
    // Handle error
}
```

Integer coercion is deliberately narrow: an optional sign followed by digits (leading zeros are
fine). Surrounding whitespace is trimmed first (`' 5'` → `5`), and a whitespace-only string
becomes `null`, like `''`. It rejects decimal strings, scientific notation (`'1e3'`), floats such as
`5.0`, and booleans.

### Float Coercion

```php
$coercingFloat = Validator::isFloat()->coerce();

// String to float
$result = $coercingFloat->validate('123.45'); // Returns: 123.45 (float)
$result = $coercingFloat->validate('123'); // Returns: 123.0 (float)

// Int to float
$result = $coercingFloat->validate(42); // Returns: 42.0 (float)
```

Float coercion accepts what PHP's `is_numeric()` accepts, which includes scientific notation
(`'1e3'` → `1000.0`) and a leading dot (`'.5'`). Surrounding whitespace is trimmed first
(`' 100.50'` → `100.5`), as in `isInt()->coerce()`. An integer-form string is converted only within
+/-2^53.

`isFloat()` rejects `NAN`, `INF`, and `-INF` with `INVALID_TYPE`, with or without `coerce()`.
Infinity is reachable from external input, and both paths fail instead of letting `INF` through
the range rules:

```php
Validator::isFloat()->coerce()->min(0)->validate('1e309'); // Throws: the string would overflow to INF
Validator::isFloat()->min(0)->validate(json_decode('1e309')); // Throws: json_decode overflows to INF
```

Steps that run after the check are covered too. A `pipe()` step that turns a finite float into
`NAN` or `INF` throws `LogicException`, the same as an int step that overflows: the schema let a
value through that the step cannot handle, so bound it first. A `transform()` step is not checked,
so add a finiteness check after one whose output must stay finite:

```php
Validator::isFloat()->pipe(fn(float $v) => $v * 2)->validate(PHP_FLOAT_MAX); // Throws LogicException
Validator::isFloat()->between(-1e300, 1e300)->pipe(fn(float $v) => $v * 2)->validate(PHP_FLOAT_MAX); // ValidationException

$scaled = Validator::isFloat()
    ->transform(fn(float $v) => $v * 2)
    ->satisfies(fn(float $v) => is_finite($v), 'Value must be a finite number');
```

A `default()` is not covered by either check: rules skip `null`, and the default is applied
afterwards and returned as given. If the output must be finite, make sure the default value (or
what a `defaultUsing()` factory returns) is finite itself.

## Invalid Constraint Configuration

Configuration errors throw `InvalidArgumentException` when the validator is built, rather than
becoming validation failures for every input:

```php
Validator::isInt()->between(10, 1); // InvalidArgumentException
Validator::isFloat()->multipleOf(0); // InvalidArgumentException
Validator::isFloat()->clampToRange(NAN, 10); // InvalidArgumentException: bounds must be finite
```

Every numeric rule rejects a `NAN` or `INF` bound or divisor. `NAN` compares false with everything,
so it would slip past the `between()` order check and make `clampToRange()` ignore its lower bound.

Negative `multipleOf()` divisors are valid and behave like their positive equivalent.

## Form-Safe Empty String Handling

With `coerce()`, an empty string converts to `null` rather than `0`/`0.0`.

### Why This Matters

Plain PHP type casting creates dangerous scenarios in form handling:

```php
// ❌ DANGEROUS: plain PHP casts
$balance = (int) $_POST['balance'];    // Empty field → 0 (dangerous!)
$price = (float) $_POST['price'];      // Empty field → 0.0 (dangerous!)
$quantity = (int) $_POST['quantity'];  // Empty field → 0 (dangerous!)
```

**Real-world problems:**

- Bank balance field left empty → account balance becomes $0
- Product quantity field empty → order quantity becomes 0 items
- Price field empty → product becomes free ($0.00)

### Safe Coercion Behavior

The Lemmon Validator treats empty strings as "no value provided":

```php
// SAFE
$intValidator = Validator::isInt()->coerce();
$balance = $intValidator->validate(''); // Returns: null (safe!)

$floatValidator = Validator::isFloat()->coerce();
$price = $floatValidator->validate(''); // Returns: null (safe!)
```

### Practical Form Validation

```php
// Safe form validation schema
$orderValidator = Validator::isAssociative([
    'customer_id' => Validator::isInt()->coerce()->required(),
    'quantity' => Validator::isInt()->coerce()->required()->min(1), // Empty → null → validation fails (safe!)
    'unit_price' => Validator::isFloat()->coerce()->required()->positive(), // Empty → null → validation fails (safe!)
    'discount' => Validator::isFloat()->coerce()->default(0.0), // Empty → null → 0.0 default (explicit)
]);

$formData = [
    'customer_id' => '123',
    'quantity' => '',    // Empty field - safely handled
    'unit_price' => '',  // Empty field - safely handled
    'discount' => '',    // Empty field - gets default
];

[$valid, $result, $errors] = $orderValidator->tryValidate($formData);
// quantity and unit_price will fail validation (safe!)
// discount will use default value (explicit choice)
```

### Explicit Zero Defaults

If you need zero defaults for empty fields, be explicit:

```php
// If you genuinely need zero for empty fields (rare)
$explicitZero = Validator::isInt()
    ->coerce()
    ->default(0)  // Explicit zero default
    ->validate(''); // Returns: 0

// Better: Handle empty values explicitly in your business logic
$quantity = Validator::isInt()->coerce()->validate($input['quantity']);
$finalQuantity = $quantity ?? 1; // Default to 1 if empty, not 0
```

### `nullifyEmpty()` Is Not Needed for Numbers

`nullifyEmpty()` is a pipeline step, and the pipeline runs after the type check. On a numeric
validator an empty string never gets that far: without `coerce()` it fails the type check, and with
`coerce()` it has already become `null`.

```php
Validator::isInt()->nullifyEmpty()->validate('');           // ❌ INVALID_TYPE ('' is not an integer)
Validator::isInt()->coerce()->validate('');                 // Returns: null
Validator::isInt()->coerce()->required()->validate('');     // ❌ "Value is required"
Validator::isInt()->coerce()->default(1)->validate('');     // Returns: 1
```

Optional numeric fields therefore need only `coerce()`, plus `default()` when an empty field should
fall back to a value:

```php
$discountValidator = Validator::isFloat()
    ->coerce()       // '' → null, '0.15' → 0.15
    ->min(0.0)       // Must be non-negative if provided
    ->default(0.0);  // No discount if empty

$discount = $discountValidator->validate(''); // Returns: 0.0
```

Use `nullifyEmpty()` on string and array validators, where `''` and `[]` are valid values of the
type.

## Real-World Examples

### Age Validation

```php
$ageValidator = Validator::isInt()
    ->coerce()                  // Accept string input
    ->min(0, 'Age cannot be negative')
    ->max(150, 'Age cannot exceed 150 years');

$age = $ageValidator->validate('25'); // Returns: 25 (int)
```

### Price Validation

```php
$priceValidator = Validator::isFloat()
    ->coerce()                  // Accept string input from forms
    ->positive('Price must be positive')
    ->multipleOf(0.01, 'Price must be in cents (e.g., 19.99)');

$price = $priceValidator->validate('19.99'); // Returns: 19.99 (float)
```

### Rating System

```php
$ratingValidator = Validator::isInt()
    ->min(1, 'Rating must be at least 1 star')
    ->max(5, 'Rating cannot exceed 5 stars');

$rating = $ratingValidator->validate(4); // Returns: 4 (int)
```

### Percentage Validation

```php
$percentageValidator = Validator::isFloat()
    ->min(0.0, 'Percentage cannot be negative')
    ->max(100.0, 'Percentage cannot exceed 100%');

$percentage = $percentageValidator->validate(85.5); // Returns: 85.5 (float)
```

### Financial Calculations

```php
$moneyValidator = Validator::isFloat()
    ->coerce()
    ->min(0.0, 'Amount cannot be negative')
    ->multipleOf(0.01, 'Amount must be in cents');

$discountValidator = Validator::isFloat()
    ->min(0.0, 'Discount cannot be negative')
    ->max(1.0, 'Discount cannot exceed 100%');

$financialSchema = Validator::isAssociative([
    'amount' => $moneyValidator->required(),
    'discount' => $discountValidator->default(0.0),
    'tax_rate' => Validator::isFloat()
        ->min(0.0)
        ->max(1.0)
        ->default(0.0825), // 8.25% default tax
    'quantity' => Validator::isInt()
        ->coerce()
        ->positive('Quantity must be positive')
        ->default(1)
]);
```

## Advanced Numeric Validation

### Custom Numeric Rules

```php
$evenPositiveValidator = Validator::isInt()
    ->positive()
    ->multipleOf(2)
    ->satisfies(
        fn($value) => $value <= 1000,
        'Value must not exceed 1000'
    );
```

### Range with Custom Logic

```php
$temperatureValidator = Validator::isFloat()
    ->satisfies(
        function ($temp, $key, $input) {
            $unit = $input['unit'] ?? 'celsius';

            return match($unit) {
                'celsius' => $temp >= -273.15 && $temp <= 1000,
                'fahrenheit' => $temp >= -459.67 && $temp <= 1832,
                'kelvin' => $temp >= 0 && $temp <= 1273.15,
                default => false
            };
        },
        'Temperature is outside valid range for the specified unit'
    );

$temperatureSchema = Validator::isAssociative([
    'value' => $temperatureValidator->required(),
    'unit' => Validator::isString()
        ->in(['celsius', 'fahrenheit', 'kelvin'])
        ->default('celsius')
]);
```

### Precision Control

```php
$precisionValidator = Validator::isFloat()
    ->satisfies(
        function ($value) {
            // Ensure no more than 2 decimal places
            return round($value, 2) === $value;
        },
        'Value must have at most 2 decimal places'
    );

$price = $precisionValidator->validate(19.99); // Valid
// $precisionValidator->validate(19.999); // ❌ ValidationException
```

## Error Handling

Numeric validators fail fast per rule:

```php
$strictValidator = Validator::isInt()
    ->min(10)
    ->max(20)
    ->multipleOf(3);

[$valid, $data, $errors] = $strictValidator->tryValidate(5);

// $errors is a flat list of ValidationError objects:
// [
//     ValidationError(path: '', code: 'NUMBER_TOO_SMALL', message: 'Value must be at least 10'),
// ]
```

## Performance Tips

1. **Use Appropriate Types**: Choose `isInt()` for integers, `isFloat()` for decimals
2. **Order Constraints**: Put cheaper validations first (min/max before multipleOf)
3. **Avoid Unnecessary Coercion**: Only use `coerce()` when needed

```php
// Efficient ordering
$efficientValidator = Validator::isInt()
    ->min(0)                    // Fast range check
    ->max(1000)                 // Fast range check
    ->multipleOf(7);            // More expensive modulo operation
```

## Common Patterns

### ID Validation

```php
$idValidator = Validator::isInt()
    ->coerce()
    ->positive('ID must be positive');
```

### Currency Validation

```php
$currencyValidator = Validator::isFloat()
    ->coerce()
    ->positive('Amount must be positive')
    ->multipleOf(0.01, 'Amount must be in cents');
```

### Score Validation

```php
$scoreValidator = Validator::isFloat()
    ->min(0.0)
    ->max(100.0)
    ->satisfies(
        fn($score) => round($score, 1) === $score,
        'Score must have at most 1 decimal place'
    );
```

## Next Steps

- [Array Validation Guide](array-validation.md) — Learn about array and list validation
- [Object & Schema Validation](object-validation.md) — Handle complex nested structures
- [Custom Validation Guide](custom-validation.md) — Create custom numeric rules
- [API Reference - Validator Factory](../api-reference/validator-factory.md) — Complete method reference
