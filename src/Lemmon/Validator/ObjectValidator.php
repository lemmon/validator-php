<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class ObjectValidator extends FieldValidator
{
    use SchemaValidatorOptionsTrait;

    /** @var array<string, FieldValidator> */
    private array $schema = [];

    /**
     * @param array<string, FieldValidator> $schema
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @throws \InvalidArgumentException When two fields resolve to the same output key
     */
    public function __construct(array $schema, ?string $message = null)
    {
        parent::__construct($message);
        // Build a fresh array instead of writing into the given one: an entry passed by
        // reference (&$field) stays shared when the array is copied, so assigning the clone
        // through it would hand the caller the schema's own validator.
        foreach ($schema as $key => $validator) {
            $this->schema[$key] = $validator->clone();
        }
        $this->indexOutputKeys();
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function coerceValue(mixed $value): mixed
    {
        if (is_array($value) && ($value === [] || !array_is_list($value))) {
            return (object) $value;
        }

        // Form-safe: empty string means "no value provided"
        if ($value === '') {
            return null;
        }

        // For other types (including objects), return as-is.
        // The subsequent validateType method will handle non-object errors.
        return $value;
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!$value instanceof \stdClass) {
            throw $this->typeError('Value must be an object', 'object');
        }

        $data = new \stdClass();
        /** @var array<ValidationError> $errors */
        $errors = [];

        // Initialized public properties only, as in strict(), passthrough(), and AssociativeValidator:
        // on a stdClass subclass, property_exists() also sees private, protected, and uninitialized
        // typed properties, and reading one throws Error
        $vars = \get_object_vars($value);

        foreach ($this->schema as $fieldKey => $validator) {
            // A numeric-string schema key ("2") normalizes to an int array key, but stdClass
            // property names are always strings -- validateInContext() requires it.
            $fieldKeyName = (string) $fieldKey;

            $wasProvided = \array_key_exists($fieldKey, $vars);
            $fieldValue = $wasProvided ? $vars[$fieldKey] : null;

            [$valid, $validatedFieldValue, $fieldErrors] = $validator->validateInContext(
                $fieldValue,
                $fieldKeyName,
                $value,
            );

            if (!$valid) {
                foreach ($fieldErrors as $error) {
                    // Raw $fieldKey (not $fieldKeyName): withPathPrefix() preserves the int/string
                    // distinction for numeric keys -- see ArrayValidator's identical (string) split.
                    $errors[] = $error->withPathPrefix($fieldKey);
                }
                continue;
            }

            // Include fields that were provided in input OR have default values applied
            if ($wasProvided || $validator->hasDefault) {
                $dataKey = $validator->outputKey ?? $fieldKey;
                $data->{$dataKey} = $validatedFieldValue;
            }
        }

        $errors = [...$errors, ...$this->unrecognizedKeyErrors($vars)];

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($this->passthrough) {
            foreach ($vars as $inputKey => $rawValue) {
                if (\array_key_exists($inputKey, $this->schema) || \array_key_exists($inputKey, $this->outputKeys)) {
                    continue;
                }
                // A key starting with NUL (possible in an array coerced with (object)) cannot be a
                // property name: assigning it throws Error. Drop it like any key that can't be output.
                if (\is_string($inputKey) && str_starts_with($inputKey, "\0")) {
                    continue;
                }
                $data->{$inputKey} = $rawValue;
            }
        }

        return $data;
    }

    public function __clone()
    {
        parent::__clone();
        $this->cloneSchemaFieldValidators();
    }
}
