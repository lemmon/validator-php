# Form Validation Examples

This guide demonstrates how to use the Lemmon Validator for common form validation scenarios, from simple contact forms to complex multi-step registration processes.

## Basic Contact Form

### HTML Form

```html
<form method="POST" action="/contact">
  <div>
    <label for="name">Name:</label>
    <input type="text" id="name" name="name" required />
  </div>

  <div>
    <label for="email">Email:</label>
    <input type="email" id="email" name="email" required />
  </div>

  <div>
    <label for="subject">Subject:</label>
    <input type="text" id="subject" name="subject" />
  </div>

  <div>
    <label for="message">Message:</label>
    <textarea id="message" name="message" required></textarea>
  </div>

  <button type="submit">Send Message</button>
</form>
```

### PHP Validation

```php
<?php
use Lemmon\Validator\Validator;
use Lemmon\Validator\ValidationException;

class ContactFormValidator
{
    private $validator;

    public function __construct()
    {
        $this->validator = Validator::isAssociative([
            'name' => Validator::isString()
                ->pipe('trim')                    // Clean whitespace first
                ->nullifyEmpty()                  // Handle empty fields
                ->required('Name is required')    // Then check requirements
                ->minLength(2, 'Name must be at least 2 characters')
                ->maxLength(100, 'Name cannot exceed 100 characters'),

            'email' => Validator::isString()
                ->pipe('trim', 'strtolower')      // Clean and normalize
                ->nullifyEmpty()                  // Handle empty fields
                ->required('Email is required')   // Then check requirements
                ->email('Please enter a valid email address'),

            'subject' => Validator::isString()
                ->pipe('trim')                    // Clean whitespace
                ->nullifyEmpty()                  // Empty strings become null (form-safe)
                ->maxLength(200, 'Subject cannot exceed 200 characters')
                ->default('General Inquiry'),     // Use default for null values

            'message' => Validator::isString()
                ->pipe('trim')                    // Clean whitespace first
                ->nullifyEmpty()                  // Handle empty fields
                ->required('Message is required') // Then check requirements
                ->minLength(10, 'Message must be at least 10 characters')
                ->maxLength(2000, 'Message cannot exceed 2000 characters')
        ]);
    }

    public function validate(array $data): array
    {
        [$valid, $validatedData, $errors] = $this->validator->tryValidate($data);

        return [
            'valid' => $valid,
            'data' => $validatedData,
            'errors' => $errors
        ];
    }
}

// Usage in controller
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $validator = new ContactFormValidator();
    $result = $validator->validate($_POST);

    if ($result['valid']) {
        // Send email with validated data
        sendContactEmail($result['data']);
        $success = 'Thank you for your message!';
    } else {
        $errors = $result['errors'];
    }
}
?>

<!-- Display errors in template ($errors is a list of ValidationError objects) -->
<?php if (isset($errors)): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div><?= htmlspecialchars($error->getMessage()) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (isset($success)): ?>
    <div class="alert alert-success">
        <?= htmlspecialchars($success) ?>
    </div>
<?php endif; ?>
```

## Form-Safe Empty Fields

### The Problem with Empty Form Fields

HTML forms submit an empty string for every unfilled field. With plain PHP casts, those empty strings turn into dangerous defaults:

```php
// ❌ DANGEROUS: Plain PHP casting
$formData = [
    'quantity' => '', // Empty field from form
    'price' => '',    // Empty field from form
    'discount' => '', // Empty field from form
];

$quantity = (int) $formData['quantity']; // 0 (dangerous!)
$price = (float) $formData['price']; // 0.0 (dangerous!)
$discount = (float) ($formData['discount'] ?? 5.0); // 0.0, not 5.0!
```

### The Solution: Empty Means "No Value"

Two tools turn an empty field into `null`, and which one you need depends on the type:

