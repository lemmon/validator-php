# Custom Validation Guide

The Lemmon Validator allows you to add custom validation logic using the `satisfies()` method. This is perfect for business rules, complex validation logic, and context-aware validation that built-in validators can't handle.

For simple allowed-value validation, consider built-in methods first: `const()` for a single allowed value (e.g. `->const('active')`), `enum()` for PHP enums (e.g. `->enum(StatusEnum::class)` for a backed enum or `->enum(ColorEnum::class)` for a unit enum by case name or instance), or `in()` for multiple values on string, int, float, and bool validators.

## Basic Custom Validation

### Simple Custom Rule

```php
use Lemmon\Validator\Validator;

$validator = Validator::isString()->satisfies(
    function ($value) {
        return strlen($value) > 0 && ctype_alpha($value);
    },
    'Value must contain only alphabetic characters'
);

$result = $validator->validate('Hello'); // Valid
// $validator->validate('Hello123'); // ❌ ValidationException
```

### Using Arrow Functions

For simple validations, arrow functions provide cleaner syntax:

```php
$positiveNumberValidator = Validator::isInt()->satisfies(
    fn($value) => $value > 0,
    'Number must be positive'
);

$evenNumberValidator = Validator::isInt()->satisfies(
    fn($value) => $value % 2 === 0,
    'Number must be even'
);
```

### What a Rule Receives and Returns

- A rule is called with three arguments, `($value, $key, $input)`, and its result is cast to `bool`.
- Rules are **skipped when the value is `null`**. Add `required()` if null must fail.
- PHP's built-in functions reject surplus arguments, so a bare function name does not work as a
  rule: `->satisfies('ctype_digit')` throws `ArgumentCountError`. Wrap it instead:
  `->satisfies(fn($value) => ctype_digit($value))`. (`pipe()` and `transform()` pass a single
  argument, so `->pipe('trim')` is fine.)
