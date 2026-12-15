<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class IntValidator extends FieldValidator
{
    use NumericConstraintsTrait;
    use AllowedValuesTrait;

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function coerceValue(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        // Surrounding whitespace carries no meaning in a number (' 42', "42\n" from fgets());
        // a whitespace-only string is an unfilled field, like ''.
        $trimmed = self::trimForCoercion($value);
        if ($trimmed === '') {
            return null; // Empty string to null for form safety
        }

        // Optional sign + digits only, so leading zeros ("08") still coerce -- unlike decimal
        // strings or scientific notation, which FILTER_VALIDATE_INT already rejects below. The
        // D modifier keeps "$" anchored at the very end of the string.
        if (!preg_match('/^[+-]?\d+$/D', $trimmed)) {
            return $value;
        }

        // FILTER_VALIDATE_INT itself rejects leading zeros, so strip them first and let it
        // handle the actual range check (out-of-range values fail rather than wrap around).
        $normalized = preg_replace('/^([+-]?)0+(?=\d)/', '$1', $trimmed);
        $integer = filter_var($normalized, FILTER_VALIDATE_INT);

        return $integer === false ? $value : $integer;
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!is_int($value)) {
            throw $this->typeError('Value must be an integer', 'int');
        }
        return $value;
    }

    /**
     * Validates that the value is a valid port number (1-65535).
     *
     * @param ?string $message Custom error message.
     * @return static
     */
    public function port(?string $message = null): static
    {
        return $this->satisfies(
            static fn(int $value): bool => $value >= 1 && $value <= 65_535,
            $message ?? 'Value must be a valid port number (1-65535)',
            ValidationCode::PORT,
        );
    }
}
