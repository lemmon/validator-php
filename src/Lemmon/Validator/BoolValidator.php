<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class BoolValidator extends FieldValidator
{
    use AllowedValuesTrait;

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function coerceValue(mixed $value): mixed
    {
        // Surrounding whitespace carries no meaning ('true ', "1\n"); a whitespace-only string is
        // an unfilled field, like ''.
        // Booleans need no conversion. Floats are not converted at all, as in isInt() and
        // isString(): (string) would make the result depend on the precision ini setting
        // (0.999999999999999 renders as "1").
        if (!is_string($value) && !is_int($value)) {
            return $value;
        }
        $normalized = is_string($value) ? strtolower(self::trimForCoercion($value)) : (string) $value;
        if ($normalized === '') {
            return null; // Empty string to null for form safety
        }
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
     *
     * @internal
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!is_bool($value)) {
            throw $this->typeError('Value must be a boolean', 'bool');
        }
        return $value;
    }
}
