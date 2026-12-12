<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class ArrayValidator extends FieldValidator
{
    private ?FieldValidator $itemValidator = null;
    private bool $filterEmpty = false;
    private bool $coerceAll = false;

    /**
     * Sets the validator for array items.
     *
     * @param FieldValidator $validator The validator for each array item.
     * @return $this
     */
    public function items(FieldValidator $validator): static
    {
        $this->itemValidator = $this->coerceAll ? $validator->clone()->coerceAll() : $validator->clone();
        return $this;
    }

    /**
     * Removes empty values (empty strings and null) from the array and reindexes it.
     * Maintains the indexed array structure that ArrayValidator expects.
     *
     * @return $this
     */
    public function filterEmpty(): static
    {
        $this->filterEmpty = true;
        return $this;
    }

    /**
     * Validates that the array is not empty.
     *
     * @param null|string $message Custom error message
     * @return $this
     */
    public function notEmpty(?string $message = null): static
    {
        return $this->satisfies(
            static fn(array $value): bool => count($value) >= 1,
            $message ?? 'Value must not be empty',
            ValidationCode::NOT_EMPTY,
        );
    }

    /**
     * Validates that the array has at least the specified number of items.
     *
     * @param int $min Minimum number of items required
     * @param null|string $message Custom error message
     * @return $this
     */
    public function minItems(int $min, ?string $message = null): static
    {
        if ($min < 0) {
            throw new \InvalidArgumentException('Minimum item count cannot be negative');
        }

        return $this->satisfies(
            static fn(array $value): bool => count($value) >= $min,
            $message ?? "Value must contain at least {$min} items",
            ValidationCode::ARRAY_TOO_FEW_ITEMS,
            ['min' => $min],
        );
    }

    /**
     * Validates that the array has at most the specified number of items.
     *
     * @param int $max Maximum number of items allowed
     * @param null|string $message Custom error message
     * @return $this
     */
    public function maxItems(int $max, ?string $message = null): static
    {
        if ($max < 0) {
            throw new \InvalidArgumentException('Maximum item count cannot be negative');
        }

        return $this->satisfies(
            static fn(array $value): bool => count($value) <= $max,
            $message ?? "Value must contain at most {$max} items",
            ValidationCode::ARRAY_TOO_MANY_ITEMS,
            ['max' => $max],
        );
    }

    /**
     * Validates that a specific field value is unique across all array items.
     * Items are expected to be associative arrays or objects with the specified field.
     * Items where the field is missing or null are skipped.
     *
     * Produces field-level structured error paths (e.g., `symlinks.2.destination`).
     *
     * @param string $fieldName The field name to check for uniqueness
     * @param null|string $message Custom error message for duplicate values
     * @return $this
     */
    public function uniqueField(string $fieldName, ?string $message = null): static
    {
        return $this->satisfies(
            static function (array $value) use ($fieldName, $message): bool {
                $seen = [];

                foreach ($value as $index => $item) {
                    $fieldValue = match (true) {
                        is_array($item) => $item[$fieldName] ?? null,
                        is_object($item) => $item->$fieldName ?? null,
                        default => null,
                    };

                    if ($fieldValue === null) {
                        continue;
                    }

                    $serialized = self::uniqueFieldKey($fieldValue, $index);
                    $seen[$serialized] ??= ['value' => $fieldValue, 'indices' => []];
                    $seen[$serialized]['indices'][] = $index;
                }

                /** @var array<ValidationError> $errors */
                $errors = [];

                foreach ($seen as $entry) {
                    if (count($entry['indices']) <= 1) {
                        continue;
                    }

                    $displayValue = ValidationError::stringify($entry['value']);

                    foreach ($entry['indices'] as $idx) {
                        $others = array_values(array_filter(
                            $entry['indices'],
                            static fn($i) => $i !== $idx,
                        ));

                        $params = ['field' => $fieldName, 'value' => $entry['value'], 'others' => $others];

                        // A custom message may use {field}/{value}/{others} placeholders, interpolated
                        // like every other built-in rule. The default message already embeds the value
                        // (which could itself contain brace characters), so it is left untouched.
                        $resolvedMessage = $message !== null
                            ? ValidationError::interpolate($message, $params)
                            : match (count($others)) {
                                1 => "Value '{$displayValue}' is not unique (also at index {$others[0]})",
                                default => "Value '{$displayValue}' is not unique (also at indices "
                                    . implode(', ', array_map(
                                        static fn(int|string $other): string => (string) $other,
                                        $others,
                                    ))
                                    . ')',
                            };

                        $errors[] = new ValidationError(
                            [$idx, $fieldName],
                            ValidationCode::NOT_UNIQUE,
                            $resolvedMessage,
                            $params,
                        );
                    }
                }

                if ($errors !== []) {
                    throw new ValidationException($errors);
                }

                return true;
            },
        );
    }

    /**
     * Validates that the array contains a specific value or an item matching the provided validator.
     *
     * @param mixed $valueOrValidator Either a specific value to find, or a FieldValidator to match against items
     * @param null|string $message Custom error message
     * @return $this
     */
    public function contains(mixed $valueOrValidator, ?string $message = null): static
    {
        $message ??= 'Value must contain the required item';

        if ($valueOrValidator instanceof FieldValidator) {
            $valueOrValidator = $valueOrValidator->clone();

            $this->addValidationStep(
                self::buildContainsRule($valueOrValidator),
                $message,
                static fn(): \Closure => self::buildValidationOperation(
                    self::buildContainsRule($valueOrValidator->clone()),
                    $message,
                    ValidationCode::CONTAINS,
                ),
                ValidationCode::CONTAINS,
            );

            return $this;
        }

        $this->addValidationStep(
            self::buildContainsRule($valueOrValidator),
            $message,
            null,
            ValidationCode::CONTAINS,
            ['value' => $valueOrValidator],
        );

        return $this;
    }

    /**
     * Build the equality key uniqueField() groups duplicates by.
     *
     * Most field values are scalars, for which serialize() gives a stable value-equality key
     * (uniqueField is meant for scalar fields). Resources are keyed by identity up front:
     * serialize() maps every resource, open or closed, to "i:0;", which would make distinct
     * handles collide. (A resource nested inside an array value still serializes that way; such
     * values are outside the scalar intent.) Closures and some internal objects -- alone or nested
     * in an array -- throw on serialize(), and that throw must not escape uniqueField, which runs
     * inside tryValidate(); so fall back to identity: a repeated object instance still collides
     * (spl_object_id), while a non-object we cannot value-compare is keyed by position and so is
     * always treated as unique.
     */
    private static function uniqueFieldKey(mixed $fieldValue, int|string $index): string
    {
        if (is_resource($fieldValue) || gettype($fieldValue) === 'resource (closed)') {
            return 'resource#' . get_resource_id($fieldValue);
        }

        try {
            return serialize($fieldValue);
        } catch (\Throwable) {
            return is_object($fieldValue) ? 'object#' . spl_object_id($fieldValue) : 'item#' . $index;
        }
    }

    private static function buildContainsRule(mixed $valueOrValidator): \Closure
    {
        if ($valueOrValidator instanceof FieldValidator) {
            return static function (array $value) use ($valueOrValidator): bool {
                // Fail closed: a null item, or one the operand turns into null, is not a match,
                // even though the operand itself skips null. Each item is checked on its own, so
                // the operand's rules receive '' and null as their context
                foreach ($value as $item) {
                    if ($item === null) {
                        continue;
                    }
                    [$valid, $data] = $valueOrValidator->tryValidate($item);
                    if ($valid && $data !== null) {
                        return true;
                    }
                }

                return false;
            };
        }

        // An int and a float of the same value also match, as in const() and in(): items(isFloat())
        // widens [1] to [1.0] before contains(1) runs. The other representation is looked up as a
        // second strict needle, kept only where valuesAreEqual() agrees (the +/-2^53 boundary)
        $alternate = match (true) {
            is_int($valueOrValidator) => (float) $valueOrValidator,
            is_float($valueOrValidator)
                && $valueOrValidator === floor($valueOrValidator)
                && abs($valueOrValidator) <= (2 ** 53)
                => (int) $valueOrValidator,
            default => null,
        };
        if ($alternate !== null && !self::valuesAreEqual($valueOrValidator, $alternate)) {
            $alternate = null;
        }

        return static fn(array $value): bool => (
            in_array($valueOrValidator, $value, true)
            || $alternate !== null
            && in_array($alternate, $value, true)
        );
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function coerceValue(mixed $value): mixed
    {
        // Let null pass through to be handled by required/default logic
        if (is_null($value)) {
            return $value;
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return $value;
            }

            // Reindex only a sparse list (integer keys, e.g. form rows items[0], items[2] after a
            // row was removed). Any string key means a map reached a list field: dropping its keys
            // would lose data, so leave it for validateType() to reject.
            foreach ($value as $k => $_) {
                if (!is_int($k)) {
                    return $value;
                }
            }

            return array_values($value);
        }

        // Form-safe: empty string means "no value provided"; other scalars wrap to single-item array
        if (is_scalar($value)) {
            return $value === '' ? null : [$value];
        }

        return $value;
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!is_array($value)) {
            throw self::typeError('Value must be an array', 'list');
        }

        // Check if it's a list (indexed array starting from 0)
        if (!array_is_list($value)) {
            throw self::typeError('Value must be an indexed array (list)', 'list');
        }

        // Apply filterEmpty transformation if enabled
        if ($this->filterEmpty) {
            $value = array_values(array_filter(
                $value,
                static fn($item) => $item !== '' && $item !== null,
            ));
        }

        // If item validator is set, validate each item
        if ($this->itemValidator !== null) {
            $validatedItems = [];
            /** @var array<ValidationError> $errors */
            $errors = [];

            foreach ($value as $index => $item) {
                [$valid, $validatedItem, $itemErrors] = $this->itemValidator->validateInContext(
                    $item,
                    (string) $index,
                    $value,
                );

                if (!$valid) {
                    foreach ($itemErrors as $error) {
                        $errors[] = $error->withPathPrefix($index);
                    }
                    continue;
                }

                $validatedItems[] = $validatedItem;
            }

            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            return $validatedItems;
        }

        return $value;
    }

    public function coerceAll(): static
    {
        if ($this->coerceAll) {
            return $this;
        }
        $this->coerce = true;
        $this->coerceAll = true;
        if ($this->itemValidator !== null) {
            $this->itemValidator = $this->itemValidator->coerceAll();
        }
        return $this;
    }

    public function __clone()
    {
        parent::__clone();

        if ($this->itemValidator !== null) {
            $this->itemValidator = $this->itemValidator->clone();
        }
    }
}
