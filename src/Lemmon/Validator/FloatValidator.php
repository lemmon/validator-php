<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class FloatValidator extends FieldValidator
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
        // Surrounding whitespace carries no meaning in a number (' 1.5', "1.5\n" from fgets());
        // a whitespace-only string is an unfilled field, like ''. A string that still fails to
        // convert is returned as submitted, untrimmed.
        if (is_int($value)) {
            // Leave an unsafe int unconverted -- see the {@see isSafeIntegerForFloat()} check in
            // validateType() -- instead of silently widening it into a different, nearby
            // integer's float here on the coerce path.
            return self::isSafeIntegerForFloat($value) ? (float) $value : $value;
        }

        if (!is_string($value)) {
            return $value;
        }

        $trimmed = self::trimForCoercion($value);
        if ($trimmed === '') {
            return null; // Empty string to null for form safety
        }

        if (preg_match('/^[+-]?\d+$/D', $trimmed)) {
            // Integer-form string (e.g. "9007199254740993"): parse it as an exact PHP int
            // first -- never through a lossy float cast -- so the same safe-integer bound
            // applies here as it does to a raw int input. A decimal or scientific-notation
            // string isn't claiming to be an exact whole number, so it skips this and widens
            // normally below.
            $normalized = preg_replace('/^([+-]?)0+(?=\d)/', '$1', $trimmed);
            $asInt = filter_var($normalized, FILTER_VALIDATE_INT);

            if ($asInt !== false) {
                return self::isSafeIntegerForFloat($asInt) ? (float) $asInt : $value;
            }

            // Too large even for a native int, so definitely beyond the safe float range too --
            // leave it for validateType() to reject rather than risk an unreliable cast.
            return $value;
        }

        // An overflowing string such as '1e309' would cast to INF: leave it unconverted so it
        // fails the type check and a failed tryValidate() still carries the submitted string,
        // not INF.
        if (is_numeric($trimmed)) {
            $float = (float) $trimmed;

            return is_finite($float) ? $float : $value;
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
        if (!is_float($value) && !is_int($value)) {
            throw $this->typeError('Value must be a number', 'float');
        }

        // Integers widen to float, mirroring PHP's own strict_types widening rule (and JSON,
        // where a whole number written without a decimal point decodes to an integer) -- but only when it's a
        // {@see isSafeIntegerForFloat()} value. Beyond +/-2^53 not every integer has an exact
        // float representation, and widening one silently would corrupt it into a different,
        // nearby integer's float instead of validating it (e.g. PHP_INT_MAX and
        // PHP_INT_MAX - 1 both round to the same float).
        if (is_int($value) && !self::isSafeIntegerForFloat($value)) {
            throw $this->typeError(
                'Value is too large to be represented as a number without loss of precision',
                'float',
            );
        }

        // NAN and INF are PHP floats but not numbers anyone means to submit: INF passes min(),
        // and json_encode() fails on both. INF is reachable from input (json_decode('1e309')
        // produces it before validation starts), so reject non-finite values. An overflowing
        // string such as '1e309' never gets here as INF: coerceValue() leaves it unconverted.
        if (is_float($value) && !is_finite($value)) {
            throw $this->typeError('Value must be a finite number', 'float');
        }

        return (float) $value;
    }
}
