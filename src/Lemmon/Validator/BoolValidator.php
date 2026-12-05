<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class BoolValidator extends FieldValidator
{
    use AllowedValuesTrait;

    /**
     * @inheritDoc
     */
    protected function coerceValue(mixed $value): mixed
    {
        if ($value === '') {
            return null; // Empty string to null for form safety
        }
        // Booleans need no conversion. Floats are not converted at all, as in isInt() and
        // isString(): (string) would make the result depend on the precision ini setting
        // (0.999999999999999 renders as "1").
        if (!is_string($value) && !is_int($value)) {
            return $value;
        }
        $normalized = strtolower((string) $value);
        if (in_array($normalized, ['true', 'on', '1'], true)) {
            return true;
        }
        if (in_array($normalized, ['false', 'off', '0'], true)) {
            return false;
        }
        return $value;
    }

    /**
     * @inheritDoc
     */
    protected function getValidatorType(): string
    {
        return 'bool';
    }

    /**
     * @inheritDoc
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!is_bool($value)) {
            throw self::typeError('Value must be a boolean', 'bool');
        }
        return $value;
    }
}