- A rule may throw a `ValidationException` to report its own structured errors; see
  [Conditional Requirements](#conditional-requirements). Any other exception propagates to the caller.

## Context-Aware Validation

Custom validators receive three parameters: `$value`, `$key`, and `$input`, enabling sophisticated validation logic.

### Understanding the Parameters

```php
$contextValidator = Validator::isString()->satisfies(
    function ($value, $key, $input) {
        // $value - the current field value being validated
        // $key   - the field name inside a schema, the index (as a string) inside a list,
        //          or '' when the validator runs on its own
        // $input - the container the field sits in, or null when the validator runs on its own

        return true; // Your validation logic here
    },
    'Custom validation message'
);
```

`$input` is the **immediate parent** of the field (the nested array or object for a nested schema,
the list for a list item), not the root payload. Its members are still raw: sibling values are
**not** coerced, transformed, or validated yet, and defaults are not applied. Compare against them
defensively, or put the rule on the enclosing schema, where it receives the validated output (see
[Conditional Requirements](#conditional-requirements)).

The container itself, however, has already been prepared by its own validator, so it is not
necessarily what the caller passed in:

- **Container coercion has run.** A field of `Validator::isObject()->coerce()` receives a
  `stdClass` as `$input` even when the caller supplied an array, so read it with `$input->name`,
  not `$input['name']`. A field of `Validator::isAssociative()->coerce()` receives an array even
  when the caller supplied an object. An item of `Validator::isArray()->coerce()` receives the
  reindexed list, so a sparse input (`[0 => 'a', 2 => 'b']`) arrives with keys `0` and `1`. An
  array with string keys never reaches the items: it fails with `INVALID_TYPE` at the container
  path.
- **`filterEmpty()` has run.** Validating `['', 'x']` with `filterEmpty()` hands the item rule
  `$key === '0'` and `$input === ['x']`. Offsets refer to the filtered list, not to the original
  input.

### Password Confirmation Example

A classic use case for context-aware validation:

```php
$passwordConfirmValidator = Validator::isString()->satisfies(
    function ($value, $key, $input) {
        // Ensure password confirmation matches the password field
        return isset($input['password']) && $value === $input['password'];
    },
    'Password confirmation must match the password'
);

$registrationSchema = Validator::isAssociative([
    'password' => Validator::isString()
        ->required()
        ->minLength(8),
    'password_confirm' => $passwordConfirmValidator->required()
]);

$validData = $registrationSchema->validate([
    'password' => 'secretpassword123',
    'password_confirm' => 'secretpassword123'
]); // Valid

// This would fail:
// $registrationSchema->validate([
//     'password' => 'secretpassword123',
//     'password_confirm' => 'differentpassword'
// ]); // ❌ ValidationException
```

### Field Dependency Validation

Constrain a value based on another field. The rule runs only when the field has a value:

```php
$vatNumberValidator = Validator::isString()->satisfies(
    function ($value, $key, $input) {
        // A VAT number, when given, must carry the prefix of the selected country
        $country = $input['country'] ?? null;

        return is_string($country) && str_starts_with($value, $country);
    },
    'VAT number must start with the country code'
);

$accountSchema = Validator::isAssociative([
    'country' => Validator::isString()->required()->length(2),
    'vat_number' => $vatNumberValidator
]);
```

### Conditional Requirements

"Field B is required when field A has a certain value" cannot be written as a rule on field B: rules
are skipped for `null`, so the rule never runs for the very case it is meant to catch. Put the rule
on the enclosing schema instead. A schema-level rule runs after every field has validated and
receives the validated output, with coercion, transformations, and defaults already applied:

```php
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationError;
use Lemmon\Validator\ValidationException;

$accountSchema = Validator::isAssociative([
    'account_type' => Validator::isString()->in(['personal', 'business'])->required(),
    'company_name' => Validator::isString()->pipe('trim')->nullifyEmpty(),
])->satisfies(
    fn(array $account) => $account['account_type'] !== 'business'
        || ($account['company_name'] ?? null) !== null,
    'Company name is required for business accounts'
);
```

That reports the error at the schema's own path. To report it on the field, throw a
`ValidationException` holding a `ValidationError` with the field's path:

```php
$accountSchema = Validator::isAssociative([
    'account_type' => Validator::isString()->in(['personal', 'business'])->required(),
    'company_name' => Validator::isString()->pipe('trim')->nullifyEmpty(),
])->satisfies(function (array $account): bool {
    if ($account['account_type'] === 'business' && ($account['company_name'] ?? null) === null) {
        throw new ValidationException([
            new ValidationError(
                ['company_name'],
                ValidationCode::REQUIRED,
                'Company name is required for business accounts',
            ),
        ]);
    }

    return true;
});

// ['account_type' => 'business'] fails with REQUIRED at path 'company_name'
```

The path you give is relative to the schema the rule is attached to; outer schemas prepend their
own segments as the error bubbles up. Schema-level rules run only when all fields are valid, so
field errors and schema-level errors are not reported in the same run.

### Cross-Field Validation

Ensure consistency between related fields:

```php
$endDateValidator = Validator::isString()->date()->satisfies(
    function ($value, $key, $input) {
        if (isset($input['start_date'])) {
            $startDate = new DateTime($input['start_date']);
            $endDate = new DateTime($value);
            return $endDate >= $startDate;
        }
        return true;
    },
    'End date must be after start date'
);

$eventSchema = Validator::isAssociative([
    'start_date' => Validator::isString()->date()->required(),
    'end_date' => $endDateValidator->required()
]);
```

## Business Logic Validation

### Custom Format Validation

```php
$productCodeValidator = Validator::isString()->satisfies(
    function ($value) {
        // Product code: 3 letters + hyphen + 4 digits + check digit
        if (!preg_match('/^[A-Z]{3}-\d{4}\d$/', $value)) {
            return false;
        }

        // Validate check digit (simple algorithm)
        $digits = substr($value, 4, 4);
        $checkDigit = (int) substr($value, -1);
        $calculatedCheck = array_sum(str_split($digits)) % 10;

        return $checkDigit === $calculatedCheck;
    },
    'Invalid product code format or check digit'
);

$code = $productCodeValidator->validate('ABC-12340'); // Valid (1+2+3+4=10, 10%10=0, check digit 0)
```

### Database Uniqueness Check

```php
class UserValidator
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function createUniqueEmailValidator(): StringValidator
    {
        return Validator::isString()
            ->email()
            ->satisfies(
                function ($email) {
                    $existingUser = $this->database->findUserByEmail($email);
                    return $existingUser === null;
                },
                'Email address is already registered'
            );
    }
}

// Usage
$userValidator = new UserValidator($database);
$emailValidator = $userValidator->createUniqueEmailValidator();
```

### Complex Business Rules

```php
$discountValidator = Validator::isFloat()->satisfies(
    function ($discount, $key, $input) {
        $orderTotal = $input['order_total'] ?? 0;
        $customerTier = $input['customer_tier'] ?? 'bronze';

        // Maximum discount based on customer tier
        $maxDiscounts = [
            'bronze' => 0.05,   // 5%
            'silver' => 0.10,   // 10%
            'gold' => 0.15,     // 15%
            'platinum' => 0.25  // 25%
        ];

        $maxDiscount = $maxDiscounts[$customerTier] ?? 0;
        $maxDiscountAmount = $orderTotal * $maxDiscount;

        return $discount <= $maxDiscountAmount;
    },
    'Discount exceeds maximum allowed for customer tier'
);

$orderSchema = Validator::isAssociative([
    'customer_tier' => Validator::isString()->in(['bronze', 'silver', 'gold', 'platinum']),
    'order_total' => Validator::isFloat()->positive()->required(),
    'discount_amount' => $discountValidator
]);
```

## Chaining Custom Validations

You can chain multiple custom validations:

```php
$strongPasswordValidator = Validator::isString()
    ->minLength(8)
    ->satisfies(
        fn($value) => preg_match('/[A-Z]/', $value),
        'Password must contain at least one uppercase letter'
    )
    ->satisfies(
        fn($value) => preg_match('/[a-z]/', $value),
        'Password must contain at least one lowercase letter'
    )
    ->satisfies(
        fn($value) => preg_match('/\d/', $value),
        'Password must contain at least one number'
    )
    ->satisfies(
        fn($value) => preg_match('/[!@#$%^&*]/', $value),
        'Password must contain at least one special character (!@#$%^&*)'
    )
    ->satisfies(
        fn($value) => !preg_match('/(.)\1{2,}/', $value),
        'Password cannot contain more than 2 consecutive identical characters'
    );
```

## Error Collection

Custom validations follow the same fail-fast behavior as other rules:

```php
$validator = Validator::isString()
    ->minLength(8)
    ->satisfies(fn($v) => false, 'Custom error 1')
    ->satisfies(fn($v) => false, 'Custom error 2');

[$valid, $data, $errors] = $validator->tryValidate('short');

// $errors is a flat list of ValidationError objects; the chain stops at the first failure:
// [
//     ValidationError(path: '', code: 'STRING_TOO_SHORT', message: 'Value must be at least 8 characters long'),
// ]
```

## Custom Error Codes and Placeholders

`satisfies()` accepts two optional trailing arguments: a stable `$code` and a `$params` map. The
code lets integrators handle the error programmatically (it defaults to `CUSTOM`), and params double
as `{name}` placeholders substituted into the message:

```php
$validator = Validator::isString()->satisfies(
    fn($value) => preg_match_all('/\d/', $value) >= 2,
    'Password must contain at least {min} digits',
    'PASSWORD_TOO_FEW_DIGITS',
    ['min' => 2],
);

[$valid, $data, $errors] = $validator->tryValidate('weak');
// $errors[0]->getCode()    === 'PASSWORD_TOO_FEW_DIGITS'
// $errors[0]->getMessage() === 'Password must contain at least 2 digits'
// $errors[0]->getParams()  === ['min' => 2]
```

See the [Error Handling Guide](error-handling.md#structured-errors) for the full structured-error model.

## Advanced Patterns

### Using External Validation Libraries

**Philosophy:** The library's primary focus is on core validation principles—type safety, fluent APIs, error handling, and extensibility—rather than implementing every possible validator. While built-in validators cover common use cases, leveraging specialized external libraries is **strongly encouraged** for advanced or specialized validation needs.

**Why External Libraries?**

- **Staying Current**: External libraries stay up-to-date with the latest specifications, variants, and best practices for their domain
- **Comprehensive Features**: They provide parsing, generation, and advanced features beyond basic validation
- **Maintenance**: Specialized libraries are maintained by domain experts who prioritize that specific validator type
- **Focus**: This allows Lemmon Validator to focus on core validation principles rather than maintaining numerous validator implementations

**When to Use External Libraries:**

- Advanced or specialized validators (CUID, nanoid, ULID, etc.)
- Validators requiring parsing, generation, or complex domain logic
- Validators that frequently receive specification updates or new variants
- Production applications requiring comprehensive validation features

## Using Another Validator as a Rule

`satisfies()` also accepts a validator, as do `satisfiesAny()`, `satisfiesAll()`, `satisfiesNone()`,
and the static `Validator::anyOf()` / `allOf()` / `not()`. The operand is used as a **pass/fail
check only**:

```php
$validator = Validator::isString()->satisfies(
    Validator::isString()->pipe('trim')->minLength(1),
    'Must not be blank'
);

$validator->validate('  x '); // Returns: '  x ' (the operand's trim does not change the output)
```

- The value continues through the outer chain unchanged. Coercion, transformations, and defaults
  on the operand affect only whether the operand passes.
- The operand's own errors are discarded; the failure is reported once, with the outer rule's
  message and code (`CUSTOM`, `ANY_OF`, `ALL_OF`, or `NONE_OF`).
- `required()` on an operand does not make the outer value required: the outer rule is skipped
  for `null`, so the operand never sees a missing value. Call `required()` on the outer validator.
  It still applies to whatever the operand itself evaluates: an operand whose own coercion or
  pipeline turns the value into `null` (an integer operand coercing `''`, for instance) then fails
  its `required()`.
- `contains()` never counts a `null` item, or an item its operand turns into `null`, as a match,
  so its operand needs no `required()`.

## Cross-Item Array Validation

For validations that need to check relationships across multiple array items (like uniqueness, ordering, or dependencies), use `satisfies()` on the array validator. This runs **after** item validation, so you receive the validated data structure.

### Uniqueness: uniqueField() (Convenience Method)

For simple field uniqueness across items, use `uniqueField()`:

```php
$schema = Validator::isAssociative([
    'items' => Validator::isArray()
        ->items(Validator::isAssociative([
            'id' => Validator::isInt()->required(),
            'name' => Validator::isString()->required(),
        ]))
        ->uniqueField('id'),
]);

$input = [
    'items' => [
        ['id' => 1, 'name' => 'First'],
        ['id' => 2, 'name' => 'Second'],
        ['id' => 1, 'name' => 'Duplicate'], // Duplicate ID
    ],
];

try {
    $schema->validate($input);
} catch (ValidationException $e) {
    foreach ($e->getErrors() as $err) {
        echo "{$err->getPath()}: {$err->getMessage()}\n";
    }
    // items.0.id: Value '1' is not unique (also at index 2)
    // items.2.id: Value '1' is not unique (also at index 0)
}
```

Use `satisfies()` when you need custom duplicate logic, custom messages per value, or cross-field uniqueness. See the [Array Validation Guide](array-validation.md#custom-cross-item-validation-with-satisfies) for the manual `satisfies()` pattern.

### Other Cross-Item Validations

This pattern works for any cross-item validation:

```php
// Validate that items are in ascending order by 'order' field
->satisfies(
    function ($items) {
        $orders = array_column($items, 'order');
        $sorted = $orders;
        sort($sorted);
        return $orders === $sorted;
    },
    'Items must be in ascending order'
)

// Validate that total doesn't exceed limit
->satisfies(
    function ($items, $key, $input) {
        $total = array_sum(array_column($items, 'amount'));
        return $total <= ($input['limit'] ?? 1000);
    },
    'Total amount exceeds limit'
)
```

## External Library Integration

```php
// UUID validation with ramsey/uuid (recommended for production)
use Ramsey\Uuid\Uuid;

$uuidValidator = Validator::isString()
    ->satisfies(fn($v) => Uuid::isValid($v), 'Must be valid UUID');

// Nano ID validation
use Hidehalo\Nanoid\Client as NanoidClient;

$nanoidValidator = Validator::isString()
    ->satisfies(fn($v) => (new NanoidClient())->isValid($v), 'Must be valid Nano ID');

// ULID validation
use Ulid\Ulid;

$ulidValidator = Validator::isString()
    ->satisfies(fn($v) => Ulid::isValid($v), 'Must be valid ULID');

// Credit card validation
use Respect\Validation\Validator as RespectValidator;

$cardValidator = Validator::isString()
    ->satisfies(fn($v) => RespectValidator::creditCard()->validate($v), 'Must be valid credit card');
```

**Note on Built-in Validators:** Some validators like `uuid()` are provided as built-in convenience methods due to widespread use. However, even for these, external libraries are encouraged for production applications requiring comprehensive features, strict RFC compliance, or support for the latest specifications. The built-in implementations prioritize simplicity and common use cases, while external libraries offer domain expertise and staying current with evolving standards.

### Validation with External Services

```php
$emailDeliverabilityValidator = Validator::isString()
    ->email()
    ->satisfies(
        function ($email) {
            // Check with email verification service
            $verificationService = new EmailVerificationService();
            $result = $verificationService->verify($email);

            return $result->isDeliverable() && !$result->isDisposable();
        },
        'Email address is not deliverable or is a disposable email'
    );
```

Validation is synchronous: a rule that calls a remote service blocks until it returns, and an
exception it throws (a timeout, for example) propagates to the caller rather than becoming a
validation error. Catch it inside the rule if a failed lookup should count as invalid.

### Conditional Validation Logic

```php
$conditionalValidator = Validator::isString()->satisfies(
    function ($value, $key, $input) {
        $validationMode = $input['validation_mode'] ?? 'strict';

        switch ($validationMode) {
            case 'strict':
                return preg_match('/^[A-Z][a-z]+$/', $value); // PascalCase
            case 'relaxed':
                return ctype_alpha($value); // Any letters
            case 'permissive':
                return true; // Accept anything
            default:
                return false;
        }
    },
    'Value format depends on validation mode'
);
```

## Reusable Domain Validators

Sometimes a project needs a domain-specific validator (domains, SKU formats, internal identifiers)
that is configured once and used in many schemas.

### Preferred: A Factory Function

A function that returns a freshly configured validator needs nothing beyond the public API, and
every caller gets its own instance to extend:

```php
namespace App\Validation;

use Lemmon\Validator\StringValidator;
use Lemmon\Validator\Validator;

final class Rules
{
    public static function domain(): StringValidator
    {
        return Validator::isString()
            ->pipe(
                'trim',
                'strtolower',
                fn(string $value) => str_starts_with($value, 'www.') ? substr($value, 4) : $value,
                fn(string $value) => rtrim($value, '.'),
            )
            ->nullifyEmpty()
            ->domain('Must be a valid domain name');
    }
}

$domain = Rules::domain()->required()->validate('WWW.Example.com.'); // 'example.com'
```

### When You Need Your Own Fluent Methods: A Subclass

If the validator should offer extra chainable methods, subclass the concrete validator that matches
your base type and build those methods from the public API:

```php
namespace App\Validation;

use Lemmon\Validator\StringValidator;

final class DomainValidator extends StringValidator
{
    public function __construct()
    {
        $this->pipe(
            'trim',
            'strtolower',
            fn(string $value) => str_starts_with($value, 'www.') ? substr($value, 4) : $value,
            fn(string $value) => rtrim($value, '.'),
        )
            ->nullifyEmpty()
            ->domain('Must be a valid domain name');
    }

    public function mustBeRoot(): static
    {
        return $this->satisfies(
            fn(string $value) => substr_count($value, '.') === 1,
            'Must be a root domain',
            'DOMAIN_NOT_ROOT',
        );
    }

    public function mustBeSubdomainOf(string $root): static
    {
        $root = ltrim($root, '.');

        return $this->satisfies(
            fn(string $value) => str_ends_with($value, '.' . $root),
            'Must be a subdomain of {root}',
            'DOMAIN_NOT_ALLOWED',
            ['root' => $root],
        );
    }
}
```

Usage stays fully fluent:

```php
$domain = (new DomainValidator())
    ->mustBeSubdomainOf('example.com')
    ->required()
    ->validate('Blog.Example.com'); // 'blog.example.com'
```

Keep subclasses within these limits:

- **Use public methods only.** Build helpers from `satisfies()`, `pipe()`, `transform()`, and the
  built-in rules. The `protected` members of the validator classes (`validateType()`,
  `coerceValue()`, `$pipeline`, and the rest) are marked `@internal` and may change in any
  release, including after 1.0. `validate()` and `tryValidate()` are `final`; put extra checks in
  `satisfies()`.
- **Return `static`** from your helpers so chaining keeps your subclass type.
- **Capture arguments, not `$this` state.** A closure passed to `satisfies()` keeps the instance it
  was created on: `clone()`, schemas, and `items()` copy the validator but not the closure's
  `$this`. Read what a rule needs from the method's arguments, as `mustBeSubdomainOf($root)` does,
  rather than from a property that a later call sets.
- **Call your helpers before the inherited ones when order matters.** A subclass method is an
  ordinary pipeline step and runs in the order written.
- **Pass the code as the third argument.** `satisfies($rule, $message, $code, $params)`: the
  second argument is always the human-readable message.

- **Don't define new types.** Extending `FieldValidator` directly with your own `validateType()`
  is not supported. For a class type use `Validator::isInstance()`; for a narrower shape of an
  existing type, add `satisfies()` to that validator.

This is the only supported form of subclassing.

## Testing Custom Validators

### Unit Testing Custom Validation Logic

```php
use PHPUnit\Framework\TestCase;

class CustomValidatorTest extends TestCase
{
    public function testPasswordConfirmationValidator()
    {
        $validator = Validator::isString()->satisfies(
            function ($value, $key, $input) {
                return isset($input['password']) && $value === $input['password'];
            },
            'Password confirmation must match'
        );

        // Test with matching passwords
        $schema = Validator::isAssociative([
            'password' => Validator::isString(),
            'password_confirm' => $validator
        ]);

        $validData = $schema->validate([
            'password' => 'secret123',
            'password_confirm' => 'secret123'
        ]);

        $this->assertEquals('secret123', $validData['password_confirm']);

        // Test with non-matching passwords
        $this->expectException(ValidationException::class);
        $schema->validate([
            'password' => 'secret123',
            'password_confirm' => 'different'
        ]);
    }
}
```

## Best Practices

1. **Keep It Simple**: Custom validators should focus on one specific rule
2. **Provide Clear Messages**: Error messages should be actionable and specific
3. **Handle Edge Cases**: Rules never receive `null`, but they do receive empty strings; after a `transform()` they receive whatever type it produced
4. **Performance**: Avoid expensive operations in frequently-used validators
5. **Testability**: Write unit tests for complex custom validation logic

### Good Custom Validator

```php
$goodValidator = Validator::isString()->satisfies(
    function ($value, $key, $input) {
        // Clear, single responsibility
        // Handles edge cases
        // Fast execution
        return is_string($value) && str_word_count($value) <= 100;
    },
    'Text must not exceed 100 words' // Clear, actionable message
);
```

### Avoid This

```php
$badValidator = Validator::isString()->satisfies(
    function ($value) {
        // Multiple responsibilities, unclear logic, no edge case handling
        return strlen($value) > 5 && preg_match('/complex/', $value) &&
               file_get_contents('http://api.example.com/validate') === 'ok';
    },
    'Invalid' // Vague message
);
```

## Next Steps

- [Array Validation Guide](array-validation.md) — Item rules and cross-item validation
- [Error Handling Guide](error-handling.md) — Working with validation errors
- [API Reference - Validator Factory](../api-reference/validator-factory.md) — Complete `satisfies()` reference
- [Form Validation Examples](../examples/form-validation.md) — See custom validation in action