- **Numbers, booleans, lists, schemas:** `coerce()` converts `''` to `null` before the type check. Nothing else is needed.
- **Strings:** `''` is a valid string, so `coerce()` leaves it alone. Add `nullifyEmpty()` (usually after `pipe('trim')`).

Once the value is `null`, `required()` rejects it and `default()` replaces it. Validation rules such as `min()` or `positive()` are skipped for `null`, so an optional field stays optional.

```php
$safeOrderValidator = Validator::isAssociative([
    'quantity' => Validator::isInt()
        ->coerce() // '' → null
        ->required('Quantity is required') // Fails for null (safe!)
        ->min(1, 'Quantity must be at least 1'),

    'price' => Validator::isFloat()
        ->coerce() // '' → null
        ->required('Price is required') // Fails for null (safe!)
        ->positive('Price must be positive'),

    'discount' => Validator::isFloat()
        ->coerce() // '' → null
        ->min(0.0)
        ->default(5.0), // Use default for null values (explicit!)

    'note' => Validator::isString()
        ->pipe('trim')
        ->nullifyEmpty(), // Strings need nullifyEmpty(): '' → null
]);

[$valid, $data, $errors] = $safeOrderValidator->tryValidate($formData);
// quantity and price are reported as required (safe!)
// discount would use the 5.0 default (explicit choice)
```

### Real-World Form Example

```php
<?php
class ProductFormValidator
{
    private $validator;

    public function __construct()
    {
        $this->validator = Validator::isAssociative([
            // Required fields
            'name' => Validator::isString()
                ->required('Product name is required')
                ->minLength(2, 'Name must be at least 2 characters'),

            'category' => Validator::isString()
                ->required('Category is required')
                ->in(['electronics', 'clothing', 'books', 'home'], 'Invalid category'),

            // Optional fields with form-safe handling
            'description' => Validator::isString()
                ->nullifyEmpty() // Strings: '' → null needs nullifyEmpty()
                ->maxLength(1000, 'Description too long')
                ->default('No description provided'), // Explicit default

            'price' => Validator::isFloat()
                ->coerce() // Empty → null (prevents $0.00 prices!)
                ->required('Price is required') // Without this, an empty price would pass as null
                ->positive('Price must be greater than 0'),

            'weight' => Validator::isFloat()
                ->coerce() // Empty → null; optional
                ->positive('Weight must be positive'),

            'stock_quantity' => Validator::isInt()
                ->coerce() // Empty → null
                ->min(0, 'Stock cannot be negative')
                ->default(0), // Explicit zero default for stock

            'discount_percentage' => Validator::isFloat()
                ->coerce() // Empty → null
                ->min(0.0, 'Discount cannot be negative')
                ->max(100.0, 'Discount cannot exceed 100%')
                ->default(0.0), // No discount by default
        ]);
    }

    public function validate(array $formData): array
    {
        [$valid, $data, $errors] = $this->validator->tryValidate($formData);

        return [
            'valid' => $valid,
            'data' => $data,
            'errors' => $errors
        ];
    }
}

// Usage with form data containing empty fields
$formData = [
    'name' => 'Wireless Headphones',
    'category' => 'electronics',
    'description' => '', // Empty field
    'price' => '',       // Empty field - will fail validation (safe!)
    'weight' => '0.5',
    'stock_quantity' => '', // Empty field - will use default 0
    'discount_percentage' => '', // Empty field - will use default 0.0
];

$validator = new ProductFormValidator();
$result = $validator->validate($formData);

if (!$result['valid']) {
    // Price fails: empty string → null → rejected by required()
    // (positive() alone would not catch it: rules are skipped for null)
    // This prevents creating products with $0.00 price (safe!)
    echo "Validation errors: " . json_encode($result['errors']);
}
?>
```

### Key Benefits

1. **Prevents Dangerous Defaults**: Empty form fields don't become `0`, `0.0`, or `false`
2. **Explicit Control**: You choose what happens with empty fields via `required()` and `default()`
3. **Database Consistency**: `NULL` values are often more appropriate than empty strings
4. **Business Logic Safety**: Distinguishes between "no value" and "zero value"

