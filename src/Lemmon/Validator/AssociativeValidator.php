<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class AssociativeValidator extends FieldValidator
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
        if ($value instanceof \stdClass) {
            // get_object_vars(), not an (array) cast: on a stdClass subclass the cast exposes
            // private/protected properties under NUL-mangled keys that then read as input keys
            // (passthrough() copies them out). Public properties only, same as ObjectValidator.
            return \get_object_vars($value);
        }

        // Form-safe: empty string means "no value provided"
        if ($value === '') {
            return null;
        }

        // For other types (including arrays), return as-is.
        // The subsequent validateType method will handle non-array errors.
        return $value;
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!is_array($value) || $value !== [] && array_is_list($value)) {
            throw $this->typeError('Value must be an object', 'map');
        }

        $data = [];
        /** @var array<ValidationError> $errors */
        $errors = [];

        foreach ($this->schema as $fieldKey => $validator) {
            // Get field value (null if not present)
            $fieldValue = array_key_exists($fieldKey, $value) ? $value[$fieldKey] : null;

            [$valid, $validatedFieldValue, $fieldErrors] = $validator->validateInContext(
                $fieldValue,
                (string) $fieldKey,
                $value,
            );

            if (!$valid) {
                foreach ($fieldErrors as $error) {
                    // Not (string) $fieldKey: a numeric-string schema key ("2") normalizes to an
                    // int array key, and withPathPrefix() preserves that distinction from a
                    // literal string segment -- see ArrayValidator's identical (string) split.
                    $errors[] = $error->withPathPrefix($fieldKey);
                }
                continue;
            }

            // Include fields that were provided in input OR have default values applied
            $wasProvided = array_key_exists($fieldKey, $value);
            $hasDefault = $validator->hasDefault;

            if ($wasProvided || $hasDefault) {
                $dataKey = $validator->outputKey ?? $fieldKey;
                $data[$dataKey] = $validatedFieldValue;
            }
        }

        $errors = [...$errors, ...$this->unrecognizedKeyErrors($value)];

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($this->passthrough) {
            foreach ($value as $inputKey => $rawValue) {
                if (\array_key_exists($inputKey, $this->schema) || \array_key_exists($inputKey, $this->outputKeys)) {
                    continue;
                }
                $data[$inputKey] = $rawValue;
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
