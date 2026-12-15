# Object & Schema Validation

This guide covers validation of structured data using `AssociativeValidator` (for associative arrays) and `ObjectValidator` (for stdClass objects), both supporting schema-based validation.

The container boundaries are strict. `isAssociative()` accepts non-list arrays and the ambiguous
empty array, but rejects non-empty lists. `isObject()` accepts `stdClass`, not arbitrary object
instances. With coercion, conversion is limited to `stdClass` → associative array and associative
array → `stdClass`. To check that a value is an instance of a domain class, use
[`Validator::isInstance()`](../api-reference/validator-factory.md#isinstancestring-classname-string-message--null-instancevalidator).

## Table of Contents

- [Associative Array Validation](#associative-array-validation)
- [Object Validation](#object-validation)
- [Schema Definition](#schema-definition)
- [Output Key Remapping](#output-key-remapping)
- [Passthrough (undeclared keys)](#passthrough-undeclared-keys)
- [Strict mode (reject undeclared keys)](#strict-mode-reject-undeclared-keys)
- [Type Coercion](#type-coercion)
- [Advanced Features](#advanced-features)
- [Common Patterns](#common-patterns)
- [Error Handling](#error-handling)

## Associative Array Validation

### Basic Associative Array Validation

```php
use Lemmon\Validator\Validator;

// Without a schema only the type is checked; undeclared keys are dropped from the output
$validator = Validator::isAssociative();
$result = $validator->validate(['key' => 'value']);
// Result: []

// Keep the input as-is with passthrough()
$result = Validator::isAssociative()->passthrough()->validate(['key' => 'value']);
// Result: ['key' => 'value']

$result = $validator->validate([]);
// Result: []

// Null is allowed for optional validators
$result = $validator->validate(null);
// Result: null
```

### Schema-Based Validation

```php
// Define schema for user data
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

$result = $userSchema->validate($userData);
// Result: ['name' => 'John Doe', 'age' => 30, 'email' => 'john@example.com']
```

## Object Validation

### Basic Object Validation

```php
// Validate stdClass objects with schema
$objectSchema = Validator::isObject([
    'name' => Validator::isString(),
    'age' => Validator::isInt()->coerce()
]);

$input = (object)[
    'name' => 'John Doe',
    'age' => '42' // String will be coerced to int
];

$result = $objectSchema->validate($input);
// Result: stdClass object with name='John Doe', age=42
```

### Object Creation from Arrays

```php
// Coerce associative array to stdClass object
$objectSchema = Validator::isObject([
    'name' => Validator::isString(),
    'age' => Validator::isInt()
])->coerce();

$input = [
    'name' => 'Jane Doe',
    'age' => 30
];

$result = $objectSchema->validate($input);
// Result: stdClass object with name='Jane Doe', age=30
```

## Schema Definition

### Required Fields

```php
$schema = Validator::isAssociative([
    'required_field' => Validator::isString()->required(),
    'optional_field' => Validator::isString() // Optional by default
]);

// Valid - optional field can be missing
$result = $schema->validate(['required_field' => 'value']);

// Invalid - required field missing
$schema->validate(['optional_field' => 'value']); // Throws ValidationException
```

### Default Values

```php
$schema = Validator::isAssociative([
    'name' => Validator::isString()->required(),
    'status' => Validator::isString()->default('active'),
    'priority' => Validator::isInt()->default(1)
]);

$input = ['name' => 'John'];
$result = $schema->validate($input);
// Result: ['name' => 'John', 'status' => 'active', 'priority' => 1]
```

A default is returned exactly as given; it is not validated or run through the pipeline. For a
nested schema this means `->default([])` produces `[]`, not an array filled with the nested fields'
defaults. Nested defaults apply when the nested value itself is present:

```php
$schema = Validator::isAssociative([
    'cache' => Validator::isAssociative([
        'driver' => Validator::isString()->default('file'),
    ]),
]);

$schema->validate(['cache' => []]); // ['cache' => ['driver' => 'file']]
$schema->validate([]);              // [] (no 'cache' key: not provided, no default)
```

### Output Key Remapping

Use `outputKey()` on schema fields to emit validated values under a different key than the input field. This is useful when the input uses snake_case or IDs while the output should use different property names (e.g. for API responses or after transforming IDs to entities).

```php
$schema = Validator::isAssociative([
    'service_id' => Validator::isString()->uuid()->outputKey('service'),
    'user_id' => Validator::isString()->uuid()->outputKey('user'),
]);

$input = [
    'service_id' => '550e8400-e29b-41d4-a716-446655440000',
    'user_id' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8',
];

$result = $schema->validate($input);
// Result: ['service' => '550e8400-...', 'user' => '6ba7b810-...']
// Note: 'service_id' and 'user_id' are not in the result
```

Works with `transform()` for ID-to-entity resolution:

```php
$schema = Validator::isAssociative([
    'service_id' => Validator::isString()->uuid()
        ->transform(fn(string $id) => $serviceRepo->find($id))
        ->outputKey('service'),
]);
```

Works with both `Validator::isAssociative()` and `Validator::isObject()`. Output keys must be
unique: if two fields resolve to the same output key (including an `outputKey()` that names another
field's input key), building the schema throws `InvalidArgumentException`. Swapping two keys is
fine. Error paths always use the input key (`service_id`), not the output key.

### Field Inclusion Behavior

**By default**, schema validators only include fields in the result that were either:

1. **Provided in the input data**, or
2. **Have default values applied**

Fields that are not provided and don't have defaults are **not included** in the result:

```php
$schema = Validator::isAssociative([
    'name' => Validator::isString()->required(),
    'email' => Validator::isString()->email(),           // Optional, no default
    'status' => Validator::isString()->default('active'), // Has default
    'age' => Validator::isInt(),                         // Optional, no default
    'role' => Validator::isString()->default('user')     // Has default
]);

// Only provide name and email
$input = [
    'name' => 'John Doe',
    'email' => 'john@example.com'
];

$result = $schema->validate($input);
// Result: [
//     'name' => 'John Doe',      // Provided in input
//     'email' => 'john@example.com', // Provided in input
//     'status' => 'active',      // Default value applied
//     'role' => 'user'           // Default value applied
// ]
// Note: 'age' is NOT included (not provided, no default)
```

This behavior ensures that:

- **Results accurately reflect the validated data** without unexpected properties (unless you opt into `passthrough()` below; `strict()` goes further and rejects them)
- **Default values are consistently applied** when fields are missing
- **Required field validation still works** (missing required fields cause validation to fail)

### Passthrough (undeclared keys)

Call `passthrough()` on a schema-backed `Validator::isAssociative()` or `Validator::isObject()` to **copy input keys that are not declared in the schema** onto the validated output **without validating them**. Declared fields are still run through their validators. An input key that names one of the schema's output keys (a field's input key, or an `outputKey()` target) is **never** copied, even when that field is absent: with `'service_id' => Validator::isString()->uuid()->outputKey('service')`, an input `service` is dropped rather than arriving unvalidated where a validated UUID is expected.

Passthrough runs only after all schema fields validate successfully. Copied values are shallow: nested arrays or objects are not recursively validated.

```php
$schema = Validator::isAssociative([
    'name' => Validator::isString()->required(),
])->passthrough();

$input = [
    'name' => 'Ann',
    'metadata' => ['any' => 'structure'],
    'version' => 1,
];

$result = $schema->validate($input);
// Result includes name (validated) plus metadata and version (copied as-is)
```

With an **empty schema**, `passthrough()` keeps the entire map (still subject to array/object type rules and coercion on the container itself). That pattern is useful for optional opaque payloads such as API metadata:

```php
$result = Validator::isAssociative([])->passthrough()
    ->validate(['foo' => 1, 'nested' => ['x' => true]]);
// $result is the same associative shape, unvalidated
```

For `ObjectValidator`, only **public** properties on the input object are considered for passthrough (same visibility as `get_object_vars()`).

### Strict mode (reject undeclared keys)

Call `strict()` to make every undeclared input key a **validation error** instead of silently dropping it. This is the right posture for hand-authored config files, where a typo should fail loudly rather than leave a setting at its default, and for API endpoints that must reject unexpected fields.

```php
$config = Validator::isAssociative([
    'auto_update' => Validator::isBool()->default(false),
    'branch' => Validator::isString()->default('main'),
])->strict();

[$valid, , $errors] = $config->tryValidate(['auto_updat' => true]);
// $valid === false
// $errors[0]->getPath()   === 'auto_updat'
// $errors[0]->getCode()   === ValidationCode::UNRECOGNIZED_KEY
// $errors[0]->getParams() === ['key' => 'auto_updat']
```

- Each undeclared key produces its own `UNRECOGNIZED_KEY` error at that key's path, aggregated with the schema field errors, so one run reports every typo.
- "Declared" means an input key of the schema. A field remapped with `outputKey()` is known by its input name only; its output name is not accepted as input.
- Use `getSegments()` (or a segment-list filter such as `getErrors(['a.b'])`) to identify the key exactly. The dotted `getPath()` view is ambiguous for unusual keys: an empty key `''` has the same path as a root error, and a key `a.b` looks like the nested path `a` → `b`. The `key` param always carries the literal key, including in the JSON output.
- A custom message may use the `{key}` placeholder: `->strict('Unknown option "{key}"')`.
- `strict()` applies to its own level only. Nested schemas opt in separately:

```php
$schema = Validator::isAssociative([
    'db' => Validator::isAssociative([
        'host' => Validator::isString(),
    ])->strict(),
])->strict();
// ['db' => ['host' => 'x', 'prot' => 5432]] fails at path db.prot
```

`strict()` and `passthrough()` are mutually exclusive; whichever is called last wins.

### Nested Schemas

```php
$userSchema = Validator::isAssociative([
    'name' => Validator::isString()->required(),
    'profile' => Validator::isAssociative([
        'bio' => Validator::isString(),
        'website' => Validator::isString()->url()
    ]),
    'preferences' => Validator::isObject([
        'theme' => Validator::isString()->in(['light', 'dark'])->default('light'),
        'notifications' => Validator::isBool()->default(true)
    ])->coerce()
]);

$userData = [
    'name' => 'John Doe',
    'profile' => [
        'bio' => 'Software developer',
        'website' => 'https://johndoe.dev'
    ],
    'preferences' => [
        'theme' => 'dark',
        'notifications' => false
    ]
];

$result = $userSchema->validate($userData);
```

## Type Coercion

### Individual Field Coercion

```php
$schema = Validator::isAssociative([
    'id' => Validator::isInt()->coerce(), // String to int
    'active' => Validator::isBool()->coerce(), // String to bool
    'price' => Validator::isFloat()->coerce() // String to float
]);

$input = [
    'id' => '123',
    'active' => 'true',
    'price' => '19.99'
];

$result = $schema->validate($input);
// Result: ['id' => 123, 'active' => true, 'price' => 19.99]
```

### Global Coercion with coerceAll()

```php
$schema = Validator::isAssociative([
    'level' => Validator::isInt()->in([3, 5, 8]),
    'override' => Validator::isBool()
])->coerceAll(); // Recursively enables coercion for all fields, nested schemas, and array items

$input = [
    'level' => '5', // String coerced to int
    'override' => 'false' // String coerced to bool
];

$result = $schema->validate($input);
// Result: ['level' => 5, 'override' => false]
```

> **Scope:** `coerceAll()` propagates through schema fields, nested schemas, and array item validators. It does not reach into assertion operands — validators passed to `satisfies()`, `satisfiesAll()`, `satisfiesAny()`, `satisfiesNone()`, or `contains()`. Call `coerce()` on those validators individually when needed.

### Object-Array Coercion

```php
// AssociativeValidator can coerce objects to arrays
$arraySchema = Validator::isAssociative([
    'name' => Validator::isString()
])->coerce();

$object = new stdClass();
$object->name = 'John Doe';

$result = $arraySchema->validate($object);
// Result: ['name' => 'John Doe']

// ObjectValidator can coerce arrays to objects
$objectSchema = Validator::isObject([
    'name' => Validator::isString()
])->coerce();

$array = ['name' => 'Jane Doe'];
$result = $objectSchema->validate($array);
// Result: stdClass object with name='Jane Doe'
```

## Advanced Features

### Conditional Validation

Rules on a field are skipped when the field is missing or `null`, so "required when ..." belongs on
the schema. A schema-level rule runs after all fields have validated and receives the validated
output:

```php
$schema = Validator::isAssociative([
    'type' => Validator::isString()->in(['user', 'admin'])->required(),
    'permissions' => Validator::isArray()->items(Validator::isString()),
])->satisfies(
    // Admin users must have at least one permission
    fn(array $data) => $data['type'] !== 'admin' || !empty($data['permissions'] ?? null),
    'Admin users must have permissions'
);
```

The error is reported at the schema's own path. To report it at `permissions`, throw a
`ValidationException` with a field-level `ValidationError`; see
[Conditional Requirements](custom-validation.md#conditional-requirements).

### Complex Validation Rules

```php
$productSchema = Validator::isAssociative([
    'name' => Validator::isString()->required()->minLength(3),
    'price' => Validator::isFloat()->positive()->multipleOf(0.01),
    'category' => Validator::isString()->in(['electronics', 'clothing', 'books']),
    'tags' => Validator::isArray()->items(Validator::isString()),
    'metadata' => Validator::isAssociative([
        'weight' => Validator::isFloat()->positive(),
        'dimensions' => Validator::isAssociative([
            'length' => Validator::isFloat()->positive(),
            'width' => Validator::isFloat()->positive(),
            'height' => Validator::isFloat()->positive()
        ])
    ])
]);
```

## Common Patterns

### API Request Validation

```php
// Validate API request payload
$createUserRequest = Validator::isAssociative([
    'username' => Validator::isString()
        ->required()
        ->minLength(3)
        ->maxLength(20)
        ->pattern('/^[a-zA-Z0-9_]+$/D', 'Username can only contain letters, numbers, and underscores'),
    'email' => Validator::isString()->email()->required(),
    'password' => Validator::isString()->minLength(8)->required(),
    'profile' => Validator::isAssociative([
        'first_name' => Validator::isString()->required(),
        'last_name' => Validator::isString()->required(),
        'bio' => Validator::isString()->maxLength(500)
    ])
]);
```

### Configuration Validation

```php
// Application configuration schema
$configSchema = Validator::isAssociative([
    'app' => Validator::isAssociative([
        'name' => Validator::isString()->required(),
        'debug' => Validator::isBool()->default(false),
        'timezone' => Validator::isString()->default('UTC')
    ]),
    'database' => Validator::isAssociative([
        'host' => Validator::isString()->required(),
        'port' => Validator::isInt()->min(1)->max(65535)->default(3306),
        'username' => Validator::isString()->required(),
        'password' => Validator::isString()->required(),
        'database' => Validator::isString()->required()
    ]),
    'cache' => Validator::isAssociative([
        'driver' => Validator::isString()->in(['redis', 'memcached', 'file'])->default('file'),
        'ttl' => Validator::isInt()->positive()->default(3600)
    ])
]);
```

### Form Data Validation

```php
// Contact form validation
$contactFormSchema = Validator::isAssociative([
    'name' => Validator::isString()->pipe('trim')->nullifyEmpty()->required(),
    'email' => Validator::isString()->pipe('trim')->email()->required(),
    'subject' => Validator::isString()->required()->maxLength(100),
    'message' => Validator::isString()->required()->minLength(10)->maxLength(1000),
    'newsletter' => Validator::isBool()->coerce()->default(false), // Checkbox: 'on' → true
    'terms' => Validator::isBool()
        ->coerce()
        ->const(true, 'You must accept the terms and conditions')
        ->required('You must accept the terms and conditions') // Rules skip null, so require it
]);
```

## Error Handling

### Schema Validation Errors

```php
use Lemmon\Validator\ValidationException;

$schema = Validator::isAssociative([
    'name' => Validator::isString()->required(),
    'age' => Validator::isInt()->min(18)
]);

$input = [
    'age' => 16 // Invalid: too young
    // Missing required 'name' field
];

try {
    $schema->validate($input);
} catch (ValidationException $e) {
    foreach ($e->getErrors() as $error) {
        echo "{$error->getPath()}: {$error->getMessage()}\n";
    }
    // name: Value is required
    // age: Value must be at least 18
}
```

### Nested Error Handling

```php
$nestedSchema = Validator::isAssociative([
    'user' => Validator::isAssociative([
        'profile' => Validator::isAssociative([
            'email' => Validator::isString()->email()->required()
        ])
    ])
]);

$input = [
    'user' => [
        'profile' => [
            'email' => 'invalid-email'
        ]
    ]
];

try {
    $nestedSchema->validate($input);
} catch (ValidationException $e) {
    foreach ($e->getErrors() as $error) {
        echo "{$error->getPath()}: {$error->getMessage()}\n";
    }
    // user.profile.email: Value must be a valid email address
}
```

### Using tryValidate for Graceful Error Handling

```php
$schema = Validator::isAssociative([
    'items' => Validator::isArray()->items(Validator::isInt())
]);

[$valid, $result, $errors] = $schema->tryValidate([
    'items' => ['1', 'invalid', '3']
]);

if (!$valid) {
    echo "Validation failed:\n";
    foreach ($errors as $error) {
        echo "{$error->getPath()}: {$error->getMessage()}\n";
    }
} else {
    echo "Validation successful:\n";
    print_r($result);
}
```

### Errors for API Responses

`ValidationError` is `JsonSerializable`, so the error list drops straight into a JSON response:

```php
use Lemmon\Validator\ValidationException;

// With exceptions
try {
    $schema->validate($input);
} catch (ValidationException $e) {
    $response = ['success' => false, 'errors' => $e->getErrors()];
    // Each error serializes to {path, segments, code, message, params}, e.g.
    //     {"path": "name", "segments": ["name"], "code": "REQUIRED", "message": "Value is required", "params": {}}
}

// With tryValidate -- the third tuple element is the same ValidationError[]
[$valid, $data, $errors] = $schema->tryValidate($input);
if (!$valid) {
    $json = json_encode($errors);
}
```

See the [Error Handling Guide](../guides/error-handling.md#errors-for-a-single-field) for filtering errors by field and the full error API.

## Advanced Examples

### Multi-Step Form Validation

```php
// Registration form with multiple steps
$step1Schema = Validator::isAssociative([
    'email' => Validator::isString()->email()->required(),
    'password' => Validator::isString()->minLength(8)->required(),
    'password_confirm' => Validator::isString()->satisfies(
        function ($value, $key, $input) {
            return isset($input['password']) && $value === $input['password'];
        },
        'Password confirmation must match password'
    )
]);

$step2Schema = Validator::isAssociative([
    'first_name' => Validator::isString()->required(),
    'last_name' => Validator::isString()->required(),
    'birth_date' => Validator::isString()->date('Y-m-d')->required()
]);

$step3Schema = Validator::isAssociative([
    'company' => Validator::isString(),
    'job_title' => Validator::isString(),
    'industry' => Validator::isString()->in([
        'technology', 'finance', 'healthcare', 'education', 'other'
    ])
]);
```

### E-commerce Product Schema

```php
$productSchema = Validator::isAssociative([
    'basic_info' => Validator::isAssociative([
        'name' => Validator::isString()->required()->minLength(3)->maxLength(100),
        'description' => Validator::isString()->required()->maxLength(2000),
        'sku' => Validator::isString()->required()->pattern('/^[A-Z0-9-]+$/D'),
        'brand' => Validator::isString()->required()
    ]),
    'pricing' => Validator::isAssociative([
        'price' => Validator::isFloat()->positive()->multipleOf(0.01)->required(),
        'sale_price' => Validator::isFloat()->positive()->multipleOf(0.01),
        'currency' => Validator::isString()->in(['USD', 'EUR', 'GBP'])->default('USD')
    ]),
    'inventory' => Validator::isAssociative([
        'stock_quantity' => Validator::isInt()->min(0)->required(),
        'track_inventory' => Validator::isBool()->default(true),
        'allow_backorder' => Validator::isBool()->default(false)
    ]),
    'shipping' => Validator::isAssociative([
        'weight' => Validator::isFloat()->positive(),
        'dimensions' => Validator::isAssociative([
            'length' => Validator::isFloat()->positive(),
            'width' => Validator::isFloat()->positive(),
            'height' => Validator::isFloat()->positive()
        ]),
        'shipping_class' => Validator::isString()->in(['standard', 'heavy', 'fragile'])
    ]),
    'seo' => Validator::isAssociative([
        'meta_title' => Validator::isString()->maxLength(60),
        'meta_description' => Validator::isString()->maxLength(160),
        'slug' => Validator::isString()->pattern('/^[a-z0-9-]+$/D')
    ])
]);
```

## Next Steps

- Learn about [Custom Validation](custom-validation.md) for business logic
- Explore [Array Validation](array-validation.md) for complex array validation scenarios
- Check out [Error Handling](error-handling.md) for structured error management
- See [Form Validation Examples](../examples/form-validation.md) for practical examples