## User Registration Form

### Complete Registration Validator

```php
<?php
use Lemmon\Validator\Validator;

class UserRegistrationValidator
{
    public function createValidator(): \Lemmon\Validator\AssociativeValidator
    {
        return Validator::isAssociative([
            // Personal Information
            'first_name' => Validator::isString()
                ->required('First name is required')
                ->minLength(2, 'First name must be at least 2 characters')
                ->maxLength(50, 'First name cannot exceed 50 characters')
                ->pattern('/^[A-Za-z\s\'-]+$/D', 'First name can only contain letters, spaces, hyphens, and apostrophes'),

            'last_name' => Validator::isString()
                ->required('Last name is required')
                ->minLength(2, 'Last name must be at least 2 characters')
                ->maxLength(50, 'Last name cannot exceed 50 characters')
                ->pattern('/^[A-Za-z\s\'-]+$/D', 'Last name can only contain letters, spaces, hyphens, and apostrophes'),

            // Contact Information
            'email' => Validator::isString()
                ->required('Email is required')
                ->email('Please enter a valid email address')
                ->satisfies(
                    fn($email) => $this->isEmailUnique($email),
                    'This email address is already registered'
                ),

            'phone' => Validator::isString()
                ->nullifyEmpty() // Optional: an unfilled field arrives as ''
                ->pattern('/^\+?[1-9]\d{1,14}$/D', 'Please enter a valid phone number'),

            // Account Information
            'username' => Validator::isString()
                ->required('Username is required')
                ->minLength(3, 'Username must be at least 3 characters')
                ->maxLength(30, 'Username cannot exceed 30 characters')
                ->pattern('/^[A-Za-z0-9_]+$/D', 'Username can only contain letters, numbers, and underscores')
                ->satisfies(
                    fn($username) => $this->isUsernameUnique($username),
                    'This username is already taken'
                ),

            'password' => $this->createPasswordValidator(),

            'password_confirm' => Validator::isString()
                ->required('Please confirm your password')
                ->satisfies(
                    function ($value, $key, $input) {
                        return isset($input['password']) && $value === $input['password'];
                    },
                    'Password confirmation does not match'
                ),

            // Demographics
            'date_of_birth' => Validator::isString()
                ->required('Date of birth is required')
                ->date('Y-m-d', 'Please enter a valid date (YYYY-MM-DD)')
                ->satisfies(
                    function ($date) {
                        $birthDate = new DateTime($date);
                        $today = new DateTime();
                        $age = $today->diff($birthDate)->y;
                        return $age >= 13;
                    },
                    'You must be at least 13 years old to register'
                ),

            'gender' => Validator::isString()
                ->in(['male', 'female', 'other', 'prefer_not_to_say'], 'Please select a valid gender option')
                ->default('prefer_not_to_say'),

            // Address (optional)
            'address' => Validator::isAssociative([
                'street' => Validator::isString()->maxLength(100),
                'city' => Validator::isString()->maxLength(50),
                'state' => Validator::isString()->maxLength(50),
                'postal_code' => Validator::isString()
                    ->pattern('/^\d{5}(-\d{4})?$/D', 'Please enter a valid postal code'),
                'country' => Validator::isString()->default('US')
            ]),

            // Preferences
            'newsletter' => Validator::isBool()->coerce()->default(false),
            'terms_accepted' => Validator::isBool()
                ->coerce()
                ->required('You must accept the terms and conditions')
                ->satisfies(
                    fn($value) => $value === true,
                    'You must accept the terms and conditions'
                )
        ]);
    }

    private function createPasswordValidator(): \Lemmon\Validator\StringValidator
    {
        return Validator::isString()
            ->required('Password is required')
            ->minLength(8, 'Password must be at least 8 characters')
            ->maxLength(128, 'Password cannot exceed 128 characters')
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
                fn($value) => preg_match('/[!@#$%^&*(),.?":{}|<>]/', $value),
                'Password must contain at least one special character'
            )
            ->satisfies(
                fn($value) => !preg_match('/(.)\1{2,}/', $value),
                'Password cannot contain more than 2 consecutive identical characters'
            );
    }

    private function isEmailUnique(string $email): bool
    {
        // Database check for email uniqueness
        // This would be implemented based on your database layer
        return !$this->userRepository->existsByEmail($email);
    }

    private function isUsernameUnique(string $username): bool
    {
        // Database check for username uniqueness
        return !$this->userRepository->existsByUsername($username);
    }
}
```

### Registration Form Handler

```php
<?php
class RegistrationController
{
    private $validator;
    private $userService;

    public function __construct(UserRegistrationValidator $validator, UserService $userService)
    {
        $this->validator = $validator;
        $this->userService = $userService;
    }

    public function handleRegistration(): array
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return ['success' => false, 'message' => 'Invalid request method'];
        }

        $schema = $this->validator->createValidator();
        [$valid, $validatedData, $errors] = $schema->tryValidate($_POST);

        if (!$valid) {
            return [
                'success' => false,
                'errors' => $errors,
                'message' => 'Please correct the errors below'
            ];
        }

        try {
            // Remove password confirmation before saving
            unset($validatedData['password_confirm']);

            // Hash password
            $validatedData['password'] = password_hash($validatedData['password'], PASSWORD_DEFAULT);

            // Create user
            $user = $this->userService->createUser($validatedData);

            // Send welcome email
            $this->sendWelcomeEmail($user);

            return [
                'success' => true,
                'message' => 'Registration successful! Please check your email to verify your account',
                'user_id' => $user->getId()
            ];

        } catch (Exception $e) {
            error_log('Registration error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Registration failed. Please try again later'
            ];
        }
    }

    private function sendWelcomeEmail($user): void
    {
        // Implementation depends on your email service
    }
}
```

## E-commerce Product Form

### Product Creation/Update Form

```php
<?php
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationError;
use Lemmon\Validator\ValidationException;
use Lemmon\Validator\Validator;

class ProductFormValidator
{
    public function createValidator(): \Lemmon\Validator\AssociativeValidator
    {
        return Validator::isAssociative([
            // Basic Information
            'name' => Validator::isString()
                ->required('Product name is required')
                ->minLength(3, 'Product name must be at least 3 characters')
                ->maxLength(200, 'Product name cannot exceed 200 characters'),

            'slug' => Validator::isString()
                ->required('Product slug is required')
                ->pattern('/^[a-z0-9-]+$/D', 'Slug can only contain lowercase letters, numbers, and hyphens')
                ->satisfies(
                    fn($slug) => !str_starts_with($slug, '-') && !str_ends_with($slug, '-'),
                    'Slug cannot start or end with a hyphen'
                )
                ->satisfies(
                    fn($slug) => $this->isSlugUnique($slug),
                    'This slug is already in use'
                ),

            'description' => Validator::isString()
                ->required('Product description is required')
                ->minLength(50, 'Description must be at least 50 characters')
                ->maxLength(5000, 'Description cannot exceed 5000 characters'),

            'short_description' => Validator::isString()
                ->maxLength(500, 'Short description cannot exceed 500 characters'),

            // Pricing
            'price' => Validator::isFloat()
                ->coerce()
                ->required('Price is required')
                ->positive('Price must be positive')
                ->multipleOf(0.01, 'Price must be in cents (e.g., 19.99)'),

            'compare_price' => Validator::isFloat()
                ->coerce()
                ->positive('Compare price must be positive')
                ->multipleOf(0.01, 'Compare price must be in cents'),

            'cost_price' => Validator::isFloat()
                ->coerce()
                ->positive('Cost price must be positive')
                ->multipleOf(0.01, 'Cost price must be in cents'),

            // Inventory
            'sku' => Validator::isString()
                ->required('SKU is required')
                ->pattern('/^[A-Z0-9-]+$/D', 'SKU can only contain uppercase letters, numbers, and hyphens')
                ->satisfies(
                    fn($sku) => $this->isSkuUnique($sku),
                    'This SKU is already in use'
                ),

            'track_inventory' => Validator::isBool()->coerce()->default(true),

            'inventory_quantity' => Validator::isInt()
                ->coerce()
                ->min(0, 'Inventory quantity cannot be negative'),

            'allow_backorder' => Validator::isBool()->coerce()->default(false),

            // Categories and Tags
            'category_ids' => Validator::isArray()->items(
                Validator::isInt()->coerce()->positive() // Form values arrive as strings
            )
            ->required('At least one category is required')
            ->notEmpty('At least one category must be selected')
            ->satisfies(
                fn($categories) => $this->validateCategoryIds($categories),
                'One or more selected categories do not exist'
            ),

            'tags' => Validator::isArray()->items(
                Validator::isString()
                    ->minLength(2, 'Tags must be at least 2 characters')
                    ->maxLength(30, 'Tags cannot exceed 30 characters')
                    ->pattern('/^[a-z0-9-]+$/D', 'Tags can only contain lowercase letters, numbers, and hyphens')
            ),

            // SEO
            'meta_title' => Validator::isString()
                ->maxLength(60, 'Meta title should not exceed 60 characters for SEO'),

            'meta_description' => Validator::isString()
                ->maxLength(160, 'Meta description should not exceed 160 characters for SEO'),

            // Status and Visibility
            'status' => Validator::isString()
                ->in(['draft', 'active', 'archived'], 'Invalid product status')
                ->default('draft'),

            'published_at' => Validator::isString()
                ->nullifyEmpty()
                ->datetime('Y-m-d\TH:i:s', 'Please enter a valid date and time'),

            // Shipping
            'weight' => Validator::isFloat()
                ->coerce()
                ->positive('Weight must be positive'),

            'dimensions' => Validator::isAssociative([
                'length' => Validator::isFloat()->coerce()->positive(),
                'width' => Validator::isFloat()->coerce()->positive(),
                'height' => Validator::isFloat()->coerce()->positive()
            ]),

            'requires_shipping' => Validator::isBool()->coerce()->default(true),

            // Digital Products
            'is_digital' => Validator::isBool()->coerce()->default(false),

            'download_files' => Validator::isArray()->items(
                Validator::isAssociative([
                    'name' => Validator::isString()->required(),
                    'url' => Validator::isString()->url()->required(),
                    'size' => Validator::isInt()->coerce()->positive()
                ])
            )
        ])->satisfies(fn(array $product) => $this->checkDependentFields($product));
    }

    /**
     * Rules that depend on more than one field.
     *
     * A rule attached to a single field is skipped while that field is null, and the sibling
     * values it can see are still raw input. A rule on the schema runs once every field is
     * valid and receives the validated product: coerced, with defaults applied.
     */
    private function checkDependentFields(array $product): bool
    {
        $errors = [];

        if (isset($product['compare_price']) && $product['compare_price'] <= $product['price']) {
            $errors[] = new ValidationError(
                ['compare_price'],
                ValidationCode::CUSTOM,
                'Compare price must be higher than the regular price',
            );
        }

        if ($product['track_inventory'] && !isset($product['inventory_quantity'])) {
            $errors[] = new ValidationError(
                ['inventory_quantity'],
                ValidationCode::REQUIRED,
                'Inventory quantity is required when tracking inventory',
            );
        }

        if ($product['status'] === 'active' && !isset($product['published_at'])) {
            $errors[] = new ValidationError(
                ['published_at'],
                ValidationCode::REQUIRED,
                'Published date is required for active products',
            );
        }

        if ($product['is_digital'] && empty($product['download_files'])) {
            $errors[] = new ValidationError(
                ['download_files'],
                ValidationCode::REQUIRED,
                'Digital products must have at least one download file',
            );
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return true;
    }

    private function isSlugUnique(string $slug, ?int $excludeId = null): bool
    {
        return !$this->productRepository->existsBySlug($slug, $excludeId);
    }

    private function isSkuUnique(string $sku, ?int $excludeId = null): bool
    {
        return !$this->productRepository->existsBySku($sku, $excludeId);
    }

    private function validateCategoryIds(array $categoryIds): bool
    {
        $existingIds = $this->categoryRepository->findExistingIds($categoryIds);
        return count($existingIds) === count($categoryIds);
    }
}
```

## Multi-Step Form Validation

### Step-by-Step Registration

```php
<?php
use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationError;
use Lemmon\Validator\Validator;

class MultiStepRegistrationValidator
{
    public function validateStep1(array $data): array
    {
        $validator = Validator::isAssociative([
            'email' => Validator::isString()
                ->required('Email is required')
                ->email('Please enter a valid email address'),

            'password' => Validator::isString()
                ->required('Password is required')
                ->minLength(8, 'Password must be at least 8 characters'),

            'password_confirm' => Validator::isString()
                ->required('Please confirm your password')
                ->satisfies(
                    function ($value, $key, $input) {
                        return isset($input['password']) && $value === $input['password'];
                    },
                    'Password confirmation does not match'
                )
        ]);

        return $this->validateStep($validator, $data);
    }

    public function validateStep2(array $data): array
    {
        $validator = Validator::isAssociative([
            'first_name' => Validator::isString()
                ->required('First name is required')
                ->minLength(2, 'First name must be at least 2 characters'),

            'last_name' => Validator::isString()
                ->required('Last name is required')
                ->minLength(2, 'Last name must be at least 2 characters'),

            'phone' => Validator::isString()
                ->required('Phone number is required')
                ->pattern('/^\+?[1-9]\d{1,14}$/D', 'Please enter a valid phone number'),

            'date_of_birth' => Validator::isString()
                ->required('Date of birth is required')
                ->date('Y-m-d', 'Please enter a valid date')
        ]);

        return $this->validateStep($validator, $data);
    }

    public function validateStep3(array $data): array
    {
        $validator = Validator::isAssociative([
            'street' => Validator::isString()
                ->required('Street address is required')
                ->minLength(5, 'Street address must be at least 5 characters'),

            'city' => Validator::isString()
                ->required('City is required')
                ->minLength(2, 'City must be at least 2 characters'),

            'state' => Validator::isString()
                ->required('State is required'),

            'postal_code' => Validator::isString()
                ->required('Postal code is required')
                ->pattern('/^\d{5}(-\d{4})?$/D', 'Please enter a valid postal code'),

            'country' => Validator::isString()
                ->required('Country is required')
                ->default('US')
        ]);

        return $this->validateStep($validator, $data);
    }

    public function validateFinalStep(array $allData): array
    {
        // Combine all steps and validate the complete data
        $completeValidator = Validator::isAssociative([
            // Step 1
            'email' => Validator::isString()->required()->email(),
            'password' => Validator::isString()->required()->minLength(8),

            // Step 2
            'first_name' => Validator::isString()->required()->minLength(2),
            'last_name' => Validator::isString()->required()->minLength(2),
            'phone' => Validator::isString()->required()->pattern('/^\+?[1-9]\d{1,14}$/D'),
            'date_of_birth' => Validator::isString()->required()->date(),

            // Step 3
            'street' => Validator::isString()->required()->minLength(5),
            'city' => Validator::isString()->required()->minLength(2),
            'state' => Validator::isString()->required(),
            'postal_code' => Validator::isString()->required()->pattern('/^\d{5}(-\d{4})?$/D'),
            'country' => Validator::isString()->required(),

            // Final step
            'terms_accepted' => Validator::isBool()
                ->coerce()
                ->required('You must accept the terms')
                ->satisfies(fn($value) => $value === true, 'You must accept the terms'),

            'newsletter' => Validator::isBool()->coerce()->default(false)
        ]);

        return $this->validateStep($completeValidator, $allData);
    }

    private function validateStep($validator, array $data): array
    {
        [$valid, $validatedData, $errors] = $validator->tryValidate($data);

        return [
            'valid' => $valid,
            'data' => $validatedData,
            'errors' => $errors
        ];
    }
}

// Usage in controller
class MultiStepController
{
    private $validator;

    public function handleStep(int $step): array
    {
        $this->validator = new MultiStepRegistrationValidator();

        switch ($step) {
            case 1:
                return $this->validator->validateStep1($_POST);
            case 2:
                return $this->validator->validateStep2($_POST);
            case 3:
                return $this->validator->validateStep3($_POST);
            case 4:
                // Combine all session data and validate
                $allData = array_merge(
                    $_SESSION['step1_data'] ?? [],
                    $_SESSION['step2_data'] ?? [],
                    $_SESSION['step3_data'] ?? [],
                    $_POST
                );
                return $this->validator->validateFinalStep($allData);
            default:
                return [
                    'valid' => false,
                    'data' => null,
                    'errors' => [new ValidationError('', ValidationCode::CUSTOM, 'Invalid step')],
                ];
        }
    }
}
```

## Best Practices for Form Validation

### 1. Sanitize Inside the Pipeline

Keep cleanup next to the rule it serves instead of pre-processing the whole request. The validated output then carries the cleaned values, and each field states its own handling of whitespace and empty input:

```php
$validator = Validator::isAssociative([
    'name' => Validator::isString()
        ->pipe('trim')      // Clean first
        ->nullifyEmpty()    // Whitespace-only counts as "not provided"
        ->required('Name is required'),

    'email' => Validator::isString()
        ->pipe('trim', 'strtolower')
        ->nullifyEmpty()
        ->email('Please enter a valid email address')
        ->required('Email is required'),
]);

[$valid, $data, $errors] = $validator->tryValidate($_POST);
```

### 2. Provide User-Friendly Error Messages

```php
function formatErrorsForDisplay(array $errors): array
{
    $formatted = [];

    foreach ($errors as $error) {
        $fieldName = ucfirst(str_replace(['_', '.'], [' ', ' '], $error->getPath()));
        $formatted[] = "{$fieldName}: {$error->getMessage()}";
    }

    return $formatted;
}
```

### 3. Handle File Uploads

```php
class FileUploadValidator
{
    public function validateProfilePicture(array $file): array
    {
        $validator = Validator::isAssociative([
            'name' => Validator::isString()
                ->required('File name is required')
                ->pattern('/\.(jpg|jpeg|png|gif)$/iD', 'Only image files are allowed'),

            'size' => Validator::isInt()
                ->required('File size is required')
                ->max(5 * 1024 * 1024, 'File size cannot exceed 5MB'),

            'error' => Validator::isInt()
                ->required()
                ->satisfies(fn($error) => $error === UPLOAD_ERR_OK, 'File upload failed'),

            'type' => Validator::isString()
                ->required()
                ->in(['image/jpeg', 'image/png', 'image/gif'], 'Invalid file type')
        ]);

        return $validator->tryValidate($file);
    }
}
```

## Next Steps

- [String Validation Guide](../guides/string-validation.md) — Advanced string validation patterns
- [Numeric Validation Guide](../guides/numeric-validation.md) — Numeric validation techniques
- [Object & Schema Validation](../guides/object-validation.md) — Complex nested structure validation
- [Error Handling Guide](../guides/error-handling.md) — Advanced error handling techniques
